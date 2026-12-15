<?php

return [
    'tenure_not_started' => '尚未到職',
    'tenure_today'       => '今天到職',
    'tenure_years'       => ':value 年',
    'tenure_months'      => ':value 個月',
    'tenure_days'        => ':value 天',

    'nav_label' => '帳號管理',
    'page_title' => '帳號管理',
    'subtitle'   => '管理系統帳號與權限',
    'deleted' => '帳號已刪除',
    'created' => '帳號已建立',
    'updated' => '帳號已更新',
    'field_account' => '帳號',
    'field_nickname' => '暱稱',
    /*
     * 表格欄名。2026-10-10 把原本四欄（帳號／暱稱／TG 署名／TG 綁定）
     * 收成兩欄：同一個人的識別資訊疊在一格、Telegram 的兩件事合成一格 ——
     * 七欄裡有四欄在講同一個人，橫向掃不出重點。
     */
    'col_member'   => '成員',
    'col_telegram' => 'Telegram',
    'field_telegram_nickname' => 'Telegram 對話暱稱',
    'label_telegram_nickname' => 'TG 署名',
    'telegram_nickname_hint'  => '設定後，該帳號在 Telegram 對話送出的訊息結尾會附上「-暱稱」；留空則不附加。',
    'telegram_nickname_ph'    => '例：小美',
    'label_telegram_bind'     => 'TG 綁定',
    'telegram_bind_ready'     => '已綁定',
    'telegram_bind_pending'   => '未綁定',
    'telegram_bind_ready_hint'   => '這位同仁已完成綁定，收得到班表、任務卡、統計等私訊通知',
    'telegram_bind_pending_hint' => '還沒綁定，所有私訊通知都收不到。按右邊「產生綁定碼」把碼給他，請他私訊機器人貼上',
    'action_telegram_code'    => '產生綁定碼',
    'action_telegram_unbind'  => '解除綁定',
    'action_cancel'           => '取消',
    'telegram_code_hint'      => '產生一組綁定碼給這位同仁',
    'telegram_unbind_hint'    => '解除後他就收不到私訊通知了',

    // 通知開關：這個帳號要收哪幾種私訊
    'action_notice'    => '通知設定',
    'notice_title'     => '要收到的私訊通知',
    'notice_hint'      => '打勾的才會私訊給他。沒打勾的不送，他也不會收到任何提示。',
    'notice_full_note' => '這裡只管「他自己那一份」。如果他被勾進「通知設定」頁的完整版名單（主管看的全體統計），那一份照常會收到。',

    /*
     * 四種通知的標籤。key 要跟 constants.NOTICE.PERSONAL 的值一致 ——
     * 對不上的話畫面會直接顯示 key（例如 `shift`）。
     */
    'notice_labels' => [
        'shift'             => '每日班表（每天早上 8:00，今天你的班）',
        'task'              => '任務卡提醒（每天早上 8:00，你的待辦與過期卡片）',
        'remind_report'     => '超時提醒統計（每天早上 8:30，昨天你被催了幾次）',
        'attendance_report' => '打卡報表（週一與每月 1 號 11:00，你的出勤統計）',
    ],
    'telegram_code_title'     => 'Telegram 綁定碼',
    'telegram_code_steps'     => '請他在 Telegram 私訊客服機器人，把這組碼貼上送出即可完成綁定。',
    'telegram_code_expires'   => '這組碼 :minutes 分鐘後失效，過期可以再產生一次',
    'telegram_unbind_confirm' => '確定要解除這位同仁的 Telegram 綁定嗎？',
    'telegram_unbind_warning' => '解除後他會收不到班表、任務卡與統計通知，要重新綁定才會恢復。',
    'field_telegram_username' => 'Telegram 帳號',
    'telegram_username_hint'  => '自動回覆的求助單超時時，系統會在內部群組 @ 這個帳號。留空則不會被 tag。',
    'telegram_username_ph'    => '例：amy_chen（不含 @）',
    'not_set'                 => '未設定',
    'no_data'                 => '暫無資料',
    'no_log'                  => '暫無紀錄',
    'load_failed'             => '載入失敗',
    'filter_all'              => '全部',
    'action_search'           => '搜尋',
    'action_reset'            => '重置',
    'action_collapse'         => '— 折疊 —',
    'action_expand'           => '— 展開 —',
    'field_action'            => '操作',
    'field_project'           => '參與專案',
    'stat_total'              => '總計',
    'unit_person'             => '人',
    'log_os'                  => '作業系統',
    'log_browser'             => '瀏覽器',
    'log_device'              => '裝置',
    'field_password' => '密碼',
    'field_level' => '身份',
    'level_admin' => '管理者',
    'level_boss' => '老闆',
    'level_leader' => '主管',
    'level_engineer' => '工程',
    'level_cs' => '客服',
    'field_status' => '狀態',
    'status_normal' => '正常',
    'status_lock' => '鎖定',
    'status_deactivate' => '停用',
    'status_normal_hint' => '完整功能，可自行報班、換班',
    'status_lock_hint' => '可登入，但不可自行報班與換班，班別由管理者指派',
    'status_deactivate_hint' => '帳號停用，無法登入系統',
    'action_create' => '新增帳號',
    'action_edit' => '編輯',
    'action_delete' => '刪除',
    'action_change_status' => '調整狀態',
    'action_assign_permissions' => '設定權限',

    /*
     * 權限設定頁的文案（2026-12-16 重整那一頁時從 blade 搬出來）。
     *
     * ⚠ 原本是寫死的繁體中文 ＋ 內嵌 `<script>`，切 cn/en 會露餡。
     */
    'action_back_to_list' => '返回帳號管理',
    'perm_select_all'     => '全選',
    'perm_select_none'    => '取消全選',
    'perm_save'           => '儲存權限',
    'perm_saved'          => '權限已更新',
    'perm_save_failed'    => '儲存失敗',
    'action_save' => '儲存',
    'password_hint' => '不修改請留空',
    'field_level' => '身份',
    'level_admin' => '管理者',
    'level_cs' => '客服',

    /*
     * 出勤模式。不排班的人（工程）選「固定時間」之後，
     * 遲到／早退／加班／曠工才算得出來 —— 那四個判定原本全部來自排班。
     */
    'field_work_mode'       => '出勤模式',
    'work_mode_shift'       => '輪班',
    'work_mode_shift_hint'  => '上下班時間依排班紀錄，跟現在一樣',
    'work_mode_fixed'       => '固定時間',
    'work_mode_fixed_hint'  => '不進排班，上下班時間固定（工程、行政適用）',
    'field_work_start_time' => '上班時間',
    'field_work_end_time'   => '下班時間',
    'work_overnight_hint'   => '下班時間早於或等於上班時間，視為跨日班（例如 22:00 ～ 06:00）。',
    'field_work_days'       => '上班日',
    'work_days_hint'        => '沒勾到的日子不用打卡，也不會被算成曠工。國定假日照常算上班日，那天不用上班請走請假。',
    'field_show_in_shift'   => '顯示在排班紀錄',
    'show_in_shift_hint'    => '打開後會出現在排班課表上（虛線色塊，不能點）。工程通常不需要。',

    // 星期。key 是 ISO-8601 的 1-7，跟 work_days 存的值一致
    'weekdays' => [
        1 => '週一',
        2 => '週二',
        3 => '週三',
        4 => '週四',
        5 => '週五',
        6 => '週六',
        7 => '週日',
    ],

    // 驗證與操作訊息
    // 踢出登入（需求方 2026-11-22）
    'btn_kick'         => '踢出登入',
    'kick_confirm'     => '確定要把「:name」踢出登入嗎？',
    // ⚠ 一定要講這句：踢人會讓對方正在打的內容消失，按的人要先知道
    'kick_confirm_hint' => '他會立刻被導回登入頁，正在打的訊息會不見。他之後仍可以自己重新登入。',

    'msg' => [
        'kicked'       => '您已被管理者登出，請重新登入',
        'kick_success' => '已把「:name」踢出登入',
        // 後端沒回訊息時的退路（不帶名字，否則會變成「已把「」踢出登入」）
        'kick_done'    => '已踢出登入',
        'kick_failed'  => '踢出登入失敗，請稍後再試',
        'kick_self'    => '不能踢自己',
        'not_found'    => '找不到這個帳號',
        'telegram_code_issued'    => '綁定碼已產生，:minutes 分鐘內有效',
        'telegram_code_failed'    => '產生綁定碼失敗，請稍後再試',
        'telegram_code_forbidden' => '您沒有權限為其他帳號產生綁定碼',
        'notice_saved'            => '通知設定已儲存',
        'notice_failed'           => '通知設定儲存失敗，請稍後再試',
        'notice_invalid'          => '通知種類不正確',
        'telegram_unbound'        => '已解除綁定',
        'telegram_unbind_failed'  => '解除綁定失敗，請稍後再試',
        'telegram_nickname_max' => 'Telegram 對話暱稱不可超過 :value 字元',
        'telegram_username_invalid' => 'Telegram 帳號格式不正確（5-32 字元，限英數與底線）',
        'required'             => '此欄位為必填',
        'unique'               => '此帳號已存在',
        'regex_account'        => '帳號僅允許半形英文、數字、底線，4~20 字元',
        'regex_password'       => '密碼僅允許半形英文、數字、符號，最少 8 碼',
        'full_width_password'  => '密碼含全形或不支援的字元（含空白），請改用半形英數與符號',
        'full_width_account'   => '帳號含全形或不支援的字元，請改用半形英數與底線',
        'max_string'           => '長度不可超過 :value 字元',
        'invalid_status'       => '無效的狀態值',
        'work_time_required'   => '選「固定時間」就要填上下班時間',
        'work_time_invalid'    => '時間格式不正確（HH:mm）',
        'work_days_required'   => '請至少勾選一個上班日',
        'permissions_required' => '請選擇權限',
        'invalid_permission'   => '無效的權限值',
        'create_failed'        => '帳號新增失敗',
        'update_failed'        => '帳號更新失敗',
        'assign_failed'        => '權限設定失敗',
    ],
];
