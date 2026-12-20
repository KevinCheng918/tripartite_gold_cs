<?php

return [
    'btn_preview' => 'Preview',
    'btn_close' => 'Close',
    'nav_label'  => 'Memos',
    'page_title' => 'Memos',
    'subtitle'   => 'Personal work notes with optional reminders',

    'tab_mine' => 'My memos',
    'tab_all'  => 'All memos',

    // ⚠ Must state that recipients cannot see the memo itself (decided 2026-12-15)
    'all_hint'  => "Everyone's memos, read-only — only the author can edit their own.",
    'mine_hint' => 'People you pick only receive the reminder as a direct message; they cannot see this page.',

    'btn_add'    => 'New memo',
    'btn_edit'   => 'Edit',
    'btn_delete' => 'Delete',
    'btn_save'   => 'Save',
    'btn_cancel' => 'Cancel',

    'field_title'     => 'Title',
    'field_content'   => 'Content',
    'field_images'    => 'Images',
    'field_owner'     => 'Author',
    'field_updated'   => 'Last edited',
    'field_remind'    => 'Reminder',
    'field_recipient' => 'Remind',

    'title_ph'   => 'e.g. Before every handover',
    'content_ph' => 'Write the details…',

    'all_types'     => 'All',
    'remind_none'   => 'No reminder',
    'remind_once'   => 'Once',
    'remind_repeat' => 'Recurring',

    'remind_at'       => 'Remind at',
    'remind_time'     => 'Time of day',
    'remind_weekdays' => 'Days',
    'weekday_every'   => 'Every day',
    'repeat_mode'    => 'Repeats',
    'repeat_daily'   => 'Daily',
    'repeat_weekly'  => 'Weekly',
    'repeat_monthly' => 'Monthly',
    'monthday_hint'  => 'If you pick 29–31, months without that day are reminded on their last day instead.',
    'weekday_1' => 'Mon', 'weekday_2' => 'Tue', 'weekday_3' => 'Wed',
    'weekday_4' => 'Thu', 'weekday_5' => 'Fri', 'weekday_6' => 'Sat', 'weekday_7' => 'Sun',

    // ⚠ Having a Telegram username is NOT the same as being reachable by DM
    'recipient_hint'     => 'Only colleagues who can receive bot direct messages are listed. Anyone who has never messaged the bot cannot be reached — ask them to message it once first.',
    'recipient_unbound'  => ' (not linked — cannot receive)',
    'recipient_disabled' => ' (disabled — will be skipped)',
    'owner_disabled'     => 'Author is disabled; reminders have stopped',

    'search_ph'    => 'Search title or content',
    'search_clear' => 'Clear search',
    'filter_user'  => 'Filter by author',
    'filter_all'   => 'Everyone',

    'empty'        => 'No memos yet',
    'empty_search' => 'No memo matches that',
    'delete_confirm' => 'Delete ":title"? Its reminders stop as well.',

    'msg' => [
        'saved'   => 'Memo saved',
        'deleted' => 'Memo deleted',
        'save_failed' => 'Could not save, please try again',
        'not_owner'   => 'This memo is not yours — only its author can change it',
        'no_permission' => 'You do not have permission to view everyone\'s memos',

        'title_required'   => 'Please enter a title',
        'title_too_long'   => 'Title cannot exceed :value characters',
        'content_too_long' => 'Content cannot exceed :value characters',
        'remind_type_required' => 'Please choose a reminder type',
        'remind_at_required'   => 'Please pick the date and time',
        'remind_at_past'       => 'The reminder time must be in the future',
        'remind_time_required' => 'Please pick the time of day',
        'remind_time_invalid'  => 'That time format is not valid',
        'recipient_required'   => 'Pick at least one person to remind',
        'too_many_images'  => 'At most :value images',
        'image_invalid'    => 'Images only',
        'image_too_large'  => 'Each image must be under :value MB',
        'repeat_mode_required' => 'Please choose how often it repeats',
        'weekday_required'     => 'Pick at least one weekday',
        'monthday_required'    => 'Pick at least one day of the month',
    ],
];
