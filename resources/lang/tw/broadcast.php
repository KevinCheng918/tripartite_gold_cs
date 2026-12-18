<?php

return [
    'expand_content'      => '展開全文',
    'collapse_content'    => '收合全文',
    'project_count'       => ':count 則',
    'compose_hint'        => '輸入要傳送到 Telegram 的公告內容…',
    'select_results'      => '全選目前結果',
    'hidden_count'        => '其中 :count 個不在目前結果中',
    'no_groups_found'     => '沒有符合的群組',
    'close'               => '關閉',

    'nav_label'       => '群發公告',
    'page_title'      => '群發公告',
    'subtitle'        => '發送訊息到 Telegram 群組',
    'target_all'      => '全部群組',
    'target_selected' => '指定群組',
    'field_content'   => '公告內容',
    'field_target'    => '發送對象',
    'field_groups'    => '選擇群組',
    'btn_send'        => '發送公告',
    'tab_send'        => '發送公告',
    'tab_template'    => '公告管理',
    'tab_history'     => '歷史紀錄',

    /*
     * 公告管理（建檔的範本）。
     *
     * ⚠ 標題只在後台辨識用，**不會發給客人** —— 發出去的只有內容與附件。
     * 介面上一定要講清楚，不然會有人把「【重要】」寫進標題以為客人看得到。
     */
    'template_code'        => '公告編號',
    'template_code_hint'   => '自己訂的編號，不可重複；跟標題一樣不會發送給客人',
    'template_code_ph'     => '例如：2026-001',

    /*
     * 所屬專案（需求方 2026-12-05）。
     *
     * ⚠ hint 一定要講「不限縮發送對象」—— 站台並不掛專案，選了三方的公告
     * 照樣發得到任何站台群組。不講的話會有人以為選了專案就不會誤發。
     */
    'template_project'          => '所屬專案',
    'template_project_hint'     => '用來分類與決定誰看得到這則公告；不會限制發送對象',
    'template_project_pick'     => '請選擇專案',
    'template_project_all'      => '全部專案',
    'template_project_none'     => '未指定',
    'template_project_disabled' => '（已停用）',
    'template_project_unavailable' => '您目前沒有參與任何專案，請先至帳號管理勾選參與專案後再建檔',
    'template_project_empty'    => '這個專案還沒有公告',
    'template_title'       => '公告標題',
    'template_title_hint'  => '只在後台用來辨識，不會發送給客人',
    'template_title_ph'    => '例如：中秋連假公告',
    'action_save'          => '儲存',
    'action_cancel'        => '取消',
    'template_add'         => '新增公告',
    'template_edit'        => '編輯公告',
    'template_delete'      => '刪除公告',
    'template_empty'       => '還沒有建檔的公告',
    'template_search'      => '搜尋公告編號或標題',
    'template_search_clear' => '清除搜尋',
    'template_search_empty' => '找不到符合的公告',
    'template_creator'     => '建檔者',
    'template_updated_at'  => '最後修改',
    'template_attachments' => '附件',
    'dropzone_hint'        => '把檔案拖進來，或點這裡選擇',
    'template_delete_confirm' => '確定刪除「:title」嗎？已經用它發出去的公告不受影響。',

    // 發送分頁的「公告來源」
    'source_label'    => '公告來源',
    'source_manual'   => '自己輸入',
    'source_template' => '選擇已建檔的公告',
    'source_pick'     => '請選擇公告',
    'source_hint'     => '選了之後內容與附件會帶進下面的表單，還可以繼續修改；改動不會存回公告。',
    'field_sender'    => '發送者',
    'field_time'      => '發送時間',
    'field_total'     => '總數',
    'field_success'   => '成功',
    'field_fail'      => '失敗',
    /*
     * 2026-10-10：總數／成功／失敗原本各佔一欄，九欄的表格裡有三欄都是數字。
     * 併成「送達」一欄（成功、失敗各一個 badge，後面接 / 總數）——
     * 手機版卡片本來就是這樣顯示，兩邊終於一致。
     */
    'field_result'    => '送達',
    'no_history'      => '尚無歷史紀錄',

    'field_image'      => '圖片（選填，可多選）',
    'field_attachment' => '附件（圖片或檔案，選填，可多選）',
    'field_scope'      => '發送範圍',
    'schedule_enable'  => '預約傳送',
    'field_schedule'   => '傳送時間',
    'schedule_hint'    => '排程每分鐘檢查一次，實際送出時間可能有數秒誤差',
    'btn_schedule'     => '預約傳送',
    'btn_cancel_schedule' => '取消預約',
    'btn_cancel'       => '取消',
    'btn_confirm'      => '確認',
    'field_status'     => '狀態',
    'status_sent'      => '已發送',
    'status_pending'   => '待發送',
    'status_canceled'  => '已取消',
    'sending'          => '發送中...',
    'all_systems'      => '全部系統',
    'search_placeholder' => '搜尋...',
    'all_hint'         => '將發送給所有正常狀態的群組',
    'select_all'       => '全選',
    'selected_count'   => '已選 :count 個',
    'field_action'     => '操作',
    'field_station'    => '站台',
    'btn_copy'         => '複製',
    'copied'           => '已複製',
    'send_detail'      => '發送明細',
    'no_send_detail'   => '此紀錄無發送明細',
    'pending_all_note' => '「全部群組」的預約在送出當下才決定對象，以下為目前的站台清單，屆時可能會有變動',
    'detail_total'     => '共 :count 站',

    'msg' => [
        'send_success' => '公告已發送：共 :total 個群組，成功 :success，失敗 :fail',
        'send_failed'  => '群發公告失敗',
        'content_required' => '請輸入公告內容',
        'code_required'    => '請輸入公告編號',
        'code_too_long'    => '公告編號不可超過 :value 字元',
        'code_duplicated'  => '這個公告編號已經有人用了，請換一個',
        'project_required'   => '請選擇所屬專案',
        'project_not_found'  => '找不到這個專案，請重新選擇',
        'project_no_access'  => '您尚未參與這個專案，無法把公告掛在它底下；請先至帳號管理勾選參與專案',
        'template_no_access' => '您尚未參與這則公告所屬的專案，無法操作',
        'title_required'   => '請輸入公告標題',
        'title_too_long'   => '公告標題不可超過 :value 字元',
        'template_saved'   => '公告已儲存',
        'template_deleted' => '公告已刪除',
        'template_failed'  => '公告儲存失敗，請稍後再試',
        'no_group_selected' => '請至少選擇一個群組',
        'content_too_long'  => '公告內容不可超過 4096 字元',
        'too_many_images'   => '圖片最多 :value 張',
        'too_many_files'    => '檔案最多 :value 個',
        'file_too_large'    => '檔案不可超過 :value MB',
        'file_type_blocked' => '不支援此檔案類型',
        'image_invalid'     => '只能上傳圖片',
        'image_too_large'   => '圖片不可超過 :value MB',
        'schedule_required' => '請選擇預約傳送時間',
        'schedule_invalid'  => '預約時間格式不正確',
        'schedule_past'     => '預約時間必須晚於現在',
        'schedule_success'  => '公告已預約於 :time 傳送',
        'cancel_success'    => '預約已取消',
        'cancel_not_pending' => '此公告不是待發送狀態，無法取消',
        'confirm_cancel'    => '確定取消這則預約公告？',
    ],
];
