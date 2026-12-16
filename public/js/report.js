/**
 * 報表頁（內務管理 → 報表）
 *
 * 兩個分頁各自一組「起訖日期 ＋ 快捷鈕」，版面與行為比照補點紀錄。
 *
 * ⚠ **數字一律由後端算**，這裡只負責畫。打卡報表與超時統計的統計邏輯
 * 跟 Telegram 通知共用同一支 Service —— 前端再算一次就會有兩套答案。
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
                document.getElementById('sc-summary').innerHTML = '';
                document.getElementById('sc-detail').innerHTML =
                    '<p class="text-danger mb-0">' + escapeHtml(errorText(body)) + '</p>';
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
        document.getElementById('sc-range').textContent = range.start + ' ～ ' + range.end;

        // ── 彙總（只算已核准）──
        var summaryRows = (body.summary || []).map(function (r) {
            return '<tr>' +
                '<td><span class="cell-stack__main">' + escapeHtml(r.name) + '</span></td>' +
                '<td class="col-num">' + trans(i18n.sc_unit_day, { value: r.leave_days }) +
                '<div class="cell-stack__sub">' + trans(i18n.sc_unit_hour, { value: r.leave_hours }) + '</div></td>' +
                '<td class="col-num">' + r.cover_requested + '</td>' +
                '<td class="col-num">' + r.cover_served + '</td>' +
                '<td class="col-num">' + r.swap_started + '</td>' +
                '<td class="col-num">' + r.swap_received + '</td>' +
                '</tr>';
        }).join('');

        document.getElementById('sc-summary').innerHTML =
            '<table class="table table-hover align-middle data-table"><thead class="thead-gold"><tr>' +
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
            '<table class="table table-hover align-middle data-table"><thead class="thead-gold"><tr>' +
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
                document.getElementById('att-table').innerHTML =
                    '<p class="text-danger mb-0">' + escapeHtml(errorText(body)) + '</p>';
            });
    }

    function renderAttendance(body) {
        var range = body.range || {};
        document.getElementById('att-range').textContent = range.start + ' ～ ' + range.end;

        var rows = (body.rows || []).map(function (r) {
            // 只有看得到出勤明細的人，那一列才做成可點
            var clickable = canDetail ? ' class="js-att-row" style="cursor:pointer"' : '';

            return '<tr' + clickable + ' data-user-id="' + r.user_id + '">' +
                '<td><span class="cell-stack__main">' + escapeHtml(r.name) + '</span></td>' +
                '<td class="col-num">' + r.total_days + '</td>' +
                '<td class="col-num">' + r.normal_days + '</td>' +
                '<td class="col-num">' + r.late_count +
                '<div class="cell-stack__sub">' + trans(i18n.unit_min, { n: r.late_minutes }) + '</div></td>' +
                '<td class="col-num">' + r.early_count +
                '<div class="cell-stack__sub">' + trans(i18n.unit_min, { n: r.early_minutes }) + '</div></td>' +
                '<td class="col-num">' + r.absent_count + '</td>' +
                '<td class="col-num">' + r.amend_count + '</td>' +
                '<td class="col-num">' + trans(i18n.unit_day, { n: r.leave_days }) +
                '<div class="cell-stack__sub">' + trans(i18n.unit_hour, { n: r.leave_hours }) + '</div>' +
                // 哪幾種假、各幾小時（需求方 2026-11-05）
                leaveTypeText(r.leave_by_type) + '</td>' +
                '<td class="col-num">' + trans(i18n.unit_min, { n: r.overtime_minutes }) + '</td>' +
                '</tr>';
        }).join('');

        document.getElementById('att-table').innerHTML =
            '<table class="table table-hover align-middle data-table"><thead class="thead-gold"><tr>' +
            '<th>' + escapeHtml(i18n.att_user) + '</th>' +
            '<th class="col-num">' + escapeHtml(i18n.att_days) + '</th>' +
            '<th class="col-num">' + escapeHtml(i18n.att_normal) + '</th>' +
            '<th class="col-num">' + escapeHtml(i18n.att_late) + '</th>' +
            '<th class="col-num">' + escapeHtml(i18n.att_early) + '</th>' +
            '<th class="col-num">' + escapeHtml(i18n.att_absent) + '</th>' +
            '<th class="col-num">' + escapeHtml(i18n.att_amend) + '</th>' +
            '<th class="col-num">' + escapeHtml(i18n.att_leave) + '</th>' +
            '<th class="col-num">' + escapeHtml(i18n.att_overtime) + '</th>' +
            '</tr></thead><tbody>' + (rows || emptyRow(9)) + '</tbody></table>';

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
                document.getElementById('rmd-summary').textContent = '';
                document.getElementById('rmd-body').innerHTML =
                    '<p class="text-danger mb-0">' + escapeHtml(errorText(body)) + '</p>';
            });
    }

    function renderRemind(body) {
        var range = body.range || {};
        var summary = body.summary || {};

        document.getElementById('rmd-range').textContent = range.start === range.end
            ? range.start
            : range.start + ' ～ ' + range.end;

        var pending = summary.pending || 0;

        /*
         * 摘要後面接一句「還有 N 題仍未處理」。
         *
         * 這是整份報表最該被看到的一個數字 —— 被催了幾次是過程，
         * 還沒處理才是現在要行動的事。所以用紅字，而且 0 的時候也要講，
         * 不然分不出「都處理完了」還是「這段沒資料」。
         */
        var summaryEl = document.getElementById('rmd-summary');
        summaryEl.innerHTML = escapeHtml(trans(i18n.remind_summary, {
            tickets: summary.tickets || 0,
            times: summary.times || 0,
            escalated: summary.escalated || 0,
            escalate_at: summary.escalate_at || 0
        })) + '　' + (pending > 0
            ? '<strong class="text-danger">' + escapeHtml(trans(i18n.remind_pending_summary, { n: pending })) + '</strong>'
            : '<span class="text-success">' + escapeHtml(i18n.remind_pending_none) + '</span>');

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
                '<td class="col-num">' + trans(i18n.unit_times, { n: t.times }) + '</td>' +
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
                '<td class="col-num">' + trans(i18n.unit_times, { n: u.times }) + '</td>' +
                '<td class="col-num">' + u.tickets + '</td>' +
                '</tr>';
        }).join('');

        document.getElementById('rmd-body').innerHTML =
            '<h6 class="mt-3">' + escapeHtml(i18n.remind_by_ticket) + '</h6>' +
            '<div class="table-responsive">' +
            '<table class="table table-hover align-middle data-table"><thead class="thead-gold"><tr>' +
            '<th>' + escapeHtml(i18n.remind_question) + '</th>' +
            '<th>' + escapeHtml(i18n.remind_group) + '</th>' +
            '<th class="col-num">' + escapeHtml(i18n.remind_times) + '</th>' +
            '<th>' + escapeHtml(i18n.remind_status) + '</th>' +
            (canHandle ? '<th class="col-actions">' + escapeHtml(i18n.remind_action) + '</th>' : '') +
            '</tr></thead><tbody>' + (ticketRows || emptyRow(canHandle ? 5 : 4)) + '</tbody></table></div>' +

            '<h6 class="mt-4">' + escapeHtml(i18n.remind_by_user) + '</h6>' +
            '<div class="table-responsive">' +
            '<table class="table table-hover align-middle data-table"><thead class="thead-gold"><tr>' +
            '<th>' + escapeHtml(i18n.remind_user) + '</th>' +
            '<th class="col-num">' + escapeHtml(i18n.remind_times) + '</th>' +
            '<th class="col-num">' + escapeHtml(i18n.remind_tickets) + '</th>' +
            '</tr></thead><tbody>' + (userRows || emptyRow(3)) + '</tbody></table></div>' +
            '<p class="text-muted mb-0 mt-2" style="font-size:0.875rem">' +
            '<i class="fas fa-info-circle me-1"></i>' + escapeHtml(i18n.remind_manager_note) + '</p>';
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
