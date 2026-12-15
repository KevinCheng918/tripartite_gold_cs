# 備忘錄（Memo）

> **狀態：已實作（v4.35，2026-12-15）。待跑 migration（3 張，第 3 張是「每月」）。**

## 清單與提醒篩選（2026-12-15）

- `resources/views/admin/memo/index.blade.php`、`partials/form-modal.blade.php`、`public/css/memo.css` 整合搜尋、新增與分頁工具列，卡片依序呈現提醒、摘要與操作，手機使用單欄。新增與編輯視窗將提醒方式和對應欄位分組。
- `public/js/memo.js` 依各分頁目前的搜尋及建立者查詢結果，統計全部、單次、固定與不提醒的筆數。切換類型在前端完成，停用建立者的卡片仍依原設定分類並標示停發。搜尋回應只採用各分頁最後一次請求。
- `resources/lang/{tw,cn,en}/memo.php` 新增 `all_types`。使用獨立 Blade 測試頁與模擬資料驗證分頁及表單切換。

## 需求（2026-12-15）

> 「我要做一個功能是備忘錄，那我要像文件區一樣，自己有自己的備忘錄，
> 然後管理者可以看得到大家的備忘錄，備忘錄可以放文字、圖片，還可以設定提醒，
> 提醒部分可以設定單次提醒、固定時間提醒、不提醒，還可以設定被提醒的人，
> 例如：Ａ客服可以設一個備忘錄，每天提醒Ｂ要做什麼，被提醒人可以多選」

## 四題裁示（2026-12-15）

| 題目 | 決定 |
|---|---|
| 提醒從哪裡發 | **Telegram 私訊**（沿用 `StaffDmService`，跟其他通知一致）|
| 固定提醒的週期 | **每天／每週幾**（可複選星期）|
| 被提醒人看不看得到備忘錄 | **看不到** —— 只收得到提醒訊息 |
| 管理者能不能改別人的 | **只能看** |

## 可見範圍

| 身份 | 看得到 |
|---|---|
| 建立者 | 自己的全部 |
| 有 `memo.view_all` 的人（主管）| 全部，**唯讀** |
| 被提醒人 | **看不到**（只收私訊）|

⚠ **權限走 keyword 不寫死 `isAdmin()`**：`memo.view`（進得了這一頁）、
`memo.view_all`（看得到別人的）。寫死的話，哪天要讓組長也看得到就得改程式
（這個專案的既有原則，見 [[feedback_permission_via_rbac]]）。

⚠ **只擋畫面擋不住**：備忘錄的網址只有一個 id，編輯／刪除／看單筆的 API
每一支都要再問一次「這是不是我的」——
唯讀的人連 `ajax-update` 都不該打得進去。

## 資料結構

### `memo`

| 欄位 | 型別 | 說明 |
|---|---|---|
| `user_id` | FK `user`，`cascadeOnDelete` | 擁有者 |
| `title` | `string(100)` | |
| `content` | `text` nullable | 純文字 |
| `images` | `json` nullable | `[{path, name}]`，**跟公告範本同形狀** |
| `remind_type` | `tinyInteger` | 0=不提醒 1=單次 2=固定 |
| `remind_at` | `dateTime` nullable | 單次用 |
| `remind_time` | `string(5)` nullable | 固定用，`HH:mm`（跟 `shifts.reply_start_time` 同型別）|
| `remind_weekdays` | `json` nullable | 固定用；null ＝ 每天 |
| `sent_at` | `dateTime` nullable | 單次：發過了沒 |
| `last_reminded_at` | `dateTime` nullable | 固定：上次發的時間（**同一天只發一次**靠它）|

⚠ `user_id` 用 `cascadeOnDelete` 而不是本專案慣用的 `nullOnDelete`：
備忘錄是**個人工作筆記**，擁有者沒了就沒有歸屬。留 `user_id = null` 的話，
它會變成一筆誰都不是主人、卻還會照常發提醒的孤兒。

⚠ 但帳號是**軟刪除**的（`deleted_at`），cascade 只在真的 `DELETE` 時觸發 ——
所以停用／離職的人的備忘錄**還在、提醒也還會發**。要停得另外判斷，
見下面「發送前要再確認一次」。

### `memo_recipient`（被提醒人，多選）

`memo_id` FK cascade ＋ `user_id` FK cascade ＋ `unique(memo_id, user_id)`。

