# 交接總覽與雙邊確認（上一班確認 → 下一班全員按鈕確認）

> **狀態：已上線（v4.30，2026-12-06；稽核修正 v4.31）。**
>
> ⚠ **正式機已經在跑**（需求方 2026-12-06 確認）—— 之後每一次修改
> **都要開新版號**，不要再折進 v4.30 的條目裡。

## 需求（2026-12-06）

> 「各班交接最後要總列出來，做確認或補充，補充完後，再總列出來確認，
> 確認完沒問題後，在同一段話標記下一班說這是上一班的交接內容，請確認，
> 要按下確認按鈕才叫確認，沒按的話，要提醒確認，提醒是每 10 分鐘提醒一次，
> 直到按下確認」

## 這是交接的第三層

| 版本 | 管什麼 | 結束在哪 |
|---|---|---|
| v3.81（[[shift-handover-topic]]）| **有沒有打** —— 在話題發言就算完成，內容一個字都沒看 | 「✅ 已交接」 |
| v4.00（[[handover-gap-review]]）| **打的內容夠不夠** —— AI 比對漏項，一題一題問 | 「🧾 交接盤點答完了」 |
| **v4.30（本篇）** | **這一份確定了沒、下一班收到了沒** | 雙邊都按下確認 |

## ⚠⚠ 最大的障礙：交接原文根本沒有存下來

```php
// 改之前的 ShiftHandoverService::markHanded()
HandoverReviewJob::dispatch($handover->id, (string) Arr::get($message, 'text', ''));
```

交接內容**只當參數傳給背景 Job，用完就丟**。`shift_handover` 存的是
`handed_message_id`（那則的 Telegram 編號），不是文字。而且 ——
**支援群組的訊息沒有進 `telegram_message`**（webhook 在
`isFromSupportChat()` 就攔掉，只在記憶體處理，見 [[shift-handover-topic]]）。

更麻煩的是「補充」：`markHanded()` 只在第一次發言時進得來
（之後 `status` 已是 `HANDED`，`findPendingForShifts()` 撈不到），
所以他之後打的每一句話，系統**完全看不到**。

> **「總列出來」要能成立，第一件事是開始把交接內容留下來。**
> 新表 `shift_handover_note` 就是這個功能的地基，不是順手加的。

## 五題裁示（2026-12-06）

| 題目 | 決定 |
|---|---|
| 什麼時候總列 | **「要補上」的項目都補完才總列**（總列出來的是完整的一份）|
| 上一班怎麼確認／補充 | **兩顆按鈕**：`[確認無誤]` `[我要補充]`（＋補充模式的 `[補充完了]`）|
| 下一班誰按算數 | **下一班每一位排班的人都要按**，而且必須是下一班的人 |
| 「不用補」的要不要列 | **完整列出來** |
| 補充後重新總列 | **發新的一則**（標版次），舊那則撤鈕並標「已由第 N 版取代 ↓」|
| 重新總列次數 | **不設上限** |
| 催促規則 | 每 10 分鐘／第 3 次起 tag 主管／**上一班不按也催**／下一班沒人排就不催 |

⚠ 需求方**沒有**勾「下一班回訊結束就停催」—— 所以照原話，
**沒有次數上限也沒有時間上限，催到按下為止**（同 v3.81 的精神）。

## 流程

```
（既有）交接 → 盤點一問一答 → 🧾 交接盤點答完了
                                      ↓ 所有「要補上」的都補完了
┌─ 🧾 交接總覽（早班 → 午班）　第 1 版 ──────────────────┐
│  【交接內容】                                            │
│  　mary 13:02：LV 群上游還沒回，客人在等                 │
│  　mary 13:15（補）：#123 已經請工程看                   │
│  【盤點結果】                                            │
│  ✅ 補上 1 件 ／ ⏭ 判定不用補 2 件（逐條列出）           │
│                                                          │
│  @mary 以上是這一班的交接，請確認或補充                  │
│  [確認無誤] [我要補充]                                   │
└──────────────────────────────────────────────────────────┘
      ↓ 按「我要補充」                  ↓ 按「確認無誤」
  ✏️ 補充中（同一則，按鈕換成）        同一則接上（editMessageText）：
  [補充完了]                            ✅ 早班 mary 已確認（13:58）
  他直接在話題打字 → 收進 note          ———
      ↓ 按「補充完了」                  @amy @bob
  發**新的一則**（第 2 版）             這是上一班的交接內容，請確認
  舊那則標「已由第 2 版取代 ↓」         ⏳ 還等：@amy @bob
      ↓ 回到迴圈                        [我已確認]
                                              ↓ amy 按了
                                        ☑️ 已確認 1/2：amy
                                        ⏳ 還等：@bob
                                              ↓ bob 也按了
                                        🎉 午班 全員已確認　交接完成
```

