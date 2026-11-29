/**
 * 站台點數報表（餘點曲線圖）
 *
 * 資料來自 `station_credit_log` —— 每次同步寫一筆
 * （排程、列表的同步按鈕、小幫手查餘點、餘點告警、虛擬機試算都算），
 * 補點審核通過也寫一筆（那幾筆才有「原本／異動／現在」）。
 *
 * 系統點數與商城點數是**兩條線**：主系統補點 API 回的是「被補的那一種」的
 * 餘額，混在一條線上會變成憑空的大跳（需求方 2026-10-30）。
 */
(function () {
    'use strict';

    var app = document.getElementById('credit-report-app');

    if (!app) {
        return;
    }

    var i18n = JSON.parse(app.dataset.i18n || '{}');
    var sourceLabels = JSON.parse(app.dataset.sourceLabels || '{}');
    var url = app.dataset.url;
    var csrfToken = document.querySelector('meta[name="csrf-token"]').getAttribute('content');

    var fromInput = document.getElementById('cr-date-from');
    var toInput = document.getElementById('cr-date-to');
    var chart = null;

    /*
     * 每條線對齊到共用時間軸之後的原始點（`chartSeries[datasetIndex][dataIndex]`）。
     *
     * ⚠ tooltip 需要的是**後端那一包原始資料**（來源、跟前一點差多少、補點的
     * 原本／異動／現在），Chart.js 的 `item.parsed.y` 只有數字 —— 所以得自己
     * 留一份，並且跟 dataset 的順序一致。
     */
    var chartSeries = [];

    /**
     * @param {string} target
     * @return {Promise}
     */
    function apiFetch(target) {
        return fetch(target, {
            credentials: 'same-origin',
            headers: {
                'X-CSRF-TOKEN': csrfToken,
                'Content-Type': 'application/json',
                Accept: 'application/json'
            }
        }).then(function (response) {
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
     * 顯示訊息
     *
     * ⚠ 不用 `alert()` —— 這個專案一律用 modal。
     *
     * @param {string} message
     * @return {void}
     */
    function showMessage(message) {
        var modalEl = document.getElementById('modal-cr-msg');

        if (!modalEl) { return; }

        modalEl.querySelector('.modal-body').textContent = message;
        new bootstrap.Modal(modalEl).show();
    }

    /**
     * 抓資料並重畫
     */
    function load() {
        var query = [];

        if (fromInput.value && toInput.value) {
            query.push('start=' + encodeURIComponent(fromInput.value));
            query.push('end=' + encodeURIComponent(toInput.value));
        }

        apiFetch(url + (query.length ? '?' + query.join('&') : ''))
            .then(function (data) {
                render(data);
            })
            .catch(function () {
                showMessage(i18n.load_failed);
            });
    }

    /**
     * @param {object} data
     */
    function render(data) {
        var points = data.points || [];
        var shopPoints = data.shop_points || [];
        var failures = data.failures || [];
        var range = data.range || {};

        /*
         * 第一次進來沒帶期間，後端用預設的一週 —— 把它回填到輸入框，
         * 不然畫面上兩個欄位是空的，看的人不知道圖上是哪幾天。
         */
        if (!fromInput.value && range.start) {
            fromInput.value = range.start;
            toInput.value = range.end;
        }

        renderSummary(data.summary || {}, range);
        renderChart(points, shopPoints);
        renderFailures(failures);
    }

    /**
     * 上方那排數字
     *
     * @param {object} summary
     * @param {object} range
     */
    function renderSummary(summary, range) {
        var box = document.getElementById('cr-summary');

        // 這段期間一筆都沒有 —— 講清楚，不要只留一張空圖
        if (!summary.count) {
            // 「每次都同步失敗」跟「根本沒人同步」是兩回事，不能講同一句
            var emptyText = summary.failed ? i18n.empty_only_failed : i18n.empty;

            box.innerHTML = '<div class="col-12"><div class="alert alert-light mb-0">'
                + escapeHtml(emptyText) + '</div></div>';

            return;
        }

        /*
         * ⚠ 顏色一律走 `cr-amount` + `diffClass()`，**不要用 Bootstrap 的
         * `text-success` / `text-danger`** —— 那是綠漲紅跌，跟這個專案指定的
         * 「＋紅 −綠」相反。2026-11-01 之前這裡就是用 Bootstrap 那一組，
         * 所以同一畫面上 tooltip 與摘要的同一個數字是反色的。
         */
        var cards = [
            card(i18n.summary_range, escapeHtml(range.start + ' ~ ' + range.end), ''),
            card(i18n.summary_first, formatNumber(summary.first), ''),
            card(i18n.summary_last, formatNumber(summary.last), ''),
            card(i18n.summary_diff, signed(summary.diff || 0), amountClass(summary.diff)),
            card(i18n.summary_topup, signed(summary.topup || 0), amountClass(summary.topup)),
            card(i18n.summary_consume, signed(summary.consume || 0), amountClass(summary.consume)),
            card(i18n.summary_daily_consume, dailyConsumeText(summary), amountClass(summary.daily_consume))
        ];

        box.innerHTML = cards.join('');
    }

    /**
     * 摘要數字的顏色 class
     *
     * ⚠ 跟 tooltip 共用同一套「＋紅 −綠」，只是 class 前綴不同
     * （`cr-amount` vs `cr-tooltip-diff`）—— 兩邊的規則放在同一個 CSS 檔裡
     * 相鄰，改色時不會只改到一半。
     *
     * @param {number|null} value
     * @return {string}
     */
    function amountClass(value) {
        if (value === null || value === undefined) { return 'cr-amount is-flat'; }

        return 'cr-amount ' + diffClass(value);
    }

    /**
     * 「平均每天消耗」那一格的文字
     *
     * ⚠ 算不出來時要講原因，不要顯示 0：期間內只有一天（或更少）有 10 點那
     * 一筆同步時，根本沒有「兩天之間」可以比。顯示 0 會被讀成「都沒在消耗」。
     *
     * ⚠ 後面附上實際依據幾天，不然看的人沒辦法判斷這個平均可不可信
     * （跨 2 天跟跨 30 天的平均，份量差很多）。
     *
     * @param {object} summary
     * @return {string}
     */
    function dailyConsumeText(summary) {
        if (summary.daily_consume === null || summary.daily_consume === undefined) {
            return '<span class="text-muted">' + escapeHtml(i18n.summary_daily_na) + '</span>';
        }

        return signed(Math.round(summary.daily_consume))
            + ' <span class="text-muted" style="font-size:0.75rem">'
            + escapeHtml((i18n.summary_daily_days || '').replace(':days', summary.daily_consume_days))
            + '</span>';
    }

    /**
     * 一張摘要小卡
     *
     * ⚠ **欄寬要寫 `col-md-3`，不能寫裸的 `col-md`**：Bootstrap 5 的 grid 把
     * 不帶數字的 `.col-md`（`@media md` 內）排在 `.col-6` 之前，兩者
     * specificity 相同 —— 所以 `col-md col-6` 寫在一起時永遠是 `.col-6` 贏，
     * 四張卡會變成兩兩一行各佔一半。`.col-md-3` 在更後面的 media query，
     * 才壓得過 `.col-6`。
     *
     * ⚠ **等高用 `d-flex` + `flex-fill`，不要用 `h-100`**：父層 row 沒有確定
     * 高度時，`height:100%` 會跟 flex 的 stretch 互相要高度，實測會撐出
     * 將近 1000px 的空白格。站台列表那邊也踩過同一件事
     * （見 `admin/station/index.blade.php` 的註解）。
     *
     * @param {string} label
     * @param {string} value
     * @param {string} valueClass
     * @return {string}
     */
    function card(label, value, valueClass) {
        return '<div class="col-md-3 col-6 d-flex">'
            + '<div class="border rounded p-2 flex-fill">'
            + '<div class="text-muted" style="font-size:0.8rem">' + escapeHtml(label) + '</div>'
            + '<div class="fw-bold ' + valueClass + '">' + value + '</div>'
            + '</div></div>';
    }

    /**
     * 兩條線共用的時間軸
     *
     * ⚠ **兩條線的時間點不一樣**：系統點數是每小時取樣，商城點數只有補點那
     * 幾筆。各自用自己的 labels 畫的話，同一個 x 位置在兩條線上代表不同時間 ——
     * 所以先取聯集當共用軸，每條線缺的位置補 null（配 `spanGaps` 跨過去）。
     *
     * ⚠ 字串排序就是時間排序：`YYYY-MM-DD HH:mm` 是零補位的固定格式。
     * 不要 `new Date()` 再比 —— 那會把時區問題帶進來。
     *
     * @param {Array} points
     * @param {Array} shopPoints
     * @return {Array}
     */
    function buildLabels(points, shopPoints) {
        var seen = {};
        var labels = [];

        points.concat(shopPoints).forEach(function (p) {
            if (seen[p.at]) { return; }

            seen[p.at] = true;
            labels.push(p.at);
        });

        return labels.sort();
    }

    /**
     * 把一條線的點對齊到共用時間軸
     *
     * ⚠ 同一分鐘同一種點數有兩筆時（補點剛好撞上同步）只會留**後面那一筆** ——
     * 時間標籤只到分鐘，兩個點會疊在同一個 x 上。後端是照時間由舊到新排的，
     * 所以留下的是較新的那個餘額，剛好是對的那一個。
     *
     * @param {Array} series
     * @param {Array} labels
     * @return {Array} 跟 labels 等長；沒有資料的位置是 null
     */
    function align(series, labels) {
        var byLabel = {};

        series.forEach(function (p) { byLabel[p.at] = p; });

        return labels.map(function (label) {
            return byLabel[label] || null;
        });
    }

    /**
     * 一條線
     *
     * ⚠ **補點的點要畫得比較大**：那幾個點是人為異動，跟取樣到的點意義不同；
     * 大小一樣的話，圖上那一跳看起來就像客戶自己的變化。
     *
     * ⚠ **兩條線各自一個 y 軸**（`yAxisID`）：系統點數與商城點數的量級可能
     * 差很多，共用一個軸的話小的那條會被壓成一條平貼底部的直線，看不出走勢。
     *
     * @param {string} label
     * @param {Array}  aligned
     * @param {string} color
     * @param {string} background
     * @param {string} axis   y／yShop
     * @return {object}
     */
    function dataset(label, aligned, color, background, axis) {
        return {
            label: label,
            yAxisID: axis,
            data: aligned.map(function (p) { return p ? p.credits : null; }),
            borderColor: color,
            backgroundColor: background,
            borderWidth: 2,
            pointRadius: aligned.map(function (p) { return isTopup(p) ? 6 : 3; }),
            pointStyle: aligned.map(function (p) { return isTopup(p) ? 'rectRot' : 'circle'; }),
            fill: true,
            stepped: true,
            // 商城那條線中間大半是 null，不跨過去的話整條線都連不起來
            spanGaps: true
        };
    }

    /**
     * 這個點是補點來的嗎（有異動金額的才是）
     *
     * @param {object} point
     * @return {boolean}
     */
    function isTopup(point) {
        return !!point && point.change !== null && point.change !== undefined;
    }

    /**
     * 畫曲線
     *
     * ⚠ **用 stepped 而不是直線**：我們只在同步的那一刻取樣，兩點之間實際
     * 發生什麼並不知道。直線會讓人以為中間是線性消耗 —— 階梯線表達的才是
     * 「上次同步到這次同步之間，我們只知道這兩個值」。
     *
     * ⚠ **商城沒有資料時不要畫那條線**：主系統的站台資訊沒有回商城餘額，
     * 同步取樣不到，所以沒補過商城點數的站台 `shop_points` 一定是空的 ——
     * 空 dataset 會在圖例上留一條什麼都沒有的線，看的人會以為壞了。
     *
     * @param {Array} points     系統點數
     * @param {Array} shopPoints 商城點數
     */
    function renderChart(points, shopPoints) {
        var ctx = document.getElementById('cr-chart');
        var labels = buildLabels(points, shopPoints);

        if (chart) {
            /*
             * ⚠ 自己畫的 tooltip 是掛在 canvas 父層的 DOM，`destroy()` 不會帶走它 ——
             * 重畫前要先藏起來，不然查詢換日期的那一刻會留一個貼在舊位置、
             * 寫著舊數字的浮框在圖上。
             */
            var stale = ctx.parentNode.querySelector('.cr-tooltip');
            if (stale) { stale.style.opacity = '0'; }

            chart.destroy();
        }

        chartSeries = [align(points, labels)];

        var datasets = [dataset(i18n.chart_label, chartSeries[0], '#3f6ad8', 'rgba(63,106,216,0.08)', 'y')];
        var hasShop = shopPoints.length > 0;

        if (hasShop) {
            chartSeries.push(align(shopPoints, labels));
            datasets.push(dataset(i18n.chart_label_shop, chartSeries[1], '#f7b924', 'rgba(247,185,36,0.08)', 'yShop'));
        }

        chart = new Chart(ctx, {
            type: 'line',
            data: {
                labels: labels,
                datasets: datasets
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                interaction: { mode: 'index', intersect: false },
                plugins: {
                    // 只有一條線時圖例是廢話，兩條線就必須標出哪條是哪條
                    legend: { display: datasets.length > 1 },
                    /*
                     * ⚠ **關掉內建的 canvas tooltip，改用自己畫的 HTML**
                     * （`enabled: false` ＋ `external`）。
                     *
                     * 需求方 2026-10-30 要「差值換行顯示，＋紅色、−綠色」——
                     * Chart.js 3.9.1 的 canvas tooltip 只有 `labelTextColor`，
                     * 那是**每個項目一種顏色**（同一個 label 回傳的每一行都同色），
                     * 做不到「餘額那行用原色、差值那行另一個顏色」。
                     *
                     * ⚠ `enabled: false` 不可以漏：不關的話兩個 tooltip 會疊著畫。
                     */
                    tooltip: {
                        enabled: false,
                        external: renderTooltip
                    }
                },
                scales: {
                    y: {
                        ticks: {
                            /*
                             * 兩個軸的時候刻度要染成線的顏色，不然看的人不知道
                             * 左邊那排數字是哪一條線的。只有一條線時維持預設色
                             * （沒有別的軸要分辨，染色只是雜訊）。
                             */
                            color: hasShop ? '#3f6ad8' : undefined,
                            callback: function (value) { return formatNumber(value); }
                        }
                    },
                    /*
                     * 商城點數的右側軸。
                     *
                     * ⚠ `display` 跟著商城有沒有資料走：沒有的時候留一個空軸
                     * 在右邊，看的人會以為那條線沒畫出來。
                     *
                     * ⚠ `grid.drawOnChartArea: false`：兩個軸各畫一次格線的話，
                     * 圖上會出現兩套對不起來的橫線。
                     */
                    yShop: {
                        display: hasShop,
                        position: 'right',
                        grid: { drawOnChartArea: false },
                        ticks: {
                            color: '#f7b924',
                            callback: function (value) { return formatNumber(value); }
                        }
                    }
                }
            }
        });
    }

    /**
     * tooltip 的那個 DOM（同一張圖重複用，不是每次 hover 都新建一個）
     *
     * ⚠ 掛在 canvas 的**父層**：Blade 那邊給了它 `position:relative`
     * 與固定高度，絕對定位才有對的基準點。掛到 body 上就得自己換算整頁捲動。
     *
     * @param {object} chart
     * @return {HTMLElement}
     */
    function tooltipElement(chart) {
        var parent = chart.canvas.parentNode;
        var el = parent.querySelector('.cr-tooltip');

        if (el) { return el; }

        el = document.createElement('div');
        el.className = 'cr-tooltip';
        parent.appendChild(el);

        return el;
    }

    /**
     * 加一行附註（來源、補點的原本／異動／現在）
     *
     * @param {HTMLElement} el
     * @param {string}      text
     */
    function appendSubLine(el, text) {
        var line = document.createElement('div');
        line.className = 'cr-tooltip-sub';
        // ⚠ 一律 textContent：站台名稱與來源是外部資料，innerHTML 就是 XSS
        line.textContent = text;
        el.appendChild(line);
    }

    /**
     * 自己畫的 HTML tooltip（Chart.js 的 `external`）
     *
     * 每個資料點一段：
     *
     *     ■ 系統點數：1,234,567
     *       跟前一點 +12,000      ← 自己一行，＋紅色／−綠色
     *       來源：自動同步
     *
     * 需求方 2026-10-30：「每一天的點，都要顯示跟昨天正負多少。」同步是一小時
     * 一次，所以比的是前一個點 —— 差多少由後端算（它才知道中間有幾筆同步失敗）。
     *
     * 追加：「差值要換行顯示，＋的用紅色，−的用綠色。」
     *
     * ⚠ 來源與補點明細**接在各自那個點底下**，不是全部堆在最後面：
     * 兩條線同時被 hover 到的時候（`interaction.mode: 'index'`），
     * 堆在最後會變成四行孤立的「來源：…」，看不出哪行屬於哪條線。
     *
     * @param {object} context Chart.js 給的 `{chart, tooltip}`
     */
    function renderTooltip(context) {
        var chart = context.chart;
        var model = context.tooltip;
        var el = tooltipElement(chart);

        // 滑開了。⚠ 只調 opacity 不要 `display:none` —— 那會讓淡出的過場失效
        if (model.opacity === 0) {
            el.style.opacity = '0';
            return;
        }

        el.innerHTML = '';

        var title = document.createElement('div');
        title.className = 'cr-tooltip-title';
        title.textContent = (model.title || []).join(' ');
        el.appendChild(title);

        model.dataPoints.forEach(function (item) {
            var point = pointOf(item);

            var row = document.createElement('div');
            row.className = 'cr-tooltip-row';

            // 兩條線的時候要分得出這一行是哪一條
            var swatch = document.createElement('span');
            swatch.className = 'cr-tooltip-swatch';
            swatch.style.background = item.dataset.borderColor;
            row.appendChild(swatch);

            var balance = document.createElement('span');
            balance.textContent = item.dataset.label + '：' + formatNumber(item.parsed.y);
            row.appendChild(balance);

            el.appendChild(row);

            /*
             * ⚠ 區間第一個點沒有「前一點」可比，`diff` 是 null ——
             * 這一段整個不要出現，不要顯示成「±0」（那是「沒變」的意思，
             * 跟「沒得比」是兩回事）。
             */
            if (point && point.diff !== null && point.diff !== undefined) {
                var diff = document.createElement('div');
                diff.className = 'cr-tooltip-diff ' + diffClass(point.diff);
                diff.textContent = i18n.tooltip_diff + ' ' + signed(point.diff);
                el.appendChild(diff);

                /*
                 * ⚠ **只有真的補過點才拆**（需求方 2026-11-01：補點與消耗
                 * 分開顯示）。沒補點的那些點，「變化」與「消耗」是同一個
                 * 數字 —— 兩行印一樣的值只是雜訊。
                 */
                if (point.topup) {
                    appendSubLine(el, i18n.tooltip_topup + '：' + signed(point.topup));
                    appendSubLine(el, i18n.tooltip_consume + '：' + signed(point.consume));
                }
            }

            if (!point) { return; }

            // 滑過去要看得到「怎麼觸發的」—— 凹下去是真的掉點
            // 還是剛好有人手動同步，分得出來才有意義
            appendSubLine(el, i18n.tooltip_source + '：' + sourceLabel(point.source));

            if (!isTopup(point)) { return; }

            /*
             * ⚠ **「原本」是後端用「現在 − 異動」算的，不是前一個點**：
             * 上次同步到補點之間客戶照樣在消耗，前一個點不是補點前一刻的餘額。
             */
            appendSubLine(el, i18n.tooltip_before + '：' + formatNumber(point.before));
            appendSubLine(el, i18n.tooltip_change + '：' + signed(point.change));
            appendSubLine(el, i18n.tooltip_after + '：' + formatNumber(point.credits));
        });

        /*
         * `caretX／caretY` 是相對 canvas 的座標，而 tooltip 掛在 canvas 的
         * 父層、父層又剛好包著 canvas，所以直接用就對了。
         * 貼到點的正上方（置中與上移在 CSS 的 `transform` 裡）。
         */
        el.style.left = model.caretX + 'px';
        el.style.top = model.caretY + 'px';
        el.style.opacity = '1';
    }

    /**
     * 差值該染什麼顏色
     *
     * ⚠ 配色照華人金融市場的慣例（需求方 2026-10-30 指定）：
     * **＋（增加）紅色、−（減少）綠色** —— 跟歐美的紅跌綠漲剛好相反，
     * 不要「順手改成比較直覺的那個」。實際色碼在
     * public/css/station-credit-report.css。
     *
     * @param {number} diff
     * @return {string} is-up ／ is-down ／ is-flat
     */
    function diffClass(diff) {
        if (diff > 0) { return 'is-up'; }

        if (diff < 0) { return 'is-down'; }

        // 沒變化就不染色 —— 紅或綠都會讓人以為動了
        return 'is-flat';
    }

    /**
     * tooltip 項目對應的原始資料點
     *
     * @param {object} item
     * @return {object|null}
     */
    function pointOf(item) {
        var series = chartSeries[item.datasetIndex];

        return series ? series[item.dataIndex] : null;
    }

    /**
     * 帶正負號的數字（0 不加號）
     *
     * @param {number} value
     * @return {string}
     */
    function signed(value) {
        return (value > 0 ? '+' : '') + formatNumber(value);
    }

    /**
     * 同步失敗的那幾筆
     *
     * @param {Array} failures
     */
    function renderFailures(failures) {
        var cardBox = document.getElementById('cr-failure-card');
        var box = document.getElementById('cr-failures');

        if (!failures.length) {
            cardBox.style.display = 'none';

            return;
        }

        cardBox.style.display = '';

        var rows = failures.map(function (f) {
            return '<tr><td>' + escapeHtml(f.at) + '</td><td>' + escapeHtml(sourceLabel(f.source)) + '</td></tr>';
        }).join('');

        box.innerHTML = '<table class="table table-sm mb-0"><thead><tr>'
            + '<th>' + escapeHtml(i18n.failure_at) + '</th>'
            + '<th>' + escapeHtml(i18n.failure_source) + '</th>'
            + '</tr></thead><tbody>' + rows + '</tbody></table>';
    }

    /**
     * @param {string} source
     * @return {string}
     */
    function sourceLabel(source) {
        return sourceLabels[source] || source;
    }

    /**
     * ⚠ 千分位用 toLocaleString，不要自己寫正則 —— 小數位與負號都有坑
     *
     * @param {number} value
     * @return {string}
     */
    function formatNumber(value) {
        return Number(value || 0).toLocaleString('en-US', { maximumFractionDigits: 2 });
    }

    /**
     * @param {string} text
     * @return {string}
     */
    function escapeHtml(text) {
        var div = document.createElement('div');
        div.textContent = text == null ? '' : text;

        return div.innerHTML;
    }

    document.getElementById('cr-search').addEventListener('click', load);

    /*
     * 快捷鈕走共用的 window.DateRange（common.js），不要自己算週一是哪天 ——
     * 補點紀錄與報表頁都用同一份定義。
     *
     * ⚠⚠ **`DateRange` 回傳的是 `{from, to}`，不是 `{start, end}`。**
     *
     * ⚠ 這一支特別容易寫錯，因為**同一個檔案裡有兩種形狀**：
     * 後端回來的 `data.range` 是 `{start, end}`（見
     * `StationCreditReportService` 第 120 行，上面 `load()` 與
     * `renderSummary()` 用的就是那個），而共用的 `window.DateRange`
     * 是 `{from, to}`。兩者不能互換。
     *
     * 寫錯名字不會報錯：`range.start` 是 `undefined`，塞進
     * `<input type="date">` 只會把那一格**清空**，接著 `load()` 照常
     * 用空日期去查 —— 看起來就是「按了沒反應、日期不會跳」。
     * 2026-11-30 需求方回報的就是這個。
     *
     * ⚠ `typeof build !== 'function'` 那一關比照 `report.js`／
     * `followup.js`／站台列表：`data-range` 打錯字時安靜跳過，
     * 不要讓整頁的 JS 掛掉。
     */
    Array.prototype.forEach.call(document.querySelectorAll('.js-cr-range'), function (btn) {
        btn.addEventListener('click', function () {
            var build = window.DateRange[btn.dataset.range];

            if (typeof build !== 'function') { return; }

            var range = build();

            fromInput.value = range.from;
            toInput.value = range.to;
            load();
        });
    });

    load();
}());
