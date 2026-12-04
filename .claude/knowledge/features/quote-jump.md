# 點引用區塊跳到原訊息（**已實作，v4.23；正式站待跑 migration**）

> 需求方 2026-12-03：「Telegram 這個如果有引用的話，我想要點下去引用的
> 訊息，可以跳到當初的訊息」

---

## ⚠⚠ 第一個問題：現在根本不知道引用的是哪一則

`telegram_message` 的引用欄位**只有兩個，而且都是純文字**：

| 欄位 | 型別 | 內容 |
|---|---|---|
| `reply_to_sender` | varchar(100) | 被引用那則的發話者**名字** |
| `reply_to_text` | text | 被引用那則的內容（截前 200 字） |

**沒有任何欄位指向那一則訊息。** 畫面上那塊引用是把這兩段文字印出來而已。

⚠ 所以這不是「前端加個 click 就好」—— 要先**存得下「是哪一則」**。

### 兩邊都拿得到來源，只是從來沒存

| 方向 | 當下知道什麼 |
|---|---|
| 我方送出 | `sendReply()` 裡的 `$quoted`（**就是我們自己的那一列**，id 直接拿得到）|
| 客人傳來 | webhook 的 `reply_to_message.message_id`（Telegram 的 id）→ 用既有的 `findByTelegramMessageId()` 換成我們的 id |

⇒ 新增一個欄位 `reply_to_id`（我們自己的 `telegram_message.id`），
兩條路徑都在寫入當下填好。

⚠ **存我們自己的 id，不要存 Telegram 的 message_id** ——
前端的氣泡本來就是用 `data-msg-id`（我們的 id）定位，
存 Telegram 的每次還要再查一次。

---

## ⚠ 舊訊息一律不能點

既有的訊息（本機 41 則、正式站全部歷史）`reply_to_id` 都會是 null。

⚠ **不做回填。** 唯一的回填辦法是拿 `reply_to_sender` ＋ `reply_to_text`
去比對前面的訊息 —— 那是模糊比對，同一個人講過一樣的話（「好」「收到」
「已處理」在客服對話裡太常見了）就會**跳到錯的那一則**。

**跳錯比不能跳更糟**：使用者會以為自己看到的就是當初那一則。
所以沒有 `reply_to_id` 的就維持現在的樣子（不可點、沒有手指游標），
跟 [[outbound-edit-recall]] 對「沒有 `telegram_message_id` 的舊訊息」
的處理一致。

---

## ⚠ 第二個問題：目標可能不在畫面上

`loadMessages()` 一次只撈**最新 100 則**（`per_page=100`），沒有往前翻頁。
被引用的那則如果更早，DOM 裡根本沒有那個元素。

這是需求方要決定的部分，見下方「待確認」。

---

## 要改的檔案（預估）

| 檔案 | 動作 |
|---|---|
| `database/migrations/…_add_reply_to_id_to_telegram_message.php` | 🆕 `reply_to_id`（nullable，FK nullOnDelete）|
| `app/Services/TelegramChatService.php` | `sendReply()` 填 `$quoted->id`；收訊那段用 `findByTelegramMessageId()` 換 id |
| `app/Repositories/TelegramRepository.php` | `getMessagesByGroup()` 的 select ⚠ 要加新欄位 |
| `app/Http/Resources/TelegramMessageResource.php` | 回 `reply_to_id` |
| `public/js/telegram-chat/messages.js` | 引用區塊加 `data-jump-to`、可點樣式 |
| `public/js/telegram-chat/` 某支 | 點擊 → 捲過去 ＋ 高亮 |
| `public/css/app.css` | 可點游標、高亮動畫（⚠ 深色要一起）|
| `resources/lang/{tw,cn,en}/telegram_chat.php` | 找不到時的提示文案 |

⚠ `getMessagesByGroup()` 的 select 漏加新欄位是這個專案**反覆踩的坑**
（`ask_chat_id`／`close_action`／`session_timeout`／`handover_time`／
`remind_message_id`，以及這張表自己的 `is_auto`／`recalled_at`）——
一開始就要補上。

