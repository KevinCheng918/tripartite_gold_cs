<?php

return [
    'btn_preview' => '預覽',
    'btn_close' => '關閉',
    'nav_label'  => '備忘錄',
    'page_title' => '備忘錄',
    'subtitle'   => '個人工作筆記，可設定提醒',

    'tab_mine' => '我的備忘錄',
    'tab_all'  => '全部備忘錄',

    /*
     * ⚠ 這一句一定要寫明「被提醒人看不到」—— 需求方 2026-12-15 的決定。
     * 不講的話，有人會把備忘錄當成交辦單寫，以為對方看得到細節。
     */
    'all_hint'  => '這裡看得到所有同仁的備忘錄，唯讀；要修改請本人自己改。',
    'mine_hint' => '被提醒的人只會收到提醒私訊，看不到這一頁的備忘錄。',

    'btn_add'    => '新增備忘錄',
    'btn_edit'   => '編輯',
    'btn_delete' => '刪除',
    'btn_save'   => '儲存',
    'btn_cancel' => '取消',

    'field_title'     => '標題',
    'field_content'   => '內容',
    'field_images'    => '圖片',
    'field_owner'     => '建立者',
    'field_updated'   => '最後修改',
    'field_remind'    => '提醒方式',
    'field_recipient' => '被提醒人',

    'title_ph'   => '例如：每日交班前要做的事',
    'content_ph' => '寫下細節……',

    'all_types'     => '全部',
    'remind_none'   => '不提醒',
    'remind_once'   => '單次提醒',
    'remind_repeat' => '固定提醒',

    'remind_at'       => '提醒時間',
    'remind_time'     => '每次提醒的時刻',
    'remind_weekdays' => '星期',
    'weekday_every'   => '每天',
    'repeat_mode'    => '週期',
    'repeat_daily'   => '每天',
    'repeat_weekly'  => '每週',
    'repeat_monthly' => '每月',
    'monthday_hint'  => '選了 29～31 號時，遇到沒有那一天的月份會改在當月最後一天提醒。',
    'weekday_1' => '一', 'weekday_2' => '二', 'weekday_3' => '三',
    'weekday_4' => '四', 'weekday_5' => '五', 'weekday_6' => '六', 'weekday_7' => '日',

    /*
     * ⚠ 這一句是整個功能最容易出事的地方（2026-12-07 在交接那邊踩過）：
     * 「填了 Telegram 帳號」不等於「收得到私訊」，還要真的私訊過機器人一次。
     * 不在選人的當下講，設定的人要三個月後才會知道對方沒收到。
     */
    'recipient_hint'     => '只列得出收得到機器人私訊的同仁。沒私訊過機器人的收不到，請先請他私訊機器人一次。',
    'recipient_unbound'  => '（未綁定，收不到）',
    'recipient_disabled' => '（已停用，會跳過）',
    'owner_disabled'     => '建立者已停用，已停止提醒',

    'search_ph'    => '搜尋標題或內容',
    'search_clear' => '清除搜尋',
    'filter_user'  => '依建立者篩選',
    'filter_all'   => '全部同仁',

    'empty'        => '還沒有備忘錄',
    'empty_search' => '找不到符合的備忘錄',
    'delete_confirm' => '確定刪除「:title」嗎？刪掉之後它的提醒也會一起停止。',

    'msg' => [
        'saved'   => '備忘錄已儲存',
        'deleted' => '備忘錄已刪除',
        'save_failed' => '儲存失敗，請稍後再試',
        'not_owner'   => '這不是您的備忘錄，只有本人能修改',
        'no_permission' => '您沒有檢視所有備忘錄的權限',

        'title_required'   => '請輸入標題',
        'title_too_long'   => '標題不可超過 :value 字元',
        'content_too_long' => '內容不可超過 :value 字元',
        'remind_type_required' => '請選擇提醒方式',
        'remind_at_required'   => '請選擇提醒的日期時間',
        'remind_at_past'       => '提醒時間必須晚於現在',
        'remind_time_required' => '請選擇每次提醒的時刻',
        'remind_time_invalid'  => '時刻格式不正確',
        'recipient_required'   => '設定了提醒就要選至少一位被提醒人',
        'too_many_images'  => '圖片最多 :value 張',
        'image_invalid'    => '只能上傳圖片',
        'image_too_large'  => '圖片不可超過 :value MB',
        'repeat_mode_required' => '請選擇提醒的週期',
        'weekday_required'     => '請至少選一個星期',
        'monthday_required'    => '請至少選一個日期',
    ],
];
