<?php

return [
    'nav_label'          => '打卡出勤',
    'page_title'         => '打卡出勤',
    'subtitle'           => '上下班打卡与出勤记录',

    'not_clocked'        => '尚未打卡',
    'clocked_in'         => '已上班打卡',
    'clocked_out'        => '已下班打卡',
    'current_status'     => '目前状态',
    'btn_clock_in'       => '上班打卡',
    'btn_clock_out'      => '下班打卡',

    'status_incomplete'  => '未完成',
    'status_normal'      => '正常',
    'status_late'        => '迟到',
    'status_early_leave' => '早退',
    'status_late_early'  => '迟到+早退',
    'status_absent'      => '旷工',
    'status_on_leave'    => '请假',
    'status_day_off'     => '休假',
    'status_no_shift'    => '未排班',
    'status_no_record'   => '无打卡记录',

    'field_date'         => '日期',
    'field_clock_in'     => '上班打卡',
    'field_clock_out'    => '下班打卡',
    'field_late'         => '迟到',
    'field_early_leave'  => '早退',
    'field_overtime'     => '加班',

    /*
     * 请假栏。
     *
     * ⚠ `field_early_leave`（早退）跟这个是两回事，别混用 —— 英文都是 leave，
     * 但早退是「该上班却提早走」，这里是「核准过的假」。
     */
    'field_leave'        => '请假',
    'leave_full_day'     => '整天请假',
    'field_shift'        => '班别',
    'field_early_clock_in' => '早上班',
    'field_late_clock_out' => '晚下班',
    'field_status'       => '状态',
    'field_ip'           => 'IP',
    'field_device'       => '设备',
    'unit_minutes'       => '分钟',

    'field_user'         => '员工',
    'field_total_days'   => '出勤天数',
    'field_normal_days'  => '正常天数',
    'field_late_count'   => '迟到次数',
    'field_late_total'   => '迟到总分钟',
    'field_early_count'  => '早退次数',
    'field_early_total'  => '早退总分钟',
    'field_absent_count' => '旷工次数',
    'field_overtime_total' => '加班总分钟',
    'tab_my_records'     => '我的出勤',

    'detail_title'       => '出勤明细',
    'detail_subtitle'    => '个人每日出勤状况',
    'back_to_report'     => '返回报表',
    'this_month'         => '本月',
    'last_month'         => '上个月',

    'msg' => [
        'already_clocked_in'  => '今日已经上班打卡了',
        'not_clocked_in'      => '尚未上班打卡，无法下班打卡',
        'already_clocked_out' => '今日已经下班打卡了',
        'clock_in_success'    => '上班打卡成功',
        'clock_out_success'   => '下班打卡成功',
        'clock_in_failed'     => '上班打卡失败',
        'clock_out_failed'    => '下班打卡失败',
        'amend_date_future'     => '不能补未来的打卡',
        'amend_reason_required' => '请填写补打卡的原因',
        'amend_reason_max'      => '原因不可超过 :value 字',
        'previous_not_clocked_out' => '前一班尚未下班打卡，请先完成下班打卡',
        'confirm'             => '确认打卡',
        'cancel'              => '取消',
        'clock_time'          => '打卡时间',
        'confirm_hint'        => '确认后将无法修改，请确认信息正确',
    ],

    'tab_amend'          => '补打卡审核',

    // 打卡二次确认 Modal 的两颗按钮（2026-12-16 之前写死在 blade 里）
    'action_cancel'      => '取消',
    'action_confirm'     => '确认',
    'amend_title'        => '申请补打卡',
    'amend_type_in'      => '补上班卡',
    'amend_type_out'     => '补下班卡',
    'amend_field_date'   => '日期',
    'amend_date_hint'          => '请选「实际打卡」的那一天，不是班表上的日期。',
    'amend_date_example_title' => '例：晚班 16:00 ～ 00:00，10/01 的班',
    'amend_date_example_in'    => '上班卡 → 10/01 16:00',
    'amend_date_example_out'   => '下班卡 → 10/02 00:00（隔天凌晨，系统会自动算回 10/01 的班）',

    'amend_reason_placeholder' => '请说明忘记打卡的原因',
    'amend_month_hint'         => '本月已申请补卡：上班卡 :in 次、下班卡 :out 次',
    'amend_field_type'   => '类型',
    'amend_field_time'   => '时间',
    'amend_field_reason' => '原因',
    'amend_field_status' => '状态',
    'amend_status_pending'  => '待审核',
    'amend_status_approved' => '已通过',
    'amend_status_rejected' => '已拒绝',
    'amend_submitted'       => '补打卡申请已送出',
    'amend_approved'        => '补打卡已通过',
    'amend_rejected'        => '补打卡已拒绝',
    'amend_duplicate'       => '已有相同的补打卡申请待审核',
    'amend_already_reviewed' => '此申请已审核过',
    'amend_my_records'      => '我的补打卡申请',

    // 补打卡审核那一段的栏名与按钮（2026-12-16 从 attendance.js 搬出来）
    'amend_field_user'      => '员工',
    'amend_field_original'  => '原始时间',
    'amend_field_action'    => '操作',
    'amend_empty'           => '暂无申请',
    'amend_approve'         => '通过',
    'amend_reject'          => '拒绝',
    'amend_not_clocked'     => '未打卡',
    'amend_badge'           => '补',
    'amend_confirm'         => '确定要:action此补打卡申请？',
];
