/** 手機在原頁檢視圖片，保留底下的表單、彈窗及捲動位置。 */
(function () {
    'use strict';

    var viewer = document.getElementById('mobile-image-viewer');
    if (!viewer) { return; }

    var mobile = window.matchMedia('(max-width: 767.98px), (hover: none) and (pointer: coarse)');
    var image = viewer.querySelector('img');
    var error = viewer.querySelector('[role="status"]');
    var bar = viewer.querySelector('.miv-bar');
    var viewport = window.visualViewport;
    var trigger;
    var entry;
    var sequence = 0;

    // 雙指放大時，關閉列仍放在目前看得見的區域。
    function positionBar() {
        if (!viewport) { return; }
        bar.style.width = viewport.width * viewport.scale + 'px';
        bar.style.transform = 'translate3d(' + viewport.offsetLeft + 'px,' + viewport.offsetTop +
            'px,0) scale(' + (1 / viewport.scale) + ')';
    }

    function hide() {
        if (!viewer.hasAttribute('open')) { return; }
        if (viewport) {
            viewport.removeEventListener('resize', positionBar);
            viewport.removeEventListener('scroll', positionBar);
        }
        if (viewer.close) { viewer.close(); } else { viewer.removeAttribute('open'); }
        document.documentElement.classList.remove('miv-open');
        image.removeAttribute('src');
        if (trigger && trigger.isConnected) { trigger.focus({ preventScroll: true }); }
        trigger = null;
        entry = null;
    }

    function dismiss() {
        // 只有本次預覽成功加入的那一筆能退，避免把使用者帶離原頁。
        var pop = entry && history.state && history.state.mobileImageViewer === entry;
        hide();
        if (pop) { history.back(); }
    }

    /**
     * @param {string} src 圖片網址或尚未送出的本機圖片
     * @param {HTMLElement} source 原始觸發元素
     * @param {string} [name] 圖片說明
     * @returns {boolean} 手機已接手時，呼叫端略過原本的桌機流程
     */
    function open(src, source, name) {
        if (!mobile.matches || !src) { return false; }
        if (viewer.hasAttribute('open')) { return true; }

        trigger = source;
        image.alt = name || viewer.getAttribute('aria-label');
        error.hidden = true;
        image.hidden = false;
        image.src = src;
        document.documentElement.classList.add('miv-open');
        if (viewer.showModal) {
            viewer.showModal();
        } else {
            viewer.setAttribute('open', '');
            bar.querySelector('button').focus();
        }
        if (viewport) {
            positionBar();
            viewport.addEventListener('resize', positionBar);
            viewport.addEventListener('scroll', positionBar);
        }

        // 不將圖片網址或內容存入歷史，返回時只需辨識預覽狀態。
        try {
            entry = Date.now() + '-' + (++sequence);
            history.pushState({ mobileImageViewer: entry }, '');
        } catch (exception) {
            entry = null;
            console.warn('Image preview history unavailable', exception.name);
        }
        return true;
    }

    image.addEventListener('error', function () {
        if (!viewer.hasAttribute('open')) { return; }
        image.hidden = true;
        error.hidden = false;
    });
    viewer.addEventListener('click', function (event) {
        if (event.target.closest('[data-miv-close], .miv-stage')) { dismiss(); }
    });
    viewer.addEventListener('cancel', function (event) {
        event.preventDefault();
        dismiss();
    });
    window.addEventListener('popstate', function (event) {
        if (entry && (!event.state || event.state.mobileImageViewer !== entry)) { hide(); }
    });

    // 只接管原本會另開原圖的連結，保留檔案下載與一般超連結。
    var links = [
        '#memo-preview-images a', '#topup-images-body a',
        '#activity-modal-body .td-compare a', '#side-panel-body .attachment-item a',
        '#panel-comments a', '#side-panel-body .tb-content a'
    ].join(',');
    document.addEventListener('click', function (event) {
        if (!mobile.matches || event.defaultPrevented || event.button !== 0 ||
            event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) { return; }
        var link = event.target.closest(links);
        if (!link || link.hasAttribute('download')) { return; }
        var thumb = link.querySelector('img');
        if (!thumb || link.href !== thumb.src) { return; }
        if (open(link.href, link, thumb.alt)) { event.preventDefault(); }
    });

    window.MobileImageViewer = { open: open };
})();
