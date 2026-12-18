/**
 * 內勤管理 — 消耗品分頁
 *
 * 領用（進）與使用（出）的流水，以及每人每品項的剩餘。
 *
 * **品項沒有清單表**，登記時直接打名稱 —— 已經用過的名稱會變成輸入建議
 * （datalist），但不限制只能選那些。
 *
 * 可見範圍由後端決定：沒有 `staff_manage.consumable_view_all` 的人，
 * 不管前端怎麼送，拿到的都只有自己的 —— 這裡的「不顯示人員篩選」
 * 只是不要給他一個按了沒用的東西，不是安全機制。
 *
 * Modal 一律用 JS 建（比照 telegram-chat 的做法），blade 不放版面。
 */
(function () {
    var root = document.getElementById('tab-consumable');

    if (!root) { return; }

    var I18N = JSON.parse(root.dataset.i18n || '{}');
    var dialogs = JSON.parse(document.getElementById('sm-config').dataset.dialogs);
    var MSG = I18N.msg || {};
    var ME = parseInt(root.dataset.me, 10) || 0;
    var CAN_EDIT = root.dataset.canEdit === '1';
    var CAN_LOG = root.dataset.canLog === '1';

    var TYPE_ISSUE = 1;
    var TYPE_USE = 2;

    var csrfToken = document.querySelector('meta[name="csrf-token"]').getAttribute('content');

    var bodyEl = document.getElementById('consumable-body');
    var state = {
        prefetching: false,
        loaded: false,
        balances: [],
        itemNames: [],   // 已經用過的品項名稱，當輸入建議
        users: [],       // 可以登記給誰（後端給，不是從 balances 推導）
        canViewAll: false,
        filterUser: '',
        filterItem: '',
        /*
         * 展開中的那一組，存 { userId, itemName } 而不是索引 ——
         * 篩選一改索引就跟著變，但「展開的是誰的哪個品項」不該變。
         */
        expanded: null,
        visible: [],     // 這次畫出來的列，給 data-idx 對照用
        /*
         * 流水明細的快取，key 見 detailKey()。
         *
         * 總覽載完後會在背景把流水一次撈回來填進這裡，所以展開一列通常
         * 不必等網路 —— 以前每次展開都打一次 API，收合再展開又打一次，
         * 明細只有幾筆也要轉一下圈。
         *
         * 任何寫入後 load() 會整個清掉重撈，不會拿到舊資料。
         */
        details: {},
    };

    // ---------------------------------------------------------------
    //  載入
    // ---------------------------------------------------------------

    // 名冊只取餘額，首次開啟消耗品分頁才預取流水。
    var overview;
    var roster = document.getElementById('staff-card-list');

    function getOverview() {
        if (!overview) {
            overview = apiGet('/admin/staff-manage/ajax-consumable-overview').catch(function (error) {
                overview = null;
                throw error;
            });
        }

        return overview;
    }

    function renderBalances(body) {
        if (!roster) { return; }

        var labels = JSON.parse(document.getElementById('sm-config').dataset.directory);
        var groups = {};
        (body.balances || []).forEach(function (item) {
            var id = Number(item.user_id);
            if (!groups[id]) { groups[id] = []; }
            groups[id].push(item);
        });
        roster.querySelectorAll('[data-supplies]').forEach(function (cell) {
            var id = Number(cell.dataset.supplies);
            if (!body.can_view_all && id !== ME) {
                cell.innerHTML = '<small>' + esc(labels.restricted) + '</small>';
                return;
            }

            cell.innerHTML = (groups[id] || []).map(function (item) {
                return '<div><span>' + esc(item.item_name) + '</span><b class="' +
                    balanceClass(item.balance) + '">' + esc(item.balance) + '</b></div>';
            }).join('') || '<small>' + esc(labels.none) + '</small>';
        });
    }

    function balanceError() {
        if (!roster) { return; }

        roster.querySelectorAll('[data-supplies]').forEach(function (cell) {
            cell.textContent = MSG.action_failed;
        });
    }

    function load(refresh) {
        if (refresh) {
            overview = null;
            state.loaded = false;
        }

        setBody('<div class="text-center text-muted py-4"><i class="fas fa-spinner fa-spin"></i></div>');

        // 重撈總覽代表資料變了，舊的明細快取一律作廢
        state.details = {};

        getOverview()
            .then(function (body) {
                renderBalances(body);
                state.balances = body.balances || [];
                state.itemNames = body.item_names || [];
                state.users = body.users || [];
                state.canViewAll = !!body.can_view_all;
                state.loaded = true;
                state.prefetching = true;
                renderToolbar();
                render();
                /*
                 * 總覽畫完才預取流水，而且不 return 這個 promise ——
                 * 它只是把明細先準備好，不該讓進頁的人多等。
                 */
                prefetchDetails();
            })
            .catch(function () {
                balanceError();
                setBody('<div class="text-center text-danger py-4">' + esc(MSG.action_failed) + '</div>');
            });
    }

    /**
     * 背景把流水一次撈回來，分組填進 state.details
     *
     * 不帶任何條件 —— 後端會依權限決定給全部還是只給自己（`scopedUserId`），
     * 總覽本來也是全量給前端、篩選在前端做，這裡同一個模式。
     *
     * 失敗了不報錯也不影響畫面：展開時 loadDetail() 會自己去打單筆，
     * 退回成原本的行為而已。
     */
    function prefetchDetails() {
        var cache = state.details;
        apiGet('/admin/staff-manage/ajax-consumable-records')
            .then(function (body) {
                if (cache !== state.details) { return; }
                state.prefetching = false;
                var records = (body && body.data) || [];

                // 後端已按日期與 id 倒序，分組時保持原順序就是對的順序
                records.forEach(function (r) {
                    var key = detailKey(r.user_id, r.item_name);

                    if (!state.details[key]) { state.details[key] = []; }

                    state.details[key].push(r);
                });

                /*
                 * 空的那幾組也要記起來，不然「這個品項沒有流水」會被當成
                 * 「還沒載入」，每次展開都白打一次 API。
                 */
                state.balances.forEach(function (b) {
                    var key = detailKey(b.user_id, b.item_name);

                    if (!state.details[key]) { state.details[key] = []; }
                });

                // 預取回來之前就展開的那列還在轉圈，補畫上去
                state.visible.forEach(function (b, idx) {
                    if (isExpanded(b)) { loadDetail(idx); }
                });
            })
            .catch(function () {
                if (cache !== state.details) { return; }
                state.prefetching = false;
                var idx = state.visible.findIndex(isExpanded);
                if (idx >= 0) { loadDetail(idx); }
            });
    }

    /**
     * 明細快取的 key
     *
     * 品項名稱是使用者自己打的字串，分隔符用 `\u0000`（NUL）—— 它不可能
     * 出現在使用者打的名稱裡，所以兩段永遠切得開。
     *
     * @param {number} userId
     * @param {string} itemName
     * @returns {string}
     */
    function detailKey(userId, itemName) {
        return String(userId) + '\u0000' + itemName;
    }

    /**
     * 工具列：篩選 + 登記按鈕
     *
     * 人員篩選只在看得到所有人時才出現 —— 只看得到自己的人，那個下拉
     * 永遠只有一個選項。
     */
    function renderToolbar() {
        var html = '';

        if (state.canViewAll) {
            html += '<select class="form-select form-select-sm" id="consumable-filter-user">' +
                '<option value="">' + esc(I18N.consumable_all_users) + '</option>' +
                state.users.map(function (u) {
                    return '<option value="' + u.id + '">' + esc(u.nickname) + '</option>';
                }).join('') +
                '</select>';
        }

        html += '<select class="form-select form-select-sm" id="consumable-filter-item">' +
            '<option value="">' + esc(I18N.consumable_all_items) + '</option>' +
            state.itemNames.map(function (name) {
                return '<option value="' + esc(name) + '">' + esc(name) + '</option>';
            }).join('') +
            '</select>';

        if (CAN_LOG) {
            html += '<button class="btn btn-sm btn-primary" id="consumable-btn-add">' +
                '<i class="fas fa-plus me-1"></i>' + esc(I18N.consumable_action_log) + '</button>';
        }

        document.getElementById('consumable-toolbar').innerHTML = html;
        var item = document.getElementById('consumable-filter-item');
        var user = document.getElementById('consumable-filter-user');
        if (state.itemNames.indexOf(state.filterItem) === -1) { state.filterItem = ''; }
        if (!state.canViewAll || !state.users.some(function (u) { return String(u.id) === state.filterUser; })) {
            state.filterUser = '';
        }
        setValue('consumable-filter-user', state.filterUser);
        setValue('consumable-filter-item', state.filterItem);
        item.setAttribute('aria-label', I18N.consumable_item);
        if (user) { user.setAttribute('aria-label', I18N.consumable_user); }
        bindToolbar();
    }

    // ---------------------------------------------------------------
    //  總覽
    // ---------------------------------------------------------------

    function render() {
        state.visible = state.balances.filter(function (b) {
            if (state.filterUser && String(b.user_id) !== state.filterUser) { return false; }
            if (state.filterItem && b.item_name !== state.filterItem) { return false; }

            return true;
        });

        if (!state.visible.length) {
            state.expanded = null;
            setBody('<div class="text-center text-muted py-4">' + esc(I18N.consumable_empty) + '</div>');

            return;
        }

        // 同一個人的品項收在一起，人名只出現一次
        var order = [];
        var grouped = {};

        state.visible.forEach(function (b, idx) {
            if (!grouped[b.user_id]) {
                grouped[b.user_id] = { name: b.user_name, rows: [] };
                order.push(b.user_id);
            }

            grouped[b.user_id].rows.push({ data: b, idx: idx });
        });

        var selected = state.visible.findIndex(isExpanded);
        if (selected < 0 && !isNarrow()) { selected = 0; }
        state.expanded = selected < 0 ? null : selection(state.visible[selected]);

        var groups = order.map(function (userId) {
            var group = grouped[userId];
            var items = group.rows.map(function (row) {
                var b = row.data;
                return '<button type="button" class="supply-choice js-consumable-row" data-idx="' + row.idx +
                    '" aria-expanded="' + (selected === row.idx) + '">' +
                    '<span>' + esc(b.item_name) + '</span><b class="' + balanceClass(b.balance) + '">' +
                    esc(b.balance) + '</b><i class="fas fa-chevron-right"></i></button>';
            }).join('');

            return '<section class="supply-group"><h3><i class="far fa-user"></i>' +
                esc(group.name || I18N.consumable_deleted_user) + '<small>' + esc(I18N.consumable_balance) +
                '</small></h3>' + items + '</section>';
        }).join('');

        setBody('<div class="supply-layout"><div class="supply-index">' + groups + '</div></div>');
        bindRows();
        if (selected >= 0) { showSelection(selected); }
    }

    /** @param {Object} row 人員和品項的餘額資料 */
    function selection(row) {
        return { userId: row.user_id, itemName: row.item_name };
    }

    function isNarrow() {
        return root.clientWidth <= 710;
    }

    // 同一份明細，桌機置於右欄，手機移至所選品項下方。
    function positionPanel() {
        var panel = bodyEl.querySelector('.supply-panel');
        var button = bodyEl.querySelector('.supply-choice[aria-expanded="true"]');
        if (!panel || !button) { return; }
        if (isNarrow()) {
            if (panel.previousElementSibling !== button) { button.after(panel); }
            return;
        }

        var layout = bodyEl.querySelector('.supply-layout');
        if (panel.parentElement !== layout) { layout.appendChild(panel); }
    }

    if (window.ResizeObserver) {
        new ResizeObserver(function () {
            if (!root.clientWidth || !state.visible.length) { return; }
            if (!isNarrow() && !state.expanded) {
                showSelection(0);
                return;
            }
            positionPanel();
        }).observe(root);
    } else {
        window.addEventListener('resize', positionPanel);
    }

    function showSelection(idx) {
        var b = state.visible[idx];
        var layout = bodyEl.querySelector('.supply-layout');
        if (!layout || !b) { return; }
        state.expanded = selection(b);
        bodyEl.querySelectorAll('.supply-choice').forEach(function (btn) {
            btn.setAttribute('aria-expanded', String(Number(btn.dataset.idx) === idx));
        });

        var panel = bodyEl.querySelector('.supply-panel') || document.createElement('section');
        panel.className = 'supply-panel';
        var ratio = b.issued > 0 ? Math.min(100, Math.max(0, b.balance / b.issued * 100)) : 0;
        panel.innerHTML = '<div class="supply-overview"><div class="supply-description">' +
            '<small><i class="far fa-user me-1"></i>' + esc(b.user_name || I18N.consumable_deleted_user) + '</small>' +
            '<h3>' + esc(b.item_name) + '</h3><div class="supply-totals">' +
            '<span>' + esc(I18N.consumable_issued) + '<b>' + esc(b.issued) + '</b></span>' +
            '<span>' + esc(I18N.consumable_used) + '<b>' + esc(b.used) + '</b></span></div></div>' +
            '<div class="supply-meter ' + balanceClass(b.balance) + '">' +
            '<svg viewBox="0 0 100 100" aria-hidden="true"><circle cx="50" cy="50" r="46"/>' +
            '<circle cx="50" cy="50" r="46" pathLength="100" stroke-dasharray="' + ratio + ' 100"/></svg>' +
            '<strong>' + esc(b.balance) + '</strong><span>' + esc(I18N.consumable_balance) + '</span></div></div>' +
            '<h4>' + esc(bodyEl.dataset.activity) + '</h4><div class="js-consumable-detail" data-idx="' + idx + '"></div>';
        panel.querySelector('.supply-meter').classList.toggle('large-number', String(b.balance).length > 4);
        if (!panel.parentElement) { layout.appendChild(panel); }
        positionPanel();
        loadDetail(idx);
    }

    function isExpanded(row) {
        return !!state.expanded
            && state.expanded.userId === row.user_id
            && state.expanded.itemName === row.item_name;
    }

    /**
     * 剩餘的顏色：0 要警告、負數是不該發生的狀態
     *
     * 負數理論上進不來（登記與刪除都擋了），真的出現就是有 bug，
     * 標紅讓人看得見而不是默默算下去。
     */
    function balanceClass(balance) {
        if (balance < 0) { return 'text-danger'; }

        return Number(balance) === 0 ? 'is-empty' : 'has-stock';
    }

    // ---------------------------------------------------------------
    //  流水明細
    // ---------------------------------------------------------------

    function loadDetail(idx) {
        var row = state.visible[idx];
        var box = document.querySelector('.js-consumable-detail[data-idx="' + idx + '"]');

        if (!row || !box) { return; }

        var key = detailKey(row.user_id, row.item_name);
        var cached = state.details[key];

        /*
         * 預取已經拿到這一組了 —— 直接畫完收工，不要先閃一下轉圈。
         *
         * 空陣列也算載過（代表這個品項沒有流水），所以這裡只能判
         * 有沒有這個 key，不能判長度。
         */
        if (cached) {
            paintDetail(box, cached);

            return;
        }

        box.innerHTML = '<div class="text-muted py-2">' +
            '<i class="fas fa-spinner fa-spin me-1"></i></div>';

        if (state.prefetching) { return; }
        var cache = state.details;
        apiGet('/admin/staff-manage/ajax-consumable-records?user_id=' + encodeURIComponent(row.user_id) +
            '&item_name=' + encodeURIComponent(row.item_name))
            .then(function (body) {
                var records = (body && body.data) || [];

                if (cache !== state.details) { return; }
                state.details[key] = records;
                paintDetail(box, records);
            })
            .catch(function () {
                box.innerHTML = '<div class="text-danger py-2">' +
                    esc(MSG.action_failed) + '</div>';
            });
    }

    /**
     * 把一組流水畫進展開區
     *
     * @param {HTMLElement} box     `.js-consumable-detail`
     * @param {Array}       records 這一組的流水，由新到舊
     */
    function paintDetail(box, records) {
        box.innerHTML = buildDetail(records);

        /*
         * 把這批紀錄掛在 DOM 節點上，編輯時直接拿得到整筆 ——
         * 不然按編輯只有一個 id，還要再打一次 API 才知道原本的值。
         */
        box.__records = {};
        records.forEach(function (r) { box.__records[r.id] = r; });

        bindDetail(box);
    }

    function buildDetail(records) {
        if (!records.length) {
            return '<div class="text-muted py-2">' +
                esc(I18N.consumable_no_records) + '</div>';
        }

        return records.map(function (r) {
            var canTouch = CAN_LOG && (r.user_id === ME || CAN_EDIT);
            var actions = canTouch ?
                '<div class="supply-actions"><button class="personnel-link js-consumable-edit" data-id="' + r.id +
                '" aria-label="' + esc(I18N.action_edit) + '"><i class="fas fa-pen"></i></button>' +
                '<button class="personnel-link js-consumable-del" data-id="' + r.id +
                '" aria-label="' + esc(bodyEl.dataset.delete) + '"><i class="far fa-trash-alt"></i></button></div>' : '';

            return '<div class="supply-event"><time>' + esc(r.happened_at) + '</time>' +
                '<span class="supply-delta ' + (r.is_issue ? 'is-issue' : '') + '">' +
                esc(r.is_issue ? I18N.consumable_type_issue : I18N.consumable_type_use) +
                '<b>' + (r.is_issue ? '+' : '−') + esc(r.quantity) + '</b></span>' +
                '<div class="supply-note">' + esc(r.note) + '<small>' + esc(r.created_by) + ' ' +
                esc(I18N.consumable_recorded_by) + '</small></div>' + actions + '</div>';
        }).join('');
    }

    // ---------------------------------------------------------------
    //  登記 / 編輯
    // ---------------------------------------------------------------

    function openRecordModal(record) {
        var userOptions = CAN_EDIT
            ? state.users.map(function (u) {
                return '<option value="' + u.id + '">' + esc(u.nickname) + '</option>';
            }).join('')
            : '';

        var html =
            '<div class="mb-3">' +
            '<label class="form-label" for="consumable-f-user">' + esc(I18N.consumable_user) + '</label>' +
            (CAN_EDIT
                ? '<select class="form-select" id="consumable-f-user">' + userOptions + '</select>'
                : '<input id="consumable-f-user" class="form-control" value="' + esc(myName()) + '" disabled>') +
            '</div>' +

            /*
             * 品項直接輸入。list 掛既有名稱當建議，但輸入框本身不限制 ——
             * 打新的就是新的品項。
             */
            '<div class="mb-3">' +
            '<label class="form-label" for="consumable-f-item">' + esc(I18N.consumable_item) + '</label>' +
            '<input class="form-control" id="consumable-f-item" list="consumable-item-options" maxlength="50" autocomplete="off">' +
            '<datalist id="consumable-item-options">' +
            state.itemNames.map(function (name) {
                return '<option value="' + esc(name) + '"></option>';
            }).join('') +
            '</datalist></div>' +

            '<div class="row g-2 mb-3">' +
            '<div class="col-6"><label class="form-label" for="consumable-f-type">' + esc(I18N.consumable_type) + '</label>' +
            '<select class="form-select" id="consumable-f-type">' +
            '<option value="' + TYPE_ISSUE + '">' + esc(I18N.consumable_type_issue) + '</option>' +
            '<option value="' + TYPE_USE + '">' + esc(I18N.consumable_type_use) + '</option>' +
            '</select></div>' +
            '<div class="col-6"><label class="form-label" for="consumable-f-qty">' + esc(I18N.consumable_quantity) + '</label>' +
            '<input type="number" min="1" class="form-control" id="consumable-f-qty" value="1"></div>' +
            '</div>' +

            '<div class="mb-3"><label class="form-label" for="consumable-f-date">' + esc(I18N.consumable_date) + '</label>' +
            '<input type="date" class="form-control" id="consumable-f-date"></div>' +

            '<div class="mb-3"><label class="form-label" for="consumable-f-note">' + esc(I18N.consumable_note) + '</label>' +
            '<input type="text" class="form-control" id="consumable-f-note" maxlength="255"></div>' +

            '<div id="consumable-form-msg"></div>';

        showModal(record ? dialogs.edit : dialogs.record, html, function () {
            submitRecord(record);
        });

        // 預設今天；編輯時帶入原值
        document.getElementById('consumable-f-date').value = record ? record.happened_at : today();

        if (record) {
            setValue('consumable-f-user', record.user_id);
            setValue('consumable-f-item', record.item_name);
            setValue('consumable-f-type', record.type);
            setValue('consumable-f-qty', record.quantity);
            setValue('consumable-f-note', record.note || '');
        } else {
            if (CAN_EDIT) { setValue('consumable-f-user', ME); }

            // 從展開中的那一組進來時，品項先帶好 —— 多半就是要登記它
            if (state.expanded) { setValue('consumable-f-item', state.expanded.itemName); }
        }
    }

    function submitRecord(record) {
        var payload = {
            user_id: CAN_EDIT ? getValue('consumable-f-user') : ME,
            item_name: getValue('consumable-f-item'),
            type: getValue('consumable-f-type'),
            quantity: getValue('consumable-f-qty'),
            happened_at: getValue('consumable-f-date'),
            note: getValue('consumable-f-note'),
        };

        var url = record
            ? '/admin/staff-manage/ajax-consumable-update/' + record.id
            : '/admin/staff-manage/ajax-consumable-store';

        apiSend(url, record ? 'PUT' : 'POST', payload)
            .then(function (body) {
                hideModal();
                toast(body.message || MSG.consumable_saved);
                load(true);
            })
            .catch(function (body) {
                formError(pickError(body));
            });
    }

    function deleteRecord(id) {
        confirmModal(I18N.consumable_delete_confirm, function () {
            apiSend('/admin/staff-manage/ajax-consumable-delete/' + id, 'DELETE', {})
                .then(function (body) {
                    hideModal();
                    toast(body.message || MSG.consumable_deleted);
                    load(true);
                })
                .catch(function (body) {
                    // 刪不掉的理由（會讓餘額變負）要留在畫面上給人看
                    formError(pickError(body));
                });
        });
    }

    // ---------------------------------------------------------------
    //  事件綁定
    // ---------------------------------------------------------------

    function bindToolbar() {
        var user = document.getElementById('consumable-filter-user');
        var item = document.getElementById('consumable-filter-item');
        var add = document.getElementById('consumable-btn-add');

        if (user) {
            user.addEventListener('change', function () {
                state.filterUser = user.value;
                state.expanded = null;
                render();
            });
        }

        if (item) {
            item.addEventListener('change', function () {
                state.filterItem = item.value;
                state.expanded = null;
                render();
            });
        }

        if (add) { add.addEventListener('click', function () { openRecordModal(null); }); }
    }

    function bindRows() {
        bodyEl.querySelectorAll('.js-consumable-row').forEach(function (button) {
            button.addEventListener('click', function () {
                var idx = Number(button.dataset.idx);
                if (isNarrow() && isExpanded(state.visible[idx])) {
                    state.expanded = null;
                    button.setAttribute('aria-expanded', 'false');
                    bodyEl.querySelector('.supply-panel').remove();
                    return;
                }
                showSelection(idx);
                var target = isNarrow() ? button : bodyEl.querySelector('.supply-panel');
                if (target.getBoundingClientRect().top < 70 || target.getBoundingClientRect().top > window.innerHeight - 160) {
                    target.scrollIntoView({ block: 'start' });
                }
            });
        });
    }

    function bindDetail(box) {
        box.querySelectorAll('.js-consumable-edit').forEach(function (btn) {
            btn.addEventListener('click', function (e) {
                e.stopPropagation();
                openRecordModal(box.__records ? box.__records[btn.dataset.id] : null);
            });
        });

        box.querySelectorAll('.js-consumable-del').forEach(function (btn) {
            btn.addEventListener('click', function (e) {
                e.stopPropagation();
                deleteRecord(btn.dataset.id);
            });
        });
    }

    // ---------------------------------------------------------------
    //  小工具
    // ---------------------------------------------------------------

    /**
     * 自己的名字（沒有管理權限時，登記視窗的人員欄顯示它）
     *
     * 從 state.users 取而不是 balances —— 後者只有「已經有紀錄的人」，
     * 第一次登記時那裡還是空的。
     */
    function myName() {
        var mine = state.users.filter(function (u) { return u.id === ME; })[0];

        return mine ? mine.nickname : '';
    }

    function setBody(html) {
        document.getElementById('consumable-body').innerHTML = html;
    }

    function esc(text) {
        var div = document.createElement('div');
        div.textContent = text === undefined || text === null ? '' : text;

        return div.innerHTML.replace(/"/g, '&quot;');
    }

    function today() {
        var d = new Date();
        var m = String(d.getMonth() + 1).padStart(2, '0');
        var day = String(d.getDate()).padStart(2, '0');

        return d.getFullYear() + '-' + m + '-' + day;
    }

    function getValue(id) {
        var el = document.getElementById(id);

        return el ? el.value : '';
    }

    function setValue(id, value) {
        var el = document.getElementById(id);

        if (el) { el.value = value; }
    }

    function formError(message) {
        var box = document.getElementById('consumable-form-msg');

        if (!box) { return; }

        box.innerHTML = message
            ? '<div class="alert alert-danger py-2 mb-0">' + esc(message) + '</div>'
            : '';
    }

    function pickError(body) {
        if (body && body.message) { return body.message; }
        if (body && body.errors) {
            var first = Object.keys(body.errors)[0];

            return body.errors[first][0];
        }

        return MSG.action_failed;
    }

    // ---------------------------------------------------------------
    //  API
    // ---------------------------------------------------------------

    function apiGet(url) {
        return fetch(url, { headers: { Accept: 'application/json' } }).then(handle);
    }

    function apiSend(url, method, payload) {
        return fetch(url, {
            method: method,
            headers: {
                'Content-Type': 'application/json',
                Accept: 'application/json',
                'X-CSRF-TOKEN': csrfToken,
            },
            body: JSON.stringify(payload),
        }).then(handle);
    }

    function handle(res) {
        return res.json().then(function (body) {
            if (!res.ok) { return Promise.reject(body); }

            return body;
        });
    }

    // ---------------------------------------------------------------
    //  Modal（一律用 modal，不用 alert / confirm）
    // ---------------------------------------------------------------

    function ensureModal() {
        var el = document.getElementById('modal-consumable');

        if (el) { return el; }

        el = document.createElement('div');
        el.className = 'modal fade library-modal staff-modal';
        el.setAttribute('aria-labelledby', 'consumable-dialog-title');
        el.id = 'modal-consumable';
        el.tabIndex = -1;
        el.innerHTML =
            '<div class="modal-dialog">' +
            '<div class="modal-content">' +
            '<div class="modal-header"><i class="dialog-symbol" aria-hidden="true"></i><h5 class="modal-title" id="consumable-dialog-title"></h5>' +
            '<button type="button" class="btn-close" aria-label="' + esc(dialogs.close) + '" data-bs-dismiss="modal"></button></div>' +
            '<div class="modal-body"></div>' +
            '<div class="modal-footer"></div>' +
            '</div></div>';
        document.body.appendChild(el);

        return el;
    }

    function showModal(title, html, onConfirm, deleting) {
        var el = ensureModal();

        el.classList.toggle('is-record', !!onConfirm && !deleting);
        el.querySelector('.dialog-symbol').className = 'dialog-symbol fas ' +
            (deleting ? 'fa-trash-alt' : (onConfirm ? 'fa-boxes' : 'fa-info-circle'));
        el.querySelector('.modal-title').textContent = title || dialogs.message;
        el.querySelector('.modal-body').innerHTML = html;

        var footer = el.querySelector('.modal-footer');
        footer.innerHTML = onConfirm
            ? '<button type="button" class="btn btn-secondary" data-bs-dismiss="modal">' +
              esc(I18N.action_cancel || 'Cancel') + '</button>' +
              '<button type="button" class="btn ' + (deleting ? 'btn-danger' : 'btn-primary') + '" id="consumable-modal-ok">' +
              esc(deleting ? dialogs.delete : I18N.action_save) + '</button>'
            : '<button type="button" class="btn btn-secondary" data-bs-dismiss="modal">' +
              esc(dialogs.close) + '</button>';

        if (onConfirm) {
            footer.querySelector('#consumable-modal-ok').addEventListener('click', onConfirm);
        }

        new bootstrap.Modal(el).show();
    }

    function hideModal() {
        var el = document.getElementById('modal-consumable');

        if (!el) { return; }

        var instance = bootstrap.Modal.getInstance(el);

        if (instance) { instance.hide(); }
    }

    function confirmModal(text, onYes) {
        showModal(dialogs.confirm, '<p class="mb-0">' + esc(text) + '</p><div id="consumable-form-msg" class="mt-2"></div>', onYes, true);
    }

    function toast(message) {
        if (window.showMessage) {
            window.showMessage(message);

            return;
        }

        // 這頁原本的訊息 modal；沒有就退回 showModal
        var box = document.getElementById('modal-staff-msg-text');

        if (box && window.showBsModal) {
            box.textContent = message;
            window.showBsModal('modal-staff-msg');

            return;
        }

        showModal('', '<p class="mb-0">' + esc(message) + '</p>', null);
    }

    // ---------------------------------------------------------------
    //  啟動：切到這個分頁才載入
    // ---------------------------------------------------------------

    if (roster) {
        var updateRoster = function () {
            getOverview().then(renderBalances).catch(balanceError);
        };
        document.addEventListener('staff:rendered', updateRoster);
        if (roster.querySelector('[data-supplies]')) { updateRoster(); }
    }

    var tabBtn = document.getElementById('tab-btn-consumable');

    if (tabBtn) {
        tabBtn.addEventListener('shown.bs.tab', function () {
            if (!state.loaded) { load(); }
        });
    }

    /*
     * ⚠ 沒有 staff_manage.view 的人進來時，消耗品**就是預設分頁** ——
     * 那時 shown.bs.tab 根本不會觸發，只靠上面那個監聽會永遠不載入。
     */
    if (root.classList.contains('active')) {
        load();
    }
})();
