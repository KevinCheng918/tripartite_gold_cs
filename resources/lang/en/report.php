<?php

/**
 * Reports (Back office → Reports)
 *
 * Brings the summaries that previously only existed in Telegram into the admin.
 */

return [
    // ⚠⚠ nav_label and page_title must change together, or the page header contradicts the menu (2026-12-16)
    'nav_label'  => 'Team Stats',
    'page_title' => 'Team Stats',
    'subtitle'   => 'Attendance, leave & shift changes, overdue reminders',

    'tab_attendance' => 'Attendance',
    'tab_remind'     => 'Overdue reminders',

    // Leave and shift changes tab (2026-12-16). ⚠ Summary counts approved only; details list everything
    'tab_shift_change'   => 'Leave & Changes',
    'sc_summary_title'   => 'Summary (approved only)',
    'sc_detail_title'    => 'Details (including pending and rejected)',
    'sc_user'            => 'Staff',
    'sc_leave_days'      => 'Leave days',
    'sc_leave_hours'     => 'Leave hours',
    'sc_cover_requested' => 'Cover requested',
    'sc_cover_served'    => 'Cover served',
    'sc_swap_started'    => 'Swaps started',
    'sc_swap_received'   => 'Swaps received',
    'sc_kind'            => 'Type',
    'sc_kind_leave'      => 'Leave',
    'sc_kind_cover'      => 'Cover',
    'sc_kind_swap'       => 'Swap',
    'sc_date'            => 'Date',
    'sc_who'             => 'Person',
    'sc_counterpart'     => 'Counterpart',
    'sc_amount'          => 'Hours / days',
    'sc_status'          => 'Status',
    'sc_reviewer'        => 'Reviewed by',
    'sc_status_pending'  => 'Pending',
    'sc_status_approved' => 'Approved',
    'sc_status_rejected' => 'Rejected',
    'sc_status_cancelled' => 'Cancelled',
    // ⚠ Full-day leave counts in days, partial leave in hours — never converted between the two
    'sc_unit_day'        => ':value d',
    'sc_unit_hour'       => ':value h',
    'sc_empty'           => 'No leave or shift changes in this period',

    // Highlights strip. ⚠ The first three count approved only; "Pending" counts all three change types
    'sc_kpi_leave'   => 'Leave (approved)',
    'sc_kpi_cover'   => 'Covers (approved)',
    'sc_kpi_swap'    => 'Swaps (approved)',
    'sc_kpi_pending' => 'Pending review',

    // Period: pick your own range, with shortcut buttons underneath
    'date_from' => 'From',
    'date_to'   => 'To',
    'search'    => 'Search',

    // Sits at the right end of the filter bar (2026-12-22) — it describes the filter, not the table
    'range_label' => 'Showing',

    // Highlights strip (2026-12-22). ⚠ Totals come from the backend; never sum the rows in JS
    'kpi_people' => 'People',

    // Attendance report
    'att_user'      => 'Staff',
    'att_days'      => 'Days worked',
    'att_normal'    => 'Normal',
    'att_late'      => 'Late',
    'att_early'     => 'Left early',
    'att_absent'    => 'Absent',
    'att_amend'     => 'Amendments',
    'att_leave'     => 'Leave',
    'leave_annual'       => 'Annual',
    'leave_sick'         => 'Sick',
    'leave_personal'     => 'Personal',
    'leave_unclassified' => 'Unclassified',
    'att_overtime'  => 'Overtime',
    'att_detail_hint' => 'Click a row to see that person\'s attendance detail.',
    // Title of the panel the table sits in (2026-12-22: every table is its own panel now)
    'att_table_title' => 'By person',

    /*
     * Overdue reminders
     *
     * ⚠ The prose summary (`remind_summary`) and its two trailing sentences were
     * replaced by the highlights strip on 2026-12-22; all three keys were removed.
     */

    // The ones nobody has dealt with — flags the row
    'remind_pending_badge'   => 'Still open',
    // Highlights strip. ⚠ "Still open" turns red only when > 0; grey at zero
    'remind_kpi_tickets'   => 'Tickets reminded',
    'remind_kpi_times'     => 'Reminders sent',
    'remind_kpi_escalated' => 'Chased > :n times',
    'remind_kpi_pending'   => 'Still open',

    'remind_by_ticket' => 'By ticket',
    'remind_by_user'   => 'By person',
    'remind_question'  => 'Question',
    'remind_group'     => 'Customer group',
    'remind_times'     => 'Reminders',
    'remind_status'    => 'Status',
    'remind_user'      => 'Staff',
    'remind_tickets'   => 'Tickets',
    'remind_no_target' => '(nobody was tagged)',

    /*
     * "Mark as handled" — the only way out of the red badge on this report.
     *
     * ⚠ The confirmation must say it does **not** reply to the customer:
     * it only closes the ticket, and people assume the system answers for them.
     */
    'remind_action'       => 'Action',
    'remind_mark_handled' => 'Mark as handled',
    'remind_confirm_mark' => 'Mark this question as "handled by support"? Reminders stop and the support group is notified. This does not reply to the customer, nor add the question to the library.',
    'confirm_ok'          => 'Confirm',
    'confirm_cancel'      => 'Cancel',
    'remind_manager_note' => 'Supervisors and above are left out of the per-person list — they only get tagged from the third reminder onward, and were never the ones meant to answer.',

    'empty'      => 'No data for this period',
    'unit_min'   => ':n min',
    'unit_hour'  => ':n h',
    'unit_day'   => ':n d',
    'unit_times' => ':n',
    // Covers / swaps are counted as cases, not head-counts
    'unit_case'  => ':n',

    'msg' => [
        'load_failed'     => 'Failed to load, please try again',
        'date_invalid'    => 'Invalid date format',
        'range_required'  => 'Please pick a start and end date',
        'range_reversed'  => 'End date cannot be earlier than the start date',
        'range_too_long'  => 'At most :days days per query — please shorten the range',

        // Mark as handled
        'ticket_handled'  => 'Marked as handled — this question will not be reminded again',
        'ticket_missing'  => 'This support ticket no longer exists; it may have been deleted',
        'ticket_done'     => 'Someone just handled this ticket — search again to see its current status',
        'handle_failed'   => 'Could not mark it as handled, please try again later',
    ],
];
