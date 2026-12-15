/**
 * 每日匯率
 *
 * 原本整段內嵌在 `admin/daily-rate/index.blade.php` 的 `<script>` 裡（150 行），
 * 2026-12-16 照 PROMPTS.md 的規範抽出來。
 *
 * ⚠⚠ **網址與文案一律從 `#dr-config` 的 data 屬性讀**，不要在這裡寫死 ——
 * JS 檔拿不到 `route()` 與 `trans()`，寫死的網址會在路由改名時安靜地 404，
 * 寫死的中文則是切 cn/en 時露餡。
 */
$(function () {
    var $config = $('#dr-config');

    // 這一頁不存在時（其他頁面誤載）就什麼都不做
    if ($config.length === 0) {
        return;
    }

    var csrfToken = $('meta[name="csrf-token"]').attr('content');

    /**
     * 讀設定值
     *
     * @param {string} key data 屬性名（不含 data- 前綴）
     * @return {string}
     */
    function cfg(key) {
        return $config.data(key);
    }

    /**
     * 跳訊息 Modal
     *
     * @param {string} msg
     */
    function showMessage(msg) {
        $('#modal-dr-msg-text').text(msg);

        // 另一個 modal 還在關閉動畫中就等它收完，不然 backdrop 會疊在一起
        var hasBackdrop = document.querySelectorAll('.modal-backdrop').length > 0;

        if (hasBackdrop) {
            setTimeout(function () { showBsModal('modal-dr-msg'); }, 400);
            return;
        }

        showBsModal('modal-dr-msg');
    }

    /**
     * 關掉訊息 Modal 之後重整
     *
     * ⚠ 綁在 `hidden.bs.modal` 而不是直接重整：重整要等他看完訊息，
     * 不然訊息會被重整洗掉，他只看到畫面閃一下。
     *
     * @return {void}
     */
    function reloadAfterMessage() {
        $('#modal-dr-msg').off('hidden.bs.modal.reload').on('hidden.bs.modal.reload', function () {
            location.reload();
        });
    }

    /**
     * 取後端回傳的訊息，沒有就用退路文案
     *
     * @param {object} body
     * @param {string} fallbackKey
     * @return {string}
     */
    function messageOf(body, fallbackKey) {
        if (body && body.message) {
            return body.message;
        }

        return cfg(fallbackKey);
    }

    /**
     * 取錯誤回應的訊息，沒有就用退路文案
     *
     * @param {object} xhr
     * @param {string} fallbackKey
     * @return {string}
     */
    function errorMessageOf(xhr, fallbackKey) {
        if (xhr && xhr.responseJSON && xhr.responseJSON.message) {
            return xhr.responseJSON.message;
        }

        return cfg(fallbackKey);
    }

    // 展開/收起時箭頭跟著轉
    $('#dr-template-section')
        .on('show.bs.collapse', function () {
            $('[data-bs-target="#dr-template-section"] .fa-chevron-down').addClass('fa-rotate-180');
        })
        .on('hide.bs.collapse', function () {
            $('[data-bs-target="#dr-template-section"] .fa-chevron-down').removeClass('fa-rotate-180');
        });

    // 設定匯率
    $('.js-dr-edit').on('click', function () {
        var $btn = $(this);

        $('#dr-edit-date').val($btn.data('date'));
        $('#dr-edit-rate').val($btn.data('rate'));
        showBsModal('modal-dr-edit');
    });

    $('#btn-dr-save-rate').on('click', function () {
        var $btn = $(this);

        $btn.prop('disabled', true);

        $.ajax({
            url: cfg('url-update-rate'),
            method: 'POST',
            headers: { 'X-CSRF-TOKEN': csrfToken },
            data: { date: $('#dr-edit-date').val(), rate: $('#dr-edit-rate').val() },
            success: function (body) {
                hideBsModal(document.getElementById('modal-dr-edit'));
                showMessage(messageOf(body, 'msg-saved'));
                reloadAfterMessage();
            },
            error: function (xhr) {
                showMessage(errorMessageOf(xhr, 'msg-save-failed'));
            },
            complete: function () { $btn.prop('disabled', false); }
        });
    });

    // 立即報價：會真的發訊息，所以先確認
    $('#btn-dr-ask-now').on('click', function () {
        showBsModal('modal-dr-ask-confirm');
    });

    $('#btn-dr-ask-confirm').on('click', function () {
        var $btn = $(this);

        $btn.prop('disabled', true);

        $.ajax({
            url: cfg('url-ask-now'),
            method: 'POST',
            headers: { 'X-CSRF-TOKEN': csrfToken },
            success: function (body) {
                hideBsModal(document.getElementById('modal-dr-ask-confirm'));
                showMessage(messageOf(body, 'msg-ask-sent'));
                // 報價會建立今天那筆紀錄，關掉訊息後重整才看得到
                reloadAfterMessage();
            },
            error: function (xhr) {
                hideBsModal(document.getElementById('modal-dr-ask-confirm'));
                showMessage(errorMessageOf(xhr, 'msg-ask-send-failed'));
            },
            complete: function () { $btn.prop('disabled', false); }
        });
    });

    // 截圖測試：只驗證截得到圖，不會動到今天的報價紀錄
    $('#btn-dr-test-shot').on('click', function () {
        var $btn = $(this);

        $btn.prop('disabled', true);

        $.ajax({
            url: cfg('url-test-screenshot'),
            method: 'POST',
            headers: { 'X-CSRF-TOKEN': csrfToken },
            success: function (body) {
                showMessage(messageOf(body, 'msg-shot-sent'));
            },
            error: function (xhr) {
                showMessage(errorMessageOf(xhr, 'msg-shot-failed'));
            },
            complete: function () { $btn.prop('disabled', false); }
        });
    });

    // 公版預覽：走後端渲染，看到的排版就是實際送出去的
    $('#btn-dr-preview').on('click', function () {
        var $btn = $(this);

        $btn.prop('disabled', true);

        $.ajax({
            url: cfg('url-preview-template'),
            method: 'POST',
            headers: { 'X-CSRF-TOKEN': csrfToken },
            data: { template: $('#dr-template').val() },
            success: function (body) {
                $('#dr-preview-box').text(body.text || '');
                $('#dr-preview-wrap').removeClass('d-none');
            },
            error: function (xhr) {
                showMessage(errorMessageOf(xhr, 'msg-preview-failed'));
            },
            complete: function () { $btn.prop('disabled', false); }
        });
    });

    $('#btn-dr-save-template').on('click', function () {
        var $btn = $(this);
        var $field = $('#dr-template');

        // 存檔中鎖住欄位，避免等回傳的空檔又被改掉
        $btn.prop('disabled', true);
        $field.prop('disabled', true);

        $.ajax({
            url: cfg('url-update-template'),
            method: 'POST',
            headers: { 'X-CSRF-TOKEN': csrfToken },
            data: { template: $field.val() },
            success: function (body) {
                showMessage(messageOf(body, 'msg-template-saved'));
            },
            error: function (xhr) {
                showMessage(errorMessageOf(xhr, 'msg-template-save-failed'));
            },
            complete: function () {
                $btn.prop('disabled', false);
                $field.prop('disabled', false);
            }
        });
    });
});