⚠ 用關聯表不用 JSON 欄位：要能「查某個人被誰設了提醒」（之後做
「提醒我的」或稽核時會用到），而 JSON 欄位在 MySQL 5.7 上
`whereJsonContains` 不保證可用 —— 這個專案已經為同一件事繞過路
（見 `TaskRepository::getForAssigneeQuery()` 的註解）。

## ⚠⚠ 固定提醒：同一天只能發一次

排程每分鐘跑。條件若只寫「現在時間 ≥ `remind_time`」，09:00 的提醒會從
09:00 一路發到午夜 —— **每分鐘一則**。

判斷必須是「**今天還沒發過**」：`last_reminded_at` 的日期 ≠ 今天。

## ⚠⚠ 星期要明確定義，不然會差一天

`remind_weekdays` 存 **ISO-8601**（1=一 … 7=日），比對用
`Carbon::dayOfWeekIso`。

⚠ **不要用 `dayOfWeek`** —— 那個是 0=星期日，兩套混用的結果是
「選星期一，結果星期日發」，而且只有週末才看得出來。

## ⚠⚠ 被提醒人收不收得到，要在選人的時候就講

這個專案 2026-12-07 才踩過一模一樣的坑（見 [[handover-confirm]]）：
**「列進名單」用 `telegram_username`，「實際送達」卻要 `telegram_user_id`**
—— 沒私訊過機器人綁定的人，看起來設定好了，其實永遠收不到。

所以選被提醒人的下拉**只列收得到私訊的人**，或至少把沒綁定的標出來並
擋住儲存。設定的人要在**設定當下**就知道，而不是等對方三個月後說
「我沒收到過」。

## ⚠ 發送前要再確認一次

排程撈到該發的之後，送出前還要過一次：

- 被提醒人**還在職、還是啟用狀態**嗎（帳號軟刪除後 cascade 不會觸發）
- 建立者還在嗎（他離職了，他設給別人的每日提醒要不要繼續？見待釐清）

## 流程

```
備忘錄頁（兩個分頁，比照文件區）
├─ 我的備忘錄     ← 自己建的，可增刪改
└─ 全部備忘錄     ← 需要 memo.view_all，唯讀，可依人員篩選

每分鐘 memo:remind
├─ 單次：remind_at <= now 且 sent_at 是 null  → 發送 → 寫 sent_at
└─ 固定：今天是指定的星期（或每天）
          且 now 的時間 >= remind_time
          且 last_reminded_at 不是今天        → 發送 → 寫 last_reminded_at
```

## 檔案（預估）

**新增**
```
database/migrations/..._create_memo_table.php
database/migrations/..._create_memo_recipient_table.php
app/Models/Memo.php
app/Models/MemoRecipient.php
app/Repositories/MemoRepository.php
app/Services/MemoService.php
app/Http/Controllers/Admin/MemoController.php
app/Http/Requests/Memo/StoreMemoRequest.php
app/Http/Requests/Memo/UpdateMemoRequest.php
app/Http/Resources/MemoResource.php
app/Console/Commands/MemoRemindCommand.php
resources/views/admin/memo/index.blade.php
public/js/memo.js
public/css/memo.css
```

**修改**
```
routes/web.php                     memo 的 ajax- 路由（⚠ 改 routes 要跑 artisan optimize）
config/permissionMap.php           memo.view / memo.create / memo.view_all（⚠ 要跑 artisan optimize）
config/constants.php               MEMO（提醒類型、星期定義、圖片上限、文案）
config/rules.php                   標題長度、圖片上限
app/Console/Kernel.php             memo:remind 每分鐘
resources/lang/{tw,cn,en}/memo.php 新語系檔
resources/views/layouts/*          側邊選單加一項
config/changelog.php               新版號
```

## 四題追加裁示（2026-12-15）

| 題目 | 決定 |
|---|---|
| 提醒要不要帶圖 | **帶圖** —— 被提醒人看不到備忘錄本身，不帶圖那些圖對他等於不存在 |
| 錯過的提醒 | **當天內補發，跨日不補**（昨天的提醒今天才發只會造成誤解）|
| 沒綁定 Telegram 的人 | **列出來但標「未綁定」，而且擋住儲存** |
| 離職（停用） | **建立者停用 → 整則停發並在清單標示；被提醒人停用 → 只跳過他** |

## ⚠ 發送端的兩個既有限制（查出來的，不是設計選擇）

### 1. 「收得到私訊」有兩個條件，而且**管理者一律收不到**

`StaffDmService::canDm()`：

```php
return filled($user->telegram_user_id) && (bool) $user->telegram_dm_ready;
```

