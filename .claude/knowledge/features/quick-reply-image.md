# 題庫答案可以附圖（**已實作，v4.24；待跑 migration**）

> 需求方 2026-12-03：「我現在自動回覆訊息跟題庫訊息都是文字，
> 我想要新增可以圖片回覆」

---

## 好消息：送圖的管線已經有了

| 需要的東西 | 現況 |
|---|---|
| 把圖送到 Telegram | ✅ `sendReply(..., ['image_url' => …])` → `sendPhoto()` |
| 本機檔案送得出去 | ✅ `sendPhoto()` 看到是本站的檔案就**改走 multipart 上傳**，不會叫 Telegram 來抓我們的網址（localhost／內網抓不到）|
| 尺寸不合的圖 | ✅ 已經會自動改以「檔案」傳送（`PHOTO_INVALID_DIMENSIONS` 的退路）|
| 自動回覆帶圖送出 | ✅ `AutoReplyService::sendWithImage()` 已經存在 |
| 上傳與存檔 | ✅ 對話窗已有 `Storage::disk('public')->putFileAs('uploads/telegram', …)` |

⚠ 所以**不是從頭蓋**，缺的是「題庫那一題身上帶著圖」這件事。

### 現在只有一種帶圖的自動回覆

`sendWithImage()` 目前只服務**匯率補點**那一條（內容是程式組出來的）。
題庫那一條走的是純文字的 `sendReply()`。

---

## ⚠⚠ 缺的東西：題庫沒有地方放圖

`quick_reply_item` 的欄位只有：

```
id / category_id / label / answer(text) / import_key / sort / status
```

**沒有任何欄位放圖。** 要新增。

---

## ⚠ 三個會決定做法的點

### ① 答案很長時，圖跟文字不能併成一則

Telegram 的 **caption 上限是 1024 字元**，而題庫答案欄位開到 4000，
長答案現在是靠 `AnswerSplitter` 切成好幾則送的。

⇒ 圖不能無腦當 caption，要決定「文字一則、圖一則」還是「短的才當 caption」。

### ② 手動用題庫有兩條路，其中一條塞不進圖

客服在對話窗點題庫時有兩個動作（`quick-reply.js`）：

| 動作 | 現在做什麼 | 有圖的話？ |
|---|---|---|
| **直接送出** | `sendAnswer(item.answer)` | 可以連圖一起送 |
| **填入輸入框** | `fillInput(item.answer)` 把文字塞進 textarea | ⚠ **圖塞不進 textarea** |

「填入輸入框」的用意是讓客服改過再送。圖怎麼跟著？要決定。

### ③ 自動回覆帶圖時**沒有引用**

`sendWithImage()` 的註解寫得很清楚：`sendPhoto()`／`postMultipart()`／
`sendDocument()` **都沒有 `reply_to_message_id` 參數**，傳了會被靜默丟掉。

⇒ 題庫答案一旦帶圖，那一則就**不會是引用回覆**（現在純文字的會引用）。
這是 Bot API 的限制，不是這次要修的，但要知道會變。

---

## 要改的檔案（預估）

| 檔案 | 動作 |
|---|---|
| `database/migrations/…_add_image_to_quick_reply_item.php` | 🆕 放圖的欄位（或另開一張圖片表，看是否要多張）|
| `app/Models/QuickReplyItem.php` | 欄位／存取子 |
| `app/Http/Controllers/Admin/QuickReplyController.php` | 上傳、刪圖 |
| `app/Http/Requests/QuickReply/*` | 🆕 上傳驗證 ＋ `config/rules.php` |
| `app/Services/QuickReplyService.php` | 存檔、刪檔 |
| `app/Services/AutoReplyService.php` | 題庫那條路也要走帶圖的送法 |
| `app/Http/Resources/*` | 回傳圖片網址 |
| `resources/views/admin/quick-reply/index.blade.php` | 編輯視窗加上傳欄位、縮圖、刪除 |
| `public/js/quick-reply.js`、`public/js/telegram-chat/quick-reply.js` | 後台上傳 ＋ 對話窗顯示「這一題有圖」|
| `resources/lang/{tw,cn,en}/quick_reply.php` | 文案 |

