<?php

namespace App\Services;

use GuzzleHttp\Client;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;

/**
 * Telegram Bot API Service
 *
 * 封裝 Telegram Bot API 呼叫（sendMessage、setWebhook 等）。
 */
class TelegramBotService
{
    /*
     * 群組升級成 supergroup 時 Telegram 給的新 chat_id。
     *
     * 每次 `sendMessage()` 開頭重設 —— 它講的是「剛剛那一次」。
     */
    private $migratedChatId = null;

    private $client;

    /**
     * 上傳檔案專用的 client（逾時較長）
     *
     * ⚠⚠ **不要跟 `$client` 共用。** Guzzle 的 `timeout` 是「整個請求完成」
     * 的上限 —— 走 `multipart` 的那三支（`sendDocument`／`sendPhoto`／
     * `sendMediaGroup`）要**把整個檔案上傳完**才會開始收回應，
     * 10 秒對 20MB 的文件根本不夠（2026-12-20 正式機的實際災情：
     * `cURL error 28 … with 0 bytes received`）。
     *
     * ⚠ 反過來也一樣重要：**純文字那一條不能跟著放寬** —— `sendMessage`
     * 走在 webhook 與排程裡，等到 120 秒會把 webhook 塞住。
     *
     * @var Client
     */
    private $uploadClient;

    private $apiBase;
    private $defaultToken;

    public function __construct()
    {
        $this->defaultToken = config('telegram.bot_token');
        $this->apiBase = config('telegram.api_base');
        $this->client = new Client(['timeout' => (int) config('telegram.timeout', 10)]);
        $this->uploadClient = new Client(['timeout' => (int) config('telegram.upload_timeout', 120)]);
    }

    /**
     * 把例外訊息裡的 bot token 遮掉再寫進 log
     *
     * ⚠⚠ **Guzzle 的例外訊息含完整請求網址，而我們的網址裡有 bot token。**
     *
     * 2026-12-20 需求方貼來查傳檔失敗的那段正式機 log 就長這樣：
     *
     * > cURL error 28 … for https://api.telegram.org/bot<完整 token>/sendDocument
     *
     * **拿到那串就等於拿到這隻 bot** —— 可以冒名發訊息給所有客戶群、
     * 讀對話、甚至 `deleteWebhook` 把我們的系統斷線。而 log 會被貼進工單、
     * 傳給同事、備份到別的機器。
     *
     * ⚠ 一定要在**這一層**遮。每個 catch 自己處理的話，15 處只要漏一處就白做，
     * 而且新增的 API 又會漏。
     *
     * ⚠ 連**預設 token 以外**的也要遮：`switchBotToken()` 會換成各群組自己的
     * token，只比對 `config('telegram.bot_token')` 會漏掉那些。
     * 所以用 pattern 比對 `/bot<數字>:<字串>/` 這個形狀。
     *
     * @param \Throwable $e
     * @return string
     */
    private function safeMessage(\Throwable $e)
    {
        return $this->maskToken($e->getMessage());
    }

    /**
     * 把文字裡的 bot token 遮掉
     *
     * ⚠⚠ **token 會出現在兩種形狀的網址裡，兩種都要遮**：
     *
     * | 形狀 | 來源 |
     * |---|---|
     * | `api.telegram.org/bot<TOKEN>/sendXxx` | 例外訊息（Guzzle 會把請求網址寫進去）|
     * | `api.telegram.org/file/bot<TOKEN>/<path>` | `getFileUrl()` 回傳的**下載**網址 |
     *
     * ⚠ pattern **不要**寫成一定要前面有 `/`（原本是 `#/bot\d+:...#`）——
     * 那樣只蓋得到網址形狀，哪天有人直接 `Log::error(..., ['token' => $token])`
     * 就會靜默漏掉。改成用**長度**把關：真 token 的冒號後面是 35 字元左右，
     * 要求 `{20,}` 既蓋得到裸 token，也不會去誤傷 `robot12:x` 這種字。
     *
     * ⚠ 公開給 `TelegramChatService` 用 —— 它會把下載網址寫進 log。
     * **不要在那邊自己再寫一次 pattern**：pattern 要跟著 token 的格式走，
     * 散成兩份以後只會改到一份。
     *
     * ✅ 2026-12-20 實測確認的範圍：**只有網址裡的憑證會洩漏**，
     * 放在 header（`TronGridService` 的 api_key）或 POST body
     * （`GmailCredentialService` 的 client_secret）的都不會進例外訊息。
     * 所以只有 Telegram 這一支需要遮。
     *
     * @param string|null $text
     * @return string
     */
    public function maskToken($text)
    {
        return (string) preg_replace('#bot\d+:[A-Za-z0-9_-]{20,}#', 'bot<token>', (string) $text);
    }

