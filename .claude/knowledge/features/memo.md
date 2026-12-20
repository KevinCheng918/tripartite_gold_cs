# 備忘錄（Memo）

> **狀態：已實作（v4.35，2026-12-15）。待跑 migration（3 張，第 3 張是「每月」）。**

## 卡片預覽與內容高度（v4.56，2026-12-20）

- 點卡片或「預覽」以清單已有的資料顯示完整純文字、圖片及提醒資訊。選取文字、編輯與刪除不觸發預覽。管理者的全部分頁維持唯讀，只有我的備忘錄可從預覽切換編輯。等待預覽的 hidden.bs.modal 後才開編輯視窗。
- 新增和編輯共用 `#memo-content`，支援 `field-sizing: content` 時依實際文字換行伸縮，其餘瀏覽器在開啟、輸入及調整視窗時以 scrollHeight 量測。長內容由對話框捲動。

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
| **管理者**（level = ADMIN）| 全部，**唯讀** |
| 被提醒人 | **看不到**（只收私訊）|

### ⚠⚠ 「看全部人的」刻意沒有 keyword（需求方 2026-12-15 裁示）

這是**這個專案唯一的例外**。[[feedback_permission_via_rbac]] 說的是
「一律用 permissionMap keyword + `can:`，不要寫死只有 admin 能用」，
而這一項需求方選了寫死。

理由：備忘錄是**私人筆記**，權限頁上勾錯一格等於把全公司的筆記開出去，
而那種事沒有人會發現。其他 `view_all`（例如
`staff_manage.consumable_view_all`）仍然是 keyword 式，**不要拿這一支當先例**。

| | 怎麼做 |
|---|---|
| `memo.view`（進得了這一頁）| keyword + `can:`，照舊 |
| 看全部人的 | **`admin` middleware**（`app/Http/Middleware/EnsureAdmin.php`）|

⚠⚠ **不要改成「在 `AuthServiceProvider` 定義一條回 `isAdmin()` 的 Gate」**：
那邊的 Gate 是**照 permissionMap 的 keyword 迴圈註冊**的，手寫一條同名的進去
會跟迴圈互相覆蓋（誰先誰後決定誰生效）—— 哪天有人把 keyword 加回
permissionMap，那條 keyword 會**安靜地不生效**，而權限頁上卻看得到那一格。
所以走 middleware，兩套完全不交會。

⚠ **`memo.view_all` 不要加回 permissionMap**：加回去的那一刻權限頁多一格勾選，
而路由擋的仍然是 `admin` —— 變成**勾了卻沒有用**，而勾的人以為開通了。
三份語系的 `permission.memo` 也都刻意只留 `view`。

⚠ 新增的 `admin` middleware 是**例外用的**，不是「管理者限定」的快捷方式。
新功能一律先問「這能不能做成 keyword」。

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
└─ 全部備忘錄     ← 管理者限定（admin middleware），唯讀，可依人員篩選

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
config/permissionMap.php           memo.view（⚠ 要跑 artisan optimize；看全部人的刻意不做 keyword）
app/Http/Middleware/EnsureAdmin.php  admin middleware（ajax-all 專用，⚠ 這是例外不是常態）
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
| 權限 keyword | ✓ `memo.view` 進得了 permissionMap（`view_all` 已移除，改 `admin` middleware）|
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

- [ ] `php artisan migrate`（`memo`、`memo_recipient`、`add_monthly_to_memo` 三張）
- [x] `php artisan optimize`（改了 routes／permissionMap／constants）
- [ ] 勾權限 `memo.view` 給所有客服（**「全部備忘錄」沒有權限可勾 —— 管理者自動有**）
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

## 「看全部人的」改成管理者限定（2026-12-15 裁示）

> 我問：`memo.view_all` 要維持 keyword 式（勾了就有）還是改成只有管理者？
> 需求方選：**改成只有管理者**。

這條**推翻了我原本照 [[feedback_permission_via_rbac]] 寫的那段註解**
（`config/permissionMap.php` 原本寫著「⚠ `view_all` 是『看得到別人的』，
不要寫成只有管理者能用」）—— 那條原則仍然成立，這一項是需求方指定的例外。

### 做法

| 檔案 | 改了什麼 |
|---|---|
| `app/Http/Middleware/EnsureAdmin.php` | 新增，`filled($user) && isAdmin()` 才放行，否則 `Log::warning` ＋ 403 |
| `app/Http/Kernel.php` | `routeMiddleware` 加 `'admin'` |
| `config/permissionMap.php` | 拿掉 `memo.view_all` keyword，註解改寫成「不要加回來」 |
| `routes/web.php` | `ajax-all` 的 `can:memo.view_all` → `admin` |
| `MemoController` | `hasPermission('memo.view_all')` → `isAdmin()`（兩處）|
| `resources/lang/{tw,cn,en}/permission.php` | 拿掉 `memo.view_all` 標籤 |

