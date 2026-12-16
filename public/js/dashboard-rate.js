$(function () {
    const panel = document.querySelector('.gd-market');
    if (!panel) return;

    const refresh = panel.querySelector('#btn-refresh-rate');
    const updated = panel.querySelector('time');
    const error = panel.querySelector('.gd-error');
    const canvas = panel.querySelector('canvas');
    const series = {
        current: ['current_rate', '即時匯率', '--gold', []],
        'high-4h': ['high_4h', '4H 最高', '--high', []],
        'low-4h': ['low_4h', '4H 最低', '--low', []],
        avg: ['avg_rate', '4H 均價', '--avg', [3, 4]],
        'high-day': ['high_day', '24H 最高', '--day-high', [10, 5]],
        'low-day': ['low_day', '24H 最低', '--day-low', [10, 5]]
    };
    const buttons = Array.from(panel.querySelectorAll('[data-series]'));
    let chart;
    let lastData;
    let hidden = {};
    try {
        hidden = JSON.parse(localStorage.getItem('rate_chart_hidden')) || {};
    } catch (e) {}

    function updateNotice() {
        panel.querySelector('.gd-hidden-note').hidden = chart.getVisibleDatasetCount() > 0;
    }

    buttons.forEach(function (button, index) {
        const [, key, color, dash] = series[button.dataset.series];
        button.style.setProperty('--mark', 'var(' + color + ')');
        if (dash.length) {
            button.style.setProperty('--stroke', 'repeating-linear-gradient(90deg, var(--mark) 0 ' +
                dash[0] + 'px, transparent ' + dash[0] + 'px ' + (dash[0] + dash[1]) + 'px)');
        }
        button.addEventListener('click', function () {
            const visible = !chart.isDatasetVisible(index);
            chart.setDatasetVisibility(index, visible);
            chart.update('none');
            updateNotice();
            button.setAttribute('aria-pressed', String(visible));
            hidden[key] = !visible;
            try {
                localStorage.setItem('rate_chart_hidden', JSON.stringify(hidden));
            } catch (e) {}
        });
    });

    function render(data) {
        const styles = getComputedStyle(panel);
        const gold = styles.getPropertyValue('--gold').trim();
        const muted = styles.getPropertyValue('--muted').trim();
        const points = data.chart || [];
        const prices = points.map(point => point.price);
        const datasets = buttons.map(function (button) {
            const [field, key, token, dash] = series[button.dataset.series];
            const color = styles.getPropertyValue(token).trim();
            const value = data[field];
            const live = field === 'current_rate';
            const pointRadius = live ? 4.5 : 0;
            const available = live ? points.length > 0 : value > 0 && points.length > 0;
            button.querySelector('strong').textContent = value > 0 ? Number(value).toFixed(3) : '—';
            button.disabled = !available || !window.Chart;
            button.setAttribute('aria-pressed', String(!hidden[key]));
            return {
                label: button.querySelector('span').textContent,
                data: live ? prices : prices.map(() => value),
                hidden: !available || !!hidden[key],
                borderColor: color,
                borderDash: dash,
                // 24H 與 4H 價格相同時，讓下層實線透過虛線的空隙顯示。
                order: live ? 0 : dash.length ? 1 : 2,
                borderWidth: live ? 3.2 : 2,
                fill: live ? 'start' : false,
                backgroundColor: function ({chart}) {
                    if (!live) return color;
                    const fill = chart.ctx.createLinearGradient(0, 0, 0, chart.height);
                    fill.addColorStop(0, gold + '45');
                    fill.addColorStop(1, gold + '00');
                    return fill;
                },
                cubicInterpolationMode: 'monotone',
                pointRadius,
                pointBackgroundColor: color,
                pointBorderColor: styles.getPropertyValue('--surface').trim(),
                pointBorderWidth: 1.25,
                pointHoverBorderWidth: 1.25,
                pointHoverRadius: pointRadius
            };
        });
        panel.querySelector('.gd-plot').hidden = !points.length || !window.Chart;
        if (chart) chart.destroy();
        if (!points.length || !window.Chart) return;

        chart = new Chart(canvas, {
            type: 'line',
            data: {labels: points.map(point => point.time), datasets},
            options: {
                responsive: true,
                maintainAspectRatio: false,
                animation: false,
                interaction: {mode: 'index', intersect: false},
                plugins: {
                    legend: {display: false},
                    tooltip: {
                        callbacks: {label: ctx => ctx.dataset.label + '  ' + ctx.parsed.y.toFixed(3)}
                    }
                },
                scales: {
                    x: {
                        grid: {
                            drawOnChartArea: false, drawBorder: false,
                            tickLength: 5, tickColor: styles.getPropertyValue('--line').trim()
                        },
                        ticks: {
                            color: muted, maxRotation: 0, autoSkip: false, font: {size: 11},
                            // 每筆保留短刻度，從最新時間往回排，預留右側價格軸與文字間距。
                            callback: function (value, index, ticks) {
                                const width = Math.max(1, this.chart.width - 64);
                                const last = ticks.length - 1;
                                const step = Math.max(1, Math.ceil(last * 39 / width));
                                return (last - index) % step === 0 ? this.getLabelForValue(value) : '';
                            }
                        }
                    },
                    y: {
                        position: 'right',
                        grace: '5%',
                        grid: {color: styles.getPropertyValue('--edge').trim(), drawBorder: false},
                        ticks: {color: muted, maxTicksLimit: 5, font: {size: 11}, callback: v => v.toFixed(3)}
                    }
                }
            }
        });
        updateNotice();
    }

    function loadRate() {
        refresh.disabled = true;
        refresh.querySelector('i').classList.add('fa-spin');
        $.getJSON(panel.dataset.url).done(function (data) {
            error.textContent = '';
            lastData = data;
            updated.title = updated.dateTime = data.updated_at || '';
            updated.textContent = updated.title.split(' ').pop();
            render(data);
        }).fail(function () {
            error.textContent = panel.dataset.error;
            if (!lastData) panel.querySelector('.gd-plot').hidden = true;
        }).always(function () {
            refresh.disabled = false;
            refresh.querySelector('i').classList.remove('fa-spin');
        });
    }

    new MutationObserver(function () {
        if (lastData) render(lastData);
    }).observe(document.documentElement, {attributes: true, attributeFilter: ['data-theme']});
    refresh.addEventListener('click', loadRate);
    loadRate();
});