⚠ 上傳要沿用既有的安全限制（看 `SendFileRequest` 的
`BlocksExecutableUploads`／大小上限），**不要自己訂一套**。

---

## 已定案（需求方 2026-12-03 拍板）

| # | 問題 | 決定 |
|---|---|---|
| 1 | 一題幾張圖 | **多張**（另開 `quick_reply_image` 表，可排序）|
| 2 | 文字跟圖怎麼送 | **文字一則、圖一則**，不用 caption |
| 3 | 「填入輸入框」的圖 | **跟著當「待送」**，可以逐張叉掉 |

### ⚠ 第 2 點：為什麼不用 caption

Telegram 的 caption 上限 **1024 字**，而答案欄位開到 4000。
用 caption 的話「同一題改長一點就突然變成另一種送法」——
行為跟著內容長度浮動，使用者無從預期。
固定「文字先、圖後」，而且**圖不帶說明文字**（文字已經單獨送過了）。

### ⚠ 第 3 點踩到一個既有決定

`input.js` 裡有一行註解寫著：

> ⚠ 待傳縮圖列已移除（2026-11-20）：附件一律在「傳送圖片」視窗裡管理，
> 兩套並存會讓「我的圖到底在哪」變成要想一下的問題

這次等於又加了一列待送縮圖。**但不是把那個復活**：
題庫的圖**已經在伺服器上**，不經過上傳流程，塞不進「傳送圖片」視窗。
自己挑的附件仍然只有那一個地方管，2026-11-20 的問題不會回來。
已在原處留下註解說明，免得下一個人以為是有人改回去了。

---

## 實作完成（v4.24，2026-12-03）

| 檔案 | 動作 |
|---|---|
| `database/migrations/2026_12_03_000002_create_quick_reply_image_table.php` | 🆕 `quick_reply_image`（FK `cascadeOnDelete` ＋ `(item_id, sort)` 索引）|
| `app/Models/QuickReplyImage.php` | 🆕（`url` accessor **當場組**，DB 只存相對路徑）|
| `app/Models/QuickReplyItem.php` | 🆕 `images()`（**照 sort 排**：步驟圖的順序就是答案的一部分）|
| `app/Repositories/QuickReplyRepository.php` | 🆕 `createImage`／`deleteImage`／`maxImageSort`／`getImagesByItemId`／`getImagesByIds`；兩個列表查詢 eager load `images` |
| `app/Services/QuickReplyService.php` | 🆕 `addImage`／`deleteImage`／`removeImageFiles`／**`sendToGroup`**；`deleteItem` 連實體檔一起刪 |
| `app/Services/AutoReplyService.php` | 🆕 `sendItemImages()`，命中答案送完文字後補圖 |
| `app/Http/Controllers/Admin/QuickReplyController.php` | 🆕 `ajaxStoreImage`／`ajaxDeleteImage` |
| `app/Http/Controllers/Admin/TelegramChatController.php` | 🆕 `ajaxSendQuickReply` |
| `app/Http/Requests/QuickReply/StoreImageRequest.php` | 🆕（沿用 `BlocksExecutableUploads`）|
| `app/Http/Requests/TelegramChat/SendQuickReplyRequest.php` | 🆕 |
| `config/rules.php` | 🆕 三個上限 |
| `routes/web.php` | 🆕 三條 |
| 前端 | 後台上傳／縮圖／刪除、對話窗預覽、待送列、送出分流 |
| 語系 ×3 | 12 個鍵 |

### ⚠ 幾個刻意的決定

- **實體檔案要自己刪**：資料表是 `cascadeOnDelete`，但那只刪得掉紀錄，
  硬碟上的圖資料庫管不到。刪題目時先刪檔再刪紀錄
  （反過來中途失敗就查不到還有哪些檔要刪）。
- **刪檔失敗不中斷**：檔案可能早被手動清掉，為了殘檔讓整個刪除失敗，
  使用者會以為沒刪掉而一直重按。
- **自動回覆的圖在「要送答案時」才查**，不是比對階段 ——
  比對要把所有題目送進 prompt，在那裡 eager load 等於每次都多撈一整份用不到的圖。