所以「綁定過」不等於「收得到」—— 還要 `telegram_dm_ready`
（真的私訊過機器人一次）。被提醒人的下拉直接用
`UserRepository::getDmCandidates()`，它給的正是這份名單。

⚠ **那支刻意排除管理者**（`level > ADMIN`，需求方 2026-10-06 的決定：
「管理者不在收件人之列」），所以**管理者帳號不能被設成被提醒人** ——
下拉裡本來就不會有他。主管／老闆不受影響（level 2 以下才被排除）。

### 2. 私訊要帶圖的話，得替 `StaffDmService` 加一支

現在只有 `sendToUserIds($userIds, $text)`，沒有送圖的。

⚠ **不能繞過它直接用 `TelegramBotService`**：那一層沒有
①綁定檢查 ②管理者排除 ③**把 `message_id` 記進 `dm_message`**。
少了第三點，這些圖片私訊**永遠清不掉** ——
而「私訊清除」是給「同仁手機或帳號被人看到」用的功能
（見 [[staff-dm-wipe]] 的說明），漏掉圖片等於那道防線有一個洞。

## 相關

- [[shared-file]] —— 個人／共用的可見範圍模型，這一版照抄
- [[scheduled-reminder]] —— 既有的預約提醒（走群組話題、只支援單次，跟這個不同）
- [[handover-confirm]] —— 「列名單用 username、送達要 user_id」那個坑的出處


## 實作後的驗證（2026-12-15）

| 項目 | 結果 |
|---|---|
| DI（Service／Repository／Controller／Command）| ✓ 全數可解析 |
| 路由 | ✓ `index` / `ajax-mine` / `ajax-all` / `ajax-store` / `ajax-update` / `ajax-destroy` |
| 權限 keyword | ✓ `memo.view`、`memo.view_all` 進得了 permissionMap |
| 排程指令 | ✓ `memo:remind` 註冊成功 |
| 三語系鍵（63 個）| ✓ tw／cn／en 完全同步，permission 語系也同步 |
| JS 語法 | ✓ |

### 提醒判斷實跑（以 2026-12-15 09:30，ISO 星期 2 為基準）

| 設定 | 結果 | 期望 |
|---|---|---|
| 每天 09:00 | true | true（已過，當天補發）|
| 每天 10:00 | false | false（還沒到）|
| 週二 09:00 | true | true |
| 週一 09:00 | false | false |
| 週六日 09:00 | false | false |
| 時間格式壞掉（`abc`）| false | false，**而且不丟例外** |

⚠ 寫這個測試時我自己先踩了一次 ISO 的坑：以為 2026-12-15 是星期一，
其實是**星期二**。這正是文件裡那條「不要用 `dayOfWeek`」要防的那種差一天
——連寫測試的人都會記錯，何況是讀程式的人。

## 待辦

- [ ] `php artisan migrate`（`memo`、`memo_recipient` 兩張）
- [x] `php artisan optimize`（改了 routes／permissionMap／constants）
- [ ] 勾權限 `memo.view` 給所有客服、`memo.view_all` 給主管
- [ ] ⚠ **實際建一則測試**：dev 庫沒有資料，提醒的**私訊送達**（含圖片）
      與整個頁面的互動都還沒真的跑過，驗到的是程式層


## 上線當天抓到的三件（2026-12-15）

### ⚠⚠ 1. `user_id` 根本沒寫進去 → 新增必定失敗

`MemoService::create()` 收了 `$userId`，卻只把 `attributesFrom()` 的結果
丟給 `create()` —— 而那一支**不含 `user_id`**。欄位是 NOT NULL，
所以「新增備忘錄」一按就 500。

⚠ 修法是**在 `create()` 補上**，不是放進 `attributesFrom()` ——
那一支是新增與編輯共用的，放進去的話**編輯一次就等於把備忘錄送給別人**。

### 2. 刷新會「空白閃一下」（需求方回報）

進頁面後才發 ajax，那一趟往返期間清單是空的。

⚠ 空白的主因是**往返本身**，不是後端慢（查詢十幾毫秒）。照
`TaskBoardController::index()` 的做法，把首屏資料跟著 HTML 一起送
（`data-initial`），前端直接畫 —— 第一次進頁面**完全沒有 ajax**。

⚠ 之後的重載（搜尋、存檔後）放**骨架卡**。用跟卡片同高的灰塊而不是
spinner：清單高度不會在資料到的那一刻跳一下，視覺上才不像「閃」。

