/**
 * 文件區（共用／個人）
 *
 * 原本內嵌在 resources/views/admin/shared-file/index.blade.php，
 * 依專案規範抽出到 public/js。
 *
 * 權限與語系由 #shared-file-app 的 data-* 帶進來。
 */
$(function () {
    var root = document.getElementById('shared-file-app');
    if (!root) { return; }

    var csrfToken = $('meta[name="csrf-token"]').attr('content');
    var i18n = JSON.parse(root.dataset.i18n);
    /** @type {Object} 操作欄分段的名稱，用在 btn-group 的 aria-label（common.row_actions） */
    var rowI18n = JSON.parse(root.dataset.rowActions);
    var canUpload = root.dataset.canUpload === '1';
    var canDelete = root.dataset.canDelete === '1';
    var isAdmin = root.dataset.isAdmin === '1';
    var currentUserId = parseInt(root.dataset.userId, 10);

    var selectedSharedFolder = null;
    var selectedPersonalFolder = null;

    // 分頁各自快取資料夾與索引
    var folderCache = { shared: [], personal: [] };
    var folderIndex = { shared: {}, personal: {} };
    var requests = {};

    /**
     * 代入語系字串的參數（:name、:count 這類）
     *
     * @param {string} template
     * @param {Object} params
     * @returns {string}
     */
    function trans(template, params) {
        var text = template || '';
        Object.keys(params || {}).forEach(function (key) {
            text = text.replace(':' + key, params[key]);
        });

        return text;
    }

    /**
     * @param {string} text
     * @returns {string}
     */
    function escapeHtml(text) {
        return $('<span>').text(text === null || typeof text === 'undefined' ? '' : text).html().replace(/"/g, '&quot;');
    }

    function showMsg(msg) {
        $('#modal-sf-msg-text').text(msg);
        showBsModal('modal-sf-msg');
    }

    function fmtSize(bytes) {
        if (bytes < 1024) { return bytes + ' B'; }
        if (bytes < 1048576) { return (bytes / 1024).toFixed(1) + ' KB'; }

        return (bytes / 1048576).toFixed(1) + ' MB';
    }

    // ===== 資料夾 =====

    function loadFolders(type) {
        if (!$('#tab-' + type).length) { return; }
        if (requests[type]) { requests[type].abort(); }
        requests[type] = $.getJSON('/admin/shared-file/ajax-list', { type: type })
            .done(function (res) { renderFolders(type, res.folders || []); })
            .fail(function (xhr, status) {
                if (status === 'abort') { return; }
                var $list = $('#' + type + '-folder-list').empty().text(i18n.load_failed);
                $('<button class="btn btn-secondary ms-2">').text(i18n.retry)
                    .on('click', function () { loadFolders(type); }).appendTo($list);
            });
    }

    /**
     * 依 parent_id 把扁平清單組成樹
     *
     * @param {Array} folders
     * @returns {Object} parentId（'root' 或 id）-> 子資料夾陣列
     */
    function groupByParent(folders) {
        var byParent = {};
        folders.forEach(function (f) {
            var key = f.parent_id === null || typeof f.parent_id === 'undefined' ? 'root' : String(f.parent_id);
            if (!byParent[key]) { byParent[key] = []; }
            byParent[key].push(f);
        });

        return byParent;
    }

    /**
     * 算出某資料夾底下總共有幾個子資料夾（刪除確認用）
     *
     * @param {Object} byParent
     * @param {number} folderId
     * @returns {number}
     */
    function countDescendants(byParent, folderId) {
        var children = byParent[String(folderId)] || [];
        var total = children.length;
        children.forEach(function (c) { total += countDescendants(byParent, c.id); });

        return total;
    }

    // 管理者的個人清單包含所有成員。用 ID 分組，同名的成員不會混在一起。
    var ownerNames = {};
    $('#personal-user-select option[value!=""]').each(function () {
        ownerNames[this.value] = this.text;
    });
    ownerNames[currentUserId] = root.dataset.userName;

    function ownerName(folder) {
        var id = folder.user_id;
        return ownerNames[id] || (folder.owner && folder.owner.nickname) || trans(i18n.member, { id: id || '—' });
    }

    function creatorName(folder) {
        return folder.creator ? folder.creator.nickname : '—';
    }

    /** @returns {Object[]} 從根目錄到指定資料夾，遇到循環停止。 */
    function ancestors(type, id) {
        var chain = [];
        var seen = {};
        var item = folderIndex[type][id];
        while (item && !seen[item.id]) {
            seen[item.id] = true;
            chain.unshift(item);
            item = folderIndex[type][item.parent_id];
        }
        return chain;
    }

    function folderPath(type, id) {
        var path = ancestors(type, id);
        var names = path.map(function (item) { return item.name; });
        if (type === 'personal' && path.length) { names.unshift(ownerName(path[0])); }
        return names.join(' / ');
    }

    function renderFolders(type, folders) {
        folderCache[type] = folders;
        folderIndex[type] = {};
        folders.forEach(function (item) { folderIndex[type][item.id] = item; });
        var selected = folderIndex[type][currentFolderId(type)];
        openLevel(type, selected ? selected.id : null);
    }

    /** @param {number|null} id null 表示回到該分頁的最上層。 */
    function openLevel(type, id) {
        var $panel = $('#tab-' + type);
        var folder = folderIndex[type][id];
        var personal = type === 'personal';
        var filter = personal && $('#personal-user-select').val();
        var label = personal ? i18n.tab_personal : i18n.tab_shared;
        if (personal) { selectedPersonalFolder = id; } else { selectedSharedFolder = id; }

        var $path = $panel.find('.sf-path').empty().prop('hidden', !folder);
        var path = ancestors(type, id);
        if (folder) {
            var parent = path.length > 1 ? path[path.length - 2] : null;
            $('<button type="button" class="sf-up"><i class="fas fa-arrow-left" aria-hidden="true"></i></button>')
                .val(parent ? parent.id : '')
                .attr('title', parent ? parent.name : label)
                .append(document.createTextNode(i18n.up_one_level))
                .appendTo($path);
        }
        $('<button type="button">').text(label).appendTo($path);
        path.forEach(function (item) {
            $('<i class="fas fa-chevron-right" aria-hidden="true">').appendTo($path);
            var $part = item.id === id ? $('<span aria-current="page">') : $('<button type="button">').val(item.id);
            $part.text(item.name).appendTo($path);
        });
        $panel.find('h2').text(folder ? folder.name : label);
        var $info = $panel.find('.sf-attribution').empty();
        if (personal) {
            var identity = folder ? ownerName(folder) : ownerNames[filter || currentUserId];
            $('<strong>').text(isAdmin && !folder && !filter ? i18n.everyone : i18n.owner + ' · ' + identity).appendTo($info);
        } else {
            $info.text(i18n.shared_space);
        }
        if (folder) {
            $('<span>').text(i18n.creator + ' · ' + creatorName(folder)).appendTo($info);
        }

        var children = groupByParent(folderCache[type]);
        var groups = new Map();
        (children[id || 'root'] || []).forEach(function (child) {
            if (filter && String(child.user_id) !== filter) { return; }
            var key = personal && !folder ? child.user_id : 'level';
            if (!groups.has(key)) { groups.set(key, []); }
            groups.get(key).push(child);
        });

        var $list = $panel.find('.sf-folders').empty();
        groups.forEach(function (items, key) {
            var $group = $('<section class="sf-group">').appendTo($list);
            var heading = folder ? i18n.children : i18n.field_folder;
            var $heading = $('<h3>').appendTo($group);
            if (key !== 'level') {
                heading = ownerName(items[0]);
                $('<span class="sf-owner-label">').text(i18n.owner).appendTo($heading);
            }
            $heading.append(document.createTextNode(heading));
            $('<span class="sf-count">').text(items.length).appendTo($heading);
            var $grid = $('<div class="sf-grid">').appendTo($group);
            items.forEach(function (child) {
                var count = (children[child.id] || []).length;
                var $cell = $('<div class="sf-directory">').appendTo($grid);
                var $link = $('<button type="button" class="sf-open">').val(child.id).appendTo($cell);
                $link.append('<i class="fas fa-folder" aria-hidden="true"></i>');
                var $caption = $('<span>').appendTo($link);
                $('<strong>').text(child.name).appendTo($caption);
                $('<small>').text(i18n.creator + ' · ' + creatorName(child)).appendTo($caption);
                if (count) { $('<small class="sf-nested">').text(i18n.children + ' · ' + count).appendTo($caption); }
                $link.append('<i class="fas fa-chevron-right" aria-hidden="true"></i>');
                if (!canDelete) { return; }
                $('<button type="button" class="js-delete-folder"><i class="far fa-trash-alt"></i></button>')
                    .attr({ 'aria-label': i18n.action_delete + ' ' + child.name, title: i18n.action_delete })
                    .data({ type: type, id: child.id, name: child.name }).appendTo($cell);
            });
        });

        $panel.find('.sf-files').prop('hidden', !folder || groups.size > 0);
        var $actions = $panel.find('.sf-actions').empty();
        if (folder) {
            renderFileActions(type, id);
            loadFiles(type, id);
            return;
        }
        if (!groups.size) { $('<div class="sf-empty">').text(i18n.no_folders).appendTo($list); }
        // 根目錄新增的個人資料夾只會歸給登入者，避免誤以為能替他人建立。
        if (!canAddFolder(type) || (filter && Number(filter) !== currentUserId)) { return; }
        var action = personal && isAdmin && !filter ? i18n.add_mine : i18n.action_add_folder;
        $('<button class="btn btn-primary js-add-folder" type="button">').data('type', type)
            .text(action).prepend('<i class="fas fa-plus me-1"></i>').appendTo($actions);
    }

    $(root).on('click', '.sf-open, .sf-path button', function () {
        var $browser = $(this).closest('.sf-browser');
        openLevel($browser.data('type'), Number(this.value) || null);
        $browser.find('h2').attr('tabindex', '-1').trigger('focus');
        $browser[0].scrollIntoView({ block: 'start' });
    });

    /**
     * 共用區要有上傳權限才能開資料夾，個人區一律可以
     *
     * @param {string} type
     * @returns {boolean}
     */
    function canAddFolder(type) {
        return type === 'personal' || canUpload;
    }

    // ===== 檔案 =====

    function loadFiles(type, folderId) {
        if (currentFolderId(type) !== folderId) { return; }
        var $body = $('#' + type + '-file-body');
        var $message = $('<td colspan="5">').text(i18n.loading);
        $body.empty().append($('<tr>').append($message));
        $('#tab-' + type + ' .sf-files .sf-count').empty();
        var key = type + '-files';
        if (requests[key]) { requests[key].abort(); }
        requests[key] = $.getJSON('/admin/shared-file/ajax-list', { type: type, folder_id: folderId })
            .done(function (res) {
                if (currentFolderId(type) === folderId) { renderFiles(type, res.files || []); }
            })
            .fail(function (xhr, status) {
                if (status === 'abort' || currentFolderId(type) !== folderId) { return; }
                $body.closest('.sf-files').prop('hidden', false);
                $message.text(i18n.load_failed);
                $('<button class="btn btn-secondary ms-2">').text(i18n.retry)
                    .on('click', function () { loadFiles(type, folderId); }).appendTo($message);
            });
    }

    function renderFiles(type, files) {
        var $body = $('#' + type + '-file-body');

        // 只在本層已有可見子資料夾且沒有檔案時省略檔案區。
        var $section = $body.closest('.sf-files');
        var foldersOnly = !files.length && $section.siblings('.sf-folders').find('.sf-open').length > 0;
        $section.prop('hidden', foldersOnly);
        $section.find('.sf-count').text(files.length);
        if (foldersOnly) {
            $body.empty();
            return;
        }

        if (!files.length) {
            $body.html('<tr><td colspan="5" class="table-empty"><i class="fas fa-folder-open"></i>' +
                escapeHtml(i18n.no_files) + '</td></tr>');
            return;
        }

        var html = '';
        files.forEach(function (f) {
            var canDel = (type === 'shared' && canDelete) ||
                (type === 'personal' && (f.uploaded_by === currentUserId || isAdmin));
            var canMove = canAddFolder(type);

            html += '<tr>';
            html += '<td class="sf-file-name"><a href="javascript:void(0)" class="js-preview-file text-decoration-none"' +
                ' data-path="' + escapeHtml(f.file_path) + '" data-name="' + escapeHtml(f.original_name) + '">' +
                '<i class="fas ' + fileIcon(f.original_name) + ' me-1 text-muted"></i>' +
                escapeHtml(f.original_name) + '</a></td>';
            html += '<td class="sf-file-meta">' + fmtSize(f.file_size) + '</td>';
            html += '<td class="sf-file-meta">' + escapeHtml(i18n.field_uploader) + ' · ' + escapeHtml(f.uploader ? f.uploader.nickname : '-') + '</td>';
            html += '<td class="sf-file-meta">' + window.formatDateTime(f.created_at) + '</td>';

            /*
             * 三個動作全部留在畫面上、每顆都帶文字，分兩段（Architect 的 btn-group）：
             *   · 檢視      下載／搬移
             *   · 危險操作  刪除 —— 自己一段，圖示用 text-danger（刪掉就沒了）
             *
             * 外框換成 btn-transition 的淡灰（滑過去才亮），
             * 同一段共用邊框 —— 原本三顆深灰外框各自獨立，長檔名會把它們
             * 擠到換行（「下載」被拆成兩行）。
             */
            html += '<td class="sf-file-actions"><div class="row-actions">';
            html += '<div class="btn-group btn-group-sm" role="group" aria-label="' +
                escapeHtml(rowI18n.view) + '">';
            html += '<a href="/storage/' + escapeHtml(f.file_path) + '" target="_blank"' +
                ' class="btn btn-outline-secondary btn-icon btn-transition">' +
                '<i class="fas fa-download btn-icon-wrapper"></i>' +
                escapeHtml(i18n.action_download) + '</a>';

            if (canMove) {
                html += '<button type="button"' +
                    ' class="btn btn-outline-secondary btn-icon btn-transition js-move-file"' +
                    ' data-id="' + f.id + '" data-name="' + escapeHtml(f.original_name) + '">' +
                    '<i class="fas fa-folder-open btn-icon-wrapper"></i>' +
                    escapeHtml(i18n.action_move) + '</button>';
            }

            html += '</div>';

            if (canDel) {
                html += '<div class="btn-group btn-group-sm" role="group" aria-label="' +
                    escapeHtml(rowI18n.danger) + '">' +
                    '<button type="button" class="btn btn-outline-secondary btn-icon btn-transition js-delete-file"' +
                    ' data-id="' + f.id + '" data-name="' + escapeHtml(f.original_name) + '">' +
                    '<i class="fas fa-trash-alt btn-icon-wrapper text-danger"></i>' +
                    escapeHtml(i18n.action_delete) + '</button></div>';
            }

            html += '</div></td></tr>';
        });

        $body.html(html);
    }

    /**
     * 右上角的操作鈕：新增子資料夾 + 上傳檔案
     *
     * 子資料夾鈕放在這裡而不是資料夾樹裡 —— 樹裡的圖示太小不好按，
     * 而且建立的位置就是目前選中的資料夾，放在檔案區標題旁語意更清楚。
     *
     * @param {string} type
     * @param {number} folderId 目前選中的資料夾
     */
    function renderFileActions(type, folderId) {
        var $actions = $('#' + type + '-file-actions');
        var html = '';

        if (canAddFolder(type)) {
            html += '<button class="btn btn-sm btn-outline-secondary js-add-subfolder me-1" data-parent="' + folderId +
                '" data-type="' + type + '">' +
                '<i class="fas fa-folder-plus me-1"></i>' + escapeHtml(i18n.action_add_subfolder) + '</button>';
        }

        if ((type === 'shared' && canUpload) || type === 'personal') {
            html += '<input type="file" class="js-file-upload-input" data-folder="' + folderId + '" hidden>';
            html += '<button class="btn btn-sm btn-primary js-upload-btn">' +
                '<i class="fas fa-upload me-1"></i>' + escapeHtml(i18n.action_upload) + '</button>';
        }

        $actions.html(html);
    }

    // ===== 搬移檔案 =====

    /**
     * 目前所在的資料夾（用來把它從可選清單裡排除）
     *
     * @param {string} type
     * @returns {number|null}
     */
    function currentFolderId(type) {
        return type === 'shared' ? selectedSharedFolder : selectedPersonalFolder;
    }

    // 搬移選擇器的位置：type 為 null 表示還在最外層（選共用或個人）
    var movePicker = { type: null, parentId: null, excludeId: null };

    /**
     * 渲染搬移選擇器
     *
     * 做法比照檔案總管：清單只負責「瀏覽」，
     * 真正的動作固定在底部那一顆按鈕（目標永遠是目前所在的層）。
     * 讓清單同時兼具選取與導覽兩種語意，使用者會分不清點下去會發生什麼。
     */
    function renderMovePicker() {
        var $box = $('#sf-move-folders');

        $box.html(movePicker.type
            ? moveBreadcrumbHtml() + moveCurrentLevelHtml()
            : moveRootHtml());

        renderMoveConfirm();
    }

    /**
     * 底部的確認鈕。依目前所在的層決定文字與能不能按
     */
    function renderMoveConfirm() {
        var $btn = $('#sf-move-confirm');

        // 還在「共用／個人」這層：檔案不能掛在分類底下
        if (!movePicker.parentId) {
            $btn.prop('disabled', true).removeData('id')
                .html('<i class="fas fa-hand-pointer me-1"></i>' + escapeHtml(i18n.move_pick_folder));

            return;
        }

        var name = folderPath(movePicker.type, movePicker.parentId);

        if (movePicker.parentId === movePicker.excludeId) {
            $btn.prop('disabled', true).removeData('id')
                .html('<i class="fas fa-info-circle me-1"></i>' + escapeHtml(i18n.already_in_folder));

            return;
        }

        $btn.prop('disabled', false).data('id', movePicker.parentId)
            .html('<i class="fas fa-arrow-right me-1"></i>' +
                escapeHtml(trans(i18n.move_to_folder, { name: name })));
    }

    /**
     * 最外層：選共用文件或個人文件
     *
     * @returns {string}
     */
    function moveRootHtml() {
        var html = '';

        ['shared', 'personal'].forEach(function (type) {
            if (!canAddFolder(type) || !(folderCache[type] || []).length) { return; }

            html += '<a href="javascript:void(0)" class="list-group-item list-group-item-action js-move-enter-type"' +
                ' data-type="' + type + '">' +
                '<i class="fas ' + (type === 'shared' ? 'fa-globe' : 'fa-user') + ' me-2 text-muted"></i>' +
                escapeHtml(type === 'shared' ? i18n.tab_shared : i18n.tab_personal) +
                '<i class="fas fa-chevron-right float-end text-muted"></i></a>';
        });

        return html || '<div class="text-center text-muted py-4">' + escapeHtml(i18n.no_move_target) + '</div>';
    }

    /**
     * 麵包屑導覽列（灰底，與底下的資料夾清單區隔開）
     *
     * @returns {string}
     */
    function moveBreadcrumbHtml() {
        var typeLabel = movePicker.type === 'shared' ? i18n.tab_shared : i18n.tab_personal;
        var path = movePicker.parentId
            ? typeLabel + ' / ' + folderPath(movePicker.type, movePicker.parentId)
            : typeLabel;

        return '<div class="sf-move-crumb px-2 py-2 d-flex align-items-center gap-2">' +
            '<button type="button" class="btn btn-sm btn-link text-muted p-0 px-1 js-move-back">' +
            '<i class="fas fa-arrow-left"></i></button>' +
            '<span class="small">' + escapeHtml(path) + '</span></div>';
    }

    /**
     * 目前這一層的子資料夾。點整列＝進入該資料夾
     *
     * @returns {string}
     */
    function moveCurrentLevelHtml() {
        var byParent = groupByParent(folderCache[movePicker.type] || []);
        var list = byParent[movePicker.parentId ? String(movePicker.parentId) : 'root'] || [];
        var html = '';

        list.forEach(function (f) {
            var isCurrent = f.id === movePicker.excludeId;

            html += '<a href="javascript:void(0)" class="list-group-item list-group-item-action js-move-enter-folder' +
                (isCurrent ? ' sf-move-current' : '') + '"' +
                ' data-id="' + f.id + '">' +
                '<i class="fas fa-folder me-2 text-warning"></i>' + escapeHtml(f.name) +
                (movePicker.type === 'personal' ? '<small class="d-block text-muted">' + escapeHtml(ownerName(f)) + '</small>' : '') +
                // 目前所在的資料夾標記出來，使用者才知道自己原本在哪
                (isCurrent ? '<span class="badge bg-secondary ms-2">' +
                    escapeHtml(i18n.move_current_badge) + '</span>' : '') +
                '<i class="fas fa-chevron-right float-end text-muted"></i>' +
                '</a>';
        });

        return html || '<div class="text-center text-muted py-3">' +
            escapeHtml(i18n.no_subfolder) + '</div>';
    }

    $(document).on('click', '.js-move-file', function () {
        var $row = $(this);
        var type = $row.closest('#personal-file-body').length ? 'personal' : 'shared';

        var fromId = currentFolderId(type);
        var typeLabel = type === 'shared' ? i18n.tab_shared : i18n.tab_personal;

        $('#sf-move-file-id').val($row.data('id'));
        $('#sf-move-filename').text($row.data('name'));
        // 一開始就講清楚檔案現在在哪，否則瀏覽到一半會忘記起點
        $('#sf-move-origin').text(trans(i18n.move_from, {
            path: typeLabel + ' / ' + folderPath(type, fromId)
        }));

        // 直接進到檔案所在的那一區，少一次點擊
        movePicker = { type: type, parentId: null, excludeId: fromId };
        renderMovePicker();
        showBsModal('modal-sf-move');
    });

    // 進入共用／個人
    $(document).on('click', '.js-move-enter-type', function () {
        movePicker.type = $(this).data('type');
        movePicker.parentId = null;
        renderMovePicker();
    });

    // 點資料夾往下一層
    $(document).on('click', '.js-move-enter-folder', function () {
        movePicker.parentId = parseInt($(this).data('id'), 10);
        renderMovePicker();
    });

    // 返回上一層
    $(document).on('click', '.js-move-back', function () {
        if (!movePicker.parentId) {
            movePicker.type = null;
            renderMovePicker();

            return;
        }

        var folder = (folderCache[movePicker.type] || []).filter(function (f) {
            return f.id === movePicker.parentId;
        })[0];

        movePicker.parentId = folder && folder.parent_id ? folder.parent_id : null;
        renderMovePicker();
    });

    $(document).on('click', '.js-move-target', function () {
        var fileId = $('#sf-move-file-id').val();
        // 目標永遠是目前瀏覽到的那一層，renderMoveConfirm() 已寫進 data-id
        var targetId = movePicker.parentId;
        if (!targetId) { return; }

        $.ajax({
            url: '/admin/shared-file/ajax-move-file/' + fileId,
            method: 'PUT',
            headers: { 'X-CSRF-TOKEN': csrfToken },
            contentType: 'application/json',
            data: JSON.stringify({ folder_id: targetId }),
            success: function (body) {
                hideBsModal(document.getElementById('modal-sf-move'));

                // 等前一個 modal 收完再開提示，否則 backdrop 會疊在一起
                setTimeout(function () {
                    if (selectedSharedFolder) { loadFiles('shared', selectedSharedFolder); }
                    if (selectedPersonalFolder) { loadFiles('personal', selectedPersonalFolder); }
                    showMsg((body && body.message) || i18n.msg.file_moved);
                }, 400);
            },
            error: function (xhr) {
                hideBsModal(document.getElementById('modal-sf-move'));
                setTimeout(function () {
                    showMsg((xhr.responseJSON && xhr.responseJSON.message) || i18n.msg.move_failed);
                }, 400);
            }
        });
    });

    // ===== 檔案預覽 =====

    /** 可直接在瀏覽器裡呈現的類型。其餘一律導向下載 */
    var PREVIEW_TYPES = {
        image: ['jpg', 'jpeg', 'png', 'gif', 'webp', 'bmp', 'svg', 'ico'],
        pdf:   ['pdf'],
        video: ['mp4', 'webm', 'ogv'],
        audio: ['mp3', 'wav', 'ogg', 'm4a'],
        text:  ['txt', 'csv', 'log', 'json', 'xml', 'md', 'ini', 'yml', 'yaml']
    };

    /** 純文字預覽的大小上限，太大會把瀏覽器拖垮 */
    var TEXT_PREVIEW_MAX_BYTES = 1024 * 1024;

    /**
     * @param {string} filename
     * @returns {string} 副檔名（小寫，不含點）
     */
    function fileExt(filename) {
        var parts = String(filename).split('.');

        return parts.length > 1 ? parts.pop().toLowerCase() : '';
    }

    /**
     * @param {string} filename
     * @returns {string|null} PREVIEW_TYPES 的 key，無法預覽回 null
     */
    function previewKind(filename) {
        var ext = fileExt(filename);
        var kinds = Object.keys(PREVIEW_TYPES);

        for (var i = 0; i < kinds.length; i++) {
            if (PREVIEW_TYPES[kinds[i]].indexOf(ext) !== -1) { return kinds[i]; }
        }

        return null;
    }

    /**
     * 依類型挑列表的圖示
     *
     * @param {string} filename
     * @returns {string} Font Awesome class
     */
    function fileIcon(filename) {
        var map = {
            image: 'fa-file-image',
            pdf: 'fa-file-pdf',
            video: 'fa-file-video',
            audio: 'fa-file-audio',
            text: 'fa-file-alt'
        };

        return map[previewKind(filename)] || 'fa-file';
    }

    /**
     * 把檔案渲染進預覽區
     *
     * @param {string} url
     * @param {string} filename
     */
    function renderPreview(url, filename) {
        var $body = $('#sf-preview-body');
        var kind = previewKind(filename);

        // 內容一律不自帶 max-height / overflow：
        // modal-dialog-scrollable 的 modal-body 已經是捲動容器，
        // 再包一層會變成兩個容器搶同一個手勢，手機上就完全滑不動
        if (kind === 'image') {
            // 用 <img> 而非內嵌：SVG 若含腳本，在 img 情境下不會執行
            $body.html($('<img class="img-fluid">').attr('src', url).attr('alt', filename));
            return;
        }

        if (kind === 'pdf') {
            renderPdfPreview(url);
            return;
        }

        if (kind === 'video') {
            $body.html($('<video controls class="img-fluid">').attr('src', url));
            return;
        }

        if (kind === 'audio') {
            $body.html($('<audio controls class="w-100 p-3">').attr('src', url));
            return;
        }

        if (kind === 'text') {
            renderTextPreview(url);
            return;
        }

        // 無法預覽：不要留白，明講並引導去下載
        $body.html('<div class="text-center text-muted py-5">' +
            '<i class="fas fa-file fa-3x mb-3 d-block"></i>' +
            escapeHtml(i18n.preview_unsupported) + '</div>');
    }

    /**
     * PDF 預覽
     *
     * 一律先試內嵌。手機額外附一個「在新分頁開啟」的退路 ——
     * 內嵌 PDF 在行動瀏覽器的支援度不一（iOS Safari 常只顯示第一頁且不能捲、
     * Android Chrome 多半不內嵌），但不是每台裝置都這樣，
     * 所以不預先剝奪內嵌，只是把逃生門放在旁邊。
     *
     * @param {string} url
     */
    function renderPdfPreview(url) {
        var $body = $('#sf-preview-body').empty();
        var isMobile = window.innerWidth < 768;

        $body.append($('<iframe>')
            .attr('src', url));

        if (!isMobile) { return; }

        $body.append('<div class="text-center py-3">' +
            '<a href="' + escapeHtml(url) + '" target="_blank" rel="noopener" class="btn btn-outline-secondary btn-sm">' +
            '<i class="fas fa-external-link-alt me-1"></i>' + escapeHtml(i18n.preview_open_new_tab) + '</a>' +
            '<div class="text-muted mt-2">' +
            escapeHtml(i18n.preview_pdf_hint) + '</div></div>');
    }

    /**
     * 純文字預覽。先看大小再決定要不要抓，避免把整份大檔拉進記憶體
     *
     * @param {string} url
     */
    function renderTextPreview(url) {
        var $body = $('#sf-preview-body');
        $body.html('<div class="text-center text-muted py-5">' + escapeHtml(i18n.loading) + '</div>');

        fetch(url)
            .then(function (res) {
                if (!res.ok) { throw new Error('fetch failed'); }

                var size = parseInt(res.headers.get('content-length') || '0', 10);
                if (size > TEXT_PREVIEW_MAX_BYTES) { throw new Error('too large'); }

                return res.text();
            })
            .then(function (text) {
                $body.html($('<pre class="mb-0 p-3">').text(text));
            })
            .catch(function () {
                $body.html('<div class="text-center text-muted py-5">' +
                    escapeHtml(i18n.preview_unsupported) + '</div>');
            });
    }

    // ===== 事件 =====

    // 點檔名開預覽
    $(document).on('click', '.js-preview-file', function () {
        var path = $(this).data('path');
        var name = $(this).data('name');
        var url = '/storage/' + path;

        if (previewKind(name) === 'image' && window.MobileImageViewer && window.MobileImageViewer.open(url, this, name)) {
            return;
        }

        $('#sf-preview-title').text(name);
        renderPreview(url, name);
        showBsModal('modal-sf-preview');
    });

    // 關掉時清空內容：影片／音訊不清會在背景繼續播
    $('#modal-sf-preview').on('hidden.bs.modal', function () {
        $('#sf-preview-body').empty();
    });

    // 新增資料夾（最上層）
    $(document).on('click', '.js-add-folder', function () {
        openFolderModal($(this).data('type'), '');
    });

    // 新增子資料夾（建在目前選中的資料夾底下）
    $(document).on('click', '.js-add-subfolder', function () {
        openFolderModal($(this).data('type'), $(this).data('parent'));
    });

    /**
     * @param {string}        type
     * @param {number|string} parentId 空字串代表建在最上層
     */
    function openFolderModal(type, parentId) {
        $('#form-add-folder')[0].reset();
        $('#folder-type').val(type);
        $('#folder-parent-id').val(parentId);
        $('#modal-add-folder .modal-title').text(parentId ? i18n.action_add_subfolder : i18n.action_add_folder);
        $('#folder-parent-hint')
            .show()
            .text(trans(i18n.create_under, {
                path: parentId ? folderPath(type, parentId) : (type === 'shared' ? i18n.tab_shared : root.dataset.userName)
            }));
        showBsModal('modal-add-folder');
    }

    $('#form-add-folder').on('submit', function (e) {
        e.preventDefault();

        var type = $('#folder-type').val();
        var parentId = $('#folder-parent-id').val();
        var payload = { name: $('#folder-name').val().trim(), type: type };
        if (parentId) { payload.parent_id = parseInt(parentId, 10); }

        $.ajax({
            url: '/admin/shared-file/ajax-store-folder',
            method: 'POST',
            headers: { 'X-CSRF-TOKEN': csrfToken },
            contentType: 'application/json',
            data: JSON.stringify(payload),
            success: function () {
                hideBsModal(document.getElementById('modal-add-folder'));
                setTimeout(function () { loadFolders(type); }, 400);
            },
            error: function (xhr) {
                showMsg((xhr.responseJSON && xhr.responseJSON.message) || i18n.msg.create_failed);
            }
        });
    });

    // 上傳
    $(document).on('click', '.js-upload-btn', function () {
        $(this).siblings('.js-file-upload-input').trigger('click');
    });

    $(document).on('change', '.js-file-upload-input', function () {
        var file = this.files[0];
        if (!file) { return; }

        var folderId = $(this).data('folder');
        // 從所在的操作區判斷分頁，不要用 selectedSharedFolder === folderId 比對 ——
        // 個人與共用的資料夾 id 撞號時會判錯邊
        var type = $(this).closest('#personal-file-actions').length ? 'personal' : 'shared';

        var fd = new FormData();
        fd.append('folder_id', folderId);
        fd.append('file', file);

        $.ajax({
            url: '/admin/shared-file/ajax-upload',
            method: 'POST',
            headers: { 'X-CSRF-TOKEN': csrfToken },
            data: fd,
            processData: false,
            contentType: false,
            success: function (body) {
                loadFiles(type, folderId);
                showMsg((body && body.message) || i18n.msg.file_uploaded);
            },
            error: function (xhr) {
                showMsg((xhr.responseJSON && xhr.responseJSON.message) || i18n.msg.upload_failed);
            }
        });

        this.value = '';
    });

    // 刪的是檔案還是資料夾，決定成功後要重載哪一邊
    var pendingDeleteKind = null;

    // 刪除檔案
    $(document).on('click', '.js-delete-file', function () {
        pendingDeleteKind = 'file';
        var type = $(this).closest('#personal-file-body').length ? 'personal' : 'shared';
        var path = folderPath(type, currentFolderId(type));
        $('#modal-sf-delete-text').text(trans(i18n.confirm_delete_file, { name: path + ' / ' + $(this).data('name') }));
        $('#sf-delete-url').val('/admin/shared-file/ajax-delete-file/' + $(this).data('id'));
        showBsModal('modal-sf-delete');
    });

    // 刪除資料夾
    $(document).on('click', '.js-delete-folder', function (e) {
        e.stopPropagation();

        var id = parseInt($(this).data('id'), 10);
        var type = $(this).data('type');
        pendingDeleteKind = 'folder';

        // 刪父層會把整棵子樹一起帶走，先講清楚會少掉幾個資料夾 ——
        // 這動作不可逆，不能讓人按下去才發現
        var subCount = countDescendants(groupByParent(folderCache[type] || []), id);
        var text = trans(i18n.confirm_delete_folder, { name: folderPath(type, id) });
        if (subCount > 0) {
            text += trans(i18n.delete_folder_extra, { count: subCount });
        }

        $('#modal-sf-delete-text').text(text);
        $('#sf-delete-url').val('/admin/shared-file/ajax-delete-folder/' + id);
        showBsModal('modal-sf-delete');
    });

    $('#btn-sf-delete-ok').on('click', function () {
        var url = $('#sf-delete-url').val();
        var $btn = $(this).prop('disabled', true);

        $.ajax({
            url: url,
            method: 'DELETE',
            headers: { 'X-CSRF-TOKEN': csrfToken },
            success: function (body) {
                var kind = pendingDeleteKind;
                hideBsModal(document.getElementById('modal-sf-delete'));

                // 等前一個 modal 收完再開下一個，否則 backdrop 會疊在一起
                setTimeout(function () {
                    reloadAfterDelete(kind);
                    showMsg((body && body.message) || i18n.msg.file_deleted);
                }, 400);

                $btn.prop('disabled', false);
            },
            error: function (xhr) {
                hideBsModal(document.getElementById('modal-sf-delete'));
                setTimeout(function () {
                    showMsg((xhr.responseJSON && xhr.responseJSON.message) || i18n.msg.delete_failed);
                }, 400);
                $btn.prop('disabled', false);
            }
        });
    });

    /**
     * 刪除成功後重載畫面
     *
     * 刪檔案時只需重載目前資料夾的檔案列表 —— 原本只重載資料夾清單，
     * 被刪掉的那一列會繼續留在畫面上，看起來像沒刪掉。
     *
     * @param {string} kind file / folder
     */
    function reloadAfterDelete(kind) {
        if (kind === 'file') {
            if (selectedSharedFolder) { loadFiles('shared', selectedSharedFolder); }
            if (selectedPersonalFolder) { loadFiles('personal', selectedPersonalFolder); }

            return;
        }

        // 保留仍存在的目前位置，已刪除的資料夾由 renderFolders 退回根目錄。
        loadFolders('shared');
        loadFolders('personal');
    }

    // Tab 切換時載入
    $('button[data-bs-target="#tab-shared"]').on('shown.bs.tab', function () { loadFolders('shared'); });
    $('button[data-bs-target="#tab-personal"]').on('shown.bs.tab', function () { loadFolders('personal'); });

    // 管理者切換要查看的用戶
    $('#personal-user-select').on('change', function () {
        openLevel('personal', null);
    });

    // 初始載入
    loadFolders('shared');
    loadFolders('personal');
});