### ⚠ 「同一段話」與「發新的一則」是兩件不同的事

| 動作 | 做法 | 為什麼 |
|---|---|---|
| 上一班確認 → 標記下一班 | **edit 同一則** | 需求方原話「在同一段話標記下一班」。內容沒變，只是多了收件人與新按鈕；分兩則的話下一班看到的是光禿禿的「請確認」，交接內容在上面某處要自己往回捲 |
| 補充 → 重新總列 | **發新的一則** | 內容**變了**。edit 掉的話捲一遍看不出他補了什麼、改過幾輪 —— 那正是 v4.00 把整批選單改成一問一答的理由 |

### ⚠ `buildSummaryText()` 必須是「同一份資料 → 同一段文字」

`editMessageText` 要**整則重送**，沒有「接一段上去」的 API。所以總覽文字
**不能摻進任何「只有發送那一刻才知道」的東西** —— 一編輯就會被重組掉。
這個坑 [[handover-gap-review]] 的 `buildQuestionText()` 已經踩過一次。

### ⚠ 補充「不用引用」，漏項補充「一定要引用」

兩邊收訊息的方式**真的不一樣**，說明不能互抄：

| 情境 | 怎麼補 | 為什麼 |
|---|---|---|
| 漏項（`HANDOVER_REVIEW`）| **要引用那一題** | 系統得知道這句話是哪一題的答案 |
| 總覽補充（本篇）| **直接打字** | 整段都收，沒有「對到哪一題」的問題 |

⚠ [[handover-gap-review]] 有過一次事故：四處說明互相矛盾，照著「直接打字」
做的人其實系統收不到，被催到第 23 次。所以這一版在 `SUPPLEMENTING` 文案裡
明寫「這裡不用引用，直接打就好」，並在 constants 裡註明不要抄成一樣。

## 資料結構

### 新表 `shift_handover_note` —— 交接內容的每一則

| 欄位 | 說明 |
|---|---|
| `shift_handover_id` | FK，`cascadeOnDelete` |
| `message_id` | Telegram message_id；**與 handover 組成 unique** |
| `user_id` / `user_name` | 誰打的（FK `nullOnDelete`，所以 nullable）＋名稱快照 |
| `text` | 原文 |
| `kind` | 1=第一則交接　2=之後的補充 |

⚠ **為什麼是一張表而不是一個 `text` 欄位**：
1. 補充是**多則、可能多人**，接成一大段就分不出誰說了什麼。
2. Telegram webhook **會重送** —— 有 `message_id` 才能 `firstOrCreate` 去重；
   往字串後面接的話同一句會被貼兩次，看起來像他真的打了兩次。
3. 「第 2 版」要講得出比上一版多了哪幾則。

### 新表 `shift_handover_confirmation` —— 下一班逐人確認

`(shift_handover_id, user_id)` unique，`confirmed_at` null ＝ 還在等。

⚠ **`user_id` 這裡用 `cascadeOnDelete` 而不是本專案慣用的 `nullOnDelete`**：
這一列的意義就是「**這個人**要按確認」。帳號刪掉之後要求沒有對象了，
留著 `user_id = null` 會變成一個**永遠不可能被滿足的待確認項**，
然後無上限地催下去。

### `shift_handover` 加欄位

`summary_message_id`／`summary_version`／`confirm_status`／
`from_confirmed_at`／`from_confirmed_by`／`to_confirmed_at`／
`confirm_remind_count`／`confirm_last_reminded_at`／`confirm_remind_message_id`

`confirm_status`：0 未總列／1 待上一班／2 補充中／3 待下一班／4 已確認／5 下一班沒人

## ⚠⚠ 三個真的會出事的地方

### 1. 盤點是非同步的 —— 總覽會搶在它前面

`markHanded()` 收完交接就問一次「可以總列了嗎」，而那一刻
`HandoverReviewJob` 通常還在佇列裡排隊。只看「有沒有 gap」的話會判成
「盤點沒跑」而**搶在盤點之前先把總覽發出去**，接著題目才一題一題冒出來
—— 話題順序整個顛倒。

```php
// ShiftHandoverConfirmService::readyToSummarize()
if (!$hasGaps) {
    return !(bool) config('constants.HANDOVER_REVIEW.ENABLED');
}
```

盤點**開著**就一律等它自己把人帶回來（`ShiftHandoverReviewService` 的
**三個**收尾點都會呼叫 `maybeStart()`：補完最後一項、全部答完發總結、
以及「一題都沒生出來」那個早退分支）。**第三個最容易漏** ——
少了它，那一班就永遠等不到總覽。