⚠ 首屏那一份是用**預設條件**產生的，所以只有在「沒有關鍵字」時能用 ——
否則會把搜尋結果蓋回全部。而且**只能用一次**，之後一定要拿最新的。

### ⚠⚠ 3. 改了固定提醒的時刻，當天不會依新時間發

`last_reminded_at` 是「同一天只發一次」的依據。09:00 那則發過之後把時間
改成 15:00，`getRepeatCandidates()` 就撈不到它 ——
**使用者剛親手改成 15:00，15:00 卻什麼都沒發生。**

修法：`update()` 時若**排程真的變了**就把 `last_reminded_at` 清掉
（`scheduleChanged()`）。

⚠ **只在排程變了才清**。無條件清的話，改個錯字就會把今天已經發過的
再發一次 —— 編輯內容不該重新通知。

⚠ 星期要**排序後再比**：`[1,3]` 與 `[3,1]` 是同一個設定，
照原順序比會誤判成「改過了」而重發。

⚠ 已知的小代價：把 09:00 改成 08:00（已經過了的時刻）當天會補發一次。
那是「他剛改完排程」的合理結果，比完全沒反應好。

### 深色模式（需求方要求確認）

`memo.css` 裡 **12 處寫死的顏色全都有 `[data-theme="dark"]` 對應**；
blade 用到的 Bootstrap 元件（nav-tabs／input-group-text／form-select／
card-header／modal-content…）全站 `custom.css` 都有深色規則，逐一查過。

⚠ **縮圖叉掉鈕的白色圓底刻意維持白色**（才不會跟深色照片糊在一起），
並明寫 `filter: none` 讓叉叉不要跟著反白 —— 白底白叉等於整顆消失
（2026-12-05 在公告建檔踩過同一個坑）。


## 固定提醒加「每月幾號」（2026-12-15 追加）

> 需求方：「固定提醒現在有每天、每週，我還要一個每月」

兩題裁示：**選 31 號遇到小月改發當月最後一天**／**幾號可以複選**。

### ⚠⚠ 用 `repeat_mode` 明確分辨，不要再用「哪個陣列有值」去推

原本是「`remind_weekdays` 是 null 就代表每天」。再加一個
`remind_monthdays` 之後，那個推法會多出一個講不清的狀態：
**兩個都有值的時候算什麼？** 而那種資料只要寫壞一次就會永遠存在。

所以加 `repeat_mode`（1=每天 2=每週 3=每月），**用不到的那個陣列一律清成
null**（`attributesFrom()`）。

⚠ migration 要**回填既有資料**：`remind_weekdays` 是 null → 1、有值 → 2。
不回填的話它們會變成「週期是 null」的孤兒，提醒直接停掉而使用者什麼都沒改。

⚠ 前後端都要有「`repeat_mode` 是 null 當成每天」的退路，而且**兩邊要一致**
（`MemoService::matchesRepeatDay()` 與 `memo.js` 的 `repeatLabel()`）——
不一致的話畫面寫「每天」而實際不發，沒有人查得出來。

### ⚠⚠ 31 號在小月要夾到當月最後一天

需求方選的。嚴格照日期的話，**選 31 號的人一年有四個月收不到，
而且不會有人發現**。

```php
// MemoService::matchesMonthday()
if (min($day, $lastDay) === $today) { return true; }
```

⚠ **夾值在送出端做，不是存進來時就改掉** —— 他選的是「月底」，
存成 28 的話三月也會變成 28 號發。

⚠ 複選時可能有兩個號碼夾到同一天（2 月的 30 與 31 都變成 28），
但 `matchesMonthday()` 只回答「今天算不算」，所以不會因此多發一次。

### 實跑驗證（2026-12-15）

**夾值**（`matchesMonthday`，選 31 號）：

| 日期 | 當月天數 | 結果 |
|---|---|---|
| 2026-01-31 | 31 | ✓ 發 |
| 2026-02-28 | 28 | ✓ 發（夾到月底）|
| 2026-02-27 | 28 | 不發 |
| 2026-04-30 | 30 | ✓ 發 |
| **2028-02-29** | **29（閏年）** | **✓ 發** |
| 2028-02-28 | 29 | 不發 |

複選 [1,15] 在 3/1 與 3/15 都發、3/16 不發；
複選 [30,31] 在 2/28 只算一次；沒選任何號碼不發。

**驗證規則**：每天／每週一三／每月 1,15,31 都通過；
每週沒選星期、每月沒選日期、32 號、不存在的週期、固定但沒選週期 —— 全部擋下。
