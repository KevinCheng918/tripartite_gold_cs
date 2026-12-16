<?php

return [
    // ⚠ 侧边栏叫「缴款资讯」（2026-12-16 改名）：设的是要发给客人的资讯与文案模板
    'nav_label'   => '缴款资讯',
    // ⚠ 跟 nav_label 一起改，否则点进去的标题会对不上
    'page_title'  => '缴款资讯',
    'subtitle'    => '设定各系统的缴款资讯与文案模板',

    'field_system'     => '系统',
    'field_title'      => '缴款方式',
    'field_content'    => '缴款资讯',
    'field_template'   => '文案模板',
    'field_image'      => '缴款图片',
    'field_status'     => '状态',
    'field_sort'       => '排序',

    // 删除确认视窗里那张小表的栏名
    'delete_field_name' => '名称',

    'template_hint'    => '可用变量：{station} 站台、{amount} 金额、{month} 月份、{due_date} 缴款日、{content} 缴款资讯。用 <code>文字</code> 包住可让 Telegram 点击复制',
    'template_example' => "【缴款通知】\n站台：{station}\n月份：{month}\n金额：<code>{amount}</code>\n\n{content}",

    'status_active'   => '启用',
    'status_disabled' => '停用',

    // 站台余点告警
    'alert_section_title'    => '站台余点告警',
    'alert_section_subtitle' => '每天上午 10 点自动同步各站台的系统余点，低于门槛时发 Telegram 提醒客户补点',
    'alert_field_threshold'  => '告警门槛',
    'alert_field_template'   => '告警公版',
    'alert_threshold_hint'   => '余点低于这个数字就发告警。各站台可在站台管理填自己的门槛，留空才沿用这里。填 0 表示不告警',
    'alert_template_hint'    => '可用变量：{station} 站台名称、{credit} 当前余点、{threshold} 告警门槛',
    'alert_target_hint'      => '告警发到站台自己的 Telegram 群组；站台没设群组时会改发到内部支援群组，并标注「没有发给客户」提醒客服手动通知',
    'topup_field_template'   => '补点讯息',
    'topup_template_hint'    => '可用变量：{date} 今日日期、{rate} 今日汇率、{usdt} 补 50000 点所需的 USDT（无条件进位）、{content} 上面的缴款资讯。留空就不附加',
    'topup_condition_hint'   => '这段会在余点告警之后单独发第二则给客户（图片也附在这则），但只有「今天的汇率已经决定」时才会发 —— 汇率还没定就只发告警，因为客户也不知道要汇多少',
    'topup_template_example' => "————————\n💰 {date} USDT 当前汇率 {rate}\n补 50000 点约需 {usdt} USDT\n\n{content}\n\n需要补点的话再麻烦告知我们，会立即为您处理 🙏",
    'alert_preview'          => '预览',
    'alert_preview_title'    => '客户会收到的内容',
    'alert_preview_station'  => '范例站台',
    'action_save_alert'      => '储存告警设定',

    'action_create' => '新增缴款设定',
    'action_edit'   => '编辑',
    'action_delete' => '删除',
    'action_copy'   => '复制文案',
    'action_send'       => '发送通知',
    'action_test_topup' => '测试补点讯息',
    'test_topup_hint'   => '把客户会收到的两则（余点告警、补点讯息＋图片）发到内部支援群组，不会发给客户',

    'msg' => [
        'created'       => '缴款设定已新增',
        'create_failed' => '新增失败',
        'updated'       => '缴款设定已更新',
        'update_failed' => '更新失败',
        'deleted'       => '缴款设定已删除',
        'delete_failed' => '删除失败',
        'copied'        => '文案已复制',
        'sent'          => '通知已发送',
        'send_failed'   => '发送失败',
        'no_config'     => '此系统尚未设定缴款资讯',
        'no_telegram'   => '此站台未设定 Telegram 群组',

        // 余点告警设定
        'test_topup_sent'              => '两则测试讯息已发到内部支援群组（余点告警、补点讯息＋图片）',
        'test_topup_sent_no_image'     => '两则测试讯息已发到内部支援群组。这笔缴款设定没有图片，所以补点讯息那则没有附图',
        'test_topup_sent_no_rate'      => '测试讯息已发到内部支援群组。今天的汇率还没决定，所以只有余点告警那一则',
        'test_topup_sent_alert_only'   => '余点告警那则已发到内部支援群组，但补点讯息那则发送失败，详见 log',
        'test_topup_no_template'       => '这笔缴款设定还没填补点讯息',
        'test_topup_no_support_group'  => '尚未设定内部支援群组，没有地方可以发',
        'test_topup_send_failed'       => '发送失败，详见 log',

        'alert_saved'              => '告警设定已储存',
        'alert_save_failed'        => '告警设定储存失败',

        // 前端的退路文案（2026-12-16 抽 JS 时补；原本写死在 blade 里）
        'action_failed'            => '操作失败',
        'preview_failed'           => '预览失败',
        'alert_template_required'  => '请填写告警公版',
        'alert_template_max'       => '告警公版不可超过 :value 字',
        'alert_threshold_required' => '请填写告警门槛',
        'alert_threshold_numeric'  => '告警门槛请填数字',
        'alert_threshold_min'      => '告警门槛不可小于 0',
    ],
];
