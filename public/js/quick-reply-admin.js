/**
 * 快速回覆題庫管理
 *
 * 左側類別、右側該類別的問答，皆可新增／編輯／刪除／上下移。
 * 題庫供 Telegram 聊天視窗的快速回覆選單使用。
 */
(function () {
    'use strict';

    var root = document.getElementById('quick-reply-app');
    if (!root) { return; }

    var i18n = JSON.parse(root.dataset.i18n);
    var canEdit = root.dataset.canEdit === '1';
    var csrfToken = document.querySelector('meta[name="csrf-token"]').content;

    var categories = [];
    var selectedCategoryId = null;
    var pendingDelete = null;

    // 搜尋關鍵字。有值時右欄改成跨類別的搜尋結果，清空才回到類別瀏覽
    var searchKeyword = '';

    // ===== 工具 =====

    function escapeHtml(text) {
        var div = document.createElement('div');
        div.textContent = text === null || text === undefined ? '' : text;

        return div.innerHTML;
    }

    function apiFetch(url, options) {
        options = options || {};
        options.headers = Object.assign({
            'X-CSRF-TOKEN': csrfToken,
            'Content-Type': 'application/json',
            Accept: 'application/json',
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
     * 前一個 modal 還在淡出時直接開新的，兩層會疊在一起（backdrop 也會打架），
     * 所以有 modal 未關完就等動畫結束再開 —— 與 payment-config / staff-manage 的做法一致。
     *
     * 注意不能只看 .modal-backdrop：hideBsModal() 會「立刻」移除 backdrop，
     * 但 .modal.show 要等淡出動畫結束才拿掉，所以兩個都要檢查。
     *
     * @param {string} message
     */
    function showMsg(message) {
        document.getElementById('modal-qr-msg-text').textContent = message;

        var closing = document.querySelectorAll('.modal.show').length > 0
            || document.querySelectorAll('.modal-backdrop').length > 0;

        if (closing) {
            setTimeout(function () { showBsModal('modal-qr-msg'); }, 400);

            return;
        }

        showBsModal('modal-qr-msg');
    }

    /**
     * 取後端訊息：優先 message，其次第一筆驗證錯誤
     */
    function errorMessage(error, fallback) {
        if (error && error.errors) {
            var first = Object.keys(error.errors)[0];
            if (first && error.errors[first].length) { return error.errors[first][0]; }
        }
        if (error && error.message) { return error.message; }

        return fallback;
    }

    function findCategory(id) {
        return categories.filter(function (c) { return c.id === id; })[0] || null;
    }

    /**
     * 跨所有類別找一題
     *
     * 搜尋結果裡的編輯按鈕不能只在目前選到的類別裡找，那會找不到。
     *
     * @param {number} id
     * @returns {Object|null}
     */
    function findItem(id) {
        for (var i = 0; i < categories.length; i++) {
            var found = categories[i].items.filter(function (item) { return item.id === id; })[0];

            if (found) {
                return { category: categories[i], item: found };
            }
        }

        return null;
    }

    /**
     * 依關鍵字搜尋題目
     *
     * 編號與關鍵字用同一個輸入框：輸入純數字時，除了比對編號也會比對內容 ——
     * 錯誤碼（10003、-4）本身就是數字，只比對編號的話反而找不到。
     * 編號完全相符的排在最前面。
     *
     * @param {string} keyword
     * @returns {Array} [{category, item}]
     */
    /**
     * 題目內容有沒有命中
     *
     * @param {Object}      item
     * @param {string}      text    已轉小寫
     * @param {RegExp|null} pattern 純數字時的邊界比對；非數字傳 null 走 indexOf
     * @return {boolean}
     */
    function matchesText(item, text, pattern) {
        var haystack = (item.label + ' ' + item.answer).toLowerCase();

        return pattern ? pattern.test(haystack) : haystack.indexOf(text) !== -1;
    }

    /**
     * 純數字關鍵字的邊界比對樣式
     *
     * ⚠️ **純數字不能直接 indexOf。**
     * 搜「9」的時候會把 #19、#50 這些答案裡出現過 19、1996 的題目全部撈出來
     * —— 數字是任何一段文字裡都會出現的東西，噪音大到搜尋等於沒用。
     * 要求前後都不是數字之後，「9」就只會命中真正獨立的 9。
     *
     * 非純數字（錯誤碼的 `-4`、中文關鍵字）回 null，交給 indexOf。
     *
     * 這支在迴圈外呼叫一次就好 —— 搜尋掛在 input 事件上，
     * 每按一鍵都要跑過全部題目，每題各建一個 RegExp 是白費。
     *
     * @param {string} text
     * @return {RegExp|null}
     */
    function buildNumberPattern(text) {
        // 只有純數字會走到 new RegExp，所以不必 escape —— 數字沒有正則特殊字元。
        // 要放寬這個條件的話，記得先 escape
        if (!/^\d+$/.test(text)) { return null; }

        return new RegExp('(^|[^0-9])' + text + '([^0-9]|$)');
    }

    /**
     * 搜尋題目
     *
     * 兩種模式，用開頭的井字號區分：
     *
     *   `#9`  → **只找編號 9**，不比對內容
     *   `9`   → 編號 9 排最前面，後面接內容裡出現獨立「9」的題目
     *
     * 分開的理由：清單裡的編號習慣寫成 #23，貼進來時本來就帶著井字號，
     * 那正好是「我要找這一題」的明確意圖。沒帶井字號就是關鍵字搜尋。
     *
     * @param {string} keyword
     * @return {Array}
     */
    function searchItems(keyword) {
        var raw = keyword.trim();
        var idOnly = raw.charAt(0) === '#';
        var text = raw.replace(/^#/, '').toLowerCase();

        if (!text) { return []; }

        var pattern = buildNumberPattern(text);
        var byId = [];
        var byText = [];

        categories.forEach(function (category) {
            category.items.forEach(function (item) {
                if (String(item.id) === text) {
                    byId.push({ category: category, item: item });

                    return;
                }

                if (idOnly) { return; }

                if (matchesText(item, text, pattern)) {
                    byText.push({ category: category, item: item });
                }
            });
        });

        return byId.concat(byText);
    }

    // ===== 載入 =====

    /**
     * 重撈整份題庫
     *
     * @param {Function} [callback] 重畫完之後要做的事
     *                              （附圖上傳完要在 modal 不關的情況下更新那一區）
     * @returns {void}
     */
    function loadAll(callback) {
        apiFetch('/admin/quick-reply/ajax-list')
            .then(function (body) {
                categories = body.data || body;
                renderCategories();
                renderItems();

                if (callback) { callback(); }
            })
            .catch(function (error) {
                document.getElementById('qr-category-list').innerHTML =
                    '<div class="text-center text-danger py-4">' +
                    escapeHtml(errorMessage(error, i18n.msg.load_failed)) + '</div>';
            });
    }

    // ===== 類別 =====

    function renderCategories() {
        var container = document.getElementById('qr-category-list');

        if (!categories.length) {
            container.innerHTML = '<div class="text-center text-muted py-4">' +
                escapeHtml(i18n.no_categories) + '</div>';

            return;
        }

        var html = '';
        categories.forEach(function (category) {
            var active = category.id === selectedCategoryId ? ' bg-light' : '';
            // 狀態放名稱前面：這欄有 text-truncate，放後面遇到長名稱會被截掉
            var disabled = category.status ? '' :
                '<span class="badge bg-secondary me-1">' + escapeHtml(i18n.status_disabled) + '</span>';

            html += '<div class="px-3 py-2 border-bottom qr-category-item js-qr-category' + active + '" ' +
                'data-id="' + category.id + '" style="cursor:pointer">' +
                '<div class="d-flex align-items-center">' +
                (canEdit ? dragHandle() : '') +
                '<div class="flex-fill text-truncate">' + disabled + escapeHtml(category.label) + '</div>' +
                '<small class="text-muted ms-2" style="flex-shrink:0">' +
                escapeHtml(i18n.item_count.replace(':count', category.items.length)) + '</small>' +
                '</div>';

            // 左欄較窄，操作鈕另起一行才放得下文字
            if (canEdit) {
                html += '<div class="d-flex flex-wrap gap-1 mt-2">' +
                    editButtons('category', category.id) +
                    '</div>';
            }

            html += '</div>';
        });

        container.innerHTML = html;

        bindAll(container, '.js-qr-category', function (el, event) {
            // 點到操作按鈕時不切換選取
            if (event.target.closest('button')) { return; }
            selectedCategoryId = parseInt(el.dataset.id, 10);
            renderCategories();
            renderItems();
            scrollToItemsOnMobile();
        });

        if (!canEdit) { return; }

        bindAll(container, '.js-qr-edit-category', function (btn) {
            openCategoryModal(findCategory(parseInt(btn.dataset.id, 10)));
        });
        bindAll(container, '.js-qr-del-category', function (btn) {
            confirmDelete(i18n.confirm_delete_category,
                '/admin/quick-reply/ajax-delete-category/' + btn.dataset.id);
        });
        bindSortable(container, '/admin/quick-reply/ajax-reorder-categories', '.js-qr-category');
    }

    function openCategoryModal(category) {
        document.getElementById('modal-qr-category-title').textContent =
            category ? i18n.action_edit : i18n.action_add_category;
        document.getElementById('qr-category-id').value = category ? category.id : '';
        document.getElementById('qr-category-label').value = category ? category.label : '';
        document.getElementById('qr-category-status').checked = category ? !!category.status : true;
        showBsModal('modal-qr-category');
    }

    document.getElementById('form-qr-category').addEventListener('submit', function (e) {
        e.preventDefault();

        var id = document.getElementById('qr-category-id').value;
        var payload = {
            label: document.getElementById('qr-category-label').value.trim(),
            status: document.getElementById('qr-category-status').checked ? 1 : 0,
        };

        var url = id ? '/admin/quick-reply/ajax-update-category/' + id : '/admin/quick-reply/ajax-store-category';
        apiFetch(url, { method: id ? 'PUT' : 'POST', body: JSON.stringify(payload) })
            .then(function (body) {
                hideBsModal(document.getElementById('modal-qr-category'));
                loadAll();
                showMsg(body.message);
            })
            .catch(function (error) {
                showMsg(errorMessage(error, i18n.msg.category_create_failed));
            });
    });

    // ===== 問答 =====

    function renderItems() {
        var container = document.getElementById('qr-item-list');
        var title = document.getElementById('qr-item-title');
        var addBtn = document.getElementById('btn-add-item');

        if (searchKeyword) {
            renderSearchResults(container, title, addBtn);

            return;
        }

        var category = findCategory(selectedCategoryId);

        if (!category) {
            title.textContent = i18n.select_category;
            container.innerHTML = '<div class="text-center text-muted py-4">' +
                escapeHtml(i18n.select_category) + '</div>';
            if (addBtn) { addBtn.style.display = 'none'; }

            return;
        }

        title.textContent = category.label;
        if (addBtn) { addBtn.style.display = ''; }

        if (!category.items.length) {
            container.innerHTML = '<div class="text-center text-muted py-4">' +
                escapeHtml(i18n.no_items) + '</div>';

            return;
        }

        var html = '';
        category.items.forEach(function (item) {
            var disabled = item.status ? '' :
                '<span class="badge bg-secondary me-1">' + escapeHtml(i18n.status_disabled) + '</span>';

            html += '<div class="px-3 py-2 border-bottom js-qr-item" data-id="' + item.id + '">' +
                '<div class="d-flex align-items-start">' +
                (canEdit ? dragHandle() : '') +
                '<div class="flex-fill" style="min-width:0">' +
                '<div class="fw-bold" style="font-size:0.875rem">' +
                '<span class="badge qr-badge me-1">#' + item.id + '</span>' +
                phrasingBadge(item) +
                disabled + escapeHtml(item.label) + '</div>' +
                '<div class="text-muted mt-1" style="font-size:0.8125rem;white-space:pre-wrap">' +
                escapeHtml(item.answer) + '</div>' +
                '</div></div>';

            if (canEdit) {
                html += '<div class="d-flex flex-wrap gap-1 mt-2">' +
                    editButtons('item', item.id) +
                    '</div>';
            }

            html += '</div>';
        });

        container.innerHTML = html;

        // 句數標記不綁在 canEdit 底下：只有檢視權限的人也該看得到累積了哪些說法
        bindPhrasingBadges(container);

        if (!canEdit) { return; }

        bindAll(container, '.js-qr-edit-item', function (btn) {
            var id = parseInt(btn.dataset.id, 10);
            var found = category.items.filter(function (i) { return i.id === id; })[0];
            openItemModal(found);
        });
        bindAll(container, '.js-qr-del-item', function (btn) {
            confirmDelete(i18n.confirm_delete_item, '/admin/quick-reply/ajax-delete-item/' + btn.dataset.id);
        });
        bindSortable(container, '/admin/quick-reply/ajax-reorder-items', '.js-qr-item');
    }

    /**
     * 搜尋結果（跨類別）
     *
     * 每一筆都標上編號與所屬類別 —— 搜尋時看不到左欄的類別，
     * 不標的話不知道這題屬於哪裡。排序也不開放，那只在類別內有意義。
     *
     * @param {HTMLElement}      container
     * @param {HTMLElement}      title
     * @param {HTMLElement|null} addBtn
     */
    function renderSearchResults(container, title, addBtn) {
        var results = searchItems(searchKeyword);

        title.textContent = i18n.search_result.replace(':count', results.length);
        if (addBtn) { addBtn.style.display = 'none'; }

        if (!results.length) {
            container.innerHTML = '<div class="text-center text-muted py-4">' +
                escapeHtml(i18n.search_empty) + '</div>';

            return;
        }

        var html = '';

        results.forEach(function (row) {
            var item = row.item;
            var disabled = item.status ? '' :
                '<span class="badge bg-secondary me-1">' + escapeHtml(i18n.status_disabled) + '</span>';

            html += '<div class="px-3 py-2 border-bottom">' +
                '<div class="d-flex align-items-center gap-2 mb-1" style="font-size:0.75rem">' +
                '<span class="badge qr-badge">#' + item.id + '</span>' +
                '<span class="text-muted">' + escapeHtml(row.category.label) + '</span>' +
                '</div>' +
                '<div class="fw-bold" style="font-size:0.875rem">' +
                phrasingBadge(item) + disabled + escapeHtml(item.label) + '</div>' +
                '<div class="text-muted mt-1" style="font-size:0.8125rem;white-space:pre-wrap">' +
                escapeHtml(item.answer) + '</div>';

            if (canEdit) {
                html += '<div class="d-flex flex-wrap gap-1 mt-2">' +
                    editButtons('item', item.id) +
                    '</div>';
            }

            html += '</div>';
        });

        container.innerHTML = html;

        bindPhrasingBadges(container);

        if (!canEdit) { return; }

        bindAll(container, '.js-qr-edit-item', function (btn) {
            var found = findItem(parseInt(btn.dataset.id, 10));

            if (found) { openItemModal(found.item); }
        });
        bindAll(container, '.js-qr-del-item', function (btn) {
            confirmDelete(i18n.confirm_delete_item, '/admin/quick-reply/ajax-delete-item/' + btn.dataset.id);
        });
    }

    function openItemModal(item) {
        document.getElementById('modal-qr-item-title').textContent =
            item ? i18n.action_edit : i18n.action_add_item;
        document.getElementById('qr-item-id').value = item ? item.id : '';
        document.getElementById('qr-item-label').value = item ? item.label : '';
        document.getElementById('qr-item-answer').value = item ? item.answer : '';
        document.getElementById('qr-item-status').checked = item ? !!item.status : true;

        var select = document.getElementById('qr-item-category');
        select.innerHTML = categories.map(function (c) {
            return '<option value="' + c.id + '">' + escapeHtml(c.label) + '</option>';
        }).join('');
        select.value = item ? item.category_id : (selectedCategoryId || '');

        renderItemImages(item);

        showBsModal('modal-qr-item');
    }

    // ===== 答案的附圖（需求方 2026-12-03）=====

    /*
     * 目前開著的那一題。上傳要指名掛在哪一題，而 modal 裡拿不到。
     */
    var imageItemId = null;

    /**
     * 畫出附圖區
     *
     * ⚠⚠ **新增題目時整區藏起來**：那時還沒有 item id，圖沒地方掛。
     * 硬要支援就得先存成草稿，不值得 —— 存完再回來加圖就好。
     *
     * @param {Object|null} item
     * @returns {void}
     */
    function renderItemImages(item) {
        var block = document.getElementById('qr-item-image-block');

        imageItemId = item ? item.id : null;
        block.style.display = item ? '' : 'none';

        if (!item) { return; }

        var images = item.images || [];

        document.getElementById('qr-item-images').innerHTML = images.map(function (image) {
            return '<div class="qr-image-item" data-id="' + image.id + '">' +
                '<img src="' + escapeHtml(image.url) + '" alt="">' +
                '<button type="button" class="qr-image-del js-qr-del-image" data-id="' + image.id + '" ' +
                'title="' + escapeHtml(i18n.action_delete) + '"><i class="fas fa-times"></i></button>' +
                '</div>';
        }).join('');

        bindAll(document.getElementById('qr-item-images'), '.js-qr-del-image', function (btn) {
            deleteImage(btn.dataset.id);
        });
    }

    /**
     * 上傳一張
     *
     * ⚠ 上傳完**直接重畫清單**，不要等使用者按儲存 ——
     * 圖是獨立的紀錄，跟題目的文字欄位不同步存。
     *
     * @param {File} file
     * @returns {void}
     */
    function uploadImage(file) {
        var formData = new FormData();

        formData.append('image', file);

        fetch('/admin/quick-reply/ajax-store-image/' + imageItemId, {
            method: 'POST',
            headers: { 'X-CSRF-TOKEN': csrfToken, Accept: 'application/json' },
            body: formData
        })
            .then(function (response) {
                return response.json().then(function (body) {
                    if (!response.ok) { throw body; }

                    return body;
                });
            })
            .then(function () {
                // 重撈整份：順序與 id 都以後端為準
                loadAll(function () { reopenItem(imageItemId); });
            })
            .catch(function (body) {
                showError((body && body.message) || i18n.msg.image_upload_failed);
            });
    }

    /**
     * @param {string} imageId
     * @returns {void}
     */
    function deleteImage(imageId) {
        apiFetch('/admin/quick-reply/ajax-delete-image/' + imageId, { method: 'DELETE' })
            .then(function () {
                loadAll(function () { reopenItem(imageItemId); });
            })
            .catch(function (body) {
                showError((body && body.message) || i18n.msg.image_delete_failed);
            });
    }

    /**
     * 重撈之後把同一題的附圖區重畫（modal 不關）
     *
     * @param {number} itemId
     * @returns {void}
     */
    function reopenItem(itemId) {
        var found = findItem(itemId);

        if (found) { renderItemImages(found.item); }
    }

    /**
     * 附圖區的錯誤提示
     *
     * ⚠ 不用 `alert()`（全站規則），直接寫在那一區下面。
     *
     * @param {string} text
     * @returns {void}
     */
    function showError(text) {
        var box = document.getElementById('qr-item-images');

        box.insertAdjacentHTML('afterend',
            '<div class="text-danger mt-2 js-qr-image-error" style="font-size:0.8125rem">' +
            escapeHtml(text) + '</div>');

        setTimeout(function () {
            var current = document.querySelector('.js-qr-image-error');

            if (current) { current.remove(); }
        }, 4000);
    }

    document.getElementById('qr-item-image-add').addEventListener('click', function () {
        document.getElementById('qr-item-image-input').click();
    });

    document.getElementById('qr-item-image-input').addEventListener('change', function () {
        if (this.files && this.files[0]) { uploadImage(this.files[0]); }

        // ⚠ 清掉 value，否則連選同一個檔案兩次不會觸發 change
        this.value = '';
    });

    // ===== 客人問過的說法 =====

    /**
     * 列表上的句數標記
     *
     * 樣本沒有上限，不顯示出來就沒有人會發現哪一題已經累積到該清了。
     * 一句都沒有時不顯示 —— 大部分題目都是 0，每題掛一個空標記只是雜訊。
     *
     * @param {Object} item
     * @return {string}
     */
    function phrasingBadge(item) {
        if (!item.phrasing_count) { return ''; }

        return '<span class="badge qr-badge qr-badge--phrasing me-1 js-qr-phrasing-badge" ' +
            'data-id="' + item.id + '" role="button" title="' +
            escapeHtml(i18n.phrasing_title) + '">💬 ' + item.phrasing_count + '</span>';
    }

    /**
     * 綁定句數標記的點擊（兩種列表模式共用）
     *
     * @param {HTMLElement} container
     */
    function bindPhrasingBadges(container) {
        bindAll(container, '.js-qr-phrasing-badge', function (badge) {
            var found = findItem(parseInt(badge.dataset.id, 10));

            if (found) { openPhrasingModal(found.item); }
        });
    }

    /**
     * 打開某一題的問法樣本
     *
     * @param {Object} item
     */
    function openPhrasingModal(item) {
        var list = document.getElementById('qr-phrasing-list');

        document.getElementById('qr-phrasing-item').textContent = '#' + item.id + ' ' + item.label;
        document.getElementById('qr-phrasing-count').textContent =
            i18n.phrasing_count.replace(':count', item.phrasing_count || 0);
        list.innerHTML = '';

        showBsModal('modal-qr-phrasing');

        // 一句都沒有就不用打後端
        if (!item.phrasing_count) {
            list.innerHTML = emptyPhrasingHtml();

            return;
        }

        apiFetch('/admin/quick-reply/ajax-phrasings/' + item.id)
            .then(function (body) {
                renderPhrasings(list, body.data || []);
            })
            .catch(function (error) {
                list.innerHTML = '<div class="text-danger" style="font-size:0.8125rem">' +
                    escapeHtml(errorMessage(error, i18n.msg.phrasing_load_failed)) + '</div>';
            });
    }

    /**
     * @return {string}
     */
    function emptyPhrasingHtml() {
        return '<div class="text-muted" style="font-size:0.8125rem">' +
            escapeHtml(i18n.phrasing_empty) + '</div>';
    }

    /**
     * @param {HTMLElement} list
     * @param {Array}       rows
     */
    function renderPhrasings(list, rows) {
        if (!rows.length) {
            list.innerHTML = emptyPhrasingHtml();

            return;
        }

        var html = '';

        rows.forEach(function (row) {
            var source = i18n['phrasing_source_' + row.source] || '';

            html += '<div class="py-2 border-bottom js-qr-phrasing" data-id="' + row.id + '">' +
                '<div class="d-flex align-items-start gap-2">' +
                '<div class="flex-fill" style="min-width:0;font-size:0.8125rem;white-space:pre-wrap">' +
                escapeHtml(row.text) +
                '<span class="text-muted ms-2" style="font-size:0.75rem">' +
                escapeHtml(source) + '</span>' +
                '</div>';

            if (canEdit) {
                html += '<button type="button" class="btn btn-sm btn-link text-danger p-0 js-qr-ask-del-phrasing" ' +
                    'style="font-size:0.75rem;white-space:nowrap">' +
                    escapeHtml(i18n.action_delete) + '</button>';
            }

            html += '</div><div class="js-qr-phrasing-confirm mt-1" style="display:none">' +
                '<span class="text-danger me-2" style="font-size:0.75rem">' +
                escapeHtml(i18n.confirm_delete_phrasing) + '</span>' +
                '<button type="button" class="btn btn-sm btn-danger py-0 js-qr-do-del-phrasing" style="font-size:0.75rem">' +
                escapeHtml(i18n.action_delete) + '</button> ' +
                '<button type="button" class="btn btn-sm btn-secondary py-0 js-qr-cancel-del-phrasing" style="font-size:0.75rem">' +
                escapeHtml(i18n.action_cancel) + '</button>' +
                '</div></div>';
        });

        list.innerHTML = html;

        if (!canEdit) { return; }

        bindPhrasingDelete(list);
    }

    /**
     * 就地刪除確認
     *
     * 不用確認 Modal —— 這裡已經在 Modal 裡面了，再開一層會疊兩個 backdrop，
     * 捲動會被鎖在錯的那一層。
     *
     * @param {HTMLElement} list
     */
    function bindPhrasingDelete(list) {
        bindAll(list, '.js-qr-ask-del-phrasing', function (btn) {
            togglePhrasingConfirm(btn, true);
        });

        bindAll(list, '.js-qr-cancel-del-phrasing', function (btn) {
            togglePhrasingConfirm(btn, false);
        });

        bindAll(list, '.js-qr-do-del-phrasing', function (btn) {
            var row = btn.closest('.js-qr-phrasing');

            apiFetch('/admin/quick-reply/ajax-delete-phrasing/' + row.dataset.id, { method: 'DELETE' })
                .then(function (body) {
                    row.parentNode.removeChild(row);

                    if (!list.querySelector('.js-qr-phrasing')) {
                        list.innerHTML = emptyPhrasingHtml();
                    }

                    refreshPhrasingCount(list);
                    // 列表上的句數也要跟著變，否則關掉視窗還是舊數字
                    loadAll();
                    showMsg(body.message);
                })
                .catch(function (error) {
                    showMsg(errorMessage(error, i18n.msg.phrasing_delete_failed));
                });
        });
    }

    /**
     * @param {HTMLElement} btn
     * @param {boolean}     show
     */
    function togglePhrasingConfirm(btn, show) {
        var row = btn.closest('.js-qr-phrasing');

        row.querySelector('.js-qr-phrasing-confirm').style.display = show ? '' : 'none';
        row.querySelector('.js-qr-ask-del-phrasing').style.display = show ? 'none' : '';
    }

    /**
     * @param {HTMLElement} list
     */
    function refreshPhrasingCount(list) {
        document.getElementById('qr-phrasing-count').textContent =
            i18n.phrasing_count.replace(':count', list.querySelectorAll('.js-qr-phrasing').length);
    }

    document.getElementById('form-qr-item').addEventListener('submit', function (e) {
        e.preventDefault();

        var id = document.getElementById('qr-item-id').value;
        var payload = {
            category_id: parseInt(document.getElementById('qr-item-category').value, 10),
            label: document.getElementById('qr-item-label').value.trim(),
            answer: document.getElementById('qr-item-answer').value.trim(),
            status: document.getElementById('qr-item-status').checked ? 1 : 0,
        };

        var url = id ? '/admin/quick-reply/ajax-update-item/' + id : '/admin/quick-reply/ajax-store-item';
        apiFetch(url, { method: id ? 'PUT' : 'POST', body: JSON.stringify(payload) })
            .then(function (body) {
                hideBsModal(document.getElementById('modal-qr-item'));
                selectedCategoryId = payload.category_id;
                loadAll();
                showMsg(body.message);
            })
            .catch(function (error) {
                showMsg(errorMessage(error, i18n.msg.item_create_failed));
            });
    });

    // ===== 排序 =====

    /**
     * 手機版兩欄會上下堆疊，問答區在類別清單「下方」——
     * 點了類別但畫面沒動，看起來像沒反應，所以要自動捲過去。
     * 桌機是左右並排，捲動反而多餘。
     */
    function scrollToItemsOnMobile() {
        // 對齊 Bootstrap 的 md 斷點（col-md-4 / col-md-8 在此以下才堆疊）
        if (window.innerWidth >= 768) { return; }

        var target = document.getElementById('qr-item-title');
        if (!target) { return; }

        target.scrollIntoView({ behavior: 'smooth', block: 'start' });
    }

    /**
     * 拖曳把手
     *
     * 只有把手能拖（Sortable 的 handle），否則點編輯／刪除鈕時會誤觸拖曳。
     *
     * @returns {string}
     */
    function dragHandle() {
        return '<span class="qr-drag-handle text-muted me-2" title="' + escapeHtml(i18n.action_drag_sort) + '">' +
            '<i class="fas fa-grip-vertical"></i></span>';
    }

    /**
     * 編輯 / 刪除按鈕（皆帶文字說明）
     *
     * @param {string} type category / item
     * @param {number} id
     * @returns {string}
     */
    function editButtons(type, id) {
        // 刪除鈕沿用 task-board 的做法：外框用 outline-secondary（與其他鈕一致），
        // 靠 text-danger 表達危險語意。btn-outline-danger 在本專案會顯示異常。
        return '<button class="btn btn-sm btn-outline-secondary js-qr-edit-' + type + '" data-id="' + id + '">' +
            '<i class="fas fa-pen me-1"></i>' + escapeHtml(i18n.action_edit) + '</button>' +
            '<button class="btn btn-sm btn-outline-secondary js-qr-del-' + type + '" data-id="' + id + '">' +
            '<i class="fas fa-trash text-danger me-1"></i>' +
            '<span class="text-danger">' + escapeHtml(i18n.action_delete) + '</span></button>';
    }

    // 每個容器目前的 Sortable 實例，重綁前要先銷毀
    var sortableInstances = {};

    /**
     * 綁定拖曳排序
     *
     * 拖完直接把整份順序送回後端重寫 sort，不必逐筆交換。
     * 沒有編輯權限或 SortableJS 載入失敗（例如 CDN 被擋）就靜默跳過，
     * 清單仍可正常瀏覽，只是不能排序。
     *
     * @param {HTMLElement} container
     * @param {string}      url      重排端點
     * @param {string}      itemSelector 可拖曳項目的 class
     */
    function bindSortable(container, url, itemSelector) {
        if (!canEdit || typeof Sortable === 'undefined') { return; }

        // 每次重新渲染都會呼叫這裡。不先銷毀的話同一個容器上會疊出多個實例，
        // 它們互相搶同一批 touch 事件 —— 手機上拖過一次之後就再也拖不動
        if (sortableInstances[container.id]) {
            sortableInstances[container.id].destroy();
        }

        sortableInstances[container.id] = Sortable.create(container, {
            draggable: itemSelector,
            animation: 150,
            ghostClass: 'qr-drag-ghost',
            // 不限定只能抓把手：手機上那個圖示太小很難按中，
            // 整列都可拖、把手只當「這列可拖曳」的視覺提示
            // filter 讓編輯／刪除鈕不會觸發拖曳，preventOnFilter=false 才不會吃掉點擊
            filter: 'button',
            preventOnFilter: false,
            // 強制使用 SortableJS 自己的拖曳實作，不走原生 HTML5 drag and drop。
            // 原生 DnD 在各 OS／瀏覽器行為差異很大（Windows 上常整個失效）
            forceFallback: true,
            fallbackClass: 'qr-drag-fallback',
            fallbackTolerance: 3,
            // 手機防誤觸（與任務看板同一組設定）：長按才進入拖曳，
            // 中途手指移動超過 5px 就取消改判為捲動。
            // 延遲只給觸控裝置 —— 部分 Windows 環境會回報具備觸控能力，
            // 靠 delayOnTouchOnly 判斷會讓滑鼠拖曳被當成觸控而完全拖不動
            delay: isCoarsePointer() ? 500 : 0,
            delayOnTouchOnly: true,
            touchStartThreshold: 5,
            onEnd: function () {
                var ids = [];
                container.querySelectorAll(itemSelector).forEach(function (el) {
                    ids.push(parseInt(el.dataset.id, 10));
                });

                apiFetch(url, { method: 'POST', body: JSON.stringify({ ids: ids }) })
                    // 重新載入讓畫面與 DB 的順序一致，避免後端有筆資料被別人刪掉時兩邊對不上
                    .then(function () { loadAll(); })
                    .catch(function (error) {
                        showMsg(errorMessage(error, i18n.msg.sort_failed));
                        loadAll();
                    });
            },
        });
    }

    // ===== 刪除確認 =====

    function confirmDelete(text, url) {
        pendingDelete = url;
        document.getElementById('modal-qr-confirm-text').textContent = text;
        showBsModal('modal-qr-confirm');
    }

    document.getElementById('btn-qr-confirm-ok').addEventListener('click', function () {
        if (!pendingDelete) { return; }

        var url = pendingDelete;
        pendingDelete = null;
        hideBsModal(document.getElementById('modal-qr-confirm'));

        apiFetch(url, { method: 'DELETE' })
            .then(function (body) {
                loadAll();
                showMsg(body.message);
            })
            .catch(function (error) {
                showMsg(errorMessage(error, i18n.msg.category_delete_failed));
            });
    });

    // ===== 共用綁定 =====

    /**
     * @param {Element}  container
     * @param {string}   selector
     * @param {Function} handler 收到 (元素, 事件)
     */
    function bindAll(container, selector, handler) {
        container.querySelectorAll(selector).forEach(function (el) {
            el.addEventListener('click', function (event) { handler(el, event); });
        });
    }

    // ===== 啟動 =====

    var addCategoryBtn = document.getElementById('btn-add-category');
    if (addCategoryBtn) {
        addCategoryBtn.addEventListener('click', function () { openCategoryModal(null); });
    }

    var addItemBtn = document.getElementById('btn-add-item');
    if (addItemBtn) {
        addItemBtn.addEventListener('click', function () { openItemModal(null); });
    }

    var searchInput = document.getElementById('qr-search');
    if (searchInput) {
        searchInput.addEventListener('input', function () {
            searchKeyword = searchInput.value.trim();
            renderItems();
        });
    }

    var searchClear = document.getElementById('qr-search-clear');
    if (searchClear) {
        searchClear.addEventListener('click', function () {
            searchInput.value = '';
            searchKeyword = '';
            searchInput.focus();
            renderItems();
        });
    }

    loadAll();
})();
