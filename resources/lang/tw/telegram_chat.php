<?php

return [
    'nav_label'          => 'Telegram 客服',

    // sidebar 那顆數字的語音標籤（讀螢幕軟體唸得出它是什麼）
    'unread_aria'        => '有未讀訊息的對話數',
    'inbox' => [
        'all' => '全部',
        'unread' => '未讀',
        'read' => '目前沒有未讀對話',
        'manual' => '人工回覆',
        'confirm_delete' => '確定刪除此對話的所有紀錄？新訊息仍會繼續接收。',
        'delete_failed' => '刪除失敗',
        'delete' => '刪除對話紀錄',
        'back' => '返回對話列表',
        'empty' => '選擇對話，開始回覆',
        'today' => '今天',
        'yesterday' => '昨天',
    ],
    'documents' => [
        'title' => '文件區',
        'to' => '傳送至',
        'shared' => '共用文件',
        'personal' => '個人文件',
        'search' => '搜尋檔名、資料夾或副檔名',
        'folders' => '資料夾',
        'files' => '檔案',
        'children' => '子資料夾',
        'results' => '搜尋結果',
        'loading' => '載入中…',
        'empty' => '此資料夾是空的',
        'missing' => '找不到符合的資料夾或檔案',
        'clear' => '清除搜尋',
        'error' => '無法載入文件',
        'retry' => '重新載入',
        'close' => '關閉',
        'changed' => '對話已變更，請重新開啟文件區。',
    ],
    'subtitle'           => '即時對話管理',
    'group_list'         => '對話列表',
    'no_groups'          => '目前沒有對話群組',
    /*
     * 對話搜尋（需求方 2026-12-09）。
     *
     * ⚠ 需求方指定搜的是**對話名稱**，不是訊息內容 —— placeholder 要寫明，
     * 不然打了訊息裡的字卻搜不到，會被當成壞掉。
     */
    'group_search'       => '搜尋對話名稱',
    'group_search_clear' => '清除搜尋',
    'group_search_empty' => '找不到符合的對話',
    'no_messages'        => '尚無訊息',
    // 往上捲時浮出來的那顆圓鈕（需求方 2026-12-04）
    'to_bottom'          => '回到最新訊息',
    'input_placeholder'  => '輸入回覆訊息...',
    'input_placeholder_wide' => '輸入回覆訊息...（可直接貼上截圖）',
    'btn_send'           => '發送',
    'btn_emoji'          => '表情',
    // emoji_cat_* 由 emoji.js 以 'emoji_cat_' + key 動態組出來，grep 不到字面，勿當成未使用刪除
    'emoji_cat_face'     => '表情',
    'emoji_cat_gesture'  => '手勢',
    'emoji_cat_object'   => '物件',
    'emoji_cat_other'    => '其他',
    'btn_attachment'     => '檔案',
    'btn_cancel'         => '取消',
    'send_file_title'    => '傳送檔案',
    'send_image_title'   => '傳送圖片',
    'send_file_caption'  => '說明文字（選填）',
    'btn_add_more'       => '新增',
    'btn_save'           => '儲存',

    /*
     * 改掉／撤回已經送出去的訊息（需求方 2026-11-25）。
     *
     * ⚠ 兩段提示文字要講清楚後果，不要只寫「確定嗎」——
     * 編輯客人那邊會留下「已編輯」的痕跡，撤回則是整則消失、拿不回來，
     * 客服要先知道自己按下去會發生什麼事。
     */
    // 長按／右鍵選單裡展開完整 emoji 的那顆箭頭
    'more_emoji'         => '更多表情',
    'action_edit_sent'   => '編輯訊息',
    'edit_hint'          => '改完客人那邊會顯示「已編輯」，所以不適合用來掩蓋說錯的話；說錯請撤回再重發一則。',
    'action_recall_sent' => '撤回訊息',
    'recall_confirm'     => '確定要把這一則從客人的對話裡收回嗎？',
    'recall_hint'        => '客人那邊會整則消失、而且收不回來；後台仍然留著紀錄，主管查得到。',
    // ⚠ 這是氣泡上的**標籤**（跟 ignore_badge 同一類），不要放進 `msg` ——
    //    放進去前端就得寫 `i18n.msg.recalled_badge`，第一版就是這樣漏掉的
    'recalled_badge'     => '已撤回',
    'recalled_badge_by'  => '已由 :name 撤回',

    /*
     * 打 `@` 叫人。
     *
     * ⚠ 「（用名字叫）」是給**沒有 Telegram 帳號**的人看的 —— 那種人要用
     * user id 做成連結才叫得到，客服會好奇為什麼他沒有 @xxx。
     */
    'mention_no_username' => '（用名字叫）',
    'mention_staff'       => '我們',
    'mention_unknown'     => '（不明成員）',
    'btn_edit_image'     => '編輯圖片',
    'edit_image_hint'    => '點圖片可以裁切、塗鴉、遮住不該給客人看的部分',

    /*
     * 傳圖前的編輯器。
     *
     * ⚠ `editor_*` 由 image-editor.js 以字串組出 key（工具列是迴圈產生的），
     * grep 不到字面，**不要當成沒用到刪掉**。
     */
    'editor_title'       => '編輯圖片',
    'editor_crop'        => '裁切',
    'editor_rotate'      => '旋轉',
    'editor_pen'         => '畫筆',
    'editor_arrow'       => '箭頭',
    'editor_rect'        => '方框',
    'editor_text'        => '文字',
    'editor_mosaic'      => '馬賽克',
    // ⚠ 填的是目前選的顏色，不是固定黑色 —— 所以不叫「塗黑」
    'editor_blackout'    => '遮色塊',
    'editor_undo'        => '復原',
    'editor_reset'       => '重設',
    'editor_done'        => '完成',
    'editor_crop_apply'  => '套用裁切',
    'editor_crop_cancel' => '取消裁切',
    'editor_text_placeholder' => '輸入文字後按 Enter',
    'editor_width'       => '粗細',
    // 裁切與旋轉會把目前的標註固定下來，之後復原不回去 —— 這句要先講
    'editor_flatten_hint' => '裁切或旋轉之後，前面畫的東西就固定了，無法再復原',
    'btn_file'           => '文件',
    'btn_remove_image'   => '移除',
    'drop_hint'          => '放開以加入附件',
    'download_file'      => '下載檔案',
    /*
     * ⚠ 兩個版本都要留著：客人自己在 Telegram 改自己那句話時，
     * 我們只知道「被改過」、不知道是誰（那是他家的帳號），
     * 這時只能用沒有名字的那一版。
     */
    'message_edited'     => '已編輯',
    'message_edited_by'  => '已由 :name 編輯',
    'action_quote'       => '引用回覆',
    'action_cancel_quote' => '取消引用',
    'media_photo'        => '[圖片]',
    'media_sticker'      => '[貼圖]',
    'media_video'        => '[影片]',
    'media_audio'        => '[語音訊息]',
    'btn_quick_reply'    => '快速回覆',
    'qr_search'          => '搜尋問題...',
    'qr_back'            => '返回',
    'qr_fill'            => '填入輸入框',
    'qr_send'            => '直接送出',
    'qr_empty'           => '找不到符合的問題',
    'qr_select_category' => '請選擇問題類型',
    'btn_assign'         => '指派',
    'assigned_to'        => '值班客服',
    'unassigned'         => '未指派',
    'select_group'       => '請選擇左側對話',

    'auto_reply'             => '自動回覆',
    'auto_reply_placeholder' => '自動回覆中，取消勾選才能人工輸入',
    'auto_reply_unavailable' => '尚未設定 Claude，請先到「AI 引擎」完成設定',
    'badge_auto'             => '自動',
    'auto_reply_running'     => 'AI 正在查詢題庫並回覆客人…',

    /*
     * 取消勾選自動回覆時問一句的 modal。
     *
     * ⚠ `off_temporary_hint` 一定要寫成「對話靜置」而不是「N 分鐘後」：
     * 客人還在聊的時候兩者行為完全不同，而填數字的人預設會理解成固定延遲。
     */
    'off_title'             => '要轉成人工回覆嗎？',
    'off_temporary'         => '暫時轉人工',
    'off_temporary_hint'    => '對話靜置 :minutes 分鐘後，系統會自動把自動回覆勾回來（客人還在聊就會繼續等，不會中途把 AI 放回來）',
    'off_permanent'         => '永久關閉',
    'off_permanent_hint'    => '這個對話之後一直由人工回覆，系統不會自動勾回來',
    'off_minutes_label'     => '靜置多久後恢復',
    'off_minutes_unit'      => '分鐘',
    'off_minutes_range'     => '可填 :min ～ :max 分鐘',
    'off_confirm'           => '確定關閉',
    'off_cancel'            => '取消',

    /*
     * 對話清單的狀態字。
     *
     * ⚠ 只有「會自動勾回來」的才顯示 —— 永久關閉沒有恢復時間，
     * 未勾的勾選框本身就說明它是人工，再寫一行只是重複。
     */
    'resume_pending'        => '人工中 · 約 :minutes 分後恢復',
    'resume_pending_soon'   => '人工中 · 即將恢復',

    // 不自動回覆的成員
    'ignore_title'          => '不自動回覆的成員',
    'ignore_btn'            => '設定不自動回覆的成員',
    'ignore_section_ignored' => '已忽略',
    'ignore_section_recent'  => '這個對話發言過的人（近 :days 天）',
    'ignore_section_manual'  => '手動加入（清單裡找不到人時用）',
    'ignore_search'         => '搜尋名字或 username',
    'ignore_username'       => '@username',
    'ignore_note'           => '備註（選填）',
    'ignore_action_add'     => '加入',
    'ignore_action_ignore'  => '忽略',
    'ignore_action_restore' => '恢復',
    'ignore_badge_manual'   => '手動',
    'ignore_badge'          => '不自動回覆',
    'ignore_empty_ignored'  => '目前沒有設定任何人',
    'ignore_empty_recent'   => '這個對話還沒有人發言',
    'ignore_empty_search'   => '找不到符合的人',
    'ignore_set_by'         => ':name 於 :time 設定',
    'ignore_deleted_user'   => '已離職人員',
    'ignore_manual_hint'    => '對方沒設 username 的話這裡填不了，請等他發言後從上面的清單挑',
    'ignore_wrong_hint'     => 'username 填錯不會有任何錯誤訊息，只是不會生效。可以看訊息上有沒有出現「不自動回覆」標籤來確認',
    'ignore_hint'           => '名單裡的人發言時，訊息照常收、照常通知，只是系統不會自動回覆，需要人工處理',

    // 後台帳號預設不自動回覆，可在這個對話個別打開
    'staff_section'         => '內部人員（預設都不自動回覆）',
    'staff_hint'            => '名單跟著帳號管理走，不在這裡增減。打勾＝不自動回覆（預設），取消打勾＝這個對話會自動回覆他。狀態為「正常」的帳號才算，鎖定與停用的不在名單內',
    'staff_permanent_hint'  => '系統已記下這個人的 Telegram 身分，他改掉 username 也認得',
    'staff_empty'           => '目前沒有帳號填寫 Telegram 帳號',
    'staff_missing'         => '這 :count 個帳號還沒填 Telegram 帳號，他們發言不會被屏蔽：:names',
    'staff_missing_action'  => '請到帳號管理補上',
    'staff_allowed_by'      => ':name 於 :time 打開',
    'staff_allowed_label'   => '這個對話會自動回覆他',

    'msg' => [
        'required'         => '此欄位為必填',
        'group_not_found'  => '群組不存在',
        'content_too_long' => '訊息內容過長',
        // 一次要撈太多則（正常操作碰不到，是擋網址被亂改）
        'per_page_too_large' => '一次要求的訊息數量過多',
        'reply_failed'     => '回覆發送失敗',

        /*
         * 改掉／撤回已送出的訊息（需求方 2026-11-25）。
         *
         * ⚠ 失敗原因要分開講，因為下一步完全不同：
         * 超過時限 → 改用撤回或補一則；訊息不見了 → 沒事可做；
         * 其他 → 附上 Telegram 的原文讓人回報。
         */
        'edit_not_allowed'     => '這一則現在改不動了（純文字、12 小時內才可以改；圖片只能撤回）',
        'edit_not_owner'       => '這是其他客服送出的訊息，您沒有權限改動',
        'edit_content_required' => '內容不能是空的；要整則收回請改用「撤回」',
        'edit_content_max'     => '內容太長（Telegram 上限 4096 字）',
        'edit_too_old'         => 'Telegram 不讓改這麼舊的訊息了，請改用「撤回」再重發一則',
        'edit_gone'            => '那一則訊息在 Telegram 上已經不存在了（可能已經被刪掉）',
        'edit_failed'          => '改不動這一則訊息',
        'edit_failed_reason'   => '改不動這一則訊息：:reason',
        'edit_done'            => '已經改好了，客人那邊會顯示「已編輯」',

        'recall_not_allowed'   => '這一則現在撤不回了（只有我方送出、48 小時內可以撤）',
        'recall_failed'        => '撤回失敗',
        'recall_done'          => '已經撤回，客人那邊看不到這一則了',
        'reply_success'    => '回覆已發送',
        // 題庫答案送出時，文字與圖都被清空（2026-12-03）
        'quick_reply_empty' => '沒有要送出的內容（文字與圖片至少要有一個）',
        'assign_failed'    => '指派失敗',
        'assign_success'   => '指派成功',
        'reaction_failed'  => '表情回應發送失敗',

        // 點引用跳到原訊息（2026-12-03）
        'quote_loading'    => '正在往前找那一則…',
        'quote_not_found'  => '找不到那一則訊息（可能太舊，或是已經被刪掉了）',
        'image_too_large'  => '圖片超過 5MB，無法傳送',
        'edited_too_large' => '編輯後的圖片太大，請先裁切一部分再試',
        'mention_keyword_too_long' => '搜尋的字太長了',
        'editor_failed'    => '圖片編輯器開啟失敗',
        'image_invalid'    => '只能貼上圖片',
        'file_sending'     => '傳送中',
        'qr_load_failed'   => '快速回覆選單載入失敗',
        'image_send_failed' => '圖片傳送失敗',
        'file_required'     => '請選擇檔案',

        /*
         * 從文件區挑既有檔案轉傳（2026-12-21 補語系，原本是寫死中文）。
         *
         * ⚠ 大檔案可能要等到 2 分鐘才會有結果（見 config/telegram.php 的
         * upload_timeout），所以失敗訊息要請對方「稍候再試」而不是直接說失敗，
         * 不然客服會在還沒傳完的時候一直重按。
         */
        'document_not_found'   => '這個檔案已經不在文件區了，請重新選擇',
        'document_sent'        => '檔案已送出',
        'document_send_failed' => '檔案這次沒有送出去，請稍候再試一次',
        'file_too_large'    => '檔案不可超過 :value MB',
        'file_type_blocked' => '不支援此檔案類型',
        'file_send_failed'  => '檔案傳送失敗',
        'auto_reply_unavailable' => '尚未設定 Claude，無法開啟自動回覆',
        'auto_reply_failed'      => '自動回覆開關切換失敗',
        'off_mode_invalid'       => '關閉方式不正確',
        'quiet_minutes_required' => '請填寫靜置多久後恢復自動回覆',
        'quiet_minutes_range'    => '靜置時間請填 :min ～ :max 分鐘',
        'member_not_found'       => '找不到這位成員',
        'member_already_ignored' => '這個 username 已經在名單裡了',
        'username_required'      => '請輸入 username',
        'username_invalid'       => 'username 格式不正確（英數與底線，5～32 字元）',
        'note_too_long'          => '備註過長',
        'ignore_added'           => '已設為不自動回覆',
        'ignore_restored'        => '已恢復自動回覆',
        'staff_not_found'        => '找不到這個帳號',
        'staff_allowed'         => '已打開，這個對話會自動回覆他',
        'staff_blocked'         => '已收回，這個對話不會自動回覆他',
        'ignore_failed'          => '設定失敗',
        'ignore_load_failed'     => '名單載入失敗',
    ],
];
