/** Telegram 客服的文件選擇器。只使用目前帳號可取得的共用與個人資料。 */
(function () {
    var T = window.TgChat;
    var root = document.getElementById('modal-tg-shared-files');
    if (!T || !root) { return; }

    var labels = T.i18n.documents;
    var input = root.querySelector('input[type="search"]');
    var folders = root.querySelector('.tg-doc-folders');
    var files = root.querySelector('.tg-doc-files');
    var trail = root.querySelector('.tg-doc-path');
    var browser = root.querySelector('.tg-doc-browser');
    var error = root.querySelector('.tg-doc-error');
    var spaces = root.querySelectorAll('[data-space]');
    var library;
    var space;
    var folderId;
    var recipient;
    var revision = 0;
    var sending = false;

    function normalize(text) {
        return text.normalize('NFKC').toLowerCase();
    }

    function indexFiles(groups) {
        var byId = new Map();
        var items = groups.map(function (group) {
            var path = group.folder_name;
            var item = {
                id: String(group.folder_id),
                name: group.name,
                parent: String(group.parent_id || ''),
                path: path,
                entries: group.files.map(function (file) {
                    return { file: file, keywords: normalize(path + ' ' + file.original_name) };
                })
            };
            byId.set(item.id, item);
            return item;
        });
        items.forEach(function (item) {
            if (!byId.has(item.parent)) { item.parent = ''; }
        });

        return { items: items, byId: byId };
    }

    function sizeLabel(bytes) {
        if (bytes < 1024) { return bytes + ' B'; }
        if (bytes < 1048576) { return (bytes / 1024).toFixed(1) + ' KB'; }

        return (bytes / 1048576).toFixed(1) + ' MB';
    }

    function fileRow(file, path, searching) {
        var ext = file.original_name.split('.').pop().toLowerCase();
        var type = 'alt';
        if (ext === 'pdf') { type = 'pdf'; }
        if (/^(xlsx?|csv|ods)$/.test(ext)) { type = 'excel'; }
        if (/^(docx?|odt)$/.test(ext)) { type = 'word'; }
        if (/^(zip|rar|7z|gz)$/.test(ext)) { type = 'archive'; }
        if (/^(png|jpe?g|gif|webp|svg)$/.test(ext)) { type = 'image'; }

        return '<div class="tg-doc-row"><i aria-hidden="true" class="fas fa-file-' + type + '"></i>' +
            '<div><strong>' + T.escapeHtml(file.original_name) + '</strong>' +
            (searching ? '<small><i class="fas fa-folder"></i>' + T.escapeHtml(path) + '</small>' : '') + '</div>' +
            '<span>' + sizeLabel(Number(file.file_size)) + '</span>' +
            '<button type="button" class="js-sf-send-file" data-file-id="' + Number(file.id) +
            '" aria-label="' + T.escapeAttr(T.i18n.btn_send + ' · ' + path + ' / ' + file.original_name) + '">' +
            '<i class="fas fa-paper-plane"></i>' + T.escapeHtml(T.i18n.btn_send) + '</button></div>';
    }

    function folderButton(group, searching) {
        return '<button type="button" data-folder="' + T.escapeAttr(group.id) + '">' +
            '<i class="fas fa-folder"></i><span>' + T.escapeHtml(searching ? group.path : group.name) +
            '</span><i class="fas fa-chevron-right"></i></button>';
    }

    function renderPath(source, searching) {
        var parts = [];
        var item = searching ? null : source.byId.get(folderId);
        while (item && parts.length < source.items.length) {
            parts.unshift(item);
            item = source.byId.get(item.parent);
        }
        parts.unshift({ id: '', name: labels[space] });
        if (searching) { parts.push({ name: labels.results }); }

        trail.innerHTML = parts.map(function (part, index) {
            var text = T.escapeHtml(part.name);
            if (index === parts.length - 1) { return '<strong aria-current="page">' + text + '</strong>'; }
            return '<button type="button" data-folder="' + T.escapeAttr(part.id) + '">' + text +
                '</button><i class="fas fa-chevron-right"></i>';
        }).join('');
        trail.scrollLeft = trail.scrollWidth;
    }

    function sectionTitle(label, count) {
        return '<h6>' + T.escapeHtml(label) + '<b>' + count + '</b></h6>';
    }

    function message(text, action, button) {
        files.innerHTML = '<div class="tg-doc-message"><i class="fas fa-folder-open"></i>' +
            T.escapeHtml(text) + (action ? '<button type="button" data-' + action + '>' +
                T.escapeHtml(button) + '</button>' : '') + '</div>';
    }

    function render() {
        var query = normalize(input.value.trim());
        var terms = query.split(/\s+/);
        var rows = [];
        var directory = [];
        var source = library[space];
        spaces.forEach(function (button) {
            button.setAttribute('aria-pressed', String(button.dataset.space === space));
        });
        renderPath(source, query);
        source.items.forEach(function (group) {
            if (query ? terms.every(function (word) { return normalize(group.path).includes(word); }) : group.parent === folderId) {
                directory.push(folderButton(group, query));
            }
            if (!query && group.id !== folderId) { return; }
            group.entries.forEach(function (entry) {
                if (!query || terms.every(function (word) { return entry.keywords.includes(word); })) {
                    rows.push(fileRow(entry.file, group.path, query));
                }
            });
        });

        root.querySelector('.tg-doc-search [data-clear]').hidden = !input.value;
        browser.scrollTop = 0;
        folders.hidden = !directory.length;
        folders.innerHTML = directory.length ? sectionTitle(folderId && !query ? labels.children : labels.folders, directory.length) +
            '<div>' + directory.join('') + '</div>' : '';
        files.hidden = !rows.length && !!directory.length;
        files.innerHTML = rows.length ? sectionTitle(labels.files, rows.length) + rows.join('') : '';
        if (!rows.length && !directory.length) {
            message(query ? labels.missing : labels.empty, query ? 'clear' : '', labels.clear);
        }
    }

    function load() {
        var token = ++revision;
        error.hidden = true;
        input.value = '';
        input.disabled = true;
        folders.hidden = true;
        files.hidden = false;
        folderId = '';
        folders.textContent = '';
        trail.textContent = labels[space];
        root.querySelector('.tg-doc-search [data-clear]').hidden = true;
        spaces.forEach(function (button) {
            button.disabled = true;
            button.setAttribute('aria-pressed', String(button.dataset.space === space));
        });
        message(labels.loading);
        T.apiFetch('/admin/telegram-chat/ajax-shared-files').then(function (data) {
            if (token !== revision) { return; }

            library = { shared: indexFiles(data.shared), personal: indexFiles(data.personal) };
            input.disabled = false;
            spaces.forEach(function (button) { button.disabled = false; });
            render();
        }).catch(function () {
            if (token === revision) { message(labels.error, 'retry', labels.retry); }
        });
    }

    function send(button) {
        if (sending) { return; }
        if (!recipient || T.selectedGroupId !== recipient || T.autoReplyOn || !T.canReply) {
            error.textContent = labels.changed;
            error.hidden = false;
            return;
        }

        var target = recipient;
        var token = revision;
        sending = true;
        error.hidden = true;
        button.disabled = true;
        button.querySelector('i').className = 'fas fa-spinner fa-spin';
        T.apiFetch('/admin/telegram-chat/ajax-send-document', {
            method: 'POST',
            body: JSON.stringify({ group_id: target, file_id: Number(button.dataset.fileId) })
        }).then(function () {
            sending = false;
            if (token === revision) { bootstrap.Modal.getInstance(root).hide(); }
            if (T.selectedGroupId === target) { T.loadMessages(target); }
        }, function (err) {
            sending = false;
            if (token !== revision) { return; }

            error.textContent = (err && err.message) || T.i18n.msg.file_send_failed;
            error.hidden = false;
            button.disabled = false;
            button.querySelector('i').className = 'fas fa-paper-plane';
        });
    }

    input.addEventListener('input', function () {
        // 搜尋涵蓋整個空間，清除後回到原本所在層級。
        render();
    });

    root.addEventListener('click', function (event) {
        var button = event.target.closest('button');
        if (!button || button.disabled) { return; }
        if (button.hasAttribute('data-retry')) { load(); return; }
        if (button.hasAttribute('data-clear')) {
            input.value = '';
            input.dispatchEvent(new Event('input'));
            input.focus();
            return;
        }
        if (button.hasAttribute('data-file-id')) { send(button); return; }
        if (button.dataset.space) {
            space = button.dataset.space;
            folderId = '';
        } else if (button.hasAttribute('data-folder')) {
            folderId = button.dataset.folder;
            input.value = '';
        } else {
            return;
        }
        render();
    });

    T.openSharedFileModal = function () {
        recipient = T.selectedGroupId;
        var group = T.groupsData.find(function (item) { return item.id === recipient; });
        root.querySelector('.tg-doc-target strong').textContent = group ? group.title : T.i18n.select_group;
        space = 'shared';
        load();
        var modal = bootstrap.Modal.getInstance(root) || new bootstrap.Modal(root);
        modal.show();
    };
})();