### 2. 「全部都要按」＋「沒有上限」＝ 死結

某一位那天其實請假或換班了，名單卻還留著他 ——
**永遠滿不了，而且每十分鐘催一次到天荒地老**。

解法是**每一輪催促都拿當下的排班重新對一次名單**
（`removeStalePending()`）：已經不在那一班的人直接移除。
⚠ **只移除還沒按的** —— 按過的留著當紀錄，刪掉會讓全員數往下掉，
看起來像有人反悔。名單被清空時直接轉 `NO_NEXT_STAFF`，不要空催。

### 3. 催促計數器要在階段轉換時歸零

上一班卡了 3 次已經 tag 過主管，換到下一班時若不歸零，
**下一班第一次被催就直接 tag 主管** —— 還沒被催過一次就被升級，
那是在罰錯人。「第 3 次」要算的是「**這一段**卡了三次」。
`publishSummary()` / `confirmByOwner()` / `enterSupplementing()` 三處都有歸零。

## 上一班沒人那一窗（2026-12-06 追加）

> 需求方問：「如果上一班沒有人的話，還會列出來給下一班的人做確認交接嗎」
> → 裁示：**要**，改發一則「無交接」的確認。

那一窗（`SHIFT_HANDOVER_TOPIC.STATUS.NO_STAFF`）**沒有任何交接可以總列**，
但下一班仍然有東西要看（早班待接手清單 ＋ 上一份交接），
所以確認按鈕直接掛在**既有那則「上一班沒人」的通知**上：

```
ℹ️ 大夜班 今天沒有人值班，所以沒有交接事項。
@amy @bob
　👆 早班：你 08:00 要開始回訊了，請改看這兩份 ——
　1. 系統每天 07:30 發的「早班待接手清單」
　2. 上一份交接（本則訊息引用的那一則）
———
@amy @bob
請看過上面兩項之後按確認
⏳ 還等：@amy @bob
[我已知悉]
```

⚠ **走 `startNoHandoverAck()`，不走 `maybeStart()`** —— `readyToSummarize()`
仍然擋掉 `NO_STAFF`（套總覽的格式會印出一個**空的「【交接內容】」**，
看的人會以為交接內容掉了）。兩條路在 `buildSummaryText()` 用
`isNoHandover()` 分流。

⚠ **通知原文要存進 `shift_handover_note`（`NOTE_KIND.NOTICE = 3`）。**
`editMessageText` 要整則重送，每次有人按確認都得把原文再組一次 ——
而那段文字是 `ShiftHandoverService` 用班表與「上一份交接」**當場**組出來的
（`{to_mentions}`、`{window_start}` 只有那一刻知道），在 confirm service 裡
重組一定會分岔。所以把成品直接存起來，不另外開欄位 ——
它本來就是「這個窗口的一段文字」，而那張表的唯一鍵正好也幫它去重。

⚠ **按鈕與催促文案都要換字**：
- 按鈕 `我已確認` → **`我已知悉`**（那一窗沒有交接可以「確認」）
- 催促 `REMIND_TO` → **`REMIND_TO_NO_HANDOVER`** —— 沿用的話會寫成
  「上一班的交接還沒確認」，下一班會回頭去找一份不存在的東西

⚠ **兩班都沒人就整個不啟動**：既有邏輯本來就不發那則通知
（沒有收件人），`startNoHandoverAck()` 也在 `blank($users)` 時短路。

### ⚠ 「名單是空的」≠「每個人都按了」

兩者的 `waiting` 都是空陣列。混在一起會在**名單根本是空的**時候印出
「全員已知悉」—— 那是在宣告一件沒發生過的事。名單空掉的路徑真的存在
（`removeStalePending()` 把人全移光），那時什麼都不印才對，
由排程把它收成 `NO_NEXT_STAFF`。`ackSection()` 與 `toSection()` 都先問
`total < 1`。

## 修改已經發出去的交接內容（2026-12-06 追加）

> 需求方：「如果交接的人發出訊息後，要修改裡面的內容怎麼辦？
> 因為現在只能補充不能修改」

### ⚠⚠ 在這之前，編輯是被靜靜丟掉的

Telegram 的編輯事件 payload 是 **`edited_message`，不是 `message`** ——
而 `ShiftHandoverService::detect()` 只讀後者。所以同仁改了那句話之後：
**note 停在舊內容、話題裡那則訊息已經是新的，兩邊對不起來而且沒有任何人
會發現**。（`isFromSupportChat()` 本來就認得 `edited_message.chat.id`，
所以事件有進到支援群組那一支，只是沒有人接。）

