<?php

return [
    'group' => [
        'dashboard' => '首頁',
        /*
         * ⚠ 需求方 2026-12-16 把原本的「帳號管理」與「內部管理」合併成這一個
         * （「都是管人員，一般來說只要有內勤就會有帳號」）—— 它們本來就是
         * `user` 表的兩個視圖。**keyword 一個字都沒改，只是併到同一張卡片底下。**
         */
        'staff' => '人員管理',
        'shift' => '排班管理',
        'attendance' => '打卡出勤',
        'report' => '報表',
        'station' => '站台管理',
        'vm' => '虛擬機管理',
        'payment_config' => '繳款設定',
        'telegram_chat' => 'Telegram 客服',
        'followup' => '待追蹤事項',
        'quick_reply' => '快速回覆題庫',
        'project' => '專案管理',
        'shared_file' => '共用文件區',
        'memo' => '備忘錄',
        'finance' => '財務管理',
        'leave_request' => '請假管理',
        'task_board' => '任務看板',
        'daily_rate' => '每日匯率',
        'notification' => '通知設定',
        'setting' => 'AI 引擎',
    ],
    'dashboard' => [
        'usdt_rate' => '查看 USDT 匯率',
    ],
    'account' => [
        'view' => '檢視帳號',
        'create' => '新增帳號',
        'update' => '編輯帳號',
        'delete' => '刪除帳號',
        'assign_permission' => '設定帳號權限',
        // 跟「編輯帳號」分開：這個會中斷對方正在做的事
        'kick' => '踢出登入',
    ],
    'shift' => [
        'view' => '檢視排班',
        'update' => '編輯班別時段',
        'assign' => '報班',
        'swap' => '換班',
        'delete' => '刪除排班',
        'cover' => '申請代班',
        'cover_review' => '審核代班',
    ],
    'attendance' => [
        'view' => '查看出勤',
        'clock' => '打卡',
        // 報表彙總已搬到「內務管理 → 報表」，這個權限現在管的是個人出勤明細頁
        'report' => '查看出勤明細',
        'amend' => '申請補打卡',
        'amend_review' => '審核補打卡',
    ],
    'report' => [
        'attendance' => '打卡報表',
        // ⚠ 跟打卡報表分開：請假單有「理由」欄，比出勤數字私人（需求方 2026-12-16 裁示）
        'shift_change' => '請假與異動報表',
        'remind' => '超時提醒統計',
        // 那顆按鈕會把別人的單結案，所以跟「看得到統計」分開
        'remind_handle' => '標記求助單為已處理',
    ],
    'followup' => [
        'index'  => '檢視待追蹤事項',
        // 「要追蹤」那顆按下去會真的發訊息給客人，所以跟檢視分開
        'manage' => '決定追蹤或結案',
    ],
    'station' => [
        'view'   => '檢視站台',
        'create' => '新增站台',
        'update'       => '編輯站台',
        'topup_view'   => '檢視補點紀錄',
        'topup_apply'  => '申請補點/扣點',
        'topup_approve' => '審核補點/扣點',
        'credit_report' => '查看點數報表（餘點曲線）',
    ],
    'vm' => [
        'view'            => '檢視虛擬機',
        'create'          => '新增虛擬機',
        'update'          => '編輯虛擬機',
        'billing_view'    => '檢視帳務紀錄',
        'billing_upload'  => '上傳繳款證明',
        'billing_approve' => '審核繳款',
    ],
    'payment_config' => [
        'view'   => '檢視繳款設定',
        'manage' => '管理繳款設定',
    ],
    'quick_reply' => [
        'view' => '檢視快速回覆題庫',
        'edit' => '編輯快速回覆題庫',
    ],
    'telegram_chat' => [
        'reply'           => '回覆訊息',
        'broadcast'       => '群發公告',
        'assign'          => '指派值班',
        'delete'          => '刪除對話紀錄',
        'ignore_manage'   => '設定不自動回覆的成員',
        // ⚠ 自己送的不需要這個權限（有 reply 就能改自己說過的話）
        // ⚠ 只管「其他客服」：自己的與機器人的本來就不用這個權限
        'edit_others'     => '改掉／撤回其他客服送出的訊息',
        'broadcast_template' => '建檔／修改公告範本',
        'station_credit'  => '用指令查站台餘點',
        'vm_query'        => '用指令查虛擬機',
        'credit_alert'    => '用指令發餘點告警給客戶',
        'task_query'      => '用指令查卡片進度',
        'task_create'     => '用指令開任務卡',
        'rate_query'      => '用指令查今日匯率',
        'spider_setting'  => '用指令做 spider_setting',
        'gmail_credential' => '用指令驗 Gmail 憑證',
        'regulation' => '用指令取系統規章',
        // ⚠ 跟上面的 delete（刪群組對話紀錄）是兩回事
        'dm_wipe'    => '清除機器人與客服的私訊紀錄',
    ],
    'setting' => [
        'view'   => '檢視 AI 引擎設定與用量',
        'manage' => '修改 AI 引擎設定（Claude 憑證、備援 API）',
    ],
    'notification' => [
        'view'   => '檢視通知設定',
        'manage' => '修改內部支援群組、話題分流、班表通知收件人，含測試發送',
    ],
    'staff_manage' => [
        'view' => '檢視內部管理',
        'edit' => '編輯員工資料',
        // 每個內勤都要勾，否則登記不了自己的消耗品
        'consumable_log' => '登記自己的消耗品',
        // 給主管以上；沒有這個權限的人只看得到自己的
        'consumable_view_all' => '檢視所有人的消耗品',
    ],
    'project' => [
        'view' => '檢視專案管理',
        'edit' => '編輯專案',
        /*
         * ⚠ 刻意跟 `edit` 分開：改名稱、改說明是維護資料，
         * **指派負責人是人事性質的決定** —— 它決定了這個專案出事找誰。
         *
         * ⚠ 說明要寫「指派」而不只是「負責人」：沒有這個權限的人
         * **還是看得到**負責人是誰（顯示不綁權限），只是改不動。
         */
        'assign_owner' => '指派專案負責人',
    ],
    // ⚠ 刻意沒有 `view_all`：看全部人的是管理者限定，不做成勾選項（見 permissionMap）
    'memo' => [
        'view' => '使用備忘錄',
    ],
    'shared_file' => [
        'view'   => '檢視共用文件',
        'upload' => '上傳文件',
        'delete' => '刪除文件',
    ],
    'finance' => [
        'view' => '檢視財務管理',
        'edit' => '編輯財務紀錄',
    ],
    'leave_request' => [
        'apply'  => '申請請假',
        'review' => '審核請假',
        // ⚠ 審撤假會動到特休額度，所以跟「審核請假」是兩個權限
        'cancel'        => '申請撤銷請假',
        'review_cancel' => '審核撤銷請假',
    ],
    'daily_rate' => [
        'view'   => '檢視每日匯率',
        'manage' => '設定匯率與公版',
    ],
    'task_board' => [
        'view'           => '檢視任務看板',
        'create'         => '新增任務',
        'update'         => '編輯/移動任務',
        'delete'         => '封存任務',
        'delete_comment' => '刪除留言',
    ],
    /*
     * ⚠⚠ `login_log` 的權限標籤 2026-12-16 一併拿掉了（keyword 已從
     * `permissionMap` 移除）—— 那一頁的 view 根本不存在，按下去是 500。
     * 理由見 `config/permissionMap.php` 的同一段註解。
     */
];
