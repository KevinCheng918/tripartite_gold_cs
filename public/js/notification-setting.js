/**
 * 通知設定（通訊管理 → 通知設定）
 *
 * 七個分頁：支援群組與話題、求助單提醒、班表通知、超時提醒統計、任務卡通知、
 * 打卡報表、待追蹤事項。
 *
 * ⚠ 每個分頁各自一支 ajax —— 合成一支的話，存一個分頁會把其他分頁的值
 * 一起寫掉（那些欄位在這次送出裡是空的）。
 */
(function () {
    'use strict';

    var root = document.getElementById('notification-app');
    if (!root) { return; }

    var i18n = JSON.parse(root.dataset.i18n);
    var canManage = root.dataset.canManage === '1';
    var csrfToken = document.querySelector('meta[name="csrf-token"]').content;

    var settings = JSON.parse(root.dataset.initial);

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
     * 顯示訊息（不用 alert）
     */
    function showMessage(message) {
        var modalEl = document.getElementById('modal-notification-msg');
        if (!modalEl) { return; }

        modalEl.querySelector('.modal-body').textContent = message;
        new bootstrap.Modal(modalEl).show();
    }

    /**
     * 把後端的錯誤訊息挖出來
     *
     * ⚠ **errors 要先看，message 後看**。驗證失敗時 Laravel 兩個都會給：
     * `errors` 是真正的原因（「這個群組已經是客服對話的群組…」），
     * `message` 只有一句通用的 `The given data was invalid.`。
     * 順序寫反的話，使用者永遠只看得到那句廢話，完全不知道要改什麼。
     */
    function errorMessage(body, fallback) {
        if (body && body.errors) {
            var first = Object.keys(body.errors)[0];

            if (first && body.errors[first].length) { return body.errors[first][0]; }
        }

        return (body && body.message) || fallback;
    }

    /**
     * 送出表單的共用流程
     */
    function submit(url, payload, button, onDone) {
        var original = button ? button.textContent : '';

        if (button) {
            button.disabled = true;
            button.textContent = i18n.action_saving;
        }

        apiFetch(url, { method: 'PUT', body: JSON.stringify(payload) })
            .then(function (body) {
                showMessage(body.message || i18n.msg.saved);

                if (onDone) { onDone(); }
            })
            .catch(function (body) {
                showMessage(errorMessage(body, i18n.msg.save_failed));
            })
            .then(function () {
                if (button) {
                    button.disabled = false;
                    button.textContent = original;
                }
            });
    }

    /**
     * 測試發送的共用流程
     *
     * @param {string}      url
     * @param {HTMLElement} button
     * @param {string}      fallbackMessage
     * @param {Object}      [payload] 需要帶參數的測試才給（例如測試撥號要撥給誰）
     */
    function runTest(url, button, fallbackMessage, payload) {
        var original = button.textContent;
        var options = { method: 'POST' };

        // 沒有 payload 的就不要帶 body —— 其他九個測試都是空的 POST
        if (payload) { options.body = JSON.stringify(payload); }

        button.disabled = true;
        button.textContent = i18n.action_testing;

        apiFetch(url, options)
            .then(function (body) {
                showMessage(body.message || fallbackMessage);
            })
            .catch(function (body) {
                showMessage(errorMessage(body, fallbackMessage));
            })
            .then(function () {
                button.disabled = false;
                button.textContent = original;
            });
    }

    /**
     * 畫一份「可勾多位 + 全選」的人員清單
     *
     * 沒私訊過機器人的人標成灰的但**不隱藏** —— 勾了也收不到，要在勾之前就
     * 看得出來；整個拿掉會變成「名單裡沒這個人」，更難判斷。
     *
     * @param {string} listId    清單容器的 id
     * @param {string} itemClass 個別 checkbox 的 class
     * @param {Array}  selected  已勾選的 user id
     */
    function renderUserList(listId, itemClass, selected) {
        var list = document.getElementById(listId);
        if (!list) { return; }

        var candidates = settings.options.dm_candidates || [];
        var html = '';

        candidates.forEach(function (user) {
            var label = user.dm_ready
                ? user.nickname
                : user.nickname + '（' + i18n.unbound + '）';
            var checked = (selected || []).indexOf(user.id) !== -1 ? ' checked' : '';
            var muted = user.dm_ready ? '' : ' text-muted';

            html += '<div class="form-check">' +
                '<input class="form-check-input ' + itemClass + '" type="checkbox" ' +
                'id="' + listId + '-' + user.id + '" value="' + user.id + '"' + checked + '>' +
                '<label class="form-check-label' + muted + '" for="' + listId + '-' + user.id + '">' +
                escapeHtml(label) + '</label>' +
                '</div>';
        });

        list.innerHTML = html;
    }

    /**
     * 某個清單目前勾選的 id
     */
    function checkedIds(itemClass) {
        var ids = [];

        root.querySelectorAll('.' + itemClass + ':checked').forEach(function (el) {
            ids.push(parseInt(el.value, 10));
        });

        return ids;
    }

    /**
     * 「全選」的勾選狀態要跟著個別項目走
     *
     * 少了這段，手動把人逐一勾完之後「全選」還是沒勾，看起來像壞掉。
     */
    function syncAll(allId, itemClass) {
        var all = document.getElementById(allId);
        if (!all) { return; }

        var boxes = root.querySelectorAll('.' + itemClass);
        all.checked = boxes.length > 0 && checkedIds(itemClass).length === boxes.length;
    }

    /**
     * 綁「全選」與個別項目的連動
     */
    function bindSelectAll(allId, listId, itemClass) {
        var all = document.getElementById(allId);
        var list = document.getElementById(listId);
        if (!all || !list) { return; }

        all.addEventListener('change', function () {
            var checked = this.checked;

            root.querySelectorAll('.' + itemClass).forEach(function (el) { el.checked = checked; });
        });

        list.addEventListener('change', function (event) {
            if (event.target.classList.contains(itemClass)) { syncAll(allId, itemClass); }
        });
    }

    // ===== 分頁一：支援群組（話題分流在下面單獨一段）=====

    function renderGroup() {
        var support = settings.support;

        document.getElementById('support-chat-id').value = support.chat_id || '';

        // Bot 來源：沒選就用 .env 的預設 bot
        var systemHtml = '<option value="">' + escapeHtml(i18n.support_system_default) + '</option>';

        (settings.options.systems || []).forEach(function (system) {
            // 沒設 bot_token 的系統選了也沒用，直接不列
            if (!system.has_token) { return; }
            systemHtml += '<option value="' + system.id + '">' + escapeHtml(system.name) + '</option>';
        });

        var select = document.getElementById('support-system');
        select.innerHTML = systemHtml;
        select.value = support.system_id || '';
    }

    function bindGroup() {
        document.getElementById('form-group').addEventListener('submit', function (event) {
            event.preventDefault();

            submit('/admin/notification/ajax-update-group', {
                chat_id: document.getElementById('support-chat-id').value.trim(),
                system_id: document.getElementById('support-system').value || null
            }, event.target.querySelector('button[type="submit"]'));
        });

        document.getElementById('btn-test-support').addEventListener('click', function () {
            runTest('/admin/notification/ajax-test-support', this, i18n.msg.support_test_failed);
        });
    }

    // ===== 分頁二：求助單提醒 =====

    function renderRemind() {
        var support = settings.support;

        document.getElementById('support-remind-first').value = support.remind_first_minutes;
        document.getElementById('support-remind-interval').value = support.remind_interval_minutes;
        document.getElementById('support-remind-max').value = support.remind_max_count;
        document.getElementById('support-remind-no-duty').value = support.remind_no_on_duty_max;
    }

    function bindRemind() {
        document.getElementById('form-remind').addEventListener('submit', function (event) {
            event.preventDefault();

            submit('/admin/notification/ajax-update-remind', {
                remind_first_minutes: parseInt(document.getElementById('support-remind-first').value, 10) || 10,
                remind_interval_minutes: parseInt(document.getElementById('support-remind-interval').value, 10) || 10,
                remind_max_count: parseInt(document.getElementById('support-remind-max').value, 10) || 30,
                // ⚠ 退路是 2，跟 constants 的 NO_ON_DUTY_MAX 一致
                remind_no_on_duty_max: parseInt(document.getElementById('support-remind-no-duty').value, 10) || 2
            }, event.target.querySelector('button[type="submit"]'));
        });
    }

    // ===== 分頁四：超時提醒統計 =====

    function renderReport() {
        renderUserList('support-report-list', 'js-report-user', settings.support.remind_report_user_ids);
        syncAll('support-report-all', 'js-report-user');
    }

    function bindReport() {
        bindSelectAll('support-report-all', 'support-report-list', 'js-report-user');

        document.getElementById('form-report').addEventListener('submit', function (event) {
            event.preventDefault();

            var ids = checkedIds('js-report-user');

            submit('/admin/notification/ajax-update-report', { remind_report_user_ids: ids },
                event.target.querySelector('button[type="submit"]'), function () {
                    settings.support.remind_report_user_ids = ids;
                });
        });

        document.getElementById('btn-test-report').addEventListener('click', function () {
            runTest('/admin/notification/ajax-test-report', this, i18n.msg.report_test_failed);
        });
    }

    // ===== 分頁一下半：話題分流 =====

    /**
     * 畫一列話題
     *
     * @param {Object} topic
     * @param {number} index
     */
    function topicRowHtml(topic, index) {
        var types = settings.options.notice_types || [];
        var checks = '';

        types.forEach(function (type) {
            var checked = (topic.types || []).indexOf(type.key) !== -1 ? ' checked' : '';
            /*
             * needs_reply 的類型要標出「只能勾一個話題」—— 不標的話使用者會勾兩個，
             * 然後要等按儲存被後端擋下來才知道。
             */
            var badge = type.needs_reply
                ? ' <span class="badge" style="background:rgba(212,175,55,0.2);color:#a67c00;font-size:0.6875rem">'
                    + escapeHtml(i18n.topic_single_badge) + '</span>'
                : '';

            checks += '<div class="form-check form-check-inline" style="min-width:14rem">' +
                '<input class="form-check-input js-topic-type" type="checkbox" ' +
                'id="topic-' + index + '-' + type.key + '" value="' + type.key + '"' + checked + '>' +
                '<label class="form-check-label" for="topic-' + index + '-' + type.key + '" title="' +
                escapeHtml(type.hint) + '">' + escapeHtml(type.label) + badge + '</label>' +
                '</div>';
        });

        return '<div class="js-topic-row notice-topic-row p-3 mb-3">' +
            '<div class="row align-items-end mb-2">' +
                '<div class="col-sm-5 mb-2">' +
                    '<label class="form-label">' + escapeHtml(i18n.topic_name) + '</label>' +
                    '<input type="text" class="form-control form-control-sm js-topic-name" maxlength="30" ' +
                        'value="' + escapeHtml(topic.name || '') + '" placeholder="' + escapeHtml(i18n.topic_name_ph) + '">' +
                '</div>' +
                '<div class="col-sm-4 mb-2">' +
                    '<label class="form-label">' + escapeHtml(i18n.topic_thread_id) + '</label>' +
                    '<input type="number" class="form-control form-control-sm js-topic-thread" min="1" step="1" ' +
                        'value="' + (topic.thread_id || '') + '" placeholder="42">' +
                '</div>' +
                '<div class="col-sm-3 mb-2 text-sm-end">' +
                    '<button type="button" class="btn btn-sm btn-outline-danger js-remove-topic js-manage-only">' +
                        '<i class="fas fa-trash-alt me-1"></i>' + escapeHtml(i18n.topic_remove) +
                    '</button>' +
                '</div>' +
            '</div>' +
            '<label class="form-label">' + escapeHtml(i18n.topic_types) + '</label>' +
            '<div>' + checks + '</div>' +
            '</div>';
    }

    function renderTopics() {
        var list = document.getElementById('topic-list');
        var topics = (settings.topics && settings.topics.list) || [];
        var html = '';

        topics.forEach(function (topic, index) {
            html += topicRowHtml(topic, index);
        });

        // 一筆都沒有時給一句說明，不要只是一片空白
        if (!topics.length) {
            html = '<p class="text-muted" style="font-size:0.875rem">' + escapeHtml(i18n.topic_empty) + '</p>';
        }

        list.innerHTML = html;
        applyPermission();
    }

    /**
     * 讀出目前畫面上的話題設定
     */
    function collectTopics() {
        var topics = [];

        root.querySelectorAll('.js-topic-row').forEach(function (row) {
            var types = [];

            row.querySelectorAll('.js-topic-type:checked').forEach(function (el) {
                types.push(el.value);
            });

            topics.push({
                name: row.querySelector('.js-topic-name').value.trim(),
                thread_id: parseInt(row.querySelector('.js-topic-thread').value, 10) || 0,
                types: types
            });
        });

        return topics;
    }

    function bindTopics() {
        document.getElementById('btn-add-topic').addEventListener('click', function () {
            var max = (settings.topics && settings.topics.max_topics) || 20;
            var current = root.querySelectorAll('.js-topic-row').length;

            if (current >= max) {
                showMessage(i18n.msg.topic_too_many);

                return;
            }

            // 先把畫面上的內容收回 settings，再重畫 —— 不然新增一列會把沒存的改動抹掉
            settings.topics.list = collectTopics();
            settings.topics.list.push({ name: '', thread_id: 0, types: [] });
            renderTopics();
        });

        document.getElementById('topic-list').addEventListener('click', function (event) {
            var button = event.target.closest('.js-remove-topic');
            if (!button) { return; }

            var row = button.closest('.js-topic-row');
            var rows = Array.prototype.slice.call(root.querySelectorAll('.js-topic-row'));
            var index = rows.indexOf(row);

            settings.topics.list = collectTopics();
            settings.topics.list.splice(index, 1);
            renderTopics();
        });

        document.getElementById('form-topic').addEventListener('submit', function (event) {
            event.preventDefault();

            var topics = collectTopics();

            submit('/admin/notification/ajax-update-topics', { topics: topics }, event.target.querySelector('button[type="submit"]'), function () {
                settings.topics.list = topics;
            });
        });

        document.getElementById('btn-test-topic').addEventListener('click', function () {
            runTest('/admin/notification/ajax-test-topics', this, i18n.msg.topic_test_failed);
        });
    }

    // ===== 分頁三：班表通知 =====

    function renderShift() {
        renderUserList('shift-user-list', 'js-shift-user', settings.shift.manager_user_ids);
        syncAll('shift-user-all', 'js-shift-user');
    }

    function bindShift() {
        bindSelectAll('shift-user-all', 'shift-user-list', 'js-shift-user');

        document.getElementById('form-shift').addEventListener('submit', function (event) {
            event.preventDefault();

            var ids = checkedIds('js-shift-user');

            submit('/admin/notification/ajax-update-shift', { manager_user_ids: ids }, event.target.querySelector('button[type="submit"]'), function () {
                settings.shift.manager_user_ids = ids;
            });
        });

        document.getElementById('btn-test-shift').addEventListener('click', function () {
            runTest('/admin/notification/ajax-test-shift', this, i18n.msg.shift_test_failed);
        });
    }

    // ===== 分頁五：任務卡通知 =====

    function renderTask() {
        renderUserList('task-user-list', 'js-task-user', settings.task.user_ids);
        syncAll('task-user-all', 'js-task-user');
    }

    function bindTask() {
        bindSelectAll('task-user-all', 'task-user-list', 'js-task-user');

        document.getElementById('form-task').addEventListener('submit', function (event) {
            event.preventDefault();

            var ids = checkedIds('js-task-user');

            submit('/admin/notification/ajax-update-task', { task_notice_user_ids: ids },
                event.target.querySelector('button[type="submit"]'), function () {
                    settings.task.user_ids = ids;
                });
        });

        document.getElementById('btn-test-task').addEventListener('click', function () {
            runTest('/admin/notification/ajax-test-task', this, i18n.msg.task_test_failed);
        });
    }

    // ===== 分頁六：打卡報表（週報與月報共用同一份收件人） =====

    function renderAttendance() {
        renderUserList('attendance-user-list', 'js-attendance-user', settings.attendance.user_ids);
        syncAll('attendance-user-all', 'js-attendance-user');
    }

    function bindAttendance() {
        bindSelectAll('attendance-user-all', 'attendance-user-list', 'js-attendance-user');

        document.getElementById('form-attendance').addEventListener('submit', function (event) {
            event.preventDefault();

            var ids = checkedIds('js-attendance-user');

            submit('/admin/notification/ajax-update-attendance', { attendance_report_user_ids: ids },
                event.target.querySelector('button[type="submit"]'), function () {
                    settings.attendance.user_ids = ids;
                });
        });

        document.getElementById('btn-test-attendance').addEventListener('click', function () {
            runTest('/admin/notification/ajax-test-attendance', this, i18n.msg.attendance_test_failed);
        });
    }

    // ===== 分頁七：申請審核（有人申請／有人審核就私訊） =====

    function renderApproval() {
        renderUserList('approval-user-list', 'js-approval-user', settings.approval.user_ids);
        syncAll('approval-user-all', 'js-approval-user');
    }

    function bindApproval() {
        bindSelectAll('approval-user-all', 'approval-user-list', 'js-approval-user');

        document.getElementById('form-approval').addEventListener('submit', function (event) {
            event.preventDefault();

            var ids = checkedIds('js-approval-user');

            submit('/admin/notification/ajax-update-approval', { approval_notice_user_ids: ids },
                event.target.querySelector('button[type="submit"]'), function () {
                    settings.approval.user_ids = ids;
                });
        });

        document.getElementById('btn-test-approval').addEventListener('click', function () {
            runTest('/admin/notification/ajax-test-approval', this, i18n.msg.approval_test_failed);
        });
    }

    // ===== 財務申請（繳款證明上傳／補點申請與其審核結果） =====

    function renderFinance() {
        renderUserList('finance-user-list', 'js-finance-user', settings.finance.user_ids);
        syncAll('finance-user-all', 'js-finance-user');
    }

    function bindFinance() {
        bindSelectAll('finance-user-all', 'finance-user-list', 'js-finance-user');

        document.getElementById('form-finance').addEventListener('submit', function (event) {
            event.preventDefault();

            var ids = checkedIds('js-finance-user');

            submit('/admin/notification/ajax-update-finance', { finance_notice_user_ids: ids },
                event.target.querySelector('button[type="submit"]'), function () {
                    settings.finance.user_ids = ids;
                });
        });

        document.getElementById('btn-test-finance').addEventListener('click', function () {
            runTest('/admin/notification/ajax-test-finance', this, i18n.msg.finance_test_failed);
        });
    }

    // ===== 錢包轉帳（TRON 錢包有轉入或轉出就私訊） =====

    /**
     * 錢包那幾列
     *
     * ⚠ 存檔時是照畫面上的順序重新收集的，所以刪一列不必動 index ——
     * 直接把那個 DOM 節點移掉就好。
     */
    function walletRow(wallet) {
        var row = document.createElement('div');
        row.className = 'input-group mb-2 js-wallet-row';
        row.innerHTML = '<input type="text" class="form-control js-wallet-address" placeholder="'
            + escapeHtml(i18n.wallet_address_placeholder) + '" value="' + escapeHtml(wallet.address || '') + '">'
            + '<input type="text" class="form-control js-wallet-label" placeholder="'
            + escapeHtml(i18n.wallet_label_placeholder) + '" value="' + escapeHtml(wallet.label || '') + '">'
            + '<button type="button" class="btn btn-outline-danger js-wallet-remove">'
            + '<i class="fas fa-times"></i></button>';

        row.querySelector('.js-wallet-remove').addEventListener('click', function () {
            row.parentNode.removeChild(row);
        });

        return row;
    }

    function renderWallet() {
        var wallet = settings.wallet;

        document.getElementById('wallet-enabled').checked = !!wallet.enabled;
        document.getElementById('wallet-min-amount').value = wallet.min_amount;

        var list = document.getElementById('wallet-address-list');
        list.innerHTML = '';

        (wallet.addresses || []).forEach(function (item) {
            list.appendChild(walletRow(item));
        });

        // 一列都沒有時先給一列空的，不然使用者會以為沒地方填
        if (!list.children.length) {
            list.appendChild(walletRow({}));
        }

        renderUserList('wallet-user-list', 'js-wallet-user', wallet.user_ids);
        syncAll('wallet-user-all', 'js-wallet-user');
    }

    function walletAddresses() {
        var rows = document.querySelectorAll('#wallet-address-list .js-wallet-row');

        return Array.prototype.map.call(rows, function (row) {
            return {
                address: row.querySelector('.js-wallet-address').value.trim(),
                label: row.querySelector('.js-wallet-label').value.trim()
            };
        }).filter(function (item) {
            // 整列空白的不送出去 —— 後端也會濾，但這樣驗證訊息不會指到空列
            return item.address !== '';
        });
    }

    function bindWallet() {
        bindSelectAll('wallet-user-all', 'wallet-user-list', 'js-wallet-user');

        document.getElementById('btn-wallet-add').addEventListener('click', function () {
            document.getElementById('wallet-address-list').appendChild(walletRow({}));
        });

        document.getElementById('form-wallet').addEventListener('submit', function (event) {
            event.preventDefault();

            var payload = {
                wallet_enabled: document.getElementById('wallet-enabled').checked,
                wallet_addresses: walletAddresses(),
                wallet_min_amount: document.getElementById('wallet-min-amount').value,
                wallet_notice_user_ids: checkedIds('js-wallet-user')
            };

            submit('/admin/notification/ajax-update-wallet', payload,
                event.target.querySelector('button[type="submit"]'), function () {
                    settings.wallet.enabled = payload.wallet_enabled;
                    settings.wallet.addresses = payload.wallet_addresses;
                    settings.wallet.min_amount = payload.wallet_min_amount;
                    settings.wallet.user_ids = payload.wallet_notice_user_ids;
                });
        });

        document.getElementById('btn-test-wallet').addEventListener('click', function () {
            runTest('/admin/notification/ajax-test-wallet', this, i18n.msg.wallet_test_failed);
        });
    }

    // ===== 逾時升級（放在「求助單提醒」分頁的第三張卡） =====

    function renderEscalation() {
        var esc = settings.escalation || {};

        document.getElementById('escalation-enabled').checked = !!esc.enabled;
        document.getElementById('escalation-trigger').value = esc.trigger_at;
        document.getElementById('escalation-ring').value = esc.ring_seconds;
        document.getElementById('escalation-interval').value = esc.call_interval;

        /*
         * 門檻的說明要帶出「目前的提醒次數上限」——
         * 上限是在同一頁上面那張卡改的，不寫出來的話，使用者在這裡填 10
         * 卻不知道上限只有 8，存檔被擋下來才發現。
         */
        var hint = document.getElementById('escalation-trigger-hint');
        if (hint) {
            hint.textContent = (i18n.escalation_trigger_hint || '').replace(':max', esc.remind_max);
        }

        // 撥號憑證沒設完的話只會私訊、不會撥 —— 要講出來
        var warning = document.getElementById('escalation-call-warning');
        if (warning) { warning.style.display = esc.call_ready ? 'none' : ''; }

        renderUserList('escalation-manager-list', 'js-escalation-user', esc.manager_user_ids);
        syncAll('escalation-manager-all', 'js-escalation-user');
        renderCallTest(esc);
    }

    /**
     * 測試撥號的下拉選單
     *
     * ⚠ 這份名單跟上面的收件人清單**不一樣**：撥號靠 `telegram_username` 找人，
     * 後端只給有填的人。一個都沒有的時候要把按鈕鎖起來 ——
     * 讓人按下去再回「找不到人」，看起來像功能壞了。
     */
    function renderCallTest(esc) {
        var select = document.getElementById('escalation-test-user');
        var button = document.getElementById('btn-test-call');
        var hint = document.getElementById('escalation-test-hint');
        if (!select || !button) { return; }

        var candidates = esc.call_candidates || [];
        var html = '';

        candidates.forEach(function (user) {
            html += '<option value="' + user.id + '">' + escapeHtml(user.nickname) + '</option>';
        });

        select.innerHTML = html;

        // 沒人可撥、或撥號設定還沒齊 —— 兩種都按不出結果
        button.disabled = candidates.length === 0 || !esc.call_ready;

        if (hint) {
            hint.textContent = (i18n.escalation_test_hint || '').replace(':seconds', esc.test_ring_seconds);
        }
    }

    function bindEscalation() {
        bindSelectAll('escalation-manager-all', 'escalation-manager-list', 'js-escalation-user');

        document.getElementById('btn-test-call').addEventListener('click', function () {
            var userId = parseInt(document.getElementById('escalation-test-user').value, 10);

            runTest('/admin/notification/ajax-test-call', this, i18n.msg.call_test_failed, { user_id: userId });
        });

        document.getElementById('form-escalation').addEventListener('submit', function (event) {
            event.preventDefault();

            var esc = settings.escalation || {};
            var ids = checkedIds('js-escalation-user');
            var trigger = parseInt(document.getElementById('escalation-trigger').value, 10);
            var ring = parseInt(document.getElementById('escalation-ring').value, 10);
            var interval = parseInt(document.getElementById('escalation-interval').value, 10);

            submit('/admin/notification/ajax-update-escalation', {
                // 後端用 (bool) 判斷，沒勾就送 null（不要送 false —— 那也是 filled）
                enabled: document.getElementById('escalation-enabled').checked ? 1 : null,
                // 空白或非數字時退回後端給的值，不要自己寫死一個數字
                trigger_at: trigger || esc.trigger_at,
                ring_seconds: ring || esc.ring_seconds,
                call_interval: interval || esc.call_interval,
                manager_user_ids: ids
            }, event.target.querySelector('button[type="submit"]'), function () {
                settings.escalation.enabled = document.getElementById('escalation-enabled').checked;
                settings.escalation.trigger_at = trigger || esc.trigger_at;
                settings.escalation.ring_seconds = ring || esc.ring_seconds;
                settings.escalation.call_interval = interval || esc.call_interval;
                settings.escalation.manager_user_ids = ids;
            });
        });
    }

    // ===== 私訊清除（獨立分頁，獨立權限） =====

    /**
     * 畫私訊清除那一頁
     *
     * ⚠ `settings.dm_wipe` **可能整個不存在** —— 沒有 `telegram_chat.dm_wipe`
     * 權限的人，後端刻意不把這段資料送下來（裡面有稽核紀錄與每個人的私訊
     * 則數）。所以這裡要先確認資料與 DOM 都在，兩者缺一就什麼都不做。
     */
    function renderDmWipe() {
        var wipe = settings.dm_wipe;
        var select = document.getElementById('dm-wipe-user');
        if (!wipe || !select) { return; }

        document.getElementById('dm-wipe-auto').checked = !!wipe.auto_enabled;
        document.getElementById('dm-wipe-keep').value = wipe.keep_hours;

        var html = '';

        (wipe.candidates || []).forEach(function (user) {
            /*
             * ⚠ 「已過期」要寫在選項上，不是只寫在結果訊息裡 ——
             * 使用者要在**按下去之前**就知道這個人有多少則是永久清不掉的。
             */
            var counts = (i18n.dm_wipe_counts || '')
                .replace(':pending', user.pending)
                .replace(':expired', user.expired);

            html += '<option value="' + user.id + '">' +
                escapeHtml(user.nickname + '（' + counts + '）') + '</option>';
        });

        select.innerHTML = html;
        document.getElementById('btn-dm-wipe').disabled = (wipe.candidates || []).length === 0;

        renderDmWipeLog(wipe.logs || []);
    }

    /**
     * 稽核紀錄表
     *
     * ⚠ 這張表是這個功能的嚇阻力來源，不是裝飾 —— 空的時候也要講一句，
     * 不要留一塊空白讓人以為壞了。
     */
    function renderDmWipeLog(logs) {
        var body = document.getElementById('dm-wipe-log');
        if (!body) { return; }

        if (!logs.length) {
            body.innerHTML = '<tr><td class="text-muted">' + escapeHtml(i18n.dm_wipe_log_empty) + '</td></tr>';

            return;
        }

        var html = '';

        logs.forEach(function (log) {
            var source = log.source === 1 ? i18n.dm_wipe_source_manual : i18n.dm_wipe_source_auto;
            var result = (i18n.dm_wipe_counts || '')
                .replace(':pending', log.cleared)
                .replace(':expired', log.expired);

            html += '<tr>' +
                '<td class="text-muted" style="white-space:nowrap">' + escapeHtml(log.at) + '</td>' +
                '<td>' + escapeHtml(log.operator) + '<small class="text-muted ms-1">' + escapeHtml(source) + '</small></td>' +
                '<td>' + escapeHtml(log.target) + '</td>' +
                '<td class="text-muted">' + escapeHtml(result) +
                (log.failed > 0 ? '<span class="text-danger ms-1">／' + log.failed + '</span>' : '') +
                '</td>' +
                '</tr>';
        });

        body.innerHTML = html;
    }

    function bindDmWipe() {
        var form = document.getElementById('form-dm-wipe');
        if (!form) { return; }

        form.addEventListener('submit', function (event) {
            event.preventDefault();

            var wipe = settings.dm_wipe || {};
            var hours = parseInt(document.getElementById('dm-wipe-keep').value, 10);

            submit('/admin/notification/ajax-update-dm-wipe', {
                // 後端用 filled() 判斷，沒勾就送 null（不要送 false —— 那也是 filled）
                auto_enabled: document.getElementById('dm-wipe-auto').checked ? 1 : null,
                // 空白或非數字時退回後端給的值，不要自己寫死一個數字
                keep_hours: hours || wipe.keep_hours
            }, event.target.querySelector('button[type="submit"]'), function () {
                settings.dm_wipe.auto_enabled = document.getElementById('dm-wipe-auto').checked;
                settings.dm_wipe.keep_hours = hours || wipe.keep_hours;
            });
        });

        /*
         * ⚠ **先確認再清**。操作不可逆，而且會刪掉同仁那一側還沒讀的通知 ——
         * 這個 modal 不是禮貌，是最後一道煞車。
         */
        document.getElementById('btn-dm-wipe').addEventListener('click', function () {
            var select = document.getElementById('dm-wipe-user');
            var name = select.options[select.selectedIndex] ? select.options[select.selectedIndex].text : '';

            document.getElementById('dm-wipe-confirm-title').textContent =
                (i18n.dm_wipe_confirm || '').replace(':name', name);

            new bootstrap.Modal(document.getElementById('modal-dm-wipe-confirm')).show();
        });

        document.getElementById('btn-dm-wipe-confirm').addEventListener('click', function () {
            var modalEl = document.getElementById('modal-dm-wipe-confirm');
            var instance = bootstrap.Modal.getInstance(modalEl);

            if (instance) { instance.hide(); }

            wipeDm(this);
        });
    }

    /**
     * 真的送出清除
     *
     * ⚠ 完成後**重新載入頁面**：清完之後每個人的則數、稽核紀錄全都變了，
     * 只改畫面上的數字會跟後端對不上（而這一頁的數字是安全判斷的依據，
     * 不能讓它顯示過期的值）。
     */
    function wipeDm(button) {
        var userId = parseInt(document.getElementById('dm-wipe-user').value, 10);
        var original = button.textContent;

        button.disabled = true;
        button.textContent = i18n.action_wiping;

        apiFetch('/admin/notification/ajax-wipe-dm', {
            method: 'POST',
            body: JSON.stringify({ user_id: userId })
        })
            .then(function (body) {
                showMessage(body.message || i18n.msg.dm_wipe_done);

                // 訊息關掉之後重載，讓則數與稽核紀錄回到真實狀態
                document.getElementById('modal-notification-msg')
                    .addEventListener('hidden.bs.modal', function () { window.location.reload(); }, { once: true });
            })
            .catch(function (body) {
                showMessage(errorMessage(body, i18n.msg.dm_wipe_failed));
            })
            .then(function () {
                button.disabled = false;
                button.textContent = original;
            });
    }

    // ===== 班別交接（放在「班表通知」分頁） =====

    function renderShiftHandover() {
        var handover = settings.shift_handover || {};

        document.getElementById('handover-enabled').checked = !!handover.enabled;
        document.getElementById('handover-lead').value = handover.lead_minutes;
        document.getElementById('handover-interval').value = handover.interval_minutes;

        // 總覽與雙邊確認（2026-12-06）—— 同一張表單，但開關是獨立的
        document.getElementById('handover-confirm-enabled').checked = !!handover.confirm_enabled;
        document.getElementById('handover-confirm-interval').value = handover.confirm_interval_minutes;

        /*
         * 沒勾交接話題的話整個功能不會動作（服務端會短路）——
         * 不講的話，使用者會看到開關是開的卻什麼都沒發生。
         */
        var warning = document.getElementById('handover-topic-warning');
        if (warning) { warning.style.display = handover.topic_ready ? 'none' : ''; }
    }

    function bindShiftHandover() {
        document.getElementById('form-shift-handover').addEventListener('submit', function (event) {
            event.preventDefault();

            var handover = settings.shift_handover || {};
            var lead = parseInt(document.getElementById('handover-lead').value, 10);
            var interval = parseInt(document.getElementById('handover-interval').value, 10);
            var confirmInterval = parseInt(document.getElementById('handover-confirm-interval').value, 10);

            submit('/admin/notification/ajax-update-shift-handover', {
                /*
                 * ⚠ 這個開關**預設開**，所以沒勾時要送 0 而不是 null ——
                 * 後端用 `(bool)` 判斷，送 null 它存 '0' 是對的，但送 null
                 * 看起來像「沒有這個欄位」。明確送 0 讓意圖不會被誤讀。
                 */
                enabled: document.getElementById('handover-enabled').checked ? 1 : 0,
                // 空白或非數字時退回後端給的值，不要自己寫死一個數字
                lead_minutes: lead || handover.lead_minutes,
                interval_minutes: interval || handover.interval_minutes,

                // 總覽與雙邊確認（同一張表單，獨立開關，理由同上）
                confirm_enabled: document.getElementById('handover-confirm-enabled').checked ? 1 : 0,
                confirm_interval_minutes: confirmInterval || handover.confirm_interval_minutes
            }, event.target.querySelector('button[type="submit"]'), function () {
                settings.shift_handover.enabled = document.getElementById('handover-enabled').checked;
                settings.shift_handover.lead_minutes = lead || handover.lead_minutes;
                settings.shift_handover.interval_minutes = interval || handover.interval_minutes;
                settings.shift_handover.confirm_enabled = document.getElementById('handover-confirm-enabled').checked;
                settings.shift_handover.confirm_interval_minutes = confirmInterval || handover.confirm_interval_minutes;
            });
        });
    }

    // ===== 自動回覆自動恢復（放在「求助單提醒」分頁的第二張卡） =====

    function renderAutoReplyResume() {
        var resume = settings.auto_reply_resume || {};

        document.getElementById('resume-enabled').checked = !!resume.enabled;
        document.getElementById('resume-minutes').value = resume.default_minutes;
    }

    function bindAutoReplyResume() {
        document.getElementById('form-auto-reply-resume').addEventListener('submit', function (event) {
            event.preventDefault();

            var resume = settings.auto_reply_resume || {};
            var minutes = parseInt(document.getElementById('resume-minutes').value, 10);

            submit('/admin/notification/ajax-update-auto-reply-resume', {
                // 後端用 (bool) 判斷，沒勾就送 null（不要送 false —— 那也是 filled）
                enabled: document.getElementById('resume-enabled').checked ? 1 : null,
                /*
                 * 空白或非數字時退回後端給的預設值，不要自己寫死一個數字 ——
                 * 寫死的話，哪天 constants 的預設改了，這裡會悄悄跟它分岔。
                 */
                default_minutes: minutes || resume.default_minutes
            }, event.target.querySelector('button[type="submit"]'), function () {
                settings.auto_reply_resume.enabled = document.getElementById('resume-enabled').checked;
                settings.auto_reply_resume.default_minutes = minutes || resume.default_minutes;
            });
        });
    }

    // ===== 分頁八：待追蹤事項 =====

    function renderFollowup() {
        var followup = settings.followup;

        document.getElementById('followup-enabled').checked = !!followup.enabled;
        document.getElementById('followup-keywords').value = followup.keywords || '';
        document.getElementById('followup-quiet').value = followup.quiet_minutes;
        document.getElementById('followup-interval').value = followup.interval_minutes;
        document.getElementById('followup-max').value = followup.max_count;
        document.getElementById('followup-stale').value = followup.stale_days;

        /*
         * 留白時用的那一組詞直接列出來。
         *
         * 不塞進 textarea 當預設值 —— 那會讓「留白＝用預設」這件事消失，
         * 使用者一存就把當下那份詞表寫死，之後系統調整預設詞也不會跟著變。
         */
        document.getElementById('followup-keyword-default').textContent = (followup.keyword_default || '')
            .split('\n')
            .join('、');

        renderUserList('followup-report-list', 'js-followup-user', followup.report_user_ids);
        syncAll('followup-report-all', 'js-followup-user');
    }

    function bindFollowup() {
        bindSelectAll('followup-report-all', 'followup-report-list', 'js-followup-user');

        document.getElementById('form-followup').addEventListener('submit', function (event) {
            event.preventDefault();

            var ids = checkedIds('js-followup-user');

            submit('/admin/notification/ajax-update-followup', {
                // 後端用 filled() 判斷，沒勾就送 null（不要送 false —— 那也是 filled）
                enabled: document.getElementById('followup-enabled').checked ? 1 : null,
                keywords: document.getElementById('followup-keywords').value.trim(),
                quiet_minutes: parseInt(document.getElementById('followup-quiet').value, 10) || 30,
                interval_minutes: parseInt(document.getElementById('followup-interval').value, 10) || 30,
                max_count: parseInt(document.getElementById('followup-max').value, 10) || 5,
                // 0 是合法值（不自動收），所以不能用 || 補預設
                stale_days: parseInt(document.getElementById('followup-stale').value, 10) || 0,
                report_user_ids: ids
            }, event.target.querySelector('button[type="submit"]'), function () {
                settings.followup.report_user_ids = ids;
            });
        });
    }

    // ===== 權限 =====

    /**
     * 只有檢視權限時鎖住所有輸入
     *
     * 話題那一區是動態重畫的，所以每次 renderTopics() 之後都要再套一次。
     */
    function applyPermission() {
        if (canManage) { return; }

        root.querySelectorAll('input, select, textarea, button.js-manage-only').forEach(function (el) {
            /*
             * ⚠ **私訊清除是獨立權限**（`telegram_chat.dm_wipe`），跟
             * `notification.manage` 無關 —— 刻意分開的，因為它能不可逆地
             * 刪掉同仁的通知。
             *
             * 不排除的話，「有清除權限、但沒有改通知設定權限」的人會看到
             * 那個分頁卻什麼都按不動（分頁本身是後端依權限渲染的）。
             */
            if (el.closest('#tab-dm-wipe')) { return; }

            el.disabled = true;
        });
    }

    // ===== 啟動 =====

    renderGroup();
    renderRemind();
    renderEscalation();
    renderAutoReplyResume();
    renderTopics();
    renderShift();
    renderShiftHandover();
    renderReport();
    renderTask();
    renderAttendance();
    renderApproval();
    renderFinance();
    renderWallet();
    renderFollowup();
    renderDmWipe();
    applyPermission();

    if (canManage) {
        bindGroup();
        bindRemind();
        bindEscalation();
        bindAutoReplyResume();
        bindTopics();
        bindShift();
        bindShiftHandover();
        bindReport();
        bindTask();
        bindAttendance();
        bindApproval();
        bindFinance();
        bindWallet();
        bindFollowup();
    }

    /*
     * ⚠ **私訊清除刻意在 `canManage` 之外綁定。**
     *
     * 它走的是獨立權限 `telegram_chat.dm_wipe`，而那個分頁本身是後端依權限
     * 渲染的 —— `bindDmWipe()` 自己會用「表單在不在」當判斷。
     *
     * 放進上面那個區塊的話，「有清除權限、沒有改通知設定權限」的人會看到
     * 分頁、按鈕也沒被鎖住，但**一個事件都沒綁** —— 按下去完全沒反應。
     */
    bindDmWipe();
}());