    /**
     * 取得指定 token 的 API base URL
     *
     * @param string|null $token 不傳則使用預設 token
     * @return string
     */
    private function getBaseUrl($token = null)
    {
        return $this->apiBase . ($token ?: $this->defaultToken);
    }

    /**
     * 設定預設 token（供切換系統用）
     *
     * @param string $token
     * @return void
     */
    public function setToken($token)
    {
        $this->defaultToken = $token;
    }

    /**
     * 取得目前使用中的 Bot ID（token 冒號前的數字）
     *
     * 供 log 判斷「這次呼叫是用哪支 Bot」，token 本身不可寫入 log。
     *
     * @return string|null
     */
    public function getBotId()
    {
        if (!filled($this->defaultToken)) {
            return null;
        }

        return strtok($this->defaultToken, ':') ?: null;
    }

    /**
     * 轉義 HTML 特殊字元，保留 Telegram 允許的標籤
     *
     * @param string $text
     * @return string
     */
    private function escapeHtml($text)
    {
        if (!filled($text)) {
            return $text ?: '';
        }

        // 沒有需要轉義的字元就直接回傳
        if (strpos($text, '<') === false && strpos($text, '&') === false) {
            return $text;
        }

        // 先全部轉義
        $text = htmlspecialchars($text, ENT_NOQUOTES, 'UTF-8');

        // 還原 Telegram 允許的 HTML 標籤
        $allowed = ['b', 'i', 'u', 's', 'code', 'pre', 'a'];
        foreach ($allowed as $tag) {
            $text = preg_replace('/&lt;(' . $tag . ')((?:\s[^&]*?)?)&gt;/i', '<$1$2>', $text);
            $text = str_replace("&lt;/{$tag}&gt;", "</{$tag}>", $text);
        }

        return $text;
    }

    /**
     * 發送訊息到 Telegram 群組
     *
     * @param int        $chatId            Telegram chat_id
     * @param string     $text              訊息內容
     * @param int|null   $replyToMessageId  引用的訊息
     * @param array|null $keyboard          inline keyboard 按鈕列（見 buildInlineKeyboard）
     * @param int|null   $threadId          話題 id（Telegram Topics）。null 就發到主區
     * @return array|null API 回傳
     */
    public function sendMessage($chatId, $text, $replyToMessageId = null, $keyboard = null, $threadId = null)
    {
        // 每次送出都重設 —— 它講的是「剛剛那一次」，留著舊值會讓成功之後
        // 或下一次無關的失敗拿到過期的建議
        $this->migratedChatId = null;

        try {
            $params = [
                'chat_id'    => $chatId,
                'text'       => $this->escapeHtml($text),
                'parse_mode' => 'HTML',
            ];

            /*
             * 話題（Topics）群組要帶 message_thread_id 才會進對的話題。
             *
             * ⚠ **填錯或話題被刪，Telegram 會整則拒收**（message thread not found），
             * 不是退化成發到主區。所以設定錯誤會變成「那一類訊息全部消失」，
             * 只在這裡的 catch 留下 log。
             */
            if (filled($threadId)) {
                $params['message_thread_id'] = (int) $threadId;
            }

            // 被引用的訊息若已被刪除，Telegram 會整則拒收；
            // allow_sending_without_reply 讓它退化成一般訊息而不是失敗
            if (filled($replyToMessageId)) {
                $params['reply_to_message_id'] = (int) $replyToMessageId;
                $params['allow_sending_without_reply'] = true;
            }

            if (filled($keyboard)) {
                $params['reply_markup'] = ['inline_keyboard' => $keyboard];
            }

            $response = $this->client->post("{$this->getBaseUrl()}/sendMessage", [
                'json' => $params,
            ]);

            return json_decode($response->getBody()->getContents(), true);
        } catch (\Exception $e) {
            Log::error('Telegram sendMessage 失敗', [
                'chat_id' => $chatId,
                'error'   => $this->safeMessage($e),
            ]);

            $this->logMigration($chatId, $e);

            return null;
        }
    }

