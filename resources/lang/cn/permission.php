<?php

return [
    'group' => [
        'dashboard' => '首页',
        // ⚠ 需求方 2026-12-16 把「账号管理」与「内部管理」合并（keyword 没有改）
        'staff' => '人员管理',
        'shift' => '排班管理',
        'attendance' => '打卡出勤',
        'report' => '报表',
        'station' => '站台管理',
        'vm' => '虚拟机管理',
        'payment_config' => '缴款设定',
        'telegram_chat' => 'Telegram 客服',
        'followup' => '待跟进事项',
        'quick_reply' => '快速回复题库',
        'project' => '项目管理',
        'shared_file' => '共用文件区',
        'memo' => '备忘录',
        'finance' => '财务管理',
        'leave_request' => '请假管理',
        'task_board' => '任务看板',
        'login_log' => '登录记录',
        'daily_rate' => '每日汇率',
        'notification' => '通知设置',
        'setting' => 'AI 引擎',
    ],
    'dashboard' => [
        'usdt_rate' => '查看 USDT 汇率',
    ],
    'account' => [
        'view' => '查看账号',
        'create' => '新增账号',
        'update' => '编辑账号',
        'delete' => '删除账号',
        'assign_permission' => '设定账号权限',
        // 跟「编辑账号」分开：这个会中断对方正在做的事
        'kick' => '踢出登入',
    ],
    'shift' => [
        'view' => '查看排班',
        'update' => '编辑班别时段',
        'assign' => '报班',
        'swap' => '换班',
        'delete' => '删除排班',
        'cover' => '申请代班',
        'cover_review' => '审核代班',
    ],
    'attendance' => [
        'view' => '查看出勤',
        'clock' => '打卡',
        // 报表汇总已搬到「内务管理 → 报表」，这个权限现在管的是个人出勤明细页
        'report' => '查看出勤明细',
        'amend' => '申请补打卡',
        'amend_review' => '审核补打卡',
    ],
    'report' => [
        'attendance' => '打卡报表',
        // ⚠ 跟打卡报表分开：请假单有「理由」栏，比出勤数字私人
        'shift_change' => '请假与异动报表',
        'remind' => '超时提醒统计',
        // 那颗按钮会把别人的单结案，所以跟「看得到统计」分开
        'remind_handle' => '标记求助单为已处理',
    ],
    'followup' => [
        'index'  => '查看待跟进事项',
        'manage' => '决定跟进或结案',
    ],
    'station' => [
        'view'   => '查看站台',
        'create' => '新增站台',
        'update'       => '编辑站台',
        'topup_view'   => '查看补点记录',
        'topup_apply'  => '申请补点/扣点',
        'topup_approve' => '审核补点/扣点',
        'credit_report' => '查看点数报表（余点曲线）',
    ],
    'vm' => [
        'view'            => '查看虚拟机',
        'create'          => '新增虚拟机',
        'update'          => '编辑虚拟机',
        'billing_view'    => '查看账务记录',
        'billing_upload'  => '上传缴款证明',
        'billing_approve' => '审核缴款',
    ],
    'payment_config' => [
        'view'   => '查看缴款设定',
        'manage' => '管理缴款设定',
    ],
    'quick_reply' => [
        'view' => '检视快速回复题库',
        'edit' => '编辑快速回复题库',
    ],
    'setting' => [
        'view'   => '查看 AI 引擎设置与用量',
        'manage' => '修改 AI 引擎设置（Claude 凭证、备援 API）',
    ],
    'notification' => [
        'view'   => '查看通知设置',
        'manage' => '修改内部支援群组、话题分流、班表通知收件人，含测试发送',
    ],
    'telegram_chat' => [
        'reply'           => '回复消息',
        'assign'          => '指派值班',
        'broadcast'       => '群发公告',
        'delete'          => '删除对话记录',
        'ignore_manage'   => '设定不自动回覆的成员',
        // ⚠ 自己送的不需要这个权限（有 reply 就能改自己说过的话）
        // ⚠ 只管「其他客服」：自己的与机器人的本来就不用这个权限
        'edit_others'     => '改掉／撤回其他客服送出的讯息',
        'broadcast_template' => '建档／修改公告范本',
        'station_credit'  => '用指令查站台余点',
        'vm_query'        => '用指令查虚拟机',
        'credit_alert'    => '用指令发余点告警给客户',
        'task_query'      => '用指令查卡片进度',
        'task_create'     => '用指令开任务卡',
        'rate_query'      => '用指令查今日汇率',
        'spider_setting'  => '用指令做 spider_setting',
        'gmail_credential' => '用指令验 Gmail 凭证',
        'regulation' => '用指令取系统规章',
        // ⚠ 跟上面的 delete（删群组对话纪录）是两回事
        'dm_wipe'    => '清除机器人与客服的私讯纪录',
    ],
    'staff_manage' => [
        'view' => '查看内部管理',
        'edit' => '编辑员工资料',
        // 每个内勤都要勾，否则登记不了自己的消耗品
        'consumable_log' => '登记自己的消耗品',
        // 给主管以上；没有这个权限的人只看得到自己的
        'consumable_view_all' => '查看所有人的消耗品',
    ],
    'project' => [
        'view' => '查看项目管理',
        'edit' => '编辑项目',
        'assign_owner' => '指派项目负责人',
    ],
    // ⚠ 刻意没有 `view_all`：看全部人的是管理者限定，不做成勾选项（见 permissionMap）
    'memo' => [
        'view' => '使用备忘录',
    ],
    'shared_file' => [
        'view'   => '查看共用文件',
        'upload' => '上传文件',
        'delete' => '删除文件',
    ],
    'finance' => [
        'view' => '查看财务管理',
        'edit' => '编辑财务记录',
    ],
    'leave_request' => [
        'apply'  => '申请请假',
        'review' => '审核请假',
        // ⚠ 审撤假会动到特休额度，所以跟「审核请假」是两个权限
        'cancel'        => '申请撤销请假',
        'review_cancel' => '审核撤销请假',
    ],
    'daily_rate' => [
        'view'   => '查看每日汇率',
        'manage' => '设定汇率与公版',
    ],
    'task_board' => [
        'view'           => '查看任务看板',
        'create'         => '新增任务',
        'update'         => '编辑/移动任务',
        'delete'         => '封存任务',
        'delete_comment' => '删除留言',
    ],
    'login_log' => [
        'view' => '查看登录记录',
    ],
];
