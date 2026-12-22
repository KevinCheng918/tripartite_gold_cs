<?php

/**
 * 报表（内务管理 → 报表）
 *
 * 把原本只在 Telegram 看得到的统计搬到后台。
 */

return [
    // ⚠⚠ nav_label 与 page_title 要一起改，否则点进去会看到另一个名字（2026-12-16）
    'nav_label'  => '团队统计',
    'page_title' => '团队统计',
    'subtitle'   => '打卡报表、请假与异动、超时提醒统计',

    'tab_attendance' => '打卡报表',
    'tab_remind'     => '超时提醒统计',

    // 请假与异动分页（需求方 2026-12-16）。⚠ 汇总只算已核准、明细全列
    'tab_shift_change'   => '请假与异动',
    'sc_summary_title'   => '汇总（只计已核准）',
    'sc_detail_title'    => '明细（含待审核与已拒绝）',
    'sc_user'            => '同事',
    'sc_leave_days'      => '请假天数',
    'sc_leave_hours'     => '请假时数',
    'sc_cover_requested' => '请人代班',
    'sc_cover_served'    => '帮人代班',
    'sc_swap_started'    => '发起换班',
    'sc_swap_received'   => '被换班',
    'sc_kind'            => '类型',
    'sc_kind_leave'      => '请假',
    'sc_kind_cover'      => '代班',
    'sc_kind_swap'       => '换班',
    'sc_date'            => '日期',
    'sc_who'             => '当事人',
    'sc_counterpart'     => '对象',
    'sc_amount'          => '时数／天数',
    'sc_status'          => '状态',
    'sc_reviewer'        => '审核者',
    'sc_status_pending'  => '待审核',
    'sc_status_approved' => '已核准',
    'sc_status_rejected' => '已拒绝',
    'sc_status_cancelled' => '已撤销',
    'sc_unit_day'        => ':value 天',
    'sc_unit_hour'       => ':value 小时',
    'sc_empty'           => '这段期间没有请假或班别异动',

    // 请假与异动的重点带。⚠ 前三项只算已核准、「待审核」三种异动全算，标签要写明
    'sc_kpi_leave'   => '请假（已核准）',
    'sc_kpi_cover'   => '代班（已核准）',
    'sc_kpi_swap'    => '换班（已核准）',
    'sc_kpi_pending' => '待审核',

    // 期间：自己选起讫，底下一排快捷钮（今日／昨日／本周／上周／本月／上月）
    'date_from' => '开始日期',
    'date_to'   => '结束日期',
    'search'    => '查询',

    // 筛选列右端那一句（2026-12-22 改版）：它是筛选器的回馈，不是表格的标题
    'range_label' => '目前显示',

    // 重点带（2026-12-22 改版）。⚠ 数字一律由后端算，前端不要拿列表自己加总
    'kpi_people' => '统计人数',

    // 打卡报表
    'att_user'      => '同事',
    'att_days'      => '出勤天数',
    'att_normal'    => '正常',
    'att_late'      => '迟到',
    'att_early'     => '早退',
    'att_absent'    => '旷工',
    'att_amend'     => '补打卡',
    'att_leave'     => '请假',
    'leave_annual'       => '特休',
    'leave_sick'         => '病假',
    'leave_personal'     => '事假',
    'leave_unclassified' => '未分类',
    'att_overtime'  => '加班',
    'att_detail_hint' => '点一行可以看那位同事的出勤明细。',
    // 表格那一块面板的标题（2026-12-22 改版：每一张表各自是一块面板）
    'att_table_title' => '依同事',

    /*
     * 超时提醒统计
     *
     * ⚠ 原本那句文字摘要（`remind_summary`）与「还有 N 题仍未处理」／
     * 「都已经处理完了」两句，2026-12-22 改版由重点带取代，三个 key 一起移除
     */

    // 还没人处理的那几题，列上标红用
    'remind_pending_badge'   => '仍未处理',
    // 超时提醒的重点带。⚠ 「仍未处理」> 0 才转红，0 的时候保持灰色
    'remind_kpi_tickets'   => '被提醒题数',
    'remind_kpi_times'     => '累计催次',
    'remind_kpi_escalated' => '催超过 :n 次',
    'remind_kpi_pending'   => '仍未处理',

    'remind_by_ticket' => '依题目',
    'remind_by_user'   => '依人员',
    'remind_question'  => '问题',
    'remind_group'     => '客人群组',
    'remind_times'     => '催几次',
    'remind_status'    => '状态',
    'remind_user'      => '同事',
    'remind_tickets'   => '涉及题数',
    'remind_no_target' => '（没 tag 到任何人）',

    /*
     * 「标记为已处理」：报表上那个红标唯一的出口。
     *
     * ⚠ 确认文字要讲明它**不会回复客人** —— 这颗按钮只是把单结掉，
     * 按的人很容易以为系统会顺便帮他回。
     */
    'remind_action'       => '操作',
    'remind_mark_handled' => '标记为已处理',
    'remind_confirm_mark' => '确定把这一题标记为「客服已自行处理」吗？系统会停止提醒，并在支援群组通知一声。这不会回复客人，也不会加入题库。',
    'confirm_ok'          => '确定',
    'confirm_cancel'      => '取消',
    'remind_manager_note' => '依人员不列主管以上 —— 他们是第三次之后才被一起 tag 的，不是该回那张单的人。',

    'empty'      => '这段期间没有资料',
    'unit_min'   => ':n 分钟',
    'unit_hour'  => ':n 小时',
    'unit_day'   => ':n 天',
    'unit_times' => ':n 次',
    // 代班／换班的重点带用「件」—— 一次异动是一件事，不是一个人次
    'unit_case'  => ':n 件',

    'msg' => [
        'load_failed'     => '加载失败，请稍后再试',
        'date_invalid'    => '日期格式不正确',
        'range_required'  => '请选择开始与结束日期',
        'range_reversed'  => '结束日期不能早于开始日期',
        'range_too_long'  => '一次最多查 :days 天，请缩短期间',

        // 标记为已处理
        'ticket_handled'  => '已标记为处理完毕，系统不会再提醒这一题',
        'ticket_missing'  => '找不到这张求助单，可能已经被删除了',
        'ticket_done'     => '这张单刚刚已经被处理过了，重新查询就会看到最新状态',
        'handle_failed'   => '标记失败，请稍后再试',
    ],
];