    /**
     * 群組升級成 supergroup 時，把新的 chat_id 單獨記一行
     *
     * ⚠ **開啟「話題」功能會讓 Telegram 把群組升級成 supergroup，chat_id 跟著換**。
     * 舊 id 之後一律回 `group chat was upgraded to a supergroup chat`，新 id 放在
     * 回應的 `parameters.migrate_to_chat_id`。
     *
     * 這支存在的理由：Guzzle 的例外訊息會把 body 截斷，新 id 剛好落在截斷後面 ——
     * 2026-10-06 查「測試訊息送不出去」時，log 裡看得到錯誤卻看不到新 id。
     *
     * @param int|string $chatId
     * @param \Exception $e
     * @return void
     */
    private function logMigration($chatId, \Exception $e)
    {
        if (!($e instanceof \GuzzleHttp\Exception\RequestException) || blank($e->getResponse())) {
            return;
        }

        $body = json_decode((string) $e->getResponse()->getBody(), true);
        $newChatId = Arr::get((array) $body, 'parameters.migrate_to_chat_id');

        if (blank($newChatId)) {
            return;
        }

        $this->migratedChatId = (string) $newChatId;

        Log::error('⚠ Telegram 群組已升級為 supergroup，chat_id 變了', [
            'old_chat_id' => $chatId,
            'new_chat_id' => $newChatId,
            'action'      => '請到後台「通訊管理 → 通知設定 → 支援群組與話題」把 chat_id 換成 new_chat_id',
        ]);
    }

    /**
     * 上一次送出失敗時，Telegram 告知的新 chat_id
     *
     * ⚠ 刻意不自動改設定：那是**悄悄改掉使用者填的值**。
     * 改成把新 id 交給呼叫端，由設定頁的測試按鈕當場顯示出來讓人複製貼上 ——
     * 使用者正好就站在那個欄位前面。
     *
     * @return string|null
     */
    public function migratedChatId()
    {
        return $this->migratedChatId;
    }

    /**
     * 編輯既有訊息的內容與按鈕
     *
     * 支援群組的按鈕按完要就地改成結果並移除按鈕 ——
     * 避免同一張單被按兩次，群組裡也一眼看得出哪些處理完了。
     *
     * @param int        $chatId
     * @param int        $messageId
     * @param string     $text
     * @param array|null $keyboard 傳 null 代表移除按鈕
     * @return array{ok: bool, description: string|null}
     */
    public function editMessageText($chatId, $messageId, $text, $keyboard = null)
    {
        try {
            $params = [
                'chat_id'    => $chatId,
                'message_id' => (int) $messageId,
                'text'       => $this->escapeHtml($text),
                'parse_mode' => 'HTML',
            ];

            if (filled($keyboard)) {
                $params['reply_markup'] = ['inline_keyboard' => $keyboard];
            }

            $response = $this->client->post("{$this->getBaseUrl()}/editMessageText", [
                'json' => $params,
            ]);

            $body = json_decode($response->getBody()->getContents(), true);

            /*
             * ⚠ 回傳形狀對齊 `deleteMessages()`（`ok` ＋ `description`）——
             * 呼叫端要能一致地判斷成敗與原因。
             *
             * ⚠ 既有的唯一呼叫端（`SupportGroupService::editMessage()`）
             * 不看回傳值，所以改形狀不會影響它。
             */
            return [
                'ok'          => (bool) Arr::get((array) $body, 'ok'),
                'description' => Arr::get((array) $body, 'description'),
            ];
        } catch (\Exception $e) {
            /*
             * ⚠⚠ **要挖出 Telegram 給的 `description`。**
             *
             * 客服自己編輯送出去的訊息時（2026-11-25 的功能），
             * 「為什麼改不動」只有這個字串說得出來 —— 訊息太舊、被刪掉了、
             * bot 被踢出群組。只記 `getMessage()` 的話畫面上只能顯示
             * 「失敗」，操作者完全不知道要怎麼辦。
             *
             * ⚠ 這裡**沿用 `deleteMessages()` 的 `errorDescription()`**，
             * 不要另寫一份解析。
             */
            $description = $this->errorDescription($e);

            Log::error('Telegram editMessageText 失敗', [
                'chat_id'     => $chatId,
                'message_id'  => $messageId,
                'description' => $description,
                'error'       => $this->safeMessage($e),
            ]);

            return ['ok' => false, 'description' => $description];
        }
    }

