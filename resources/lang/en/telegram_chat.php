<?php

return [
    'nav_label'          => 'Telegram CS',

    // Screen-reader label for the sidebar count
    'unread_aria'        => 'Conversations with unread messages',
    'inbox' => [
        'all' => 'All',
        'unread' => 'Unread',
        'read' => 'No unread chats',
        'manual' => 'Manual replies',
        'confirm_delete' => 'Delete all messages in this chat? New messages will still arrive.',
        'delete_failed' => 'Unable to delete chat history.',
        'delete' => 'Delete chat history',
        'back' => 'Back to conversations',
        'empty' => 'Select a conversation to reply',
        'today' => 'Today',
        'yesterday' => 'Yesterday',
    ],
    'documents' => [
        'title' => 'Documents',
        'to' => 'Send to',
        'shared' => 'Shared',
        'personal' => 'Personal',
        'search' => 'Search files, folders or extensions',
        'folders' => 'Folders',
        'files' => 'Files',
        'children' => 'Subfolders',
        'results' => 'Search results',
        'loading' => 'Loading…',
        'empty' => 'This folder is empty',
        'missing' => 'No matching folders or files',
        'clear' => 'Clear search',
        'error' => 'Could not load documents',
        'retry' => 'Retry',
        'close' => 'Close',
        'changed' => 'The conversation changed. Reopen Documents to send a file.',
    ],
    'subtitle'           => 'Real-time conversation management',
    'group_list'         => 'Conversations',
    'no_groups'          => 'No conversations yet',
    'group_search'       => 'Search by name',
    'group_search_clear' => 'Clear search',
    'group_search_empty' => 'No conversation matches that',
    'no_messages'        => 'No messages',
    // The floating button that appears once you scroll up (2026-12-04)
    'to_bottom'          => 'Back to latest',
    'input_placeholder'  => 'Type a reply...',
    'input_placeholder_wide' => 'Type a reply... (you can paste screenshots)',
    'btn_send'           => 'Send',
    'btn_emoji'          => 'Emoji',
    'emoji_cat_face'     => 'Faces',
    'emoji_cat_gesture'  => 'Gestures',
    'emoji_cat_object'   => 'Objects',
    'emoji_cat_other'    => 'Other',
    'btn_attachment'     => 'File',
    'btn_cancel'         => 'Cancel',
    'send_file_title'    => 'Send file',
    'send_image_title'   => 'Send photo',
    'send_file_caption'  => 'Caption (optional)',
    'btn_add_more'       => 'Add',
    'btn_save'           => 'Save',

    /*
     * Editing / recalling a message we already sent (2026-11-25).
     *
     * ⚠ Both hints must spell out the consequence, not just ask "are you
     * sure" — an edit leaves an "edited" mark on the customer's side, while a
     * recall removes the message for good. The agent should know which one
     * they are about to do.
     */
    // The chevron that expands the full emoji grid in the long-press menu
    'more_emoji'         => 'More emoji',
    'action_edit_sent'   => 'Edit message',
    'edit_hint'          => 'The customer will see an "edited" mark, so this is not a way to hide something you said by mistake — recall it and send a new one instead.',
    'action_recall_sent' => 'Recall message',
    'recall_confirm'     => 'Recall this message from the customer\'s chat?',
    'recall_hint'        => 'It disappears from their side for good; the record stays here and remains visible to managers.',
    // ⚠ This is a bubble **label** (same family as ignore_badge) — keep it out
    //    of `msg`, or the frontend has to say `i18n.msg.recalled_badge`, which
    //    is exactly what the first pass got wrong.
    'recalled_badge'     => 'Recalled',
    'recalled_badge_by'  => 'Recalled by :name',

    /*
     * Typing `@` to mention someone.
     *
     * ⚠ "(by name)" marks people **without a Telegram username** — they can
     * only be reached through a user-id link, and the agent will wonder why
     * that row has no @handle.
     */
    'mention_no_username' => '(by name)',
    'mention_staff'       => 'us',
    'mention_unknown'     => '(unknown member)',
    'btn_edit_image'     => 'Edit photo',
    'edit_image_hint'    => 'Tap the photo to crop, draw, or hide anything the customer should not see',

    /*
     * The editor shown before sending a photo.
     *
     * ⚠ `editor_*` keys are built as strings in image-editor.js (the toolbar is
     * generated in a loop), so they never appear literally — **do not delete
     * them as unused**.
     */
    'editor_title'       => 'Edit photo',
    'editor_crop'        => 'Crop',
    'editor_rotate'      => 'Rotate',
    'editor_pen'         => 'Pen',
    'editor_arrow'       => 'Arrow',
    'editor_rect'        => 'Box',
    'editor_text'        => 'Text',
    'editor_mosaic'      => 'Blur',
    // ⚠ Fills with the currently selected colour, not always black
    'editor_blackout'    => 'Cover',
    'editor_undo'        => 'Undo',
    'editor_reset'       => 'Reset',
    'editor_done'        => 'Done',
    'editor_crop_apply'  => 'Apply crop',
    'editor_crop_cancel' => 'Cancel crop',
    'editor_text_placeholder' => 'Type, then press Enter',
    'editor_width'       => 'Size',
    'editor_flatten_hint' => 'Cropping or rotating locks in what you have drawn so far — it cannot be undone afterwards',
    'btn_file'           => 'Files',
    'btn_remove_image'   => 'Remove',
    'drop_hint'          => 'Drop to attach',
    'download_file'      => 'Download file',
    /*
     * ⚠ Keep both: when the customer edits their own message in Telegram we
     * only learn that it changed, never who changed it (it is their account),
     * so that case can only use the nameless version.
     */
    'message_edited'     => 'edited',
    'message_edited_by'  => 'edited by :name',
    'action_quote'       => 'Reply with quote',
    'action_cancel_quote' => 'Cancel quote',
    'media_photo'        => '[Photo]',
    'media_sticker'      => '[Sticker]',
    'media_video'        => '[Video]',
    'media_audio'        => '[Voice]',
    'btn_quick_reply'    => 'Quick reply',
    'qr_search'          => 'Search questions...',
    'qr_back'            => 'Back',
    'qr_fill'            => 'Fill input',
    'qr_send'            => 'Send now',
    'qr_empty'           => 'No matching question',
    'qr_select_category' => 'Select a category',
    'btn_assign'         => 'Assign',
    'assigned_to'        => 'On Duty',
    'unassigned'         => 'Unassigned',
    'select_group'       => 'Select a conversation',

    'auto_reply'             => 'Auto reply',
    'auto_reply_placeholder' => 'Auto reply is on. Uncheck it to type manually.',
    'auto_reply_unavailable' => 'Claude is not configured yet. Set it up in AI Engine first.',
    'badge_auto'             => 'Auto',
    'auto_reply_running'     => 'AI is searching the knowledge base and replying to the customer...',

    /*
     * The modal shown when auto reply is unchecked.
     *
     * ⚠ `off_temporary_hint` must say "idle", not "in N minutes": the two behave
     * very differently while the customer keeps talking, and whoever types the
     * number will assume a fixed delay.
     */
    'off_title'             => 'Switch to manual replies?',
    'off_temporary'         => 'Temporarily manual',
    'off_temporary_hint'    => 'Auto reply is re-enabled once the conversation stays idle for :minutes minutes (it keeps waiting while the customer is still talking, so the AI never cuts in mid-conversation)',
    'off_permanent'         => 'Turn off permanently',
    'off_permanent_hint'    => 'This conversation stays manual; the system will never re-enable it',
    'off_minutes_label'     => 'Idle time before re-enabling',
    'off_minutes_unit'      => 'minutes',
    'off_minutes_range'     => 'Between :min and :max minutes',
    'off_confirm'           => 'Turn off',
    'off_cancel'            => 'Cancel',

    /*
     * Status text in the conversation list.
     *
     * ⚠ Only shown for conversations that will be re-enabled — a permanent
     * turn-off has no resume time, and the unchecked switch already says
     * it is manual.
     */
    'resume_pending'        => 'Manual · resumes in ~:minutes min',
    'resume_pending_soon'   => 'Manual · resuming shortly',

    // Members excluded from auto-reply
    'ignore_title'          => 'Members excluded from auto-reply',
    'ignore_btn'            => 'Manage auto-reply exclusions',
    'ignore_section_ignored' => 'Excluded',
    'ignore_section_recent'  => 'People who posted in this conversation (last :days days)',
    'ignore_section_manual'  => 'Add manually (when the person is not in the list)',
    'ignore_search'         => 'Search name or username',
    'ignore_username'       => '@username',
    'ignore_note'           => 'Note (optional)',
    'ignore_action_add'     => 'Add',
    'ignore_action_ignore'  => 'Exclude',
    'ignore_action_restore' => 'Restore',
    'ignore_badge_manual'   => 'Manual',
    'ignore_badge'          => 'No auto-reply',
    'ignore_empty_ignored'  => 'Nobody is excluded yet',
    'ignore_empty_recent'   => 'Nobody has posted in this conversation yet',
    'ignore_empty_search'   => 'No matching person',
    'ignore_set_by'         => 'Set by :name on :time',
    'ignore_deleted_user'   => 'Former staff',
    'ignore_manual_hint'    => 'If the person has no username, wait until they post and pick them from the list above',
    'ignore_wrong_hint'     => 'A wrong username produces no error, it simply will not take effect. Check whether the "No auto-reply" tag appears on their messages',
    'ignore_hint'           => 'Messages from excluded members are still received and still notify you. Only the automatic reply is skipped, so they need a manual response',

    // Staff accounts are excluded by default; can be opened per conversation
    'staff_section'         => 'Internal staff (excluded by default)',
    'staff_hint'            => 'The list follows Account Management and cannot be edited here. Checked = no auto-reply (default); unchecked = this conversation will auto-reply to them. Only accounts in Normal status count — Locked and Deactivated ones are not on the list',
    'staff_permanent_hint'  => 'Their Telegram ID is on record, so they stay recognised even after changing username',
    'staff_empty'           => 'No account has a Telegram username yet',
    'staff_missing'         => ':count account(s) have no Telegram username, so they will not be excluded: :names',
    'staff_missing_action'  => 'Please fill it in under Account Management',
    'staff_allowed_by'      => 'Opened by :name on :time',
    'staff_allowed_label'   => 'This conversation will auto-reply to them',

    'msg' => [
        'required'         => 'Required',
        'group_not_found'  => 'Group not found',
        'content_too_long' => 'Message too long',
        // Asking for too many messages at once (only reachable by editing the URL)
        'per_page_too_large' => 'Too many messages requested at once',
        'reply_failed'     => 'Failed to send reply',

        // Editing / recalling a sent message. Each failure means a different next step.
        'edit_not_allowed'     => 'This message can no longer be edited (plain text only, within 12 hours; photos can only be recalled)',
        'edit_not_owner'       => 'This message was sent by another agent and you do not have permission to change it',
        'edit_content_required' => 'Content cannot be empty — use "Recall" to take the whole message back',
        'edit_content_max'     => 'Content is too long (Telegram allows 4096 characters)',
        'edit_too_old'         => 'Telegram will not let this message be edited any more. Recall it and send a new one instead.',
        'edit_gone'            => 'That message no longer exists on Telegram (it may have been deleted)',
        'edit_failed'          => 'Could not edit this message',
        'edit_failed_reason'   => 'Could not edit this message: :reason',
        'edit_done'            => 'Updated. The customer will see an "edited" marker.',

        'recall_not_allowed'   => 'This message can no longer be recalled (only our own messages, within 48 hours)',
        'recall_failed'        => 'Could not recall this message',
        'recall_done'          => 'Recalled. The customer can no longer see it.',
        'reply_success'    => 'Reply sent',
        // Nothing left to send once both text and images are cleared (2026-12-03)
        'quick_reply_empty' => 'Nothing to send (needs text or at least one image)',
        'assign_failed'    => 'Failed to assign',
        'assign_success'   => 'Assigned successfully',
        'reaction_failed'  => 'Failed to send reaction',

        // Jumping to the quoted message (2026-12-03)
        'quote_loading'    => 'Looking further back…',
        'quote_not_found'  => 'That message could not be found (too old, or deleted)',
        'image_too_large'  => 'Image exceeds 5MB and cannot be sent',
        'edited_too_large' => 'The edited image is too large — crop part of it and try again',
        'mention_keyword_too_long' => 'That search text is too long',
        'editor_failed'    => 'Could not open the image editor',
        'image_invalid'    => 'Only images can be pasted',
        'file_sending'     => 'Sending',
        'qr_load_failed'   => 'Failed to load quick replies',
        'image_send_failed' => 'Failed to send image',
        'file_required'     => 'Please select a file',

        // Forwarding an existing file from the shared-file area (lang added 2026-12-21)
        'document_not_found'   => 'That file is no longer in the shared-file area. Please pick another one.',
        'document_sent'        => 'File sent',
        'document_send_failed' => 'The file was not sent this time. Please try again in a moment.',
        'file_too_large'    => 'File must not exceed :value MB',
        'file_type_blocked' => 'This file type is not supported',
        'file_send_failed'  => 'Failed to send file',
        'auto_reply_unavailable' => 'Claude is not configured, auto reply cannot be enabled',
        'auto_reply_failed'      => 'Failed to toggle auto reply',
        'off_mode_invalid'       => 'Invalid turn-off option',
        'quiet_minutes_required' => 'Please enter the idle time before auto reply resumes',
        'quiet_minutes_range'    => 'Idle time must be between :min and :max minutes',
        'member_not_found'       => 'Member not found',
        'member_already_ignored' => 'This username is already on the list',
        'username_required'      => 'Please enter a username',
        'username_invalid'       => 'Invalid username format (letters, digits and underscore, 5-32 characters)',
        'note_too_long'          => 'Note is too long',
        'ignore_added'           => 'Excluded from auto-reply',
        'ignore_restored'        => 'Auto-reply restored',
        'staff_not_found'        => 'Account not found',
        'staff_allowed'         => 'Opened — this conversation will auto-reply to them',
        'staff_blocked'         => 'Closed — this conversation will not auto-reply to them',
        'ignore_failed'          => 'Failed to save',
        'ignore_load_failed'     => 'Failed to load the list',
    ],
];