⚠ **另開 `detectEdit()`，不要塞進 `detect()`**：那一支的語意是
「有人發言 ＝ 這一班交接了」，而編輯**不該**把一個還沒交接的窗口標成
已交接 —— 他改的是更早以前的某一句。

⚠ **用 `message_id` 直接反查 note，不必再認一次人**：Telegram 只讓人編輯
自己發的訊息，所以改的一定是當初打那句話的人。查不到就代表那一則不是
我們收進來的交接內容（系統自己發的通知、或功能上線前就有的訊息）——
不處理才是對的。

### 三題裁示

| 題目 | 決定 |
|---|---|
| 總覽怎麼反應 | **自動重新總列一版**（舊那則標「已由第 N 版取代 ↓」）|
| 已經確認之後才改 | **退回待確認，兩邊重跑一次** |
| 要不要留原文 | **只標記「（已修改）」**，不留原文 |

### ⚠⚠ 已確認之後才改 → 確認紀錄要整批清掉

下一班按「我已確認」時，他確認的是**當時那份內容**。內容被改了卻留著
那筆紀錄，系統記著的「他確認過」就是**假的** —— 而那正是這整套流程
要防的事。

所以 `clearForHandover()` **連已經按過的一起刪**，跟
`removeStalePending()` 相反：
- `removeStalePending()`＝「這個人不該再被要求了」→ 保留他按過的事實
- `clearForHandover()`＝「這份內容變了，所有人都要重看一次」

⚠ 清名單與清 `*_confirmed_at` 要在**同一個 transaction** ——
只做一半的話，總覽會印出「已確認」但名單是空的。

### ⚠ 兩種狀態不重新總列

| 狀態 | 為什麼不發新版 |
|---|---|
| `NONE`（還沒總列）| 盤點還在跑、或說要補的還沒補完。這時總列出來是一份還沒完成的交接，而他補完本來就會總列 |
| `SUPPLEMENTING`（補充中）| 那一則現在是「✏️ 補充中」＋`[補充完了]`，**重發新版會把他踢出補充模式**，他接著按下去就打到一個過期的狀態。他本來就會按「補充完了」，那時才總列，編輯一樣會被帶進去 |

⚠ `NOTE_KIND.NOTICE`（「上一班沒人」那則系統通知）**不處理**：
它不是交接內容，而且那一窗的確認是掛在通知本身上，重發總覽會把它蓋掉。

### ⚠ 「請重新確認」那一句要從資料推導

總覽那一則每次有人按按鈕都要 `editMessageText` **整則重組**，
臨時旗標一重組就沒了（同 `buildQuestionText()` 當初踩過的坑）。
所以條件是 `summary_version >= 2` **且**「這個窗口有任何一句 `edited_at`
不是 null」（`hasEdited()`）。第 1 版不印 —— 那時還沒有人確認過，
談不上「重新」確認。

### ⚠ 時間維持原本發出的時間

總覽那一行的時間**不要換成編輯時間**：交接要回答的是「這件事是什麼時候
講的」，換掉會讓一句 13:02 講的話看起來是 14:30 才交接的。

### 做不到的：刪除

Telegram **不會**為「使用者刪掉自己的訊息」送 webhook（只有 Bot 自己刪
才知道）。所以同仁把交接那句刪掉，系統無從得知，總覽會留著那一句。
這是平台限制，不是漏做 —— 要改只能請他改成空白或補一句更正。

## 誰可以按

| 按鈕 | 誰按才算 | 別人按了 |
|---|---|---|
| `[確認無誤]` `[我要補充]` `[補充完了]` | 打這份交接的人（`handed_by_user_id`）| 跳「這份交接不是您打的」 |
| `[我已確認]` | 下一班當天排班的**任何一位**（但每位都要按過才收工）| 跳「您不是這一班的接手人」 |

⚠ 比 `user.telegram_user_id`，**不比顯示名稱**（名稱隨時可以改）。

⚠ **主管不能代按**：「下一班確認了」要能代表「接手的人真的看過了」，
代按會讓這個保證失效。主管看到卡住可以去催人 —— 那正是第 3 次 tag 他的用意。

⚠ **冪等**：Telegram 會重送 callback，同仁網路慢時也會連點。
每一支都先看 `confirm_status` 是不是預期的那一個，不是就什麼都不做 ——
再跑一次會把下一班名單重建、把已經按過的紀錄洗掉。

⚠ `handleCallback()` **刻意不吃 `$messageId`**（跟隔壁幾支不一樣）：
要編輯的一律是 DB 記著的 `summary_message_id`（目前這一版）。
用按鈕所在那一則的話，萬一按到舊版就會把舊版改成新狀態，
話題裡於是有兩則都寫著「等下一班確認」。

## Webhook 的 `answerCallbackQuery` 順序相反

