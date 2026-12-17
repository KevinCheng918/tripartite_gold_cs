(function () {
    var root = document.getElementById('attendance-app');
    if (!root) { return; }

    var i18n = JSON.parse(root.dataset.i18n);
    var userPermissions = JSON.parse(root.dataset.permissions || '[]');
    var csrfToken = document.querySelector('meta[name="csrf-token"]').content;

    function hasPerm(keyword) {
        return userPermissions.indexOf(keyword) !== -1;
    }

    // ---------------------------------------------------------------
    //  共用工具
    // ---------------------------------------------------------------

    function apiFetch(url, options) {
        options = options || {};
        options.headers = Object.assign({
            'X-CSRF-TOKEN': csrfToken,
            'Content-Type': 'application/json',
            Accept: 'application/json',
        }, options.headers || {});

        return fetch(url, options).then(function (response) {
            // session 過期（401／419）交給 AuthGuard：跳「請重新登入」並導向登入頁。
            // 接手後回的 Promise 永遠不 settle，所以下面的 then/catch 都不會跑，
            // 畫面上不會再疊一個看不懂的「Unauthenticated.」
            var intercepted = window.AuthGuard && window.AuthGuard.intercept(response);

            if (intercepted) { return intercepted; }

            return response.json().then(function (body) {
                if (!response.ok) { throw body; }
                return body;
            });
        });
    }

    function openModal(id) {
        var el = document.getElementById(id);
        if (el) { showBsModal(el); }
    }

    // 等待上一個視窗關閉，避免 Bootstrap 的 backdrop 或焦點互相干擾。
    function showMessage(message, failed) {
        var previous = document.querySelector('.at-dialog[aria-modal="true"]');
        if (previous) {
            previous.addEventListener('hidden.bs.modal', function () {
                showMessage(message, failed);
            }, {once: true});
            return;
        }

        document.getElementById('modal-attendance-message-text').textContent = message;
        document.getElementById('at-result-icon').className = failed ? 'fas fa-exclamation' : 'fas fa-check';
        document.getElementById('modal-attendance-message').classList.toggle('at-danger', !!failed);
        openModal('modal-attendance-message');
    }

    /**
     * @param {Error|Object} error 網路錯誤或 Laravel 驗證回應
     * @returns {string}
     */
    function getErrorMessage(error) {
        var fallback = (error && error.message) || i18n.action_failed;
        if (!error || !error.errors) { return fallback; }

        var first = error.errors[Object.keys(error.errors)[0]];
        return (Array.isArray(first) ? first[0] : first) || fallback;
    }

    /**
     * 計算早上班分鐘數（clock_in 早於 shift start_time）
     * @param {object} r 出勤紀錄（含 assignment.shift.start_time, clock_in）
     * @return {number}
     */
    function calcEarlyClockIn(r) {
        if (!r.clock_in || !r.assignment || !r.assignment.shift) { return 0; }
        var parts = r.assignment.shift.start_time.split(':');
        var shiftStartMin = parseInt(parts[0], 10) * 60 + parseInt(parts[1], 10);
        var d = new Date(r.clock_in);
        var clockInMin = d.getHours() * 60 + d.getMinutes();
        var diff = shiftStartMin - clockInMin;
        return diff > 0 ? diff : 0;
    }

    /**
     * 計算晚下班分鐘數（clock_out 晚於 shift end_time）
     * @param {object} r 出勤紀錄（含 assignment.shift.end_time, clock_out, date）
     * @return {number}
     */
    function calcLateClockOut(r) {
        if (!r.clock_out || !r.assignment || !r.assignment.shift) { return 0; }
        var parts = r.assignment.shift.end_time.split(':');
        var shiftEndMin = parseInt(parts[0], 10) * 60 + parseInt(parts[1], 10);
        if (shiftEndMin === 0) { shiftEndMin = 1440; }
        var d = new Date(r.clock_out);
        var clockOutMin = d.getHours() * 60 + d.getMinutes();
        // 跨日：下班打卡日期與出勤日期不同
        var recordDate = r.date ? r.date.substring(0, 10) : '';
        var clockOutDate = d.getFullYear() + '-' + String(d.getMonth() + 1).padStart(2, '0') + '-' + String(d.getDate()).padStart(2, '0');
        if (clockOutDate !== recordDate) { clockOutMin += 1440; }
        var diff = clockOutMin - shiftEndMin;
        return diff > 0 ? diff : 0;
    }

    /** 出勤狀態對應 */
    var statusMap = {};
    statusMap[0] = { text: i18n.status_incomplete, css: 'is-pending' };
    statusMap[1] = { text: i18n.status_normal, css: 'is-ok' };
    statusMap[2] = { text: i18n.status_late, css: 'is-alert' };
    statusMap[3] = { text: i18n.status_early_leave, css: 'is-pending' };
    statusMap[4] = { text: i18n.status_late_early, css: 'is-alert' };
    statusMap[5] = { text: i18n.status_absent, css: 'is-alert' };

    // ---------------------------------------------------------------
    //  打卡狀態 + 按鈕
    // ---------------------------------------------------------------

    /*
     * 預設分頁。
     *
     * ⚠ 2026-10-11 彙總報表搬去「報表」頁時，這裡從 `'report'` 改成 `'clock'`
     * —— 留著會讓人一進來就停在一個不存在的分頁，然後畫面是空的。
     *
     * ⚠ 2026-12-16 一度把彙總報表併回這一頁，當天就退掉了：**這一頁是給客服
     * 自己用的，報表是給主管看團隊的**，併在一起那兩頁的分界就沒了
     * （需求方：「報表的用意是要讓主管以上看出勤狀況、請假、代班換班，
     * 打卡出勤的原意是要讓客服使用而已」）。不要再合併一次。
     */
    var defaultTab = 'clock';
    var savedTarget = localStorage.getItem('activeTab:' + location.pathname);
    var activeTab = (savedTarget && savedTarget.indexOf('#att-tab-') === 0)
        ? savedTarget.replace('#att-tab-', '')
        : defaultTab;

    /**
     * 把 activeTab 夾到「真的存在的分頁」裡
     *
     * ⚠⚠ **沒有這一道的話畫面會整片空白。** `activeTab` 可能指向一個
     * 這個人看不到的分頁：
     *
     *   - 預設值寫死 `'clock'`，但**沒有 `attendance.clock` 的人沒有打卡分頁**
     *     （例如只勾了「我的出勤」或只勾了補打卡審核）
     *   - `localStorage` 記著上次的分頁，而他的權限後來被改掉了
     *
     * 兩種情況都是「沒有任何 pane 拿到 `show active`」—— 分頁列畫得出來，
     * 底下卻什麼都沒有，而且不會報錯。
     *
     * @param {Array} tabs
     * @return {void}
     */
    function clampActiveTab(tabs) {
        if (blankTabs(tabs)) {
            return;
        }

        var exists = tabs.some(function (tab) { return tab.key === activeTab; });

        if (!exists) {
            activeTab = tabs[0].key;
        }
    }

    /**
     * @param {Array} tabs
     * @return {boolean}
     */
    function blankTabs(tabs) {
        return !tabs || tabs.length === 0;
    }

    function renderPage() {
        var tabs = [];

        if (hasPerm('attendance.clock')) {
            tabs.push({ key: 'clock', label: '<i class="fas fa-clock me-1"></i>' + i18n.page_title });
        }
        if (hasPerm('attendance.view')) {
            tabs.push({ key: 'my_records', label: '<i class="fas fa-calendar-alt me-1"></i>' + i18n.tab_my_records });
        }
        if (hasPerm('attendance.amend_review')) {
            tabs.push({ key: 'amend_review', label: '<i class="fas fa-edit me-1"></i>' + (i18n.tab_amend || '補打卡審核') });
        }

        // ⚠ 一定要在組 HTML 之前夾 —— 夾完才知道哪一個 pane 要掛 show active
        clampActiveTab(tabs);

        var html = '<ul class="nav at-tabs" role="tablist">';
        tabs.forEach(function (tab) {
            var isActive = tab.key === activeTab;
            html += '<li class="nav-item" role="presentation">';
            html += '<button class="nav-link' + (isActive ? ' active' : '') + '" id="at-nav-' + tab.key +
                '" aria-selected="' + isActive + '" aria-controls="att-tab-' + tab.key +
                '" data-bs-toggle="tab" data-bs-target="#att-tab-' + tab.key + '" data-tab="' + tab.key +
                '" type="button" role="tab">' + tab.label + '</button>';
            html += '</li>';
        });
        html += '</ul><div class="tab-content">';
        tabs.forEach(function (tab) {
            var isActive = tab.key === activeTab;
            html += '<div class="tab-pane' + (isActive ? ' show active' : '') + '" id="att-tab-' + tab.key +
                '" aria-labelledby="at-nav-' + tab.key + '" role="tabpanel"></div>';
        });
        html += '</div>';

        root.innerHTML = html;

        root.querySelectorAll('[data-bs-toggle="tab"]').forEach(function (btn) {
            btn.addEventListener('shown.bs.tab', function () {
                activeTab = btn.dataset.tab;
                loadTabContent();
            });
        });

        loadTabContent();
    }

    function getTabPane() {
        return document.getElementById('att-tab-' + activeTab);
    }

    function loadTabContent() {
        stopLiveClock();
        if (activeTab === 'clock') {
            loadClockStatus();
        } else if (activeTab === 'my_records') {
            loadMyRecords(currentMonth);
        } else if (activeTab === 'amend_review') {
            loadAmendments();
        }
    }

    // ---------------------------------------------------------------
    //  打卡 Tab（客服用）
    // ---------------------------------------------------------------

    function loadError(tab) {
        if (activeTab === tab) { getTabPane().innerHTML = emptyState(i18n.load_error, 'exclamation-circle'); }
    }

    function loadClockStatus() {
        apiFetch('/admin/attendance/ajax-today-status')
            .then(function (body) {
                // Resource 包在 data 裡，未打卡時直接回傳 { status: 'not_clocked' }
                var record = body.data || body;
                renderClockPanel(record);
            })
            .catch(function () {
                loadError('clock');
            });
    }

    function escapeText(value) {
        var el = document.createElement('span');
        el.textContent = value == null ? '' : String(value);
        return el.innerHTML;
    }

    function emptyState(label, icon) {
        return '<div class="at-empty"><i aria-hidden="true" class="fas fa-' + icon + '"></i>' + label + '</div>';
    }

    function clockFace() {
        var marks = '';
        for (var n = 0; n < 60; n++) {
            marks += '<path transform="rotate(' + n * 6 + ')" d="M0 -53v' + (n % 5 ? '3' : '7') + '"/>';
        }
        return '<svg class="at-dial" viewBox="-70 -70 140 140" aria-hidden="true">' +
            '<circle r="67"/><circle r="58"/><g>' + marks + '</g>' +
            '<path id="at-hour" d="M0 5V-26"/><path id="at-minute" d="M0 6V-40"/>' +
            '<path id="at-second" d="M0 10V-48"/><circle r="3"/></svg>';
    }

    function duration(label, minutes, warn) {
        if (!(minutes > 0)) { return ''; }
        return '<small class="' + (warn ? 'at-alert' : 'at-note') + '">' + label + ' ' +
            Number(minutes) + ' ' + i18n.unit_minutes + '</small>';
    }

    // 出勤 API 使用本地 Y-m-d H:i:s。跨日打卡保留實際日期。
    function punchTime(value, date) {
        if (!value) { return '—'; }
        var parts = value.split(' ');
        var day = parts.length === 2 && parts[0] !== date ? '<small>' + escapeText(withWeekday(parts[0])) + '</small>' : '';
        return '<time>' + escapeText(parts[parts.length - 1]) + '</time>' + day;
    }

    /** @param {Object} record 今日出勤紀錄或未打卡狀態 */
    function renderClockPanel(record) {
        if (activeTab !== 'clock') { return; }
        var punched = record.id && record.status !== 'not_clocked' && record.clock_in;
        var done = punched && record.clock_out;
        var amend = hasPerm('attendance.amend');
        var status = done ? i18n.clocked_out : punched ? i18n.clocked_in : i18n.not_clocked;
        var action = '';
        if (!done) {
            action = '<button class="at-main" id="btn-clock-' + (punched ? 'out' : 'in') + '">' +
                '<i class="fas fa-fingerprint"></i>' + (punched ? i18n.btn_clock_out : i18n.btn_clock_in) + '</button>';
        }
        if (amend) {
            action += '<button id="btn-open-amend"><i class="far fa-edit"></i>' + i18n.amend_title + '</button>';
        }

        getTabPane().innerHTML = '<div class="at-workspace">' +
            '<section class="at-paper at-punch"><div class="at-watch">' +
            '<div><b class="at-state">' + status + '</b><time id="att-live-clock"></time>' +
            '<time id="at-today"></time></div>' + clockFace() + '</div>' +
            '<div class="at-stamps"><div><label><i class="fas fa-sign-in-alt"></i>' + i18n.field_clock_in +
            '</label>' + punchTime(record.clock_in, todayString()) + duration(i18n.field_late, record.late_minutes, true) +
            '</div><div><label><i class="fas fa-sign-out-alt"></i>' + i18n.field_clock_out + '</label>' +
            punchTime(record.clock_out, todayString()) + duration(i18n.field_early_leave, record.early_leave_minutes, true) +
            duration(i18n.field_overtime, record.overtime_minutes) + '</div></div>' +
            (action ? '<div class="at-actions">' + action + '</div>' : '') + '</section>' +
            (amend ? '<section class="at-paper at-history"><header><h2><i class="fas fa-history"></i>' +
                i18n.amend_my_records + '</h2></header><div id="my-amend-list"></div></section>' : '') + '</div>';

        // 申請補打卡按鈕
        var btnAmend = document.getElementById('btn-open-amend');
        if (btnAmend) {
            btnAmend.addEventListener('click', function () {
                // 每次開啟都重設上限：頁面開著跨日的話，昨天算出來的 max 會擋掉今天
                var dateInput = document.getElementById('amend-date');

                if (dateInput) { dateInput.max = todayString(); }

                document.getElementById('at-form-error').hidden = true;
                formAmend.querySelector('details').open = false;
                updateAmendLabel();
                renderMonthHint();
                showBsModal('modal-amend');
            });
            loadMyAmendments();
        }

        var btnIn = document.getElementById('btn-clock-in');
        if (btnIn) {
            btnIn.addEventListener('click', function () { showClockConfirm('in'); });
        }

        var btnOut = document.getElementById('btn-clock-out');
        if (btnOut) {
            btnOut.addEventListener('click', function () { showClockConfirm('out'); });
        }

        // 即時時鐘
        startLiveClock();
    }

    var liveClockTimer = null;

    function startLiveClock() {
        stopLiveClock();
        updateLiveClock();
        liveClockTimer = setInterval(updateLiveClock, 1000);
    }

    function stopLiveClock() {
        if (liveClockTimer) {
            clearInterval(liveClockTimer);
            liveClockTimer = null;
        }
    }

    function updateLiveClock() {
        var el = document.getElementById('att-live-clock');
        if (!el) {
            stopLiveClock();
            return;
        }
        var now = new Date();
        var dateStr = todayString();
        var timeStr = String(now.getHours()).padStart(2, '0') + ':' +
            String(now.getMinutes()).padStart(2, '0') + ':' +
            String(now.getSeconds()).padStart(2, '0');
        el.textContent = timeStr;
        var preview = document.getElementById('at-preview-time');
        if (preview) {
            preview.textContent = timeStr;
            document.getElementById('at-preview-date').textContent = withWeekday(dateStr);
        }
        document.getElementById('at-today').textContent = withWeekday(dateStr);
        var minute = now.getMinutes() + now.getSeconds() / 60;
        document.getElementById('at-hour').setAttribute('transform', 'rotate(' + (now.getHours() * 30 + minute / 2) + ')');
        document.getElementById('at-minute').setAttribute('transform', 'rotate(' + minute * 6 + ')');
        document.getElementById('at-second').setAttribute('transform', 'rotate(' + now.getSeconds() * 6 + ')');
    }

    // ---------------------------------------------------------------
    //  二次確認彈窗
    // ---------------------------------------------------------------

    var pendingClockAction = null;
    document.getElementById('modal-attendance-confirm').addEventListener('hidden.bs.modal', function () {
        pendingClockAction = null;
    });

    /**
     * @param {string} title
     * @param {string} label 確認按鈕的動作名稱
     * @param {string} icon
     * @param {string} content 已轉義使用者資料的 HTML
     * @param {Function} action 只在確認後執行一次
     * @param {boolean} [danger] 拒絕申請時標示警示色
     */
    function openConfirmation(title, label, icon, content, action, danger) {
        var modal = document.getElementById('modal-attendance-confirm');
        modal.classList.toggle('at-danger', !!danger);
        document.getElementById('at-confirm-title').textContent = title;
        document.getElementById('at-confirm-icon').className = 'fas fa-' + icon;
        document.getElementById('modal-attendance-confirm-body').innerHTML = content;
        confirmBtn.textContent = label;
        pendingClockAction = action;
        openModal(modal.id);
    }

    function showClockConfirm(action) {
        var isIn = action === 'in';
        var content = '<div class="at-ticket"><div>' +
            '<span>' + i18n.msg.clock_time + '</span><time id="at-preview-time"></time>' +
            '<time id="at-preview-date"></time></div><i class="far fa-clock" aria-hidden="true"></i>' +
            '</div><div class="at-current">' + i18n.current_status + '<b>' +
            (isIn ? i18n.not_clocked : i18n.clocked_in) + '</b></div>' +
            '<div class="at-tip">' + i18n.msg.confirm_hint + '</div>';
        openConfirmation(i18n.msg.confirm, isIn ? i18n.btn_clock_in : i18n.btn_clock_out,
            'fingerprint', content, isIn ? clockIn : clockOut);
        updateLiveClock();
    }

    // 綁定確認按鈕
    var confirmBtn = document.getElementById('btn-confirm-clock');
    if (confirmBtn) {
        confirmBtn.addEventListener('click', function () {
            if (!pendingClockAction) { return; }
            var action = pendingClockAction;
            pendingClockAction = null;
            hideBsModal('modal-attendance-confirm');
            action();
        });
    }

    /**
     * 後端真的寫進去了嗎
     *
     * 以前這裡是 `.then(function () { 顯示成功 })`，連回傳內容都沒接 ——
     * 只要 HTTP 是 2xx 就報成功。打卡沒寫進去卻跳「打卡成功」，
     * 使用者要等到看紀錄才發現，那時已經補不回來了。
     *
     * 後端成功時回的是 AttendanceResource，一定帶 id。
     *
     * @param {Object} body
     * @returns {boolean}
     */
    function isSaved(body) {
        var record = body && (body.data || body);

        return !!(record && record.id);
    }

    function clockIn() {
        apiFetch('/admin/attendance/ajax-clock-in', { method: 'POST' })
            .then(function (body) {
                if (!isSaved(body)) {
                    showMessage(i18n.msg.clock_in_failed, true);
                    loadClockStatus();

                    return;
                }

                showMessage(i18n.msg.clock_in_success);
                loadClockStatus();
            })
            .catch(function (error) { showMessage(getErrorMessage(error), true); });
    }

    function clockOut() {
        apiFetch('/admin/attendance/ajax-clock-out', { method: 'POST' })
            .then(function (body) {
                if (!isSaved(body)) {
                    showMessage(i18n.msg.clock_out_failed, true);
                    loadClockStatus();

                    return;
                }

                showMessage(i18n.msg.clock_out_success);
                loadClockStatus();
            })
            .catch(function (error) { showMessage(getErrorMessage(error), true); });
    }

    // ---------------------------------------------------------------
    //  我的出勤 Tab
    // ---------------------------------------------------------------

    var currentMonth = new Date().getFullYear() + '-' + String(new Date().getMonth() + 1).padStart(2, '0');

    function getLastMonth() {
        var d = new Date();
        d.setMonth(d.getMonth() - 1, 1);
        return d.getFullYear() + '-' + String(d.getMonth() + 1).padStart(2, '0');
    }

    function loadMyRecords(month) {
        var promises = [
            apiFetch('/admin/attendance/ajax-my-monthly?month=' + month),
        ];
        if (hasPerm('attendance.amend')) {
            promises.push(apiFetch('/admin/attendance/ajax-my-amendments'));
        }

        Promise.all(promises)
            .then(function (results) {
                var records = results[0].data || [];
                var amendments = results[1] || [];
                // 建立 lookup: date => [type1, type2]
                var amendLookup = {};
                amendments.forEach(function (a) {
                    if (a.status !== 1) { return; }
                    if (!amendLookup[a.date]) { amendLookup[a.date] = []; }
                    amendLookup[a.date].push(a.type);
                });
                renderMyRecords(records, month, amendLookup);
            })
            .catch(function () {
                if (currentMonth === month) { loadError('my_records'); }
            });
    }

    /**
     * 那一天的請假標示
     *
     * ⚠ 跟「早退」是兩回事。早退是該上班卻提早走，請假是核准過的假；
     * 同一天可能並存，所以是兩個獨立的欄位。
     *
     * ⚠ 時段假要把時間寫出來 —— 那天他還是有上班，只是缺一段，
     * 只寫「請假」會讓人以為整天都不在。
     *
     * 出勤明細頁原本有一份一樣的（`attendance-detail.js`），但那一頁已改成
     * server-side 渲染，那支 2026-11-02 刪掉了。
     *
     * @param {Object} r 一天的出勤紀錄
     * @returns {string}
     */
    function leaveBadge(r) {
        var text = r.leave_info.is_full_day === 1
            ? i18n.leave_full_day
            // 秒數一律是 00，印出來只是讓欄位變寬
            : (r.leave_info.start_time || '').substring(0, 5) + ' ~ ' + (r.leave_info.end_time || '').substring(0, 5);

        return '<b class="at-note">' + escapeText(text) + '</b>';
    }

    function metric(icon, title, count, detail) {
        return '<div><label><i class="fas fa-' + icon + '"></i>' + title + '</label>' +
            '<b>' + count + '</b>' + (detail ? '<small>' + detail + '</small>' : '') + '</div>';
    }

    function badge(status) {
        if (!status) { return '—'; }
        return '<b class="at-badge ' + status.css + '">' + status.text + '</b>';
    }

    /**
     * @param {Object} record 每日紀錄，含班別、請假區間及打卡時間
     * @param {number[]} types 當天已核准的補卡類型
     * @returns {string}
     */
    function dayRow(record, types) {
        var shift = record.assignment && record.assignment.shift;
        var day = record.date || '';
        var dateLabel = withWeekday(day);
        var marked = '<em>' + i18n.amend_badge + '</em>';
        return '<li class="at-day">' +
            '<div class="at-date"><time' + (day === todayString() ? ' aria-current="date"' : '') +
            '><b>' + escapeText(dateLabel.slice(10).replace(/[()]/g, '').trim()) + '</b></time>' +
            '<div><b>' + escapeText(day) + '</b><small>' + escapeText(shift ? shift.display_name : '—') +
            '</small></div></div>' +
            '<div><label>' + i18n.field_clock_in + '</label>' + punchTime(record.clock_in, record.date) +
            (types.indexOf(1) >= 0 ? marked : '') + duration(i18n.field_late, record.late_minutes, true) +
            duration(i18n.field_early_clock_in, calcEarlyClockIn(record)) + '</div>' +
            '<div><label>' + i18n.field_clock_out + '</label>' + punchTime(record.clock_out, record.date) +
            (types.indexOf(2) >= 0 ? marked : '') + duration(i18n.field_early_leave, record.early_leave_minutes, true) +
            duration(i18n.field_late_clock_out, calcLateClockOut(record)) + '</div>' +
            '<div class="at-leave">' + (record.leave_info ? '<label>' + i18n.field_leave + '</label>' + leaveBadge(record) : '') + '</div>' +
            '<div class="at-result">' + badge(statusMap[record.status]) + '</div></li>';
    }

    /**
     * @param {Object[]} records 依日期降序排列的每日出勤紀錄
     * @param {string} month YYYY-MM
     * @param {Object.<string, number[]>} amendLookup 日期對應已核准的補卡類型
     */
    function renderMyRecords(records, month, amendLookup) {
        if (activeTab !== 'my_records' || month !== currentMonth) { return; }
        var thisMonth = todayString().slice(0, 7);
        var nav = [getLastMonth(), thisMonth].map(function (key) {
            return '<button data-month="' + key + '" aria-pressed="' + (key === month) + '">' +
                (key === thisMonth ? i18n.this_month : i18n.last_month) + ' <time>' + key + '</time></button>';
        }).join('');
        var late = 0, early = 0, lateMin = 0, earlyMin = 0, overtime = 0;
        records.forEach(function (r) {
            if (r.status === 2 || r.status === 4) { late++; }
            if (r.status === 3 || r.status === 4) { early++; }
            lateMin += Number(r.late_minutes) || 0;
            earlyMin += Number(r.early_leave_minutes) || 0;
            overtime += Number(r.overtime_minutes) || 0;
        });
        var rows = records.map(function (r) {
            return dayRow(r, amendLookup[r.date] || []);
        }).join('');
        var headings = [i18n.field_date + ' / ' + i18n.field_shift, i18n.field_clock_in, i18n.field_clock_out,
            i18n.field_leave, i18n.field_status];
        var pane = getTabPane();
        pane.innerHTML = '<section class="at-paper at-month"><header><h2><i class="far fa-calendar-alt"></i>' +
            i18n.detail_title + '</h2><div class="at-switch">' + nav + '</div></header>' +
            '<div class="at-metrics">' + metric('calendar-check', i18n.field_total_days, records.length) +
            metric('clock', i18n.field_late_count, late, lateMin + ' ' + i18n.unit_minutes) +
            metric('running', i18n.field_early_count, early, earlyMin + ' ' + i18n.unit_minutes) +
            metric('moon', i18n.field_overtime_total, overtime, i18n.unit_minutes) + '</div>' +
            (rows ? '<div class="at-day at-head"><div>' + headings.join('</div><div>') + '</div></div>' +
                '<ul>' + rows + '</ul>' : emptyState(i18n.records_empty, 'calendar-day')) + '</section>';
        pane.querySelectorAll('[data-month]').forEach(function (btn) {
            btn.addEventListener('click', function () {
                currentMonth = btn.dataset.month;
                loadMyRecords(currentMonth);
            });
        });
    }

    // ---------------------------------------------------------------
    //  補打卡
    // ---------------------------------------------------------------

    var amendStatusMap = {};
    amendStatusMap[0] = { text: i18n.amend_status_pending || '待審核', css: 'is-pending' };
    amendStatusMap[1] = { text: i18n.amend_status_approved || '已通過', css: 'is-ok' };
    amendStatusMap[2] = { text: i18n.amend_status_rejected || '已拒絕', css: 'is-alert' };

    var amendTypeMap = {};
    amendTypeMap[1] = i18n.amend_type_in || '補上班卡';
    amendTypeMap[2] = i18n.amend_type_out || '補下班卡';

    // 個人補打卡紀錄（前端分頁）
    var myAmendPage = 1;
    var myAmendPerPage = 10;
    var myAmendData = [];

    function loadMyAmendments() {
        var container = document.getElementById('my-amend-list');
        if (!container) { return; }

        apiFetch('/admin/attendance/ajax-my-amendments')
            .then(function (data) {
                myAmendData = data || [];
                myAmendPage = 1;
                renderMyAmendPage();
            }).catch(function () {
                container.innerHTML = emptyState(i18n.load_error, 'exclamation-circle');
            });
    }

    function renderMyAmendPage() {
        var container = document.getElementById('my-amend-list');
        if (!container) { return; }

        if (myAmendData.length === 0) {
            container.innerHTML = emptyState(i18n.amend_empty, 'calendar-check');
            return;
        }

        var totalPages = Math.ceil(myAmendData.length / myAmendPerPage);
        var start = (myAmendPage - 1) * myAmendPerPage;
        var pageData = myAmendData.slice(start, start + myAmendPerPage);

        var html = '<ul>' + pageData.map(function (a) {
            var icon = a.type === 1 ? 'sign-in-alt' : 'sign-out-alt';
            return '<li><i class="fas fa-' + icon + '"></i><div><b>' + amendTypeMap[a.type] +
                '</b><small>' + escapeText(withWeekday(a.date)) + '</small></div><time>' + escapeText(a.clock_time) +
                '</time>' + badge(amendStatusMap[a.status]) + '</li>';
        }).join('') + '</ul>';

        // 分頁按鈕
        if (totalPages > 1) {
            html += '<div class="at-pages">';
            for (var p = 1; p <= totalPages; p++) {
                html += '<button class="btn btn-sm ' + (p === myAmendPage ? 'btn-primary' : 'btn-outline-secondary') + ' js-amend-page" data-page="' + p + '">' + p + '</button>';
            }
            html += '</div>';
        }

        container.innerHTML = html;

        container.querySelectorAll('.js-amend-page').forEach(function (btn) {
            btn.addEventListener('click', function () {
                myAmendPage = parseInt(btn.dataset.page, 10);
                renderMyAmendPage();
            });
        });
    }

    // 管理者：補打卡審核列表
    /**
     * 「未打卡」的紅字標記
     *
     * ⚠ 抽出來是因為原本這一段紅字在三個地方各寫一次（桌面表格、手機卡片、
     * 審核確認視窗）—— 2026-12-16 把寫死的中文換成語系時，三份只要漏一份
     * 就會在切語言時露出一個繁體中文。
     *
     * @return {string}
     */
    function notClockedMark() {
        return '<span class="at-missing">' + i18n.amend_not_clocked + '</span>';
    }

    /**
     * 補打卡申請對應的「原始時間」
     *
     * 補上班卡看 `original_clock_in`、補下班卡看 `original_clock_out`；
     * 兩邊都可能是空的（那正是他要補的原因）。
     *
     * @param {Object} amendment
     * @return {string}
     */
    function originalTimeCell(amendment) {
        var original = amendment.type === 1 ? amendment.original_clock_in : amendment.original_clock_out;

        return original ? escapeText(original) : notClockedMark();
    }

    var reviewFilter = 'all';

    function loadAmendments() {
        apiFetch('/admin/attendance/ajax-amendments')
            .then(function (items) {
                if (activeTab === 'amend_review') { renderReview(items); }
            })
            .catch(function () { loadError('amend_review'); });
    }

    /**
     * @param {Object} item 補卡資料，含員工、原因、原始時間與申請時間
     * @param {number} index 原始清單的索引，篩選後仍指向同一筆申請
     * @returns {string}
     */
    function reviewRow(item, index) {
        var user = String(item.user || '—');
        var actions = '';
        if (item.status === 0) {
            actions = '<div class="at-actions"><button data-status="2"><i class="fas fa-times"></i>' +
                i18n.amend_reject + '</button><button data-status="1" class="at-main"><i class="fas fa-check"></i>' +
                i18n.amend_approve + '</button></div>';
        }
        return '<li class="at-request" data-index="' + index + '">' +
            '<div class="at-person"><b aria-hidden="true">' + escapeText(Array.from(user)[0]) + '</b>' +
            '<div><b>' + escapeText(user) + '</b><small>' + escapeText(withWeekday(item.date)) + '</small></div></div>' +
            '<div class="at-compare"><b>' + amendTypeMap[item.type] + '</b>' +
            '<div><label>' + i18n.amend_field_original + '</label>' + originalTimeCell(item) + '</div>' +
            '<i class="fas fa-long-arrow-alt-right"></i><div><label>' + i18n.requested_time +
            '</label><time>' + escapeText(item.clock_time) + '</time></div></div>' +
            '<div class="at-reason"><label>' + i18n.amend_field_reason + '</label>' + escapeText(item.reason || '—') + '</div>' +
            '<div class="at-result">' + badge(amendStatusMap[item.status]) + '</div>' + actions + '</li>';
    }

    /** @param {Object[]} items 補打卡審核清單，保留伺服器排序 */
    function renderReview(items) {
        var pane = getTabPane();
        var counts = {all: items.length, 0: 0, 1: 0, 2: 0};
        items.forEach(function (item) {
            if (item.status in amendStatusMap) { counts[item.status]++; }
        });
        var filters = ['all', '0', '1', '2'].map(function (key) {
            var count = counts[key];
            return '<button data-filter="' + key + '" aria-pressed="' + (key === reviewFilter) + '">' +
                (key === 'all' ? i18n.filter_all : amendStatusMap[key].text) + '<b>' + count + '</b></button>';
        });
        var rows = items.map(function (item, index) {
            if (reviewFilter !== 'all' && String(item.status) !== reviewFilter) { return ''; }
            return reviewRow(item, index);
        }).join('');
        pane.innerHTML = '<section class="at-paper at-review"><header class="at-filters">' + filters.join('') + '</header>' +
            (rows ? '<ul>' + rows + '</ul>' : emptyState(i18n.amend_empty, 'clipboard-check')) + '</section>';
        pane.querySelector('.at-review').addEventListener('click', function (event) {
            var button = event.target.closest('button');
            if (!button) { return; }
            if (button.hasAttribute('data-filter')) {
                reviewFilter = button.dataset.filter;
                renderReview(items);
                pane.querySelector('[aria-pressed="true"]').focus({preventScroll: true});
                return;
            }
            var item = items[button.closest('li').dataset.index];
            confirmReview(item, Number(button.dataset.status));
        });
    }

    /**
     * @param {Object} item 待審核的補卡申請
     * @param {number} status 1 通過，2 拒絕
     */
    function confirmReview(item, status) {
        var action = status === 1 ? i18n.amend_approve : i18n.amend_reject;
        // 申請以分鐘為單位，與原始打卡的 HH:mm 並排顯示。
        var requestedTime = String(item.clock_time || '').replace(/^(\d{2}:\d{2}):00$/, '$1');
        var content = '<div class="at-applicant"><b>' + escapeText(item.user) + '</b><span>' +
            escapeText(withWeekday(item.date)) + '</span></div><div class="at-change"><b>' + amendTypeMap[item.type] +
            '</b><div>' + i18n.amend_field_original + '<strong>' + originalTimeCell(item) + '</strong></div>' +
            '<i class="fas fa-long-arrow-alt-right"></i><div>' + i18n.requested_time +
            '<strong>' + escapeText(requestedTime) + '</strong></div></div>' +
            '<div class="at-explanation">' + i18n.amend_field_reason + '<p>' + escapeText(item.reason || '—') + '</p></div>';
        function respond() {
            apiFetch('/admin/attendance/ajax-respond-amend/' + item.id, {
                method: 'PUT',
                body: JSON.stringify({ status: status })
            }).then(function () {
                showMessage(status === 1 ? i18n.amend_approved : i18n.amend_rejected);
                loadAmendments();
            }).catch(function (error) { showMessage(getErrorMessage(error), true); });
        }
        openConfirmation(i18n.amend_confirm.replace(':action', action), action,
            status === 1 ? 'check' : 'times', content, respond, status === 2);
    }

    /**
     * 今天的 YYYY-MM-DD
     *
     * 不能用 toISOString() —— 那是 UTC，台灣時間早上八點前會算成昨天。
     *
     * @return {string}
     */
    function todayString() {
        var now = new Date();
        var month = String(now.getMonth() + 1);
        var day = String(now.getDate());

        return now.getFullYear() + '-' +
            (month.length < 2 ? '0' + month : month) + '-' +
            (day.length < 2 ? '0' + day : day);
    }

    /** @type {number} 補打卡申請的狀態，對應 ClockAmendment 的常數 */
    var AMEND_STATUS_REJECTED = 2;

    /** @type {Object} 補打卡類型 */
    var AMEND_TYPE = { IN: 1, OUT: 2 };

    /**
     * 算出本月已經申請過幾次補卡
     *
     * 資料直接用「我的補打卡申請」那支 ajax 已經載好的 myAmendData ——
     * 它撈的是全部申請（沒有限制筆數），所以當月的一定在裡面，
     * 不必為了這個數字再打一次後端。
     *
     * **被駁回的不算**：那通常代表「其實沒忘記打卡」，算進來會誤導。
     *
     * @return {Object} { in: 次數, out: 次數 }
     */
    function countMonthlyAmendments() {
        var now = new Date();
        var month = String(now.getMonth() + 1);
        var prefix = now.getFullYear() + '-' + (month.length < 2 ? '0' + month : month);
        var counts = { in: 0, out: 0 };

        myAmendData.forEach(function (item) {
            if (item.status === AMEND_STATUS_REJECTED) { return; }
            if (String(item.date).indexOf(prefix) !== 0) { return; }

            if (item.type === AMEND_TYPE.IN) {
                counts.in += 1;
            } else if (item.type === AMEND_TYPE.OUT) {
                counts.out += 1;
            }
        });

        return counts;
    }

    /**
     * 在申請視窗裡顯示本月已補幾次
     *
     * 兩種都是 0 就整塊不顯示 —— 第一次補卡的人不需要被提醒什麼
     */
    function renderMonthHint() {
        var box = document.getElementById('amend-month-hint');

        if (!box) { return; }

        var counts = countMonthlyAmendments();

        if (!counts.in && !counts.out) {
            box.hidden = true;

            return;
        }

        box.textContent = (i18n.amend_month_hint || '本月已申請補卡：上班卡 :in 次、下班卡 :out 次')
            .replace(':in', counts.in)
            .replace(':out', counts.out);
        box.hidden = false;
    }

    // 補打卡申請表單
    function updateAmendLabel() {
        var isIn = formAmend.elements['amend-type'].value === '1';
        submitAmend.textContent = isIn ? i18n.submit_amend_in : i18n.submit_amend_out;
    }

    var formAmend = document.getElementById('form-amend');
    if (formAmend) {
        var submitAmend = document.querySelector('button[form="form-amend"]');
        var formError = document.getElementById('at-form-error');
        formAmend.querySelector('.at-types').addEventListener('change', updateAmendLabel);
        window.TimeSelect.init(formAmend);
        formAmend.querySelectorAll('.ts-select').forEach(function (select) {
            select.setAttribute('aria-label', select.options[0].text);
        });
        document.getElementById('amend-date').max = todayString();

        formAmend.addEventListener('submit', function (e) {
            e.preventDefault();
            if (submitAmend.disabled) { return; }
            formError.hidden = true;
            var data = {
                date: document.getElementById('amend-date').value,
                type: parseInt(formAmend.elements['amend-type'].value, 10),
                clock_time: document.getElementById('amend-time').value,
                // trim 過再送：只打幾個空白的話 HTML5 的 required 會放行
                // （它只看有沒有內容），後端擋下來反而是一次白跑的來回
                reason: document.getElementById('amend-reason').value.trim(),
            };

            if (!data.reason) {
                formError.textContent = i18n.msg.amend_reason_required;
                formError.hidden = false;
                document.getElementById('amend-reason').focus();
                return;
            }
            submitAmend.disabled = true;
            apiFetch('/admin/attendance/ajax-request-amend', {
                method: 'POST',
                body: JSON.stringify(data)
            })
                .then(function () {
                    hideBsModal(document.getElementById('modal-amend'));
                    showMessage(i18n.amend_submitted);
                    loadMyAmendments();
                })
                .catch(function (error) {
                    formError.textContent = getErrorMessage(error);
                    formError.hidden = false;
                    formError.scrollIntoView({block: 'nearest'});
                })
                .finally(function () { submitAmend.disabled = false; });
        });
    }

    // ---------------------------------------------------------------
    //  初始化
    // ---------------------------------------------------------------

    renderPage();
})();