⚠ FK 用 `nullOnDelete` 的話欄位**必須 nullable**（見 [[feedback_fk_nullable]]）。

---

## 設計（已定、不用問）

- **跳過去之後要看得出來**：那一則閃一下高亮（約 2 秒）再淡掉。
  只捲動不標記的話，使用者不知道到底是哪一則。
- **兩邊都能點**：我方與客人的訊息一視同仁。
- **游標與 hover** 只有真的跳得過去（有 `reply_to_id`）時才給，
  不然看起來能點、按了沒反應。

## 已定案：被引用的那則比「最新 100 則」更早時

**自動多載一批再跳**（需求方 2026-12-03）

```
點下去
  ↓ 畫面上找得到 → 捲過去＋閃一下
  ↓ 找不到
再向後端要一批（1000 則）
  ↓ 找得到 → 捲過去＋閃一下
  ↓ 還是找不到 → 提示「找不到那一則訊息」
```

⚠ **同一個對話只多撈一次**（`deepLoaded` 記住 group id）——
不記的話，對話裡每一則指向更早訊息的引用都會各自觸發一次一千則的重撈。

---

## 實作完成（v4.23，2026-12-03）

| 檔案 | 動作 |
|---|---|
| `database/migrations/2026_12_03_000001_add_reply_to_id_to_telegram_message_table.php` | 🆕 `reply_to_id`（nullable ＋ 自我參照 FK nullOnDelete）|
| `app/Services/TelegramChatService.php` | `sendReply()` 填 `$quoted->id`；收訊時用 `findByTelegramMessageId()` 把 Telegram 的 id 換成我們的 |
| `app/Repositories/TelegramRepository.php` | `getMessagesByGroup()` 的 select 加 `reply_to_id` |
| `app/Http/Resources/TelegramMessageResource.php` | 回 `reply_to_id` |
| `app/Http/Controllers/Admin/TelegramChatController.php` | **`per_page` 夾上下限**（見下） |
| `config/constants.php` | 🆕 `TELEGRAM.MESSAGE_PER_PAGE_MAX = 1000` |
| `public/js/telegram-chat/quote-jump.js` | 🆕 整支 |
| `public/js/telegram-chat/messages.js` | 引用區塊改用 class、條件掛 `.js-jump-quote`；`loadMessages()` 多收 `perPage` |
| `public/css/app.css` | 引用區塊樣式搬出 inline ＋ 可點狀態 ＋ 高亮動畫 ＋ 提示 ＋ 深色 |
| `resources/lang/{tw,cn,en}/telegram_chat.php` | `quote_loading`／`quote_not_found` |

### ⚠ 順手修掉的洞：`per_page` 沒有上限

`ajaxMessages()` 原本是 `(int) $request->input('per_page', 50)` 直接用 ——
**打 `?per_page=999999` 就會把整個對話撈進記憶體**。
這次因為前端真的會送 1000，才看到它一直是敞開的。

**稽核時改成走 `MessageListRequest`**（第一版是在 Controller 裡用
`min()/max()` 夾）—— PROMPTS.md 要求「Controller 有 request 參數時用
`$params` 包裝」且「有 Request 要補驗證檔 ＋ `config/rules.php`」，
而這一支原本兩條都沒照做（這個 Controller 14 支裡有 3 支是這樣）。

驗過的規則（`nullable|integer|min:1|max:1000`）：

| 送進來的 | 結果 |
|---|---|
| `per_page=100`（平常） | 通過 |
| `per_page=1000`（點引用時） | 通過 |
| 沒給 `per_page` | 通過（預設 50）|
| `per_page=999999` | **擋下** |
| `per_page=0` / `abc` | **擋下** |
| 沒給 `group_id` | **擋下** |

⚠ 上限寫成 `max:' . config('constants.TELEGRAM.MESSAGE_PER_PAGE_MAX')`，
跟 `quote-jump.js` 要的數字是同一個來源 —— **調高要兩邊一起**。

