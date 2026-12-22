/* ============================================================
   myHealth Pharmacy & Hospital — Dashboard charts (dashboard.js)
   ------------------------------------------------------------
   Renders the monthly revenue-vs-expenses and top-dispensed
   medicines charts using Chart.js, pulling clinical colours
   from CSS tokens so light and night-shift themes stay sharp.
   ============================================================ */
(function () {
    'use strict';

    let salesChartInst = null;
    let topChartInst = null;

    function readData() {
        const el = document.getElementById('app-data');
        if (!el) return {};
        try { return JSON.parse(el.textContent) || {}; } catch (e) { return {}; }
    }

    function showEmpty(canvas) {
        const wrap = canvas.closest('.chart-wrap');
        canvas.hidden = true;
        wrap?.querySelector('[data-chart-empty]')?.removeAttribute('hidden');
    }

    function cssVar(name, fallback) {
        const v = getComputedStyle(document.documentElement).getPropertyValue(name).trim();
        return v || fallback;
    }

    function render() {
        const data = readData();
        const hasChart = typeof window.Chart !== 'undefined';

        const primary = cssVar('--primary', '#0f766e');
        const cerulean = cssVar('--violet', '#0284c7');
        const gold = cssVar('--gold', '#d97706');
        const ink = cssVar('--ink-soft', '#4c6870');
        const isDark = document.documentElement.getAttribute('data-theme') === 'dark';
        const grid = isDark ? 'rgba(143,176,184,0.14)' : 'rgba(15,38,44,0.08)';

        if (window.Chart) {
            Chart.defaults.color = ink;
            Chart.defaults.font.family = 'Inter, system-ui, sans-serif';
        }

        if (salesChartInst) { salesChartInst.destroy(); salesChartInst = null; }
        if (topChartInst) { topChartInst.destroy(); topChartInst = null; }

        // ── Monthly revenue vs expenses (line) ────────────
        const salesCanvas = document.getElementById('chartMonthlySales');
        const sales = data.salesChart || { labels: [], values: [] };
        const expenses = data.expensesChart || { labels: [], values: [] };
        if (salesCanvas) {
            const hasData = (sales.values && sales.values.some((v) => v > 0))
                || (expenses.values && expenses.values.some((v) => v > 0));
            if (!hasChart || !hasData) {
                showEmpty(salesCanvas);
            } else {
                const ctx = salesCanvas.getContext('2d');
                const grad = ctx.createLinearGradient(0, 0, 0, 220);
                grad.addColorStop(0, isDark ? 'rgba(45,212,191,0.32)' : 'rgba(15,118,110,0.22)');
                grad.addColorStop(1, 'rgba(15,118,110,0)');
                const datasets = [{
                    label: 'Dispensing & Revenue',
                    data: sales.values,
                    borderColor: primary,
                    backgroundColor: grad,
                    borderWidth: 2.2,
                    fill: true,
                    tension: 0.35,
                    pointRadius: 3,
                    pointBackgroundColor: primary,
                }];
                if (expenses.values && expenses.values.some((v) => v > 0)) {
                    datasets.push({
                        label: 'Expenses',
                        data: expenses.values,
                        borderColor: gold,
                        borderWidth: 2,
                        borderDash: [5, 4],
                        fill: false,
                        tension: 0.35,
                        pointRadius: 2,
                        pointBackgroundColor: gold,
                    });
                }
                salesChartInst = new Chart(ctx, {
                    type: 'line',
                    data: { labels: sales.labels, datasets: datasets },
                    options: {
                        responsive: true,
                        maintainAspectRatio: false,
                        plugins: { legend: { display: datasets.length > 1, labels: { boxWidth: 18 } } },
                        scales: {
                            x: { grid: { color: grid }, border: { display: false } },
                            y: { grid: { color: grid }, border: { display: false }, beginAtZero: true },
                        },
                    },
                });
            }
        }

        // ── Top dispensed medicines (bar) ─────────────────
        const topCanvas = document.getElementById('chartTopProducts');
        const top = data.topChart || { labels: [], values: [] };
        if (topCanvas) {
            const hasData = top.values && top.values.length > 0;
            if (!hasChart || !hasData) {
                showEmpty(topCanvas);
            } else {
                topChartInst = new Chart(topCanvas.getContext('2d'), {
                    type: 'bar',
                    data: {
                        labels: top.labels,
                        datasets: [{
                            label: 'Qty dispensed',
                            data: top.values,
                            backgroundColor: cerulean,
                            borderRadius: 6,
                            maxBarThickness: 42,
                        }],
                    },
                    options: {
                        responsive: true,
                        maintainAspectRatio: false,
                        plugins: { legend: { display: false } },
                        scales: {
                            x: { grid: { display: false }, border: { display: false } },
                            y: { grid: { color: grid }, border: { display: false }, beginAtZero: true },
                        },
                    },
                });
            }
        }
    }

    window.addEventListener('myhealth:theme-change', render);

    if (document.readyState === 'complete') {
        render();
    } else {
        window.addEventListener('load', render);
    }
})();
