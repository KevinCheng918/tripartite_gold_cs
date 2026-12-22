/**
 * 團隊統計（團隊管理 → 團隊統計）
 *
 * 三個分頁（打卡報表／請假與異動／超時提醒統計）各自一組「起訖日期 ＋ 快捷鈕」，
 * 版面與行為比照補點紀錄。篩選列的 markup 在
 * `resources/views/admin/report/partials/period-bar.blade.php`，
 * 樣式在 `public/css/report.css`。
 *
 * ⚠ **數字一律由後端算**，這裡只負責畫。打卡報表與超時統計的統計邏輯
 * 跟 Telegram 通知共用同一支 Service —— 前端再算一次就會有兩套答案。
 * **2026-12-22 加的重點帶也吃後端的 `totals`，不是拿列表加總。**
 *
 * ⚠ 快捷鈕走共用的 `window.DateRange`（common.js），不要自己算週一是哪天：
 * 補點紀錄、財務、這一頁各寫一份的話，「本週」遲早會有三種答案。
 *
 * 權限與語系由 #report-app 的 data-* 帶進來。
 */
$(function () {
    var root = document.getElementById('report-app');
    if (!root) { return; }

    var i18n = JSON.parse(root.dataset.i18n);
    var canAttendance = root.dataset.canAttendance === '1';
    var canRemind = root.dataset.canRemind === '1';
    var canShiftChange = root.dataset.canShiftChange === '1';
    var canDetail = root.dataset.canDetail === '1';
    var canHandle = root.dataset.canHandle === '1';
    var csrfToken = $('meta[name="csrf-token"]').attr('content');

    /*
     * 「標記為已處理」之後要把那一列換掉，所以得記住現在看的是哪一段。
     * 期間是 bindPeriod() 裡的 closure，從外面拿不到。
     */
    var remindRange = null;
    var pendingTicketId = null;

    /**
     * 代入語系字串的參數（:name 這類）
     *
     * @param {string} template
     * @param {Object} params
     * @returns {string}
     */
    function trans(template, params) {
        var text = template || '';

        Object.keys(params || {}).forEach(function (key) {
            text = text.split(':' + key).join(params[key]);
        });

        return text;
    }

    /**
     * @param {string} value
     * @returns {string}
     */
    function escapeHtml(value) {
        return $('<span>').text(value === null || value === undefined ? '' : value).html();
    }

    /**
     * @param {string} url
     * @param {Object} [options] fetch 選項。查詢不用帶，「標記為已處理」要帶 method: 'PUT'
     * @returns {Promise}
     */
    function apiFetch(url, options) {
        options = options || {};
        options.credentials = 'same-origin';
        options.headers = Object.assign({
            'X-CSRF-TOKEN': csrfToken,
            'Content-Type': 'application/json',
            Accept: 'application/json'
        }, options.headers || {});

        return fetch(url, options).then(function (response) {
            // session 過期交給 AuthGuard 統一處理，理由見 public/js/common.js
            var intercepted = window.AuthGuard && window.AuthGuard.intercept(response);

            if (intercepted) { return intercepted; }

            return response.json().then(function (body) {
                if (!response.ok) { throw body; }

                return body;
            });
        });
    }

    /**
     * 把後端的驗證錯誤挑一句出來顯示
     *
     * 422 的 body 是 `{message, errors: {end: ['…']}}`。直接用 `message`
     * 拿到的是 Laravel 那句「給定的資料無效」，對使用者沒有意義 ——
     * 要的是 errors 裡那一句（期間太長、結束日早於開始日）。
     *
     * @param {Object} body
     * @param {string} [fallback] 沒有任何訊息時要顯示的字，預設是「載入失敗」
     * @returns {string}
     */
    function errorText(body, fallback) {
        var errors = body && body.errors;

        if (errors) {
            var first = Object.keys(errors)[0];

            if (first && errors[first] && errors[first].length) {
                return errors[first][0];
            }
        }

        return (body && body.message) || fallback || i18n.msg.load_failed;
    }

    /**
     * 空狀態那一列
     *
     * @param {number} colspan
     * @returns {string}
     */
    function emptyRow(colspan) {
        return '<tr><td colspan="' + colspan + '" class="table-empty">' +
            '<i class="fas fa-inbox"></i>' + escapeHtml(i18n.empty) + '</td></tr>';
    }

    /**
     * 重點帶（2026-12-22 改版）
     *
     * 需求方：「資訊有點雜亂，反而不好看到重點」。每個分頁最上面一排整期合計。
     *
     * ⚠⚠ **數字一律由後端算**（Service 的 `totals`），這裡只負責畫。
     * 拿列表自己加總的話，同一份報表會有兩套答案 —— 跟檔頭那條規則同一件事。
     *
     * ⚠ `alert` 只在 **> 0 時**才轉紅。永遠紅著的話紅色就不再是訊號，
     * 而這是全頁唯一的強調色，重點能不能浮出來全靠它。
     *
     * ⚠ `text` 與 `sub` 是**已經組好的字串**（語系檔的 `:n 次` 之類），
     * 不會再跑一次 escape —— 跟表格那邊的 `numCell()` 一樣是信任語系檔。
     *
     * @param {string} elId 容器 id
     * @param {Array<{icon: string, label: string, value: number, text: ?string, sub: ?string, alert: ?boolean}>} items
     * @returns {void}
     */
    function renderMetrics(elId, items) {
        var el = document.getElementById(elId);

        if (!el) { return; }

        el.innerHTML = items.map(function (item) {
            /*
             * ⚠ `|| 0` 不能省：後端少給一個 key 的話 `Number(undefined)` 是 NaN，
             * 而 NaN 既不等於 0（不會壓淡）也不大於 0（不會轉紅），
             * 最後會把「NaN」四個字印在畫面上。合計全是計數與天數，
             * 一律退回 0 是安全的。
             */
            var value = Number(item.value) || 0;
            var css = 'rp-metric';

            if (item.alert && value > 0) { css += ' is-alert'; }

            if (value === 0) { css += ' is-zero'; }

            return '<div class="' + css + '">' +
                '<span class="rp-metric__label"><i class="fas ' + item.icon + '"></i>' +
                escapeHtml(item.label) + '</span>' +
                '<b class="rp-metric__value">' + (item.text || value) +
                (item.sub ? '<span class="rp-metric__sub">' + item.sub + '</span>' : '') +
                '</b></div>';
        }).join('');
    }

    /**
     * 數字欄：**0 壓淡、非 0 維持墨色**
     *
     * 這是解決「滿頁都是 0、重點掃不出來」最直接的手法，而且不需要新顏色
     * （`.rp-zero` 用的是 opacity，見 public/css/report.css）。
     *
     * ⚠ 判斷用的是 `raw`（原始數字），不是顯示文字 —— 顯示的是
     * 「0 分鐘」這種組好的字串，拿它去判斷永遠不會等於 0。
     *
     * ⚠ `text` 與 `sub` **不會被 escape**：它們是語系檔組出來的字串或
     * `leaveTypeText()` 那種已經含標籤的 HTML。要放使用者輸入的內容時
     * 請自己先 `escapeHtml()`。
     *
     * ⚠ `alert` 是給「非 0 就該被看見」的欄位用的（目前只有曠工）。
     * **0 永遠走 `rp-zero`，`alert` 只在非 0 時才生效** —— 跟重點帶同一條原則。
     *
     * ⚠ 參數用 options 物件而不是一路往後加：這支有 text／sub／extra／alert
     * 四種可選，位置參數會寫出 `numCell(n, null, null, null, true)` 這種
     * 看不出在講什麼的呼叫。
     *
     * @param {number} raw 用來判斷是不是 0 的原始數字
     * @param {?{text: ?string, sub: ?string, extra: ?string, alert: ?boolean}} [options]
     *        text  顯示文字，省略時直接印 raw
     *        sub   次要資訊（遲到分鐘數、請假時數），會自己包一層 `.cell-stack__sub`
     *        extra 已經自己包好標籤的補充（`leaveTypeText()` 回的那一行假別），
     *              原樣接在 sub 後面 —— 包第二層會多縮排一次
     *        alert 非 0 時標紅
     * @returns {string}
     */
    function numCell(raw, options) {
        options = options || {};

        var css = 'col-num';

        if (Number(raw) === 0) {
            css += ' rp-zero';
        } else if (options.alert) {
            css += ' rp-alert';
        }

        return '<td class="' + css + '">' + (options.text || raw) +
            (options.sub ? '<div class="cell-stack__sub">' + options.sub + '</div>' : '') +
            (options.extra || '') + '</td>';
    }

    /**
     * 載入失敗時塞進面板的那段紅字
     *
     * ⚠ 要自己帶內距：它取代的是表格，而內距本來是表格的 cell padding 給的，
     * 少了的話那行字會貼在面板邊框上。
     *
     * ⚠ 刻意**不**收 `fallback`（`errorText()` 那個第二參數）—— 三個載入失敗
     * 的 catch 都是用預設的「載入失敗」。開一個沒人傳的參數只會讓後來的人
     * 以為它有用途。真要客製化訊息時再加，那時候才知道該長什麼樣。
     *
     * @param {Object} body 後端回的 JSON
     * @returns {string}
     */
    function errorBlock(body) {
        return '<p class="rp-panel__body text-danger mb-0">' +
            escapeHtml(errorText(body)) + '</p>';
    }

    /**
     * 顯示訊息（不用 alert）
     *
     * @param {string} message
     * @returns {void}
     */
    function showMessage(message) {
        var modalEl = document.getElementById('modal-report-msg');

        if (!modalEl) { return; }

        modalEl.querySelector('.modal-body').textContent = message;
        new bootstrap.Modal(modalEl).show();
    }

    /**
     * 綁一組「起訖日期 ＋ 快捷鈕 ＋ 查詢」
     *
     * 兩個分頁的互動一模一樣，只有 id 前綴與要呼叫的載入函式不同。
     *
     * @param {string} prefix 元素 id / class 的前綴（att、rmd）
     * @param {Function} load 查詢函式，收 (from, to)
     * @param {{from: string, to: string}} preset 預設帶入的期間
     * @returns {void}
     */
    function bindPeriod(prefix, load, preset) {
        var from = document.getElementById(prefix + '-date-from');
        var to = document.getElementById(prefix + '-date-to');

        function search() {
            load(from.value, to.value);
        }

        document.querySelectorAll('.js-' + prefix + '-range').forEach(function (btn) {
            btn.addEventListener('click', function () {
                var build = window.DateRange[btn.dataset.range];

                // data-range 打錯字時安靜跳過，不要讓整頁的 JS 掛掉
                if (typeof build !== 'function') { return; }

                var range = build();
                from.value = range.from;
                to.value = range.to;

                // 快捷鈕按下去直接查，省掉再按一次「查詢」
                search();
            });
        });

        document.querySelector('.js-' + prefix + '-search').addEventListener('click', search);

        // Enter 也要能查 —— 改完日期的下一個動作就是查，手不該被迫離開鍵盤
        [from, to].forEach(function (input) {
            input.addEventListener('keydown', function (e) {
                if (e.key === 'Enter') { search(); }
            });
        });

        from.value = preset.from;
        to.value = preset.to;
        search();
    }

    // ===== 請假與異動（需求方 2026-12-16）=====

    /**
     * @param {string} from Y-m-d
     * @param {string} to Y-m-d
     * @returns {void}
     */
    function loadShiftChange(from, to) {
        apiFetch('/admin/report/ajax-shift-change?start=' + from + '&end=' + to)
            .then(renderShiftChange)
            .catch(function (body) {
                document.getElementById('sc-range').textContent = '';
                document.getElementById('sc-metrics').innerHTML = '';
                document.getElementById('sc-summary').innerHTML = '';
                document.getElementById('sc-detail').innerHTML = errorBlock(body);
            });
    }

    /**
     * 狀態徽章
     *
     * ⚠ 請假、代班、換班**共用同一組狀態碼**（0 待審／1 核准／2 拒絕／
     * 3 撤銷）—— 代班那邊的兩道狀態已經由後端合成一個，前端不該再
     * 複製「兩道都過才算成立」那條規則。
     *
     * @param {number} status
     * @returns {string}
     */
    function shiftChangeStatus(status) {
        var map = {
            0: { text: i18n.sc_status_pending, css: 'bg-warning text-dark' },
            1: { text: i18n.sc_status_approved, css: 'bg-success' },
            2: { text: i18n.sc_status_rejected, css: 'bg-danger' },
            3: { text: i18n.sc_status_cancelled, css: 'bg-secondary' }
        };
        var hit = map[status] || { text: '-', css: 'bg-secondary' };

        return '<span class="badge ' + hit.css + '">' + escapeHtml(hit.text) + '</span>';
    }

    /**
     * 請假的「幾天／幾小時」
     *
     * ⚠ 整天假講「天」、時段假講「小時」，**兩者不互換** ——
     * 一天幾小時取決於班別，硬換會得到一個誰都不認得的數字
     * （跟 `AttendanceService::summariseLeaves()` 同一條原則）。
     *
     * @param {Object} row
     * @returns {string}
     */
    function leaveAmount(row) {
        if (row.is_full_day) {
            var days = Math.round((new Date(row.end_date) - new Date(row.start_date)) / 86400000) + 1;

            return trans(i18n.sc_unit_day, { value: days });
        }

        return trans(i18n.sc_unit_hour, { value: (row.minutes / 60).toFixed(1) });
    }

    /**
     * @param {Object} body
     * @returns {void}
     */
    function renderShiftChange(body) {
        var range = body.range || {};
        var totals = body.totals || {};
        document.getElementById('sc-range').textContent = range.start + ' ～ ' + range.end;

        /*
         * ⚠⚠ **重點帶裡混了兩種口徑，標籤已經在語系檔寫明。**
         * 請假／代班／換班只算已核准（對得起彙總表），待審核則三種異動全算
         * （對得起明細表）—— 跟彙總與明細本來就不一樣是同一回事。
         */
        renderMetrics('sc-metrics', [
            { icon: 'fa-users', label: i18n.kpi_people, value: totals.people },
            {
                icon: 'fa-umbrella-beach',
                label: i18n.sc_kpi_leave,
                value: totals.leave_days,
                text: trans(i18n.sc_unit_day, { value: totals.leave_days }),
                sub: trans(i18n.sc_unit_hour, { value: totals.leave_hours })
            },
            {
                icon: 'fa-hands-helping',
                label: i18n.sc_kpi_cover,
                value: totals.cover_count,
                text: trans(i18n.unit_case, { n: totals.cover_count })
            },
            {
                icon: 'fa-exchange-alt',
                label: i18n.sc_kpi_swap,
                value: totals.swap_count,
                text: trans(i18n.unit_case, { n: totals.swap_count })
            },
            {
                icon: 'fa-hourglass-half',
                label: i18n.sc_kpi_pending,
                value: totals.pending,
                text: trans(i18n.unit_case, { n: totals.pending }),
                // 沒人審的單是現在要行動的事 —— 全頁唯一的紅色留給它
                alert: true
            }
        ]);

        // ── 彙總（只算已核准）──
        var summaryRows = (body.summary || []).map(function (r) {
            return '<tr>' +
                '<td><span class="cell-stack__main">' + escapeHtml(r.name) + '</span></td>' +
                numCell(r.leave_days, {
                    text: trans(i18n.sc_unit_day, { value: r.leave_days }),
                    sub: trans(i18n.sc_unit_hour, { value: r.leave_hours })
                }) +
                numCell(r.cover_requested) +
                numCell(r.cover_served) +
                numCell(r.swap_started) +
                numCell(r.swap_received) +
                '</tr>';
        }).join('');

        document.getElementById('sc-summary').innerHTML =
            '<table class="table table-hover align-middle data-table"><thead><tr>' +
            '<th>' + escapeHtml(i18n.sc_user) + '</th>' +
            '<th class="col-num">' + escapeHtml(i18n.sc_leave_days) + '</th>' +
            '<th class="col-num">' + escapeHtml(i18n.sc_cover_requested) + '</th>' +
            '<th class="col-num">' + escapeHtml(i18n.sc_cover_served) + '</th>' +
            '<th class="col-num">' + escapeHtml(i18n.sc_swap_started) + '</th>' +
            '<th class="col-num">' + escapeHtml(i18n.sc_swap_received) + '</th>' +
            '</tr></thead><tbody>' + (summaryRows || emptyRow(6)) + '</tbody></table>';

        /*
         * ── 明細（全部狀態）──
         *
         * ⚠ 三種異動合成同一張表，用「類型」欄區分 —— 分成三張表的話，
         * 主管要看「12/05 那天到底發生什麼事」得左右比對三次。
         */
        var detail = [];

        (body.leaves || []).forEach(function (r) {
            detail.push({
                /*
                 * ⚠ 跨日的假要把**訖日一起印**：只印 `start_date` 的話，
                 * 旁邊寫著「4 天」卻看不出來是請到哪一天 ——
                 * 而跨月的假（12/30～1/2）正是最需要看清楚的那種。
                 */
                date: r.end_date && r.end_date !== r.start_date
                    ? (r.start_date + ' ～ ' + r.end_date)
                    : r.start_date,
                sort: r.start_date + '-1-' + r.id,
                kind: i18n.sc_kind_leave,
                who: r.user,
                counterpart: '-',
                amount: leaveAmount(r),
                status: r.status,
                reviewer: r.reviewer
            });
        });

        (body.covers || []).forEach(function (r) {
            detail.push({
                date: r.date,
                sort: (r.date || '') + '-2-' + r.id,
                kind: i18n.sc_kind_cover,
                who: r.requester,
                counterpart: r.cover_user,
                amount: '-',
                status: r.status,
                reviewer: null
            });
        });

        (body.swaps || []).forEach(function (r) {
            detail.push({
                date: r.from_date,
                sort: (r.from_date || '') + '-3-' + r.id,
                kind: i18n.sc_kind_swap,
                who: r.requester,
                counterpart: r.target,
                amount: r.to_date ? (r.from_date + ' ⇄ ' + r.to_date) : '-',
                status: r.status,
                reviewer: null
            });
        });

        // ⚠ 用日期排而不是照三個陣列的順序 —— 否則請假會全部擠在最前面
        detail.sort(function (a, b) { return a.sort < b.sort ? -1 : (a.sort > b.sort ? 1 : 0); });

        var detailRows = detail.map(function (r) {
            return '<tr>' +
                '<td>' + escapeHtml(r.date || '-') + '</td>' +
                '<td>' + escapeHtml(r.kind) + '</td>' +
                '<td>' + escapeHtml(r.who) + '</td>' +
                '<td>' + escapeHtml(r.counterpart) + '</td>' +
                '<td>' + r.amount + '</td>' +
                '<td>' + shiftChangeStatus(r.status) + '</td>' +
                '<td>' + escapeHtml(r.reviewer || '-') + '</td>' +
                '</tr>';
        }).join('');

        document.getElementById('sc-detail').innerHTML =
            '<table class="table table-hover align-middle data-table"><thead><tr>' +
            '<th>' + escapeHtml(i18n.sc_date) + '</th>' +
            '<th>' + escapeHtml(i18n.sc_kind) + '</th>' +
            '<th>' + escapeHtml(i18n.sc_who) + '</th>' +
            '<th>' + escapeHtml(i18n.sc_counterpart) + '</th>' +
            '<th>' + escapeHtml(i18n.sc_amount) + '</th>' +
            '<th>' + escapeHtml(i18n.sc_status) + '</th>' +
            '<th>' + escapeHtml(i18n.sc_reviewer) + '</th>' +
            '</tr></thead><tbody>' + (detailRows || emptyRow(7)) + '</tbody></table>';
    }

    // ===== 打卡報表 =====

    /**
     * @param {string} from Y-m-d
     * @param {string} to Y-m-d
     * @returns {void}
     */
    function loadAttendance(from, to) {
        apiFetch('/admin/report/ajax-attendance?start=' + from + '&end=' + to)
            .then(renderAttendance)
            .catch(function (body) {
                document.getElementById('att-range').textContent = '';
                document.getElementById('att-hint').textContent = '';
                document.getElementById('att-metrics').innerHTML = '';
                document.getElementById('att-table').innerHTML = errorBlock(body);
            });
    }

    function renderAttendance(body) {
        var range = body.range || {};
        var totals = body.totals || {};
        document.getElementById('att-range').textContent = range.start + ' ～ ' + range.end;

        renderMetrics('att-metrics', [
            { icon: 'fa-users', label: i18n.kpi_people, value: totals.people },
            {
                icon: 'fa-clock',
                label: i18n.att_late,
                value: totals.late_count,
                text: trans(i18n.unit_times, { n: totals.late_count }),
                sub: trans(i18n.unit_min, { n: totals.late_minutes })
            },
            {
                icon: 'fa-running',
                label: i18n.att_early,
                value: totals.early_count,
                text: trans(i18n.unit_times, { n: totals.early_count }),
                sub: trans(i18n.unit_min, { n: totals.early_minutes })
            },
            {
                icon: 'fa-user-slash',
                label: i18n.att_absent,
                value: totals.absent_count,
                text: trans(i18n.unit_times, { n: totals.absent_count }),
                // 曠工是這張報表唯一需要立刻處理的事，全頁唯一的紅色留給它
                alert: true
            },
            {
                icon: 'fa-umbrella-beach',
                label: i18n.att_leave,
                value: totals.leave_days,
                text: trans(i18n.unit_day, { n: totals.leave_days })
            },
            {
                icon: 'fa-moon',
                label: i18n.att_overtime,
                value: totals.overtime_minutes,
                text: trans(i18n.unit_min, { n: totals.overtime_minutes })
            }
        ]);

        var rows = (body.rows || []).map(function (r) {
            // 只有看得到出勤明細的人，那一列才做成可點
            var clickable = canDetail ? ' class="js-att-row" style="cursor:pointer"' : '';

            return '<tr' + clickable + ' data-user-id="' + r.user_id + '">' +
                '<td><span class="cell-stack__main">' + escapeHtml(r.name) + '</span></td>' +
                /*
                 * ⚠ 「正常」原本是獨立一欄，2026-12-22 併成出勤天數的次要行
                 * （九欄 → 八欄）。兩個數字講的是同一件事（出勤了幾天、
                 * 其中幾天是正常的），拆兩欄等於要主管自己在腦中相減。
                 */
                numCell(r.total_days, { sub: escapeHtml(i18n.att_normal) + ' ' + r.normal_days }) +
                numCell(r.late_count, { sub: trans(i18n.unit_min, { n: r.late_minutes }) }) +
                numCell(r.early_count, { sub: trans(i18n.unit_min, { n: r.early_minutes }) }) +
                /*
                 * ⚠ 整張表只有這一欄會上色。曠工不是「數字比較大」而是
                 * 「有一天沒來」—— 主管掃這張表就是在找它。
                 * 重點帶已經給了總數，這裡回答的是「是誰」。
                 */
                numCell(r.absent_count, { alert: true }) +
                numCell(r.amend_count) +
                numCell(r.leave_days, {
                    text: trans(i18n.unit_day, { n: r.leave_days }),
                    sub: trans(i18n.unit_hour, { n: r.leave_hours }),
                    // 哪幾種假、各幾小時（需求方 2026-11-05）
                    extra: leaveTypeText(r.leave_by_type)
                }) +
                numCell(r.overtime_minutes, { text: trans(i18n.unit_min, { n: r.overtime_minutes }) }) +
                '</tr>';
        }).join('');

        document.getElementById('att-table').innerHTML =
            '<table class="table table-hover align-middle data-table"><thead><tr>' +
            '<th>' + escapeHtml(i18n.att_user) + '</th>' +
            '<th class="col-num">' + escapeHtml(i18n.att_days) + '</th>' +
            '<th class="col-num">' + escapeHtml(i18n.att_late) + '</th>' +
            '<th class="col-num">' + escapeHtml(i18n.att_early) + '</th>' +
            '<th class="col-num">' + escapeHtml(i18n.att_absent) + '</th>' +
            '<th class="col-num">' + escapeHtml(i18n.att_amend) + '</th>' +
            '<th class="col-num">' + escapeHtml(i18n.att_leave) + '</th>' +
            '<th class="col-num">' + escapeHtml(i18n.att_overtime) + '</th>' +
            '</tr></thead><tbody>' + (rows || emptyRow(8)) + '</tbody></table>';

        document.getElementById('att-hint').textContent = canDetail ? i18n.att_detail_hint : '';

        /*
         * 點某一列進出勤明細時，**要把目前看的是哪個月一起帶過去**。
         *
         * ⚠⚠ 不帶的話明細頁會 fallback 成 `now()->format('Y-m')`
         * （見 `AttendanceController::detail()`）—— 於是「報表選上月 →
         * 點進去看到的卻是本月」。2026-12-01 需求方回報的就是這個。
         *
         * ⚠ 取 `range.start` 的月份，而且是用**後端實際採用的區間**
         * （`body.range`），不是輸入框裡的值 —— 沒選日期時輸入框是空的，
         * 但後端仍有預設區間。
         *
         * ⚠ 明細頁是**以月為單位**的（`getMonthlyRecords()`／
         * `getMonthlyTimeline()` 都吃 `Y-m`），所以跨月的區間
         * （例如「本週」11/30～12/06）只能挑一個月 —— 取開始那天的。
         * 要讓明細頁也能看任意區間是另一件事，不在這次範圍。
         */
        var month = (range.start || '').substring(0, 7);
        var monthQuery = month ? '?month=' + encodeURIComponent(month) : '';

        document.querySelectorAll('.js-att-row').forEach(function (row) {
            row.addEventListener('click', function () {
                window.location.href = '/admin/attendance/detail/' + row.dataset.userId + monthQuery;
            });
        });
    }

    /**
     * 請假欄底下那一行「特休 8 / 病假 4」
     *
     * 需求方 2026-11-05：「報表的打卡報表這邊請假也要註明。」
     *
     * ⚠ **沒有任何假別時回空字串**，不要印一行「—」：那一欄本來就常常是 0，
     * 每一列都掛一條空的次要資訊只會讓表格變吵。
     *
     * ⚠ 後端已經換算成小時了（`leave_by_type`），這裡不要再拿分鐘自己除 ——
     * 三個出口讀同一份，各算各的遲早有一邊小數位不一樣。
     *
     * @param {Object} byType 假別 => 小時
     * @returns {string}
     */
    function leaveTypeText(byType) {
        var parts = [];

        Object.keys(byType || {}).forEach(function (type) {
            var label = i18n['leave_' + type] || type;
            parts.push(escapeHtml(label) + ' ' + byType[type]);
        });

        if (!parts.length) { return ''; }

        return '<div class="cell-stack__sub">' + parts.join(' / ') + '</div>';
    }

    // ===== 超時提醒統計 =====

    /**
     * @param {string} from Y-m-d
     * @param {string} to Y-m-d
     * @returns {void}
     */
    function loadRemind(from, to) {
        remindRange = { from: from, to: to };

        apiFetch('/admin/report/ajax-remind?start=' + from + '&end=' + to)
            .then(renderRemind)
            .catch(function (body) {
                document.getElementById('rmd-range').textContent = '';
                document.getElementById('rmd-metrics').innerHTML = '';
                document.getElementById('rmd-body').innerHTML = errorBlock(body);
            });
    }

    function renderRemind(body) {
        var range = body.range || {};
        var summary = body.summary || {};

        document.getElementById('rmd-range').textContent = range.start === range.end
            ? range.start
            : range.start + ' ～ ' + range.end;

        /*
         * 重點帶取代了原本那一行文字摘要（2026-12-22 改版）。
         *
         * ⚠⚠ 「仍未處理」是整份報表最該被看到的數字 —— 被催了幾次是過程，
         * 還沒處理才是現在要行動的事。原本它是一句話裡的一段紅字，淹在
         * 「共 N 題被提醒、累計 N 次……」中間；現在它自己是一格。
         *
         * ⚠ 它 **> 0 才轉紅**，0 的時候是灰的。原本 0 會寫一句綠色的
         * 「都處理完了」—— 現在那個訊息由「仍未處理 0」本身表達，
         * 而且分得出「0 題未處理」與「這段沒資料」（後者連表格都是空的）。
         */
        renderMetrics('rmd-metrics', [
            { icon: 'fa-inbox', label: i18n.remind_kpi_tickets, value: summary.tickets || 0 },
            {
                icon: 'fa-bell',
                label: i18n.remind_kpi_times,
                value: summary.times || 0,
                text: trans(i18n.unit_times, { n: summary.times || 0 })
            },
            {
                icon: 'fa-angle-double-up',
                // 門檻是 config 給的（`ESCALATE_AT`），標籤要跟著它走，不要寫死 3
                label: trans(i18n.remind_kpi_escalated, { n: summary.escalate_at || 0 }),
                value: summary.escalated || 0
            },
            {
                icon: 'fa-exclamation-circle',
                label: i18n.remind_kpi_pending,
                value: summary.pending || 0,
                alert: true
            }
        ]);

        var ticketRows = (body.by_ticket || []).map(function (t) {
            // 還沒處理的整列標起來：badge 看得出是哪一題，底色與左側紅條讓人用掃的
            var rowClass = t.pending ? ' class="is-pending"' : '';
            var status = t.pending
                ? '<span class="badge bg-danger">' + escapeHtml(i18n.remind_pending_badge) + '</span>'
                : escapeHtml(t.status_label);

            /*
             * 只有還沒處理的那幾題有得按。已經結案的單再按一次，後端也只會回
             * 「剛剛已經被處理過了」—— 那顆按鈕擺在那裡只是誤導。
             */
            var action = canHandle
                ? '<td class="col-actions">' + (t.pending
                    ? '<button type="button" class="btn btn-sm btn-outline-secondary js-rmd-handle" data-id="' + t.id + '">' +
                        '<i class="fas fa-check me-1"></i>' + escapeHtml(i18n.remind_mark_handled) + '</button>'
                    : '') + '</td>'
                : '';

            return '<tr' + rowClass + '>' +
                '<td><span class="cell-stack__main">' + escapeHtml(t.question) + '</span></td>' +
                '<td>' + escapeHtml(t.group) + '</td>' +
                numCell(t.times, { text: trans(i18n.unit_times, { n: t.times }) }) +
                '<td>' + status + '</td>' +
                action +
                '</tr>';
        }).join('');

        var userRows = (body.by_user || []).map(function (u) {
            // name 是 null 代表那次提醒沒 tag 到任何人 —— 要看得出來，不能留白
            var name = u.name === null
                ? '<span class="text-muted">' + escapeHtml(i18n.remind_no_target) + '</span>'
                : '<span class="cell-stack__main">' + escapeHtml(u.name) + '</span>';

            return '<tr>' +
                '<td>' + name + '</td>' +
                numCell(u.times, { text: trans(i18n.unit_times, { n: u.times }) }) +
                numCell(u.tickets) +
                '</tr>';
        }).join('');

        /*
         * 兩塊面板（依題目／依人員）。
         *
         * ⚠ 原本是兩個 `h6` ＋ 兩張表直接疊在同一塊卡片裡 —— h6 比表頭還小，
         * 兩張表看起來是黏在一起的一大塊。各自成為面板之後，
         * 「這是兩件事」不必靠讀字就知道。
         *
         * ⚠ 「依人員不列主管以上」那句說明收進第二塊面板的 header 右側 ——
         * 它是在解釋那張表的口徑，掛在整頁最底下跟誰都搭不上。
         */
        document.getElementById('rmd-body').innerHTML =
            '<section class="rp-panel">' +
            '<header><h2 class="rp-panel__title"><i class="fas fa-list-ul"></i>' +
            escapeHtml(i18n.remind_by_ticket) + '</h2></header>' +
            '<div class="table-responsive">' +
            '<table class="table table-hover align-middle data-table"><thead><tr>' +
            '<th>' + escapeHtml(i18n.remind_question) + '</th>' +
            '<th>' + escapeHtml(i18n.remind_group) + '</th>' +
            '<th class="col-num">' + escapeHtml(i18n.remind_times) + '</th>' +
            '<th>' + escapeHtml(i18n.remind_status) + '</th>' +
            (canHandle ? '<th class="col-actions">' + escapeHtml(i18n.remind_action) + '</th>' : '') +
            '</tr></thead><tbody>' + (ticketRows || emptyRow(canHandle ? 5 : 4)) +
            '</tbody></table></div></section>' +

            '<section class="rp-panel">' +
            '<header><h2 class="rp-panel__title"><i class="fas fa-users"></i>' +
            escapeHtml(i18n.remind_by_user) + '</h2>' +
            '<p class="rp-panel__note"><i class="fas fa-info-circle me-1"></i>' +
            escapeHtml(i18n.remind_manager_note) + '</p></header>' +
            '<div class="table-responsive">' +
            '<table class="table table-hover align-middle data-table"><thead><tr>' +
            '<th>' + escapeHtml(i18n.remind_user) + '</th>' +
            '<th class="col-num">' + escapeHtml(i18n.remind_times) + '</th>' +
            '<th class="col-num">' + escapeHtml(i18n.remind_tickets) + '</th>' +
            '</tr></thead><tbody>' + (userRows || emptyRow(3)) +
            '</tbody></table></div></section>';
    }

    // ===== 標記為已處理 =====

    /**
     * 先問再做
     *
     * ⚠ 確認文字一定要講「不會回覆客人」：這顆只是把單結掉，
     * 按的人很容易以為系統會順便幫他回那位客人。
     *
     * @param {string} id
     * @returns {void}
     */
    function confirmHandle(id) {
        var modalEl = document.getElementById('modal-report-confirm');

        modalEl.querySelector('.modal-body').textContent = i18n.remind_confirm_mark;
        pendingTicketId = id;
        new bootstrap.Modal(modalEl).show();
    }

    /**
     * 重查目前這一段 —— 標記完要看到那一列真的變了
     *
     * @returns {void}
     */
    function reloadRemind() {
        if (!remindRange) { return; }

        loadRemind(remindRange.from, remindRange.to);
    }

    function runHandle() {
        if (!pendingTicketId) { return; }

        var id = pendingTicketId;
        pendingTicketId = null;

        bootstrap.Modal.getInstance(document.getElementById('modal-report-confirm')).hide();

        apiFetch('/admin/report/ajax-mark-handled/' + id, { method: 'PUT' })
            .then(function (body) {
                showMessage((body && body.message) || i18n.msg.ticket_handled);
                reloadRemind();
            })
            .catch(function (body) {
                // 422 的驗證錯誤要拿 errors 那一句，body.message 是 Laravel 的通用字串
                showMessage(errorText(body, i18n.msg.handle_failed));
                // 失敗也要重載：最常見的原因是別人剛在 Telegram 把它處理掉了
                reloadRemind();
            });
    }

    /*
     * 列表每次查詢都整個重畫，所以委派綁在不會被換掉的容器上 ——
     * 綁在每顆按鈕上會在重畫後失效，綁在 document 上則會累積
     * （見 bugfix/2026-09-08-task-comment-emoji-duplicate）。
     */
    var remindBody = document.getElementById('rmd-body');

    if (remindBody) {
        remindBody.addEventListener('click', function (event) {
            var btn = event.target.closest('.js-rmd-handle');

            if (btn) { confirmHandle(btn.dataset.id); }
        });
    }

    /*
     * ⚠⚠ **一定要先確認元素存在。**
     *
     * 這顆是「標記為已處理」的確認鈕，只出現在**超時提醒統計**那一段。
     * 2026-12-16 把出勤報表搬到「出勤管理」之後，那一頁有 `#report-app`
     * 卻沒有這顆按鈕 —— 不檢查的話這一行會丟
     * `Cannot read properties of null`，**整支 report.js 當場停掉**，
     * 連出勤報表也一起不會載入。
     */
    var confirmOk = document.getElementById('report-confirm-ok');

    if (confirmOk) {
        confirmOk.addEventListener('click', runHandle);
    }

    // ===== 啟動 =====

    /*
     * 打卡報表預設「這個月」（需求方 2026-11-01）。
     *
     * ⚠ 原本是「上週」，為了跟 Telegram 的週報對齊 —— 一進來看到的就是同仁
     * 剛收到的那一份。需求方決定改掉：**看報表的人是來看當期狀況的**，
     * 不是來複習已經發出去的通知。超時統計維持「昨天」（跟日報對齊）。
     *
     * ⚠ **刻意不記住上次選的期間**（需求方指定不要 localStorage）：
     * 記住的話，某次查了去年某個月之後，下次進來還是停在那裡，
     * 而畫面上不會有任何東西告訴你「這不是本月」。每次都回到本月比較安全。
     */
    if (canAttendance) {
        bindPeriod('att', loadAttendance, window.DateRange.thisMonth());
    }

    if (canRemind) {
        bindPeriod('rmd', loadRemind, window.DateRange.yesterday());
    }

    /*
     * 請假與異動預設「這個月」—— 跟打卡報表同一個期間（需求方 2026-12-16
     * 選了「照請假日期」的口徑，兩個分頁對照著看才有意義）。
     */
    if (canShiftChange) {
        bindPeriod('sc', loadShiftChange, window.DateRange.thisMonth());
    }
});