### ⚠⚠ 量半透明元素的對比，要先把它疊在底下那層上

引用區塊的底是 `rgba(255,255,255,.07)`（深色）。
第一次量的時候直接拿這個 rgba 去算 ⇒ 等於拿**純白**在算，
得出「內文對比 2.56」這種完全不對的數字。

正確作法是先合成：`結果 = 前景×α + 底色×(1−α)`，
而底色是**氣泡**（深色我方 #1a3a2a、客人 #2d2d2d）：

| | 引用塊實際底色 | 發話者 | 內文 |
|---|---|---|---|
| 淺色・我方 | rgb(223,235,224) | 3.11 | 3.82 |
| 淺色・客人 | rgb(235,235,235) | 3.20 | 3.93 |
| 深色・我方 | rgb(42,72,57) | **2.64 → 4.79** | 3.94 → 4.86 |
| 深色・客人 | rgb(60,60,60) | **2.89 → 5.25** | 4.32 → 5.32 |

深色的發話者改用全站深色的金 **#d4af37**（不要沿用淺色的 #a67c00），
內文改 **#adb5bd**。

⚠ 淺色那兩欄（3.11／3.82）是**既有的**，這次只是把 inline style 搬到
CSS、沒有改色。要不要一起調是另一個決定。

### 已驗證（2026-12-03，harness）

⚠ 瀏覽器又登出了（**不自己輸入密碼登入**），所以是在同源頁面載入
**真正的 `quote-jump.js` 與 `app.css`**，配替身 `TgChat` 與真的 DOM 驗：

| 情況 | 結果 |
|---|---|
| 目標已在畫面上 | 捲過去＋高亮，**沒有去多撈** ✓ |
| 高亮 2 秒後 | 自動移除 ✓ |
| 目標不在畫面上 | 先提示「正在往前找」→ 撈 1000 則 → 找到並高亮 ✓ |
| 指向不存在的 id | 提示「找不到那一則訊息」 ✓ |
| 連點三次 | **重撈 0 次**（`deepLoaded` 有擋住）✓ |
| 沒有 `reply_to_id` 的舊引用 | 點了沒有任何反應、游標是 `auto`（可點的是 `pointer`）✓ |

### 後端已驗證（2026-12-03，migration 跑完後）

交易內 rollback、Telegram 用替身、`Queue::fake()`：

| 驗了什麼 | 結果 |
|---|---|
| 我方送出時引用某一則 | `reply_to_id` 正確寫入 ✓ |
| 沒有引用的訊息 | `reply_to_id` 是 **null** ✓ |
| 收訊那一側的 id 換算 | `findByTelegramMessageId(chat_id, 555001)` → 我們的 id ✓ |
| 換算查不到時 | 回 null（不是丟例外）✓ |
| Resource 吐給前端 | `reply_to_id` 有出現 ⇒ **`getMessagesByGroup()` 的 select 沒漏** ✓ |
| 被引用的那則被刪掉 | 引用方變 **null**（`nullOnDelete` 生效，不會指到別人）✓ |

### ⚠⚠ 為什麼沒有跑 `handleIncomingMessage()`

收訊那一支會 **`webPushService->sendToAll()` 真的推播給同仁**，
而且這個環境 **`QUEUE=sync`** ⇒ `AutoReplyJob`／`FollowupDetectJob`
會**當場跑起來**（可能真的打模型、真的發 Telegram）。
所以收訊那一側只驗「Telegram id 換算成我們的 id」那一步
（那也是這次唯一新增的邏輯），寫入那一行是靠程式碼本身確認的。

⚠ 下次要驗收訊流程，記得這兩個副作用。

### ✅ 需求方 2026-12-04 在真實對話上確認過

點引用會跳到當初那一則，行為正確。

⚠ 提醒仍然成立：**這個欄位加進來之前的舊訊息永遠點不了**
（`reply_to_id` 是 null），要 migration 之後**新產生**的引用才有值。
