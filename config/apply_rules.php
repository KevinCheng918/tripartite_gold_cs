<?php

/**
 * 開單 API 的欄位規則與錯誤碼（快照）
 *
 * 客人貼開單 request 過來時，照這份表逐條預排查。
 *
 * ⚠ **這是快照，不是即時的。** 來源是主專案：
 * - `app/Http/Requests/ApiWithdrawApplyRequest.php`（代付的驗證規則與錯誤碼對應）
 * - `app/Http/Requests/ApiDepositApplyRequest.php`（代收）
 * - `config/errors.php`（錯誤碼）
 * - `database/migrations/*_create_withdraw_records_table.php`（資料庫欄位長度）
 * - `database/migrations/*_create_deposit_records_table.php`
 *
 * 客服系統讀不到主專案的檔案（不同部署），主專案改了驗證規則或欄位長度，
 * 這邊要**重新掃一次**。
 *
 * ⚠⚠ **一定要兩層都查：`rule` 與 `db`。**
 *
 * 這是整份表存在的理由。`-1 订单異常` 是 controller 最外層
 * `catch (\Exception)` 掉出來的通用錯誤 —— 欄位驗證失敗都有各自的專屬碼
 * （`-3`、`-4`、`-18`…），所以**只看驗證規則永遠解釋不了 `-1`**。
 *
 * 真正的 `-1` 來源是**驗證放行、但寫不進資料庫**的那段落差：
 * 例如 `bank_branch_code` 驗 `max:15` 而欄位是 `varchar(10)` ——
 * 11~15 個字過得了驗證，`INSERT` 時爆掉，拋的是 PDO 例外不是
 * `ApiErrorException`，於是變成 `-1`。
 *
 * 需求方 2026-10-21 提供的實例就是這一種：`bank_branch_code` 填了
 * 「台北富邦鼓山分行(6823)」共 14 字（正確值是 `6823`）。
 *
 * 掃描時間：2026-10-21
 *
 * @see .claude/knowledge/features/apply-error-diagnose.md
 */