    /**
     * 批次刪除訊息
     *
     * ⚠⚠ **Telegram 只允許刪送出未滿 48 小時的訊息**，超過就永久刪不掉。
     * 這是 Telegram 的限制，不是權限問題，也沒有任何參數可以放寬。
     *
     * ⚠ **刪不掉的訊息會被靜默跳過、整批仍回傳成功** —— 所以拿不到逐則
     * 結果，分不出「我刪掉的」與「對方早就自己刪掉的」。呼叫端不要試圖
     * 從回傳值推論單則狀態（48 小時那條線請自己用送出時間算）。
     *
     * ⚠ 私訊中 bot 可以刪**雙方**的訊息，所以這支會把同仁那一側也清掉 ——
     * 那正是目的，但也意味著**他還沒讀的通知會一起消失**。
     *
     * @param int|string $chatId
     * @param array      $messageIds 一次最多 100 則（Telegram 的限制）
     * @return array{ok: bool, description: string|null}
     */
    public function deleteMessages($chatId, array $messageIds)
    {
        if (blank($messageIds)) {
            return ['ok' => true, 'description' => null];
        }

        try {
            $response = $this->client->post("{$this->getBaseUrl()}/deleteMessages", [
                'json' => [
                    'chat_id'     => $chatId,
                    'message_ids' => array_values(array_map('intval', $messageIds)),
                ],
            ]);

            $body = json_decode($response->getBody()->getContents(), true);

            return [
                'ok'          => (bool) Arr::get((array) $body, 'ok'),
                'description' => Arr::get((array) $body, 'description'),
            ];
        } catch (\Exception $e) {
            $description = $this->errorDescription($e);

            Log::warning('Telegram deleteMessages 失敗', [
                'chat_id'     => $chatId,
                'count'       => count($messageIds),
                'description' => $description,
                'error'       => $this->safeMessage($e),
            ]);

            return ['ok' => false, 'description' => $description];
        }
    }

    /**
     * 從 Guzzle 例外裡挖出 Telegram 給的 `description`
     *
     * ⚠ 這個字串是唯一能說明「為什麼刪不掉」的線索（被封鎖、chat 不存在、
     * 訊息太舊…）。只記 `$e->getMessage()` 的話只會看到 HTTP 400，
     * 完全看不出要去處理什麼。
     *
     * @param \Exception $e
     * @return string|null
     */
    private function errorDescription(\Exception $e)
    {
        if (!($e instanceof \GuzzleHttp\Exception\RequestException) || blank($e->getResponse())) {
            return null;
        }

        $body = json_decode((string) $e->getResponse()->getBody(), true);

        return Arr::get((array) $body, 'description');
    }

    /**
     * 回應 callback_query
     *
     * 按下按鈕後一定要回這支，否則 Telegram 客戶端上的按鈕會一直轉圈。
     *
     * @param string      $callbackQueryId
     * @param string|null $text 顯示在畫面上方的小提示
     * @return array|null
     */
    public function answerCallbackQuery($callbackQueryId, $text = null)
    {
        try {
            $params = ['callback_query_id' => $callbackQueryId];

            if (filled($text)) {
                $params['text'] = $text;
            }

            $response = $this->client->post("{$this->getBaseUrl()}/answerCallbackQuery", [
                'json' => $params,
            ]);

            return json_decode($response->getBody()->getContents(), true);
        } catch (\Exception $e) {
            Log::error('Telegram answerCallbackQuery 失敗', [
                'callback_query_id' => $callbackQueryId,
                'error'             => $this->safeMessage($e),
            ]);

            return null;
        }
    }

