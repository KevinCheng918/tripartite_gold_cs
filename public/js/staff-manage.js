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

    // 展開選單時，Escape 只關閉選項，避免同時關掉正在編輯的彈窗。
    document.addEventListener('keydown', function (event) {
        if (event.key !== 'Escape' || !CSS.supports('selector(select:open)')) { return; }

        if (event.target.closest('.staff-modal select:open')) { event.stopPropagation(); }
    }, true);

    var csrfToken = $('meta[name="csrf-token"]').attr('content');

    /*
     * 一次帶進整包語系，免得散落數十個 data 屬性。
     *
     * ⚠ 整包都進來是刻意的：這一支用到的 `I18N.*` 有數十個鍵，
     * 一個一個列成 data 屬性只會變成另一種散落。
     */
    var I18N = JSON.parse($config.attr('data-i18n'));
    var dialogs = JSON.parse($config.attr('data-dialogs'));
    var labels = JSON.parse($config.attr('data-directory'));
    var accountTools = {};
    $('[data-account-tools]').each(function () {
        accountTools[this.dataset.accountTools] = this;
    });
    var canEdit = $config.data('can-edit') === 1;
    var levelIcons = JSON.parse($config.attr('data-level-icons'));
    var levelMap = JSON.parse($config.attr('data-level-map'));

    // 同一份資料同時用於文字與按鈕屬性，保留原始值供搜尋與編輯。
    function escapeValue(value) {
        if (value === null || value === undefined) { return ''; }

        return String(value).replace(/&/g, '&amp;').replace(/</g, '&lt;')
            .replace(/>/g, '&gt;').replace(/"/g, '&quot;');
    }

    function roleLabel(level) {
        return '<span class="personnel-role role-' + Number(level) + '"><span class="visually-hidden">' +
            I18N.field_level + ' </span><i aria-hidden="true" class="fas fa-' + (levelIcons[level] || 'user') + '"></i>' + escapeValue(levelMap[level]) + '</span>';
    }

    function detail(label, value) {
        return '<div><dt>' + label + '</dt><dd>' + (value || '—') + '</dd></div>';
    }

    /**
     * 人員列表的「本年度特休」那一格
     *
     * ⚠ **「還沒有特休」與「有特休但用完了」要分得開**：前者該寫「尚無額度」，
     * 後者該寫「剩 0」。都印 0 的話，主管會以為新人把特休請光了。
     * 判準是 `period_start` 是不是 null（後端刻意不把它夾成 0）。
     *
     * @param {Object} q
     * @returns {string}
     */
    function annualLeaveCell(q) {
        if (!q || !q.period_start) { return '<small>' + labels.no_leave + '</small>'; }

        var meter = q.available_hours > 0 ? '<progress aria-hidden="true" value="' +
            Math.max(0, q.remaining_hours) + '" max="' + Number(q.available_hours) + '"></progress>' : '';
        return '<strong>' + escapeValue(q.remaining_hours) + ' ' + I18N.unit_hours + '</strong>' + meter +
            '<small>' + I18N.total + ' ' + escapeValue(q.available_hours) + ' ' + I18N.unit_hours + ' · ' +
            escapeValue(q.entitled_days) + ' ' + I18N.unit_days + '</small>';
    }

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
                renderStaffCards(staffData);
                renderEqCards(staffData);
            },
            error: function () {
                $('#staff-card-list, #eq-card-list').text(I18N.msg.action_failed);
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
        $('#staff-search-status option[value!=""]').each(function () {
            var status = this.value;
            var count = list.filter(function (s) { return String(s.status) === status; }).length;
            this.dataset.label = this.dataset.label || this.textContent;
            this.textContent = this.dataset.label + ' (' + count + ')';
        });
        var onJob = list.filter(function (s) { return !s.resigned_at; }).length;
        var resigned = total - onJob;

        var levels = Object.keys(levelMap).map(function (level) {
            return metric(levelMap[level], byLevel[level] || 0);
        }).join('');
        $('#staff-stats').html(totalMetric(total, I18N.unit_person) +
            metric(I18N.status_on_job, onJob) + metric(I18N.status_resigned, resigned) +
            '<div class="personnel-levels">' + levels + '</div>');
    }

    function metric(label, count) {
        return '<span>' + label + ' <b>' + count + '</b></span>';
    }

    function totalMetric(count, unit) {
        return '<strong>' + I18N.total + ' <b>' + count + '</b> ' + unit + '</strong>';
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

        $('#eq-stats').html(totalMetric(total, I18N.unit_item) + metric(I18N.eq_in_use, inUse) +
            metric(I18N.eq_returned, returned) + metric(I18N.eq_not_received, notReceived));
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
        var status = $('#staff-search-status').val();
        var tenureOp = $('#staff-search-tenure-op').val();
        var tenureYears = parseInt($('#staff-search-tenure-years').val(), 10) || 0;
        var tenureMonths = parseInt($('#staff-search-tenure-months').val(), 10) || 0;
        var tenureThreshold = tenureYears * 12 + tenureMonths;

        var filtered = list.filter(function (s) {
            if (status && String(s.status) !== status) return false;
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

    function equipmentSummary(items) {
        var devices = (items || []).filter(function (item) {
            return item.received_at && !item.returned_at;
        });

        if (!devices.length) { return '<small>' + labels.none + '</small>'; }

        return devices.map(function (item) {
            return '<div>' + escapeValue(item.name || I18N.field_equipment) +
                (item.model ? '<small>' + escapeValue(item.model) + '</small>' : '') + '</div>';
        }).join('');
    }

    /** @param {Object[]} list 員工名單，含任職日期及年度特休 */
    function renderStaffCards(list) {
        var $list = $('#staff-card-list');
        // 篩選時保留帳號操作原有的事件與資料，依使用者 ID 放回對應列。
        $list.find('[data-account-tools]').detach();
        var html = filterStaffData(list).map(function (s) {
            var name = escapeValue(s.nickname || s.account);
            var initial = Array.from(s.nickname || s.account || '')[0] || '';
            var account = s.nickname && s.nickname !== s.account ? '<small>' + escapeValue(s.account) + '</small>' : '';
            var edit = canEdit ? '<button class="personnel-link js-staff-edit" data-id="' + s.id +
                '" data-nickname="' + name + '" data-hired="' + escapeValue(s.hired_at) +
                '" data-resigned="' + escapeValue(s.resigned_at) + '"><i class="fas fa-user-edit"></i>' +
                labels.employment + '</button>' : '';
            var state = s.resigned_at ? '<span class="personnel-state is-off">' + I18N.status_resigned + '</span>' :
                '<span class="personnel-state">' + I18N.status_on_job_now + '</span>';
            var dates = '<small>' + I18N.field_hired_at + ' ' + escapeValue(s.hired_at || I18N.not_set) + '</small>';
            if (s.resigned_at) {
                dates += '<small>' + I18N.field_resigned_at + ' ' + escapeValue(s.resigned_at) + '</small>';
            }

            return '<article class="personnel-profile" data-person="' + Number(s.id) + '">' +
                '<div class="personnel-name"><span class="personnel-avatar" aria-hidden="true">' +
                escapeValue(initial.toUpperCase()) + '</span><div class="roster-id"><strong>' + name + '</strong>' +
                account + '</div>' + roleLabel(s.level) + state + '</div>' +
                '<div class="roster-sections"><section class="roster-work"><h3><i class="fas fa-briefcase"></i>' +
                labels.work + edit + '</h3><dl>' +
                detail(I18N.field_tenure, escapeValue(s.tenure || '—') + dates) +
                detail(labels.leave, annualLeaveCell(s.annual_leave)) + '</dl></section>' +
                '<section class="roster-stock"><h3><i class="fas fa-box-open"></i>' + labels.stock + '</h3><dl>' +
                detail(labels.equipment, equipmentSummary(s.equipments)) +
                detail(labels.supplies, '<div data-supplies="' + Number(s.id) + '">' + I18N.loading + '</div>') +
                '</dl></section></div></article>';
        }).join('');

        $list.html(html || '<p class="personnel-empty">' + I18N.no_data + '</p>');
        $list.find('[data-person]').each(function () {
            var tools = accountTools[this.dataset.person];

            if (!tools) { return; }

            this.appendChild(tools);
        });
        bindStaffEdit();
        document.dispatchEvent(new CustomEvent('staff:rendered'));
    }

    function bindStaffEdit() {
        $('.js-staff-edit').off('click').on('click', function () {
            var $btn = $(this);
            $('#staff-edit-id').val($btn.data('id'));
            $('#staff-edit-title').text(labels.employment + ' · ' + $btn.data('nickname'));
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
        if (eq.returned_at) { return '<span class="personnel-state is-off">' + I18N.eq_returned + '</span>'; }
        if (eq.received_at) { return '<span class="personnel-state">' + I18N.eq_in_use + '</span>'; }

        return '<span class="personnel-state is-pending">' + I18N.eq_not_received + '</span>';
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

    // 編輯仍開啟持有人的整份清單，歸還則使用原始設備索引。
    function equipmentActions(item) {
        if (!canEdit) { return ''; }

        var owner = ' data-user-id="' + item.user.id + '" data-user-name="' + escapeValue(item.user.nickname) + '"';
        var edit = '<button class="personnel-link js-eq-edit"' + owner +
            '><i class="fas fa-pen"></i>' + I18N.action_edit + '</button>';
        if (!item.eq.received_at || item.eq.returned_at) { return edit; }

        return edit + '<button class="personnel-link js-eq-return"' + owner +
            ' data-eq-idx="' + item.eqIdx + '" data-eq-name="' + escapeValue(item.eq.name || I18N.field_equipment) +
            '"><i class="fas fa-undo"></i>' + I18N.action_return + '</button>';
    }

    /** @param {Object[]} list 員工及各自的設備領用紀錄 */
    function renderEqCards(list) {
        var html = filterEqData(list).map(function (item) {
            var eq = item.eq;
            var owner = item.user;
            var account = owner.account !== owner.nickname ? '<small>' + escapeValue(owner.account) + '</small>' : '';
            return '<article class="personnel-asset"><div class="personnel-device">' +
                '<i class="fas fa-barcode"></i>' +
                '<strong>' + escapeValue(eq.name || I18N.field_equipment) + '</strong>' + eqStatusBadge(eq) +
                '<small>' + I18N.field_model + ' · ' + escapeValue(eq.model || '—') + '</small>' +
                '<small>' + I18N.field_serial + ' · ' + escapeValue(eq.serial || '—') + '</small></div><dl>' +
                detail(I18N.field_holder, escapeValue(owner.nickname) + account) +
                detail(I18N.field_received_at, escapeValue(eq.received_at)) +
                detail(I18N.field_returned_at, escapeValue(eq.returned_at)) +
                detail(I18N.field_duration, calcEqDuration(eq.received_at, eq.returned_at)) +
                '</dl><div class="personnel-actions">' + equipmentActions(item) + '</div></article>';
        }).join('');
        $('#eq-card-list').html(html || '<p class="personnel-empty">' + I18N.no_equipment + '</p>');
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
            confirmHtml += '<tr><th>' + I18N.field_staff + '</th><td>' + escapeValue(userName) + '</td></tr>';
            confirmHtml += '<tr><th>' + I18N.field_equipment + '</th><td>' + escapeValue(eqName) + '</td></tr>';
            if (eq.model) confirmHtml += '<tr><th>' + I18N.field_model + '</th><td>' + escapeValue(eq.model) + '</td></tr>';
            if (eq.serial) confirmHtml += '<tr><th>' + I18N.field_serial + '</th><td>' + escapeValue(eq.serial) + '</td></tr>';
            if (eq.received_at) confirmHtml += '<tr><th>' + I18N.field_received_at + '</th><td>' + escapeValue(eq.received_at) + '</td></tr>';
            confirmHtml += '<tr><th>' + I18N.return_date + '</th><td><strong>' + window.DateRange.today().from + '</strong>（' + I18N.today + '）</td></tr>';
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
            eqs[eqIdx].returned_at = window.DateRange.today().from;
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
        if (!list.length) { $c.html('<p class="text-muted mb-0">' + I18N.no_equipment_yet + '</p>'); return; }
        list.forEach(function (eq, idx) {
            var duration = calcEqDuration(eq.received_at, eq.returned_at);
            var html = '<section class="js-eq-item dialog-item">' +
                '<div class="dialog-item-heading"><strong>' + I18N.field_equipment + ' ' + (idx + 1) + '</strong>' +
                '<small>' + escapeValue(duration) + '</small>' +
                '<button type="button" class="btn js-remove-eq" data-idx="' + idx + '">' +
                '<i class="fas fa-trash-alt"></i> ' + dialogs.remove + '</button></div>' +
                equipmentField('name', I18N.field_eq_name, eq.name, 'text') +
                equipmentField('model', I18N.field_model, eq.model, 'text') +
                equipmentField('serial', I18N.field_serial, eq.serial, 'text') +
                equipmentField('received-at', I18N.field_received_at, eq.received_at, 'date') +
                equipmentField('returned-at', I18N.field_returned_at, eq.returned_at, 'date') + '</section>';
            $c.append(html);
        });
    }

    function equipmentField(key, label, value, type) {
        return '<label class="form-label">' + escapeValue(label) + '<input type="' + type +
            '" class="form-control js-eq-' + key + '" value="' + escapeValue(value) + '"></label>';
    }

    $('#btn-staff-add-eq').on('click', function () {
        var cur = getEqData();
        cur.push({ name: '', model: '', serial: '', received_at: '', returned_at: '' });
        renderEquipments(cur);
    });

    $(document).on('click', '.js-remove-eq', function () {
        var cur = getEqData();
        var index = parseInt($(this).data('idx'), 10);
        cur.splice(index, 1);
        renderEquipments(cur);
        var next = $('.js-eq-name').get(Math.min(index, cur.length - 1));
        (next || document.getElementById('btn-staff-add-eq')).focus();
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
    $('#btn-staff-search').on('click', function () { renderStaffCards(staffData); });
    $('#btn-staff-reset').on('click', function () {
        $('#staff-search-account, #staff-search-name, #staff-search-tenure-years, #staff-search-tenure-months').val('');
        $('#staff-search-status, #staff-search-level, #staff-search-tenure-op').val('');
        resetSortSelect('#staff-sort');
        renderStaffCards(staffData);
    });
    // 搜尋與重置
    $('#btn-eq-search').on('click', function () { renderEqCards(staffData); });
    $('#btn-eq-reset').on('click', function () {
        $('#eq-search-account, #eq-search-name, #eq-search-eq, #eq-search-serial, #eq-search-duration-years, #eq-search-duration-months').val('');
        $('#eq-search-duration-op, #eq-search-status').val('');
        resetSortSelect('#eq-sort');
        renderEqCards(staffData);
    });
    // 切到設備 Tab 時刷新
    $('button[data-bs-target="#tab-equipment"]').on('shown.bs.tab', function () {
        renderEqCards(staffData);
    });

    /*
     * 沒有 staff_manage.view 的人只看得到消耗品分頁 —— 人員與設備的
     * DOM 根本不存在，而 ajax-list 也會回 403。整套不要啟動。
     */
    if ($config.data('can-view-staff') === 1) {
        var params = new URLSearchParams(window.location.search);
        var fields = { account: 'account', nickname: 'name', status: 'status', level: 'level' };
        Object.keys(fields).forEach(function (key) {
            if (!params.get(key)) { return; }

            $('#staff-search-' + fields[key]).val(params.get(key));
            $('#staff-search-collapse').addClass('show');
            $('[aria-controls="staff-search-collapse"]').attr('aria-expanded', 'true');
        });
        loadList();
    }
});