- **一張送不出去不中斷後面的**：少一張還能看，中斷會讓客人看到步驟跳號。
- **新增題目時附圖區整個藏起來**：那時還沒有 item id，圖沒地方掛。
- `getImagesByIds()` **保持傳入的順序**：客服叉掉幾張之後，
  剩下的順序才是他看到的順序。

### ⚠ 帶圖的那一則不會是引用回覆

`sendPhoto()`／`postMultipart()`／`sendDocument()` **都沒有
`reply_to_message_id` 參數**（`AutoReplyService::sendWithImage()` 的註解
早就寫著）。所以輸入框那條路一旦有圖，引用會被丟掉 ——
前端送出後會把引用列一起清掉，免得客服以為引用有生效。

### 已驗證（2026-12-03，migration 跑之前）

| 驗了什麼 | 結果 |
|---|---|
| 四個服務／控制器建得起來 | ✓（`QuickReplyService` 新注入 `TelegramChatService`，**沒有循環相依**）|
| 上傳規則 | `required|image|max:5120` ＋ 擋可執行檔 ✓ |
| 送出規則 | 文字＋圖／只有文字／只有圖 **通過**；兩個都空、圖超過 10 張 **擋下** ✓ |
| 語系 ×3 | 一致 ✓ |
| 路由 | 三條都掛上了 ✓ |

### migration 已跑（2026-12-04）

`quick_reply_image` 表已建立，**題庫管理頁與對話窗快速回覆都恢復正常**
（跑之前那兩頁是 500，見上一節）。

### ⚠⚠ 還沒驗到的

- **真的上傳一張、真的送出去** —— migration 是 2026-12-04 才跑的，
  在那之前沒辦法測。

---

## ⚠⚠ 上線順序：**一定要先 migrate 再上程式**

兩個列表查詢都 `with('images')`，所以**表還沒建就整頁 500**：

```
SQLSTATE[42S02]: Base table or view not found:
  1146 Table 'tripartite_gold_cs.quick_reply_image' doesn't exist
```

⚠ 壞掉的不是新功能，是**題庫管理頁**與**對話窗的快速回覆選單** ——
那是客服每天在用的東西。程式先上、migration 後跑的話，
那段時間客服等於沒有快速回覆可用。

**正確順序：`php artisan migrate` → 上程式 → `php artisan optimize`。**

⚠ 這跟 [[outbound-edit-recall]] 那次「欄位加進 select 但 migration 還沒跑」
是同一類（也是整頁 500），只是這次踩到的是既有的高頻頁面。

---

## 稽核時抓到的兩處（v4.24 當天）

### ① ⚠⚠ `QuickReplyItemResource` 漏了 `images` ⇒ 後台縮圖永遠是空的

關聯、上傳、刪除、前端渲染全都做好了，**但東西沒傳到前端** ——
管理頁整份走 `QuickReplyCategoryResource` → `QuickReplyItemResource`，
而那支沒有輸出 `images`，所以 `item.images` 永遠是 `undefined`。

**一般化：做完「存得進去」還要確認「傳得出來」。**
這跟 [[leave-cancel]] v4.18 那次（狀態寫進去了但前端對照表沒加）
是同一個毛病的不同位置。

修法：新增 `QuickReplyImageResource`，在 item 裡用
`QuickReplyImageResource::collection($this->whenLoaded('images'))`。

⚠ 用 `whenLoaded` 而不是直接輸出：沒 eager load 時**不要輸出這個 key**，
輸出空陣列會讓前端以為「這題沒有圖」而把畫面上的縮圖洗掉。
（`ajaxStoreItem`／`ajaxUpdateItem` 回的那個 item 就沒 load 圖，
但前端存檔後會 `loadAll()` 重撈，所以沒影響。）

### ② `images()` 關聯是 `SELECT *`

PROMPTS.md 禁止 `SELECT *`，而 `hasMany()` 不指定欄位就是全撈。
已補 `select(['id', 'quick_reply_item_id', 'path', 'sort'])`。

⚠⚠ **`quick_reply_item_id` 一定要留在 select 裡** ——
eager load 靠它把圖分配回各自的題目，少了它每一題都會拿到空集合，
**而且不會報錯**。
