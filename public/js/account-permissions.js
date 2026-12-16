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
     * ⚠ 整份表單的勾選框只抓一次 —— 這一頁有 86 個，
     * 每次改動都重查一次 DOM 會讓「全選」那一下明顯頓一拍。
     */
    var $permissions = $form.find('input[name="permissions[]"]');

    /**
     * 更新一張卡片的「已勾 / 總數」與全選按鈕的文字
     *
     * ⚠ 按鈕文字看的是「這張卡是不是已經全勾了」而不是記一個開關狀態 ——
     * 使用者手動取消其中一個之後，按鈕該變回「全選」。
     *
     * @param {jQuery} $group 一張 `.permission-group`
     * @return {void}
     */
    function updateGroup($group) {
        var $items = $group.find('input[type="checkbox"]');
        var selected = $items.filter(':checked').length;
        var $button = $group.find('.js-toggle-all');

        $group.find('.permission-count').text(selected + ' / ' + $items.length);
        if (!$button.length) { return; }
        $button.text($button.data(selected === $items.length ? 'label-none' : 'label-all'));
    }

    /**
     * 更新工具列上的全頁總計
     *
     * @return {void}
     */
    function updateTotal() {
        $form.find('.permission-total span').text($permissions.filter(':checked').length + ' / ' + $permissions.length);
    }

    $form.find('.permission-group').each(function () { updateGroup($(this)); });
    updateTotal();

    $form.on('change', 'input[type="checkbox"]', function () {
        updateGroup($(this).closest('.permission-group'));
        updateTotal();
    });

    $form.on('click', '.js-toggle-all', function () {
        var $group = $(this).closest('.permission-group');
        var $items = $group.find('input[type="checkbox"]');
        $items.prop('checked', $items.is(':not(:checked)'));
        updateGroup($group);
        updateTotal();
    });

    $form.on('submit', function (e) {
        e.preventDefault();

        var keywords = [];

        $permissions.filter(':checked').each(function () {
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
