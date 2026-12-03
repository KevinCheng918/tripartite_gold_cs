/**
 * Telegram Chat — 訊息渲染（Architect chat-box 風格）
 */
(function () {
    var T = window.TgChat;
    if (!T) { return; }

    /**
     * 從檔案網址取出檔名（去掉查詢字串、還原編碼）
     *
     * @param {string} url
     * @returns {string}
     */
    function fileNameFromUrl(url) {
        var name = String(url).split('?')[0].split('/').pop();

        try { name = decodeURIComponent(name); } catch (err) { /* 保留原字串 */ }

        // 上傳時檔名格式是「時間戳_uniqid_原始檔名」，顯示時把前綴去掉
        return name.replace(/^\d+_[a-z0-9]+_/i, '');
    }

    /**
     * 媒體下方的小型下載連結
     *
     * @param {Object} m 訊息
     * @returns {string}
     */
    function downloadLink(m) {
        var name = m.media_name || fileNameFromUrl(m.media_url);

        return '<a href="' + m.media_url + '" target="_blank" download="' + T.escapeHtml(name || '') +
            '" class="text-muted text-decoration-none" style="font-size:0.75rem">' +
            '<i class="fas fa-download me-1"></i>' + T.escapeHtml(T.i18n.download_file) + '</a>';
    }

    /**
     * 引用預覽用的文字。純媒體訊息沒有 content，退回用類型標示
     *
     * @param {Object} m
     * @returns {string}
     */
    function quotePreview(m) {
        if (m.content) { return m.content; }
        if (m.media_type === 'document') { return m.media_name || T.i18n.download_file; }

        return T.i18n['media_' + m.media_type] || '';
    }

    /**
     * 組合單則訊息 HTML
     */
    function buildMessageHtml(m) {
        var isOutbound = m.direction === 2;
        var time = m.created_at ? m.created_at.substring(11, 16) : '';
        var initial = m.sender_name ? m.sender_name.substring(0, 1).toUpperCase() : '?';

        var mediaHtml = '';
        if (m.media_type === 'photo' && m.media_url) {
            mediaHtml = '<div class="mb-1"><img src="' + m.media_url + '" alt="photo" loading="lazy" class="tg-photo-preview" style="max-width:100%;max-height:240px;border-radius:8px;cursor:pointer;display:block;object-fit:contain"></div>';
        } else if (m.media_type === 'sticker' && m.media_url) {
            mediaHtml = '<div class="mb-1"><img src="' + m.media_url + '" alt="sticker" loading="lazy" style="max-width:120px;max-height:120px;display:block"></div>';
        } else if ((m.media_type === 'video' || m.media_type === 'audio') && m.media_url) {
            var player = m.media_type === 'video'
                ? '<video src="' + m.media_url + '" controls preload="metadata" style="max-width:100%;max-height:240px;border-radius:8px;display:block"></video>'
                : '<audio src="' + m.media_url + '" controls preload="metadata" style="max-width:100%"></audio>';
            // 播放器取代了原本的下載連結，補一個小的在下面
            // （Safari 的原生控制項沒有下載選項）
            mediaHtml = '<div class="mb-1">' + player + downloadLink(m) + '</div>';
        } else if (m.media_type === 'document' && m.media_url) {
            // media_name 是上傳當下留下的原始檔名。存檔時中文會被換成底線，
            // 從網址反推救不回來，所以優先用它；舊資料沒有這欄才退回推網址
            var docName = m.media_name || fileNameFromUrl(m.media_url);
            // 卡片一律顯示檔名，不要用 content ——
            // content 是說明文字（或只有署名），拿來當檔名會把真正的檔名蓋掉
            var docLabel = docName || T.i18n.download_file;
            mediaHtml = '<div class="mb-1"><a href="' + m.media_url + '" target="_blank" download="' + T.escapeHtml(docName || '') + '" class="d-inline-flex align-items-center gap-1 text-decoration-none" style="padding:6px 10px;border-radius:6px;background:rgba(0,0,0,0.05);font-size:0.875rem"><i class="fas fa-file-download" style="font-size:1rem"></i><span>' + T.escapeHtml(docLabel) + '</span></a></div>';
        }

        var replyHtml = '';
        if (m.reply_to_sender || m.reply_to_text) {
            /*
             * 點這塊可以跳到當初那一則（需求方 2026-12-03）。
             *
             * ⚠⚠ **只有 `reply_to_id` 有值時才做成可點。**
             * 那一欄是 2026-12-03 才加的，**在那之前送出的訊息全都是 null**
             * （還有「客人引用了我們沒收到的訊息」那種）——
             * 一律做成可點的話，舊訊息按下去只會跳「找不到」，
             * 看起來像壞掉。不可點時連游標與 hover 都不要給。
             */
            var jumpAttr = m.reply_to_id
                ? ' class="tg-quote-ref js-jump-quote" data-jump-to="' + m.reply_to_id + '"'
                : ' class="tg-quote-ref"';

            replyHtml = '<div' + jumpAttr + '>' +
                '<div class="tg-quote-ref__who">' + T.escapeHtml(m.reply_to_sender || '') + '</div>' +
                '<div class="tg-quote-ref__text">' + T.escapeHtml(m.reply_to_text || '') + '</div>' +
                '</div>';
        }

        var textHtml = m.content ? T.escapeHtml(m.content) : '';

        // 機器回的訊息要標出來，事後翻對話才分得出哪些不是人回的
        if (m.is_auto) {
            textHtml = '<span class="badge bg-secondary me-1" style="font-size:0.6875rem;vertical-align:middle">' +
                T.escapeHtml(T.i18n.badge_auto || '自動') + '</span>' + textHtml;
        }

        /*
         * 改過就標示出來，提醒現在看到的不是最初那一句。
         *
         * ⚠ **有名字就要把名字寫出來**（需求方 2026-11-25）——
         * 「某人改過我們跟客人說的話」要追得到是誰，光寫「已編輯」
         * 事後查不出責任歸屬。
         *
         * ⚠ 客人自己在 Telegram 改他自己那句話時沒有名字（那是他家的
         * 帳號），那種就只顯示「已編輯」。
         */
        if (m.is_edited) {
            var editedLabel = m.edited_by_name
                ? T.i18n.message_edited_by.replace(':name', m.edited_by_name)
                : T.i18n.message_edited;

            textHtml += '<span class="text-muted ms-1" style="font-size:0.75rem">（' +
                T.escapeHtml(editedLabel) + '）</span>';
        }

        /*
         * ⚠⚠ **撤回的訊息要留在畫面上，只是標出來。**
         *
         * 客人那邊已經看不到了，但「我們曾經送過這句話」仍然是事實 ——
         * 從畫面上抹掉的話，事後連「為什麼客人會那樣以為」都查不出來
         * （需求方 2026-11-25 的設計，後端也是同一個原則：不刪那一列）。
         */
        if (m.is_recalled) {
            // ⚠ 同編輯：撤回也要標出是誰撤的
            var recalledLabel = m.recalled_by_name
                ? T.i18n.recalled_badge_by.replace(':name', m.recalled_by_name)
                : T.i18n.recalled_badge;

            textHtml = '<span class="badge bg-secondary me-1" style="font-size:0.6875rem;vertical-align:middle">' +
                T.escapeHtml(recalledLabel) + '</span>' + textHtml;
        }

        var reactHtml = '';
        if (m.reactions && m.reactions.length > 0) {
            reactHtml += '<div class="d-flex flex-wrap gap-1 mt-1">';
            m.reactions.forEach(function (r) {
                reactHtml += '<span class="tg-react-pill">' +
                    '<span style="font-size:1.125rem">' + r.emoji + '</span>' +
                    (r.count > 1 ? '<span class="tg-react-count">' + r.count + '</span>' : '') +
                    '</span>';
            });
            reactHtml += '</div>';
        }

        // 引用鈕。沒有 telegram_message_id 就不給引用 ——
        // Telegram 端沒有可指向的訊息，送出後只有後台看得到引用，形同騙人。
        // 修正前送出的舊訊息都沒存這個 id
        var quoteBtn = (T.canReply && m.telegram_message_id)
            ? '<button class="tg-quote-btn js-quote-msg" data-id="' + m.id +
              // ⚠ 屬性值要用 escapeAttr，escapeHtml 不會處理半角引號
              '" data-sender="' + T.escapeAttr(m.sender_name || '') +
              '" data-text="' + T.escapeAttr(quotePreview(m)) +
              '" title="' + T.escapeHtml(T.i18n.action_quote) + '">' +
              '<i class="fas fa-reply"></i></button>'
            : '';

        /*
         * 改掉／撤回自己送出的那一則（需求方 2026-11-25）。
         *
         * ⚠⚠ **能不能動是後端算的**（`can_edit`／`can_recall`），
         * 前端只負責畫不畫 —— 兩邊各算一份條件，遲早會出現
         * 「看得到卻按不動」的按鈕。
         *
         * ⚠ 這裡**還要再加一層「是不是自己送的」**：後端那兩個旗標只看
         * 訊息本身（類型、時限），看不到登入者是誰。動別人的要有
         * `telegram_chat.edit_others`。
         */
        // ⚠ 欄位名是 `currentUserId`（state.js），不是 `userId`
        var mine = T.currentUserId && m.sender_user_id
            && Number(m.sender_user_id) === Number(T.currentUserId);

        /*
         * 誰動得了這一則（⚠ 要跟後端的 `canTouchSent()` 一致）：
         *
         *   自己送的      → 免權限
         *   機器人送的    → **免權限**（需求方 2026-12-03）
         *   其他客服送的  → 要 `telegram_chat.edit_others`
         *
         * ⚠ 這三條跟後端各寫一份，改一邊就會出現「看得到卻按不動」
         * 或「明明可以動卻沒有按鈕」。兩邊要一起改。
         */
        var mayTouch = mine || m.is_auto || T.canEditOthers;

        var editBtn = (mayTouch && m.can_edit)
            ? '<button class="tg-quote-btn js-edit-msg" data-id="' + m.id +
              '" title="' + T.escapeHtml(T.i18n.action_edit_sent) + '">' +
              '<i class="fas fa-pen"></i></button>'
            : '';

        var recallBtn = (mayTouch && m.can_recall)
            ? '<button class="tg-quote-btn js-recall-msg" data-id="' + m.id +
              '" title="' + T.escapeHtml(T.i18n.action_recall_sent) + '">' +
              /*
               * ⚠ 這套後台帶的是 **FontAwesome 5**，沒有 `fa-rotate-left`
               * （那是 6 才有的名字）—— 寫錯不會報錯，只會畫出一個
               * **空白方塊**，第一版就是這樣。FA5 的名字是 `fa-undo`。
               */
              '<i class="fas fa-undo"></i></button>'
            : '';

        var reactBtn = '';

        var avatarBg = isOutbound ? 'background:linear-gradient(135deg,#d4af37,#a67c00)' : 'background:#6c757d';
        var avatar = '<div class="rounded-circle text-white d-flex align-items-center justify-content-center" style="width:36px;height:36px;' + avatarBg + ';font-size:0.8rem;font-weight:700">' + initial + '</div>';

        var date = m.created_at ? m.created_at.substring(5, 10) : '';
        var timeLabel = date + ' ' + time;

        // 這個人被設為不自動回覆時標出來，客服才知道這則要自己回、不用等系統
        var ignoredBadge = '';
        if (!isOutbound && m.sender_name && T.ignoredNames.indexOf(m.sender_name) !== -1) {
            ignoredBadge = '<span class="badge bg-light text-muted border ms-1" style="font-size:0.6875rem;font-weight:400">' +
                T.escapeHtml(T.i18n.ignore_badge) + '</span>';
        }

        var senderLabel = '<div style="font-size:0.8125rem;font-weight:600;margin-bottom:2px;color:' + (isOutbound ? '#a67c00' : '#495057') + '">' + T.escapeHtml(m.sender_name || '') + ignoredBadge + '</div>';
        var timeHtml = '<small class="text-muted">' + timeLabel + '</small>';
        var bubbleBg = isOutbound ? 'background:#e8f5e9' : 'background:#f5f5f5';
        var darkBubbleBg = isOutbound ? 'tg-bubble-out' : 'tg-bubble-in';

        if (isOutbound) {
            return (
                /*
                 * ⚠ `data-raw-content` 是給編輯框用的**原始內容**。
                 * 不能從氣泡的 innerText 反推 —— 那裡面混了「自動」
                 * 「已撤回」「已編輯」那幾個標籤，抓出來會把它們
                 * 一起送回 Telegram。
                 */
                /*
                 * ⚠⚠ `data-can-edit`／`data-can-recall` 是**後端算好的旗標**
                 * （見 `TelegramMessage::canEdit()`），長按選單直接照抄。
                 * **不要在長按那邊自己重算**「幾小時內、是不是自動回覆」——
                 * 兩份條件遲早不一致，就會出現「看得到卻按不動」的選項。
                 *
                 * ⚠ 只有 outbound 有這兩個屬性：客人傳來的兩項都不適用，
                 * 長按時下方那塊整個不出現（需求方 2026-12-01 選的）。
                 */
                '<div class="chat-box-wrapper" data-msg-id="' + m.id +
                '" data-raw-content="' + T.escapeAttr(m.content || '') +
                '" data-can-edit="' + (m.can_edit ? '1' : '0') +
                '" data-can-recall="' + (m.can_recall ? '1' : '0') +
                '" data-mine="' + (mine ? '1' : '0') +
                // ⚠ 機器人的訊息誰都能動，長按選單也要看得到這個旗標
                '" data-auto="' + (m.is_auto ? '1' : '0') +
                '" style="display:flex;justify-content:flex-end">' +
                '<div style="text-align:right">' +
                senderLabel +
                '<div class="chat-box ' + darkBubbleBg + '" style="' + bubbleBg + ';display:inline-block">' + replyHtml + mediaHtml + textHtml + reactBtn + quoteBtn + editBtn + recallBtn + '</div>' +
                reactHtml +
                timeHtml +
                '</div>' +
                '<div class="ms-2 flex-shrink-0">' + avatar + '</div>' +
                '</div>'
            );
        }

        return (
            '<div class="chat-box-wrapper" data-msg-id="' + m.id + '">' +
            '<div class="me-2 flex-shrink-0">' + avatar + '</div>' +
            '<div>' +
            senderLabel +
            '<div class="chat-box ' + darkBubbleBg + '" style="' + bubbleBg + '">' + replyHtml + mediaHtml + textHtml + reactBtn + quoteBtn + '</div>' +
            reactHtml +
            timeHtml +
            '</div>' +
            '</div>'
        );
    }

    /**
     * 載入指定群組的訊息
     */
    /*
     * 一次載幾則。
     *
     * ⚠ `DEEP` 是「點引用要跳到更早的訊息」時才用的（需求方 2026-12-03）——
     * **不要拿它當預設**：每次開對話都撈一千則，光渲染就會卡。
     */
    var PAGE_SIZE = 100;

    // 掛在 T 上給 quote-jump.js 用（⚠ 後端上限是
    // `constants.TELEGRAM.MESSAGE_PER_PAGE_MAX`，調高要兩邊一起）
    T.DEEP_PAGE_SIZE = 1000;

    /**
     * 載入並重畫訊息
     *
     * @param {number} groupId
     * @param {Function} [callback] 有帶的話不顯示 Loading（用於原地重整）
     * @param {number} [perPage] 要撈幾則，預設 100
     * @returns {void}
     */
    T.loadMessages = function (groupId, callback, perPage) {
        var container = document.getElementById('tg-messages');
        if (!callback) {
            container.innerHTML = '<div class="text-center text-muted py-5">Loading...</div>';
        }

        T.apiFetch('/admin/telegram-chat/ajax-messages?group_id=' + groupId +
                   '&per_page=' + (perPage || PAGE_SIZE))
            .then(function (body) {
                T.ignoredNames = body.ignored_names || [];
                var messages = (body.data || []).reverse();
                T.renderMessages(messages);

                /*
                 * 後端在這一支順便把對話標成已讀，所以列表與 sidebar 的數字
                 * 都要跟著降。不重拉的話，那顆 badge 會一直亮到下一次 30 秒重載。
                 */
                T.loadGroups();
                if (window.refreshUnreadBadge) { window.refreshUnreadBadge(); }

                if (callback) { callback(); }
            });
    };

    /**
     * 渲染所有訊息
     */
    T.renderMessages = function (messages) {
        var container = document.getElementById('tg-messages');

        if (messages.length === 0) {
            container.innerHTML = '<div class="text-center text-muted py-5">' + T.i18n.no_messages + '</div>';
            return;
        }

        container.innerHTML = messages.map(buildMessageHtml).join('');

        requestAnimationFrame(function () {
            container.scrollTop = container.scrollHeight;
        });
        T.bindReactionButtons();
        if (T.bindSwipeReply) { T.bindSwipeReply(); }
    };

    /**
     * 追加單則新訊息
     */
    T.appendMessage = function (msg) {
        var container = document.getElementById('tg-messages');
        if (!container) { return; }

        /*
         * 同一則訊息只能上畫面一次。
         *
         * 2026-10-06 回報「送出後顯示兩條，重新整理剩一條」：送出成功後會
         * T.loadMessages() 重繪整份，而後端的廣播又會走到這裡 append 一次 ——
         * 兩條路都把同一則畫出來。誰先到不一定，所以有時兩條、有時正常。
         *
         * 不改那兩條路徑、改成在這裡擋：去重對「重連後補推」「同一則推兩次」
         * 這類情況一樣有效，而拿掉任何一條路徑都會少一層保險
         * （廣播掛掉時 loadMessages 是唯一會顯示的途徑，反之亦然）。
         */
        if (msg && msg.id && container.querySelector('[data-msg-id="' + msg.id + '"]')) {
            return;
        }

        var empty = container.querySelector('.text-center.text-muted');
        if (empty) { empty.remove(); }

        container.insertAdjacentHTML('beforeend', buildMessageHtml(msg));
        container.scrollTo({ top: container.scrollHeight, behavior: 'smooth' });
        T.bindReactionButtons();
        if (T.bindSwipeReply) { T.bindSwipeReply(); }
    };

    // 圖片 Lightbox
    document.addEventListener('click', function (e) {
        if (!e.target.classList.contains('tg-photo-preview')) return;
        var src = e.target.src;
        var overlay = document.createElement('div');
        overlay.className = 'tg-lightbox';
        overlay.innerHTML = '<img src="' + src + '">';
        overlay.addEventListener('click', function () { overlay.remove(); });
        document.body.appendChild(overlay);
    });

    // 圖片載不出來就改顯示成下載連結
    // （超規格截圖是以檔案送出的，早期紀錄卻標成 photo，會渲染成破圖）
    // error 事件不會冒泡，必須用 capture 才收得到
    document.addEventListener('error', function (e) {
        var img = e.target;
        if (!img.classList || !img.classList.contains('tg-photo-preview')) { return; }

        var wrapper = img.parentElement;
        if (!wrapper) { return; }

        var name = fileNameFromUrl(img.src) || T.i18n.download_file;
        wrapper.innerHTML = '<a href="' + img.src + '" target="_blank" download ' +
            'class="d-inline-flex align-items-center gap-1 text-decoration-none" ' +
            'style="padding:6px 10px;border-radius:6px;background:rgba(0,0,0,0.05);font-size:0.875rem">' +
            '<i class="fas fa-file-download" style="font-size:1rem"></i>' +
            '<span>' + T.escapeHtml(name) + '</span></a>';
    }, true);
})();
