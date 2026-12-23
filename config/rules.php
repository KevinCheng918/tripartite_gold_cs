<?php

/**
 * 共用驗證規則
 *
 * 對齊主系統 tripartite_gold 的 config/rules.php 風格，
 * 透過 config('rules.XXX') 取值。
 */

return [
    /*
     * 班別自訂的交接時間（`HH:mm`）。
     *
     * ⚠ **一定要 `nullable`**：留空代表「沿用下一班回訊開始」這個原本的
     * 推導，不是「不交接」。新增與編輯兩支都要用同一條，
     * 不然會出現「編輯存得進去、新增存不進去」這種各寫各的狀況。
     */
    'SHIFT_HANDOVER_TIME' => 'nullable|date_format:H:i',

    /*
     * 撤銷請假時填的理由。
     *
     * ⚠ **不強制填**：他可能就是單純不請了，硬要他編一個理由
     * 只會得到一堆「不請了」。審核的人看日期與假別就夠判斷了。
     */
    'LEAVE_CANCEL_REASON' => 'nullable|string|max:500',

    /*
     * 改掉已送出訊息時的新內容。
     *
     * ⚠ **必填**：要清空那一則的話該用「撤回」，不是把它改成空白 ——
     * Telegram 本來就不接受空訊息，而留一則空的在對話裡更難看。
     *
     * ⚠ 上限用 Telegram 的 4096（那是 `sendMessage` 的硬限制），
     * 超過的話 API 會直接拒收。
     */
    'TELEGRAM_EDIT_CONTENT' => 'required|string|max:4096',
    'TELEGRAM_GROUP_ID'     => 'required|integer',

    /*
     * 題庫附圖的大小上限（KB）。
     *
     * ⚠ 跟對話窗傳圖同一個數字（5MB）—— 兩邊最後都是走
     * `sendPhoto()` 送給 Telegram，限制不一致的話會出現
     * 「後台存得進去、送的時候才失敗」。
     */
    'QUICK_REPLY_IMAGE_MAX_KB' => 5120,

    // 送出時的文字長度（跟一般回覆一致）
    'QUICK_REPLY_SEND_CONTENT_MAX' => 4000,

    /*
     * 一次最多送幾張圖。
     *
     * ⚠ **一張圖就是一則訊息**（Telegram 的相簿要另一支 API），
     * 所以這個數字等於「一次會洗出幾則」—— 開太大等於允許洗版。
     */
    'QUICK_REPLY_SEND_IMAGE_MAX' => 10,

    'USER_ACCOUNT_REGEX'  => 'regex:/^[A-Za-z0-9\_]{4,20}$/',
    'USER_PASSWORD_REGEX' => 'regex:/^[A-Za-z0-9!@#$%^&*()_+\-=\[\]{}|;:,.<>?\/?]{8,}$/',

    /*
     * Telegram 帳號（不含 @）。用來在內部群組 tag 人。
     */
    'TELEGRAM_USERNAME_REGEX' => 'regex:/^@?[A-Za-z0-9_]{5,32}$/',

    /*
     * 打 `@` 搜尋成員時的關鍵字長度上限。
     *
     * ⚠ 刻意**不套上面那條 username 規則**：客服可能在打中文顯示名稱，
     * 而名冊的 `display_name` 本來就不是 username 格式。只限長度，
     * 避免有人把一整段話當成搜尋條件送進來。
     */
    'MENTION_KEYWORD_MAX' => 64,

    /*
     * Telegram 群組的 chat_id。
     *
     * 群組是**負數**，所以不能用 integer 規則（會把負號擋掉），得用 regex。
     */
    'TELEGRAM_CHAT_ID_REGEX' => 'regex:/^-?\d{5,20}$/',

    /*
     * 點數欄位的數值上限。
     *
     * station.credits 與 station.credit_alert_threshold 都是 decimal(15,2)，
     * 超過這個值寫進去會被 MySQL 截斷（非 strict mode）或直接報錯。
     *
     * 告警門檻的驗證有三個入口（繳款設定的全域門檻、站台新增、站台更新），
     * 各自寫一次魔術數字遲早會改一邊漏兩邊。
     */
    'STATION_CREDIT_MAX' => 99999999999999,

    /*
     * 要送到 Telegram 的公版字數上限。
     *
     * Telegram 單則訊息的硬上限是 4096，這裡抓一半 —— 公版裡的變數
     * （站台名、匯率、點數…）代換後只會更長，留餘裕才不會在送出當下才爆。
     *
     * 目前有兩個公版用它（站台餘點告警、每日匯率報價），各寫一次就會
     * 改一邊忘一邊。
     */
    'TELEGRAM_TEMPLATE_MAX' => 2000,

    /*
     * 上傳檔案禁止的副檔名
     *
     * 上傳目的地在 storage/app/public 底下、對外可直接存取，
     * 若讓可執行或腳本類檔案進來，等於開了一條執行任意程式碼的路。
     *
     * 任務看板附件與 Telegram 傳檔共用同一份，各自複製一份遲早會改一邊漏一邊。
     */
    'UPLOAD_BLOCKED_EXTENSIONS' => [
        'php', 'phtml', 'php3', 'php4', 'php5', 'php7', 'phps', 'phar',
        'exe', 'com', 'bat', 'cmd', 'msi', 'scr',
        'sh', 'bash', 'zsh', 'ps1',
        'jsp', 'jspx', 'asp', 'aspx', 'cgi', 'pl',
        'htaccess', 'htpasswd',
    ],

    /*
     * AI 引擎頁「測試」按鈕要測哪一把憑證。
     *
     * ⚠ 必須是白名單：這個值決定去讀哪一把金鑰，認不得的值會落到主要那條 ——
     * 使用者按「測試備援」卻測到訂閱 token，拿到的「正常」是假的。
     */
    /*
     * 請假的假別（需求方 2026-11-05）。
     *
     * ⚠ **白名單裡沒有 `unclassified`** —— 那是改版前舊資料的標記，
     * 不是給人選的。放行的話使用者就有一種不扣額度的假可以送。
     */
    'LEAVE_TYPE_IN' => 'in:annual,sick,personal',

    'SETTING_CREDENTIAL_TYPE_IN' => 'in:claude,fallback',

    /*
     * 報表頁一次能查多長的期間（天）。
     *
     * ⚠ 一定要有上限。沒有的話，使用者（或被亂改的網址）可以要求「2020-01-01
     * 到今天」，那是一次把幾年的出勤與提醒紀錄全撈進記憶體再跑迴圈 ——
     * 畫面會卡死，而且是查不出原因的那種慢。
     *
     * 一年足夠回看任何一段期間；真的要更長的，分兩次查。
     */
    'REPORT_RANGE_MAX_DAYS' => 366,

    /*
     * TRON 錢包地址：`T` 開頭、base58、總長 34。
     *
     * ⚠ 存的是**裸的 pattern** 而不是 `regex:...` 的規則字串 ——
     * `TronGridService::isValidAddress()` 要拿去 `preg_match`，
     * Request 那邊自己加 `regex:` 前綴。寫成兩份遲早會改一邊漏一邊，
     * 而漏掉的後果是「通知安靜地不會來」，沒有人會發現。
     *
     * base58 的字母表沒有 0、O、I、l（容易看錯的那幾個）。
     */
    'TRON_ADDRESS_PATTERN' => '/^T[1-9A-HJ-NP-Za-km-z]{33}$/',

    /*
     * 錢包通知的最低金額門檻上限。
     *
     * 填太大等於把通知整個關掉卻看不出來 —— 給一個明顯不合理的上限擋住手滑。
     */
    'WALLET_MIN_AMOUNT_MAX' => 1000000,

    // 一次最多監聽幾個錢包。每個錢包每分鐘各一次 API 呼叫，不能無限加
    'WALLET_ADDRESS_MAX' => 20,

    // 規章標題長度。對齊 `project_regulation.title` 的 varchar(100)
    'REGULATION_TITLE_MAX' => 100,

    /*
     * 規章內容的字數上限。
     *
     * ⚠ 欄位是 `longtext`（約 4GB），這個數字純粹是**不讓人把一整本手冊
     * 貼進來** —— 小幫手要把它分段發到 Telegram，20 萬字會變成 50 則訊息。
     *
     * ⚠ 要用 `max:` 擋在寫入之前。靠欄位擋的話，MySQL 非 strict mode
     * 是**安靜截斷**，存檔看起來成功、後面少一段卻沒有人會發現。
     */
    'REGULATION_CONTENT_MAX' => 50000,

    /*
     * 自動回覆轉人工時的靜置分鐘數（關閉的人在 modal 當場填）。
     *
     * ⚠ **下限不只是防呆**：客服思考、打字、等客人看訊息，對話安靜 3～5 分鐘
     * 很常見。填 1 分鐘會讓 AI 在人工處理的中途插話 —— 靜置基準擋不住
     * 這麼短的值。
     *
     * ⚠ **上限的理由相反**：填一週等於「忘記」，自動恢復對那一筆就失效了。
     *
     * ⚠ 同一組數字也寫在 `constants.AUTO_REPLY_RESUME.MIN_MINUTES` / `MAX_MINUTES`
     * （給設定頁 hint 與 Service 夾值用）。改這裡要一起改 —— 兩邊分岔的話，
     * 介面會說一套、驗證擋另一套。
     */
    'AUTO_REPLY_RESUME_MIN_MINUTES' => 5,
    'AUTO_REPLY_RESUME_MAX_MINUTES' => 1440,

    /*
     * 私訊自動清除要保留最近幾小時。
     *
     * ⚠⚠ **上限必須小於 Telegram 的 48 小時刪除窗口**（`constants.STAFF_DM_WIPE
     * .DELETE_WINDOW_HOURS`）。填 48 以上的話，排程撈出來的訊息永遠都已經
     * 過期 —— **自動清除看起來開著，卻一則都清不掉而且不報錯**。
     * 留 1 小時餘裕給排程本身的執行時間，所以是 47。
     *
     * ⚠ 下限 1 小時：私訊**就是通知本身**（逾時升級那則是唯一告訴人「哪張單
     * 逾時了」的東西）。保留時間太短，等於通知剛發出去就被清掉。
     *
     * ⚠ 同一組數字也寫在 `constants.STAFF_DM_WIPE.MIN_KEEP_HOURS` /
     * `MAX_KEEP_HOURS`（給設定頁 hint 與 Service 用）。改這裡要一起改 ——
     * 兩邊分岔的話，介面會說一套、驗證擋另一套。
     */
    'STAFF_DM_WIPE_MIN_KEEP_HOURS' => 1,
    'STAFF_DM_WIPE_MAX_KEEP_HOURS' => 47,

    /*
     * 交接相關的「每隔幾分鐘再催」界限。
     *
     * ⚠⚠ **下限刻意是 5 而不是 1**：交接這一家族的催促**全部沒有次數上限**
     * —— 交接本身「催到他完成」（需求方 2026-11-08），總覽確認「直到按下
     * 確認」（需求方 2026-12-06）。間隔填 1 分鐘等於每分鐘 tag 一群人
     * 直到有人動，那不是提醒，是攻擊。控制吵不吵的**唯一**旋鈕就是它。
     *
     * ⚠ 上限 1440（一天）：再長就等於關掉，而關掉有自己的開關。
     *
     * ⚠ 兩條催促共用同一組界限（`interval_minutes` 與
     * `confirm_interval_minutes`，見 `UpdateShiftHandoverRequest`）——
     * 它們面對的是同一件事：沒有上限的催促。各寫一份遲早會分岔。
     */
    'HANDOVER_REMIND_MIN_MINUTES' => 5,
    'HANDOVER_REMIND_MAX_MINUTES' => 1440,

    /*
     * 備忘錄（需求方 2026-12-15）。
     *
     * ⚠ 圖片上限沿用公告範本那一組數字 —— 兩邊都走 `ImageUploadService`
     * 與同一組 Telegram 傳送限制，各訂一套只會讓其中一邊「存得進去卻發不出去」。
     */
    'MEMO_TITLE_MAX'   => 100,
    'MEMO_CONTENT_MAX' => 5000,

    /*
     * 任務留言的表情回應（需求方 2026-12-23）。
     *
     * ⚠ `max:32` 要跟 migration 的 `varchar(32)` 對齊 —— 這裡放過去、
     * DB 擋下來的話，使用者看到的會是 500 而不是「這個表情不能用」。
     *
     * ⚠⚠ **光有這一條還不夠。** 真正把關的是 `ToggleReactionRequest`
     * 另外加的 `Rule::in(constants.TASK.REACTION.ALL)` —— 少了它，
     * 任何 32 字元以內的字串都進得了資料庫，而那串字會被原樣畫在留言底下。
     * 清單是動態的（config），所以沒辦法寫死在這裡。
     */
    'TASK_REACTION_EMOJI' => 'required|string|max:32',
];
