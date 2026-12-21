# 對話傳送文件一律失敗：上傳型請求共用了 10 秒的 timeout

> **狀態：逾時已修（v4.57）、金鑰外洩已修（v4.57 + v4.58 補第二處，2026-12-20）。
> ⚠ 上傳那一段只有正式機驗得到。**

## 症狀（需求方 2026-12-20 貼的正式機 log）

```
production.ERROR: Telegram sendDocument 失敗 {
  "chat_id": -5126734873,
  "file": ".../storage/app/public/uploads/shared-files/1787812872_6a8fdc088054c.pdf",
  "error": "cURL error 28: Operation timed out after 10000 milliseconds
            with 0 bytes received … /sendDocument"
}
```

兩次（22:34:28、22:34:56）都卡在**同一個 10 秒** —— 所以不是網路抖動，是系統性的。

## ⚠⚠ 原因：`timeout` 是「整個請求完成」的上限，不是連線上限

`TelegramBotService::__construct()` 原本只有一個 client：

```php
$this->client = new Client(['timeout' => 10]);
```

而 `sendDocument` 走 `multipart` —— 它要**把整個檔案位元組上傳到 Telegram**
才會開始收回應。

⚠ **log 裡的「0 bytes received」就是關鍵字**：不是 Telegram 沒回應，
是 10 秒內**根本還沒上傳完**，連回應都還沒開始。看到這幾個字就要往
「傳不完」想，不要往「對方掛了」想。

### 為什麼文件特別容易中

| | 大小上限 | 10 秒夠不夠 |
|---|---|---|
| 題庫／對話圖片 | 5MB（`constants.*.IMAGE_MAX_KB = 5120`）| 勉強 |
| **文件區檔案** | **20MB**（`UploadFileRequest::$maxKb = 20480`）| **幾乎一定不夠** |

20MB 要在 10 秒內傳完 ＝ 需要穩定 **16Mbps 以上的對外上行**。
正式機到國外的 `api.telegram.org` 不可能穩定達到。

⚠ **不是撞到 Telegram 的限制** —— bot 透過 `sendDocument` 的硬上限是 50MB，
我們的 20MB 在它之內（需求方 2026-12-20 也指出了這一點，所以「降低檔案上限」
那個方案直接否決）。

## 修法：上傳型與純文字型用兩個 client

```php
$this->client       = new Client(['timeout' => config('telegram.timeout')]);        // 10
$this->uploadClient = new Client(['timeout' => config('telegram.upload_timeout')]); // 120
```

走 `uploadClient` 的三支（＝所有 `multipart` 的）：
`postMultipart()`（sendPhoto 的本地檔案路徑）、`sendMediaGroup()`、`sendDocument()`。

### ⚠⚠ 純文字那一條**不可以**跟著放寬

`sendMessage` 走在 **webhook 與排程**裡。它若也等到 120 秒，一次 Telegram 抽風
就會把 webhook 塞住 —— webhook 本來就不該久等（同 `AutoReplyJob` 那條
「webhook 不能等模型」的理由）。

### ⚠ `sendPhoto` 有兩條路，只有一條要放寬

| 路徑 | client | 為什麼 |
|---|---|---|
| 本地檔案 → `postMultipart()` | **uploadClient** | 真的在上傳位元組 |
| 圖片網址 → `'json' => $data` | client（10 秒）| **沒有上傳**，是 Telegram 自己去抓那個網址 |

⚠ 把第二條也放寬是錯的：它只是叫 Telegram 去抓圖，等 120 秒沒有意義。

## ⚠⚠ 查這個問題時發現的第二件事：**log 裡有完整的 bot token**

需求方貼來的那段 log 自己就是證據，長這樣（**token 這裡刻意不照抄**）：

```
… for https://api.telegram.org/bot<10 碼數字>:<35 碼英數>/sendDocument
```

⚠⚠ **寫這類文件時不要把真 token 貼進來** —— 2026-12-21 需求方就是來要求
拿掉的。知識庫是給人看的、會進版控、會被複製走，**它跟 log 是同一類載體**；
在講「不要讓 token 流出去」的文件裡貼一份真的出去，等於自己再洩漏一次。
要舉例就用形狀（如上）或假值。

**Guzzle 的例外訊息含完整請求網址，而我們的網址裡有 bot token**，
而 15 處 catch 全都 `$e->getMessage()` 原樣寫進 log。
（已用假 token 實測確認：`Client error: POST https://api.telegram.org/bot123456:FAKE_TOKEN_abcdef/...`）

