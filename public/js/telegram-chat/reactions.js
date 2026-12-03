/**
 * Telegram Chat — Emoji Reaction 互動
 */
(function () {
    var T = window.TgChat;
    if (!T) { return; }

    var QUICK_EMOJIS = [
        '👍', '❤️', '😂', '😮', '😢', '🙏',
        '❤️‍🔥', '👌', '😁', '🤗', '🔥', '🤔',
        '👎', '🥰', '👏', '🤯', '🎉', '🤩',
        '🤮', '💩', '🕊️', '🤡', '🫣', '😌',
        '😍', '🐳', '🌚', '🌭', '💯', '🤣',
        '⚡', '🍌', '🏆', '💔', '🤨', '🙂',
        '🍓', '🍾', '💋', '🖕', '😈', '😴',
        '😭', '🤓', '👻', '🤷', '👀', '🎃', '🙈',
        '😇', '😱', '🤝', '✍️', '🫡', '🎅', '🎄',
        '☃️', '🎆', '🤪', '🗿', '🆒', '💘', '🙉',
        '🦄', '🥴', '🙊', '👾', '🤷‍♂️'
    ];

    /*
     * 上方那一排「常用」的預設值。
     *
     * ⚠ 這不是「最常用的前五個」的答案，是**還沒按過任何 emoji 時的退路**
     * —— 真正的常用是從 localStorage 的次數算出來的（見 `topEmojis()`）。
     * 需求方 2026-12-01 選的是「每個人自己最近常用」。
     */
    var DEFAULT_TOP = ['👍', '❤️', '😂', '😮', '😢'];
    var TOP_COUNT = 5;
    var USAGE_KEY = 'tg-emoji-usage';

    /**
     * 讀這台瀏覽器記下來的使用次數
     *
     * ⚠ 包 try/catch：無痕模式或關掉儲存時 `localStorage` 會直接丟例外，
     * 不接的話整個長按選單都開不起來。壞掉就當作「沒按過」。
     *
     * @returns {Object} emoji => 次數
     */
    function readUsage() {
        try {
            return JSON.parse(localStorage.getItem(USAGE_KEY)) || {};
        } catch (e) {
            return {};
        }
    }

    /**
     * 記一次使用
     *
     * ⚠ **只在送出成功之後才記** —— 失敗也記的話，一個送不出去的 emoji
     * 會因為重試而被推到最前面。
     *
     * @param {string} emoji
     * @returns {void}
     */
    function recordUsage(emoji) {
        try {
            var usage = readUsage();

            usage[emoji] = (usage[emoji] || 0) + 1;
            localStorage.setItem(USAGE_KEY, JSON.stringify(usage));
        } catch (e) {
            // 存不進去就算了，下次還是照預設那五個
        }
    }

    /**
     * 這個人最常用的五個
     *
     * ⚠ **不足五個要用預設補滿**，不要只顯示三個然後留兩個空位
     * （需求方 2026-12-01 指定）。補的時候要跳過已經在名單裡的，
     * 否則按過 👍 的人會看到兩個 👍。
     *
     * @returns {string[]} 長度固定為 TOP_COUNT
     */
    function topEmojis() {
        var usage = readUsage();

        var used = Object.keys(usage)
            .filter(function (emoji) { return QUICK_EMOJIS.indexOf(emoji) !== -1; })
            .sort(function (a, b) { return usage[b] - usage[a]; })
            .slice(0, TOP_COUNT);

        DEFAULT_TOP.forEach(function (emoji) {
            if (used.length < TOP_COUNT && used.indexOf(emoji) === -1) {
                used.push(emoji);
            }
        });

        return used.slice(0, TOP_COUNT);
    }

    var longPressTimer = null;
    var longPressTriggered = false;
    var touchStartX = 0;
    var touchStartY = 0;
    var MOVE_THRESHOLD = 10; // 移動超過 10px 取消長按

    T.bindReactionButtons = function () {
        // 右鍵（桌面）
        document.querySelectorAll('.chat-box-wrapper').forEach(function (wrapper) {
            wrapper.removeEventListener('contextmenu', handleContext);
            wrapper.addEventListener('contextmenu', handleContext);
            // 長按（手機）
            wrapper.removeEventListener('touchstart', handleTouchStart);
            wrapper.removeEventListener('touchmove', handleTouchMove);
            wrapper.removeEventListener('touchend', handleTouchEnd);
            wrapper.addEventListener('touchstart', handleTouchStart, { passive: true });
            wrapper.addEventListener('touchmove', handleTouchMove, { passive: true });
            wrapper.addEventListener('touchend', handleTouchEnd);
        });
    };

    function handleContext(e) {
        e.preventDefault();
        if (!T.canReply) { return; }
        var wrapper = e.currentTarget;
        var msgId = wrapper.dataset.msgId;
        if (!msgId) { return; }
        openPicker(msgId, e.clientX, e.clientY, wrapper);
    }

    var activeWrapper = null;

    function handleTouchStart(e) {
        if (!T.canReply) { return; }
        var wrapper = e.currentTarget;
        var msgId = wrapper.dataset.msgId;
        if (!msgId) { return; }

        longPressTriggered = false;
        var touch = e.touches[0];
        touchStartX = touch.clientX;
        touchStartY = touch.clientY;

        // 按壓效果
        activeWrapper = wrapper;
        wrapper.style.transition = 'transform 0.2s, opacity 0.2s';
        wrapper.style.transform = 'scale(0.97)';
        wrapper.style.opacity = '0.7';

        longPressTimer = setTimeout(function () {
            longPressTriggered = true;
            // 震動回饋（如果支援）
            if (navigator.vibrate) { navigator.vibrate(50); }
            // 長按成功效果
            wrapper.style.transform = 'scale(1.02)';
            wrapper.style.opacity = '1';
            setTimeout(function () {
                resetWrapperStyle(wrapper);
            }, 200);
            openPicker(msgId, touch.clientX, touch.clientY, wrapper);
        }, 800);
    }

    function resetWrapperStyle(wrapper) {
        if (!wrapper) { return; }
        wrapper.style.transform = '';
        wrapper.style.opacity = '';
    }

    function handleTouchMove(e) {
        // 滑動時取消長按 + 還原效果
        if (!longPressTimer) { return; }
        var touch = e.touches[0];
        var dx = Math.abs(touch.clientX - touchStartX);
        var dy = Math.abs(touch.clientY - touchStartY);
        if (dx > MOVE_THRESHOLD || dy > MOVE_THRESHOLD) {
            clearTimeout(longPressTimer);
            longPressTimer = null;
            resetWrapperStyle(activeWrapper);
            activeWrapper = null;
        }
    }

    function handleTouchEnd(e) {
        if (longPressTimer) { clearTimeout(longPressTimer); longPressTimer = null; }
        resetWrapperStyle(activeWrapper);
        activeWrapper = null;
        if (longPressTriggered) {
            e.preventDefault();
            setTimeout(function () { longPressTriggered = false; }, 300);
        }
    }

    /**
     * 下方那塊動作選單的 HTML
     *
     * ⚠⚠ **條件全部照抄後端算好的旗標**（`data-can-edit`／`data-can-recall`，
     * 由 `TelegramMessage::canEdit()` 決定），不要在這裡重算時限或類型。
     *
     * ⚠ 再多一層「動別人的要有權限」：那兩個旗標只看訊息本身，
     * 看不到登入者是誰（跟氣泡上那兩顆小按鈕同一條規則）。
     *
     * ⚠ 客人傳來的訊息兩項都不符合 ⇒ 回空字串，**整塊不出現**
     * （需求方 2026-12-01 選的，不是漏做）。
     *
     * @param {HTMLElement} wrapper 那一則的 .chat-box-wrapper
     * @returns {string}
     */
    function buildActions(wrapper) {
        /*
         * ⚠ 三條規則要跟 `messages.js` 與後端的 `canTouchSent()` 一致：
         * 自己的免權限、**機器人的免權限**（需求方 2026-12-03）、
         * 其他客服的要 `telegram_chat.edit_others`。
         */
        var mayTouch = wrapper.dataset.mine === '1'
            || wrapper.dataset.auto === '1'
            || T.canEditOthers;

        if (!mayTouch) { return ''; }

        var items = '';

        if (wrapper.dataset.canEdit === '1') {
            items += '<button class="tg-msg-menu__item js-menu-edit">' +
                '<i class="fas fa-pen"></i><span>' + T.escapeHtml(T.i18n.action_edit_sent) + '</span></button>';
        }

        if (wrapper.dataset.canRecall === '1') {
            items += '<button class="tg-msg-menu__item tg-msg-menu__item--danger js-menu-recall">' +
                '<i class="fas fa-undo"></i><span>' + T.escapeHtml(T.i18n.action_recall_sent) + '</span></button>';
        }

        return items ? '<div class="tg-msg-menu__actions">' + items + '</div>' : '';
    }

    /**
     * 開長按／右鍵選單
     *
     * ⚠ `wrapper` 是**必要的**，不是可有可無：下方那塊動作選單要靠它身上
     * 的 `data-can-edit`／`data-can-recall`／`data-mine` 決定長什麼樣。
     * 少傳的話 `buildActions()` 會爆（讀 undefined 的 dataset）。
     *
     * @param {string} msgId 後台訊息 id（從 dataset 來的，是字串）
     * @param {number} x 游標／手指的 X
     * @param {number} y 游標／手指的 Y
     * @param {HTMLElement} wrapper 那一則的 .chat-box-wrapper
     * @returns {void}
     */
    function openPicker(msgId, x, y, wrapper) {
        closeReactionPicker();

        var picker = document.createElement('div');

        picker.className = 'tg-msg-menu';

        /*
         * 版面：上面一排常用 ＋ 箭頭，下面動作選單（需求方 2026-12-01）。
         *
         * ⚠ 完整的 68 個**先建好但收著**（`hidden`），按箭頭才展開 ——
         * 按下去才生成的話，第一次展開會閃一下，而且位置要重算。
         */
        picker.innerHTML =
            '<div class="tg-msg-menu__top">' +
            topEmojis().map(function (emoji) {
                return '<button class="tg-msg-menu__emoji" data-emoji="' + emoji + '">' + emoji + '</button>';
            }).join('') +
            '<button class="tg-msg-menu__more js-menu-more" title="' + T.escapeHtml(T.i18n.more_emoji) + '">' +
            '<i class="fas fa-chevron-down"></i></button>' +
            '</div>' +
            '<div class="tg-msg-menu__all" hidden>' +
            QUICK_EMOJIS.map(function (emoji) {
                return '<button class="tg-msg-menu__emoji" data-emoji="' + emoji + '">' + emoji + '</button>';
            }).join('') +
            '</div>' +
            buildActions(wrapper);

        document.body.appendChild(picker);
        positionPicker(picker, x, y);

        // emoji 只用 click 事件，不用 touchend（避免誤觸）
        picker.querySelectorAll('.tg-msg-menu__emoji').forEach(function (item) {
            item.addEventListener('click', function (ev) {
                ev.stopPropagation();
                sendReaction(parseInt(msgId, 10), item.dataset.emoji);
                closeReactionPicker();
            });
        });

        picker.querySelector('.js-menu-more').addEventListener('click', function (ev) {
            ev.stopPropagation();

            var all = picker.querySelector('.tg-msg-menu__all');

            all.hidden = !all.hidden;
            this.classList.toggle('is-open', !all.hidden);

            // 展開後高度變了，重新量一次才不會掉出畫面
            positionPicker(picker, x, y);
        });

        bindAction(picker, '.js-menu-edit', function () { T.openEditSent(msgId); });
        bindAction(picker, '.js-menu-recall', function () { T.openRecallSent(msgId); });

        // 點擊其他地方關閉 + 聊天區滑動時關閉（延遲綁定避免立刻觸發）
        setTimeout(function () {
            document.addEventListener('click', closeOnOutside);
            document.addEventListener('touchstart', closeOnOutside);
            var chatArea = document.querySelector('.chat-wrapper') || document.getElementById('tg-messages');
            if (chatArea) {
                chatArea.addEventListener('scroll', closeReactionPicker);
                chatArea._reactionScrollBound = true;
            }
        }, 100);
    }

    /**
     * 綁一個動作鈕（可能不存在）
     *
     * ⚠ 按下去要**先關掉選單再開視窗** —— 留著的話那塊會浮在 modal 上面。
     *
     * @param {HTMLElement} picker
     * @param {string} selector
     * @param {Function} action
     * @returns {void}
     */
    function bindAction(picker, selector, action) {
        var btn = picker.querySelector(selector);

        if (!btn) { return; }

        btn.addEventListener('click', function (ev) {
            ev.stopPropagation();
            closeReactionPicker();
            action();
        });
    }

    /**
     * 把選單擺進畫面內
     *
     * ⚠ 用實際量到的高度，不要寫死 —— 這塊的高度會因為
     * 「有沒有動作選單」「展不展開完整 emoji」差很多。
     *
     * @param {HTMLElement} picker
     * @param {number} x
     * @param {number} y
     * @returns {void}
     */
    function positionPicker(picker, x, y) {
        var width = picker.offsetWidth || 280;
        var height = picker.offsetHeight || 220;
        var left = x;
        var top = y - height - 4;

        if (left + width > window.innerWidth) { left = window.innerWidth - width - 8; }
        if (left < 8) { left = 8; }

        // 上面擺不下就改放下面；下面也擺不下就貼著底部
        if (top < 8) { top = y + 10; }
        if (top + height > window.innerHeight - 8) {
            top = Math.max(8, window.innerHeight - height - 8);
        }

        picker.style.left = left + 'px';
        picker.style.top = top + 'px';
    }

    function closeOnOutside(e) {
        var picker = document.querySelector('.tg-msg-menu');
        if (picker && !picker.contains(e.target)) {
            closeReactionPicker();
        }
    }

    function closeReactionPicker() {
        var existing = document.querySelector('.tg-msg-menu');
        if (existing) { existing.remove(); }
        document.removeEventListener('click', closeOnOutside);
        document.removeEventListener('touchstart', closeOnOutside);
        var chatArea = document.querySelector('.chat-wrapper') || document.getElementById('tg-messages');
        if (chatArea) { chatArea.removeEventListener('scroll', closeReactionPicker); }
    }

    function sendReaction(messageId, emoji) {
        // 記住捲動位置
        var chatArea = document.querySelector('.chat-wrapper') || document.getElementById('tg-messages');
        var scrollPos = chatArea ? chatArea.scrollTop : 0;

        T.apiFetch('/admin/telegram-chat/ajax-react', {
            method: 'POST',
            body: JSON.stringify({ message_id: messageId, emoji: emoji }),
        }).then(function () {
            // ⚠ 送出成功才記次數，失敗也記的話重試會把它推到最前面
            recordUsage(emoji);

            T.loadMessages(T.selectedGroupId, function () {
                // 恢復捲動位置
                if (chatArea) { chatArea.scrollTop = scrollPos; }
            });
        }).catch(function () {});
    }
})();
