/**
 * Telegram Chat — Layout 渲染（主框架 + 群組列表 + 標頭）
 */
(function () {
    var T = window.TgChat;
    if (!T) { return; }

    /**
     * 渲染主框架（Architect chat-layout 風格）
     */
    var unreadOnly = false;
    var inbox = T.i18n.inbox;

    function avatar(group) {
        var letter = Array.from(group.title || '?')[0].toUpperCase();
        return '<span aria-hidden="true" class="tg-face tg-tone-' + (Number(group.id) % 5) + '">' +
            T.escapeHtml(letter) + '</span>';
    }

    function previewText(group) {
        var preview = group.preview;
        if (!preview) { return T.i18n.no_messages; }
        if (preview.recalled) { return T.i18n.recalled_badge; }

        return (preview.sender ? preview.sender + ' · ' : '') + (preview.text || T.i18n.btn_attachment);
    }

    T.dayLabel = function (date) {
        if (date === window.DateRange.today().from) { return inbox.today; }
        if (date === window.DateRange.yesterday().from) { return inbox.yesterday; }

        return date;
    };

    T.renderLayout = function () {
        /*
         * ⚠ 先解鎖再畫：`tg-chat-locked` 會讓 `body` 不能捲，萬一殘留
         * （例如上一次是在對話中離開的）整個頁面都動不了。
         * 重畫版面＝回到「還沒選對話」的狀態，本來就該是解鎖的。
         */
        document.body.classList.remove('tg-chat-locked');

        T.root.innerHTML =
            '<div class="app-inner-layout app-inner-layout-page chat-layout">' +
            '<div class="app-inner-layout__wrapper row g-0">' +

            '<div class="app-inner-layout__sidebar card col-md-4 col-lg-3">' +
            '<div class="app-inner-layout__top-pane">' +
            '<div class="tg-inbox-top"><strong>' + T.escapeHtml(T.i18n.group_list) + '</strong>' +
            '<div class="tg-inbox-filter"><button type="button" aria-pressed="true">' + inbox.all + '</button>' +
            '<button type="button" aria-pressed="false">' + inbox.unread + ' <b></b></button></div></div>' +
            /*
             * 對話搜尋（需求方 2026-12-09）。
             *
             * ⚠⚠ **一定要放在 `#tg-group-list` 外面。** 那個容器每 30 秒
             * 會被 `loadGroups()` 整個重畫（還有關自動回覆、收到新訊息時也會）
             * —— 搜尋框若長在裡面，使用者打到一半的字會被洗掉、游標也會跳走。
             * 放在 top-pane 裡只建一次，重畫列表碰不到它。
             */
            '<div class="tg-inbox-search">' +
            '<div class="input-group input-group-sm">' +
            '<span class="input-group-text"><i class="fas fa-search"></i></span>' +
            /*
             * ⚠ 屬性值要用 `escapeAttr` 不是 `escapeHtml` ——
             * 後者**不跳脫雙引號**（見 `state.js`），語系字串裡只要出現一個
             * `"` 就會提早結束這個屬性，整個 input 的標記被拆爛。
             */
            '<input type="text" class="form-control" id="tg-group-search" autocomplete="off"' +
            ' placeholder="' + T.escapeAttr(T.i18n.group_search || '') + '">' +
            '<button type="button" class="btn btn-outline-secondary d-none" id="tg-group-search-clear"' +
            ' title="' + T.escapeAttr(T.i18n.group_search_clear || '') + '">' +
            '<i class="fas fa-times"></i>' +
            '</button>' +
            '</div>' +
            '</div>' +
            '</div>' +
            '<div class="scrollbar-container" id="tg-group-list"></div>' +
            '</div>' +

            '<div class="app-inner-layout__content card col-md-8 col-lg-9">' +
            '<div class="app-inner-layout__top-pane border-bottom" id="tg-header">' +

            '</div>' +
            /*
             * ⚠ 外面多包一層 `position:relative` 的殼：
             * 「回到底部」那顆按鈕要浮在訊息上，而它**不能放進
             * `#tg-messages` 裡面** —— 那一層是捲動容器，
             * 放進去按鈕會跟著訊息一起捲走。
             */
            '<div style="flex:1;position:relative;display:flex;min-height:0">' +
            '<div class="chat-wrapper p-3" id="tg-messages" style="flex:1;overflow-y:auto">' +
            '<div class="tg-welcome"><i class="far fa-comments"></i><strong>' + inbox.empty + '</strong></div>' +
            '</div>' +
            '<button type="button" class="tg-to-bottom" id="tg-to-bottom" style="display:none" ' +
            'title="' + T.escapeAttr(T.i18n.to_bottom) + '">' +
            '<i class="fas fa-arrow-down"></i>' +
            '<span class="tg-to-bottom__dot" id="tg-to-bottom-dot" style="display:none"></span>' +
            '</button>' +
            '</div>' +
            '<div id="tg-typing-indicator" style="display:none;padding:0.25rem 1rem;font-size:0.8125rem;color:#6c757d;font-style:italic"></div>' +
            // 不與 typing 共用同一個元素：typing 收到就顯示、4 秒後自動隱藏，
            // 會把還在跑的 AI 提示一起關掉
            '<div id="tg-auto-reply-indicator" style="display:none;padding:0.25rem 1rem;font-size:0.8125rem;color:#6c757d"></div>' +
            '<div class="app-inner-layout__bottom-pane border-top" id="tg-input" style="display:none"></div>' +
            '</div>' +

            '</div>' +
            '</div>';

        /*
         * ⚠ 綁在**畫完之後**：上面是整塊 `innerHTML` 重寫，
         * 在那之前抓不到 `#tg-group-search`。
         *
         * ⚠ 關鍵字也要歸零 —— 重畫版面＝回到「還沒選對話」的狀態，
         * 而新的輸入框是空的。不歸零的話變數還記著上一次的字，
         * 列表會被一個**畫面上看不到**的關鍵字篩掉。
         */
        groupKeyword = '';
        unreadOnly = false;
        T.root.querySelectorAll('.tg-inbox-filter button').forEach(function (button, index) {
            button.addEventListener('click', function () {
                unreadOnly = index === 1;
                renderGroupList(T.groupsData);
            });
        });
        bindGroupSearch();
    };

    /**
     * 手機版「正在對話中」的開關
     *
     * ⚠ **`body` 也要跟著加 class**（2026-11-22）：手機上聊天區是滿版的
     * `position: fixed`，背景沒有任何東西需要看 —— 但只要頁面還能捲，
     * 手指滑在訊息上卻動到背景的情況就會發生（需求方回報「滑著滑著就
     * 變成滑外面」）。鎖住 `body` 是最後一道，前面兩道在 `custom.css`。
     *
     * ⚠ 離開對話一定要解鎖，不然整個後台的其他頁面都捲不動了。
     *
     * @param {boolean} chatting
     */
    function setChatting(chatting) {
        var chatLayout = document.querySelector('.chat-layout');

        if (chatLayout) { chatLayout.classList.toggle('tg-chatting', chatting); }

        /*
         * ⚠ **鎖住 body 之前先捲回頂端。**
         *
         * iOS Safari 上，頁面已經捲動過再把 `body` 設成 `overflow: hidden`
         * 時，`position: fixed` 的元素會跟著那段捲動量一起偏移。
         * 捲回 0 再鎖就不會有偏移量 —— 聊天區本來就是滿版的，
         * 頁面捲到哪裡對它沒有意義。
         *
         * ⚠ 這**不是** 2026-11-23「header 跑到畫面中間」那個回報的成因
         * （需求方確認是「一進去就這樣、沒滑過」）—— 那個還在查。
         * 這一行是順手補上的防禦，不要因為問題還在就把它拿掉。
         */
        if (chatting) { window.scrollTo(0, 0); }

        document.body.classList.toggle('tg-chat-locked', chatting);

        if (chatting) { closeMobileSidebar(); }
    }

    /**
     * 收起手機版的主選單
     *
     * 需求方 2026-11-22：「手機版……如果有打開 sidebar，我點旁邊的對話，
     * 進入後，要自動收合 sidebar。」
     *
     * ⚠ **按鈕的 `is-active` 要一起拿掉**：開合狀態是「容器的 class」與
     * 「漢堡按鈕的 class」兩個各記一份（Architect 的 `app.js` 是 toggle
     * 兩者）—— 只清容器的話，按鈕會停在「已展開」的樣子，
     * 下次按它等於再 toggle 一次，選單反而打不開。
     */
    function closeMobileSidebar() {
        var container = document.querySelector('.app-container');

        if (container) { container.classList.remove('sidebar-mobile-open'); }

        document.querySelectorAll('.mobile-toggle-nav.is-active').forEach(function (btn) {
            btn.classList.remove('is-active');
        });
    }

    // 安全逾時：broadcast 可能丟失（Pusher 斷線、worker 在送出結束事件前就被砍），
    // 少了這道，提示會一直掛在畫面上，客服會以為系統壞了
    var runningTimeout = null;

    /**
     * 套用「AI 正在回覆」提示
     *
     * @param {boolean} running
     */
    function applyRunningIndicator(running) {
        var el = document.getElementById('tg-auto-reply-indicator');
        if (!el) { return; }

        clearTimeout(runningTimeout);

        if (!running) {
            el.style.display = 'none';
            return;
        }

        // 這裡是**內文**不是屬性值，用 escapeHtml 就好（escapeAttr 會把引號變成 &quot; 印出來）
        el.innerHTML = '<i class="fas fa-robot me-1"></i>' + T.escapeHtml(T.i18n.auto_reply_running);
        el.style.display = 'block';

        runningTimeout = setTimeout(function () { el.style.display = 'none'; }, 180000);
    }

    /**
     * 收到後端的進行中／結束事件
     *
     * @param {number}  groupId
     * @param {boolean} running
     */
    T.setAutoReplyRunning = function (groupId, running) {
        (T.groupsData || []).forEach(function (g) {
            if (g.id === groupId) { g.auto_reply_running = running; }
        });

        renderGroupList(T.groupsData || []);

        // 提示只在目前開著的那個對話顯示，其他對話看左側列表的機器人圖示
        if (groupId === T.selectedGroupId) { applyRunningIndicator(running); }
    };

    /**
     * 依目前選到的對話還原提示
     *
     * 切換對話或重新整理時，Pusher 事件早就發完了，要靠列表帶回來的狀態補畫面。
     */
    T.syncAutoReplyIndicator = function () {
        var current = (T.groupsData || []).filter(function (g) { return g.id === T.selectedGroupId; })[0];

        applyRunningIndicator(!!(current && current.auto_reply_running));
    };

    /**
     * 載入群組列表
     */
    T.loadGroups = function () {
        T.apiFetch('/admin/telegram-chat/ajax-groups')
            .then(function (body) {
                T.groupsData = body;
                if (T.selectedGroupId) { T.renderHeader(T.selectedGroupId); }
                renderGroupList(body);
                // 列表每 30 秒重載一次，順便讓提示自我修正 ——
                // 萬一 broadcast 丟了，最多 30 秒畫面就會跟後端一致
                T.syncAutoReplyIndicator();
            });
    };

    /**
     * 「人工中 · 約 N 分後恢復」那一行的文字
     *
     * ⚠ 剩不到一分鐘時換成「即將恢復」而不是寫「約 0 分後」—— 後者看起來
     * 像壞掉的倒數。
     *
     * @param {Object} group
     * @returns {string} 不需要顯示時回空字串
     */
    function resumeLabel(group) {
        if (group.auto_reply || !group.auto_reply_resume_at) {
            return '';
        }

        var minutes = Math.ceil((new Date(group.auto_reply_resume_at).getTime() - Date.now()) / 60000);

        if (!(minutes > 0)) {
            return T.i18n.resume_pending_soon || '';
        }

        return (T.i18n.resume_pending || '').replace(':minutes', minutes);
    }

    /**
     * 讓別的模組重畫清單（關閉自動回覆後要立刻顯示倒數）
     */
    T.renderGroupList = function () {
        renderGroupList(T.groupsData || []);
    };

    /**
     * 對話搜尋的關鍵字（已轉小寫）
     *
     * ⚠ 放在模組層級而不是每次從 DOM 讀：`renderGroupList()` 有五個呼叫點，
     * 其中幾個是背景觸發的（每 30 秒重載、Pusher 事件）——
     * 那時去讀 DOM 也拿得到，但把「目前在篩什麼」這件事集中成一個變數，
     * 才不會有人改了輸入框 id 就讓某一條路悄悄失去過濾。
     *
     * @type {string}
     */
    var groupKeyword = '';

    /**
     * 依關鍵字過濾對話
     *
     * ⚠ **純前端、不打後端**：對話清單本來就整包隨 `ajax-groups` 一次送來
     * （`T.groupsData`），每打一個字往後端跑一趟只會換來延遲。
     *
     * ⚠ 需求方 2026-12-09 指定搜的是**對話名稱**，不是訊息內容。
     * 要搜內容是另一件事（得開後端 API 查 `telegram_message`），不要
     * 順手在這裡加 —— 那會變成「有時候打關鍵字會慢、有時候很快」。
     *
     * @param {Array} groups
     * @returns {Array}
     */
    function filterGroups(groups) {
        if (!groupKeyword) {
            return groups;
        }

        return groups.filter(function (g) {
            return String(g.title || '').toLowerCase().indexOf(groupKeyword) !== -1;
        });
    }

    /**
     * 綁搜尋框（骨架建好之後呼叫一次）
     */
    function bindGroupSearch() {
        var input = document.getElementById('tg-group-search');
        var clear = document.getElementById('tg-group-search-clear');

        if (!input || !clear) { return; }

        /*
         * 輸入即篩。不做 debounce —— 過濾只是走一次記憶體裡的陣列，
         * 沒有往後端的往返要省（同公告管理那個搜尋框的理由）。
         */
        input.addEventListener('input', function () {
            groupKeyword = input.value.trim().toLowerCase();
            clear.classList.toggle('d-none', groupKeyword.length === 0);
            renderGroupList(T.groupsData || []);
        });

        clear.addEventListener('click', function () {
            input.value = '';
            /*
             * 走同一條路，不要自己再 render 一次（兩份邏輯遲早分岔）。
             *
             * ⚠ `bubbles: true` 跟專案既有的兩處一致（`common.js`、`emoji.js`）。
             * 現在的 listener 綁在這個 input 自己身上，不冒泡也收得到 ——
             * 但哪天改成委派到父層，不冒泡就會**安靜地失效**。
             */
            input.dispatchEvent(new Event('input', { bubbles: true }));
            input.focus();
        });
    }

    /**
     * 渲染群組列表
     */
    function renderGroupList(groups) {
        var container = document.getElementById('tg-group-list');
        if (!container) { return; }

        /*
         * ⚠ **過濾在這裡做，不是在呼叫端。** 這一支有五個呼叫點
         * （載入、每 30 秒重載、切換對話、關自動回覆、Pusher 事件）——
         * 放在呼叫端就是五份一樣的過濾，漏掉哪一個，那個時機就會
         * 突然把整份清單倒回來、把使用者正在看的搜尋結果蓋掉。
         */
        var unread = groups.filter(function (g) { return g.unread_count > 0; });
        T.root.querySelector('.tg-inbox-filter b').textContent = unread.length || '';
        T.root.querySelectorAll('.tg-inbox-filter button').forEach(function (button, index) {
            button.setAttribute('aria-pressed', String(unreadOnly === (index === 1)));
        });
        var rows = filterGroups(unreadOnly ? unread : groups);

        if (rows.length === 0) {
            /*
             * ⚠ 「一個對話都沒有」與「搜不到」是兩件事 ——
             * 搜不到卻寫「目前沒有對話群組」會讓人以為資料不見了。
             */
            var emptyText = groupKeyword ? T.i18n.group_search_empty : (unreadOnly ? inbox.read : T.i18n.no_groups);

            container.innerHTML = '<div class="text-center text-muted py-4">' + T.escapeHtml(emptyText || '') + '</div>';
            return;
        }

        container.innerHTML = rows.map(function (g) {
            var active = g.id === T.selectedGroupId;
            var date = (g.last_message_at || '').slice(0, 10);
            var time = date === window.DateRange.today().from ? g.last_message_at.slice(11, 16) : T.dayLabel(date);
            var resume = resumeLabel(g);
            var running = g.auto_reply_running;
            var unread = Number(g.unread_count) || 0;

            return '<button type="button" class="tg-group-item" data-id="' + Number(g.id) +
                '" aria-pressed="' + active + '">' + avatar(g) +
                '<span class="tg-summary"><strong>' + T.escapeHtml(g.title || '') + '</strong>' +
                '<span>' + T.escapeHtml(running ? T.i18n.auto_reply_running : previewText(g)) + '</span>' +
                (resume ? '<small>' + T.escapeHtml(resume) + '</small>' : '') + '</span>' +
                '<span class="tg-trailing"><time>' + T.escapeHtml(time) + '</time>' +
                (unread ? '<b>' + unread + '</b>' : (g.auto_reply ? '<i class="fas fa-robot" title="' +
                    T.escapeAttr(T.i18n.auto_reply) + '"></i>' : '')) + '</span></button>';
        }).join('');

        container.querySelectorAll('.tg-group-item').forEach(function (el) {
            el.addEventListener('click', function () {
                T.selectedGroupId = parseInt(el.dataset.id, 10);
                renderGroupList(T.groupsData);
                T.loadMessages(T.selectedGroupId);
                T.renderHeader(T.selectedGroupId);
                T.showInput();
                T.syncAutoReplyIndicator();

                // 手機版切到聊天
                setChatting(true);
            });
        });
    }

    function headerButton(id, icon, label, groupId) {
        return '<button type="button" id="btn-tg-' + id + '" data-id="' + Number(groupId) +
            '" title="' + T.escapeAttr(label) + '" aria-label="' + T.escapeAttr(label) +
            '"><i class="fas fa-' + icon + '"></i></button>';
    }

    /**
     * 渲染聊天標頭
     */
    T.renderHeader = function (groupId) {
        var header = document.getElementById('tg-header');
        var group = T.groupsData.filter(function (g) { return g.id === groupId; })[0];
        if (!group || !header) { return; }

        var mode = group.auto_reply ? T.i18n.auto_reply : (resumeLabel(group) || inbox.manual);
        header.innerHTML =
            '<div class="tg-chat-top">' +
            '<button class="d-md-none" id="btn-tg-back" aria-label="' + T.escapeAttr(inbox.back) + '"><i class="fas fa-arrow-left"></i></button>' +
            avatar(group) + '<div class="tg-chat-name"><strong>' + T.escapeHtml(group.title || '') + '</strong>' +
            '<small><i class="fas fa-' + (group.auto_reply ? 'robot' : 'headset') + '"></i>' + T.escapeHtml(mode) + '</small></div>' +
            (T.canIgnore && group.auto_reply ? headerButton('ignore', 'bell-slash', T.i18n.ignore_btn, group.id) : '') +
            (T.canDelete ? headerButton('delete-conv', 'trash-alt', inbox.delete, group.id) : '') + '</div>';
        // 忽略名單按鈕
        var ignoreButton = document.getElementById('btn-tg-ignore');
        if (ignoreButton && T.openIgnorePanel) {
            ignoreButton.addEventListener('click', function () {
                T.openIgnorePanel(parseInt(ignoreButton.dataset.id, 10));
            });
        }

        // 手機版返回按鈕
        var backBtn = document.getElementById('btn-tg-back');
        if (backBtn) {
            backBtn.addEventListener('click', function () { setChatting(false); });
        }

        // 刪除對話按鈕
        var delBtn = document.getElementById('btn-tg-delete-conv');
        if (delBtn) {
            delBtn.addEventListener('click', function () {
                var gid = parseInt(delBtn.dataset.id, 10);
                if (!confirm(inbox.confirm_delete)) { return; }
                T.apiFetch('/admin/telegram-chat/ajax-delete-conversation/' + gid, { method: 'DELETE' })
                    .then(function (body) {
                        T.loadMessages(gid);
                        T.loadGroups();
                    })
                    .catch(function () { alert(inbox.delete_failed); });
            });
        }
    };
})();
