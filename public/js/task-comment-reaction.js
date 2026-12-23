/**
 * 任務卡留言的表情回應（需求方 2026-12-23）
 *
 * 「所有人要能按表情，然後要能看得到誰按的什麼表情」
 *
 * 互動（需求方 2026-12-23 裁示）：
 *
 * | 動作 | 結果 |
 * |---|---|
 * | 點 chip | 加入／收回**我自己**那一個 |
 * | 滑過 chip（桌機）／長按（手機） | 看誰按了這個表情 |
 * | 點「＋」 | 常用六個，再點「更多」展開完整清單 |
 *
 * ⚠⚠ **這支刻意獨立成檔，不寫進 `task-board/index.blade.php`。**
 * 那一頁的 JS 有三千多行寫在 blade 裡（既有包袱），而 PROMPTS.md 的規則是
 * 「有 Blade：CSS 分 public/css、JS 分 public/js」。blade 那邊只留三行接線。
 *
 * ⚠ 寫成 ES5（`var`、沒有箭頭函式與樣板字串）—— 跟專案其他 js 一致。
 */
window.TaskCommentReaction = (function () {
    'use strict';

    /*
     * ⚠ 長按的三個數字**照抄 `public/js/telegram-chat/reactions.js`**
     * （訊息長按選單，v4.20）。這個系統裡已經有一套長按手勢，使用者的手
     * 已經學會了那個節奏 —— 這裡自己訂一套只會讓兩邊感覺不一樣。
     */
    var LONG_PRESS_MS = 800;
    var MOVE_THRESHOLD = 10;
    var VIBRATE_MS = 50;

    var config = {
        quick: [],
        all: [],
        labels: {},
        csrfToken: '',
        /*
         * 錯誤訊息怎麼顯示。
         *
         * ⚠ 這一頁的 `showMsg()` 是 blade 裡 `$(function(){...})` 的區域函式，
         * 從外面拿不到。**刻意用傳進來的，不是在這裡 `window.showMsg`** ——
         * 掛一個全域變數只為了跨檔呼叫，等於讓這支依賴那一頁的內部細節。
         *
         * ⚠ 不給的話就安靜地不顯示（而不是 alert）—— 這個專案一律不用 alert。
         */
        onError: null
    };

    // 共用的浮層：picker（＋ 按下去的表情盤）與 names（誰按的）
    var pickerEl = null;
    var namesEl = null;
    var pickerTarget = null;
    // 展開「更多」之後要重新定位，所以得記住是從哪一顆「＋」打開的
    var pickerAnchor = null;

    /**
     * @param {Object} options quick / all / labels / csrfToken
     * @returns {void}
     */
    function init(options) {
        config.quick = (options && options.quick) || [];
        config.all = (options && options.all) || [];
        config.labels = (options && options.labels) || {};
        config.csrfToken = (options && options.csrfToken) || '';
        config.onError = (options && options.onError) || null;
    }

    /**
     * @param {string} value
     * @returns {string}
     */
    function escapeHtml(value) {
        return $('<span>').text(value === null || value === undefined ? '' : value).html();
    }

    /**
     * 一則留言的表情列
     *
     * ⚠ 一個 chip ＝ 一種表情，後端已經分好組（`TaskCommentReactionResource`）。
     * 前端不要再拿一筆一列自己分 —— 那段邏輯會在「載入留言」與「按下去之後」
     * 各寫一次，而且遲早分岔。
     *
     * ⚠ **按過的人塞在 `data-users`**，不是另外發一次請求去查。
     * 名單本來就跟著資料回來了，長按才去問一次等於讓使用者等。
     *
     * @param {Array}  reactions 後端的 reactions（emoji / count / users / mine）
     * @param {number} commentId
     * @returns {string}
     */
    function rowHtml(reactions, commentId) {
        var items = reactions || [];
        var html = '<div class="cr-reactions" data-comment-id="' + commentId + '">';

        items.forEach(function (r) {
            html += '<button type="button" class="cr-reaction js-cr-reaction' + (r.mine ? ' is-mine' : '') + '"'
                + ' data-emoji="' + escapeHtml(r.emoji) + '"'
                + ' data-users="' + escapeHtml((r.users || []).join('、')) + '">'
                + '<span class="cr-reaction__emoji">' + escapeHtml(r.emoji) + '</span>'
                + '<span class="cr-reaction__count">' + r.count + '</span>'
                + '</button>';
        });

        /*
         * ⚠ 「＋」永遠在，就算一個表情都還沒有 —— 沒有入口的話，
         * 第一個按的人永遠不會出現。
         */
        html += '<button type="button" class="cr-reaction cr-reaction--add js-cr-reaction-add"'
            + ' title="' + escapeHtml(config.labels.add || '') + '"'
            + ' aria-label="' + escapeHtml(config.labels.add || '') + '">'
            + '<i class="fas fa-smile"></i><i class="fas fa-plus cr-reaction__plus"></i>'
            + '</button>';

        return html + '</div>';
    }

    /**
     * 共用浮層：一份就好，掛在 body 上
     *
     * ⚠⚠ **一定要 `position: fixed` 並自己算座標，不能用 `absolute`。**
     * 留言區是捲動容器，`absolute` 的浮層會被它裁掉（最後一則留言尤其明顯）
     * —— 跟 .claude/knowledge/features/admin-table-layout.md 當年那個
     * 收納選單踩到的是同一個坑。
     *
     * ⚠ **一份共用而不是每則留言各做一個**：完整清單有 69 個表情，
     * 一頁二十則留言就是一千四百個節點，而同時只會打開一個。
     *
     * @returns {void}
     */
    function ensureLayers() {
        if (!pickerEl) {
            pickerEl = document.createElement('div');
            pickerEl.className = 'cr-picker';
            pickerEl.hidden = true;
            document.body.appendChild(pickerEl);
        }

        if (!namesEl) {
            namesEl = document.createElement('div');
            namesEl.className = 'cr-names';
            namesEl.hidden = true;
            document.body.appendChild(namesEl);
        }
    }

    /**
     * 把浮層擺到觸發元素附近，並夾回視窗內
     *
     * ⚠ 夾邊界不能省：最右邊那一則留言的 chip 會讓浮層跑出畫面右側，
     * 而 `position: fixed` 不會自己捲回來。
     *
     * @param {HTMLElement} layer
     * @param {HTMLElement} anchor
     * @returns {void}
     */
    function positionLayer(layer, anchor) {
        var rect = anchor.getBoundingClientRect();

        layer.hidden = false;

        /*
         * ⚠⚠ **量之前先把它停到左上角。**
         * 浮層有 `max-width: min(320px, 100vw - 16px)`，所以**它的寬度取決於
         * 自己現在在哪裡** —— 貼著視窗右緣時會被擠窄。在舊位置上量到的是
         * 舊寬度，拿去算新位置就會差那幾 px，390px 實測的症狀是展開「更多」
         * 之後右緣剛好貼齊視窗邊、夾制等於沒作用。
         *
         * 先歸位再量，量到的就是最終寬高，一次就對。
         */
        layer.style.left = '8px';
        layer.style.top = '8px';

        /*
         * ⚠ 用 `getBoundingClientRect()` 不要用 `offsetWidth`／`offsetHeight`
         * —— 後者是四捨五入過的整數，小數被吃掉之後夾制會差一兩個 px。
         */
        var box = layer.getBoundingClientRect();
        var vw = window.innerWidth;
        var vh = window.innerHeight;

        // 預設往上開；上面放不下就改成往下
        var top = rect.top - box.height - 8;

        if (top < 8) { top = rect.bottom + 8; }

        /*
         * ⚠⚠ **上下也要夾，不能只夾左右。** 390×844 實測：展開「更多」之後
         * 往下開的表情盤會長到 896px（視窗只有 844），底下那排表情整個
         * 看不到也捲不到 —— `position: fixed` 不會跟著頁面捲動。
         *
         * ⚠ `Math.max(8, ...)` 放在外層：浮層真的比視窗還高時，
         * 讓它貼齊上緣（至少看得到開頭），而不是被推成負數跑出畫面上方。
         */
        layer.style.left = Math.max(8, Math.min(rect.left, vw - box.width - 8)) + 'px';
        layer.style.top = Math.max(8, Math.min(top, vh - box.height - 8)) + 'px';
    }

    /**
     * @returns {void}
     */
    function closeLayers() {
        if (pickerEl) { pickerEl.hidden = true; }
        if (namesEl) { namesEl.hidden = true; }
        pickerTarget = null;
        pickerAnchor = null;
    }

    /**
     * 誰按了這個表情
     *
     * @param {HTMLElement} chip
     * @returns {void}
     */
    function openNames(chip) {
        ensureLayers();

        var users = chip.dataset.users || '';

        // 理論上不會是空的（有 chip 就代表有人按過），但資料不一致時要講得出話
        namesEl.innerHTML = '<span class="cr-names__emoji">' + escapeHtml(chip.dataset.emoji) + '</span>'
            + '<span class="cr-names__list">' + escapeHtml(users || config.labels.nobody || '') + '</span>';

        positionLayer(namesEl, chip);
    }

    /**
     * 表情盤
     *
     * ⚠ 「更多」是**展開**不是換頁：常用那六個要留在原位，
     * 不然展開之後手指得重新找一次。
     *
     * @param {HTMLElement} addBtn
     * @returns {void}
     */
    function openPicker(addBtn) {
        ensureLayers();

        pickerTarget = addBtn.closest('.cr-reactions');
        pickerAnchor = addBtn;

        var html = '<div class="cr-picker__row">';

        config.quick.forEach(function (e) {
            html += '<button type="button" class="cr-picker__item js-cr-pick" data-emoji="' + escapeHtml(e) + '">' + escapeHtml(e) + '</button>';
        });

        html += '</div>';
        html += '<button type="button" class="cr-picker__more js-cr-more">' + escapeHtml(config.labels.more || '') + ' <i class="fas fa-chevron-down"></i></button>';
        html += '<div class="cr-picker__all" hidden>';

        config.all.forEach(function (e) {
            html += '<button type="button" class="cr-picker__item js-cr-pick" data-emoji="' + escapeHtml(e) + '">' + escapeHtml(e) + '</button>';
        });

        html += '</div>';

        pickerEl.innerHTML = html;
        positionLayer(pickerEl, addBtn);
    }

    /**
     * 送出一次 toggle
     *
     * ⚠ **成功之後整列重畫**：後端回的是那則留言全部的回應，所以別人同時
     * 按的那幾個也會一起更新。只改自己那一顆的話，數字會差一個而且會一直差。
     *
     * ⚠ 失敗時**不要自己把畫面改回去** —— 根本就沒改過（這裡不做樂觀更新）。
     * 樂觀更新在這裡沒有價值：一次 toggle 的往返很短，而猜錯了反而會看到
     * 數字跳一下又跳回來。
     *
     * @param {number} commentId
     * @param {string} emoji
     * @param {HTMLElement} row 那一則的 .cr-reactions
     * @returns {void}
     */
    function send(commentId, emoji, row) {
        $(row).addClass('is-busy');

        $.ajax({
            url: '/admin/task-board/ajax-toggle-reaction/' + commentId,
            method: 'POST',
            headers: { 'X-CSRF-TOKEN': config.csrfToken },
            contentType: 'application/json',
            data: JSON.stringify({ emoji: emoji })
        }).done(function (body) {
            var list = (body && body.data) || body || [];

            $(row).replaceWith(rowHtml(list, commentId));
            // 換掉的是整個節點，事件要重綁（這支本來就是每次重畫都重綁）
            bind($('#panel-comments'));
        }).fail(function (xhr) {
            $(row).removeClass('is-busy');

            var message = (xhr.responseJSON && xhr.responseJSON.message) || config.labels.failed || '';

            if (typeof config.onError === 'function') { config.onError(message); }
        }).always(function () {
            closeLayers();
        });
    }

    /**
     * 綁事件
     *
     * ⚠⚠ **委派綁在 `$container` 上，不要綁 `document`。**
     * 留言面板每次 `loadPanel()` 都整個重建，綁 document 的話會一次一次
     * 累積，按一下就送出好幾次請求 —— 這正是
     * bugfix/2026-09-08-task-comment-emoji-duplicate 的成因，
     * 那次踩在同一塊面板的表情選擇器上。
     *
     * ⚠ 每次重畫都會再呼叫一次，所以一律 `.off()` 再 `.on()`。
     *
     * @param {jQuery} $container 留言列表的容器（#panel-comments）
     * @returns {void}
     */
    function bind($container) {
        if (!$container || !$container.length) { return; }

        ensureLayers();

        // ── 點 chip ＝ 加入／收回 ──
        $container.off('click.tcr').on('click.tcr', '.js-cr-reaction', function (e) {
            e.preventDefault();

            // 長按剛觸發過的話，放開手指時瀏覽器仍會補一個 click —— 要吃掉
            if (this.dataset.longPressed === '1') {
                this.dataset.longPressed = '';
                return;
            }

            var row = this.closest('.cr-reactions');

            if ($(row).hasClass('is-busy')) { return; }

            send(row.dataset.commentId, this.dataset.emoji, row);
        });

        // ── 點「＋」＝ 打開表情盤 ──
        $container.on('click.tcr', '.js-cr-reaction-add', function (e) {
            e.preventDefault();
            e.stopPropagation();

            var same = pickerTarget === this.closest('.cr-reactions');

            closeLayers();

            // 再按一次同一顆就是收起來
            if (!same) { openPicker(this); }
        });

        // ── 滑過 chip ＝ 看誰按的（桌機）──
        $container.on('mouseenter.tcr', '.js-cr-reaction', function () {
            openNames(this);
        }).on('mouseleave.tcr', '.js-cr-reaction', function () {
            if (namesEl) { namesEl.hidden = true; }
        });

        bindLongPress($container);
        bindGlobal();
    }

    /**
     * 長按 chip ＝ 看誰按的（手機）
     *
     * ⚠ 手機沒有 hover。只做 hover 的話，「看得到誰按的什麼表情」這件事
     * 在手機上等於沒做 —— 而那正是這次需求的重點。
     *
     * ⚠ 手勢的三個數字照 telegram-chat 那套（800ms / 10px / 震動 50ms）。
     *
     * @param {jQuery} $container
     * @returns {void}
     */
    function bindLongPress($container) {
        var timer = null;
        var startX = 0;
        var startY = 0;
        var target = null;

        $container.on('touchstart.tcr', '.js-cr-reaction', function (e) {
            var touch = e.originalEvent.touches[0];

            target = this;
            startX = touch.clientX;
            startY = touch.clientY;
            this.dataset.longPressed = '';

            timer = setTimeout(function () {
                timer = null;

                if (!target) { return; }

                // 標記起來，放開手指時那個補發的 click 才不會順便 toggle
                target.dataset.longPressed = '1';

                if (navigator.vibrate) { navigator.vibrate(VIBRATE_MS); }

                openNames(target);
            }, LONG_PRESS_MS);
        });

        $container.on('touchmove.tcr', '.js-cr-reaction', function (e) {
            if (!timer) { return; }

            var touch = e.originalEvent.touches[0];

            // 捲動中不該觸發長按
            if (Math.abs(touch.clientX - startX) > MOVE_THRESHOLD
                || Math.abs(touch.clientY - startY) > MOVE_THRESHOLD) {
                clearTimeout(timer);
                timer = null;
                target = null;
            }
        });

        $container.on('touchend.tcr touchcancel.tcr', '.js-cr-reaction', function () {
            if (timer) { clearTimeout(timer); timer = null; }

            target = null;
        });
    }

    /**
     * 全域的關閉時機
     *
     * ⚠ 捲動時要關掉：浮層是 `position: fixed`，不關的話它會留在原地
     * 而底下的 chip 已經捲走了，看起來像黏在畫面上的垃圾。
     *
     * ⚠ 綁 document 的這幾條用具名 namespace 並先 `off` —— 這支的 `bind()`
     * 每次重畫都會被呼叫到，不先解掉就會一路累積（跟上面同一個坑）。
     *
     * @returns {void}
     */
    function bindGlobal() {
        $(document).off('click.tcrOutside').on('click.tcrOutside', function (e) {
            if ($(e.target).closest('.cr-picker, .js-cr-reaction-add').length) { return; }

            closeLayers();
        });

        /*
         * ⚠ 捲動事件**不會冒泡**，所以 jQuery 的 `$(document).on('scroll')`
         * 接不到留言面板內部的捲動 —— 一定要用原生的捕獲階段。
         */
        document.removeEventListener('scroll', closeLayers, true);
        document.addEventListener('scroll', closeLayers, true);

        window.removeEventListener('resize', closeLayers);
        window.addEventListener('resize', closeLayers);

        // 表情盤：選一個
        $(document).off('click.tcrPick').on('click.tcrPick', '.js-cr-pick', function (e) {
            e.preventDefault();

            if (!pickerTarget) { return; }

            send(pickerTarget.dataset.commentId, this.dataset.emoji, pickerTarget);
        });

        // 表情盤：展開完整清單
        $(document).off('click.tcrMore').on('click.tcrMore', '.js-cr-more', function (e) {
            e.preventDefault();

            var all = pickerEl.querySelector('.cr-picker__all');

            if (!all) { return; }

            all.hidden = !all.hidden;
            $(this).toggleClass('is-open', !all.hidden);

            /*
             * ⚠ **展開之後一定要重新定位。** 座標是打開的當下算的（往上開），
             * 多了 69 個表情之後高度翻好幾倍，浮層會往下長出去蓋住留言、
             * 或整個掉到視窗外面。收起來時同理要縮回去。
             */
            if (pickerAnchor) { positionLayer(pickerEl, pickerAnchor); }
        });
    }

    return {
        init: init,
        rowHtml: rowHtml,
        bind: bind
    };
})();
