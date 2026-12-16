<?php

return [
    // 側邊欄項目名（需求方 2026-12-16 選單重整，原本寫死在 app.blade.php）
    'nav_label'  => '內勤管理',

    'page_title' => '內勤管理',
    'subtitle'   => '人員到職與設備管理',

    'tab_staff'     => '人員管理',
    'tab_equipment' => '設備管理',

    // 共用
    'action_search'  => '搜尋',
    'action_reset'   => '重置',
    'action_cancel'  => '取消',
    'action_save'    => '儲存',
    'action_add'     => '新增',
    'action_edit'    => '編輯',
    'action_collapse' => '— 折疊 —',
    'action_expand'  => '— 展開 —',
    'filter_all'     => '全部',
    'filter_unlimited' => '不限',
    'not_set'        => '未設定',
    'no_data'        => '暫無資料',
    'loading'        => 'Loading...',
    'please_select'  => '請選擇',
    'sort_default'   => '預設（ID）',
    'label_sort'     => '排序',
    'unit_year'      => '年',
    'unit_month'     => '月',
    'unit_day'       => '天',
    'unit_person'    => '人',
    'unit_item'      => '件',
    'total'          => '總計',

    // 人員欄位
    'field_account'   => '帳號',
    'field_nickname'  => '暱稱',
    'field_level'     => '身份',
    'field_hired_at'  => '到職日',
    'field_resigned_at' => '離職日',
    'field_tenure'    => '年資',
    'field_annual_leave' => '本年度特休',

    /*
     * 特休欄位的單位（2026-12-16 把內嵌 JS 抽到 `public/js/staff-manage.js`
     * 時補的）—— 原本是寫死在 blade 的 `<script>` 裡的繁體中文。
     *
     * ⚠ 前後要留空格由 JS 那邊自己加，這裡只放單位本身 ——
     * en 的 `hours` 前面要空格、中文不一定要，混在字串裡就改不動。
     */
    'unit_hours' => '小時',
    'unit_days'  => '日',
    'field_action'    => '操作',
    'field_status'    => '狀態',
    'filter_tenure'   => '年資篩選',

    'status_on_job'   => '在職',
    'status_resigned' => '離職',
    'status_on_job_now' => '在職中',

    'sort_tenure_desc' => '年資 長→短',
    'sort_tenure_asc'  => '年資 短→長',
    'sort_level_asc'   => '身份 高→低（同身份依年資）',
    'sort_level_desc'  => '身份 低→高（同身份依年資）',

    'edit_staff'    => '編輯人員',
    'not_yet_hired' => '尚未到職',
    'tenure_prefix' => '年資：',
    'hired_today'   => '今天到職',

    // 設備
    'field_staff'       => '員工',
    'field_eq_name'     => '設備名稱',
    'field_model'       => '型號',
    'field_serial'      => '編號',
    'field_received_at' => '領用日期',
    'field_returned_at' => '退還日期',
    'field_duration'    => '使用時長',
    'field_holder'      => '領用人',
    'field_equipment'   => '設備',
    'field_received'    => '領用',
    'field_returned'    => '退還',
    'field_duration_short' => '時長',

    'filter_duration' => '使用年限',
    'eq_status'       => '設備狀態',
    'eq_in_use'       => '使用中',
    'eq_returned'     => '已退還',
    'eq_not_received' => '未領取',

    'sort_received_desc' => '領用日期 新→舊',
    'sort_received_asc'  => '領用日期 舊→新',
    'sort_duration_desc' => '使用時長 長→短',
    'sort_duration_asc'  => '使用時長 短→長',

    'add_equipment'    => '新增設備',
    'equipment_manage' => '設備管理',
    'no_equipment'     => '暫無設備',
    'no_equipment_yet' => '尚無設備',
    'action_return'    => '歸還',
    'action_confirm_return' => '確定歸還',
    'return_confirm'   => '確定歸還此設備？',
    'return_date'      => '歸還日期',
    'today'            => '今天',
    'duration_used'    => '已',

    // 消耗品
    'tab_consumable'            => '消耗品',
    'consumable_title'          => '消耗品領用與使用',
    'consumable_hint'           => '領用是公司發給您的數量，使用是實際用掉的。剩餘＝領用－使用',
    'consumable_item'           => '品項',
    'consumable_user'           => '人員',
    'consumable_type'           => '類型',
    'consumable_type_issue'     => '領用',
    'consumable_type_use'       => '使用',
    'consumable_quantity'       => '數量',
    'consumable_date'           => '日期',
    'consumable_note'           => '備註',
    'consumable_issued'         => '領用',
    'consumable_used'           => '已用',
    'consumable_balance'        => '剩餘',
    'consumable_recorded_by'    => '登記',
    'consumable_deleted_user'   => '已離職人員',
    'consumable_all_items'      => '全部品項',
    'consumable_all_users'      => '全部人員',
    'consumable_empty'          => '目前沒有消耗品紀錄',
    'consumable_no_records'     => '這個品項還沒有異動紀錄',
    'consumable_action_log'     => '登記',
    'consumable_delete_confirm' => '確定要刪除這筆紀錄？',

    'msg' => [
        'updated'       => '已更新',
        'update_failed' => '更新失敗',
        'added'         => '已新增',
        'returned'      => '已歸還',
        'action_failed' => '操作失敗',

        // 消耗品
        'consumable_saved'            => '已登記',
        'consumable_deleted'          => '已刪除',
        'consumable_failed'           => '操作失敗，詳見 log',
        'consumable_forbidden'        => '只能登記自己的消耗品',
        'consumable_not_enough'       => '數量不足，目前剩餘 :balance',
        'consumable_delete_blocked'   => '刪不掉：刪掉這筆領用之後會短少 :quantity，請先處理使用紀錄',
        'consumable_user_required'    => '請選擇人員',
        'consumable_item_required'    => '請填寫品項',
        'consumable_type_required'    => '請選擇類型',
        'consumable_quantity_required' => '請填寫數量',
        'consumable_quantity_min'     => '數量至少 1',
        'consumable_quantity_max'     => '數量不可超過 :value',
        'consumable_date_required'    => '請填寫日期',
        'consumable_date_future'      => '日期不可以是未來',
        'consumable_name_max'         => '品項名稱過長',
        'consumable_note_max'         => '備註過長',
    ],
];
