/**
 * 帳號管理
 *
 * 原本整段內嵌在 `admin/accounts/index.blade.php` 的 `<script>` 裡（451 行），
 * 2026-12-16 照 PROMPTS.md 的規範抽出來。
 *
 * ⚠ 文案與常數一律從 `#acc-config` 的 data 屬性讀 —— JS 檔拿不到 `trans()`
 * 與 `config()`。這一支用到的文案橫跨 `account`／`login_log`／`common`
 * 三個語系檔，所以 `data-i18n` 是在 blade 裡明列出來的物件，
 * 不是整包丟某一個語系檔。
 */
$(function () {
    var $config = $('#acc-config');

    // 這一頁不存在時（其他頁面誤載）就什麼都不做
    if ($config.length === 0) {
        return;
    }

    var csrfToken = $('meta[name="csrf-token"]').attr('content');
    var I18N = JSON.parse($config.attr('data-i18n'));
    var WORK_MODE_FIXED = parseInt($config.data('work-mode-fixed'), 10);
    var WORK_MODE_SHIFT = parseInt($config.data('work-mode-shift'), 10);

    // 共用佈景會把手機下拉選單固定在畫面中央。依觸發列與頁首之間的空間決定開啟方向。
    var directory = document.getElementById('staff-directory');
    if (directory) {
        directory.addEventListener('show.bs.dropdown', function (event) {
            var trigger = event.target.closest('.personnel-trigger');
            if (!trigger) { return; }

            var menu = trigger.closest('.personnel-menu');
            var header = document.querySelector('.app-header');
            var bounds = trigger.getBoundingClientRect();
            var above = bounds.top - (header ? Math.max(0, header.getBoundingClientRect().bottom) : 0) - 12;
            var below = window.innerHeight - bounds.bottom - 12;
            var openUp = above > below && below < (menu.querySelectorAll('.dropdown-item').length + 1) * 44;

            menu.classList.toggle('opens-up', openUp);
            menu.style.setProperty('--menu-room', (openUp ? above : below) + 'px');
        });
    }

    $('#bind-code-value').on('click', function () { this.select(); });

    function showMessage(msg) {
        $('#modal-account-message-text').text(msg);
        showBsModal('modal-account-message');
    }

    function getErrorMsg(xhr) {
        var body = xhr.responseJSON || {};
        if (body.errors) {
            var keys = Object.keys(body.errors);
            return body.errors[keys[0]][0];
        }
        return body.message || 'Failed';
    }

    // 編輯按鈕
    $('.js-edit').on('click', function () {
        var $btn = $(this);
        $('#edit-account-id').val($btn.data('id'));
        $('#edit-nickname').val($btn.data('nickname'));
        $('#edit-telegram-nickname').val($btn.data('telegram-nickname') || '');
        $('#edit-telegram-username').val($btn.data('telegram-username') || '');
        $('#edit-level').val($btn.data('level'));
        $('#edit-password').val('');
        // 帶入參與專案
        var projectIds = $btn.data('project-ids') || [];
        $('.js-edit-project-check').each(function () {
            $(this).prop('checked', projectIds.indexOf(parseInt($(this).val(), 10)) !== -1);
        });
        fillWorkMode($btn);
        showBsModal('modal-edit-account');
    });

    // ---------------------------------------------------------------
    //  出勤模式（輪班 / 固定時間）
    // ---------------------------------------------------------------

    /** 只有「固定時間」才展開下面那組欄位 */
    function toggleFixedWork() {
        var isFixed = parseInt($('.js-edit-work-mode:checked').val(), 10) === WORK_MODE_FIXED;
        $('#edit-fixed-work').toggle(isFixed);
    }

    /**
     * 把這個帳號目前的設定填進表單
     *
     * ⚠ 每一欄都要明確給值（包含清空與取消勾選）—— 這個 Modal 是**共用**的，
     * 不重設的話會留著上一個被編輯的帳號的設定，而那些值會跟著送出去。
     */
    function fillWorkMode($btn) {
        var mode = parseInt($btn.data('work-mode'), 10) || WORK_MODE_SHIFT;
        $('.js-edit-work-mode[value="' + mode + '"]').prop('checked', true);

        /*
         * ⚠ 一定要走 `TimeSelect.set()`，不能直接 `.val()` ——
         * 那兩個欄位已經被換成「時」「分」兩個下拉，直接改 value 的話
         * 下拉會停在上一個帳號的選擇，而送出去的是 value（看起來沒錯、
         * 畫面卻是錯的）。它也會順手把 `09:00:00` 截成 `09:00`。
         */
        window.TimeSelect.set('edit-work-start-time', $btn.data('work-start-time') || '');
        window.TimeSelect.set('edit-work-end-time', $btn.data('work-end-time') || '');

        // data-work-days 是 "1,2,3,4,5"；空的時候 jQuery 會給 undefined 或空字串
        var days = String($btn.data('work-days') || '').split(',');
        $('.js-edit-work-day').each(function () {
            $(this).prop('checked', days.indexOf($(this).val()) !== -1);
        });

        $('#edit-show-in-shift').prop('checked', !!$btn.data('show-in-shift'));
        toggleFixedWork();
    }

    $('.js-edit-work-mode').on('change', toggleFixedWork);

    // 調整狀態按鈕
    $('.js-change-status').on('click', function () {
        var $btn = $(this);
        $('#status-user-id').val($btn.data('id'));
        $('input[name="status"][value="' + $btn.data('status') + '"]').prop('checked', true);
        showBsModal('modal-change-status');
    });

    /*
     * Telegram 綁定碼。
     *
     * ⚠ 碼要能**複製**：同仁多半在另一台裝置上操作 Telegram，
     * 用看的抄六個字很容易抄錯。所以顯示在可選取的欄位裡。
     */
    $('.js-telegram-code').on('click', function () {
        var $btn = $(this);
        $btn.prop('disabled', true);

        $.ajax({
            url: '/admin/accounts/ajax-telegram-code/' + $btn.data('id'),
            method: 'POST',
            headers: { 'X-CSRF-TOKEN': $('meta[name="csrf-token"]').attr('content') }
        }).done(function (res) {
            $('#bind-code-name').text($btn.data('name'));
            $('#bind-code-value').val(res.code);
            $('#bind-code-expires').text(res.expires_in);
            showBsModal('modal-bind-code');
        }).fail(function (xhr) {
            showMessage((xhr.responseJSON && xhr.responseJSON.message) || I18N.telegram_code_failed);
        }).always(function () {
            $btn.prop('disabled', false);
        });
    });

    // 解除綁定。會讓對方收不到班表與任務卡，所以先確認
    $('.js-telegram-unbind').on('click', function () {
        var $btn = $(this);
        $('#unbind-user-id').val($btn.data('id'));
        $('#unbind-user-name').text($btn.data('name'));
        showBsModal('modal-telegram-unbind');
    });

    $('#btn-confirm-unbind').on('click', function () {
        var id = $('#unbind-user-id').val();
        var $btn = $(this);
        $btn.prop('disabled', true);

        $.ajax({
            url: '/admin/accounts/ajax-telegram-unbind/' + id,
            method: 'DELETE',
            headers: { 'X-CSRF-TOKEN': $('meta[name="csrf-token"]').attr('content') }
        }).done(function (res) {
            location.reload();
        }).fail(function (xhr) {
            showMessage((xhr.responseJSON && xhr.responseJSON.message) || I18N.telegram_unbind_failed);
        }).always(function () {
            $btn.prop('disabled', false);
        });
    });

    // ===== 踢出登入 =====
    $('.js-kick').on('click', function () {
        var $btn = $(this);
        $('#kick-user-id').val($btn.data('id'));
        // 名字放進整句話裡（「確定要把「小陳」踢出登入嗎？」），不是單獨一個名字
        $('#kick-confirm-text').text(I18N.kick_confirm.replace(':name', $btn.data('name')));
        showBsModal('modal-kick');
    });

    $('#btn-confirm-kick').on('click', function () {
        var $btn = $(this);
        $btn.prop('disabled', true);

        $.ajax({
            url: '/admin/accounts/ajax-kick',
            method: 'POST',
            headers: { 'X-CSRF-TOKEN': csrfToken },
            contentType: 'application/json',
            data: JSON.stringify({ user_id: parseInt($('#kick-user-id').val(), 10) })
        }).done(function (res) {
            hideBsModal('modal-kick');
            /*
             * ⚠ **不要 reload**：踢人不會改變這一頁看得到的任何資料
             * （`force_logout_at` 沒有顯示在列表上），重整只是讓人多等一次。
             */
            /*
             * ⚠ fallback 不要用帶 `:name` 的那句 —— 名字是空的時候會變成
             * 「已把「」踢出登入」。後端一定會回 message，這裡只是保險。
             */
            showMessage(res.message || I18N.kick_done);
        }).fail(function (xhr) {
            showMessage((xhr.responseJSON && xhr.responseJSON.message) || I18N.kick_failed);
        }).always(function () {
            $btn.prop('disabled', false);
        });
    });

    // 帳密僅接受半形可列印字元，含全形（如＠！、全形空白）先擋下並提示
    function hasFullWidth(str) {
        return /[^\x21-\x7E]/.test(str);
    }

    // 新增帳號
    $('#form-create-account').on('submit', function (e) {
        e.preventDefault();
        var createAccount = $('#create-account').val();
        var createPassword = $('#create-password').val();
        if (hasFullWidth(createAccount)) {
            showMessage(I18N.full_width_account);
            return;
        }
        if (hasFullWidth(createPassword)) {
            showMessage(I18N.full_width_password);
            return;
        }
        $.ajax({
            url: '/admin/accounts/ajax-store',
            method: 'POST',
            headers: { 'X-CSRF-TOKEN': csrfToken },
            contentType: 'application/json',
            data: JSON.stringify({
                account: createAccount,
                nickname: $('#create-nickname').val(),
                password: createPassword,
            }),
            success: function () { location.reload(); },
            error: function (xhr) { showMessage(getErrorMsg(xhr)); }
        });
    });

    // 編輯帳號
    $('#form-edit-account').on('submit', function (e) {
        e.preventDefault();
        var data = {
            nickname: $('#edit-nickname').val(),
            level: parseInt($('#edit-level').val(), 10),
            // 送 null 代表清空署名，後端用 array_key_exists 判斷所以一定要帶這個 key
            telegram_nickname: $('#edit-telegram-nickname').val().trim() || null,
            telegram_username: $('#edit-telegram-username').val().trim() || null,
        };
        var pw = $('#edit-password').val();
        if (pw && hasFullWidth(pw)) {
            showMessage(I18N.full_width_password);
            return;
        }
        if (pw) { data.password = pw; }
        var projectIds = [];
        $('.js-edit-project-check:checked').each(function () { projectIds.push(parseInt($(this).val(), 10)); });
        data.project_ids = projectIds;

        /*
         * 出勤模式。選「輪班」時時間與上班日**不送** —— 後端會把那幾欄清空，
         * 免得哪天切回固定時間時默默套用上一次的設定。
         */
        data.work_mode = parseInt($('.js-edit-work-mode:checked').val(), 10);

        if (data.work_mode === WORK_MODE_FIXED) {
            var workDays = [];
            $('.js-edit-work-day:checked').each(function () { workDays.push(parseInt($(this).val(), 10)); });

            data.work_start_time = $('#edit-work-start-time').val() || null;
            data.work_end_time = $('#edit-work-end-time').val() || null;
            data.work_days = workDays;
            data.show_in_shift = $('#edit-show-in-shift').is(':checked');
        }

        $.ajax({
            url: '/admin/accounts/ajax-update/' + $('#edit-account-id').val(),
            method: 'PUT',
            headers: { 'X-CSRF-TOKEN': csrfToken },
            contentType: 'application/json',
            data: JSON.stringify(data),
            success: function () { location.reload(); },
            error: function (xhr) { showMessage(getErrorMsg(xhr)); }
        });
    });

    // 登入紀錄
    var loginLogUserId = null;
    var loginLogPage = 1;

    function escapeHtml(str) {
        if (!str) return '';
        return str.replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;').replace(/"/g,'&quot;');
    }

    /**
     * 把登入來源那一格畫出來
     *
     * ⚠⚠ 解析**在伺服器端做**（`App\Presenters\UserAgentPresenter`），
     * 這裡只負責排版。原本這裡有一份自己用正規表達式拆 UA 的 `parseUA()`，
     * 而 `layouts/app.blade.php` 還有第二份一模一樣的 —— 登入通知是伺服器端
     * 發的，再加一份就是三套規則各自維護。兩份 JS 都已經刪掉，現在三個出口
     * （這個彈窗、「我的登入紀錄」彈窗、Telegram 登入通知）看到的是同一份解析。
     *
     * ⚠ 「裝置」現在是桌機／手機／平板（需求方 2026-11-05 裁示）。
     * 原本顯示的是排版引擎（WebKit／Gecko）—— 使用者看到「WebKit」
     * 不知道那是什麼，對「這是不是我的裝置」毫無幫助。
     */
    function renderLoginDevice(log) {
        return '<div class="login-device">'
            + '<div><strong>' + I18N.log_os + '：</strong>' + escapeHtml(log.os) + '</div>'
            + '<div><strong>' + I18N.log_browser + '：</strong>' + escapeHtml(log.browser) + '</div>'
            + '<div><strong>' + I18N.log_device + '：</strong>' + escapeHtml(log.device_type) + '</div>'
            + '</div>';
    }

    function loadLoginLog(userId, page) {
        loginLogUserId = userId;
        loginLogPage = page || 1;
        var $tbody = $('#login-log-tbody');
        $tbody.html('<tr><td colspan="5" class="text-center py-3"><i class="fas fa-spinner fa-spin"></i></td></tr>');

        $.ajax({
            url: '/admin/accounts/ajax-login-log/' + userId,
            method: 'GET',
            data: { page: loginLogPage, per_page: 10 },
            success: function (res) {
                var rows = '';
                if (!res.data || res.data.length === 0) {
                    rows = '<tr><td colspan="5" class="text-center text-muted py-4">' + I18N.no_log + '</td></tr>';
                } else {
                    for (var i = 0; i < res.data.length; i++) {
                        var log = res.data[i];
                        var badge = log.is_success
                            ? '<span class="badge bg-success">' + escapeHtml(I18N.status_success) + '</span>'
                            : '<span class="badge bg-danger">' + escapeHtml(I18N.status_failed) + '</span>';
                        /*
                         * ⚠⚠ **前三格要掛 `col-tight`，後兩格要掛各自的 class。**
                         *
                         * 2026-11-25 跑版：`col-tight` 原本只掛在 `<th>` 上，
                         * 而欄寬是看**整欄**的內容算的 —— 所以那三欄沒有被縮到
                         * 內容寬，反而吃掉 630px，「登入裝置」只剩 86px，
                         * 「作業系統：」被逐字斷成三行（整格高 263px）。
                         *
                         * ⚠ 裝置與原因用 `min-width` 而不是 `nowrap`：
                         * `fail_reason` 是資料庫字串、長度不保證，禁止換行
                         * 會讓長訊息把表格撐到橫向捲動。
                         */
                        rows += '<tr>'
                            + '<td class="col-tight">' + escapeHtml(log.created_at) + '</td>'
                            + '<td class="col-tight"><code>' + escapeHtml(log.ip) + '</code></td>'
                            + '<td class="col-tight text-center">' + badge + '</td>'
                            + '<td class="col-login-device">' + renderLoginDevice(log) + '</td>'
                            + '<td class="col-login-reason' + (log.fail_reason ? '' : ' is-empty') + '">' + escapeHtml(log.fail_reason || '-') + '</td>'
                            + '</tr>';
                    }
                }
                $tbody.html(rows);

                // 分頁
                var $pag = $('#login-log-pagination');
                $pag.empty();
                if (res.meta && res.meta.last_page > 1) {
                    var html = '<nav><ul class="pagination pagination-sm mb-0">';
                    for (var p = 1; p <= res.meta.last_page; p++) {
                        var active = p === res.meta.current_page ? ' active' : '';
                        html += '<li class="page-item' + active + '"><a href="javascript:void(0)" class="page-link js-login-log-page" data-page="' + p + '">' + p + '</a></li>';
                    }
                    html += '</ul></nav>';
                    $pag.html(html);
                }
            },
            error: function () {
                $tbody.html('<tr><td colspan="5" class="text-center text-danger py-3">' + I18N.load_failed + '</td></tr>');
            }
        });
    }

    $(document).on('click', '.js-login-log', function () {
        var userId = $(this).data('id');
        var account = $(this).data('account');
        $('#login-log-title').text(I18N.login_log_title + ' — ' + account);
        loadLoginLog(userId, 1);
        showBsModal('modal-login-log');
    });

    $(document).on('click', '.js-login-log-page', function () {
        loadLoginLog(loginLogUserId, $(this).data('page'));
    });

    // 調整狀態
    $('#form-change-status').on('submit', function (e) {
        e.preventDefault();
        $.ajax({
            url: '/admin/accounts/ajax-update/' + $('#status-user-id').val(),
            method: 'PUT',
            headers: { 'X-CSRF-TOKEN': csrfToken },
            contentType: 'application/json',
            data: JSON.stringify({ status: parseInt($('input[name="status"]:checked').val(), 10) }),
            success: function () { location.reload(); },
            error: function (xhr) { showMessage(getErrorMsg(xhr)); }
        });
    });

    // ---------------------------------------------------------------
    //  通知開關：這個帳號要收哪幾種私訊
    // ---------------------------------------------------------------

    /*
     * 種類與標籤由後端給（constants.NOTICE.PERSONAL ＋ 語系），
     * 寫死在前端的話，以後加第五種通知要改兩個地方。
     */
    // ⚠ 這一個是物件不是字串，所以另開一個 data 屬性而不是塞進 I18N
    var noticeLabels = JSON.parse($config.attr('data-notice-labels'));

    $(document).on('click', '.js-notice', function () {
        var userId = $(this).data('id');

        $('#notice-user-id').val(userId);
        $('#notice-user-name').text($(this).data('name'));
        $('#notice-options').html('<p class="text-muted mb-0">' + I18N.loading + '</p>');

        new bootstrap.Modal(document.getElementById('modal-notice')).show();

        $.ajax({
            url: '/admin/accounts/ajax-notice/' + userId,
            headers: { 'X-CSRF-TOKEN': csrfToken },
            success: function (body) { renderNoticeOptions(body.all, body.enabled); },
            error: function (xhr) {
                $('#notice-options').html('<p class="text-danger mb-0">' + escapeHtml(getErrorMsg(xhr)) + '</p>');
            }
        });
    });

    /**
     * 畫出勾選框
     *
     * 勾起來 ＝ 會收到。DB 存的是相反的（關掉的那幾種），反轉在後端做。
     *
     * @param {Array} all     全部種類
     * @param {Array} enabled 這個人會收的
     */
    function renderNoticeOptions(all, enabled) {
        var html = all.map(function (key) {
            var checked = enabled.indexOf(key) !== -1 ? ' checked' : '';
            var label = noticeLabels[key] || key;

            return '<div class="form-check mb-2">' +
                '<input class="form-check-input js-notice-option" type="checkbox" value="' + key + '" id="notice-' + key + '"' + checked + '>' +
                '<label class="form-check-label" for="notice-' + key + '">' + label + '</label>' +
                '</div>';
        }).join('');

        $('#notice-options').html(html);
    }

    $('#form-notice').on('submit', function (e) {
        e.preventDefault();

        // 全部取消是合法的 —— 他就是什麼都不想收
        var notices = $('.js-notice-option:checked').map(function () { return this.value; }).get();

        $.ajax({
            url: '/admin/accounts/ajax-notice/' + $('#notice-user-id').val(),
            method: 'PUT',
            headers: { 'X-CSRF-TOKEN': csrfToken },
            contentType: 'application/json',
            data: JSON.stringify({ notices: notices }),
            success: function (body) {
                bootstrap.Modal.getInstance(document.getElementById('modal-notice')).hide();
                showMessage(body.message);
            },
            error: function (xhr) { showMessage(getErrorMsg(xhr)); }
        });
    });
});