    /**
     * 設定 Webhook URL
     *
     * @param string $url Webhook URL（需 HTTPS）
     * @return array|null
     */
    public function setWebhook($url)
    {
        try {
            $params = [
                'url' => $url,
            ];

            $secret = config('telegram.webhook_secret');
            if (filled($secret)) {
                $params['secret_token'] = $secret;
            }

            $response = $this->client->post("{$this->getBaseUrl()}/setWebhook", [
                'json' => $params,
            ]);

            return json_decode($response->getBody()->getContents(), true);
        } catch (\Exception $e) {
            Log::error('Telegram setWebhook 失敗', ['error' => $this->safeMessage($e)]);

            return null;
        }
    }

    /**
     * 發送圖片到 Telegram 群組
     *
     * @param int         $chatId
     * @param string      $photoUrl 圖片 URL 或本地路徑
     * @param string|null $caption  圖片說明文字
     * @return array|null
     */
    public function sendPhoto($chatId, $photoUrl, $caption = null, $threadId = null)
    {
        try {
            $localPath = $this->resolveLocalPath($photoUrl);

            // 本站自己的圖片直接 multipart 上傳，不要讓 Telegram 反過來抓我們的網址
            // （APP_URL 為 localhost 或內網時，Telegram 會回 wrong HTTP URL specified）
            if (filled($localPath)) {
                // 超長／超寬的截圖 Telegram 不收（PHOTO_INVALID_DIMENSIONS），
                // 改以檔案傳送 —— 顯示成檔案總比整則訊息送不出去好，而且原圖不會被壓縮
                if (!$this->isValidPhotoDimensions($localPath)) {
                    Log::info('Telegram 圖片尺寸不符 photo 規格，改以檔案傳送', [
                        'chat_id' => $chatId,
                        'photo'   => $photoUrl,
                    ]);

                    return $this->sendDocument($chatId, $localPath, basename($localPath), $caption, $threadId);
                }

                return $this->postMultipart('sendPhoto', $chatId, [
                    ['name' => 'photo', 'contents' => fopen($localPath, 'r'), 'filename' => basename($localPath)],
                ], $caption, $threadId);
            }

            $data = [
                'chat_id' => $chatId,
                'photo'   => $photoUrl,
            ];

            if (filled($threadId)) {
                $data['message_thread_id'] = (int) $threadId;
            }

            if (filled($caption)) {
                $data['caption'] = $this->escapeHtml($caption);
                $data['parse_mode'] = 'HTML';
            }

            $response = $this->client->post("{$this->getBaseUrl()}/sendPhoto", [
                'json' => $data,
            ]);

            return json_decode($response->getBody()->getContents(), true);
        } catch (\Exception $e) {
            Log::error('Telegram sendPhoto 失敗', [
                'chat_id' => $chatId,
                'photo'   => $photoUrl,
                'error'   => $this->safeMessage($e),
            ]);

            return null;
        }
    }

    /**
     * 圖片是否符合 Telegram photo 規格
     *
     * Telegram 的限制：寬 + 高 ≤ 10000，且長短邊比例不得超過 20:1，
     * 超過會回 400 PHOTO_INVALID_DIMENSIONS。長截圖與超寬截圖很容易踩到。
     * 讀不到尺寸時回 true，讓它照原流程送、由 Telegram 自行判斷。
     *
     * @param string $path 本地絕對路徑
     * @return bool
     */
    private function isValidPhotoDimensions($path)
    {
        $size = @getimagesize($path);
        if ($size === false) {
            return true;
        }

        $width = (int) $size[0];
        $height = (int) $size[1];
        if ($width < 1 || $height < 1) {
            return true;
        }

        if ($width + $height > config('constants.TELEGRAM.PHOTO.MAX_DIMENSION_SUM')) {
            return false;
        }

        return max($width, $height) / min($width, $height) <= config('constants.TELEGRAM.PHOTO.MAX_RATIO');
    }