隔壁幾支都是**先**回應再處理（停掉轉圈）。這一支是**後**回應 ——
它要把 service 判斷出來的那句話（「您不是這一班的接手人」
「還沒看到您補充的內容」）跳給按的人看，而
`answerCallbackQuery` **一次 callback 只能回一次**。先回一個空的就再也
補不上那句話，按的人只會看到按鈕沒反應。代價是轉圈多轉一下。

## 催促

掛在既有的 `shift:handover-remind`（已經 `everyMinute()`），
加第三段 `remindUnconfirmed()`。

| 規則 | 值 |
|---|---|
| 間隔 | 10 分鐘（設定頁可改，下限 5） |
| 上限 | **沒有** |
| 升級 | 第 3 次起連主管一起 tag（主管名單要把當事人自己剔掉）|
| 對象 | `WAIT_FROM` 催上一班、`WAIT_TO` 催還沒按的那幾位 |
| 例外 | 下一班沒人排班 → `NO_NEXT_STAFF`，不催 |

⚠ **催促另發一則、`reply_to` 總覽那一則、不帶按鈕。**
按鈕只有一顆、永遠在總覽那一則上 —— 每催一次多一顆的話，話題裡會有
十幾顆長得一樣的 `[我已確認]`，而只有一顆連著正確的狀態。

⚠ **發新的之前先撤掉上一則**（`confirm_remind_message_id` ＋ 新加的
`SupportGroupService::deleteMessages()`）。沒有上限的催促不收拾，
一個晚上就是幾十則。撤不掉不當成錯誤 —— Telegram 只讓 Bot 刪 48 小時內
自己發的訊息，為了收拾舊提醒而讓新提醒發不出去是把順序弄反了。

## ⚠ 稽核（照 PROMPTS.md 逐項核對）抓到的四件

功能寫完之後照「完成前自我檢核」重走一次，抓到四個**真的會出事或違反規範**的：

### 1. `confirmByNextShift()` 寫兩張表卻沒有 transaction

標完這一位之後若剛好是最後一位，還要把窗口收掉（`shift_handover`）。
只寫到一半的話，名單上每一位都確認了、`confirm_status` 卻還停在
`WAIT_TO` —— 下一輪催促會因為「沒有人在等」而把它判成 `NO_NEXT_STAFF`，
變成**「全員都按了卻記成下一班沒人」**。已包進 `DB::transaction()`。

### 2. 催促先撤舊訊息再送新的，送失敗就一則都不剩

`removePreviousRemind()` 原本在 `send()` **之前**。送失敗的那一刻
（Telegram 掛掉、話題被刪）話題上一則催促都沒有，而這個催促**十分鐘才來
一次** —— 中間那段時間沒有人知道還欠一個確認。改成**送成功才撤舊的**，
最壞只是短暫出現兩則。順帶：送失敗時 `confirm_remind_message_id`
不要覆蓋成 null（舊的那則還在話題上，下次才撤得掉）。

### 3. 同一輪催促把待確認名單撈了兩次

`pendingMention()` 與 `managerMention()` 各自 `getByHandover()`。
改成 `remindOne()` 撈一次傳下去 —— `managerMention()` 要的「剔掉誰」
跟「要 tag 誰」本來就是同一份名單。

⚠ **刻意不做 memo 快取**：這張表是**會變動的**（`markConfirmed()` 之後
`refreshSummary()` 要讀到新值），memo 會發回舊資料。
`ShiftHandoverReviewService` 的 `$owners`／`$managers` memo 可以存在，
是因為那兩份在一次請求裡不會變。

### 4. 驗證界限硬寫在 Request 裡

PROMPTS 的「有 Request：補驗證檔（`app/Http/Requests/*`、`config/rules.php`）」
—— 而隔壁 `AUTO_REPLY_RESUME_MIN/MAX_MINUTES` 正是同一種東西。
改成 `config('rules.HANDOVER_REMIND_MIN_MINUTES')` ／ `MAX`，
**兩條催促共用同一組**（`interval_minutes` 與 `confirm_interval_minutes`
面對的是同一件事：沒有上限的催促）。

⚠ 錯誤訊息也一起改成 `:min`／`:max` 參數（照 `resume_minutes_range` 的做法）
—— 硬寫數字的話，改了界限而忘記改文案，**介面會說一套、驗證擋另一套**。

### 5. 編輯功能的兩件（2026-12-06 第二輪稽核）

**① `applyEdit()` 的文字更新在 transaction 外面**

原本是「先改文字 → 再進 transaction 清確認紀錄」。中間失敗就會留下
**新的內容配上舊的「已確認」** —— 而那正是這個功能存在的理由
（大家確認的是改之前那一份）。改成兩張表的寫入包在同一個 transaction，
並把「要不要重發」的判斷（`shouldRepublishAfterEdit()`）提到前面算好。