⚠⚠ **拿到那串就等於拿到這隻 bot** —— 可以冒名發訊息給所有客戶群、讀對話、
甚至 `deleteWebhook` 把我們的系統斷線。而 log 會被貼進工單、傳給同事、
備份到別的機器（這次就是直接貼進對話裡）。

### 修法：在 Service 這一層統一遮

```php
private function safeMessage(\Throwable $e)
{
    return (string) preg_replace('#/bot\d+:[A-Za-z0-9_-]+#', '/bot<token>', $e->getMessage());
}
```

⚠ **一定要在這一層遮，不要讓每個 catch 自己處理** —— 15 處只要漏一處就白做，
而且新增 API 又會漏。

⚠ **用 pattern 比對形狀，不要比對 `config('telegram.bot_token')`** ——
`switchBotToken()` 會換成各群組自己的 token，只比對預設那一把會漏掉它們。

✅ 實測（含真實災情那一行）：token 遮成 `/bot<token>`、**多個 token 都遮得到**、
沒有 token 的訊息不會被動到、而且 **`timed out after 10000` 這類診斷資訊
完整保留** —— 遮的是憑證不是線索。

### ⚠⚠ 第二處洩漏：**檔案下載網址裡也有 token**（v4.58 補）

v4.57 只遮了例外訊息，**漏掉一處**。`getFileUrl()` 回傳的是：

```
https://api.telegram.org/file/bot<完整 token>/documents/xxx.pdf
```

而 `TelegramChatService::1814` 原本把它**整條**寫進 log：

```php
Log::warning('Telegram 檔案下載失敗', ['url' => $remoteUrl]);   // ← 含 token
```

⚠ **這條的觸發情境跟原災情一模一樣** —— 下載失敗、客服截 log 貼工單。

⇒ 把遮罩抽成 `TelegramBotService::maskToken()`（公開），`safeMessage()` 改成
呼叫它，`TelegramChatService` 也呼叫它。
⚠ **不要在 ChatService 自己再寫一次 pattern** —— pattern 要跟著 token 格式走，
散成兩份以後只會改到一份。

### ⚠ pattern 不要求前面有 `/`

v4.57 原本是 `#/bot\d+:[A-Za-z0-9_-]+#`，**只蓋得到網址形狀**；
哪天有人寫 `Log::error(..., ['token' => $token])` 就會**靜默**漏掉
（安全控制失效是看不出來的）。改成用**長度**把關：

```php
'#bot\d+:[A-Za-z0-9_-]{20,}#'   // 真 token 冒號後約 35 字元
```

✅ 7 種情境實測全過：API 網址、檔案下載網址、一行兩把（多 Bot）、裸 token、
無 token、`null`、以及**不誤傷** `robot12:ab` / `bot9:short`。

### ✅ 全系統清查結果：**只有 Telegram 需要遮**

⚠⚠ 關鍵前提是實測出來的，不是推測 —— 丟一個同時把密鑰放在
**網址 / POST body / header** 三個位置的請求，看 Guzzle 例外訊息含哪些：

| 密鑰放哪 | 會不會進例外訊息 |
|---|---|
| **網址** | **✗ 會** |
| POST body | ✓ 不會 |
| header | ✓ 不會 |

所以判準很單純：**只有「把憑證放在網址上」的 API 需要遮**。

| Service | 憑證位置 | 要不要遮 |
|---|---|---|
| `TelegramBotService` | **網址** | **要**（已修）|
| `MainSystemApiService` | header | 不用 |
| `TronGridService` | header（`TRON-PRO-API-KEY`）| 不用 |
| `GmailCredentialService` | POST body（`client_secret`）| 不用 |
| `UsdtRateService` | 無憑證 | 不用 |

其他有 `getMessage()` 的 Service（`AutoReplyService`、`TelegramBroadcastService`、
`StaffIgnoreService`、`AutoReply/*` 等）記的是**自己拋的 `RuntimeException`**，
不帶網址。

✅ 另外確認過乾淨的兩處（grep 會掃到但其實沒問題）：
- `Handler.php:75` 記的是 **CSRF** token 過期，context 只有帳號與 IP
- `TelegramChatService:1786` 記的是 `bot_id`（**冒號前的數字**，不是密鑰）—— 刻意挑的
- `TelegramSetWebhookCommand` 用 `http_errors => false`（不拋 Guzzle 例外），
  且 CLI 印 token 時已自己 `substr(..., 0, 10) . '...'`

