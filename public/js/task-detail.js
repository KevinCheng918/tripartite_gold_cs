/* 任務詳情。資料取得、權限判斷和儲存仍由看板負責。 */
(function () {
    'use strict';

    var labels = JSON.parse(document.getElementById('task-side-panel').dataset.labels);

    function escape(value) {
        var element = document.createElement('span');
        element.textContent = value;
        return element.innerHTML;
    }

    function properties(task, fields, status, priority, assignees, participants, editable) {
        function field(key, icon, value) {
            var control = editable ? 'button' : 'div';
            return '<' + control + (editable ? ' type="button" class="js-prop-edit"' : '') +
                ' data-field="' + key + '"><span><i class="fas fa-' + icon + '"></i>' + escape(fields[key]) +
                '</span><strong>' + value + '</strong>' +
                (editable ? '<i class="fas fa-chevron-down"></i>' : '') + '</' + control + '>';
        }

        var station = task.station ? [task.system, task.station].filter(Boolean).join(' / ') : labels.none;
        return '<div class="td-properties"><div class="td-progress">' +
            field('status', 'adjust', escape(status)) +
            field('priority', 'flag', escape(priority)) +
            field('due_date', 'calendar-day', escape(task.due_date || labels.none)) +
            '</div><div class="td-context">' +
            field('project_id', 'folder', escape(task.project)) + field('station_id', 'server', escape(station)) +
            field('assignee_ids', 'user-check', assignees) + field('participant_ids', 'users', participants) +
            '</div></div>';
    }

    // 歷史快照只重建必要的排版和附件。原始樣式、事件與尺寸都不帶進視窗。
    function safeUrl(raw) {
        if (!raw) { return ''; }
        try {
            var url = new URL(raw, document.baseURI);
            return /^https?:$/.test(url.protocol) ? url.href : '';
        } catch (error) {
            return '';
        }
    }

    function description(html) {
        var template = document.createElement('template');
        template.innerHTML = html;
        var result = document.createElement('div');

        function append(node, parent) {
            if (node.nodeType === 3) {
                parent.appendChild(document.createTextNode(node.textContent));
                return;
            }
            if (node.nodeType !== 1 || /^(SCRIPT|STYLE|IFRAME|OBJECT|SVG|TEMPLATE)$/i.test(node.tagName)) { return; }
            var tag = node.tagName.toLowerCase();
            if (tag === 'img' || tag === 'a') {
                var image = tag === 'img';
                var url = safeUrl(node.getAttribute(image ? 'src' : 'href'));
                if (!url) {
                    parent.appendChild(document.createTextNode(image ? labels.image : node.textContent));
                    return;
                }
                var link = document.createElement('a');
                link.href = url;
                link.target = '_blank';
                link.rel = 'noopener noreferrer';
                if (image) {
                    var thumb = document.createElement('img');
                    thumb.src = url;
                    thumb.alt = node.getAttribute('alt') || labels.image;
                    thumb.loading = 'lazy';
                    link.title = labels.image;
                    link.appendChild(thumb);
                } else if (node.querySelector('img')) {
                    append(node.querySelector('img'), parent);
                    return;
                } else {
                    link.textContent = node.textContent || url;
                }
                parent.appendChild(link);
                return;
            }

            var target = parent;
            if (/^(p|div|br|ul|ol|li|strong|b|em|i|s|u|pre|code|blockquote|table|thead|tbody|tr|td|th|h[1-6])$/.test(tag)) {
                target = document.createElement(tag);
                if (tag === 'li' && node.hasAttribute('data-checked')) {
                    target.className = 'td-check';
                    target.textContent = node.dataset.checked === '1' ? '☑ ' : '☐ ';
                }
                parent.appendChild(target);
            }
            Array.prototype.forEach.call(node.childNodes, function (child) { append(child, target); });
        }

        Array.prototype.forEach.call(template.content.childNodes, function (node) { append(node, result); });
        return result;
    }

    // 只標記短的局部替換，避免長段重寫時整頁都被底色蓋住。
    function markText(root, start, end) {
        if (end <= start || end - start > 120) { return; }
        var walker = document.createTreeWalker(root, NodeFilter.SHOW_TEXT);
        var nodes = [];
        while (walker.nextNode()) { nodes.push(walker.currentNode); }
        var offset = 0;
        nodes.forEach(function (node) {
            var next = offset + node.length;
            if (next > start && offset < end && node.length) {
                var range = document.createRange();
                range.setStart(node, Math.max(0, start - offset));
                range.setEnd(node, Math.min(node.length, end - offset));
                range.surroundContents(document.createElement('mark'));
            }
            offset = next;
        });
    }

    function compareDescriptions(before, after) {
        var left = before.textContent;
        var right = after.textContent;
        var start = 0;
        var end = 0;
        var limit = Math.min(left.length, right.length);
        while (start < limit && left[start] === right[start]) { start++; }
        while (start + end < limit && left[left.length - end - 1] === right[right.length - end - 1]) { end++; }
        if (start || end) {
            // 不切開 emoji 的 UTF-16 代理對。
            if (/[\uDC00-\uDFFF]/.test(left.charAt(start))) { start--; }
            if (/[\uDC00-\uDFFF]/.test(left.charAt(left.length - end))) { end--; }
            markText(before, start, left.length - end);
            markText(after, start, right.length - end);
        }

        // 以網址和出現次數配對，同張圖重複插入只標記多出來的那一張。
        var remaining = new Map();
        before.querySelectorAll('img').forEach(function (img) {
            if (!remaining.has(img.src)) { remaining.set(img.src, []); }
            remaining.get(img.src).push(img);
        });
        after.querySelectorAll('img').forEach(function (img) {
            var matches = remaining.get(img.src);
            if (matches && matches.length) { matches.pop(); return; }
            img.parentNode.dataset.change = '+';
        });
        remaining.forEach(function (images) {
            images.forEach(function (img) { img.parentNode.dataset.change = '−'; });
        });
    }

    function activities(records, statuses, priorities, fields) {
        // 異動資料以建立時的繁中欄位名稱為鍵，畫面依使用者語系顯示。
        var names = {
            '狀態': fields.status, '優先順序': fields.priority, '到期日': fields.due_date,
            '站台': fields.station_id, '專案': fields.project_id, '指派人員': fields.assignee_ids,
            '參與人': fields.participant_ids, '標題': labels.title, '描述': labels.description
        };

        function format(key, value) {
            if (Array.isArray(value)) { value = value.join(', '); }
            if (value == null || value === '') { return '<span class="td-empty">—</span>'; }
            if (key === '狀態') { value = statuses[value] || value; }
            if (key === '優先順序') { value = priorities[value] || value; }
            return escape(value);
        }

        return records.map(function (record) {
            var changes = record.changes || {};
            var body = Object.keys(changes).map(function (key) {
                var pair = changes[key];
                var split = pair && Object.prototype.hasOwnProperty.call(pair, 'from');
                var from = split ? pair.from : null;
                var to = split ? pair.to : pair;
                var before;
                var after;
                if (key === '描述') {
                    var oldContent = description(from || '');
                    var newContent = description(to || '');
                    compareDescriptions(oldContent, newContent);
                    before = oldContent.innerHTML || '—';
                    after = newContent.innerHTML || '—';
                } else {
                    before = format(key, from);
                    after = format(key, to);
                }
                return '<section><h6>' + escape(names[key] || key) + '</h6><div class="td-compare">' +
                    '<div><b><i class="fas fa-minus"></i>' + escape(labels.before) + '</b><div>' + before + '</div></div>' +
                    '<div><b><i class="fas fa-plus"></i>' + escape(labels.after) + '</b><div>' + after + '</div></div>' +
                    '</div></section>';
            }).join('');

            return '<article class="td-record"><header><strong>' + escape(record.user) +
                '</strong><span>' + escape(labels[record.action] || record.action) +
                '</span><time>' + escape(record.created_at) + '</time></header>' + body + '</article>';
        }).join('');
    }

    var panel = document.getElementById('task-side-panel');
    var editorId;

    function focusComments() {
        var input = document.getElementById('panel-comment-input');
        input.focus({ preventScroll: true });
        input.closest('section').scrollIntoView({ block: 'start' });
    }

    function beginEdit(id, field) {
        editorId = id;
        panel.classList.add('td-editing');
        field.scrollIntoView({ block: 'start' });
    }

    function endEdit() {
        if (!editorId) { return; }
        var editor = window.tinymce && window.tinymce.get(editorId);
        if (editor) { editor.remove(); }
        panel.classList.remove('td-editing');
        editorId = null;
    }

    function editorHeight() {
        return Math.max(160, panel.clientHeight - 219);
    }

    window.TaskDetail = {
        properties: properties,
        activities: activities,
        labels: labels,
        focusComments: focusComments,
        beginEdit: beginEdit,
        endEdit: endEdit,
        editorHeight: editorHeight
    };
})();