⚠ **`publishSummary()` 刻意留在 transaction 外**：它會打 Telegram API，
把一次 HTTP 往返關在 transaction 裡等於整段期間都握著鎖。

**② 總覽把 `shift_handover_note` 查了兩次**

`notesSection()` 撈全部 note，`revisedNotice()` 又下一次 `EXISTS`
問「有沒有哪一句被改過」。改成 `buildSummaryText()` 撈一次傳給兩邊，
`hasEdited()` 這支 repository 方法因此沒人用了，一併移除（不留死碼）。

✅ 用 `DB::enableQueryLog()` 驗過：組一次總覽 **3 次查詢**
（note／gap／confirmation 各一次），note 表從 2 次降到 **1 次**。

### 6. 死碼掃描（2026-12-06 第三輪）

工作區乾淨、沒有待修的行為問題，所以這一輪改掃**死碼與拼錯的文案 key**
（兩者都不會報錯，只會安靜地失效）：

| 檢查 | 結果 |
|---|---|
| `$this->text('KEY')` 用到的 26 個 key 是否都存在 | **全部對得上**（拼錯會靜靜變成空字串，整行訊息消失）|
| 未使用的 `use` import | 無 |
| 沒人呼叫的 private method | 無 |
| 注入了卻沒用到的相依 | 無 |
| 沒人呼叫的 repository 方法 | **1 個 → 已移除** |

移除的是 `ShiftHandoverRepository::findBySummaryMessageId()` ——
當初照著隔壁 `findByReviewMessageId()` 的樣子寫的，想留給「引用總覽來補
內容」那條路；但最後的設計是**按鈕 ＋ 直接打字**，那條路根本不存在。

⚠ 掃描時有 10 個文案 key 被報成「定義了沒用到」，那是**誤報** ——
它們是透過變數取的（`$this->text($template)`／`$textKey`／`$headerKey`），
regex 只抓得到字面量。逐一確認過每一個都有字面量傳進去。

## ⚠⚠ 上線後抓到的真 bug（v4.32，2026-12-07）

> 需求方回報：「如果我**前一天班**跟下一班都是同一個人的話，
> 再按按鈕時，按下會沒反應」
> 追加貼出實際訊息 —— 那是「上一班沒人」那一則，而且寫著
> `⏳ 還等：@mei72163`，**他明明在名單裡**。

查出來是**兩個獨立的錯**。第二個才是他真正踩到的。

### ⚠⚠ 主因：「列進名單」與「按下去認人」依據的欄位不一樣

| 動作 | 依據的欄位 | 出處 |
|---|---|---|
| 列進待確認名單、`@` 他 | **`telegram_username`** | `UserRepository::getMentionableByIds()` |
| 按下按鈕時認人 | **`telegram_user_id`** | `confirmationFor()`（第一版）|

只填了 Telegram 帳號、但**從來沒私訊過機器人綁定**的同仁，
`telegram_user_id` 是 null：

- 進得了名單、訊息上 `@` 得到他（所以畫面看起來完全正常）
- **按下去永遠比不中**（`(int) null` 是 0）→ 被判成「您不是這一班的接手人」

### ⚠ 為什麼「同一個人」時特別明顯

兩支認人的**失敗方向是相反的**：

| 按鈕 | 認不出人時 | 結果 |
|---|---|---|
| `[確認無誤]`（上一班）`isOwner()` | **放行** | 按得動 |
| `[我已確認]`（下一班）`confirmationFor()` | **擋下** | 按不動 |

同一個人身兼兩班時，他會直接體驗到「第一顆按得動、第二顆按不動」——
需求方說的「再按按鈕時沒反應」就是第二顆。

### 修法：兩支都走 `StaffIgnoreService::matchUserId()`

那是這個專案認 Telegram 身分的**唯一標準做法**：
**ID 優先 → username 退路 → 命中之後把 ID 回填**。
`ShiftHandoverService::detect()` 用的就是它 —— 我當初自己手刻了一份弱化版。

⚠ 回填是關鍵：第一次靠 username 認出來之後 `telegram_user_id` 就寫進去了，
之後走 ID 那條，他改 username 也還認得。**同仁不需要做任何事。**

⚠ `isOwner()` 也改成走同一支，而且認不出來時**改成擋下** ——
不會造成「永遠按不動」，因為 `handed_by_user_id` 本來就是
`detect()` 用同一支 `matchUserId()` 認出來寫進去的，交接人必定認得出來。

### ⚠ 另一個獨立的錯：下一班名單查錯日期