## 順手補的 log 欄位

原本只記路徑，2026-12-20 查這個問題時得跑去機器上 `ls -l` 才知道檔案多大。
現在多記 `size_kb` 與 `timeout` —— 下次一眼就看得出是不是「傳不完」。

## ✅ 查證過的（錯誤有被顯示給客服，不是按了沒反應）

完整鏈路：

```
sendDocument() → null（寫 log）
  → TelegramChatService::sendDocumentFromSharedFile() → return false
    → TelegramChatController::ajaxSendDocument() → 500 {message:'傳送失敗'}
      → public/js/telegram-chat/file-picker.js → error.textContent 顯示
```

三個呼叫端的失敗處理都是對的，**都不會留下假的「已送出」訊息紀錄**：

| 呼叫端 | 失敗時 |
|---|---|
| 文件區挑檔案（`sendDocumentFromSharedFile`）| `return false` |
| 輸入區直接上傳（`sendFileToGroup`）| `throw RuntimeException(trans(...))` |
| 群發公告附件（`TelegramBroadcastService`）| `$allOk = false; continue;` |

⚠ 但訊息很籠統（「傳送失敗」），看不出是逾時 —— 而且 Controller 那句是
**寫死的中文**（PROMPTS 要求走語系）。

### ✅ 這條在 v4.61 補掉了（按 PROMPTS 稽核時處理）

`ajaxSendDocument()` 本來是整個 Controller 裡的**脫隊者** —— 同一支
Controller 已經用了 8 個 FormRequest、`telegram_chat.php` 語系檔也早就在，
只有它用行內 `$request->validate()` 加寫死中文。
⚠ 所以這不是「本專案慣例如此」，是這一支沒跟上。

| 違反 | 改成 |
|---|---|
| 行內 `validate()` | `SendDocumentRequest`（照 `SendFileRequest` 的樣式）|
| 寫死中文 ×3 | `trans('telegram_chat.msg.document_*')`，tw→cn→en 三語同步 |
| `$params['caption'] ?? null` | `Arr::get($params, 'caption')` |

⚠ **訊息改成「請稍候再試一次」而不是「傳送失敗」** —— 現在上限拉到 2 分鐘，
講「失敗」會讓客服在**還在傳的時候**一直重按。

✅ 順手補 `exists:` 兩條（原本只有 `integer`）：檔案若已被人從文件區刪掉，
現在立刻擋下並說清楚，不用等到逾時。
✅ 確認過 `shared_file` **沒有**軟刪除，所以 `exists` 不會放行已刪的檔案。
✅ 確認過前端是直接顯示 `xhr.responseJSON.message`，**沒有比對中文字面值**，
改成 `trans()` 不會壞。

⚠ **同一支 Controller 的 `ajaxDeleteConversation()` 還有兩句寫死中文**
（`'刪除失敗'`、`"已刪除 {$count} 筆對話紀錄"`）。**沒有一起改** ——
那是刪除對話那個功能，不在這次傳檔的範圍內。

## ⚠ 這次沒做的（需求方 2026-12-20 的裁示）

| 方案 | 決定 |
|---|---|
| 1. 只放寬上傳型的 timeout | ✅ **做了** |
| 2. 改成背景送（丟 queue） | ⬜ 待評估 —— 現在客服按下去最多會等 120 秒 |
| 3. 降低文件區上限 | ❌ **否決**（檔案本來就低於 Telegram 的 50MB 限制）|

⚠ **方案 1 不會讓傳檔變快**，只是不要在還在傳的時候把連線切斷。
真的要讓客服不必等，得做方案 2。

## 上線後要確認

⚠ 本機沒有設 bot token，所以**上傳那一段只驗到設定層**
（兩個 client 的 timeout 確實是 10 與 120，用反射看過）。
⚠ 本機容器對外連得出去（`getMe` 1.14 秒收到回應），但沒有 token 測不了真的傳檔。

**請在正式機用當初失敗的那個 PDF 再傳一次。**
還是失敗的話，看新的 log 裡的 `size_kb` —— 如果連 120 秒都傳不完，
那就是頻寬本身的問題，要走方案 2 或檢查主機的對外網路。

⚠⚠ **那把已經外洩的 token 建議去 BotFather `/revoke` 換掉。**
它已經出現在正式機 log、也出現在 2026-12-20 的對話紀錄裡 ——
**遮罩只防未來，不會把已經流出去的那串收回來。**
