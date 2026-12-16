/**
 * 內勤管理（人員 / 設備分頁）
 *
 * 原本整段內嵌在 `admin/staff-manage/index.blade.php` 的 `<script>` 裡（707 行），
 * 2026-12-16 照 PROMPTS.md 的規範抽出來。消耗品那一個分頁本來就是外部檔
 * （`staff-manage-consumable.js`）。
 *
 * ⚠ 設定值一律從 `#sm-config` 的 data 屬性讀 —— JS 檔拿不到 `trans()`、
 * `config()` 與 `hasPermission()`。
 */
$(function () {
    var $config = $('#sm-config');

    // 這一頁不存在時（其他頁面誤載）就什麼都不做
    if ($config.length === 0) {
        return;
    }

    var csrfToken = $('meta[name="csrf-token"]').attr('content');

    /*
     * 一次帶進整包語系，免得散落數十個 data 屬性。
     *
     * ⚠ 整包都進來是刻意的：這一支用到的 `I18N.*` 有數十個鍵，
     * 一個一個列成 data 屬性只會變成另一種散落。
     */
    var I18N = JSON.parse($config.attr('data-i18n'));
    var canEdit = $config.data('can-edit') === 1;
    var levelMap = JSON.parse($config.attr('data-level-map'));
    var levelColorMap = { 0: 'bg-danger', 1: 'bg-dark', 2: 'bg-primary', 3: 'bg-info', 4: 'bg-secondary' };
    /**
     * 人員列表的「本年度特休」那一格
     *
     * ⚠ **「還沒有特休」與「有特休但用完了」要分得開**：前者該寫「—」，
     * 後者該寫「剩 0」。都印 0 的話，主管會以為新人把特休請光了。
     * 判準是 `period_start` 是不是 null（後端刻意不把它夾成 0）。
     *
     * @param {Object} q
     * @returns {string}
     */
    function annualLeaveCell(q) {
        if (!q || !q.period_start) { return '<span class="text-muted">—</span>'; }

        return '<span class="cell-stack__main">' + q.remaining_hours + ' / ' + q.available_hours + ' ' + I18N.unit_hours + '</span>'
            + '<div class="cell-stack__sub">' + q.entitled_days + ' ' + I18N.unit_days + '</div>';
    }

    function levelBadge(lv) { return '<span class="badge ' + (levelColorMap[lv] || 'bg-secondary') + '">' + (levelMap[lv] || '-') + '</span>'; }

    function showMsg(msg) {
        $('#modal-staff-msg-text').text(msg);
        showBsModal('modal-staff-msg');
    }

    var staffData = [];

    function loadList() {
        $.ajax({
            url: '/admin/staff-manage/ajax-list',
            headers: { 'X-CSRF-TOKEN': csrfToken },
            success: function (body) {
                staffData = body.data || body;
                renderStaffStats(staffData);
                renderEqStats(staffData);
                renderStaffTable(staffData);
                renderStaffCards(staffData);
                renderEqTable(staffData);
                renderEqCards(staffData);
            }
        });
    }

    // ---------------------------------------------------------------
    //  人員管理 Tab
    // ---------------------------------------------------------------

    // 人員統計
    function renderStaffStats(list) {
        var total = list.length;
        var byLevel = {};
        list.forEach(function (s) { byLevel[s.level] = (byLevel[s.level] || 0) + 1; });
        var onJob = list.filter(function (s) { return !s.resigned_at; }).length;
        var resigned = total - onJob;

        // 身份卡片
        var levelItems = '';
        Object.keys(levelMap).forEach(function (lv) {
            levelItems += '<div class="flex-fill text-center"><div class="mb-1">' + levelBadge(parseInt(lv, 10)) + '</div><div class="stat-card__value">' + (byLevel[lv] || 0) + '</div></div>';
        });

        var html = '<div class="col"><div class="card shadow-sm">';
        html += '<div class="card-header py-2 d-flex justify-content-center stat-card-header"><strong class="stat-card__title"><i class="fas fa-users me-2 text-gold"></i>' + I18N.field_level + '</strong></div>';
        html += '<div class="card-body py-2"><div class="d-flex flex-wrap">' + levelItems + '</div></div>';
        html += '</div></div>';

        // 狀態卡片
        html += '<div class="col"><div class="card shadow-sm">';
        html += '<div class="card-header py-2 d-flex justify-content-center stat-card-header"><strong class="stat-card__title"><i class="fas fa-toggle-on me-2 text-success"></i>' + I18N.field_status + '</strong></div>';
        html += '<div class="card-body py-2"><div class="d-flex flex-wrap text-center">';
        html += '<div class="flex-fill"><div class="mb-1"><span class="badge bg-success">' + I18N.status_on_job + '</span></div><div class="stat-card__value">' + onJob + '</div></div>';
        html += '<div class="flex-fill"><div class="mb-1"><span class="badge bg-secondary">' + I18N.status_resigned + '</span></div><div class="stat-card__value">' + resigned + '</div></div>';
        html += '</div></div></div></div>';

        // 總計
        html += '<div class="col-auto d-flex"><div class="card shadow-sm d-flex justify-content-center stat-card--narrow">';
        html += '<div class="card-header py-2 d-flex justify-content-center stat-card-header"><strong class="stat-card__title"><i class="fas fa-chart-bar me-2 text-info"></i>' + I18N.total + '</strong></div>';
        html += '<div class="card-body py-2 text-center"><div class="stat-card__value">' + total + '</div><small class="text-muted">' + I18N.unit_person + '</small></div>';
        html += '</div></div>';

        $('#staff-stats').html(html);
    }

    // 設備統計
    function renderEqStats(list) {
        var total = 0, inUse = 0, returned = 0, notReceived = 0;
        list.forEach(function (s) {
            if (!s.equipments) return;
            s.equipments.forEach(function (eq) {
                total++;
                if (eq.returned_at) { returned++; }
                else if (eq.received_at) { inUse++; }
                else { notReceived++; }
            });
        });

        var html = '<div class="col"><div class="card shadow-sm">';
        html += '<div class="card-header py-2 d-flex justify-content-center stat-card-header"><strong class="stat-card__title"><i class="fas fa-laptop me-2 text-info"></i>' + I18N.eq_status + '</strong></div>';
        html += '<div class="card-body py-2"><div class="d-flex flex-wrap text-center">';
        html += '<div class="flex-fill"><div class="mb-1"><span class="badge bg-success">' + I18N.eq_in_use + '</span></div><div class="stat-card__value">' + inUse + '</div></div>';
        html += '<div class="flex-fill"><div class="mb-1"><span class="badge bg-secondary">' + I18N.eq_returned + '</span></div><div class="stat-card__value">' + returned + '</div></div>';
        html += '<div class="flex-fill"><div class="mb-1"><span class="badge bg-warning text-dark">' + I18N.eq_not_received + '</span></div><div class="stat-card__value">' + notReceived + '</div></div>';
        html += '</div></div></div></div>';

        html += '<div class="col-auto d-flex"><div class="card shadow-sm d-flex justify-content-center stat-card--narrow">';
        html += '<div class="card-header py-2 d-flex justify-content-center stat-card-header"><strong class="stat-card__title"><i class="fas fa-chart-bar me-2 text-info"></i>' + I18N.total + '</strong></div>';
        html += '<div class="card-body py-2 text-center"><div class="stat-card__value">' + total + '</div><small class="text-muted">' + I18N.unit_item + '</small></div>';
        html += '</div></div>';

        $('#eq-stats').html(html);
    }

    function calcTenureMonths(hiredAt) {
        if (!hiredAt) return -1;
        var hired = new Date(hiredAt + 'T00:00:00');
        var now = new Date();
        now.setHours(0, 0, 0, 0);
        if (hired > now) return -1;
        return (now.getFullYear() - hired.getFullYear()) * 12 + (now.getMonth() - hired.getMonth());
    }

    /*
     * 排序一律是兩層的，第一層分不出高下時用第二層。
     *
     * 只比一個欄位的話，同身份（或同年資）那幾個人的順序就看瀏覽器怎麼排 ——
     * 名單每次重新篩選都可能換位置，看起來像壞掉。
     *
     * level 的數字越小身份越高（ADMIN=0 … CS=4，見 config/constants.php），
     * 所以「身份高→低」是 level 升冪。
     *
     * 年資一律「長→短」當第二層：同身份時資深的排前面。
     * 沒填入職日或填了未來日期的，calcTenureMonths 回 -1，自然落到最後。
     */

    /**
     * 把排序下拉還原成 HTML 裡的預設值
     *
     * 不要在重設的地方寫死選項字串 —— 改了 option 的預設就會變成
     * 「載入時是身份排序、按了重設卻跳回 ID 排序」。
     *
     * 用 attribute selector 而不是 `:selected`：後者選到的是「使用者當前選的」，
     * 那正是要被重設掉的值。真的沒有 selected 屬性就退回第一個選項。
     *
     * @param {string} selector 排序下拉的選擇器
     */
    function resetSortSelect(selector) {
        var $sort = $(selector);

        $sort.val($sort.find('option[selected]').val() || $sort.find('option').first().val());
    }

    /**
     * 身份為主、年資（長→短）為次
     *
     * @param {number} dir 1 = 身份高→低，-1 = 身份低→高
     */
    function byLevelThenTenure(dir) {
        return function (a, b) {
            var diff = dir * (a.level - b.level);

            return diff !== 0 ? diff : calcTenureMonths(b.hired_at) - calcTenureMonths(a.hired_at);
        };
    }

    /**
     * 年資為主、身份（高→低）為次
     *
     * @param {number} dir 1 = 年資短→長，-1 = 年資長→短
     */
    function byTenureThenLevel(dir) {
        return function (a, b) {
            var diff = dir * (calcTenureMonths(a.hired_at) - calcTenureMonths(b.hired_at));

            return diff !== 0 ? diff : a.level - b.level;
        };
    }

    function filterStaffData(list) {
        var acct = ($('#staff-search-account').val() || '').toLowerCase();
        var name = ($('#staff-search-name').val() || '').toLowerCase();
        var level = $('#staff-search-level').val();
        var tenureOp = $('#staff-search-tenure-op').val();
        var tenureYears = parseInt($('#staff-search-tenure-years').val(), 10) || 0;
        var tenureMonths = parseInt($('#staff-search-tenure-months').val(), 10) || 0;
        var tenureThreshold = tenureYears * 12 + tenureMonths;

        var filtered = list.filter(function (s) {
            if (acct && (s.account || '').toLowerCase().indexOf(acct) === -1) return false;
            if (name && (s.nickname || '').toLowerCase().indexOf(name) === -1) return false;
            if (level && s.level !== parseInt(level, 10)) return false;
            if (tenureOp) {
                var months = calcTenureMonths(s.hired_at);
                if (months < 0) return false;
                if (tenureOp === 'gte' && months < tenureThreshold) return false;
                if (tenureOp === 'lte' && months > tenureThreshold) return false;
            }
            return true;
        });

        var sort = $('#staff-sort').val();
        if (sort === 'tenure_desc') {
            filtered.sort(byTenureThenLevel(-1));
        } else if (sort === 'tenure_asc') {
            filtered.sort(byTenureThenLevel(1));
        } else if (sort === 'level_asc') {
            filtered.sort(byLevelThenTenure(1));
        } else if (sort === 'level_desc') {
            filtered.sort(byLevelThenTenure(-1));
        }

        return filtered;
    }

    function renderStaffTable(list) {
        list = filterStaffData(list);
        var $tbody = $('#staff-table-body');
        if (!list.length) { $tbody.html('<tr><td colspan="8" class="table-empty"><i class="fas fa-user-slash"></i>' + I18N.no_data + '</td></tr>'); return; }
        var html = '';
        list.forEach(function (s, idx) {
            html += '<tr>';
            html += '<td class="col-idx">' + (idx + 1) + '</td>';
            html += '<td>' + s.account + '</td>';
            html += '<td><span class="cell-stack__main">' + s.nickname + '</span></td>';
            html += '<td>' + levelBadge(s.level) + '</td>';
            html += '<td class="col-tight">' + (s.hired_at || '<span class="text-muted">' + I18N.not_set + '</span>') + '</td>';
            html += '<td class="col-tight">' + (s.resigned_at ? s.resigned_at : '<span class="badge bg-success">' + I18N.status_on_job_now + '</span>') + '</td>';
            html += '<td class="col-tight">' + (s.tenure || '-') + '</td>';
            html += '<td class="col-tight">' + annualLeaveCell(s.annual_leave) + '</td>';
            if (canEdit) {
                html += '<td class="col-actions"><div class="row-actions"><button class="btn btn-sm btn-outline-secondary btn-icon btn-transition js-staff-edit" data-id="' + s.id + '" data-nickname="' + s.nickname + '" data-hired="' + (s.hired_at || '') + '" data-resigned="' + (s.resigned_at || '') + '"><i class="fas fa-edit btn-icon-wrapper"></i>' + I18N.action_edit + '</button></div></td>';
            }
            html += '</tr>';
        });
        $tbody.html(html);
        bindStaffEdit();
    }

    function renderStaffCards(list) {
        list = filterStaffData(list);
        var $c = $('#staff-card-list');
        if (!list.length) { $c.html('<p class="text-muted text-center py-4">' + I18N.no_data + '</p>'); return; }
        var html = '';
        list.forEach(function (s) {
            html += '<div class="card mb-2 shadow-sm"><div class="card-body py-3">';
            html += '<div class="data-card__head mb-2"><div><div class="cell-stack__main">' + s.nickname + '</div><div class="cell-stack__sub">' + s.account + '</div></div>';
            if (canEdit) {
                html += '<button class="btn btn-sm btn-outline-secondary btn-icon btn-transition js-staff-edit" data-id="' + s.id + '" data-nickname="' + s.nickname + '" data-hired="' + (s.hired_at || '') + '" data-resigned="' + (s.resigned_at || '') + '"><i class="fas fa-edit btn-icon-wrapper"></i>' + I18N.action_edit + '</button>';
            }
            html += '</div>';
            html += '<div class="data-card__row"><span>' + I18N.field_hired_at + '</span><span>' + (s.hired_at || I18N.not_set) + '</span></div>';
            html += '<div class="data-card__row"><span>' + I18N.field_resigned_at + '</span><span>' + (s.resigned_at || '<span class="badge bg-success">' + I18N.status_on_job_now + '</span>') + '</span></div>';
            html += '<div class="data-card__row"><span>' + I18N.field_tenure + '</span><span>' + (s.tenure || '-') + '</span></div>';
            html += '</div></div>';
        });
        $c.html(html);
        bindStaffEdit();
    }

    function bindStaffEdit() {
        $('.js-staff-edit').off('click').on('click', function () {
            var $btn = $(this);
            $('#staff-edit-id').val($btn.data('id'));
            $('#staff-edit-title').text(I18N.action_edit + ' - ' + $btn.data('nickname'));
            var hired = $btn.data('hired') || '';
            $('#staff-hired-at').val(hired);
            $('#staff-resigned-at').val($btn.data('resigned') || '');
            calcTenure(hired);
            showBsModal('modal-staff-edit');
        });
    }

    function calcTenure(dateStr) {
        var $el = $('#staff-tenure-hint');
        if (!dateStr) { $el.text(''); return; }
        var hired = new Date(dateStr + 'T00:00:00');
        var now = new Date();
        now.setHours(0, 0, 0, 0);
        if (hired > now) { $el.text(I18N.not_yet_hired); return; }
        var y = now.getFullYear() - hired.getFullYear();
        var m = now.getMonth() - hired.getMonth();
        var d = now.getDate() - hired.getDate();
        if (d < 0) { m--; d += new Date(now.getFullYear(), now.getMonth(), 0).getDate(); }
        if (m < 0) { y--; m += 12; }
        var parts = [];
        if (y > 0) parts.push(y + ' ' + I18N.unit_year);
        if (m > 0) parts.push(m + ' ' + I18N.unit_month);
        if (d > 0) parts.push(d + ' ' + I18N.unit_day);
        $el.text(parts.length ? I18N.tenure_prefix + parts.join(' ') : I18N.hired_today);
    }
    $('#staff-hired-at').on('change', function () { calcTenure($(this).val()); });

    $('#form-staff-edit').on('submit', function (e) {
        e.preventDefault();
        $.ajax({
            url: '/admin/staff-manage/ajax-update/' + $('#staff-edit-id').val(),
            method: 'PUT',
            headers: { 'X-CSRF-TOKEN': csrfToken },
            contentType: 'application/json',
            data: JSON.stringify({
                hired_at: $('#staff-hired-at').val() || null,
                resigned_at: $('#staff-resigned-at').val() || null,
            }),
            success: function (body) {
                hideBsModal(document.getElementById('modal-staff-edit'));
                setTimeout(function () { showMsg(body.message || I18N.msg.updated); loadList(); }, 400);
            },
            error: function (xhr) { showMsg((xhr.responseJSON && xhr.responseJSON.message) || I18N.msg.update_failed); }
        });
    });

    // ---------------------------------------------------------------
    //  設備管理 Tab
    // ---------------------------------------------------------------

    function calcEqDuration(receivedAt, returnedAt) {
        if (!receivedAt) { return ''; }
        var start = new Date(receivedAt + 'T00:00:00');
        var end = returnedAt ? new Date(returnedAt + 'T00:00:00') : new Date();
        end.setHours(0, 0, 0, 0);
        if (end < start) { return ''; }
        var y = end.getFullYear() - start.getFullYear();
        var m = end.getMonth() - start.getMonth();
        var d = end.getDate() - start.getDate();
        if (d < 0) { m--; d += new Date(end.getFullYear(), end.getMonth(), 0).getDate(); }
        if (m < 0) { y--; m += 12; }
        var parts = [];
        if (y > 0) parts.push(y + I18N.unit_year);
        if (m > 0) parts.push(m + I18N.unit_month);
        parts.push(d + I18N.unit_day);
        return (returnedAt ? '' : I18N.duration_used) + parts.join(' ');
    }

    function eqStatusBadge(eq) {
        if (eq.returned_at) return '<span class="badge bg-secondary">' + I18N.eq_returned + '</span>';
        if (eq.received_at) return '<span class="badge bg-success">' + I18N.eq_in_use + '</span>';
        return '<span class="badge bg-warning text-dark">' + I18N.eq_not_received + '</span>';
    }

    function calcEqDurationMonths(receivedAt, returnedAt) {
        if (!receivedAt) return -1;
        var start = new Date(receivedAt + 'T00:00:00');
        var end = returnedAt ? new Date(returnedAt + 'T00:00:00') : new Date();
        end.setHours(0, 0, 0, 0);
        if (end < start) return -1;
        return (end.getFullYear() - start.getFullYear()) * 12 + (end.getMonth() - start.getMonth());
    }

    function filterEqData(list) {
        var fAccount = ($('#eq-search-account').val() || '').toLowerCase();
        var fName = ($('#eq-search-name').val() || '').toLowerCase();
        var fEq = ($('#eq-search-eq').val() || '').toLowerCase();
        var fSerial = ($('#eq-search-serial').val() || '').toLowerCase();
        var fDurationOp = $('#eq-search-duration-op').val();
        var fDurationYears = parseInt($('#eq-search-duration-years').val(), 10) || 0;
        var fDurationMonths = parseInt($('#eq-search-duration-months').val(), 10) || 0;
        var fDurationThreshold = fDurationYears * 12 + fDurationMonths;
        var fStatus = $('#eq-search-status').val();

        var result = [];
        list.forEach(function (s) {
            if (!s.equipments || !s.equipments.length) return;
            s.equipments.forEach(function (eq, eqIdx) {
                if (fAccount && (s.account || '').toLowerCase().indexOf(fAccount) === -1) return;
                if (fName && (s.nickname || '').toLowerCase().indexOf(fName) === -1) return;
                if (fEq && (eq.name || '').toLowerCase().indexOf(fEq) === -1) return;
                if (fSerial && (eq.serial || '').toLowerCase().indexOf(fSerial) === -1) return;
                if (fStatus) {
                    if (fStatus === 'in_use' && (!eq.received_at || eq.returned_at)) return;
                    if (fStatus === 'returned' && !eq.returned_at) return;
                    if (fStatus === 'not_received' && eq.received_at) return;
                }
                if (fDurationOp) {
                    var months = calcEqDurationMonths(eq.received_at, eq.returned_at);
                    if (months < 0) return;
                    if (fDurationOp === 'gte' && months < fDurationThreshold) return;
                    if (fDurationOp === 'lte' && months > fDurationThreshold) return;
                }
                result.push({ user: s, eq: eq, eqIdx: eqIdx });
            });
        });

        var eqSort = $('#eq-sort').val();
        if (eqSort === 'received_desc') {
            result.sort(function (a, b) { return (b.eq.received_at || '').localeCompare(a.eq.received_at || ''); });
        } else if (eqSort === 'received_asc') {
            result.sort(function (a, b) { return (a.eq.received_at || '').localeCompare(b.eq.received_at || ''); });
        } else if (eqSort === 'duration_desc') {
            result.sort(function (a, b) { return calcEqDurationMonths(b.eq.received_at, b.eq.returned_at) - calcEqDurationMonths(a.eq.received_at, a.eq.returned_at); });
        } else if (eqSort === 'duration_asc') {
            result.sort(function (a, b) { return calcEqDurationMonths(a.eq.received_at, a.eq.returned_at) - calcEqDurationMonths(b.eq.received_at, b.eq.returned_at); });
        }

        return result;
    }

    function renderEqTable(list) {
        var filtered = filterEqData(list);
        var $tbody = $('#eq-table-body');
        var colCount = canEdit ? 10 : 9;

        if (!filtered.length) { $tbody.html('<tr><td colspan="' + colCount + '" class="table-empty"><i class="fas fa-laptop"></i>' + I18N.no_equipment + '</td></tr>'); return; }

        var html = '';
        filtered.forEach(function (item, idx) {
            var eq = item.eq;
            html += '<tr>';
            html += '<td class="col-idx">' + (idx + 1) + '</td>';
            html += '<td><span class="cell-stack__main">' + item.user.nickname + '</span></td>';
            html += '<td>' + (eq.name || '-') + '</td>';
            html += '<td>' + (eq.model || '-') + '</td>';
            html += '<td>' + (eq.serial || '-') + '</td>';
            html += '<td class="col-tight">' + (eq.received_at || '-') + '</td>';
            html += '<td class="col-tight">' + (eq.returned_at || '-') + '</td>';
            html += '<td class="col-tight">' + calcEqDuration(eq.received_at, eq.returned_at) + '</td>';
            html += '<td>' + eqStatusBadge(eq) + '</td>';
            if (canEdit) {
                /*
                 * ⚠ 「編輯」每一列都有，「歸還」只有在用中的才有（需求方
                 * 2026-11-01：設備管理的操作要有一個編輯）。
                 *
                 * 編輯開的是既有的 `modal-eq-edit` —— 那支 modal 與送出邏輯
                 * 本來就寫好了，只是**從來沒有任何按鈕打得開它**。
                 *
                 * ⚠ 它編的是**那個人的整份設備清單**不是單一台：後端
                 * `ajax-update` 收的是整個 `equipments` 陣列（欄位存在
                 * `user.equipments` JSON 裡，沒有獨立的設備資料表）。
                 */
                html += '<td class="col-actions"><div class="row-actions">';
                html += '<button class="btn btn-sm btn-outline-secondary btn-icon btn-transition js-eq-edit" data-user-id="' + item.user.id + '" data-user-name="' + item.user.nickname + '"><i class="fas fa-edit btn-icon-wrapper"></i>' + I18N.action_edit + '</button>';
                if (eq.received_at && !eq.returned_at) {
                    html += '<button class="btn btn-sm btn-outline-secondary btn-icon btn-transition js-eq-return" data-user-id="' + item.user.id + '" data-eq-idx="' + item.eqIdx + '" data-eq-name="' + (item.eq.name || I18N.field_equipment) + '" data-user-name="' + item.user.nickname + '"><i class="fas fa-undo btn-icon-wrapper"></i>' + I18N.action_return + '</button>';
                }
                html += '</div></td>';
            }
            html += '</tr>';
        });
        $tbody.html(html);
        bindEqReturn();
    }

    function renderEqCards(list) {
        var filtered = filterEqData(list);
        var $c = $('#eq-card-list');

        if (!filtered.length) { $c.html('<p class="text-muted text-center py-4">' + I18N.no_equipment + '</p>'); return; }

        var html = '';
        filtered.forEach(function (item) {
            var eq = item.eq;
            html += '<div class="card mb-2 shadow-sm"><div class="card-body py-3">';
            html += '<div class="data-card__head mb-2"><span class="cell-stack__main">' + item.user.nickname + '</span>' + eqStatusBadge(eq) + '</div>';
            html += '<div class="data-card__row"><span>' + I18N.field_equipment + '</span><span>' + (eq.name || '-') + '</span></div>';
            html += '<div class="data-card__row"><span>' + I18N.field_model + '</span><span>' + (eq.model || '-') + '</span></div>';
            html += '<div class="data-card__row"><span>' + I18N.field_serial + '</span><span>' + (eq.serial || '-') + '</span></div>';
            if (eq.received_at) html += '<div class="data-card__row"><span>' + I18N.field_received + '</span><span>' + eq.received_at + '</span></div>';
            if (eq.returned_at) html += '<div class="data-card__row"><span>' + I18N.field_returned + '</span><span>' + eq.returned_at + '</span></div>';
            var dur = calcEqDuration(eq.received_at, eq.returned_at);
            if (dur) html += '<div class="data-card__row"><span>' + I18N.field_duration_short + '</span><span>' + dur + '</span></div>';
            if (canEdit && eq.received_at && !eq.returned_at) {
                // 手機卡片跟桌機表格要有一樣的操作，不然同一件事在小螢幕上做不到
                html += '<div class="row-actions mt-2">';
                html += '<button class="btn btn-sm btn-outline-secondary btn-icon btn-transition js-eq-edit" data-user-id="' + item.user.id + '" data-user-name="' + item.user.nickname + '"><i class="fas fa-edit btn-icon-wrapper"></i>' + I18N.action_edit + '</button>';
                html += '<button class="btn btn-sm btn-outline-secondary btn-icon btn-transition js-eq-return" data-user-id="' + item.user.id + '" data-eq-idx="' + item.eqIdx + '"><i class="fas fa-undo btn-icon-wrapper"></i>' + I18N.action_return + '</button>';
                html += '</div>';
            }
            html += '</div></div>';
        });
        $c.html(html);
        bindEqReturn();
    }

    function bindEqReturn() {
        $('.js-eq-return').off('click').on('click', function () {
            var userId = $(this).data('user-id');
            var eqIdx = $(this).data('eq-idx');
            var eqName = $(this).data('eq-name') || I18N.field_equipment;
            var userName = $(this).data('user-name') || '';

            $('#eq-return-user-id').val(userId);
            $('#eq-return-eq-idx').val(eqIdx);
            var target = null;
            staffData.forEach(function (s) { if (s.id === parseInt(userId, 10)) { target = s; } });
            var eq = (target && target.equipments) ? target.equipments[eqIdx] : {};

            var confirmHtml = '<p><strong>' + I18N.return_confirm + '</strong></p>';
            confirmHtml += '<table class="table table-sm text-start mt-2"><tbody>';
            confirmHtml += '<tr><th style="width:80px">' + I18N.field_staff + '</th><td>' + userName + '</td></tr>';
            confirmHtml += '<tr><th>' + I18N.field_equipment + '</th><td>' + eqName + '</td></tr>';
            if (eq.model) confirmHtml += '<tr><th>' + I18N.field_model + '</th><td>' + eq.model + '</td></tr>';
            if (eq.serial) confirmHtml += '<tr><th>' + I18N.field_serial + '</th><td>' + eq.serial + '</td></tr>';
            if (eq.received_at) confirmHtml += '<tr><th>' + I18N.field_received_at + '</th><td>' + eq.received_at + '</td></tr>';
            confirmHtml += '<tr><th>' + I18N.return_date + '</th><td><strong>' + new Date().toISOString().substring(0, 10) + '</strong>（' + I18N.today + '）</td></tr>';
            var dur = calcEqDuration(eq.received_at, null);
            if (dur) confirmHtml += '<tr><th>' + I18N.field_duration + '</th><td>' + dur + '</td></tr>';
            confirmHtml += '</tbody></table>';
            $('#eq-return-confirm-text').html(confirmHtml);
            showBsModal('modal-eq-return-confirm');
        });
    }

    $('#btn-eq-return-ok').on('click', function () {
        var userId = parseInt($('#eq-return-user-id').val(), 10);
        var eqIdx = parseInt($('#eq-return-eq-idx').val(), 10);
        var $btn = $(this);
        $btn.prop('disabled', true);

        var target = null;
        staffData.forEach(function (s) { if (s.id === userId) { target = s; } });
        if (!target) { $btn.prop('disabled', false); return; }
        var eqs = JSON.parse(JSON.stringify(target.equipments || []));
        if (eqs[eqIdx]) {
            eqs[eqIdx].returned_at = new Date().toISOString().substring(0, 10);
        }

        $.ajax({
            url: '/admin/staff-manage/ajax-update/' + userId,
            method: 'PUT',
            headers: { 'X-CSRF-TOKEN': csrfToken },
            contentType: 'application/json',
            data: JSON.stringify({ equipments: eqs }),
            success: function (body) {
                hideBsModal(document.getElementById('modal-eq-return-confirm'));
                setTimeout(function () { showMsg(body.message || I18N.msg.returned); loadList(); }, 400);
                $btn.prop('disabled', false);
            },
            error: function (xhr) {
                hideBsModal(document.getElementById('modal-eq-return-confirm'));
                setTimeout(function () { showMsg((xhr.responseJSON && xhr.responseJSON.message) || I18N.msg.action_failed); }, 400);
                $btn.prop('disabled', false);
            }
        });
    });

    /**
     * 「編輯」：把那個人的整份設備清單載進 modal
     *
     * ⚠ 資料從已經在手上的 `staffData` 取，**不要再打一次 API** ——
     * 設備是 `user.equipments` 的 JSON 欄位，列表那支已經帶回來了。
     *
     * ⚠ 要傳**副本**（`JSON.parse(JSON.stringify(...))`）給 `renderEquipments()`：
     * 它會被使用者編輯，直接傳原物件的話，按取消也已經改到 `staffData`，
     * 而畫面上的表格是從那份資料畫出來的 —— 看起來像取消沒有生效。
     */
    $(document).on('click', '.js-eq-edit', function () {
        var userId = parseInt($(this).data('user-id'), 10);
        var staff = null;

        staffData.forEach(function (s) {
            if (s.id === userId) { staff = s; }
        });

        if (!staff) { showMsg(I18N.msg.action_failed); return; }

        $('#eq-edit-id').val(userId);
        $('#eq-edit-title').text(staff.nickname + ' — ' + I18N.equipment_manage);
        renderEquipments(JSON.parse(JSON.stringify(staff.equipments || [])));
        showBsModal('modal-eq-edit');
    });

    function renderEquipments(list) {
        var $c = $('#staff-equipments-list');
        $c.empty();
        if (!list.length) { $c.html('<p class="text-muted mb-0" style="font-size:0.875rem">' + I18N.no_equipment_yet + '</p>'); return; }
        list.forEach(function (eq, idx) {
            var duration = calcEqDuration(eq.received_at, eq.returned_at);
            var html = '<div class="border rounded p-2 mb-2 position-relative js-eq-item">';
            html += '<button type="button" class="btn-close position-absolute top-0 end-0 m-1 js-remove-eq" data-idx="' + idx + '" style="font-size:0.5rem"></button>';
            html += '<div class="row g-2 mb-1">';
            html += '<div class="col-md-4"><input type="text" class="form-control form-control-sm js-eq-name" placeholder="' + I18N.field_eq_name + '" value="' + (eq.name || '').replace(/"/g, '&quot;') + '"></div>';
            html += '<div class="col-md-4"><input type="text" class="form-control form-control-sm js-eq-model" placeholder="' + I18N.field_model + '" value="' + (eq.model || '').replace(/"/g, '&quot;') + '"></div>';
            html += '<div class="col-md-4"><input type="text" class="form-control form-control-sm js-eq-serial" placeholder="' + I18N.field_serial + '" value="' + (eq.serial || '').replace(/"/g, '&quot;') + '"></div>';
            html += '</div>';
            html += '<div class="row g-2">';
            html += '<div class="col-md-4"><label style="font-size:0.75rem" class="text-muted">' + I18N.field_received_at + '</label><input type="date" class="form-control form-control-sm js-eq-received-at" value="' + (eq.received_at || '') + '"></div>';
            html += '<div class="col-md-4"><label style="font-size:0.75rem" class="text-muted">' + I18N.field_returned_at + '</label><input type="date" class="form-control form-control-sm js-eq-returned-at" value="' + (eq.returned_at || '') + '"></div>';
            html += '<div class="col-md-4 d-flex align-items-end"><span class="text-muted" style="font-size:0.8125rem;padding-bottom:0.375rem">' + duration + '</span></div>';
            html += '</div></div>';
            $c.append(html);
        });
    }

    $('#btn-staff-add-eq').on('click', function () {
        var cur = getEqData();
        cur.push({ name: '', model: '', serial: '', received_at: '', returned_at: '' });
        renderEquipments(cur);
    });

    $(document).on('click', '.js-remove-eq', function () {
        var cur = getEqData();
        cur.splice(parseInt($(this).data('idx'), 10), 1);
        renderEquipments(cur);
    });

    function getEqData() {
        var list = [];
        $('.js-eq-item').each(function () {
            list.push({
                name: $(this).find('.js-eq-name').val(),
                model: $(this).find('.js-eq-model').val(),
                serial: $(this).find('.js-eq-serial').val(),
                received_at: $(this).find('.js-eq-received-at').val() || null,
                returned_at: $(this).find('.js-eq-returned-at').val() || null
            });
        });
        return list;
    }

    $('#form-eq-edit').on('submit', function (e) {
        e.preventDefault();
        $.ajax({
            url: '/admin/staff-manage/ajax-update/' + $('#eq-edit-id').val(),
            method: 'PUT',
            headers: { 'X-CSRF-TOKEN': csrfToken },
            contentType: 'application/json',
            data: JSON.stringify({ equipments: getEqData() }),
            success: function (body) {
                hideBsModal(document.getElementById('modal-eq-edit'));
                setTimeout(function () { showMsg(body.message || I18N.msg.updated); loadList(); }, 400);
            },
            error: function (xhr) { showMsg((xhr.responseJSON && xhr.responseJSON.message) || I18N.msg.update_failed); }
        });
    });

    // 新增設備
    $('#btn-open-add-eq').on('click', function () {
        $('#form-add-eq')[0].reset();
        showBsModal('modal-add-eq');
    });

    $('#form-add-eq').on('submit', function (e) {
        e.preventDefault();
        var userId = $('#add-eq-user').val();
        if (!userId) { showMsg(I18N.please_select + I18N.field_holder); return; }

        // 找到該用戶現有設備，加入新的
        var target = null;
        staffData.forEach(function (s) { if (s.id === parseInt(userId, 10)) { target = s; } });
        var existing = (target && target.equipments) ? JSON.parse(JSON.stringify(target.equipments)) : [];
        existing.push({
            name: $('#add-eq-name').val(),
            model: $('#add-eq-model').val() || null,
            serial: $('#add-eq-serial').val() || null,
            received_at: $('#add-eq-received-at').val() || null,
            returned_at: null
        });

        $.ajax({
            url: '/admin/staff-manage/ajax-update/' + userId,
            method: 'PUT',
            headers: { 'X-CSRF-TOKEN': csrfToken },
            contentType: 'application/json',
            data: JSON.stringify({ equipments: existing }),
            success: function (body) {
                hideBsModal(document.getElementById('modal-add-eq'));
                setTimeout(function () { showMsg(body.message || I18N.msg.added); loadList(); }, 400);
            },
            error: function (xhr) { showMsg((xhr.responseJSON && xhr.responseJSON.message) || I18N.msg.action_failed); }
        });
    });

    // 人員搜尋
    $('#btn-staff-search').on('click', function () { renderStaffTable(staffData); renderStaffCards(staffData); });
    $('#btn-staff-reset').on('click', function () {
        $('#staff-search-account, #staff-search-name, #staff-search-tenure-years, #staff-search-tenure-months').val('');
        $('#staff-search-level, #staff-search-tenure-op').val('');
        resetSortSelect('#staff-sort');
        renderStaffTable(staffData); renderStaffCards(staffData);
    });
    var $staffCollapse = $('#staff-search-collapse');
    var $staffToggle = $('#staff-collapse-toggle');
    $staffCollapse.on('show.bs.collapse', function () { $staffToggle.text(I18N.action_collapse); });
    $staffCollapse.on('hide.bs.collapse', function () { $staffToggle.text(I18N.action_expand); });

    // 折疊切換
    var $eqCollapse = $('#eq-search-collapse');
    var $eqToggle = $('#eq-collapse-toggle');
    $eqCollapse.on('show.bs.collapse', function () { $eqToggle.text(I18N.action_collapse); });
    $eqCollapse.on('hide.bs.collapse', function () { $eqToggle.text(I18N.action_expand); });

    // 搜尋與重置
    $('#btn-eq-search').on('click', function () { renderEqTable(staffData); renderEqCards(staffData); });
    $('#btn-eq-reset').on('click', function () {
        $('#eq-search-account, #eq-search-name, #eq-search-eq, #eq-search-serial, #eq-search-duration-years, #eq-search-duration-months').val('');
        $('#eq-search-duration-op, #eq-search-status').val('');
        resetSortSelect('#eq-sort');
        renderEqTable(staffData); renderEqCards(staffData);
    });
    // 切到設備 Tab 時刷新
    $('button[data-bs-target="#tab-equipment"]').on('shown.bs.tab', function () {
        renderEqTable(staffData); renderEqCards(staffData);
    });

    /*
     * 沒有 staff_manage.view 的人只看得到消耗品分頁 —— 人員與設備的
     * DOM 根本不存在，而 ajax-list 也會回 403。整套不要啟動。
     */
    if ($config.data('can-view-staff') === 1) {
        loadList();
    }
});
