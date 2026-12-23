# 預排查之後，給客服「建議回覆」可以選

> **狀態：已完成（v4.67，2026-12-24）。**
> ⚠ 要跑 `php artisan migrate`（`auto_reply_ticket.suggestions`）與 `artisan optimize`。
>
> 需求：「我的 AI 轉傳到群組時……預排查後，沒有列出選項給客服做選擇，
> 這邊應該要先預排查後，**根據預排查的結果列出建議的回覆讓客服可以選擇**才對」

## 現況：候選按鈕的機制早就有，但來源只有題庫

`AutoReplySupportService::openTicket()` 送求助訊息時會帶
`buildCandidateKeyboard()` —— 把模型挑出來的題庫題目做成
「📋 用 #12 補點要等多久」這種按鈕，按下去直接用那一題的原文回客人。

**但候選只有一個來源：`$result['candidates']`（模型從題庫挑的 item_id）。**
開單錯誤這種題目題庫裡本來就沒有，所以候選一定是空的 ⇒ 一顆按鈕都不會出現。

## ⚠ 為什麼這一則連「客人版」都沒有

`ApplyErrorDiagnoseService::diagnose()` 其實**已經**產出兩份文字：

| 欄位 | 給誰 | 這一則的值 |
|---|---|---|
| `staff_text` | 客服（就是訊息裡那段「🔍 開單預排查」） | 有 |
| `customer_text` | 客人 | **空字串** |

空的原因在 `findingsToTell()`：

```php
// 碼是某一欄的專屬碼 → 只講對得上那個碼的
foreach ($blocked as $finding) {
    if ((int) Arr::get($finding, 'code') === (int) $code) { $matched[] = $finding; }
}
```

這一則的碼是 **-20（超商繳費代碼必填）**，而排查到的 blocked 是
**`bank_data_json` → -12**，兩者對不上 ⇒ `$matched` 是空的 ⇒ 不回客人。

⚠⚠ **那個設計是對的，不要為了這次需求把它放寬。** 原本的理由寫在
[[apply-error-diagnose]]：主系統的驗證**只回第一個錯誤**，所以客人收到的碼
只對應到一欄；其他「違規」很可能只是他**沒貼完整**，照單全報會變成
叫他補一堆其實有帶的欄位。

**缺的不是「放寬自動回覆」，是「不敢自動回的時候，把候選說法交給客服挑」。**

## ⚠⚠ 這一則最該被建議的，不是任何一條 finding

API 的回應裡已經寫了：

```json
"result": { "msg": "超商繳費代碼必填", "code": -20 }
```

**答案就在那裡**，只是我們的規則表（`config/apply_rules.php`）沒有涵蓋
「超商繳費代碼」這一欄，所以排查不出來。

所以建議回覆的來源**必須包含「把錯誤碼本身翻成給客人看的話」**，
而不是只從 findings 生成 —— 只看 findings 的話，這一則會建議客人去改
`bank_data_json`，但那根本不是他這次被擋的原因，**反而會把客人帶偏**。

⚠ 不能直接把 `result.msg` 原文丟給客人：那是內部用語（「超商繳費代碼必填」
對客人來說還算看得懂，但「bank_data_json 格式錯誤」就不行了）。
需要一層 code → 客人說法的對照。

> `config/apply_rules.php` 已經有 `CODES.{flow}.{code}` → 內部 label，
> 訊息裡那句「錯誤碼：-20（超商繳費代碼必填）」就是它。
> 客人版要另一份，不能共用。

## 設計

### 建議的三個來源（照這個順序排）

| # | 來源 | 什麼時候出現 |
|---|---|---|
| 1 | **錯誤碼對應的客人說法** | 只要有碼就給 —— 這是 API 自己講的原因，最可信 |
| 2 | **對得上那個碼的 finding** | 有對上時（現在會直接回客人的那種） |
| 3 | **其餘 blocked / fatal finding** | 次要；客服知道客人只貼了部分參數時才挑 |

⚠ `suspicious` **一律不做成建議** —— 那是猜的，沿用既有原則。

### ⚠⚠ callback_data 放不下回覆內容

