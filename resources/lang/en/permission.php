<?php

return [
    'group' => [
        'dashboard' => 'Dashboard',
        // ⚠ 2026-12-16: "Accounts" and "Staff Management" merged (keywords unchanged)
        'staff' => 'Personnel',
        'shift' => 'Shifts',
        'attendance' => 'Attendance',
        'report' => 'Reports',
        'station' => 'Stations',
        'vm' => 'VM Management',
        'payment_config' => 'Payment Config',
        'telegram_chat' => 'Telegram Chat',
        'followup' => 'Pending Follow-ups',
        'quick_reply' => 'Quick Reply Library',
        'project' => 'Project Management',
        'shared_file' => 'Shared Files',
        'memo' => 'Memos',
        'finance' => 'Finance Management',
        'leave_request' => 'Leave Management',
        'task_board' => 'Task Board',
        'login_log' => 'Login Log',
        'daily_rate' => 'Daily Rate',
        'notification' => 'Notifications',
        'setting' => 'AI Engine',
    ],
    'dashboard' => [
        'usdt_rate' => 'View USDT rate',
    ],
    'account' => [
        'view' => 'View accounts',
        'create' => 'Create account',
        'update' => 'Update account',
        'delete' => 'Delete account',
        'assign_permission' => 'Assign permissions',
        // Kept separate from "edit account": this interrupts what they are doing
        'kick' => 'Force sign-out',
    ],
    'shift' => [
        'view' => 'View shifts',
        'update' => 'Update shift times',
        'assign' => 'Sign up for shift',
        'swap' => 'Swap shift',
        'delete' => 'Delete assignment',
        'cover' => 'Request cover',
        'cover_review' => 'Review cover',
    ],
    'attendance' => [
        'view' => 'View attendance',
        'clock' => 'Clock in/out',
        // Summary reports moved to Back office → Reports; this now gates the per-person detail page
        'report' => 'View attendance detail',
        'amend' => 'Request clock amendment',
        'amend_review' => 'Review clock amendment',
    ],
    'report' => [
        'attendance' => 'Attendance report',
        // ⚠ Separate from the attendance report: leave requests carry a reason field
        'shift_change' => 'Leave and shift changes',
        'remind' => 'Overdue reminder summary',
        // Closing someone else's ticket is a separate call from reading the summary
        'remind_handle' => 'Mark support ticket as handled',
    ],
    'followup' => [
        'index'  => 'View pending follow-ups',
        'manage' => 'Decide to follow up or close',
    ],
    'station' => [
        'view'   => 'View stations',
        'create' => 'Create station',
        'update'       => 'Update station',
        'topup_view'   => 'View credit topup',
        'topup_apply'  => 'Apply credit topup',
        'topup_approve' => 'Approve credit topup',
        'credit_report' => 'View credit report (balance chart)',
    ],
    'vm' => [
        'view'            => 'View VMs',
        'create'          => 'Create VM',
        'update'          => 'Update VM',
        'billing_view'    => 'View billing',
        'billing_upload'  => 'Upload payment proof',
        'billing_approve' => 'Approve payment',
    ],
    'payment_config' => [
        'view'   => 'View payment config',
        'manage' => 'Manage payment config',
    ],
    'quick_reply' => [
        'view' => 'View quick reply library',
        'edit' => 'Edit quick reply library',
    ],
    'setting' => [
        'view'   => 'View AI engine settings and usage',
        'manage' => 'Modify AI engine settings (Claude credentials, fallback API)',
    ],
    'notification' => [
        'view'   => 'View notification settings',
        'manage' => 'Change support group, topic routing and shift notice recipients, send tests',
    ],
    'telegram_chat' => [
        'ignore_manage'   => 'Manage auto-reply exclusions',
        // ⚠ Editing your own messages only needs `reply`; this covers other people's.
        // ⚠ Other agents only: your own and the bot's never need this
        'edit_others'     => "Edit or recall other agents' sent messages",
        'broadcast_template' => 'Manage announcement templates',
        'station_credit' => 'Query station credits by command',
        'vm_query' => 'Query virtual machines by command',
        'credit_alert' => 'Send credit alert to customers by command',
        'task_query' => 'Query task card progress by command',
        'task_create' => 'Create a task card by command',
        'rate_query' => "Query today's rate message by command",
        'spider_setting' => 'Build a spider_setting by command',
        'gmail_credential' => 'Verify Gmail credentials by command',
        'regulation' => 'Fetch system regulations by command',
        // Not the same as delete above, which removes GROUP chat records
        'dm_wipe'    => 'Wipe bot-to-staff direct message history',
        'reply'     => 'Reply messages',
        'assign'    => 'Assign duty staff',
        'broadcast' => 'Broadcast announcement',
        'delete'    => 'Delete conversation',
    ],
    'staff_manage' => [
        'view' => 'View staff management',
        'edit' => 'Edit staff info',
        // Every back-office account needs this, otherwise they cannot log their own consumables
        'consumable_log' => 'Record own consumables',
        // For supervisors and above; without it a user only sees their own
        'consumable_view_all' => "View everyone's consumables",
    ],
    'project' => [
        'view' => 'View projects',
        'edit' => 'Edit projects',
        'assign_owner' => 'Assign project owner',
    ],
    // ⚠ No `view_all` on purpose: viewing everyone's memos is admin-only, not a grantable keyword
    'memo' => [
        'view' => 'Use memos',
    ],
    'shared_file' => [
        'view'   => 'View shared files',
        'upload' => 'Upload files',
        'delete' => 'Delete files',
    ],
    'finance' => [
        'view' => 'View finance',
        'edit' => 'Edit finance records',
    ],
    'leave_request' => [
        'apply'  => 'Apply for leave',
        'review' => 'Review leave requests',
        // ⚠ Reviewing a cancellation touches the annual-leave quota, so it is a separate permission
        'cancel'        => 'Request leave cancellation',
        'review_cancel' => 'Review leave cancellations',
    ],
    'daily_rate' => [
        'view'   => 'View daily rate',
        'manage' => 'Set rate & template',
    ],
    'task_board' => [
        'view'           => 'View task board',
        'create'         => 'Create task',
        'update'         => 'Update/move task',
        'delete'         => 'Archive task',
        'delete_comment' => 'Delete comment',
    ],
    'login_log' => [
        'view' => 'View login log',
    ],
];
