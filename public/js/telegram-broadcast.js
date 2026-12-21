$(function () {
    var csrfToken = $('meta[name="csrf-token"]').attr('content');
    var pendingReload = false;

    // 一次帶進整包語系，免得散落數十個 blade 插值
    var config = document.getElementById('bc-workspace').dataset;
    var BC_I18N = JSON.parse(config.i18n);

    /**
     * 保留 select 的值、分組、表單驗證和 change 事件。
     * 清單在欄位內定位，避免手機原生選單脫離欄位。
     *
     * @param {HTMLSelectElement} select
     */
    function setupPicker(select) {
        var $select = $(select);
        var $wrap = $select.wrap('<div class="bc-picker"></div>').parent();
        var $button = $('<button type="button" class="form-select bc-trigger" aria-expanded="false">')
            .attr({ id: select.id + '-trigger', 'aria-controls': select.id + '-menu' })
            .appendTo($wrap);
        var $menu = $('<div class="bc-menu" hidden>').attr('id', select.id + '-menu').appendTo($wrap);
        var label = $select.attr('aria-label') || BC_I18N.template_project;

        $select.prop('hidden', true);
        $('label[for="' + select.id + '"]').attr('for', $button.attr('id'));

        function sync() {
            var text = $select.find(':selected').text();
            $button.text(text).attr('aria-label', label + ' · ' + text).removeAttr('aria-invalid');
            close();
        }

        function close() {
            $button.attr('aria-expanded', 'false');
            $menu.prop('hidden', true);
        }

        function open() {
            $('.bc-picker').not($wrap).trigger('bc-close');
            $menu.empty();
            var group = null;
            Array.prototype.forEach.call(select.options, function (option) {
                if (option.parentNode.tagName === 'OPTGROUP' && option.parentNode !== group) {
                    group = option.parentNode;
                    $('<div class="bc-menu-group">').text(group.label).appendTo($menu);
                }
                $('<button type="button">').text(option.text).val(option.value)
                    .attr('aria-pressed', String(option.selected)).prop('disabled', option.disabled).appendTo($menu);
            });
            $button.attr('aria-expanded', 'true');
            $menu.prop('hidden', false);
            var current = $menu.find('[aria-pressed="true"]')[0];
            $menu.scrollTop(current ? current.offsetTop - 36 : 0);
            $menu[0].scrollIntoView({ block: 'nearest' });
        }

        $button.on('click', function () {
            if ($menu.prop('hidden')) { open(); return; }
            close();
        });
        $menu.on('click', 'button', function () {
            if (select.value !== this.value) {
                $select.val(this.value).trigger('change');
            }
            close();
            $button.trigger('focus');
        });
        $wrap.on('keydown', function (e) {
            if (e.key === 'Escape' && !$menu.prop('hidden')) {
                e.preventDefault();
                e.stopPropagation();
                close();
                $button.trigger('focus');
                return;
            }
            if (e.key !== 'ArrowDown' && e.key !== 'ArrowUp') { return; }
            e.preventDefault();
            if ($menu.prop('hidden')) { open(); }
            var $options = $menu.find('button:enabled');
            var index = $options.index(e.target);
            var next = index < 0 ? select.selectedIndex : index + (e.key === 'ArrowDown' ? 1 : -1);
            $options.eq(Math.max(0, Math.min(next, $options.length - 1))).trigger('focus');
        });
        $wrap.on('bc-close', close);
        $select.on('change bc-sync', sync);
        $select.on('invalid', function (e) {
            e.preventDefault();
            $button.attr('aria-invalid', 'true').trigger('focus');
            open();
        });
        sync();
    }

    $(document).on('click focusin', function (e) {
        $('.bc-picker').not($(e.target).closest('.bc-picker')).trigger('bc-close');
    });
    $('#modal-template').on('hide.bs.modal', function () {
        $(this).find('.bc-picker').trigger('bc-close');
    });

    function showMessage(msg) {
        $('#modal-broadcast-msg-text').text(msg);
        showBsModal('modal-broadcast-msg');
    }

    /**
     * 確認視窗（專案規範不使用原生 confirm）
     *
     * @param {string}   text
     * @param {Function} onConfirm
     */
    function showConfirm(text, onConfirm) {
        $('#modal-broadcast-confirm-text').text(text);

        // 用 .off() 先解綁，否則連開兩次會把上一次的 callback 一起觸發
        $('#btn-broadcast-confirm-ok').off('click').on('click', function () {
            hideBsModal('modal-broadcast-confirm');
            onConfirm();
        });

        showBsModal('modal-broadcast-confirm');
    }

    document.getElementById('modal-broadcast-msg').addEventListener('hidden.bs.modal', function () {
        if (pendingReload) { location.reload(); }
    });

    // 篩選只改變清單可見項目，送出及總數都涵蓋所有已勾選的站台。
    var $groups = $('.bc-group-item');

    function updateSelectedCount() {
        var $visible = $groups.not('[hidden]').find('.bc-group-cb');
        var selected = $visible.filter(':checked').length;
        var total = $('.bc-group-cb:checked').length;
        $('#bc-selected-count').text(BC_I18N.selected_count.replace(':count', total));
        $('#bc-hidden-count').text(total > selected
            ? BC_I18N.hidden_count.replace(':count', total - selected) : '');
        $('#bc-select-all').prop({
            disabled: !$visible.length,
            checked: !!$visible.length && selected === $visible.length,
            indeterminate: selected > 0 && selected < $visible.length
        });
        $('#bc-no-groups').prop('hidden', $visible.length > 0);
    }

    function filterGroups() {
        var system = $('#bc-system-filter').val();
        var keyword = $('#bc-search').val().trim().toLowerCase();
        $groups.each(function () {
            this.hidden = !!(system && this.dataset.systemId !== system)
                || this.dataset.name.toLowerCase().indexOf(keyword) === -1;
        });
        updateSelectedCount();
    }

    function showAudience() {
        var selected = $('#target-selected').is(':checked');
        $('#bc-all-hint').prop('hidden', selected);
        $('#bc-group-checkboxes').prop('hidden', !selected);
        if (selected) { filterGroups(); }
    }

    $('input[name="target_type"]').on('change', showAudience);
    $('#bc-system-filter').on('change', filterGroups);
    $('#bc-search').on('input', filterGroups);
    $('#bc-select-all').on('change', function () {
        $groups.not('[hidden]').find('.bc-group-cb').prop('checked', this.checked);
        updateSelectedCount();
    });
    $groups.on('change', '.bc-group-cb', updateSelectedCount);
    showAudience();

    var bcImageFiles = [];

    $('#bc-images').on('change', function () {
        var newFiles = this.files;
        for (var i = 0; i < newFiles.length; i++) {
            bcImageFiles.push(newFiles[i]);
        }
        renderImagePreviews();
        // 清空 input 讓下次還能選同樣的檔案
        $(this).val('');
    });

    /**
     * @param {File} file
     * @returns {boolean}
     */
    function isImageFile(file) {
        return (file.type || '').indexOf('image/') === 0;
    }

    /**
     * 檔案大小顯示成 KB / MB
     *
     * @param {number} bytes
     * @returns {string}
     */
    function formatSize(bytes) {
        if (bytes < 1024 * 1024) { return Math.max(1, Math.round(bytes / 1024)) + ' KB'; }

        return (bytes / 1024 / 1024).toFixed(1) + ' MB';
    }

    /**
     * 移除鈕。用閉包記住 index，不放 data-remove ——
     * 縮圖是非同步載入的，靠屬性取 index 會對到錯的那一個
     *
     * @param {number} idx
     * @returns {jQuery}
     */
    function removeAttachButton(idx) {
        return $('<button type="button" class="btn btn-sm btn-danger position-absolute bc-remove">')
            .html('&times;')
            .on('click', function () {
                bcImageFiles.splice(idx, 1);
                renderImagePreviews();
            });
    }

    function renderImagePreviews() {
        var $preview = $('#bc-image-preview');
        $preview.empty();
        if (bcImageFiles.length === 0) { $preview.hide(); return; }

        // 同步依序建立節點，縮圖等 FileReader 回來再填 src，順序才與陣列一致
        bcImageFiles.forEach(function (file, idx) {
            var $wrap = $('<div class="position-relative">');

            if (isImageFile(file)) {
                var $img = $('<img class="bc-preview" alt="">');
                var reader = new FileReader();
                reader.onload = function (e) { $img.attr('src', e.target.result); };
                reader.readAsDataURL(file);
                $wrap.append($img);
            } else {
                $wrap.append(
                    $('<div class="d-flex flex-column justify-content-center px-2 bc-file">')
                        .append($('<i class="fas fa-file-alt text-muted mb-1">'))
                        .append($('<div class="text-truncate">').text(file.name).attr('title', file.name))
                        .append($('<div class="text-muted">').text(formatSize(file.size)))
                );
            }

            $wrap.append(removeAttachButton(idx));
            $preview.append($wrap);
        });

        $preview.show();
    }

    // 預約傳送：勾選才展開時間欄位，並把送出鈕文字換成「預約傳送」
    $('#bc-schedule-enable').on('change', function () {
        var on = $(this).is(':checked');
        $('#bc-schedule-wrap').toggleClass('d-none', !on);
        $('#btn-send').html(on
            ? '<i class="far fa-clock me-1"></i>' + BC_I18N.btn_schedule
            : '<i class="fas fa-paper-plane me-1"></i>' + BC_I18N.btn_send);

        // 預設帶「五分鐘後」，省得每次都要從頭選
        if (on && !$('#bc-scheduled-at').val()) {
            $('#bc-scheduled-at').val(localDatetimeValue(5));
        }
    });

    /**
     * 產生 datetime-local 需要的本地時間字串（YYYY-MM-DDTHH:mm）
     *
     * toISOString() 會轉成 UTC，直接拿來填會差時區，必須自己補零組字串。
     *
     * @param {number} minutesLater 從現在往後幾分鐘
     * @returns {string}
     */
    function localDatetimeValue(minutesLater) {
        var d = new Date(Date.now() + minutesLater * 60 * 1000);
        var pad = function (n) { return n < 10 ? '0' + n : String(n); };

        return d.getFullYear() + '-' + pad(d.getMonth() + 1) + '-' + pad(d.getDate())
            + 'T' + pad(d.getHours()) + ':' + pad(d.getMinutes());
    }

    /**
     * 還原送出鈕的文字（依目前是否勾選預約）
     */
    function resetSendButton() {
        var on = $('#bc-schedule-enable').is(':checked');
        $('#btn-send').prop('disabled', false).html(on
            ? '<i class="far fa-clock me-1"></i>' + BC_I18N.btn_schedule
            : '<i class="fas fa-paper-plane me-1"></i>' + BC_I18N.btn_send);
    }

    // 發送
    $('#form-broadcast').on('submit', function (e) {
        e.preventDefault();
        var content = $('#bc-content').val().trim();
        if (!content) { showMessage(BC_I18N.msg.content_required); return; }

        var targetType = parseInt($('input[name="target_type"]:checked').val(), 10);

        if (targetType === 2) {
            var ids = [];
            $('.bc-group-cb:checked').each(function () { ids.push(parseInt($(this).val(), 10)); });
            if (ids.length === 0) { showMessage(BC_I18N.msg.no_group_selected); return; }
        }

        var scheduledAt = '';
        if ($('#bc-schedule-enable').is(':checked')) {
            scheduledAt = $('#bc-scheduled-at').val();
            if (!scheduledAt) { showMessage(BC_I18N.msg.schedule_required); return; }

            // datetime-local 給的是 YYYY-MM-DDTHH:mm，後端要 YYYY-MM-DD HH:mm
            scheduledAt = scheduledAt.replace('T', ' ');
            if (new Date(scheduledAt.replace(' ', 'T')) <= new Date()) {
                showMessage(BC_I18N.msg.schedule_past);
                return;
            }
        }

        var formData = new FormData();
        formData.append('content', content);
        formData.append('target_type', targetType);
        if (scheduledAt) { formData.append('scheduled_at', scheduledAt); }

        if (targetType === 2) {
            ids.forEach(function (id) { formData.append('group_ids[]', id); });
        }

        // 圖片走 sendPhoto（客戶端看得到縮圖），其他走 sendDocument，後端驗證規則也不同
        bcImageFiles.forEach(function (file) {
            formData.append(isImageFile(file) ? 'images[]' : 'files[]', file);
        });

        /*
         * 選了建檔公告時，把「要帶走哪幾個附件」告訴後端。
         *
         * ⚠ 送的是 **id 與索引**，不是路徑 —— 路徑由後端拿 id 去資料庫查。
         * 讓前端送路徑等於開放「指定伺服器上任何檔案發給所有客人」。
         *
         * ⚠ **沒送索引＝一個都不帶**。FormData 沒辦法表達「空陣列」
         * （`append(name, '')` 會變成空字串，過不了 array 驗證），
         * 所以語意定成這樣，由這裡負責在選範本時就把全部索引放進
         * `keptTemplateImages` —— 使用者按叉掉才會變少。
         */
        if (selectedTemplate) {
            formData.append('template_id', selectedTemplate.id);
            keptTemplateImages.forEach(function (idx) { formData.append('keep_image_indexes[]', idx); });
            keptTemplateFiles.forEach(function (idx) { formData.append('keep_file_indexes[]', idx); });
        }

        $('#btn-send').prop('disabled', true).html('<i class="fas fa-spinner fa-spin me-1"></i>' + BC_I18N.sending);

        $.ajax({
            url: '/admin/telegram-broadcast/ajax-send',
            method: 'POST',
            headers: { 'X-CSRF-TOKEN': csrfToken },
            data: formData,
            processData: false,
            contentType: false,
            success: function (body) {
                resetSendButton();
                $('#bc-content').val('');
                bcImageFiles = [];
                renderImagePreviews();
                showMessage(body.message || BC_I18N.msg.send_success);
                pendingReload = true;
            },
            error: function (xhr) {
                resetSendButton();
                showMessage((xhr.responseJSON && xhr.responseJSON.message) || BC_I18N.msg.send_failed);
            }
        });
    });

    // 取消預約
    $(document).on('click', '.js-cancel-schedule', function () {
        var id = $(this).data('id');
        showConfirm(BC_I18N.msg.confirm_cancel, function () {
            $.ajax({
                url: '/admin/telegram-broadcast/ajax-cancel-schedule/' + id,
                method: 'PUT',
                headers: { 'X-CSRF-TOKEN': csrfToken },
                success: function (body) {
                    showMessage(body.message || BC_I18N.msg.cancel_success);
                    location.reload();
                },
                error: function (xhr) {
                    showMessage((xhr.responseJSON && xhr.responseJSON.message) || BC_I18N.msg.cancel_not_pending);
                }
            });
        });
    });

    /**
     * 待發送：只有預定對象，還沒有成敗可言
     *
     * @param {string[]} targets 站台名稱
     */
    function renderPendingTargets(targets) {
        var html = '';
        targets.forEach(function (name) {
            html += '<tr><td>' + $('<span>').text(name).html() + '</td>'
                + '<td class="text-center"><span class="badge bg-warning text-dark">' + BC_I18N.status_pending + '</span></td></tr>';
        });

        $('#send-detail-summary').html(
            '<span class="text-muted">' + BC_I18N.detail_total.replace(':count', targets.length) + '</span>'
        );
        $('#send-detail-body').html(html);
    }

    /**
     * 已發送：顯示每站台成敗
     *
     * @param {Object[]} results
     */
    function renderSendResults(results) {
        var successCount = 0;
        var failCount = 0;
        var html = '';

        results.forEach(function (r) {
            if (r.success) { successCount++; } else { failCount++; }
            html += '<tr>';
            html += '<td>' + $('<span>').text(r.name).html() + '</td>';
            html += '<td class="text-center">';
            if (r.success) {
                html += '<span class="badge bg-success">' + BC_I18N.field_success + '</span>';
            } else {
                html += '<span class="badge bg-danger">' + BC_I18N.field_fail + '</span>';
            }
            html += '</td></tr>';
        });

        $('#send-detail-summary').html(
            '<span class="text-muted">' + BC_I18N.detail_total.replace(':count', results.length) + '</span>' +
            '<span><span class="badge bg-success">' + successCount + '</span> ' + BC_I18N.field_success + '</span>' +
            (failCount > 0 ? '<span><span class="badge bg-danger">' + failCount + '</span> ' + BC_I18N.field_fail + '</span>' : '')
        );
        $('#send-detail-body').html(html);
    }

    // 發送明細
    $(document).on('click', '.js-show-send-detail', function () {
        var $badge = $(this);
        var isPending = String($badge.data('pending')) === '1';
        // 待發送的還沒送出，send_results 必然是空的，改看預定對象
        var rows = isPending ? ($badge.data('targets') || []) : ($badge.data('results') || []);

        var pendingAll = isPending && String($badge.data('target-type')) === '1';
        $('#send-detail-empty').toggle(!rows.length);
        $('#send-detail-table-wrap').toggle(!!rows.length);
        // 全部群組的預約在送出當下才決定對象，目前只能列出現有群組。
        $('#send-detail-note').toggleClass('d-none', !pendingAll);

        if (!rows.length) {
            showBsModal('modal-send-detail');
            return;
        }

        if (isPending) {
            renderPendingTargets(rows);
        } else {
            renderSendResults(rows);
        }

        showBsModal('modal-send-detail');
    });

    // 字數即時計算
    $('#bc-content').on('input', function () {
        var len = $(this).val().length;
        var $counter = $('#bc-content-count');
        $counter.text(len);
        $counter.toggleClass('text-danger', len >= 4000);
    });

    // 複製公告內容
    $('.js-copy-content').on('click', function () {
        var content = $(this).data('content');
        var $btn = $(this);
        if (navigator.clipboard) {
            navigator.clipboard.writeText(content).then(function () {
                $btn.html('<i class="fas fa-check me-1"></i>' + BC_I18N.copied);
                setTimeout(function () { $btn.html('<i class="fas fa-copy me-1"></i>' + BC_I18N.btn_copy); }, 1500);
            });
        } else {
            // fallback
            var ta = document.createElement('textarea');
            ta.value = content;
            ta.style.position = 'fixed';
            ta.style.opacity = '0';
            document.body.appendChild(ta);
            ta.select();
            document.execCommand('copy');
            document.body.removeChild(ta);
            $btn.html('<i class="fas fa-check me-1"></i>' + BC_I18N.copied);
            setTimeout(function () { $btn.html('<i class="fas fa-copy me-1"></i>' + BC_I18N.btn_copy); }, 1500);
        }
    });

    // ===============================================================
    //  公告管理（建檔的範本）
    // ===============================================================

    /*
     * 範本清單隨頁面一起到，直接畫 —— 切到「公告管理」分頁時資料已經在手上，
     * 不會先空白一下才跳出來。異動之後才走 ajax 重載。
     */
    var templates = JSON.parse(config.templates);
    var canManageTemplate = config.manage === '1';

    /**
     * 建檔視窗可以選的專案（啟用 ∩ 這個人看得到）
     *
     * ⚠ 不是「全部啟用專案」—— 列出他碰不到的等於把專案清單洩出去，
     * 而且選了會被後端擋下來，他不會知道為什麼（見
     * `ProjectRepository::getActiveVisibleTo()`）。
     *
     * @type {Array} [{id, name}]
     */
    var templateProjects = JSON.parse(config.projects);

    /**
     * 載入範本清單
     *
     * 發送分頁的下拉與公告管理分頁的清單共用同一份資料 ——
     * 範本數量是人工建檔的量級，整包拿回來比開兩支 API 省事。
     *
     * @param {Function} [after] 載完要做的事（例如存完重畫）
     */
    function loadTemplates(after) {
        // 重載時先擺一列「載入中」—— 空白的表格看起來像壞掉或沒資料
        $('#template-list').html('<div class="bc-empty">'
            + '<i class="fas fa-spinner fa-spin me-1"></i>' + escapeHtml(config.loading) + '</div>');

        $.ajax({
            url: '/admin/telegram-broadcast/ajax-templates',
            headers: { 'X-CSRF-TOKEN': csrfToken },
            success: function (body) {
                templates = body.data || [];
                // 專案篩選的選項來自清單本身，資料換了就要重組（否則會留著已經沒有公告的專案）
                renderProjectFilter();
                renderTemplateList();
                renderTemplateOptions();
                if (after) { after(); }
            },
            error: function () {
                $('#template-list').html('<div class="bc-empty text-danger">'
                    + escapeHtml(BC_I18N.msg.template_failed) + '</div>');
            }
        });
    }

    /**
     * 公告管理分頁的搜尋關鍵字
     *
     * 純前端過濾，不打 API —— 清單整包已經在手上（人工建檔的量級），
     * 每打一個字就往後端跑一趟只會換來延遲。
     *
     * @type {string}
     */
    var templateKeyword = '';

    /**
     * 公告管理分頁的專案篩選
     *
     * `''` ＝ 全部專案、`'none'` ＝ 未指定、其餘是 project_id 的字串。
     *
     * ⚠ 用 `'none'` 這個字串而不是 `null`：`<option value="">` 已經是
     * 「全部」了，未指定需要一個分得開的值 —— 兩者都當成空值的話，
     * 使用者永遠篩不出待補的那幾筆。
     *
     * @type {string}
     */
    var templateProjectFilter = '';

    /**
     * 專案 + 關鍵字過濾（兩個條件疊加）
     *
     * 關鍵字的範圍是**編號 + 標題**，不含專案名稱 —— 專案有自己的下拉，
     * 兩種篩法混在一起的話，「打了專案名」與「選了專案」會得到不同結果。
     *
     * @returns {Array}
     */
    function filteredTemplates() {
        var rows = templates;

        if (templateProjectFilter === 'none') {
            rows = rows.filter(function (t) { return !t.project_id; });
        } else if (templateProjectFilter !== '') {
            // 下拉的 value 是字串，project_id 是數字 —— 轉過再比，不要用 ==
            rows = rows.filter(function (t) { return String(t.project_id) === templateProjectFilter; });
        }

        if (blankKeyword()) {
            return rows;
        }

        var kw = templateKeyword;

        return rows.filter(function (t) {
            var code = (t.code || '').toLowerCase();
            var title = (t.title || '').toLowerCase();

            return code.indexOf(kw) !== -1 || title.indexOf(kw) !== -1;
        });
    }

    /** @returns {boolean} */
    function blankKeyword() {
        return templateKeyword.length === 0;
    }

    /**
     * 組專案篩選的選項
     *
     * ⚠ 選項來自**清單裡實際出現過的專案**，不是後端那份啟用專案清單：
     * 掛在已停用專案上的公告也要篩得到，否則那幾筆只能靠捲動找。
     *
     * ⚠ 重組之後要把目前選的值放回去 —— 不放回去的話，新增／刪除一則公告
     * 就會把篩選重置成「全部」，看起來像自己跳掉了。
     */
    function renderProjectFilter() {
        var seen = {};
        var options = [];
        var hasUnassigned = false;

        templates.forEach(function (t) {
            if (!t.project_id) { hasUnassigned = true; return; }

            if (!seen[t.project_id]) {
                seen[t.project_id] = true;
                options.push({ id: String(t.project_id), name: t.project_name || '-' });
            }
        });

        options.sort(function (a, b) { return a.name.localeCompare(b.name); });

        var html = '<option value="">' + escapeHtml(BC_I18N.template_project_all) + '</option>';

        options.forEach(function (p) {
            html += '<option value="' + escapeHtml(p.id) + '">' + escapeHtml(p.name) + '</option>';
        });

        // 未指定擺最後：那是一群等著被補的舊資料，不該排在真正的專案前面
        if (hasUnassigned) {
            html += '<option value="none">' + escapeHtml(BC_I18N.template_project_none) + '</option>';
        }

        var $select = $('#template-project-filter').html(html);

        // 選中的專案可能已經沒有公告了（剛被刪掉）—— 那就退回「全部」
        if ($select.find('option[value="' + templateProjectFilter + '"]').length === 0) {
            templateProjectFilter = '';
        }

        $select.val(templateProjectFilter).trigger('bc-sync');
    }

    /** 依專案 ID 分組，保留後端的專案及版號順序。 */
    function renderTemplateList() {
        var rows = filteredTemplates();
        var $list = $('#template-list').empty();

        if (!rows.length) {
            var message = templateProjectFilter ? BC_I18N.template_project_empty : BC_I18N.template_empty;
            $('<div class="bc-empty">').text(blankKeyword() ? message : BC_I18N.template_search_empty).appendTo($list);
            return;
        }

        var groups = new Map();
        rows.forEach(function (item) {
            var key = item.project_id || 'none';
            if (!groups.has(key)) { groups.set(key, []); }
            groups.get(key).push(item);
        });

        groups.forEach(function (items) {
            var first = items[0];
            var name = first.project_id ? (first.project_name || '-') : BC_I18N.template_project_none;
            var $group = $('<details class="bc-project" open>').toggleClass('bc-unassigned', !first.project_id);
            var $heading = $('<summary>').appendTo($group);
            $('<i class="fas fa-folder-open" aria-hidden="true">').appendTo($heading);
            $('<strong>').text(name).appendTo($heading);
            $('<span>').text(BC_I18N.project_count.replace(':count', items.length)).appendTo($heading);
            $('<i class="fas fa-chevron-down" aria-hidden="true">').appendTo($heading);
            items.forEach(function (item) { $group.append(templateRow(item)); });
            $list.append($group);
        });
    }

    /**
     * @param {Object} item 公告清單資源
     * @returns {jQuery}
     */
    function templateRow(item) {
        var count = (item.image_urls || []).length + (item.file_urls || []).length;
        var $row = $('<article class="bc-entry">');
        var $body = $('<div class="bc-entry-body">').appendTo($row);
        var $title = $('<h3>').appendTo($body);
        if (item.code) { $('<b class="bc-code">').text(item.code).appendTo($title); }
        $('<span>').text(item.title).appendTo($title);
        $('<p>').text(summarize(item.content)).appendTo($body);
        var $meta = $('<div class="bc-byline">').appendTo($body);
        addMeta('fa-user', BC_I18N.template_creator, item.creator || '-');
        addMeta('fa-clock', BC_I18N.template_updated_at, item.updated_at || '-');
        if (count) { addMeta('fa-paperclip', BC_I18N.template_attachments, count); }

        function addMeta(icon, label, value) {
            var $part = $('<span>').attr('title', label).appendTo($meta);
            $('<i aria-hidden="true">').addClass('fas ' + icon).appendTo($part);
            $part.append(document.createTextNode(value));
        }

        if (!canManageTemplate) { return $row; }
        var $actions = $('<div class="bc-actions">').appendTo($row);
        $('<button type="button" class="js-template-edit">').attr('data-id', item.id)
            .text(BC_I18N.template_edit).prepend('<i class="far fa-edit" aria-hidden="true"></i>').appendTo($actions);
        $('<button type="button" class="js-template-delete">').attr('data-id', item.id)
            .attr({ title: BC_I18N.template_delete, 'aria-label': BC_I18N.template_delete + ' ' + item.title })
            .append('<i class="far fa-trash-alt" aria-hidden="true"></i>').appendTo($actions);
        return $row;
    }

    // 分頁隱藏時寬度為零，等實際排版後才判斷是否需要展開全文。
    var copyObserver = new ResizeObserver(function (entries) {
        entries.forEach(function (entry) {
            var copy = entry.target;
            if (!copy.clientWidth || copy.classList.contains('bc-expanded')) { return; }
            copy.nextElementSibling.hidden = copy.scrollHeight <= copy.clientHeight + 1;
        });
    });
    $('.bc-copy').each(function () { copyObserver.observe(this); });
    $('.bc-expand').on('click', function () {
        var expanded = this.previousElementSibling.classList.toggle('bc-expanded');
        this.setAttribute('aria-expanded', String(expanded));
        this.textContent = expanded ? BC_I18N.collapse_content : BC_I18N.expand_content;
    });

    /**
     * 把長內容切成一行摘要
     *
     * @param {string} text
     * @returns {string}
     */
    function summarize(text) {
        var oneLine = (text || '').replace(/\s+/g, ' ').trim();

        return oneLine.length > 40 ? oneLine.substring(0, 40) + '…' : oneLine;
    }

    function escapeHtml(value) {
        return $('<span>').text(value === null || value === undefined ? '' : value).html();
    }

    /**
     * 發送分頁的下拉（依專案分組）
     *
     * ⚠ **分組不等於篩選**：這裡一律吃完整的 `templates`，
     * 公告管理分頁的專案篩選不影響它 —— 發送時要挑的可能是任何一則，
     * 跟「我現在在那一頁上篩了什麼」沒有關係。
     *
     * ⚠ 清單本身已經是**過濾過的可見範圍**（後端 `getVisibleTo()`），
     * 所以這裡不必再擋一次；要擋的是送出時的 `template_id`（後端有擋）。
     */
    function renderTemplateOptions() {
        var html = '<option value="">' + BC_I18N.source_pick + '</option>';

        /*
         * 清單本來就照「專案 → 版號」排好了（後端 `sortForList()`），
         * 所以只要照順序走、專案變了就開一個新的 optgroup —— 不必再排一次。
         */
        var currentGroup = null;
        var groupOpen = false;

        templates.forEach(function (t) {
            var groupKey = t.project_id ? String(t.project_id) : 'none';

            if (groupKey !== currentGroup) {
                if (groupOpen) { html += '</optgroup>'; }

                var groupName = t.project_id ? (t.project_name || '-') : BC_I18N.template_project_none;

                html += '<optgroup label="' + escapeHtml(groupName).replace(/"/g, '&quot;') + '">';
                currentGroup = groupKey;
                groupOpen = true;
            }

            // 有編號就擺前面 —— 挑公告時那串比標題更好認
            var label = t.code ? t.code + '　' + t.title : t.title;

            html += '<option value="' + t.id + '">' + escapeHtml(label) + '</option>';
        });

        if (groupOpen) { html += '</optgroup>'; }

        $('#bc-template-id').html(html).val(selectedTemplate ? selectedTemplate.id : '').trigger('bc-sync');
    }

    // ---------------------------------------------------------------
    //  發送分頁：選用建檔的公告
    // ---------------------------------------------------------------

    var selectedTemplate = null;
    var keptTemplateImages = [];
    var keptTemplateFiles = [];

    $('input[name="bc_source"]').on('change', function () {
        var useTemplate = $(this).val() === 'template';

        $('#bc-template-wrap').toggleClass('d-none', !useTemplate);

        // 切回「自己輸入」要把帶進來的東西清掉，否則會連同範本附件一起送出
        if (!useTemplate) {
            clearTemplateSelection();
        }
    });

    $('#bc-template-id').on('change', function () {
        var id = parseInt($(this).val(), 10);
        var found = templates.filter(function (t) { return t.id === id; })[0];

        if (!found) {
            clearTemplateSelection();
            return;
        }

        selectedTemplate = found;

        /*
         * 一選就把全部索引放進來 —— 後端的語意是「沒送索引＝一個都不帶」，
         * 所以這裡必須先裝滿，使用者按叉掉才會變少。
         */
        keptTemplateImages = (found.image_urls || []).map(function (_, i) { return i; });
        keptTemplateFiles = (found.file_urls || []).map(function (_, i) { return i; });

        $('#bc-content').val(found.content).trigger('input');
        renderTemplateAttachments();
    });

    function clearTemplateSelection() {
        selectedTemplate = null;
        keptTemplateImages = [];
        keptTemplateFiles = [];
        $('#bc-template-id').val('').trigger('bc-sync');
        $('#bc-template-attachments').addClass('d-none');
        $('#bc-template-attachment-list').empty();
    }

    /** 範本帶來的附件（可逐個移除，只影響這一次發送） */
    function renderTemplateAttachments() {
        var $wrap = $('#bc-template-attachments');
        var $list = $('#bc-template-attachment-list').empty();

        if (!selectedTemplate) { $wrap.addClass('d-none'); return; }

        var total = keptTemplateImages.length + keptTemplateFiles.length;

        if (total === 0) { $wrap.addClass('d-none'); return; }

        keptTemplateImages.forEach(function (idx) {
            $list.append(templateChip(selectedTemplate.image_urls[idx], 'image', idx));
        });

        keptTemplateFiles.forEach(function (idx) {
            $list.append(templateChip(selectedTemplate.file_urls[idx], 'file', idx));
        });

        $wrap.removeClass('d-none');
    }

    /**
     * 一個附件的小標籤（含移除鈕）
     *
     * @param {Object} item {path, name}
     * @param {string} kind image / file
     * @param {number} idx  在範本陣列裡的索引
     */
    function templateChip(item, kind, idx) {
        var $chip = $('<span class="badge bg-light text-dark border d-inline-flex align-items-center gap-1">');

        $chip.append($('<i>').addClass(kind === 'image' ? 'fas fa-image' : 'fas fa-file-alt'));
        $chip.append($('<span>').text(item && item.name ? item.name : '-'));
        $chip.append(
            $('<button type="button" class="btn-close btn-close-sm ms-1">')
                .on('click', function () {
                    var list = kind === 'image' ? keptTemplateImages : keptTemplateFiles;
                    var at = list.indexOf(idx);

                    if (at !== -1) { list.splice(at, 1); }

                    renderTemplateAttachments();
                })
        );

        return $chip;
    }

    // ---------------------------------------------------------------
    //  公告管理分頁：新增／編輯／刪除
    // ---------------------------------------------------------------

    var editingKeepImages = [];
    var editingKeepFiles = [];

    /*
     * 這次新選的檔案。
     *
     * ⚠ 自己存成陣列而不是靠 `<input>` 的 `files` —— FileList 是唯讀的，
     * 拖進來的檔案沒辦法塞回去，而且「選了一次再選一次」會整組被覆蓋。
     * 送出時從這個陣列組 FormData（發送分頁的 `bcImageFiles` 也是同一招）。
     */
    var tplNewFiles = [];

    // ---------------------------------------------------------------
    //  拖曳上傳
    // ---------------------------------------------------------------

    var $dropzone = $('#tpl-dropzone');

    /*
     * ⚠ **`<input>` 的 click 一定要擋住冒泡**，否則是無限遞迴：
     *
     *   點 dropzone → trigger input.click() → 那個 click 冒泡回 dropzone
     *   → 又 trigger → … → Maximum call stack size exceeded
     *
     * 因為 `#tpl-files` 就藏在 `#tpl-dropzone` 裡面（刻意的，鍵盤使用者要
     * tab 得到）。點上方的 `<label for="tpl-files">` 也會走同一條路。
     *
     * 擋在 input 這一側而不是在 dropzone 裡判斷 `e.target` ——
     * 這樣不論 click 是誰觸發的（使用者、label、程式）都只會往下開檔案視窗。
     */
    $('#tpl-files').on('click', function (e) {
        e.stopPropagation();
    });

    $dropzone.on('keydown', function (e) {
        if (e.key === 'Enter' || e.key === ' ') {
            e.preventDefault();
            $dropzone.trigger('click');
        }
    });

    $dropzone.on('click', function () {
        $('#tpl-files').trigger('click');
    });

    /*
     * ⚠ dragover 一定要 preventDefault，否則瀏覽器會沿用預設行為
     * （直接開啟那個檔案），drop 根本不會觸發。
     */
    $dropzone.on('dragover dragenter', function (e) {
        e.preventDefault();
        e.stopPropagation();
        $dropzone.addClass('border-primary bg-light');
    });

    $dropzone.on('dragleave dragend', function (e) {
        e.preventDefault();
        e.stopPropagation();
        $dropzone.removeClass('border-primary bg-light');
    });

    $dropzone.on('drop', function (e) {
        e.preventDefault();
        e.stopPropagation();
        $dropzone.removeClass('border-primary bg-light');

        addTemplateFiles(e.originalEvent.dataTransfer.files);
    });

    $('#tpl-files').on('change', function () {
        addTemplateFiles(this.files);
        // 清空 input，否則同一個檔案選第二次不會觸發 change
        $(this).val('');
    });

    /**
     * 把檔案加進待上傳清單
     *
     * @param {FileList} files
     */
    function addTemplateFiles(files) {
        Array.prototype.forEach.call(files || [], function (file) {
            tplNewFiles.push(file);
        });

        renderNewFiles();
    }

    /** 這次新選的檔案：圖片給縮圖，其他給檔名 */
    function renderNewFiles() {
        var $list = $('#tpl-new-list').empty();

        tplNewFiles.forEach(function (file, idx) {
            $list.append(newFileChip(file, idx));
        });
    }

    /**
     * @param {File}   file
     * @param {number} idx 在 tplNewFiles 裡的位置
     */
    function newFileChip(file, idx) {
        var $remove = $('<button type="button" class="btn-close bc-attachment-close">')
            .on('click', function (e) {
                e.stopPropagation();
                tplNewFiles.splice(idx, 1);
                renderNewFiles();
            });

        if (isImageFile(file)) {
            var $thumb = $('<div class="position-relative border rounded overflow-hidden bc-thumbnail">');
            var $img = $('<img class="bc-thumb">')
                .attr('alt', file.name)
                .attr('title', file.name);

            // 還沒上傳，沒有網址可用 —— 讀成 data URL 當縮圖與放大圖
            var reader = new FileReader();
            reader.onload = function (e) {
                $img.attr('src', e.target.result);
                $img.on('click', function () {
                    openImagePreview({ name: file.name, url: e.target.result });
                });
            };
            reader.readAsDataURL(file);

            $thumb.append($img);
            $thumb.append(
                $('<span class="position-absolute top-0 end-0 bg-white rounded-circle d-flex align-items-center justify-content-center bc-thumb-close">')
                    .append($remove)
            );

            return $thumb;
        }

        var $chip = $('<span class="badge bg-light text-dark border d-inline-flex align-items-center gap-1">');

        $chip.append($('<i class="fas fa-file-alt">'));
        $chip.append($('<span>').text(file.name));
        $chip.append($('<small class="text-muted">').text(formatSize(file.size)));
        $chip.append($remove.addClass('ms-1'));

        return $chip;
    }

    $('#tpl-content').on('input', function () {
        $('#tpl-content-count').text($(this).val().length);
    });

    $('#btn-template-add').on('click', function () {
        openTemplateModal(null);
    });

    /*
     * 搜尋：輸入即篩。沒有「查詢」按鈕也不用 debounce ——
     * 過濾只是走一次記憶體裡的陣列，沒有往後端的往返要省。
     */
    $('#template-search').on('input', function () {
        templateKeyword = $(this).val().trim().toLowerCase();
        $('#btn-template-search-clear').toggleClass('d-none', blankKeyword());
        renderTemplateList();
    });

    $('#btn-template-search-clear').on('click', function () {
        $('#template-search').val('').trigger('input').focus();
    });

    $('#template-project-filter').on('change', function () {
        templateProjectFilter = $(this).val();
        renderTemplateList();
    });

    $(document).on('click', '.js-template-edit', function () {
        var id = parseInt($(this).data('id'), 10);

        openTemplateModal(templates.filter(function (t) { return t.id === id; })[0]);
    });

    /**
     * @param {Object|null} tpl null＝新增
     */
    function openTemplateModal(tpl) {
        $('#modal-template-title').text(tpl ? BC_I18N.template_edit : BC_I18N.template_add);
        $('#tpl-id').val(tpl ? tpl.id : '');
        $('#tpl-code').val(tpl ? (tpl.code || '') : '');
        fillProjectSelect(tpl);
        $('#tpl-title').val(tpl ? tpl.title : '');
        $('#tpl-content').val(tpl ? tpl.content : '').trigger('input');

        // 上一次開視窗選到一半的檔案不能留到這一次
        $('#tpl-files').val('');
        tplNewFiles = [];
        renderNewFiles();

        /*
         * 連同索引一起記下來 —— 送出時要給後端的是索引（它才有權威的路徑），
         * 而畫面上要顯示的是檔名。叉掉某一個之後，剩下的索引不會重新編號。
         */
        editingKeepImages = withIndex(tpl ? tpl.image_urls : []);
        editingKeepFiles = withIndex(tpl ? tpl.file_urls : []);
        renderExistingAttachments();

        showBsModal('modal-template');
    }

    /**
     * 填建檔視窗的專案下拉
     *
     * ⚠ **編輯時要把這一則自己的專案補進選項**，即使它已經停用。
     * 下拉只放啟用專案的話，`val()` 設一個不存在的值不會報錯 ——
     * 瀏覽器會留在第一項，使用者只是來改個標題，按下儲存就把公告
     * 搬到別的專案去了，而且畫面上看不出發生過這件事。
     *
     * ⚠ 新增時**不預選**（留在「請選擇專案」）：預選第一個的話，
     * 懶得看的人會一路把公告全部堆在同一個專案底下。
     *
     * @param {Object|null} tpl null＝新增
     */
    function fillProjectSelect(tpl) {
        var html = '<option value="">' + escapeHtml(BC_I18N.template_project_pick) + '</option>';
        var listed = {};

        templateProjects.forEach(function (p) {
            listed[String(p.id)] = true;
            html += '<option value="' + p.id + '">' + escapeHtml(p.name) + '</option>';
        });

        // 掛在已停用（或自己看不到）的專案上：補一個選項，標明狀態
        if (tpl && tpl.project_id && !listed[String(tpl.project_id)]) {
            html += '<option value="' + tpl.project_id + '">'
                + escapeHtml((tpl.project_name || '-') + BC_I18N.template_project_disabled)
                + '</option>';
        }

        $('#tpl-project-id').html(html).val(tpl && tpl.project_id ? String(tpl.project_id) : '').trigger('bc-sync');

        // 一個專案都沒參與：下拉只剩「請選擇專案」，要講清楚他該去做什麼
        $('#tpl-project-unavailable').toggleClass('d-none', templateProjects.length > 0);
    }

    /**
     * 把附件陣列配上它在範本裡的原始索引
     *
     * 索引是送回後端的憑據（「留哪幾個」），`url` 只給畫面預覽用。
     *
     * @param {Array} list
     * @returns {Array} [{index, name, url}]
     */
    function withIndex(list) {
        return (list || []).map(function (item, i) {
            return {
                index: i,
                name: item && item.name ? item.name : '-',
                url: item ? item.url : null
            };
        });
    }

    /** 編輯時原有的附件（按叉掉就是不留） */
    function renderExistingAttachments() {
        var $wrap = $('#tpl-existing-wrap');
        var $list = $('#tpl-existing-list').empty();
        var total = editingKeepImages.length + editingKeepFiles.length;

        if (total === 0) { $wrap.addClass('d-none'); return; }

        editingKeepImages.forEach(function (item) {
            $list.append(existingChip(item, 'image'));
        });

        editingKeepFiles.forEach(function (item) {
            $list.append(existingChip(item, 'file'));
        });

        $wrap.removeClass('d-none');
    }

    /**
     * 編輯視窗裡的一個附件
     *
     * 圖片給縮圖（點了放大），檔案維持檔名標籤 —— 檔案沒有「看一眼就認得」
     * 這回事，縮圖對它沒有意義。
     *
     * @param {Object} item {index, name, url}
     * @param {string} kind image / file
     */
    function existingChip(item, kind) {
        var $remove = $('<button type="button" class="btn-close bc-attachment-close">')
            .attr('title', BC_I18N.action_cancel)
            .on('click', function (e) {
                e.stopPropagation();

                var list = kind === 'image' ? editingKeepImages : editingKeepFiles;
                // 比對 index 而不是位置 —— 刪掉前面那個之後，位置會位移
                var at = list.map(function (x) { return x.index; }).indexOf(item.index);

                if (at !== -1) { list.splice(at, 1); }

                renderExistingAttachments();
            });

        if (kind === 'image' && item.url) {
            var $thumb = $('<div class="position-relative border rounded overflow-hidden bc-thumbnail">');

            $thumb.append(
                $('<img class="bc-thumb">')
                    .attr('src', item.url)
                    .attr('alt', item.name)
                    .attr('title', item.name)
                    .on('click', function () { openImagePreview(item); })
            );

            // 叉掉鈕浮在縮圖右上角，白底才不會跟深色照片糊在一起
            $thumb.append(
                $('<span class="position-absolute top-0 end-0 bg-white rounded-circle d-flex align-items-center justify-content-center bc-thumb-close">')
                    .append($remove)
            );

            return $thumb;
        }

        var $chip = $('<span class="badge bg-light text-dark border d-inline-flex align-items-center gap-1">');

        $chip.append($('<i>').addClass(kind === 'image' ? 'fas fa-image' : 'fas fa-file-alt'));
        $chip.append($('<span>').text(item.name));
        $chip.append($remove.addClass('ms-1'));

        return $chip;
    }

    /**
     * 放大看一張圖
     *
     * ⚠ 疊在編輯視窗上面，**不關掉它** —— 關掉的話看完圖回不去，
     * 剛打到一半的內容也沒了。
     *
     * @param {Object} item {name, url}
     */
    function openImagePreview(item) {
        if (window.MobileImageViewer && window.MobileImageViewer.open(item.url, document.activeElement, item.name)) { return; }

        $('#tpl-image-title').text(item.name);
        $('#tpl-image-full').attr('src', item.url).attr('alt', item.name);

        showBsModal('modal-template-image');
    }

    $('#form-template').on('submit', function (e) {
        e.preventDefault();

        var id = $('#tpl-id').val();
        var formData = new FormData();

        formData.append('code', $('#tpl-code').val().trim());
        formData.append('project_id', $('#tpl-project-id').val());
        formData.append('title', $('#tpl-title').val().trim());
        formData.append('content', $('#tpl-content').val().trim());

        // 同發送那邊：圖片與一般檔案拆成兩個欄位，後端驗證規則不同
        tplNewFiles.forEach(function (file) {
            formData.append(isImageFile(file) ? 'images[]' : 'files[]', file);
        });

        /*
         * 編輯時送「要留下哪幾個」的**索引**，跟發送那條路一致。
         *
         * ⚠ 不送路徑：收路徑等於讓人把伺服器上任意檔案寫進範本，
         * 下次發送就送給所有客人了。路徑一律由後端從資料庫取。
         *
         * ⚠ 沒送＝一個都不留（FormData 表達不出空陣列）。
         */
        if (id) {
            editingKeepImages.forEach(function (item) { formData.append('keep_image_indexes[]', item.index); });
            editingKeepFiles.forEach(function (item) { formData.append('keep_file_indexes[]', item.index); });
        }

        $('#btn-template-save').prop('disabled', true);

        $.ajax({
            url: id ? '/admin/telegram-broadcast/ajax-template/' + id : '/admin/telegram-broadcast/ajax-template',
            method: 'POST',
            headers: { 'X-CSRF-TOKEN': csrfToken },
            data: formData,
            processData: false,
            contentType: false,
            success: function (body) {
                $('#btn-template-save').prop('disabled', false);
                hideBsModal('modal-template');
                showMessage(body.message);

                /*
                 * 新增完清掉篩選（關鍵字**與專案**）：篩在「三方」時新增一則
                 * 「商城」的公告，存檔成功卻看不到那一列 —— 看起來像沒存進去。
                 * 編輯不清，那是在既有的檢視裡改東西，篩選要留著。
                 */
                if (!id) {
                    templateProjectFilter = '';
                    $('#template-project-filter').val('').trigger('bc-sync');
                    $('#template-search').val('').trigger('input');
                }

                loadTemplates();
            },
            error: function (xhr) {
                $('#btn-template-save').prop('disabled', false);
                showMessage((xhr.responseJSON && xhr.responseJSON.message) || BC_I18N.msg.template_failed);
            }
        });
    });

    $(document).on('click', '.js-template-delete', function () {
        var id = parseInt($(this).data('id'), 10);
        var tpl = templates.filter(function (t) { return t.id === id; })[0];

        if (!tpl) { return; }

        showConfirm(BC_I18N.template_delete_confirm.replace(':title', tpl.title), function () {
            $.ajax({
                url: '/admin/telegram-broadcast/ajax-template/' + id,
                method: 'DELETE',
                headers: { 'X-CSRF-TOKEN': csrfToken },
                success: function (body) {
                    showMessage(body.message);
                    // 剛被刪掉的那則如果正被選用，要一起清掉
                    if (selectedTemplate && selectedTemplate.id === id) { clearTemplateSelection(); }
                    loadTemplates();
                },
                error: function (xhr) {
                    showMessage((xhr.responseJSON && xhr.responseJSON.message) || BC_I18N.msg.template_failed);
                }
            });
        });
    });

    $('#bc-workspace select, #modal-template select').each(function () {
        setupPicker(this);
    });

    // 資料已經隨頁面到了，直接畫；不打 ajax
    renderProjectFilter();
    renderTemplateList();
    renderTemplateOptions();
});