Telegram 的 `callback_data` 上限 **64 bytes**（config 裡已經寫明這條，
現有的 `arp:{ticket_id}:{item_id}` 就是為了它才只放 id）。
一句建議回覆動輒上百字，**塞不進去**。

→ 建議內容要先存起來，callback 只帶索引：

```
ars:{ticket_id}:{index}
```

存哪裡：`auto_reply_ticket` 新增 `suggestions`（JSON，nullable）。
⚠ 存**當下組好的文字快照**，不要存「生成參數」之後再算一次 ——
規則表改過之後，按鈕上寫的跟實際送出去的會變成兩回事。

### 按下去之後

走現有 `replyWithItem()` 那條路（回客人 ＋ 結單），差別只在答案來源。

⚠⚠ **建議回覆不要自動加入題庫。** 這類答案綁在那一張單的參數上
（「您這筆是 18 碼」「範例：…」），進題庫之後下一個參數不同的客人
會收到錯的答案 —— 那正是題庫最怕的事。
需求方若要「也能入庫」，應該是**按下去之後仍走現有的四顆動作鈕**，
由客服自己決定要不要入庫。

## ⚠⚠ 真正的根因：預排查**結構上**查不到這一欄

查到最後才發現，這一則不是規則表漏寫，是**查不到**。

`cvs_payment`（超商繳費代碼）在 `config/apply_rules.php` 的 `FIELDS.deposit`
裡**有**，但它不是無條件必填 —— `CHANNEL_REQUIRED.deposit` 裡只有
**`Jko`** 這一個通道要求它。

而 [[apply-error-diagnose]] 早就寫明：

> ⚠ **客服系統不知道某個站台用哪個通道**（那在主系統的 `payment` 表），
> 所以目前只是參考資料，程式還沒拿它做判定。

客人貼過來的 dump 裡只有 `type: "1"`（超商代碼），**沒有通道名稱**。
所以預排查永遠不會把 `cvs_payment` 列成缺漏 ⇒ 對不上 `-20` ⇒ 不回客人。

**這正是「錯誤碼 → 客人說法」要當第一來源的理由**：
API 自己回的那個碼，講出了我們的欄位規則**結構上查不到**的事。
只從 findings 生成建議的話，這一則永遠只會建議去改 `bank_data_json`。

> 要讓預排查自己查得到，得先讓客服系統知道站台用哪個通道
> —— 那是主系統 `payment` 表的資料，是另一件事，不在這次範圍。

## 需求方裁示（2026-12-24）

| 題目 | 決定 |
|---|---|
| 建議文字怎麼來 | **規則優先，沒有才叫模型**（模型版要標「🤖 AI 建議」）|
| 一次列幾顆 | **最多三顆**，錯誤碼那顆排最前（跟 `CANDIDATE_LIMIT` 一致）|
| 能對上碼的要不要改 | **維持自動回客人**；建議只在「不敢自動回」時出現 |
| 文件與我們的表對不上 | **以文件為準，實測多出來的保留並加註** |

## ⚠ 順便要修的：錯誤碼表跟文件對不上

主專案文件（`tripartite_gold/resources/views/skins/architect/docs/content.blade.php`，
2026-11-25 更新到 v1.3.9）比對 `config/apply_rules.php`：

| 項目 | 文件 | 我們 | 處理 |
|---|---|---|---|
| 代付 `-20` | 會員電子信箱必填 | **沒有** | **補**（文件 v1.3.9 新增）|
| 代付 `email` 欄位 | 是/否（條件必填） | **`FIELDS.withdraw` 沒有** | **補**（同 v1.3.9）|
| 代收 `-9` | 繳費內容**格式異常** | 繳費內容**必填** | 改成文件的 |
| 代收 `-11` | **繳費超商代碼**異常 | **超商繳費類型**異常 | 改成文件的 |
| 代收 `-18`〜`-21` | 沒有 | 有 | **保留 ＋ 加註「實測，文件未載」** |
| 通用 `10007`／`10008` | 沒有 | 有 | 同上 |

⚠⚠ **`-18`〜`-21` 不能因為「文件沒寫」就刪掉。** 需求方貼的那一則就是
代收 `-20`，而 API 回的 `msg` 正是「超商繳費代碼必填」—— **實際 API 比文件新**。
文件是雙方的合約，實測是現況，兩個都要留，但要標得出來哪個是哪個。

