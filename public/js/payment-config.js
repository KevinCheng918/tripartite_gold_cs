/**
 * 繳款設定
 *
 * 原本整段內嵌在 `admin/payment-config/index.blade.php` 的 `<script>` 裡（199 行），
 * 2026-12-16 照 PROMPTS.md 的規範抽出來。
 *
 * ⚠⚠ **網址與文案一律從 `#pc-config` 的 data 屬性讀。** 原本這一支裡面有
 * **四個寫死的網址路徑**（`/admin/payment-config/ajax-update/` 之類）——
 * 路由改名時那些會安靜地 404，而且 `php artisan route:list` 上看不出有人在用。
 */
$(function () {
    var $config = $('#pc-config');

    // 這一頁不存在時（其他頁面誤載）就什麼都不做
    if ($config.length === 0) {
        return;
    }

    var csrfToken = $('meta[name="csrf-token"]').attr('content');
    var deleteId = null;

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
     * 把網址樣板裡的 `__ID__` 換成實際 id
     *
     * ⚠ 用佔位字串而不是在 JS 裡自己拼路徑 —— 路徑長什麼樣子由 `route()` 決定，
     * 這裡只負責填值。
     *
     * @param {string} key
     * @param {number|string} id
     * @return {string}
     */
    function urlFor(key, id) {
        return String(cfg(key)).replace('__ID__', id);
    }

    /**
     * 跳訊息 Modal
     *
     * @param {string} msg
     */
    function showMessage(msg) {
        $('#modal-pc-msg-text').text(msg);

        // 另一個 modal 還在關閉動畫中就等它收完，不然 backdrop 會疊在一起
        var hasBackdrop = document.querySelectorAll('.modal-backdrop').length > 0;

        if (hasBackdrop) {
            setTimeout(function () { showBsModal('modal-pc-msg'); }, 400);
            return;
        }

        showBsModal('modal-pc-msg');
    }

    /**
     * 關掉訊息 Modal 之後重整
     *
     * @return {void}
     */
    function reloadAfterMessage() {
        $('#modal-pc-msg').off('hidden.bs.modal.reload').on('hidden.bs.modal.reload', function () {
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

    // 篩選
    $('#btn-filter').on('click', function () {
        var systemId = $('#filter-system').val();
        var query = systemId ? '?system_id=' + encodeURIComponent(systemId) : '';

        location.href = cfg('url-index') + query;
    });

    // 新增 Modal 清空
    $('[data-bs-target="#modal-payment-config"]').on('click', function () {
        $('#config-id').val('');
        $('#form-payment-config')[0].reset();
        $('#modal-payment-config .modal-title').text(cfg('label-create'));
    });

    // 編輯
    $('.js-edit-config').on('click', function () {
        var $btn = $(this);

        $('#config-id').val($btn.data('id'));
        $('#config-system').val($btn.data('system-id'));
        $('#config-title').val($btn.data('title'));
        $('#config-content').val($btn.data('content'));
        $('#config-template').val($btn.data('template'));
        $('#config-topup-template').val($btn.data('topup-template'));
        $('#config-sort').val($btn.data('sort'));
        $('#config-image').val('');
        $('#modal-payment-config .modal-title').text(cfg('label-edit'));
        showBsModal('modal-payment-config');
    });

    // 新增/編輯提交
    $('#form-payment-config').on('submit', function (e) {
        e.preventDefault();

        var id = $('#config-id').val();
        var url = id ? urlFor('url-update', id) : cfg('url-store');

        /*
         * ⚠ 用 FormData 而不是序列化表單：要夾帶圖片檔。
         * 所以 `processData` 與 `contentType` 都得關掉。
         */
        var formData = new FormData();

        formData.append('system_id', $('#config-system').val());
        formData.append('title', $('#config-title').val());
        formData.append('content', $('#config-content').val());
        formData.append('template', $('#config-template').val());
        formData.append('topup_template', $('#config-topup-template').val());
        formData.append('sort_order', $('#config-sort').val());

        var imageFile = document.getElementById('config-image').files[0];

        if (imageFile) {
            formData.append('image', imageFile);
        }

        $.ajax({
            url: url,
            method: 'POST',
            headers: { 'X-CSRF-TOKEN': csrfToken },
            data: formData,
            processData: false,
            contentType: false,
            success: function (body) {
                hideBsModal(document.getElementById('modal-payment-config'));
                showMessage(messageOf(body, 'msg-updated'));
                // OK 按下後 reload
                reloadAfterMessage();
            },
            error: function (xhr) {
                showMessage(errorMessageOf(xhr, 'msg-action-failed'));
            }
        });
    });

    // 刪除
    $('.js-delete-config').on('click', function () {
        var $btn = $(this);

        deleteId = $btn.data('id');

        /*
         * ⚠ 用 `.text()` 逐格塞，不要把名稱直接串進 HTML 字串 ——
         * 繳款方式與系統名稱都是使用者自己填的，串進去就是一個 XSS。
         */
        var $detail = $(
            '<table class="table table-sm text-center"><tbody>' +
            '<tr><th style="width:80px"></th><td></td></tr>' +
            '<tr><th></th><td></td></tr>' +
            '</tbody></table>'
        );

        $detail.find('tr').eq(0).find('th').text(cfg('label-field-system'));
        $detail.find('tr').eq(0).find('td').text($btn.data('system'));
        $detail.find('tr').eq(1).find('th').text(cfg('label-field-name'));
        $detail.find('tr').eq(1).find('td').text($btn.data('title'));

        $('#pc-delete-detail').empty().append($detail);
        showBsModal('modal-pc-confirm');
    });

    $('#btn-confirm-delete').on('click', function () {
        if (!deleteId) {
            return;
        }

        $.ajax({
            url: urlFor('url-delete', deleteId),
            method: 'DELETE',
            headers: { 'X-CSRF-TOKEN': csrfToken },
            success: function () { location.reload(); },
            error: function (xhr) {
                hideBsModal(document.getElementById('modal-pc-confirm'));
                showMessage(errorMessageOf(xhr, 'msg-delete-failed'));
            }
        });
    });

    // 測試補點訊息：只發到內部支援群組，客戶收不到，所以不用確認視窗
    $('.js-test-topup').on('click', function () {
        var $btn = $(this);

        $btn.prop('disabled', true);

        $.ajax({
            url: urlFor('url-test-topup', $btn.data('id')),
            method: 'POST',
            headers: { 'X-CSRF-TOKEN': csrfToken },
            success: function (body) {
                showMessage(messageOf(body, 'msg-sent'));
            },
            error: function (xhr) {
                showMessage(errorMessageOf(xhr, 'msg-send-failed'));
            },
            complete: function () { $btn.prop('disabled', false); }
        });
    });

    // ── 站台餘點告警設定 ──

    // 展開/收起時箭頭跟著轉，否則看不出目前是開還是關
    $('#pc-alert-section')
        .on('show.bs.collapse', function () {
            $('[data-bs-target="#pc-alert-section"] .fa-chevron-down').addClass('fa-rotate-180');
        })
        .on('hide.bs.collapse', function () {
            $('[data-bs-target="#pc-alert-section"] .fa-chevron-down').removeClass('fa-rotate-180');
        });

    /*
     * 預覽走後端的 render-template，不在前端自己做字串替換 ——
     * 變數代換只有一份實作，客服看到的就是客戶會收到的。
     */
    $('#btn-pc-alert-preview').on('click', function () {
        var $btn = $(this);

        $btn.prop('disabled', true);

        $.ajax({
            url: cfg('url-render-template'),
            method: 'POST',
            headers: { 'X-CSRF-TOKEN': csrfToken },
            data: {
                template: $('#pc-alert-template').val(),
                station: cfg('label-preview-station'),
                // 範例點數，只為了看格式；實際數字由每天的同步帶入
                credit: '16390.94',
                threshold: $('#pc-alert-threshold').val()
            },
            success: function (body) {
                $('#pc-alert-preview-box').text(body.text || '');
                $('#pc-alert-preview-wrap').removeClass('d-none');
            },
            error: function (xhr) {
                showMessage(errorMessageOf(xhr, 'msg-preview-failed'));
            },
            complete: function () { $btn.prop('disabled', false); }
        });
    });

    $('#btn-pc-alert-save').on('click', function () {
        var $btn = $(this);
        var $fields = $('#pc-alert-threshold, #pc-alert-template');

        // 存檔中鎖住欄位，避免等回傳的空檔又被改掉
        $btn.prop('disabled', true);
        $fields.prop('disabled', true);

        $.ajax({
            url: cfg('url-alert-setting'),
            method: 'POST',
            headers: { 'X-CSRF-TOKEN': csrfToken },
            data: {
                alert_template: $('#pc-alert-template').val(),
                threshold: $('#pc-alert-threshold').val()
            },
            success: function (body) {
                showMessage(messageOf(body, 'msg-alert-saved'));
            },
            error: function (xhr) {
                showMessage(errorMessageOf(xhr, 'msg-alert-save-failed'));
            },
            complete: function () {
                $btn.prop('disabled', false);
                $fields.prop('disabled', false);
            }
        });
    });
});