> 需求方回報：「如果我**前一天班**跟下一班都是同一個人的話，
> 再按按鈕時，按下會沒反應」

`nextShiftUsers()` 當初寫成用 `$handover->date` 去查下一班的排班。
**那是「上一班」回訊開始的那一天**，不是交接那一天：

| 窗口 | `date` | `window_start` | 下一班排班掛在 |
|---|---|---|---|
| 早班→午班 | 今天 | 今天 13:00 | 今天（剛好一樣，**所以看不出錯**）|
| 午班→晚班 | 今天 | 今天 18:00 | 今天（同上）|
| 晚班→大夜 | 今天 | 今天 23:00 | 今天（同上）|
| **大夜班→早班** | **昨天** | **今天 08:00** | **今天** ← 錯在這一窗 |

大夜班 23:00 開始、**隔天** 08:00 才跟早班交接 —— 用 `date` 會去查
**昨天的早班**，撈到的是別人或沒有人。需求方說的「前一天班」就是大夜班。

⚠ **四個窗口裡只有一個會錯**，所以測前三個完全看不出問題 ——
這也是它能上線的原因。

### 一個錯誤、三層後果

1. **待確認名單建給錯的人** → 真正接手的人按「我已確認」會被
   `confirmationFor()` 判成不在名單裡；名單空的話連按鈕都不會出現
2. **「上一班沒人」那條路也吃這一支**（`startNoHandoverAck()`）——
   而大夜班沒人正是這套流程最常遇到的那一窗
3. **每一輪催促的 `syncPendingRoster()` 也吃它** → 會把**正確的人**
   當成「已經不排這一班」移出名單，**越催越錯**

### ⚠ 既有程式一直是對的，是我抄錯了半個理由

`ShiftHandoverService` 的每一處（502／513／682 行）查「下一班有誰」
都用 `$handover->window_start->format('Y-m-d')`。

`date` 要用在**上一班**（大夜班的排班確實掛在前一天，欄位註解說的就是
這件事）—— 我把那個理由套到了下一班身上。**查哪一班就用哪一班的那一天。**

### 順手補的防護：按鈕不可能再「沒反應」

`answerCallbackQuery()` 排在 service 之後（為了把判斷結果跳給按的人看），
所以 **service 一丟例外就會跳過它，按鈕永遠轉圈** —— 外層的 try/catch
只寫 log，使用者看到的就是「按下去沒反應」。

現在 webhook 自己接住例外：轉圈一定會停、跳一句
`ACTION_FAILED`，log 裡留 `callback_data` 與按的人（沒有這兩個，
線上出事只能用猜的）。

### 已知並接受的一項

`firstOrCreateNote()` / `firstOrCreateFor()` 用 `firstOrCreate()`，
它底下是 `SELECT *`，嚴格說違反「禁止 `*`」。**刻意保留**：
- 沿用同一家族 `ShiftHandoverRepository::firstOrCreateWindow()` 的既有寫法；
- 兩支都是**走唯一索引的單列查詢**，欄位也只有七八個；
- 改成 `insertOrIgnore` 要自己補 timestamps 又拿不到 Model，
  為了一個小查詢引進兩個新的出錯點不划算。

## 設定

放在「通知設定 → 班表通知 → 班別交接」**同一張表單**（它是交接的第三層，
分家的話調間隔的人得在兩個卡片之間找），但**開關獨立**：

| key | 預設 | 說明 |
|---|---|---|
| `handover_confirm.enabled` | `true` | 總開關 |
| `handover_confirm.interval_minutes` | `10` | 沒按時每隔幾分鐘再催（下限 5）|

⚠ 開關要能單獨關：這一層**兩邊都催**而且沒有上限，比前兩層更會吵。

## 檔案

**新增**
```
database/migrations/2026_12_06_000001_create_shift_handover_note_table.php
database/migrations/2026_12_06_000002_create_shift_handover_confirmation_table.php
database/migrations/2026_12_06_000003_add_confirm_to_shift_handover_table.php
app/Models/ShiftHandoverNote.php
app/Models/ShiftHandoverConfirmation.php
app/Repositories/ShiftHandoverNoteRepository.php
app/Repositories/ShiftHandoverConfirmationRepository.php
app/Services/ShiftHandoverConfirmService.php
```

