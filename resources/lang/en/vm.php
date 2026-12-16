<?php

return [
    // ⚠⚠ Do not rename to "Virtual Hosts": the AWS machines are ours and stations rent them from us (reverted 2026-12-16)
    'nav_label'     => 'VM Management',
    'page_title'    => 'VM Management',
    'subtitle'      => 'Virtual Machines & Billing',

    'tab_servers'   => 'VM List',
    'tab_billing'   => 'Billing',

    'field_station'      => 'Station',
    'field_hostname'     => 'Hostname',
    'field_internal_ip'  => 'Internal IP',
    'field_external_ip'  => 'External IP',
    /*
     * Reworked on 2026-10-10: the VM list had twelve columns, four pairs of
     * which were two halves of one thing (system + station, host + model,
     * internal + external IP). Merging leaves eight. The modal still shows
     * them separately, so the keys above all stay.
     *
     * ⚠ There used to be a "power + enabled" pair too — **"enabled" was
     * removed entirely on 2026-10-13** (billing follows the power state alone).
     */
    'field_ip'           => 'IP',
    'field_model_type'   => 'Model',
    'field_spec'         => 'Spec',
    'field_monthly_fee'  => 'Server Fee',
    'field_vpn_fee'      => 'VPN Fee',
    // Only required when a VPN is bought (fee > 0); drives the renewal reminder
    'field_vpn_renew_date' => 'VPN Renewal Date',
    'field_google_fee'   => 'Google Account Fee',
    'field_total_fee'    => 'Total',
    'field_billing_day'  => 'Billing Day',
    // Also used as the list column header — that column only has on/off
    'field_power'        => 'Power',
    'field_note'         => 'Note',
    'field_month'        => 'Month',
    'field_amount'       => 'Amount',
    'field_due_date'     => 'Due Date',
    'field_paid'         => 'Payment',
    'field_proof_uploader' => 'Uploaded by',
    'field_overdue_days' => 'Overdue Days',

    'power_on'       => 'On',
    'power_off'      => 'Off',
    'paid_yes'       => 'Paid',
    'paid_no'        => 'Unpaid',
    'paid_pending'   => 'Pending',
    'overdue'        => 'Overdue',

    'field_system'       => 'System',
    'field_action'       => 'Action',

    'action_search'        => 'Search',
    'action_reset'         => 'Reset',
    'action_cancel'        => 'Cancel',
    'action_confirm'       => 'Confirm',
    'action_upload'        => 'Upload',
    'action_reupload'      => 'Re-upload',
    'action_collapse'      => '— Collapse —',
    'action_expand'        => '— Expand —',
    'action_create'        => 'Add VM',
    'action_edit'          => 'Edit',
    'action_toggle_power'  => 'Toggle Power',
    'action_renew_vpn'     => 'Renewed',
    'action_upload_proof'  => 'Upload Proof',
    'action_approve'       => 'Approve',
    'action_mark_paid'     => 'Mark Paid',
    'action_view_proof'    => 'View Proof',
    'action_generate'      => 'Generate Billing',

    'filter_all'     => 'All',
    'filter_unpaid'  => 'Unpaid',
    'filter_paid'    => 'Paid',
    'filter_pending' => 'Pending',
    'filter_overdue' => 'Overdue',
    'generate_billing_month' => 'Billing month',
    'generate_billing_hint'  => 'Only the current month or later can be generated',

    // Selects / placeholders
    'all_stations'        => 'All stations',
    'select_station'      => 'Select station',
    'select_image'        => 'Select image',
    'search_station_ph'   => 'Search station...',
    'no_station_found'    => 'No matching station',
    'model_type_ph'       => 'e.g. AWS t3.medium',
    'spec_ph'             => 'e.g. 2C4G 50GB',

    // Overview
    'overview_title'    => 'VM Overview',
    'overview_subtitle' => 'Real-time status by system',
    'uncategorized'     => 'Uncategorized',
    'total_fee'         => 'Total fee',
    'total_count'       => ':count units in total',

    // List / detail
    'no_data'           => 'No data',
    'days_unit'         => ':days days',
    'billing_day_text'  => 'Day :day of each month',
    'proof_label'       => 'Payment proof:',
    'sending'           => 'Sending...',
    'sent'              => 'Sent',

    // Confirm dialogs
    'confirm_title'      => 'Confirm action',
    'confirm_toggle'     => 'Confirm :action?',
    'confirm_mark_paid'  => 'Mark this billing as paid?',
    // Must spell out "pushed forward one month" — this directly rewrites the date
    'confirm_renew_vpn'  => 'Confirm the VPN renewal is done? The renewal date moves forward one month.',
    'vpn_renew_hint'     => 'From 2 days before the date, the internal group is reminded daily to renew; overdue ones keep being reminded. After renewing, press "Renewed" in the list to push the date forward one month.',
    'confirm_approve'    => 'Approve this payment?',
    'mismatch_title'     => 'Amount mismatch',
    'mismatch_hint'      => 'The following billings differ from current fees. Update them?',
    'mismatch_old'       => 'Old amount',
    'mismatch_new'       => 'New amount',
    'generated_count'    => ':count billings created',
    'updated_count'      => ', :count amounts updated',

    'msg' => [
        'create_failed'    => 'Failed to create VM',
        'update_failed'    => 'Failed to update VM',
        'power_toggled'    => 'Power status toggled',
        'toggle_failed'    => 'Toggle failed',
        'proof_uploaded'   => 'Proof uploaded, pending review',
        'upload_failed'    => 'Upload failed',
        'approved'         => 'Approved and marked as paid',
        'approve_failed'   => 'Approval failed',
        'marked_paid'      => 'Marked as paid',
        'mark_failed'      => 'Failed to mark payment',
        'billing_generated' => 'Generated :count billing records',
        'generate_failed'  => 'Failed to generate billing',
        'month_cannot_be_past' => 'Only the current month or later can be generated',
        'month_format_invalid' => 'Invalid month format',
        'action_failed'    => 'Operation failed',
        'done'             => 'Done',
        'station_not_found' => 'Station not found',
        'date_invalid'      => 'Invalid date format',
        // Leaving it blank means the reminder silently never fires, so it is blocked here
        'vpn_renew_date_required' => 'A VPN fee needs a renewal date, otherwise nobody is reminded when it expires',
        'vpn_renewed'             => 'Renewal date moved forward one month',
        'vpn_renew_not_applicable' => 'This machine has no VPN, or no renewal date is set',
        'max_string'       => ':field must not exceed :value characters',
        'numeric_required' => ':field must be a number',
        'billing_day_range' => 'Billing day must be between 1 and :max',
    ],
];
