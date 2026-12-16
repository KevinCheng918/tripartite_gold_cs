<?php

return [
    // ⚠ Sidebar reads "Payment Info" (renamed 2026-12-16): it holds the info and message templates sent to customers
    'nav_label'   => 'Payment Info',
    // ⚠ Changed together with nav_label, otherwise the page header contradicts the menu
    'page_title'  => 'Payment Info',
    'subtitle'    => 'Configure payment info & templates per system',

    'field_system'     => 'System',
    'field_title'      => 'Payment Method',
    'field_content'    => 'Payment Info',
    'field_template'   => 'Message Template',
    'field_image'      => 'Payment Image',
    'field_status'     => 'Status',
    'field_sort'       => 'Sort Order',

    // Column label inside the delete-confirmation table
    'delete_field_name' => 'Name',

    'template_hint'    => 'Variables: {station} station, {amount} amount, {month} month, {due_date} due date, {content} payment info. Wrap with <code>text</code> for tap-to-copy in Telegram',
    'template_example' => "[Payment Notice]\nStation: {station}\nMonth: {month}\nAmount: <code>{amount}</code>\n\n{content}",

    'status_active'   => 'Active',
    'status_disabled' => 'Disabled',

    // Station credit alert
    'alert_section_title'    => 'Station Credit Alert',
    'alert_section_subtitle' => 'Syncs every station\'s system credit at 10:00 daily and sends a Telegram reminder when it falls below the threshold',
    'alert_field_threshold'  => 'Alert Threshold',
    'alert_field_template'   => 'Alert Template',
    'alert_threshold_hint'   => 'Alert when credit drops below this. Each station can set its own threshold in Station Management; leave that blank to use this one. Set 0 to disable alerts',
    'alert_template_hint'    => 'Variables: {station} station name, {credit} current credit, {threshold} alert threshold',
    'alert_target_hint'      => 'Alerts go to the station\'s own Telegram group. If the station has no group, the alert goes to the internal support group instead, flagged as not sent to the customer',
    'topup_field_template'   => 'Top-up Message',
    'topup_template_hint'    => "Variables: {date} today's date, {rate} today's rate, {usdt} USDT needed for 50,000 credits (rounded up), {content} the payment info above. Leave blank to omit",
    'topup_condition_hint'   => "Sent to the customer as a second message right after the credit alert (the image is attached to this one), but only when today's rate has been decided — otherwise just the alert goes out, since the customer wouldn't know how much to transfer",
    'topup_template_example' => "————————\n💰 {date} USDT rate: {rate}\n50,000 credits ≈ {usdt} USDT\n\n{content}\n\nJust let us know if you'd like to top up and we'll take care of it right away 🙏",
    'alert_preview'          => 'Preview',
    'alert_preview_title'    => 'What the customer receives',
    'alert_preview_station'  => 'Sample Station',
    'action_save_alert'      => 'Save Alert Settings',

    'action_create' => 'Add Config',
    'action_edit'   => 'Edit',
    'action_delete' => 'Delete',
    'action_copy'   => 'Copy Text',
    'action_send'       => 'Send Notice',
    'action_test_topup' => 'Test Top-up Message',
    'test_topup_hint'   => 'Sends both messages the customer would receive (credit alert, then top-up message + image) to the internal support group. Customers never see it',

    'msg' => [
        'created'       => 'Payment config created',
        'create_failed' => 'Failed to create',
        'updated'       => 'Payment config updated',
        'update_failed' => 'Failed to update',
        'deleted'       => 'Payment config deleted',
        'delete_failed' => 'Failed to delete',
        'copied'        => 'Text copied',
        'sent'          => 'Notice sent',
        'send_failed'   => 'Failed to send',
        'no_config'     => 'No payment config for this system',
        'no_telegram'   => 'No Telegram group for this station',

        // Credit alert settings
        'test_topup_sent'              => 'Both test messages sent to the internal support group (credit alert, then top-up message with image)',
        'test_topup_sent_no_image'     => 'Both test messages sent. This payment config has no image, so none was attached to the top-up message',
        'test_topup_sent_no_rate'      => 'Test message sent. Today\'s rate is not decided yet, so only the credit alert went out',
        'test_topup_sent_alert_only'   => 'The credit alert was sent to the internal support group, but the top-up message failed — see the log',
        'test_topup_no_template'       => 'This payment config has no top-up message yet',
        'test_topup_no_support_group'  => 'Internal support group is not configured',
        'test_topup_send_failed'       => 'Failed to send — see the log',

        'alert_saved'              => 'Alert settings saved',
        'alert_save_failed'        => 'Failed to save alert settings',

        // Front-end fallbacks (added 2026-12-16 when the inline JS was extracted)
        'action_failed'            => 'Action failed',
        'preview_failed'           => 'Preview failed',
        'alert_template_required'  => 'Alert template is required',
        'alert_template_max'       => 'Alert template must not exceed :value characters',
        'alert_threshold_required' => 'Alert threshold is required',
        'alert_threshold_numeric'  => 'Alert threshold must be a number',
        'alert_threshold_min'      => 'Alert threshold cannot be negative',
    ],
];
