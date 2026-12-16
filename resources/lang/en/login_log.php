<?php

return [
    /*
     * ⚠ nav_label = one account's log (the Modal on each row in Personnel);
     *   my_nav_label = your own records in the profile menu.
     * ⚠⚠ The site-wide login-log page was removed on 2026-12-16 (its view never
     *   existed), so there is no "all accounts" view — every label in this file
     *   belongs to one of those two Modals.
     * ⚠ Six keys only that page used were dropped (page_title, field_account,
     *   field_start_date, field_end_date, filter_*).
     */
    'nav_label'    => 'Login Log',
    'my_nav_label' => 'My Login Log',

    'subtitle'          => 'View login and failed login records for all accounts',
    'field_ip'          => 'IP Address',
    'field_is_success'  => 'Result',
    'field_device'      => 'Device',
    'field_fail_reason' => 'Fail Reason',
    'field_created_at'  => 'Login Time',

    'status_success' => 'Success',
    'status_failed'  => 'Failed',

    'field_os'      => 'OS',
    'field_browser' => 'Browser',

    // ⚠ Shared by the login-log table and the Telegram login notice, produced only by UserAgentPresenter
    'device_desktop' => 'Desktop',
    'device_mobile'  => 'Mobile',
    'device_tablet'  => 'Tablet',
];