return [
    /*
     * 從 `請求URL` 認出是哪一種開單。
     *
     * ⚠ 代收與代付的規則**不一樣**（最明顯的是 `order_sn` 的正則），
     * 判錯邊就會給出完全錯誤的診斷。
     */
    'ENDPOINTS' => [
        '/api/withdraw' => 'withdraw',
        '/api/deposit'  => 'deposit',
    ],

    'FLOW_LABEL' => [
        'withdraw' => '代付開單',
        'deposit'  => '代收開單',
    ],

    /*
     * 錯誤碼的意義。
     *
     * ⚠ `-1` 要特別講明「不是欄位驗證失敗」，不然看的人會照著欄位去改，
     * 改完還是一樣錯。
     */
    'CODES' => [
        'withdraw' => [
            -1  => '通用錯誤（订单異常）',
            -2  => '商戶訂單號已存在',
            -3  => '商戶訂單號格式異常',
            -4  => '金額異常',
            -5  => '銀行名稱必填',
            -6  => '銀行代碼必填',
            -7  => '銀行帳號必填',
            -8  => '商戶餘額不足',
            -9  => '分行名稱必填',
            -10 => '分行代碼必填',
            -11 => '姓名必填',
            -12 => '身分證必填',
            -13 => '電話必填',
            -14 => '銀行名稱格式異常',
            -15 => '銀行代碼格式異常',
            -16 => '銀行帳號格式異常',
            -17 => '分行名稱格式異常',
            -18 => '分行代碼格式異常',
            -19 => '電話格式異常',
            /*
             * ⚠ 文件 v1.3.9（2026-11-25）才新增的：
             * 「新增代付 Parameters.email ＼ Response.code( -20 )」。
             * 漏掉的症狀是預排查只印「錯誤碼：-20」，括號裡那句說明是空的。
             */
            -20 => '會員電子信箱必填',
        ],
        'deposit' => [
            -1  => '通用錯誤（订单異常）',
            -2  => '商戶訂單號已存在',
            -3  => '商戶訂單號格式異常',
            -4  => '金額異常',
            -5  => '銀行名稱必填',
            -6  => '銀行代碼必填',
            -7  => '銀行帳號必填',
            -8  => '姓名必填',
            // ⚠ 文件寫的是「格式異常」不是「必填」（2026-12-24 對齊）
            -9  => '繳費內容格式異常',
            -10 => '類型異常',
            // ⚠ 文件寫的是「繳費超商代碼異常」（2026-12-24 對齊）
            -11 => '繳費超商代碼異常',
            -12 => '同單多組銀行資料異常',
            -13 => '付款人電話必填',
            -14 => '身分證必填',
            -15 => '付款人 email 必填',
            -16 => '付款人唯一識別碼必填',
            -17 => '付款人 IP 必填',

            /*
             * ⚠⚠ **底下四個是實測來的，文件未載。不要因為「文件沒寫」就刪掉。**
             *
             * 文件（v1.3.9，2026-11-25）的代收那張表只列到 `-17`，但實際 API
             * 真的會回 `-20`：2026-12-23 需求方貼的那一則，`request_url` 是
             * `/api/deposit`，而 `result.msg` 正是「超商繳費代碼必填」。
             *
             * ⚠ 文件自己也對不起來 —— 更新紀錄 v1.3.5（2025-12-19）寫
             * 「新增錯誤代碼、欄位必填」，但代收那張表沒跟著長。
             * **所以不要用「文件沒列」反推「API 不會回」。**
             */
            -18 => '付款人地址必填',
            -19 => '分行代碼必填',
            -20 => '超商繳費代碼必填',
            -21 => '分行名稱必填',
        ],
    ],

    /*
     * 不在上面兩張表裡的（中介層與通用的 `ApiErrorException`）。
     *
     * ⚠ 這些**也不是欄位問題**，跟 `-1` 一樣不該叫客人去改欄位。
     */
    'GLOBAL_CODES' => [
        10001 => '加簽異常（sign 算錯，或 api_key 不對）',
        10002 => '代理尚未授權',
        10003 => '支付異常（取不到可用通道，或金額不在通道區間）',
        10004 => '請求頻率異常',
        10005 => '黑名單異常資料',
        10006 => '代收類型未開啟',
        // ⚠ 這兩個文件未載，實測來的 —— 同代收 -18〜-21，不要照文件清掉
        10007 => '金額異常',
        10008 => '欄位異常',
    ],

    /*
     * 「通用錯誤」有哪些 —— 這幾個碼一律不報欄位問題，只給客服看。
     */
    'GENERIC_CODES' => [-1, 10003, 10004, 10005],

    /*
     * 錯誤碼 → **給客人看的一句話**（需求方 2026-12-24）
     *
     * 求助訊息上那幾顆「建議回覆」按鈕的第一來源。按下去會原文轉給客人。
     *
     * ⚠⚠ **為什麼需要這張表，而不是從預排查的 findings 生成。**
     *
     * 預排查比對的是 `FIELDS`，而有些欄位是**條件必填**、條件寫在
     * `CHANNEL_REQUIRED`（通道 × 欄位）—— 但**客服系統不知道某個站台走哪個
     * 通道**（那在主系統的 `payment` 表）。所以像 `cvs_payment`
     * （超商繳費代碼，只有 `Jko` 通道要）這種，預排查**結構上就查不到**。
     *
     * 2026-12-23 需求方貼的那一則正是這樣：API 回 `-20`
     * 「超商繳費代碼必填」，而預排查只找得到 `bank_data_json` 的問題 ——
     * 只從 findings 生成建議的話，會叫客人去改一個不是原因的欄位，
     * **反而把人帶偏**。
     *
     * API 自己回的那個碼，講出了我們的欄位規則查不到的事。
     *
     * ⚠ 跟上面的 `CODES` **刻意分成兩張表，不要共用**：
     * `CODES` 是內部用語（「同單多組銀行資料異常」），
     * 這一張要能直接貼給客人看。
     *
     * ⚠ 語氣照全站規則：客人看得到的文案要客氣、有服務感。
     *
     * ⚠ 沒列到的碼不會有規則建議，改由模型依預排查結果生成（會標「AI 建議」）。
     */
    'CUSTOMER_CODES' => [
        'deposit' => [
            -2  => '這筆的訂單號在系統裡已經有一筆了，麻煩換一個新的訂單號再送一次，謝謝您。',
            -3  => '這筆的訂單號格式不符合規格（長度 10～50，只能用英文、數字與連字號 -），麻煩調整後再送一次，謝謝您。',
            -4  => '這筆的金額不在可受理的範圍內，麻煩確認一下額度區間（後台「代理資訊」可以查）再送一次，謝謝您。',
            -5  => '這筆缺少「持有人銀行名稱」，麻煩補上之後再送一次，謝謝您。',
            -6  => '這筆缺少「持有人銀行代碼」，麻煩補上之後再送一次，謝謝您。',
            -7  => '這筆缺少「持有人銀行帳號」，麻煩補上之後再送一次，謝謝您。',
            -8  => '這筆缺少「付款人姓名」，麻煩補上之後再送一次，謝謝您。',
            -9  => '這筆的「繳費內容」格式不符合規格，麻煩依文件範例調整後再送一次，謝謝您。',
            -10 => '這筆的「類型」不是可受理的值（0 銀行轉帳／1 超商代碼／2 虛擬帳號／3 信用卡／4 USDT），麻煩確認一下，謝謝您。',
            -11 => '這筆的「繳費超商代碼」格式不符合規格，麻煩依文件範例調整後再送一次，謝謝您。',
            -12 => '這筆的「同單多組銀行資料」不是合法的 JSON 格式，麻煩依文件範例調整後再送一次，謝謝您。',
            -13 => '這筆缺少「付款人電話」，麻煩補上之後再送一次，謝謝您。',
            -14 => '這筆缺少「持有人身分證字號」，麻煩補上之後再送一次，謝謝您。',
            -15 => '這筆缺少「付款人電子信箱」，麻煩補上之後再送一次，謝謝您。',
            -16 => '這筆缺少「付款人唯一識別碼」，麻煩補上之後再送一次，謝謝您。',
            -17 => '這筆缺少「付款人 IP」，麻煩補上之後再送一次，謝謝您。',
            -18 => '這筆缺少「付款人地址」，麻煩補上之後再送一次，謝謝您。',
            -19 => '這筆缺少「分行代碼」，麻煩補上之後再送一次，謝謝您。',
            /*
             * ⚠ 這一句就是 2026-12-23 那張單缺的答案。
             * 超商代碼（type:1）的單要帶「超商繳費代碼」，但那是通道層的要求，
             * 預排查看不到 —— 所以只能靠這個碼講。
             */
            -20 => '這筆缺少「超商繳費代碼」，超商代碼類型的訂單需要帶這一欄，麻煩補上之後再送一次，謝謝您。',
            -21 => '這筆缺少「分行名稱」，麻煩補上之後再送一次，謝謝您。',
        ],
        'withdraw' => [
            -2  => '這筆的訂單號在系統裡已經有一筆了，麻煩換一個新的訂單號再送一次，謝謝您。',
            -3  => '這筆的訂單號格式不符合規格，麻煩依文件規格調整後再送一次，謝謝您。',
            -4  => '這筆的金額不在可受理的範圍內，麻煩確認一下額度區間再送一次，謝謝您。',
            -5  => '這筆缺少「持有人銀行名稱」，麻煩補上之後再送一次，謝謝您。',
            -6  => '這筆缺少「持有人銀行代碼」，麻煩補上之後再送一次，謝謝您。',
            -7  => '這筆缺少「持有人銀行帳號」，麻煩補上之後再送一次，謝謝您。',
            /*
             * ⚠⚠ **這一條不是叫客人改欄位，是餘額不足。**
             * 誤寫成「麻煩補上某某欄位」的話，對方會一直檢查參數卻找不到問題。
             */
            -8  => '這筆的商戶餘額不足以支付，麻煩確認一下餘額，補足之後再送一次，謝謝您。',
            -9  => '這筆缺少「持有人銀行分行名稱」，麻煩補上之後再送一次，謝謝您。',
            -10 => '這筆缺少「持有人銀行分行代碼」，麻煩補上之後再送一次，謝謝您。',
            -11 => '這筆缺少「持有人姓名」，麻煩補上之後再送一次，謝謝您。',
            -12 => '這筆缺少「持有人身分證字號」，麻煩補上之後再送一次，謝謝您。',
            -13 => '這筆缺少「電話」，麻煩補上之後再送一次，謝謝您。',
            -14 => '這筆的「銀行名稱」格式不符合規格，麻煩確認一下，謝謝您。',
            -15 => '這筆的「銀行代碼」格式不符合規格，麻煩確認一下，謝謝您。',
            -16 => '這筆的「銀行帳號」格式不符合規格，麻煩確認一下，謝謝您。',
            -17 => '這筆的「分行名稱」格式不符合規格，麻煩確認一下，謝謝您。',
            -18 => '這筆的「分行代碼」格式不符合規格，麻煩確認一下，謝謝您。',
            -19 => '這筆的「電話」格式不符合規格，麻煩確認一下，謝謝您。',
            -20 => '這筆缺少「會員電子信箱」，麻煩補上之後再送一次（格式範例：xxx@ooo.com），謝謝您。',
        ],
    ],

    /*
     * 通用碼的客人說法。
     *
     * ⚠ `-1` **刻意不在這裡**：它是「過得了驗證但寫不進去」，原因在我們這邊，
     * 給不出「請您改什麼」的建議 —— 硬給一句只會讓客人白忙。那種要由客服
     * 看過預排查的 `fatal` 那一段再決定怎麼講。
     *
     * ⚠ `10002`（代理尚未授權）也不在：那要我們去開通，不是客人能處理的。
     */
    'CUSTOMER_GLOBAL_CODES' => [
        10001 => '這筆的加簽（sign）驗不過，麻煩確認一下簽章的計算方式與 api_key 是否正確，謝謝您。',
        10003 => '這筆目前沒有可用的支付管道，常見原因是金額不在管道的受理區間內，麻煩調整金額後再試一次，謝謝您。',
        10004 => '同一個訂單號每秒只能送一次，麻煩稍等一下再重送，謝謝您。',
        10005 => '這筆的資料被風控擋下了，我們這邊確認一下再回覆您，謝謝您的耐心。',
        10006 => '這個代收類型目前尚未開啟，我們這邊確認一下再回覆您，謝謝您的耐心。',
        10007 => '這筆的金額不在可受理的範圍內，麻煩確認一下額度區間再送一次，謝謝您。',
        10008 => '這筆有欄位不符合規格，麻煩對照文件確認一下再送一次，謝謝您。',
    ],

    /*
     * 欄位規則。
     *
     * 每個欄位：
     * - `label`     ：對客人講的名字
     * - `required`  ：必填（`conditional` ＝ 看類型／設定才必填，不當成缺漏報）
     * - `regex`     ：格式
     * - `max`       ：Laravel 的長度上限（違規 → `code_format`）
     * - `db`        ：資料庫欄位上限（**過驗證但超過這個就會變 -1**）
     * - `db_type`   ：`date` 這種要檢查格式的
     * - `code_blank`／`code_format`：違規時 API 會回的碼
     * - `doc_max`／`doc_example`／`doc_hint`：**商戶 API 文件上寫的**規格
     *
     * ⚠⚠ **跟客人講的一律是 `doc_*`，不是 `max` 也不是 `db`**
     * （需求方 2026-10-21：「應該要回文件上寫的長度是多少，然後範例是什麼」）。
     *
     * 三個數字常常不一樣，而**文件才是雙方的合約**：
     *
     * | | 文件 | Laravel | 資料庫 |
     * |---|---|---|---|
     * | `bank_branch_code` | **10** | 15 | 10 |
     *
     * 文件寫 10、資料庫也是 10 —— 中間那個 `max:15` 才是異常值。
     * 所以客人填 14 碼是**他違反文件規格**，不是我們的問題：
     * 要回「文件上限 10 碼、範例 0015」，不是「看起來應該是 6823」
     * （那樣講像是我們在幫他猜，還顯得系統有毛病）。
     *
     * 來源：`resources/views/docs/master.blade.php`（代收段與代付段各一份表）。
     *
     * ⚠ `max` 比 `db` 大的欄位，中間那段就是「會變 -1」的區間。
     * ⚠ 沒有 `max` 但有 `db` 的欄位（`user_name`、`user_id_number`…）
     *   **整個驗證層都沒管**，超長一律 -1。
     */
    'FIELDS' => [
        'withdraw' => [
            'order_sn' => [
                'label'       => '商戶訂單號',
                'required'    => true,
                'regex'       => '/^[A-Za-z0-9_]{10,50}$/',
                // ⚠ 文件寫的是「下底線(_)」，代收那邊是「連字號(-)」
                'doc_hint'    => '長度 10~50，只能用英文(a-zA-Z)、數字(0-9)、下底線(_)',
                'doc_example' => 'AD1234567890',
                'db'          => 255,
                'code_blank'  => -3,
                'code_format' => -3,
            ],
            'amount' => [
                'label'       => '金額',
                'required'    => true,
                'regex'       => '/^\d+(\.\d{1,6})?$/',
                'doc_hint'    => '僅允許整數，額度範圍請參考後台設定',
                'doc_example' => '1000',
                'code_blank'  => -4,
                'code_format' => -4,
            ],
            'bank_name' => [
                'label'       => '銀行名稱',
                'required'    => true,
                'max'         => 30,
                'db'          => 50,
                'doc_max'     => 30,
                'doc_example' => '中國信託',
                'code_blank'  => -5,
                'code_format' => -14,
            ],
            'bank_code' => [
                'label'       => '銀行代碼',
                'required'    => true,
                'max'         => 10,
                'db'          => 10,
                'doc_max'     => 10,
                'doc_example' => '822',
                'code_blank'  => -6,
                'code_format' => -15,
            ],
            'bank_account' => [
                'label'       => '銀行帳號',
                'required'    => true,
                'max'         => 50,
                'db'          => 50,
                'doc_max'     => 50,
                'doc_example' => '000011112222',
                'code_blank'  => -7,
                'code_format' => -16,
            ],
            'bank_branch_name' => [
                'label'       => '分行名稱',
                'max'         => 30,
                'db'          => 30,
                'doc_max'     => 30,
                'doc_example' => '敦北分行',
                'code_format' => -17,
            ],
            /*
             * ⚠ **這就是需求方那個案例的兇手。**
             *
             * 文件 10、Laravel `max:15`、欄位 `varchar(10)` ——
             * 11~15 字過得了驗證但插不進去，於是回通用的 `-1`。
             * 跟客人講的是**文件的 10**（他違反的是文件規格）。
             */
            'bank_branch_code' => [
                'label'       => '分行代碼',
                'max'         => 15,
                'db'          => 10,
                'doc_max'     => 10,
                'doc_example' => '0015',
                'code_format' => -18,
                'expect'      => 'code',
            ],
            'user_phone' => [
                'label'       => '電話',
                'max'         => 20,
                'db'          => 50,
                'doc_max'     => 20,
                'doc_example' => '0912345678',
                'code_format' => -19,
            ],
            // 以下幾個驗證層完全沒管長度，超過資料庫上限就是 -1
            'user_name' => [
                'label' => '姓名',
                'db'    => 50,
            ],
            'user_id_number' => [
                'label' => '身分證',
                'db'    => 20,
            ],
            'user_birthday' => [
                'label'       => '生日',
                'db_type'     => 'date',
                // 文件寫的型別是 date('Y-m-d')
                'doc_hint'    => '日期格式 Y-m-d',
                'doc_example' => '1990-03-15',
            ],
            'client_ip' => [
                'label' => '請求 IP',
                'db'    => 50,
            ],
            'notify_url' => [
                'label' => '回調網址',
                'db'    => 255,
            ],
            'note' => [
                'label' => '備註',
                'db'    => 255,
            ],

            /*
             * 會員電子信箱（文件 v1.3.9，2026-11-25 才新增的代付欄位）。
             *
             * ⚠ 文件標「是/否」＝**條件必填**：某些通道要，沒帶會回 `-20`。
             * 但**是哪些通道，客服系統查不到** —— 那在主系統的 `payment` 表
             * （同 `CHANNEL_REQUIRED` 那段的警語）。所以這裡**不設
             * `required`**，只登記長度與格式；缺漏要靠錯誤碼 `-20` 反推。
             *
             * ⚠ 不要為了「看起來比較完整」就設成必填 —— 絕大多數通道不要這欄，
             * 設了會讓每一張沒帶 email 的單都被報成缺漏，把真正的原因蓋掉。
             */
            'email' => [
                'label'       => '會員電子信箱',
                'db'          => 255,
                'doc_hint'    => '電子信箱格式',
                'doc_example' => 'xxx@ooo.com',
            ],
        ],

        'deposit' => [
            /*
             * ⚠ **代收允許 `-`、代付允許 `_`** —— 兩邊都回 `-3`，看錯誤碼看不出
             * 差別。同一組訂單號很可能代收過得去、代付過不去。
             */
            'order_sn' => [
                'label'       => '商戶訂單號',
                'required'    => true,
                'regex'       => '/^[A-Za-z0-9\-]{10,50}$/',
                // ⚠ 代收文件寫的是「連字號(-)」，跟代付的「下底線(_)」不同
                'doc_hint'    => '長度 10~50，只能用英文(a-zA-Z)、數字(0-9)、連字號(-)',
                'doc_example' => 'AD1234567890',
                'db'          => 100,
                'code_blank'  => -3,
                'code_format' => -3,
            ],
            'amount' => [
                'label'       => '金額',
                'required'    => true,
                'regex'       => '/^\d+(\.\d{1,6})?$/',
                'doc_hint'    => '僅允許整數，額度範圍請參考後台設定',
                'doc_example' => '1000',
                'code_blank'  => -4,
                'code_format' => -4,
            ],
            'bank_account' => [
                'label'       => '銀行帳號',
                'regex'       => '/^\d+$/',
                'doc_hint'    => '只能是數字',
                'doc_max'     => 50,
                'doc_example' => '000011112222',
                'db'          => 255,
                'code_format' => -7,
            ],
            'bank_name' => [
                'label'       => '銀行名稱',
                'max'         => 30,
                'db'          => 50,
                'doc_max'     => 30,
                'doc_example' => '中國信託',
                'code_format' => -5,
            ],
            'bank_code' => [
                'label'       => '銀行代碼',
                'max'         => 10,
                'db'          => 10,
                'doc_max'     => 10,
                'doc_example' => '822',
                'code_format' => -6,
            ],
            'bank_branch_name' => [
                'label'       => '分行名稱',
                'max'         => 30,
                'db'          => 30,
                'doc_max'     => 30,
                'doc_example' => '敦北分行',
                'code_format' => -21,
            ],
            'bank_branch_code' => [
                'label'       => '分行代碼',
                'max'         => 10,
                'db'          => 10,
                'doc_max'     => 10,
                'doc_example' => '0015',
                'code_format' => -19,
                'expect'      => 'code',
            ],
            'bank_data_json' => [
                'label'       => '同單多組的銀行資料',
                'expect'      => 'json',
                'doc_hint'    => 'JSON 陣列，每一組要有 bank_name／bank_code／bank_account',
                'code_format' => -12,
            ],
            'pay_content' => [
                'label'       => '繳費內容',
                'required'    => 'conditional',
                'max'         => 100,
                'db'          => 255,
                'doc_max'     => 100,
                'code_blank'  => -9,
                'code_format' => -9,
            ],
            'cvs_payment' => [
                'label'       => '超商繳費類型',
                'required'    => 'conditional',
                'in'          => ['711', 'Family', 'HiLife', 'OK'],
                'db'          => 20,
                'doc_example' => '711',
                'code_blank'  => -20,
                'code_format' => -11,
            ],
            'user_phone' => [
                'label'       => '電話',
                'required'    => 'conditional',
                'db'          => 255,
                'doc_example' => '0912345678',
                'code_blank'  => -13,
            ],
            'user_name' => [
                'label'      => '姓名',
                'required'   => 'conditional',
                'db'         => 50,
                'code_blank' => -8,
            ],
            'user_id_number' => [
                'label' => '身分證',
                'db'    => 20,
            ],
            'user_birthday' => [
                'label'       => '生日',
                'db_type'     => 'date',
                'doc_hint'    => '日期格式 Y-m-d',
                'doc_example' => '1990-03-15',
            ],
            'email' => [
                'label' => '付款人 email',
                'db'    => 255,
            ],
            'address' => [
                'label' => '付款人地址',
                'db'    => 255,
            ],
            'client_ip' => [
                'label' => '請求 IP',
                'db'    => 50,
            ],
            'notify_url' => [
                'label' => '回調網址',
                'db'    => 255,
            ],
        ],
    ],

    /*
     * 各通道在開單時額外要求的欄位（`Apollo::verifyParamsRequired()`）。
     *
     * ⚠ 沒填的話回的是**各自的專屬碼**（`-9`／`-10`／`-12`…），**不是 `-1`**
     * —— 掃過 47 組，沒有一組會掉進 `-1`。所以這份表的用途是「告訴客人這個
     * 通道還要帶什麼」，不是用來解釋 `-1`。
     *
     * ⚠ **客服系統不知道某個站台用哪個通道**（那在主系統的 `payment` 表），
     * 所以只能當成參考資訊，不能拿來斷定缺漏。
     */
    'CHANNEL_REQUIRED' => [
        'withdraw' => [
            'Tcs'           => ['bank_name', 'bank_code', 'bank_account', 'user_name', 'user_id_number'],
            'Hz'            => ['bank_account', 'bank_name', 'user_name', 'bank_branch_name'],
            'NewMm'         => ['bank_code', 'user_name', 'bank_name', 'bank_branch_name', 'user_phone'],
            'Sbs'           => ['bank_code', 'bank_account', 'user_name', 'bank_branch_name'],
            'Yongxin'       => ['user_name', 'user_phone', 'bank_name', 'bank_branch_name', 'bank_code', 'bank_account'],
            'Xingxin'       => ['bank_code', 'bank_account', 'user_name', 'bank_branch_name', 'bank_branch_code'],
            'TwoOneCashier' => ['bank_code', 'bank_account', 'user_name', 'bank_branch_name', 'bank_branch_code'],
            'Bgp'           => ['bank_account', 'user_name', 'bank_branch_code', 'bank_branch_name'],
            'Maxhk'         => ['bank_branch_code', 'user_name'],
            'Treasure'      => ['bank_branch_code', 'user_id_number'],
            'Baoyuan'       => ['bank_code', 'bank_account', 'user_name'],
            'Fuwin'         => ['bank_account', 'bank_code', 'user_name'],
            'Gameone'       => ['bank_name', 'bank_account', 'bank_code', 'user_name'],
            'Gz'            => ['bank_code', 'bank_account', 'user_name'],
            'Jat'           => ['bank_account', 'user_name'],
            'King'          => ['bank_account', 'user_name'],
            'Liuba'         => ['bank_name', 'bank_account'],
            'Plus'          => ['bank_name', 'bank_account'],
            'Teimshen'      => ['bank_code', 'bank_account', 'user_name'],
            'Trc20Usdt'     => ['bank_account', 'user_name'],
        ],
        'deposit' => [
            'Bonnyfun'        => ['email', 'user_uid', 'user_id_number', 'user_phone', 'user_name'],
            'BonnyfunVa'      => ['email', 'user_uid', 'user_id_number', 'user_phone', 'user_name'],
            'Liuba'           => ['client_ip', 'bank_code', 'bank_account', 'user_name', 'user_phone', 'user_id_number'],
            'Tcs'             => ['bank_name', 'bank_code', 'bank_account', 'user_name', 'user_phone', 'user_id_number'],
            'Yongxin'         => ['user_name', 'user_phone', 'bank_name', 'bank_code', 'bank_account'],
            'Hz'              => ['user_name', 'user_phone', 'user_id_number'],
            'Sunny'           => ['user_phone', 'bank_account', 'bank_name', 'bank_code', 'user_name'],
            'Gameone'         => ['user_name', 'user_phone', 'bank_branch_code'],
            'Ccat'            => ['user_phone', 'email'],
            'Hp'              => ['user_phone', 'user_name'],
            'Speed'           => ['user_phone', 'user_name'],
            'Baoyuan'         => ['user_name', 'bank_code', 'bank_account'],
            'Cashier'         => ['bank_name', 'bank_code', 'bank_account'],
            'Self'            => ['bank_name', 'bank_code', 'bank_account'],
            'SelfCashier'     => ['bank_name', 'bank_code', 'bank_account'],
            'RbCashier'       => ['bank_name', 'bank_code', 'bank_account'],
            'ThaCashier'      => ['bank_name', 'bank_code', 'bank_account'],
            'TeimshenCashier' => ['user_name', 'bank_code', 'bank_account'],
            'Gz'              => ['bank_code', 'bank_account', 'user_name'],
            'King'            => ['bank_account', 'user_name'],
            'Jko'             => ['cvs_payment'],
            'Luckypay'        => ['user_phone'],
            'Mycash'          => ['user_phone'],
            'A8'              => ['user_name'],
            'Bes'             => ['user_name'],
            'Mm'              => ['user_name'],
            'TwoOneCashier'   => ['user_name'],
        ],
    ],
];