⚠ **為什麼要記 `Log::warning`**：被擋下來的如果是真的管理者
（例如 `level` 沒設好），畫面上只會是一個 403，**沒有人查得出來為什麼**。

⚠ **route 擋了 Controller 還是要擋**：route 擋的是「這支 API 能不能被呼叫」，
Controller 那一道問的是「這一筆是不是他的」，兩件事。

### 實跑驗證（2026-12-15）

`EnsureAdmin::handle()` 直接餵真實帳號：

| 身份 | 結果 |
|---|---|
| ADMIN (level 0) | **PASS** |
| BOSS (1) / LEADER (2) / ENGINEER (3) / CS (4) | 403 |
| 未登入 | 403 |
| `level` 是 null | 403 |

設定層：`getAllKeywords()` 的 memo 只剩 `memo.view`；
`Gate::has('memo.view_all')` 回 **false**（keyword 拔掉之後 Gate 也跟著消失，
所以就算哪天 route 被改回 `can:memo.view_all`，結果會是**全部擋下**而不是全部放行
—— 失效的方向是安全的那一邊）。
`route:list` 確認 `admin/memo/ajax-all` 掛的是 `App\Http\Middleware\EnsureAdmin`。

### 不用清資料

dev 庫 `user_permissions` 裡 `memo.view_all` **0 筆**（功能還沒上線，
權限頁才剛長出那一格，沒有人勾得到）—— 所以沒有孤兒權限列要清。
⚠ 線上同理，但**上線前請再確認一次**（v4.35 整包還沒部署）。

### 版本紀錄不動

v4.35 還沒上線，而且需求方 2026-12-15 已經把
「主管（有權限的人）看得到所有人的備忘錄」那一條**刪掉**了 ——
現在再補一句「只有管理者看得到」等於把它加回去。
⚠ 客服看得到的版本紀錄裡**刻意不提**這件事。

## PROMPTS 自我檢核抓到的兩件（2026-12-15）

重讀 `PROMPTS.md` 逐項核對整包 memo 時抓到的，都是**既有程式碼**的違規，
不是這次新寫的。

### 1. `Memo::recipients()` 沒指定欄位（等於 `SELECT *`）

`hasMany(MemoRecipient::class, 'memo_id')` 後面少了 `->select()`，
而 `PROMPTS.md`「DB Select **必須**明確指定欄位，禁止 `*`」沒有分大表小表。
`owner()` 與 `MemoRecipient::user()` 兩支本來就有，只有這一支漏掉。

⚠⚠ **補 `select` 的時候一定要含 `memo_id`**：那是 eager loading
把子列配回母列的依據，少了它**每一則的被提醒人都會是空的** ——
而畫面不會報錯，只會顯示「沒有被提醒人」。巢狀的 `recipients.user`
還要 `user_id`，少了那一層撈不到人。

所以是 `->select(['id', 'memo_id', 'user_id'])`，三個都不能少。

✅ 實跑 `DB::enableQueryLog()` 確認四趟查詢**全部指定欄位、沒有 `*`**，
而且 `memo_id` 有在 `select` 裡（`where memo_recipient.memo_id in (1)` 配得回去）。

### 2. `asset('storage/' . $path)` 沒用字串插值

`PROMPTS.md`「字串插值含變數一律 `"{$var}"`」⇒ `asset("storage/{$path}")`。

### 順帶驗的：亂資料餵 `matchesMonthday()`

`remind_monthdays` 被手動改壞時不能丟例外（排程每分鐘跑，一丟就是整批停擺）：

| 值 | 結果 |
|---|---|
| `null` / `[]` / `["abc"]` / `[0]` / `[-5]` | false，**不丟例外** |
| `["28"]`（字串）| true —— ⚠ JSON cast 可能給字串，`array_map('intval')` 擋著 |
| `[28]` / `[31]`（2/28 當天）| true |
| `[27]` | false |

⚠ 大於當月天數的值（例如手改成 99）會被夾成「當月最後一天」。
驗證層 `max:31` 擋得住正常路徑，而夾值本來就是 29～31 要的語意，
所以不另外防。

## ⚠ 三張 migration 在 dev 都跑完了（2026-12-15 查證）

`migrate:status` 顯示 `create_memo`、`create_memo_recipient`（batch 59）與
`add_monthly_to_memo`（batch 60）**全部 Yes**，`memo` 表的欄位也有
`repeat_mode` 與 `remind_monthdays`。dev 已有 1 筆資料。

⚠ **這是 dev（本機 laradock）**，線上是另一回事 ——
這個專案不在 team-mcp-king 範圍，prod 要請需求方自己查
（見 [[project_not_in_mcp]]）。上線時三張都要跑。

⚠ 需求方 2026-12-15 確認 **v4.35 整包還沒部署到線上**，
所以「每月」併進 v4.35 的版本紀錄，不另開版號。
