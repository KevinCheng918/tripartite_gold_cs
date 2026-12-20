<?php

/**
 * Telegram Bot 設定
 *
 * bot_token：Telegram Bot API Token
 * webhook_secret：Webhook 驗證密鑰（X-Telegram-Bot-Api-Secret-Token）
 */

return [
    'bot_token'      => env('TELEGRAM_BOT_TOKEN'),
    'webhook_secret' => env('TELEGRAM_WEBHOOK_SECRET'),
    'api_base'       => 'https://api.telegram.org/bot',

    /*
     * HTTP 逾時（秒）。
     *
     * ⚠⚠ **上傳型與純文字型一定要分開。**
     *
     * Guzzle 的 `timeout` 是「**整個請求完成**」的上限，不是連線上限。
     * `sendDocument`／`sendPhoto`／`sendMediaGroup` 走 `multipart` ——
     * 它們要**把整個檔案位元組上傳到 Telegram** 才會開始收回應。
     *
     * 2026-12-20 正式機的實際災情（兩次都卡在同一個 10 秒）：
     *
     * > cURL error 28: Operation timed out after 10000 milliseconds
     * > with **0 bytes received** … /sendDocument
     *
     * 「0 bytes received」就是這個意思 —— **不是 Telegram 沒回應，是 10 秒內
     * 根本還沒上傳完**。文件區允許到 **20MB**
     * （`UploadFileRequest::$maxKb = 20480`），10 秒要傳完需要穩定 16Mbps
     * 以上的對外上行，正式機到國外的 `api.telegram.org` 不可能穩定達到。
     *
     * ⚠ **純文字那一條不要跟著放寬**：`sendMessage` 走在 webhook 與排程裡，
     * 它若也等到 120 秒，一次 Telegram 抽風就會把 webhook 塞住
     * （webhook 本來就不該久等，見 `AutoReplyJob` 的註解）。
     *
     * ⚠ 這個值是**上限不是目標**。它不會讓傳檔變快，只是不要在還在傳的時候
     * 把連線切斷。真的要讓客服不必等，得把送出丟進佇列（另一件事）。
     */
    'timeout'        => (int) env('TELEGRAM_TIMEOUT', 10),
    'upload_timeout' => (int) env('TELEGRAM_UPLOAD_TIMEOUT', 120),
];
