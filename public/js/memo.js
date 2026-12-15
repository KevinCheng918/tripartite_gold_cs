/**
 * 備忘錄（需求方 2026-12-15）
 *
 * 詳見 .claude/knowledge/features/memo.md
 */
(function () {
    'use strict';

    var root = document.getElementById('memo-app');
    if (!root) { return; }

    var I18N = JSON.parse(root.dataset.i18n || '{}');
    var CANDIDATES = JSON.parse(root.dataset.candidates || '[]');
    var CAN_VIEW_ALL = root.dataset.canViewAll === '1';

    var REMIND_NONE = 0;
    var REMIND_ONCE = 1;
    var REMIND_REPEAT = 2;

    var csrfToken = document.querySelector('meta[name="csrf-token"]')
        ? document.querySelector('meta[name="csrf-token"]').getAttribute('content')
        : '';

    /** @type {Array} 我的備忘錄（目前載入的那一份）*/
    var mineData = [];

    /** @type {Array} 這次新選、還沒上傳的圖片 */
    var newFiles = [];

    /**
     * 編輯時「要留下來的既有圖片」。
     *
     * ⚠ 存的是**索引**不是路徑 —— 後端只收索引（路徑最後會被私訊出去，
     * 收路徑等於讓人指定伺服器上任意檔案）。叉掉某一張之後，
     * 剩下的索引不會重新編號。
     *
     * @type {Array<{index:number, name:string, url:string}>}
     */
    var keepImages = [];

    // ---------------------------------------------------------------
    //  小工具
    // ---------------------------------------------------------------

    function escapeHtml(value) {
        var el = document.createElement('span');
        el.textContent = value === null || value === undefined ? '' : value;

        return el.innerHTML;
    }

    /** 屬性值要用它：escapeHtml 不跳脫雙引號，放進 title="…" 會被拆爛 */
    function escapeAttr(value) {
        return escapeHtml(value).replace(/"/g, '&quot;');
    }

    function showMsg(text) {
        document.getElementById('modal-memo-msg-text').textContent = text;
        bootstrapModal('modal-memo-msg').show();
    }

    function showConfirm(text, onOk) {
        document.getElementById('modal-memo-confirm-text').textContent = text;

        var btn = document.getElementById('btn-memo-confirm-ok');
        // ⚠ 先換掉節點解綁：連開兩次會把上一次的 callback 一起觸發
        var fresh = btn.cloneNode(true);
        btn.parentNode.replaceChild(fresh, btn);

        fresh.addEventListener('click', function () {
            bootstrapModal('modal-memo-confirm').hide();
            onOk();
        });

        bootstrapModal('modal-memo-confirm').show();
    }

    function bootstrapModal(id) {
        return bootstrap.Modal.getOrCreateInstance(document.getElementById(id));
    }

    // ---------------------------------------------------------------
    //  清單
    // ---------------------------------------------------------------

    /**
     * 畫一張卡片
     *
     * @param {Object}  memo
     * @param {boolean} readonly 全部備忘錄那一頁是唯讀的（需求方指定管理者只能看）
     * @returns {string}
     */
    function renderCard(memo, readonly) {
        var html = '<div class="memo-card" data-id="' + memo.id + '">';

        html += '<div class="memo-card__title">' + escapeHtml(memo.title) + '</div>';

        if (memo.content) {
            html += '<div class="memo-card__content">' + escapeHtml(memo.content) + '</div>';
        }

        if ((memo.images || []).length) {
            html += '<div class="memo-card__thumbs">';
            memo.images.forEach(function (img) {
                if (!img.url) { return; }
                html += '<img src="' + escapeAttr(img.url) + '" alt="' + escapeAttr(img.name) + '">';
            });
            html += '</div>';
        }

        html += '<div>' + remindBadge(memo) + '</div>';

        if ((memo.recipients || []).length) {
            html += '<div class="memo-card__meta">' + escapeHtml(I18N.field_recipient) + '：'
                + memo.recipients.map(function (r) {
                    return escapeHtml(r.name) + (r.disabled ? escapeHtml(I18N.recipient_disabled) : '');
                }).join('、')
                + '</div>';
        }

        html += '<div class="memo-card__meta">';
        if (readonly) {
            html += escapeHtml(I18N.field_owner) + '：' + escapeHtml(memo.owner_name || '-') + ' · ';
        }
        html += escapeHtml(memo.updated_at || '');
        html += '</div>';

        if (!readonly) {
            html += '<div class="d-flex gap-2">'
                + '<button type="button" class="btn btn-sm btn-outline-secondary js-memo-edit">'
                + '<i class="fas fa-edit me-1"></i>' + escapeHtml(I18N.btn_edit) + '</button>'
                + '<button type="button" class="btn btn-sm btn-outline-danger js-memo-delete">'
                + '<i class="fas fa-trash-alt me-1"></i>' + escapeHtml(I18N.btn_delete) + '</button>'
                + '</div>';
        }

        return html + '</div>';
    }

    /**
     * 提醒方式的標籤
     *
     * ⚠ 建立者停用時要標「已停止提醒」（需求方 2026-12-15）——
     * 不標的話他會以為提醒還在跑。
     */
    function remindBadge(memo) {
        if (memo.owner_disabled) {
            return '<span class="memo-badge memo-badge--stopped">' + escapeHtml(I18N.owner_disabled) + '</span>';
        }

        if (memo.remind_type === REMIND_ONCE) {
            return '<span class="memo-badge memo-badge--once">'
                + escapeHtml(I18N.remind_once) + ' · ' + escapeHtml(memo.remind_at || '') + '</span>';
        }

        if (memo.remind_type === REMIND_REPEAT) {
            var days = (memo.remind_weekdays || []).length
                ? memo.remind_weekdays.map(function (d) { return I18N['weekday_' + d]; }).join('')
                : I18N.weekday_every;

            return '<span class="memo-badge memo-badge--repeat">'
                + escapeHtml(I18N.remind_repeat) + ' · ' + escapeHtml(days) + ' ' + escapeHtml(memo.remind_time || '') + '</span>';
        }

        return '<span class="memo-badge">' + escapeHtml(I18N.remind_none) + '</span>';
    }

    /**
     * @param {string}  containerId
     * @param {Array}   items
     * @param {boolean} readonly
     * @param {boolean} searching 有沒有在搜尋（空狀態的字不一樣）
     */
    function renderList(containerId, items, readonly, searching) {
        var el = document.getElementById(containerId);
        if (!el) { return; }

        if (!items.length) {
            /*
             * ⚠ 「還沒有備忘錄」與「搜不到」是兩件事 ——
             * 搜不到卻寫「還沒有」會讓人以為資料不見了。
             */
            el.innerHTML = '<div class="memo-empty">'
                + escapeHtml(searching ? I18N.empty_search : I18N.empty) + '</div>';
            return;
        }

        el.innerHTML = items.map(function (m) { return renderCard(m, readonly); }).join('');
    }

    function loadMine() {
        var keyword = document.getElementById('memo-search').value.trim();

        fetchJson('/admin/memo/ajax-mine' + (keyword ? '?keyword=' + encodeURIComponent(keyword) : ''))
            .then(function (body) {
                mineData = (body && body.data) || [];
                renderList('memo-mine-list', mineData, false, keyword.length > 0);
            });
    }

    function loadAll() {
        if (!CAN_VIEW_ALL) { return; }

        var params = [];
        var userId = document.getElementById('memo-filter-user').value;
        var keyword = document.getElementById('memo-all-search').value.trim();

        if (userId) { params.push('user_id=' + encodeURIComponent(userId)); }
        if (keyword) { params.push('keyword=' + encodeURIComponent(keyword)); }

        fetchJson('/admin/memo/ajax-all' + (params.length ? '?' + params.join('&') : ''))
            .then(function (body) {
                renderList('memo-all-list', (body && body.data) || [], true, keyword.length > 0);
            });
    }

    function fetchJson(url) {
        return fetch(url, { headers: { 'X-CSRF-TOKEN': csrfToken, 'Accept': 'application/json' } })
            .then(function (res) { return res.json(); });
    }

    // ---------------------------------------------------------------
    //  表單
    // ---------------------------------------------------------------

    /**
     * 開視窗
     *
     * @param {Object|null} memo null＝新增
     */
    function openModal(memo) {
        document.getElementById('modal-memo-title').textContent = memo ? I18N.btn_edit : I18N.btn_add;
        document.getElementById('memo-id').value = memo ? memo.id : '';
        document.getElementById('memo-title').value = memo ? memo.title : '';
        document.getElementById('memo-content').value = memo ? (memo.content || '') : '';

        // 上一次選到一半的檔案不能留到這一次
        document.getElementById('memo-images').value = '';
        newFiles = [];
        renderNewFiles();

        keepImages = (memo && memo.images ? memo.images : []).map(function (img, i) {
            return { index: i, name: img.name, url: img.url };
        });
        renderKeepImages();

        var type = memo ? memo.remind_type : REMIND_NONE;
        document.querySelectorAll('input[name="memo_remind_type"]').forEach(function (r) {
            r.checked = parseInt(r.value, 10) === type;
        });

        document.getElementById('memo-remind-at').value = memo && memo.remind_at
            ? memo.remind_at.replace(' ', 'T')
            : '';
        document.getElementById('memo-remind-time').value = (memo && memo.remind_time) || '';

        var days = (memo && memo.remind_weekdays) || [];
        document.getElementById('memo-weekday-every').checked = days.length === 0;
        document.querySelectorAll('.memo-weekday').forEach(function (c) {
            c.checked = days.indexOf(parseInt(c.value, 10)) !== -1;
        });

        renderRecipients((memo && memo.recipients ? memo.recipients : []).map(function (r) { return r.id; }));
        syncRemindFields();

        bootstrapModal('modal-memo').show();
    }

    /**
     * 依選到的提醒方式顯示對應欄位
     *
     * ⚠ 全部攤在畫面上的話，使用者會同時填「單次的時間」與「固定的時刻」，
     * 而只有其中一個會生效 —— 他不會知道哪一個。
     */
    function syncRemindFields() {
        var type = selectedRemindType();

        document.getElementById('memo-once-wrap').classList.toggle('d-none', type !== REMIND_ONCE);
        document.getElementById('memo-repeat-wrap').classList.toggle('d-none', type !== REMIND_REPEAT);
        document.getElementById('memo-recipient-wrap').classList.toggle('d-none', type === REMIND_NONE);
    }

    function selectedRemindType() {
        var checked = document.querySelector('input[name="memo_remind_type"]:checked');

        return checked ? parseInt(checked.value, 10) : REMIND_NONE;
    }

    /**
     * 被提醒人的勾選清單
     *
     * ⚠ 候選名單來自後端的 `getDmCandidates()` —— 那是「**收得到私訊**」
     * 的人，不是「填了 Telegram 帳號」的人。沒綁定的會被標出來並擋住儲存
     * （需求方 2026-12-15）。
     *
     * @param {Array<number>} selectedIds
     */
    function renderRecipients(selectedIds) {
        var html = CANDIDATES.map(function (u) {
            var unbound = !(u.telegram_user_id && u.telegram_dm_ready);
            var checked = selectedIds.indexOf(u.id) !== -1 ? ' checked' : '';

            return '<div class="form-check">'
                + '<input class="form-check-input memo-recipient" type="checkbox" value="' + u.id + '"'
                + ' id="memo-recipient-' + u.id + '" data-unbound="' + (unbound ? '1' : '0') + '"' + checked + '>'
                + '<label class="form-check-label" for="memo-recipient-' + u.id + '">'
                + escapeHtml(u.nickname)
                + (unbound ? '<span class="text-danger">' + escapeHtml(I18N.recipient_unbound) + '</span>' : '')
                + '</label></div>';
        }).join('');

        document.getElementById('memo-recipient-list').innerHTML = html;
    }

    function renderKeepImages() {
        var wrap = document.getElementById('memo-existing-wrap');
        var list = document.getElementById('memo-existing-list');

        wrap.classList.toggle('d-none', keepImages.length === 0);
        list.innerHTML = keepImages.map(function (img) {
            return '<div class="memo-thumb" data-index="' + img.index + '">'
                + '<img src="' + escapeAttr(img.url) + '" alt="' + escapeAttr(img.name) + '">'
                + '<span class="memo-thumb__remove bg-white">'
                + '<button type="button" class="btn-close js-keep-remove" style="font-size:0.5rem"></button>'
                + '</span></div>';
        }).join('');
    }

    function renderNewFiles() {
        var list = document.getElementById('memo-new-list');

        list.innerHTML = '';

        newFiles.forEach(function (file, idx) {
            var wrap = document.createElement('div');
            wrap.className = 'memo-thumb';

            var img = document.createElement('img');
            img.alt = file.name;

            // 還沒上傳，沒有網址可用 —— 讀成 data URL 當縮圖
            var reader = new FileReader();
            reader.onload = function (e) { img.src = e.target.result; };
            reader.readAsDataURL(file);

            var span = document.createElement('span');
            span.className = 'memo-thumb__remove bg-white';

            var btn = document.createElement('button');
            btn.type = 'button';
            btn.className = 'btn-close';
            btn.style.fontSize = '0.5rem';
            /*
             * ⚠ 用閉包抓住 file 本身再比對，不要抓 idx ——
             * 刪掉前面那一張之後，後面每一張的 idx 都位移了，
             * 照 idx 刪會刪到錯的那一張。
             */
            btn.addEventListener('click', function () {
                newFiles = newFiles.filter(function (f) { return f !== file; });
                renderNewFiles();
            });

            span.appendChild(btn);
            wrap.appendChild(img);
            wrap.appendChild(span);
            list.appendChild(wrap);
        });
    }

    /**
     * 送出
     */
    function submitForm(event) {
        event.preventDefault();

        var type = selectedRemindType();
        var recipients = Array.prototype.slice.call(document.querySelectorAll('.memo-recipient:checked'));

        /*
         * ⚠ 勾了「未綁定」的人就擋下來（需求方 2026-12-15）——
         * 設定的人要在**當下**知道對方收不到，而不是三個月後對方說
         * 「我沒收到過」。後端沒辦法擋這個（綁定狀態隨時會變），
         * 所以這一關只在前端，純粹是**提早告知**。
         */
        if (type !== REMIND_NONE) {
            var unbound = recipients.filter(function (c) { return c.dataset.unbound === '1'; });

            if (unbound.length) {
                showMsg(I18N.recipient_hint);
                return;
            }
        }

        var id = document.getElementById('memo-id').value;
        var form = new FormData();

        form.append('title', document.getElementById('memo-title').value.trim());
        form.append('content', document.getElementById('memo-content').value.trim());
        form.append('remind_type', type);

        if (type === REMIND_ONCE) {
            // datetime-local 給的是 `YYYY-MM-DDTHH:mm`，後端要的是空白分隔
            form.append('remind_at', document.getElementById('memo-remind-at').value.replace('T', ' '));
        }

        if (type === REMIND_REPEAT) {
            form.append('remind_time', document.getElementById('memo-remind-time').value);

            /*
             * ⚠ 勾「每天」就**一個星期都不送** —— 後端把空的存成 null（＝每天）。
             * 送 7 個也會動，但那樣資料上分不出「他選了每天」與
             * 「他剛好七天都勾」。
             */
            if (!document.getElementById('memo-weekday-every').checked) {
                document.querySelectorAll('.memo-weekday:checked').forEach(function (c) {
                    form.append('remind_weekdays[]', c.value);
                });
            }
        }

        if (type !== REMIND_NONE) {
            recipients.forEach(function (c) { form.append('recipient_ids[]', c.value); });
        }

        newFiles.forEach(function (f) { form.append('images[]', f); });

        // ⚠ 編輯時送「要留下哪幾張」的索引；沒送＝一張都不留
        if (id) {
            keepImages.forEach(function (img) { form.append('keep_image_indexes[]', img.index); });
        }

        var btn = document.getElementById('btn-memo-save');
        btn.disabled = true;

        fetch(id ? '/admin/memo/ajax-update/' + id : '/admin/memo/ajax-store', {
            method: 'POST',
            headers: { 'X-CSRF-TOKEN': csrfToken, 'Accept': 'application/json' },
            body: form
        })
            .then(function (res) { return res.json().then(function (b) { return { ok: res.ok, body: b }; }); })
            .then(function (r) {
                btn.disabled = false;

                if (!r.ok) {
                    showMsg(firstError(r.body));
                    return;
                }

                bootstrapModal('modal-memo').hide();
                showMsg(r.body.message);
                loadMine();
            })
            .catch(function () {
                btn.disabled = false;
                showMsg(I18N.msg.save_failed);
            });
    }

    /**
     * 從驗證回應裡挑第一句話出來
     *
     * ⚠ 422 的 `errors` 是「欄位 → 訊息陣列」，直接印 `message` 只會得到
     * 「The given data was invalid.」—— 使用者看不出要改哪裡。
     */
    function firstError(body) {
        if (body && body.errors) {
            for (var key in body.errors) {
                if (Object.prototype.hasOwnProperty.call(body.errors, key)) {
                    return body.errors[key][0];
                }
            }
        }

        return (body && body.message) || I18N.msg.save_failed;
    }

    // ---------------------------------------------------------------
    //  綁定
    // ---------------------------------------------------------------

    document.getElementById('btn-memo-add').addEventListener('click', function () { openModal(null); });
    document.getElementById('form-memo').addEventListener('submit', submitForm);

    document.querySelectorAll('input[name="memo_remind_type"]').forEach(function (r) {
        r.addEventListener('change', syncRemindFields);
    });

    // 勾了「每天」就把個別星期清掉（兩者同時勾著會讓人搞不清楚哪個生效）
    document.getElementById('memo-weekday-every').addEventListener('change', function () {
        if (this.checked) {
            document.querySelectorAll('.memo-weekday').forEach(function (c) { c.checked = false; });
        }
    });

    document.querySelectorAll('.memo-weekday').forEach(function (c) {
        c.addEventListener('change', function () {
            if (this.checked) { document.getElementById('memo-weekday-every').checked = false; }
        });
    });

    document.getElementById('memo-images').addEventListener('change', function () {
        Array.prototype.forEach.call(this.files, function (f) { newFiles.push(f); });
        /*
         * ⚠ 清掉 input 的值：FileList 是唯讀的，「選一次再選一次」
         * 會整組被覆蓋 —— 自己維護一個陣列才累加得起來。
         */
        this.value = '';
        renderNewFiles();
    });

    document.getElementById('memo-existing-list').addEventListener('click', function (e) {
        if (!e.target.closest('.js-keep-remove')) { return; }

        var index = parseInt(e.target.closest('.memo-thumb').dataset.index, 10);

        // ⚠ 比對 index 而不是位置：刪掉前面那一張之後位置會位移
        keepImages = keepImages.filter(function (img) { return img.index !== index; });
        renderKeepImages();
    });

    document.getElementById('memo-mine-list').addEventListener('click', function (e) {
        var card = e.target.closest('.memo-card');
        if (!card) { return; }

        var memo = mineData.filter(function (m) { return m.id === parseInt(card.dataset.id, 10); })[0];
        if (!memo) { return; }

        if (e.target.closest('.js-memo-edit')) {
            openModal(memo);
            return;
        }

        if (e.target.closest('.js-memo-delete')) {
            showConfirm(I18N.delete_confirm.replace(':title', memo.title), function () {
                fetch('/admin/memo/ajax-destroy/' + memo.id, {
                    method: 'DELETE',
                    headers: { 'X-CSRF-TOKEN': csrfToken, 'Accept': 'application/json' }
                })
                    .then(function (res) { return res.json(); })
                    .then(function (body) {
                        showMsg(body.message);
                        loadMine();
                    });
            });
        }
    });

    var search = document.getElementById('memo-search');
    var searchClear = document.getElementById('memo-search-clear');

    search.addEventListener('input', function () {
        searchClear.classList.toggle('d-none', search.value.trim().length === 0);
        loadMine();
    });

    searchClear.addEventListener('click', function () {
        search.value = '';
        search.dispatchEvent(new Event('input', { bubbles: true }));
        search.focus();
    });

    if (CAN_VIEW_ALL) {
        var filter = document.getElementById('memo-filter-user');

        // 篩選下拉的人選跟被提醒人同一份名單
        filter.innerHTML = '<option value="">' + escapeHtml(I18N.filter_all) + '</option>'
            + CANDIDATES.map(function (u) {
                return '<option value="' + u.id + '">' + escapeHtml(u.nickname) + '</option>';
            }).join('');

        filter.addEventListener('change', loadAll);
        document.getElementById('memo-all-search').addEventListener('input', loadAll);

        // 切到那個分頁才載，不然進頁面就白跑一趟
        document.querySelector('[data-bs-target="#tab-memo-all"]')
            .addEventListener('shown.bs.tab', loadAll);
    }

    loadMine();
})();
