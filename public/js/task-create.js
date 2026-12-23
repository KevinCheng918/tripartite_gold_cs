(function ($) {
    'use strict';

    // 專案切換也會取消勾選，摘要一律從目前的 checkbox 重新取得。
    function refreshPeople(panel) {
        var $panel = $(panel);
        var $summary = $panel.find('summary span');
        var names = $panel.find('input:checked').map(function () {
            return $(this).siblings('span').text();
        }).get();

        $summary.text(names.length ? names.join(', ') : $summary.data('empty'));
        $summary.toggleClass('has-people', names.length > 0);
        $panel.find('.tc-empty').toggle(!$panel.find('.js-people-row').filter(function () {
            return this.style.display !== 'none';
        }).length);
    }

    $(document).on('change', '#form-task .tc-list input', function () {
        refreshPeople(this.closest('details'));
    });

    function resetPanels() {
        $('#form-task details').each(function () {
            this.open = false;
            refreshPeople(this);
        });
    }

    function editorOptions() {
        return {
            selector: '#task-description',
            height: window.matchMedia('(max-width: 540px), (max-height: 500px)').matches ? 230 : 300
        };
    }

    window.taskCreate = { resetPanels: resetPanels, editorOptions: editorOptions };
})(jQuery);
