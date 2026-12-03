/**
 * Telegram Chat — 點引用區塊，跳到當初那一則
 *
 * 需求方 2026-12-03：「Telegram 這個如果有引用的話，我想要點下去引用的
 * 訊息，可以跳到當初的訊息」
 *
 * ⚠ 可不可以點是在 `messages.js` 決定的（只有 `reply_to_id` 有值才會掛
 * `.js-jump-quote`）—— 這一支只管按下去之後的事。
 *
 * 詳見 .claude/knowledge/features/quote-jump.md
 */
(function () {
    var T = window.TgChat;
    if (!T) { return; }

    /*
     * ⚠ 要跟 `app.css` 的 `.tg-quote-target` 動畫長度對齊。
     * 比動畫短會在閃完之前就把 class 拿掉（看起來像沒反應），
     * 長太多則是下一次點同一則時要等它自己消失。
     */
    var HIGHLIGHT_MS = 2000;

    /*
     * 已經為哪個對話「往前多撈過一次」。
     *
     * ⚠ 不記的話，對話裡每一則指向更早訊息的引用都會各自觸發一次
     * 一千則的重撈 —— 使用者會覺得每點一次就卡一次。
     */
    var deepLoaded = null;

    /**
     * 捲到那一則並閃一下
     *
     * @param {HTMLElement} target
     * @returns {void}
     */
    function focusMessage(target) {
        target.scrollIntoView({ behavior: 'smooth', block: 'center' });

        // 先移掉再加，否則連點同一則時動畫不會重播
        target.classList.remove('tg-quote-target');
        void target.offsetWidth;
        target.classList.add('tg-quote-target');

        setTimeout(function () {
            target.classList.remove('tg-quote-target');
        }, HIGHLIGHT_MS);
    }

    /**
     * 找那一則的氣泡
     *
     * @param {string} id
     * @returns {HTMLElement|null}
     */
    function findMessage(id) {
        return document.querySelector('.chat-box-wrapper[data-msg-id="' + id + '"]');
    }

    /**
     * 跳不過去時的提示
     *
     * ⚠ 不用 `alert()`（需求方明訂所有回饋走畫面元件）。
     *
     * @param {string} text
     * @returns {void}
     */
    function toast(text) {
        var existing = document.querySelector('.tg-jump-toast');
        if (existing) { existing.remove(); }

        var el = document.createElement('div');

        el.className = 'tg-jump-toast';
        el.textContent = text;
        document.body.appendChild(el);

        setTimeout(function () { el.remove(); }, 2600);
    }

    /**
     * 跳到被引用的那一則
     *
     * 找不到就**往前多撈一批再試一次**（需求方 2026-12-03 選的）——
     * 對話窗平常只載最新 100 則，被引用的常常更早。
     *
     * @param {string} id 被引用那則的後台 id
     * @returns {void}
     */
    function jumpTo(id) {
        var target = findMessage(id);

        if (target) {
            focusMessage(target);

            return;
        }

        // 同一個對話只多撈一次，撈完還是沒有就是真的沒有
        if (deepLoaded === T.selectedGroupId) {
            toast(T.i18n.msg.quote_not_found);

            return;
        }

        deepLoaded = T.selectedGroupId;
        toast(T.i18n.msg.quote_loading);

        T.loadMessages(T.selectedGroupId, function () {
            var found = findMessage(id);

            if (found) {
                focusMessage(found);

                return;
            }

            toast(T.i18n.msg.quote_not_found);
        }, T.DEEP_PAGE_SIZE);
    }

    /*
     * ⚠ 事件委派：訊息每次都重畫，直接綁在元素上一重畫就失效。
     *
     * ⚠ `stopPropagation()` —— 引用區塊在氣泡裡面，不擋的話點它
     * 會連帶觸發氣泡自己的互動。
     */
    document.addEventListener('click', function (e) {
        var quote = e.target.closest ? e.target.closest('.js-jump-quote') : null;

        if (!quote) { return; }

        e.preventDefault();
        e.stopPropagation();
        jumpTo(quote.dataset.jumpTo);
    });
})();