> 文件的更新紀錄自己也對不起來：v1.3.5（2025-12-19）寫「新增錯誤代碼、欄位必填」，
> 但代收那張表仍然只到 `-17`。所以**不要用「文件沒列」反推「API 不會回」**。

## 實際動到的檔案

| 檔案 | 內容 |
|---|---|
| `database/migrations/2026_12_24_000001_add_suggestions_to_auto_reply_ticket_table.php`（新增） | `suggestions` JSON 快照 |
| `app/Services/AutoReply/SuggestionWriter.php`（新增） | 規則查不到時才叫模型 |
| `config/apply_rules.php` | `CUSTOMER_CODES`／`CUSTOMER_GLOBAL_CODES`；**順手對齊文件**（見上一節）|
| `config/constants.php` | `CALLBACK.SUGGEST`、`SUGGEST_LIMIT`、`SUGGEST_PROMPT`、`SUGGEST_AI_PREFIX` |
| `app/Services/ApplyErrorDiagnoseService.php` | `diagnose()` 多回 `message` 與 `suggestions`；三支私有方法 |
| `app/Services/AutoReplyService.php` | `replyWait()` 多一個參數，把 `suggestions` 帶到 `openTicket()` |
| `app/Services/AutoReplySupportService.php` | `buildSuggestKeyboard()`、`handleSuggestionPicked()`、存快照 |
| `app/Models/AutoReplyTicket.php` | `suggestions` cast ＋ PHPDoc |
| `config/changelog.php` | v4.67 |

⚠ **沒有新增語系檔。** 這一段訊息全部發到**內部支援群組**（中文單一語系），
而 `AutoReplySupportService` 整支的文案本來就是寫死的中文
（「這張單已經處理過了。」那些）。只為這幾句另開語系檔會讓同一個檔案
出現兩套做法。

## ⚠ 實作時定下來的三件事

### 1. 建議回覆**不自動加入題庫**

走 `CLOSE_ACTION.REPLY_ONLY`（客人拿到答案、題庫沒長）。
這類答案綁在那一張單的參數上（「缺少超商繳費代碼」「您這筆是 18 碼」），
進題庫之後**下一個參數不同的客人會收到錯的答案**。
按完的回報訊息會把這件事講出來，不要讓同仁以為系統偷偷學了。

### 2. 送出走的是「① 回覆客人」那條路，不另寫一條

先把 `answer` 寫進單子，再 `queueCustomerReply()`。
另寫一條送訊息的路的話，承接句、分段、失敗處理就有兩份。

### 3. 索引對不到就停下來，不要退而求其次挑第一句

送出去的是**原文轉給客人**的內容，挑錯一句比沒挑嚴重得多。

## 驗證

- `suggestions()` 用反射實跑兩個案例（不碰模型）：
  - 代收 `-20` ＋ 預排查只找到 `bank_data_json` ⇒ **第一顆就是「超商繳費代碼必填」**，
    `bank_data_json` 退到第二顆 ✅（這就是 2026-12-23 那一則）
  - 代付 `-20` ⇒ 查得到「會員電子信箱必填」✅（補表之後才有）
- `buildSuggestKeyboard()` 實跑：`ars:77:0` **8 bytes**（上限 64）、
  AI 那顆標 🤖、規則那幾顆標 💡、空陣列回 `null` ✅
- `CUSTOMER_CODES` 覆蓋率：代收 20/21、代付 19/20，只缺 `-1`；
  通用碼只缺 `10002` —— **兩個都是刻意的**（理由寫在 config 註解裡）

⚠ **沒有驗到的**：模型補位那條路（要有 Claude token 才跑得動），
以及真的在 Telegram 上按一下。上線後第一次遇到規則表沒有的碼時要看一下
那幾句寫得如何。

## 相關

- [[apply-error-diagnose]] — 預排查本體，以及「只講對得上碼的那幾條」的理由
- [[auto-reply]] — 轉人工與求助單
- [[support-group-topics]] — 求助訊息發到哪
- [[feedback-ai-judges-context]] — 事實用程式抓、語意用模型判
