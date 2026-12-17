<?php

return [
    'close' => '關閉',
    'action_title' => '確認操作',
    'message_title' => '系統訊息',
    'review_title' => '請假審核確認',
    'compact_tabs' => [
        'timetable' => '排班紀錄',
        'shifts' => '班別設定',
        'swaps' => '換班請求',
        'covers' => '代班管理',
        'leave' => '請假管理',
    ],
    'week_previous'     => '上一週',
    'week_next'         => '下一週',
    'week_current'      => '本週',
    'reply_hours'       => '回訊時間',
    'create_label'      => '新增班別',
    'swap_from'         => '發起方',
    'swap_to'           => '對方',
    'empty_shifts'      => '尚無班別',
    'empty_swaps'       => '尚無換班請求',
    'empty_covers'      => '尚無代班紀錄',
    'empty_leave'       => '尚無請假紀錄',

    'nav_label' => '排班管理',
    'page_title' => '排班管理',
    'subtitle'   => '班別設定與排班指派',
    'tab_shifts' => '班別設定',
    'tab_assignments' => '排班紀錄',
    'tab_swaps' => '換班請求',

    /*
     * 固定班在課表上的班別名稱。
     *
     * 這些人沒有排班紀錄，色塊是依帳號設定算出來的 ——
     * 名稱要讓人一眼看出「這不是排進去的班」，所以不沿用早／午／晚。
     */
    'fixed_shift_name' => '固定班',

    // 班別
    'shift_morning' => '早班',
    'shift_afternoon' => '午班',
    'shift_night' => '晚班',
    'field_display_name' => '班別名稱',
    'field_start_time' => '開始時間',
    'field_end_time' => '結束時間',

    /*
     * 班別自訂的交接時間（需求方 2026-11-24）。
     *
     * ⚠⚠ 提示文字一定要講明「留空會怎樣」—— 留空**不是不交接**，
     * 是沿用原本的推導（下一班回訊開始）。少了這句，
     * 看到空白的人會以為那一班沒有交接。
     */
    'field_handover_time'      => '交接時間',
    'field_handover_time_hint' => '留空＝沿用原本的時間（下一班開始回訊的時候）。填了就以這個時間為準，提醒會從這時候開始。',
    'field_handover_time_auto' => '自動',
    'field_is_active' => '啟用',
    'field_sort' => '排序',
    'shift_updated' => '班別已更新',

    // 排班
    'field_date' => '日期',
    'field_shift' => '班別',
    'field_user' => '員工',
    'allday_shift'  => '全天班（所有班別）',
    'action_assign' => '排班',
    'swap_my_assignment' => '我的排班 ID',
    'swap_target_assignment' => '對方排班 ID',
    'swap_my_section' => '我的班（要換出的）',
    'swap_target_section' => '對方的班（要換入的）',
    'swap_no_assignment' => '該日期無排班紀錄',
    'admin_cannot_assign_self' => '管理者不可自行報班',
    'assigned' => '排班成功',
    'assignment_deleted' => '排班已刪除',
    'assignment_detail' => '排班資訊',
    'action_delete_assignment' => '刪除排班',
    'already_assigned' => '該日已有排班，無法重複報班',
    'already_assigned_same_shift' => '該日已有相同班別的排班',
    'locked_cannot_assign' => '帳號已鎖定，無法自行報班，請聯繫管理者',
    'locked_cannot_swap' => '帳號已鎖定，無法自行換班，請聯繫管理者',

    // 換班
    'action_swap' => '換班',
    'action_approve' => '同意',
    'action_reject' => '拒絕',
    'swap_requested' => '換班請求已送出',
    'swap_approved' => '換班已同意',
    'swap_rejected' => '換班已拒絕',
    'swap_cannot_self' => '不能跟自己換班',
    'swap_not_own_assignment' => '只能對自己的排班發起換班',
    'swap_target_not_found' => '對方的排班紀錄不存在',
    'swap_not_target' => '只有被換班方可以回應',
    'swap_already_responded' => '此換班請求已回應過',
    'swap_duplicate_pending' => '已有相同的換班申請待確認中',
    'swap_too_late' => '班別開始前 3 小時內無法換班',
    'swap_conflict' => '對方班別的日期與您的排班時間衝突',
    'status_pending' => '待確認',
    'status_approved' => '已同意',
    'status_rejected' => '已拒絕',

    // 驗證與操作訊息
    'msg' => [
        'required'             => '此欄位為必填',
        'max_string'           => '長度不可超過 :value 字元',
        'invalid_time_format'  => '時間格式不正確（HH:mm）',
        'invalid_date_format'  => '日期格式不正確（Y-m-d）',
        'range_reversed'       => '結束日期不能早於開始日期',
        'shift_not_found'      => '班別不存在',
        'assignment_not_found' => '排班紀錄不存在',
        'invalid_swap_status'  => '無效的換班狀態',
        'user_not_found'       => '員工不存在',
        'select_user'          => '請選擇客服人員',
        'delete_failed'        => '刪除排班失敗',
        'create_failed'        => '班別新增失敗',
        'update_failed'        => '班別更新失敗',
        'assign_failed'        => '報班失敗',
        'swap_failed'          => '換班請求失敗',
        'respond_failed'       => '換班回應失敗',
    ],

    // Modal
    'modal_assign_title' => '報班',
    'modal_swap_title' => '發起換班',
    'modal_edit_shift_title' => '編輯班別',
    'modal_confirm' => '確認',
    'modal_cancel' => '取消',
];
