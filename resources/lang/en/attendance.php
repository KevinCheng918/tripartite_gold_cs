<?php

return [
    'nav_label'          => 'Attendance',
    'page_title'         => 'Attendance',
    'subtitle'           => 'Clock in/out & attendance records',

    'not_clocked'        => 'Not clocked in',
    'clocked_in'         => 'Clocked in',
    'clocked_out'        => 'Clocked out',
    'current_status'     => 'Current Status',
    'btn_clock_in'       => 'Clock In',
    'btn_clock_out'      => 'Clock Out',

    'status_incomplete'  => 'Incomplete',
    'status_normal'      => 'Normal',
    'status_late'        => 'Late',
    'status_early_leave' => 'Early Leave',
    'status_late_early'  => 'Late + Early',
    'status_absent'      => 'Absent',
    'status_on_leave'    => 'On Leave',
    'status_day_off'     => 'Day Off',
    'status_no_shift'    => 'No Shift',
    'status_no_record'   => 'No Clock Record',

    'field_date'         => 'Date',
    'field_clock_in'     => 'Clock In',
    'field_clock_out'    => 'Clock Out',
    'field_late'         => 'Late',
    'field_early_leave'  => 'Early Leave',
    'field_overtime'     => 'Overtime',

    /*
     * The time-off column.
     *
     * ⚠ Not the same thing as `field_early_leave` — both read "leave" in English,
     * but that one means "left before the shift ended", this one means approved time off.
     */
    'field_leave'        => 'Time off',
    'leave_full_day'     => 'Full day',
    'field_shift'        => 'Shift',
    'field_early_clock_in' => 'Early In',
    'field_late_clock_out' => 'Late Out',
    'field_status'       => 'Status',
    'field_ip'           => 'IP',
    'field_device'       => 'Device',
    'unit_minutes'       => 'min',

    'field_user'         => 'Staff',
    'field_total_days'   => 'Total Days',
    'field_normal_days'  => 'Normal Days',
    'field_late_count'   => 'Late Count',
    'field_late_total'   => 'Late Total (min)',
    'field_early_count'  => 'Early Count',
    'field_early_total'  => 'Early Total (min)',
    'field_absent_count' => 'Absent Count',
    'field_overtime_total' => 'Overtime Total (min)',
    'tab_my_records'     => 'My Records',

    'detail_title'       => 'Attendance Detail',
    'detail_subtitle'    => 'Daily attendance records',
    'back_to_report'     => 'Back to Report',
    'this_month'         => 'This Month',
    'last_month'         => 'Last Month',

    'msg' => [
        'already_clocked_in'  => 'Already clocked in today',
        'not_clocked_in'      => 'Not clocked in yet',
        'already_clocked_out' => 'Already clocked out today',
        'clock_in_success'    => 'Clocked in successfully',
        'clock_out_success'   => 'Clocked out successfully',
        'clock_in_failed'     => 'Failed to clock in',
        'clock_out_failed'    => 'Failed to clock out',
        'amend_date_future'     => 'Cannot amend a future date',
        'amend_reason_required' => 'Please explain why the punch was missed',
        'amend_reason_max'      => 'Reason must not exceed :value characters',
        'previous_not_clocked_out' => 'Previous shift not clocked out yet. Please clock out first.',
        'confirm'             => 'Confirm',
        'cancel'              => 'Cancel',
        'clock_time'          => 'Clock Time',
        'confirm_hint'        => 'This action cannot be undone. Please verify the information.',
    ],

    'tab_amend'          => 'Clock Amendment',

    // "Summary report" tab (moved here from the Reports page on 2026-12-16)
    'tab_report'         => 'Summary Report',

    // Buttons in the clock-in confirmation modal (hardcoded in the blade before 2026-12-16)
    'action_cancel'      => 'Cancel',
    'action_confirm'     => 'Confirm',
    'amend_title'        => 'Request Amendment',
    'amend_type_in'      => 'Clock In',
    'amend_type_out'     => 'Clock Out',
    'amend_field_date'   => 'Date',
    'amend_date_hint'          => 'Pick the day you actually clocked in or out — not the day the shift is listed under.',
    'amend_date_example_title' => 'Example: night shift 16:00–00:00, the Oct 1 shift',
    'amend_date_example_in'    => 'Clock-in  → Oct 1, 16:00',
    'amend_date_example_out'   => 'Clock-out → Oct 2, 00:00 (after midnight — it still counts toward the Oct 1 shift)',

    'amend_reason_placeholder' => 'Explain why the punch was missed',
    'amend_month_hint'         => 'Requests this month: :in clock-in, :out clock-out',
    'amend_field_type'   => 'Type',
    'amend_field_time'   => 'Time',
    'amend_field_reason' => 'Reason',
    'amend_field_status' => 'Status',
    'amend_status_pending'  => 'Pending',
    'amend_status_approved' => 'Approved',
    'amend_status_rejected' => 'Rejected',
    'amend_submitted'       => 'Amendment request submitted',
    'amend_approved'        => 'Amendment approved',
    'amend_rejected'        => 'Amendment rejected',
    'amend_duplicate'       => 'A pending amendment already exists',
    'amend_already_reviewed' => 'Already reviewed',
    'amend_my_records'      => 'My Amendments',
];