    /**
     * 把 public disk 產生的 URL 還原成本地絕對路徑
     *
     * 外部網址（非本站 storage）回傳 null，交由 Telegram 自行抓取。
     *
     * @param string $url
     * @return string|null
     */
    private function resolveLocalPath($url)
    {
        // 只比對路徑不比對 host：同一份檔案的網址可能帶不同 host
        // （APP_URL 是 localhost、實際請求卻是 tripartite_gold_cs 或正式網域），
        // 用完整網址前綴比對會誤判成外部網址而讓 Telegram 反向抓取，最後 400。
        $path = parse_url((string) $url, PHP_URL_PATH);
        if (!filled($path)) {
            return null;
        }

        $publicPath = parse_url((string) config('filesystems.disks.public.url'), PHP_URL_PATH);
        $publicPath = rtrim($publicPath ?: '/storage', '/');

        if (strpos($path, $publicPath . '/') !== 0) {
            return null;
        }

        $relative = ltrim(substr($path, strlen($publicPath)), '/');
        $file = Storage::disk('public')->path(rawurldecode($relative));

        return file_exists($file) ? $file : null;
    }

    /**
     * 以 multipart 送出（含 caption 處理），供本地檔案上傳共用
     *
     * @param string      $method    Telegram API method
     * @param int         $chatId
     * @param array       $parts     除了 chat_id / caption 以外的 multipart 欄位
     * @param string|null $caption
     * @return array|null
     */
    private function postMultipart($method, $chatId, array $parts, $caption = null, $threadId = null)
    {
        $multipart = array_merge(
            [['name' => 'chat_id', 'contents' => (string) $chatId]],
            $parts
        );

        if (filled($threadId)) {
            $multipart[] = ['name' => 'message_thread_id', 'contents' => (string) (int) $threadId];
        }

        if (filled($caption)) {
            $multipart[] = ['name' => 'caption', 'contents' => $this->escapeHtml($caption)];
            $multipart[] = ['name' => 'parse_mode', 'contents' => 'HTML'];
        }

        // ⚠ 走 uploadClient：圖片要整個上傳完才會收到回應，10 秒不夠
        $response = $this->uploadClient->post("{$this->getBaseUrl()}/{$method}", [
            'multipart' => $multipart,
        ]);

        return json_decode($response->getBody()->getContents(), true);
    }

    /**
     * 發送多張圖片（相簿）到 Telegram 群組
     *
     * @param int         $chatId
     * @param array       $photoUrls 圖片 URL 陣列
     * @param string|null $caption   說明文字（僅顯示在第一張）
     * @return array|null
     */
    public function sendMediaGroup($chatId, $photoUrls, $caption = null)
    {
        try {
            $media = [];
            $files = [];

            foreach ($photoUrls as $idx => $url) {
                $localPath = $this->resolveLocalPath($url);

                if (filled($localPath)) {
                    // 本站圖片用 attach:// 對應到同一個 multipart 的檔案欄位
                    $field = "photo{$idx}";
                    $files[] = ['name' => $field, 'contents' => fopen($localPath, 'r'), 'filename' => basename($localPath)];
                    $item = ['type' => 'photo', 'media' => "attach://{$field}"];
                } else {
                    $item = ['type' => 'photo', 'media' => $url];
                }

                if ($idx === 0 && filled($caption)) {
                    $item['caption'] = $this->escapeHtml($caption);
                    $item['parse_mode'] = 'HTML';
                }
                $media[] = $item;
            }

            $multipart = array_merge(
                [
                    ['name' => 'chat_id', 'contents' => (string) $chatId],
                    ['name' => 'media', 'contents' => json_encode($media)],
                ],
                $files
            );

            // ⚠ 走 uploadClient：相簿是「多張圖一次傳」，比單張更需要時間
            $response = $this->uploadClient->post("{$this->getBaseUrl()}/sendMediaGroup", [
                'multipart' => $multipart,
            ]);

            return json_decode($response->getBody()->getContents(), true);
        } catch (\Exception $e) {
            Log::error('Telegram sendMediaGroup 失敗', [
                'chat_id' => $chatId,
                'error'   => $this->safeMessage($e),
            ]);

            return null;
        }
    }

