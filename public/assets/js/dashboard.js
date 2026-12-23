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

    function resizeCharts() {
        if (salesChartInst) salesChartInst.resize();
        if (topChartInst) topChartInst.resize();
    }

    /** Wire interactive category filters and collapsible sections. */
    function initCategories() {
        const filterBtns = Array.from(document.querySelectorAll('[data-dash-filter]'));
        const sections = Array.from(document.querySelectorAll('.dash-section[data-dash-cat]'));
        const toggleAllBtn = document.querySelector('[data-dash-toggle-all]');
        if (!sections.length) return;

        function syncToggleAllLabel() {
            if (!toggleAllBtn) return;
            const visible = sections.filter((s) => !s.hidden);
            const allCollapsed = visible.length > 0 && visible.every((s) => s.classList.contains('is-collapsed'));
            toggleAllBtn.textContent = allCollapsed ? 'Expand all' : 'Collapse all';
        }

        function setCollapsed(sec, collapsed) {
            sec.classList.toggle('is-collapsed', collapsed);
            const btn = sec.querySelector('[data-dash-collapse]');
            if (btn) btn.setAttribute('aria-expanded', collapsed ? 'false' : 'true');
            if (!collapsed && sec.dataset.dashCat === 'finance') {
                requestAnimationFrame(resizeCharts);
                setTimeout(resizeCharts, 380);
            }
        }

        function applyFilter(cat) {
            filterBtns.forEach((btn) => {
                const active = btn.dataset.dashFilter === cat;
                btn.classList.toggle('is-active', active);
                btn.setAttribute('aria-pressed', active ? 'true' : 'false');
            });

            sections.forEach((sec) => {
                const match = cat === 'all' || sec.dataset.dashCat === cat;
                sec.hidden = !match;
                if (match) {
                    if (cat !== 'all') {
                        setCollapsed(sec, false);
                    }
                    sec.classList.remove('is-revealing');
                    void sec.offsetWidth;
                    sec.classList.add('is-revealing');
                }
            });

            if (cat === 'all' || cat === 'finance') {
                requestAnimationFrame(resizeCharts);
                setTimeout(resizeCharts, 380);
            }
            syncToggleAllLabel();
        }

        filterBtns.forEach((btn) => {
            btn.addEventListener('click', () => applyFilter(btn.dataset.dashFilter || 'all'));
        });

        sections.forEach((sec) => {
            const btn = sec.querySelector('[data-dash-collapse]');
            if (!btn) return;
            btn.addEventListener('click', () => {
                setCollapsed(sec, !sec.classList.contains('is-collapsed'));
                syncToggleAllLabel();
            });
        });

        if (toggleAllBtn) {
            toggleAllBtn.addEventListener('click', () => {
                const visible = sections.filter((s) => !s.hidden);
                const shouldExpand = visible.length > 0 && visible.every((s) => s.classList.contains('is-collapsed'));
                visible.forEach((sec) => setCollapsed(sec, !shouldExpand));
                syncToggleAllLabel();
            });
        }

        syncToggleAllLabel();
    }

    window.addEventListener('myhealth:theme-change', render);

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', initCategories);
    } else {
        initCategories();
    }

    if (document.readyState === 'complete') {
        render();
    } else {
        window.addEventListener('load', render);
    }
})();
