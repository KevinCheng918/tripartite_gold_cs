<?php

return [
    // ⚠⚠ 不要改成「虚拟主机」：机器是我们的 AWS、站台向我们租（2026-12-16 退回过一次）
    'nav_label'     => '虚拟机管理',
    'page_title'    => '虚拟机管理',
    'subtitle'      => '虚拟机与账务记录',

    'tab_servers'   => '虚拟机列表',
    'tab_billing'   => '账务记录',

    'field_station'      => '站台',
    'field_hostname'     => '主机名称',
    'field_internal_ip'  => '内网 IP',
    'field_external_ip'  => '外网 IP',
    /*
     * 2026-10-10 重排：虚拟机列表原本十二栏，其中四组是同一件事的两半
     * （系统＋站台、主机＋机型、内网＋外网 IP）。
     * 合并之后只剩八栏，Modal 里仍然分开显示，所以上面那些 key 都留着。
     *
     * ⚠ 原本还有一组「开关机＋启用状态」—— **「启用」2026-10-13 整个移除了**
     * （需求方：开机才收钱，不开机就不用收）。状态栏现在只有开机／关机。
     */
    'field_ip'           => 'IP',
    'field_model_type'   => '机型',
    'field_spec'         => '规格',
    'field_monthly_fee'  => '主机月费',
    'field_vpn_fee'      => 'VPN 费用',
    // 有买 VPN（费用 > 0）才要填，到期前会提醒内部群组去续约
    'field_vpn_renew_date' => 'VPN 续约日期',
    'field_google_fee'   => 'Google 账号费用',
    'field_total_fee'    => '总金额',
    'field_billing_day'  => '账单日',
    // 列表那一栏的标题也用这个：那一栏只有开机／关机两种值
    'field_power'        => '开关机',
    'field_note'         => '备注',
    'field_month'        => '月份',
    'field_amount'       => '金额',
    'field_due_date'     => '应收日',
    'field_paid'         => '收款状态',
    'field_proof_uploader' => '上传者',
    'field_overdue_days' => '逾期天数',

    'power_on'       => '开机',
    'power_off'      => '关机',
    'paid_yes'       => '已收',
    'paid_no'        => '未收',
    'paid_pending'   => '待审核',
    'overdue'        => '逾期',

    'field_system'       => '系统',
    'field_action'       => '操作',

    'action_search'        => '搜寻',
    'action_reset'         => '重置',
    'action_cancel'        => '取消',
    'action_confirm'       => '确认',
    'action_upload'        => '上传',
    'action_reupload'      => '重新上传',
    'action_collapse'      => '— 折叠 —',
    'action_expand'        => '— 展开 —',
    'action_create'        => '新增虚拟机',
    'action_edit'          => '编辑',
    'action_toggle_power'  => '切换开关机',
    'action_renew_vpn'     => '已续约',
    'action_upload_proof'  => '上传缴款证明',
    'action_approve'       => '审核通过',
    'action_mark_paid'     => '标记已收',
    'action_view_proof'    => '查看证明',
    'action_generate'      => '产生账单',

    'filter_all'     => '全部',
    'filter_unpaid'  => '未收',
    'filter_paid'    => '已收',
    'filter_pending' => '待审核',
    'filter_overdue' => '逾期',
    'generate_billing_month' => '账单月份',
    'generate_billing_hint'  => '只能产生本月或之后的账单',

    // 选单／输入提示
    'all_stations'        => '全部站台',
    'select_station'      => '选择站台',
    'select_image'        => '选择图片',
    'search_station_ph'   => '搜寻站台...',
    'no_station_found'    => '找不到符合的站台',
    'model_type_ph'       => '例：AWS t3.medium',
    'spec_ph'             => '例：2C4G 50GB',

    // 总览统计
    'overview_title'    => '虚拟机总览',
    'overview_subtitle' => '即时掌握各系统运作状态',
    'uncategorized'     => '未分类',
    'total_fee'         => '总费用',
    'total_count'       => '总计 :count 台',

    // 列表／明细
    'no_data'           => '暂无资料',
    'days_unit'         => ':days 天',
    'billing_day_text'  => '每月 :day 日',
    'proof_label'       => '缴款证明：',
    'sending'           => '发送中...',
    'sent'              => '已发送',

    // 确认视窗
    'confirm_title'      => '操作确认',
    'confirm_toggle'     => '确定要:action？',
    'confirm_mark_paid'  => '确定要标记此账单为已收款？',
    // 要讲明「往后推一个月」—— 按下去会直接改日期，而那个日期决定何时再提醒
    'confirm_renew_vpn'  => '确定已经完成 VPN 续约吗？续约日期会往后推一个月。',
    'vpn_renew_hint'     => '到期前 2 天开始，每天提醒内部群组来续约；逾期也会继续提醒。续约完按列表上的「已续约」就会往后推一个月。',
    'confirm_approve'    => '确定要审核通过此缴款？',
    'mismatch_title'     => '金额差异确认',
    'mismatch_hint'      => '以下账单金额与目前费用不同，是否更新？',
    'mismatch_old'       => '原金额',
    'mismatch_new'       => '新金额',
    'generated_count'    => '已新增 :count 笔账单',
    'updated_count'      => '，已更新 :count 笔金额',

    'msg' => [
        'create_failed'    => '虚拟机新增失败',
        'update_failed'    => '虚拟机更新失败',
        'power_toggled'    => '开关机状态已切换',
        'toggle_failed'    => '切换失败',
        'proof_uploaded'   => '缴款证明已上传，待审核',
        'upload_failed'    => '上传失败',
        'approved'         => '审核通过，已标记收款',
        'approve_failed'   => '审核失败',
        'marked_paid'      => '已标记收款',
        'mark_failed'      => '标记失败',
        'billing_generated' => '已产生 :count 笔账单',
        'generate_failed'  => '账单产生失败',
        'month_cannot_be_past' => '只能产生本月或之后的账单',
        'month_format_invalid' => '月份格式不正确',
        'action_failed'    => '操作失败',
        'done'             => '完成',
        'station_not_found' => '站台不存在',
        'date_invalid'      => '日期格式不正确',
        // 没填的后果是「安静地永远不提醒」，所以挡在验证而不是放行
        'vpn_renew_date_required' => '有填 VPN 费用就要填续约日期，否则到期时不会有人被提醒',
        'vpn_renewed'             => 'VPN 续约日期已往后推一个月',
        'vpn_renew_not_applicable' => '这台没有 VPN 或还没设定续约日期',
        'max_string'       => ':field 不可超过 :value 字元',
        'numeric_required' => ':field 必须为数字',
        'billing_day_range' => '账单日必须是 1 到 :max 之间的数字',
    ],
];