    /**
     * 發送文件到 Telegram 群組（本地檔案）
     *
     * @param int         $chatId   Telegram chat_id
     * @param string      $filePath 本地檔案絕對路徑
     * @param string|null $filename 顯示的檔名
     * @param string|null $caption  說明文字
     * @param int|null    $threadId 話題 id（Telegram Topics）
     * @return array|null
     */
    public function sendDocument($chatId, $filePath, $filename = null, $caption = null, $threadId = null)
    {
        try {
            $multipart = [
                ['name' => 'chat_id', 'contents' => (string) $chatId],
                ['name' => 'document', 'contents' => fopen($filePath, 'r'), 'filename' => filled($filename) ? $filename : basename($filePath)],
            ];

            if (filled($threadId)) {
                $multipart[] = ['name' => 'message_thread_id', 'contents' => (string) (int) $threadId];
            }

            if (filled($caption)) {
                $multipart[] = ['name' => 'caption', 'contents' => $this->escapeHtml($caption)];
                $multipart[] = ['name' => 'parse_mode', 'contents' => 'HTML'];
            }

            /*
             * ⚠⚠ 走 `uploadClient`（120 秒）而不是 `client`（10 秒）。
             *
             * 2026-12-20 正式機傳 PDF 全部失敗就是因為這裡用了 10 秒的那一個：
             * `cURL error 28 … with 0 bytes received` —— 檔案還沒傳完就被切斷。
             */
            $response = $this->uploadClient->post("{$this->getBaseUrl()}/sendDocument", [
                'multipart' => $multipart,
            ]);

            return json_decode($response->getBody()->getContents(), true);
        } catch (\Exception $e) {
            /*
             * ⚠ 把**檔案大小**也記下來。2026-12-20 那次查了好一陣子才確定是
             * 「傳不完」而不是「Telegram 拒收」—— 當時 log 裡只有路徑，
             * 得自己跑去機器上 `ls -l` 才知道多大。
             */
            Log::error('Telegram sendDocument 失敗', [
                'chat_id' => $chatId,
                'file'    => $filePath,
                'size_kb' => file_exists($filePath) ? (int) round(filesize($filePath) / 1024) : null,
                'timeout' => (int) config('telegram.upload_timeout', 120),
                'error'   => $this->safeMessage($e),
            ]);

            return null;
        }
    }

    /**
     * 對指定訊息設定表情回應
     *
     * @param int    $chatId    Telegram chat_id
     * @param int    $messageId Telegram message_id
     * @param string $emoji     表情符號（如 👍）
     * @return array|null
     */
    public function setMessageReaction($chatId, $messageId, $emoji)
    {
        try {
            $response = $this->client->post("{$this->getBaseUrl()}/setMessageReaction", [
                'json' => [
                    'chat_id'    => $chatId,
                    'message_id' => $messageId,
                    'reaction'   => [
                        ['type' => 'emoji', 'emoji' => $emoji],
                    ],
                ],
            ]);

            return json_decode($response->getBody()->getContents(), true);
        } catch (\Exception $e) {
            Log::error('Telegram setMessageReaction 失敗', [
                'chat_id'    => $chatId,
                'message_id' => $messageId,
                'emoji'      => $emoji,
                'error'      => $this->safeMessage($e),
            ]);

            return null;
        }
    }

    /**
     * 取得 Telegram 檔案的下載 URL
     *
     * @param string $fileId Telegram file_id
     * @return string|null
     */
    public function getFileUrl($fileId)
    {
        try {
            $response = $this->client->post("{$this->getBaseUrl()}/getFile", [
                'json' => ['file_id' => $fileId],
            ]);

            $body = json_decode($response->getBody()->getContents(), true);

            if (!($body['ok'] ?? false)) {
                return null;
            }

            $filePath = $body['result']['file_path'] ?? null;

            if (!filled($filePath)) {
                return null;
            }

            return "https://api.telegram.org/file/bot{$this->defaultToken}/{$filePath}";
        } catch (\Exception $e) {
            Log::error('Telegram getFile 失敗', ['file_id' => $fileId, 'error' => $this->safeMessage($e)]);

            return null;
        }
    }