**修改**
```
app/Models/ShiftHandover.php                                欄位、casts、notes/confirmations 關聯
app/Repositories/ShiftHandoverRepository.php                COLUMNS、findCollectingForShifts、getDueForConfirmRemind、findBySummaryMessageId
app/Services/ShiftHandoverService.php                       收第一則與補充、盤點關閉時發動總列
app/Services/ShiftHandoverReviewService.php                 三個收尾點接手總覽
app/Services/SupportGroupService.php                        deleteMessages()
app/Services/AppSettingService.php                          兩個新 key
app/Services/NotificationSettingService.php                 設定區塊與存檔
app/Http/Controllers/Webhook/TelegramWebhookController.php  hc: 前綴（answerCallbackQuery 在後）
app/Http/Requests/Notification/UpdateShiftHandoverRequest.php
app/Console/Commands/ShiftHandoverRemindCommand.php         第三段催促
config/constants.php                                        HANDOVER_CONFIRM
resources/views/admin/notification/index.blade.php
public/js/notification-setting.js
resources/lang/{tw,cn,en}/notification.php
config/changelog.php                                        v4.30
```

`config/permissionMap.php` 不動 —— 設定沿用既有的 `notification.manage`，
Telegram 側沒有新的後台介面。

## 驗證（2026-12-06，dev 庫）

migration 跑完後查過，三張表都對：

| 項目 | 結果 |
|---|---|
| `shift_handover_note` | 欄位齊；`shift_handover_note_message_unique(shift_handover_id, message_id)` 去重鍵在 |
| `shift_handover_confirmation` | `shift_handover_confirm_user_unique` ＋ `confirm_pending_index` 在 |
| `shift_handover` 新欄位 | 9 欄齊，`summary_version` / `confirm_status` / `confirm_remind_count` 預設 0 |
| 外鍵刪除規則 | note→handover `CASCADE`、note→user `SET NULL`、**confirmation→user `CASCADE`**（刻意）、`from_confirmed_by` `SET NULL` |
| 索引 | `shift_handover_confirm_due_index(confirm_status, confirm_last_reminded_at)` 在 |

第四張（`edited_at`）也跑了：`datetime NULL=YES`，位置在 `kind` 之後。
`findByMessageId()` 實跑無誤 —— 這也順帶證明
`NoteRepository::COLUMNS` 跟實際欄位對得起來（列錯欄位的話那支 select 會噴）。

按鈕組裝實跑過：`hc:cf:7` / `hc:sp:7` / `hc:ct:7`，形狀是「列的陣列」
（不是巢狀 `inline_keyboard`），長度遠低於 64 bytes。

⚠⚠ **但 dev 庫這三張表全都是 0 筆**（正式機才有真實資料） —— 這套流程在 dev 從來沒有真的跑過
一輪（需要排班 ＋ 交接話題 ＋ 有人在窗口裡發言）。所以驗到的是
**程式層**：DI、SQL、按鈕形狀、文字分流、短路條件。
**總覽的實際排版、四顆按鈕的互動、編輯觸發重新總列，都還沒有真的看過。**
上線後第一個交接窗口要盯著。

⚠ **dev 庫跟正式機是兩個庫**（這個專案不在 team-mcp-king 範圍，
見 [[project_not_in_mcp]]）—— 正式機的狀況要問需求方。

## ⚠⚠ v4.30 已經上線（2026-12-06 需求方告知）

含「上一班沒人 → 我已知悉」與「編輯交接內容」在內，**四張 migration
與程式都已經在正式機上跑**。

這件事改變了後續每一次修改的性質：

| 之前（以為還沒上線） | 現在 |
|---|---|
| 稽核修正折進 v4.30 條目就好 | **每一次修正都要開新版號** —— 客服看過的 v4.30 不會再變 |
| 「使用者看不到差別」＝不必記 | **資料會記錯的修正一定要記** —— 他們已經可能踩到了 |

⚠ 我在前兩輪稽核時說「這些都是改在還沒上線的程式上，不另開版號」——
**那個前提是錯的**，需求方更正後補了 v4.31。往後動這個功能一律先確認
正式機跑到哪一版，不要預設「還沒上線」。

## 待辦

- [x] `php artisan migrate`（dev 四張都跑了並驗過）
- [x] 正式機 migration 與部署（需求方 2026-12-06 確認已上線）
- [x] `php artisan optimize`（改了 `config/constants.php`）
- [ ] ⚠ **第一個交接窗口要盯著看**：dev 庫的
      `shift_handover` / `_note` / `_confirmation` **全都是 0 筆**
      （這套流程在 dev 從來沒跑過），所以總覽排版、四顆按鈕的互動、
      編輯觸發重新總列**都只驗到程式層，沒有真的跑過一輪**
- [ ] 觀察催促頻率：這一層兩邊都催而且沒有上限，覺得吵就在設定頁調大間隔

## 相關

- [[shift-handover-topic]] —— 交接本體（有沒有打、催到完成）
- [[handover-gap-review]] —— 漏項盤點（一問一答、留下紀錄）
- [[scheduling]] —— 班表與回訊時間
