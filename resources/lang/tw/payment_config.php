<?php

return [
    /*
     * ⚠ 側邊欄叫「繳款資訊」（需求方 2026-12-16 改名）—— 那一頁設的是
     * **要發給客人的繳款資訊與文案模板**，不只是「設定」兩個字。
     */
    'nav_label'   => '繳款資訊',
    // ⚠ 跟 nav_label 一起改 —— 只改選單的話，點進去的標題會對不上
    'page_title'  => '繳款資訊',
    'subtitle'    => '設定各系統的繳款資訊與文案模板',

    'field_system'     => '系統',
    'field_title'      => '繳款方式',
    'field_content'    => '繳款資訊',
    'field_template'   => '文案模板',
    'field_image'      => '繳款圖片',
    'field_status'     => '狀態',
    'field_sort'       => '排序',

    // 刪除確認視窗裡那張小表的欄名（2026-12-16 抽 JS 時從寫死的中文改過來）
    'delete_field_name' => '名稱',

    'template_hint'    => '可用變數：{station} 站台、{amount} 金額、{month} 月份、{due_date} 繳款日、{content} 繳款資訊。用 <code>文字</code> 包住可讓 Telegram 點擊複製',
    'template_example' => "【繳款通知】\n站台：{station}\n月份：{month}\n金額：<code>{amount}</code>\n\n{content}",

    'status_active'   => '啟用',
    'status_disabled' => '停用',

    // 站台餘點告警
    'alert_section_title'    => '站台餘點告警',
    'alert_section_subtitle' => '每天上午 10 點自動同步各站台的系統餘點，低於門檻時發 Telegram 提醒客戶補點',
    'alert_field_threshold'  => '告警門檻',
    'alert_field_template'   => '告警公版',
    'alert_threshold_hint'   => '餘點低於這個數字就發告警。各站台可在站台管理填自己的門檻，留空才沿用這裡。填 0 表示不告警',
    'alert_template_hint'    => '可用變數：{station} 站台名稱、{credit} 當前餘點、{threshold} 告警門檻',
    'alert_target_hint'      => '告警發到站台自己的 Telegram 群組；站台沒設群組時會改發到內部支援群組，並標註「沒有發給客戶」提醒客服手動通知',
    'topup_field_template'   => '補點訊息',
    'topup_template_hint'    => '可用變數：{date} 今日日期、{rate} 今日匯率、{usdt} 補 50000 點所需的 USDT（無條件進位）、{content} 上面的繳款資訊。留空就不附加',
    'topup_condition_hint'   => '這段會在餘點告警之後單獨發第二則給客戶（圖片也附在這則），但只有「今天的匯率已經決定」時才會發 —— 匯率還沒定就只發告警，因為客戶也不知道要匯多少',
    'topup_template_example' => "————————\n💰 {date} USDT 當前匯率 {rate}\n補 50000 點約需 {usdt} USDT\n\n{content}\n\n需要補點的話再麻煩告知我們，會立即為您處理 🙏",
    'alert_preview'          => '預覽',
    'alert_preview_title'    => '客戶會收到的內容',
    'alert_preview_station'  => '範例站台',
    'action_save_alert'      => '儲存告警設定',

    'action_create' => '新增繳款設定',
    'action_edit'   => '編輯',
    'action_delete' => '刪除',
    'action_copy'   => '複製文案',
    'action_send'       => '發送通知',
    'action_test_topup' => '測試補點訊息',
    'test_topup_hint'   => '把客戶會收到的兩則（餘點告警、補點訊息＋圖片）發到內部支援群組，不會發給客戶',

    'msg' => [
        'created'       => '繳款設定已新增',
        'create_failed' => '新增失敗',
        'updated'       => '繳款設定已更新',
        'update_failed' => '更新失敗',
        'deleted'       => '繳款設定已刪除',
        'delete_failed' => '刪除失敗',
        'copied'        => '文案已複製',
        'sent'          => '通知已發送',
        'send_failed'   => '發送失敗',
        'no_config'     => '此系統尚未設定繳款資訊',
        'no_telegram'   => '此站台未設定 Telegram 群組',

        // 餘點告警設定
        'test_topup_sent'              => '兩則測試訊息已發到內部支援群組（餘點告警、補點訊息＋圖片）',
        'test_topup_sent_no_image'     => '兩則測試訊息已發到內部支援群組。這筆繳款設定沒有圖片，所以補點訊息那則沒有附圖',
        'test_topup_sent_no_rate'      => '測試訊息已發到內部支援群組。今天的匯率還沒決定，所以只有餘點告警那一則',
        'test_topup_sent_alert_only'   => '餘點告警那則已發到內部支援群組，但補點訊息那則發送失敗，詳見 log',
        'test_topup_no_template'       => '這筆繳款設定還沒填補點訊息',
        'test_topup_no_support_group'  => '尚未設定內部支援群組，沒有地方可以發',
        'test_topup_send_failed'       => '發送失敗，詳見 log',

        'alert_saved'              => '告警設定已儲存',
        'alert_save_failed'        => '告警設定儲存失敗',

        /*
         * 前端的退路文案（2026-12-16 把內嵌 JS 抽到
         * `public/js/payment-config.js` 時補的）—— 原本寫死在 blade 的
         * `<script>` 裡，切 cn/en 會露餡。
         *
         * ⚠ 只在後端沒回 `message` 時才用得到。
         */
        'action_failed'            => '操作失敗',
        'preview_failed'           => '預覽失敗',
        'alert_template_required'  => '請填寫告警公版',
        'alert_template_max'       => '告警公版不可超過 :value 字',
        'alert_threshold_required' => '請填寫告警門檻',
        'alert_threshold_numeric'  => '告警門檻請填數字',
        'alert_threshold_min'      => '告警門檻不可小於 0',
    ],
];