    /**
     * 這個 Bot 自己的 username（不含 @）
     *
     * ⚠ **要快取**：判斷「這則訊息有沒有 tag 我」每一則都要用，
     * 每則都打一次 API 是把 webhook 的延遲綁在 Telegram 的回應時間上。
     * Bot 的 username 幾乎不會變，一天問一次綽綽有餘。
     *
     * ⚠ 失敗時回 null 而不是空字串 —— 呼叫端要分得出「查不到」
     * 與「真的沒有名字」：前者不該把訊息當成 tag 到自己。
     *
     * @return string|null
     */
    public function getMyUsername()
    {
        /*
         * ⚠ 快取 key 要帶 **Bot id**：這個專案是多 Bot（`switchBotToken()`
         * 會依站台換 token），共用一個 key 的話，第二支 Bot 會拿到第一支的
         * 名字，「有沒有 tag 到我」就會整個判錯。
         */
        $key = "telegram.bot.username.{$this->getBotId()}";
        $cached = Cache::get($key);

        if (filled($cached)) {
            return (string) $cached;
        }

        /*
         * ⚠ **失敗也要寫快取**，不能用 `Cache::remember`。
         *
         * remember 存進 null 等於沒存，下一則訊息又會再打一次 getMe ——
         * 而這支是在 webhook 的同步流程裡被呼叫的，Telegram 連不上時
         * 每則訊息都要等 client 的 10 秒逾時，webhook 會被拖垮、
         * Telegram 跟著重送。
         *
         * 所以失敗時存一個空字串當「問過了，沒問到」，短 TTL 讓它自己復原。
         */
        if ($cached === '') {
            return null;
        }

        $username = $this->fetchMyUsername();

        Cache::put($key, (string) $username, filled($username) ? now()->addDay() : now()->addMinutes(10));

        return $username;
    }

    /**
     * 真的去問 Telegram「我是誰」
     *
     * @return string|null
     */
    private function fetchMyUsername()
    {
        try {
            $response = $this->client->get("{$this->getBaseUrl()}/getMe");
            $body = json_decode($response->getBody()->getContents(), true);
            $username = Arr::get((array) $body, 'result.username');

            return filled($username) ? (string) $username : null;
        } catch (\Exception $e) {
            Log::error('Telegram getMe 失敗', ['error' => $this->safeMessage($e)]);

            return null;
        }
    }

    /**
     * 取得最近的 updates（需先關閉 webhook）
     *
     * @param int $limit
     * @return array|null
     */
    public function getUpdates($limit = 100)
    {
        try {
            $response = $this->client->post("{$this->getBaseUrl()}/getUpdates", [
                'json' => ['limit' => $limit],
            ]);

            return json_decode($response->getBody()->getContents(), true);
        } catch (\Exception $e) {
            Log::error('Telegram getUpdates 失敗', ['error' => $this->safeMessage($e)]);

            return null;
        }
    }

    /**
     * 取得目前 Webhook 資訊
     *
     * @return array|null
     */
    public function getWebhookInfo()
    {
        try {
            $response = $this->client->get("{$this->getBaseUrl()}/getWebhookInfo");

            return json_decode($response->getBody()->getContents(), true);
        } catch (\Exception $e) {
            Log::error('Telegram getWebhookInfo 失敗', ['error' => $this->safeMessage($e)]);

            return null;
        }
    }

    /**
     * 刪除 Webhook
     *
     * @return array|null
     */
    public function deleteWebhook()
    {
        try {
            $response = $this->client->post("{$this->getBaseUrl()}/deleteWebhook");

            return json_decode($response->getBody()->getContents(), true);
        } catch (\Exception $e) {
            Log::error('Telegram deleteWebhook 失敗', ['error' => $this->safeMessage($e)]);

            return null;
        }
    }
}
