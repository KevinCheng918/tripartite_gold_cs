/**
 * 權限設定頁
 *
 * 原本整段內嵌在 `permissions.blade.php` 的 `<script>` 裡，
 * 2026-12-16 重整那一頁時照 PROMPTS.md 的規範抽出來。
 *
 * ⚠ 文案與網址一律走 data 屬性，不要在這裡寫死 ——
 * 寫死的話切 cn/en 會露出繁體中文，而且 JS 檔拿不到 `trans()`。
 */
$(function () {
    var $form = $('#form-permissions');

    // 這一頁不存在時（其他頁面誤載）就什麼都不做
    if ($form.length === 0) {
        return;
    }

    var csrfToken = $('meta[name="csrf-token"]').attr('content');
    var $messageText = $('#modal-perm-message-text');

    /**
     * 跳訊息 Modal
     *
     * @param {string} msg
     */
    function showMessage(msg) {
        $messageText.text(msg);
        showBsModal('modal-perm-message');
    }

    /*
     * 卡片的全選／取消全選。
     *
     * ⚠ 判準是「這張卡是不是已經全勾了」而不是記一個開關狀態 ——
     * 使用者手動取消其中一個之後，按鈕該變回「全選」。
     */
    $('.js-toggle-all').on('click', function () {
        var $button = $(this);
        var $checkboxes = $button.closest('.card').find('input[type="checkbox"]');
        var allChecked = $checkboxes.length === $checkboxes.filter(':checked').length;

        $checkboxes.prop('checked', !allChecked);
        $button.text(allChecked ? $button.data('label-all') : $button.data('label-none'));
    });

    $form.on('submit', function (e) {
        e.preventDefault();

        var keywords = [];

        $('input[name="permissions[]"]:checked').each(function () {
            keywords.push($(this).val());
        });

        $.ajax({
            url: $form.data('save-url'),
            method: 'POST',
            headers: { 'X-CSRF-TOKEN': csrfToken },
            contentType: 'application/json',
            data: JSON.stringify({ permissions: keywords }),
            success: function () {
                showMessage($messageText.data('msg-saved'));
            },
            error: function () {
                showMessage($messageText.data('msg-failed'));
            }
        });
    });
});
