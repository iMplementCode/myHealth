/* ============================================================
   myHealth — Categorized Quick-Jump Palette (palette.js)
   ------------------------------------------------------------
   Ctrl-K (⌘K on Mac) or the topbar search button opens a
   smoothly animated, category-grouped command palette.

   The destinations come from the #nav-index JSON block, built
   server-side from the same role-filtered nav_items() tree as
   the sidebar. Every destination is grouped by category with
   section filter pills, match highlighting, full keyboard
   navigation (↑ ↓ Tab Enter Esc), and GPU-accelerated
   pop-up/close transitions.
   ============================================================ */
(function () {
    'use strict';

    let items = [];
    let sections = [];
    let activeSection = 'all';
    let box = null;
    let panel = null;
    let input = null;
    let tabsBar = null;
    let countBadge = null;
    let list = null;
    let matches = [];
    let rowEls = [];
    let cursor = 0;
    let closeTimer = null;

    function destinations() {
        const el = document.getElementById('nav-index');
        if (!el) return [];
        try { return JSON.parse(el.textContent) || []; }
        catch (e) { return []; }
    }

    function buildSections(all) {
        const seen = new Map();
        all.forEach((it) => {
            const sec = it.section || it.group || 'General';
            if (!seen.has(sec)) {
                seen.set(sec, { name: sec, accent: it.accent || 'clinical', count: 0 });
            }
            seen.get(sec).count += 1;
        });
        return Array.from(seen.values());
    }

    /*  Relevance scoring: exact/prefix label match beats substring,
     *  which beats group/section match, which beats initials
     *  ("cb" -> Cash Book, "ipd" -> Wards & Beds (IPD)). */
    function score(item, q) {
        const label   = (item.label || '').toLowerCase();
        const group   = (item.group || '').toLowerCase();
        const section = (item.section || '').toLowerCase();
        if (label === q) return 0;
        if (label.startsWith(q)) return 1;
        if (label.includes(q)) return 2;
        if (group.startsWith(q) || section.startsWith(q)) return 3;
        if (group.includes(q) || section.includes(q)) return 4;
        const initials = label.split(/\s+/).map((w) => w[0] || '').join('');
        if (initials.startsWith(q)) return 5;
        return -1;
    }

    function filter(q) {
        const clean = q.trim().toLowerCase();
        const scoped = activeSection === 'all'
            ? items
            : items.filter((it) => (it.section || it.group || 'General') === activeSection);

        if (!clean) {
            return scoped.slice();
        }
        return scoped
            .map((it) => ({ it: it, s: score(it, clean) }))
            .filter((r) => r.s >= 0)
            .sort((a, b) => a.s - b.s || a.it.label.localeCompare(b.it.label))
            .slice(0, 30)
            .map((r) => r.it);
    }

    /** Safely highlight matched substring without innerHTML. */
    function appendHighlighted(parent, text, query) {
        const q = query.trim().toLowerCase();
        if (!q) {
            parent.textContent = text;
            return;
        }
        const lower = text.toLowerCase();
        const idx = lower.indexOf(q);
        if (idx < 0) {
            parent.textContent = text;
            return;
        }
        if (idx > 0) {
            parent.appendChild(document.createTextNode(text.slice(0, idx)));
        }
        const mark = document.createElement('mark');
        mark.className = 'palette-mark';
        mark.textContent = text.slice(idx, idx + q.length);
        parent.appendChild(mark);
        if (idx + q.length < text.length) {
            parent.appendChild(document.createTextNode(text.slice(idx + q.length)));
        }
    }

    function groupMatches(listItems) {
        const order = [];
        const map = new Map();
        listItems.forEach((it) => {
            const cat = it.group || it.section || 'General';
            if (!map.has(cat)) {
                const entry = {
                    name: cat,
                    section: it.section || cat,
                    accent: it.accent || 'clinical',
                    items: [],
                };
                map.set(cat, entry);
                order.push(entry);
            }
            map.get(cat).items.push(it);
        });
        return order;
    }

    function renderTabs() {
        if (!tabsBar) return;
        tabsBar.textContent = '';

        const allBtn = document.createElement('button');
        allBtn.type = 'button';
        allBtn.className = 'palette-cat-pill' + (activeSection === 'all' ? ' is-active' : '');
        allBtn.textContent = 'All';
        allBtn.setAttribute('aria-pressed', activeSection === 'all' ? 'true' : 'false');
        allBtn.addEventListener('click', () => selectSection('all'));
        tabsBar.appendChild(allBtn);

        sections.forEach((sec) => {
            const btn = document.createElement('button');
            btn.type = 'button';
            btn.className = 'palette-cat-pill palette-cat-pill--' + sec.accent
                + (activeSection === sec.name ? ' is-active' : '');
            btn.setAttribute('aria-pressed', activeSection === sec.name ? 'true' : 'false');

            const dot = document.createElement('span');
            dot.className = 'palette-cat-dot';
            dot.setAttribute('aria-hidden', 'true');
            btn.appendChild(dot);

            const txt = document.createElement('span');
            txt.textContent = sec.name;
            btn.appendChild(txt);

            btn.addEventListener('click', () => selectSection(sec.name));
            tabsBar.appendChild(btn);
        });
    }

    function selectSection(name) {
        activeSection = name;
        renderTabs();
        matches = filter(input ? input.value : '');
        cursor = 0;
        render(true);
        if (input) input.focus();
    }

    function cycleSection(dir) {
        const keys = ['all'].concat(sections.map((s) => s.name));
        const idx = keys.indexOf(activeSection);
        const next = (idx + dir + keys.length) % keys.length;
        selectSection(keys[next]);
    }

    function render(animateRows) {
        list.textContent = '';
        list.scrollTop = 0;
        rowEls = [];

        if (countBadge) {
            countBadge.textContent = matches.length + (matches.length === 1 ? ' page' : ' pages');
        }

        if (!matches.length) {
            const none = document.createElement('div');
            none.className = 'palette-empty';
            none.textContent = 'Nothing matches that filter. Try another keyword or switch category.';
            list.appendChild(none);
            return;
        }

        const query = input ? input.value : '';
        const groups = groupMatches(matches);
        let flatIndex = 0;

        groups.forEach((grp) => {
            const secEl = document.createElement('div');
            secEl.className = 'palette-category palette-category--' + grp.accent;

            const head = document.createElement('div');
            head.className = 'palette-cat-head';

            const headLeft = document.createElement('span');
            headLeft.className = 'palette-cat-title';
            const dot = document.createElement('span');
            dot.className = 'palette-cat-dot';
            dot.setAttribute('aria-hidden', 'true');
            headLeft.appendChild(dot);
            headLeft.appendChild(document.createTextNode(grp.name));

            const badge = document.createElement('span');
            badge.className = 'palette-cat-count';
            badge.textContent = String(grp.items.length);

            head.appendChild(headLeft);
            head.appendChild(badge);
            secEl.appendChild(head);

            grp.items.forEach((it) => {
                const idx = flatIndex++;
                const row = document.createElement('a');
                row.className = 'palette-row' + (idx === cursor ? ' is-on' : '');
                if (animateRows && idx < 12) {
                    row.classList.add('is-entering');
                    row.style.animationDelay = (idx * 18) + 'ms';
                }
                row.href = it.href;
                row.setAttribute('role', 'option');
                row.setAttribute('aria-selected', idx === cursor ? 'true' : 'false');

                const main = document.createElement('span');
                main.className = 'palette-row-main';

                const bullet = document.createElement('span');
                bullet.className = 'palette-row-bullet palette-row-bullet--' + (it.accent || 'clinical');
                bullet.setAttribute('aria-hidden', 'true');
                main.appendChild(bullet);

                const lbl = document.createElement('span');
                lbl.className = 'palette-label';
                appendHighlighted(lbl, it.label, query);
                main.appendChild(lbl);

                const go = document.createElement('span');
                go.className = 'palette-row-enter';
                go.setAttribute('aria-hidden', 'true');
                go.textContent = '↵';

                row.appendChild(main);
                row.appendChild(go);

                row.addEventListener('mousemove', () => {
                    if (cursor !== idx) {
                        cursor = idx;
                        paint();
                    }
                });

                rowEls.push(row);
                secEl.appendChild(row);
            });

            list.appendChild(secEl);
        });
    }

    /** Repaint only the active selection so keyboard navigation stays instant. */
    function paint() {
        rowEls.forEach((el, i) => {
            const active = i === cursor;
            el.classList.toggle('is-on', active);
            el.setAttribute('aria-selected', active ? 'true' : 'false');
        });
        const on = rowEls[cursor];
        if (on && on.scrollIntoView) {
            on.scrollIntoView({ block: 'nearest' });
        }
    }

    function build() {
        box = document.createElement('div');
        box.className = 'palette';
        box.hidden = true;
        box.setAttribute('role', 'dialog');
        box.setAttribute('aria-modal', 'true');
        box.setAttribute('aria-label', 'Jump to a page');

        panel = document.createElement('div');
        panel.className = 'palette-panel';

        // Header search bar with inline magnifier + count badge + Esc chip
        const searchWrap = document.createElement('div');
        searchWrap.className = 'palette-search-wrap';

        const searchIcon = document.createElementNS('http://www.w3.org/2000/svg', 'svg');
        searchIcon.setAttribute('viewBox', '0 0 24 24');
        searchIcon.setAttribute('fill', 'none');
        searchIcon.setAttribute('stroke', 'currentColor');
        searchIcon.setAttribute('stroke-width', '2');
        searchIcon.setAttribute('stroke-linecap', 'round');
        searchIcon.setAttribute('stroke-linejoin', 'round');
        searchIcon.setAttribute('aria-hidden', 'true');
        searchIcon.classList.add('palette-search-ic');
        const c = document.createElementNS('http://www.w3.org/2000/svg', 'circle');
        c.setAttribute('cx', '11'); c.setAttribute('cy', '11'); c.setAttribute('r', '8');
        const l = document.createElementNS('http://www.w3.org/2000/svg', 'line');
        l.setAttribute('x1', '21'); l.setAttribute('y1', '21'); l.setAttribute('x2', '16.65'); l.setAttribute('y2', '16.65');
        searchIcon.appendChild(c);
        searchIcon.appendChild(l);

        input = document.createElement('input');
        input.type = 'text';
        input.className = 'palette-input';
        input.placeholder = 'Search pages, wards, lab, reports…';
        input.autocomplete = 'off';
        input.setAttribute('aria-label', 'Jump to a page');

        countBadge = document.createElement('span');
        countBadge.className = 'palette-count-badge';

        const escBtn = document.createElement('button');
        escBtn.type = 'button';
        escBtn.className = 'palette-esc-btn';
        escBtn.textContent = 'ESC';
        escBtn.setAttribute('aria-label', 'Close quick jump');
        escBtn.addEventListener('click', close);

        searchWrap.appendChild(searchIcon);
        searchWrap.appendChild(input);
        searchWrap.appendChild(countBadge);
        searchWrap.appendChild(escBtn);

        // Category pills bar
        tabsBar = document.createElement('div');
        tabsBar.className = 'palette-cats';
        tabsBar.setAttribute('role', 'group');
        tabsBar.setAttribute('aria-label', 'Filter by category');

        list = document.createElement('div');
        list.className = 'palette-list';
        list.setAttribute('role', 'listbox');

        const hint = document.createElement('div');
        hint.className = 'palette-hint';
        [
            ['↑ ↓', 'Move'],
            ['Tab', 'Category'],
            ['↵', 'Open'],
            ['Esc', 'Close'],
        ].forEach(([key, desc]) => {
            const item = document.createElement('span');
            item.className = 'palette-hint-item';
            const kbd = document.createElement('kbd');
            kbd.textContent = key;
            item.appendChild(kbd);
            item.appendChild(document.createTextNode(' ' + desc));
            hint.appendChild(item);
        });

        panel.appendChild(searchWrap);
        if (sections.length > 1) {
            panel.appendChild(tabsBar);
        }
        panel.appendChild(list);
        panel.appendChild(hint);
        box.appendChild(panel);
        document.body.appendChild(box);

        box.addEventListener('mousedown', (e) => {
            if (e.target === box) close();
        });
        input.addEventListener('input', () => {
            matches = filter(input.value);
            cursor = 0;
            render(false);
        });
        input.addEventListener('keydown', (e) => {
            if (e.key === 'ArrowDown') {
                e.preventDefault();
                if (matches.length) {
                    cursor = (cursor + 1) % matches.length;
                    paint();
                }
            } else if (e.key === 'ArrowUp') {
                e.preventDefault();
                if (matches.length) {
                    cursor = (cursor - 1 + matches.length) % matches.length;
                    paint();
                }
            } else if (e.key === 'Tab' && sections.length > 1) {
                e.preventDefault();
                cycleSection(e.shiftKey ? -1 : 1);
            } else if (e.key === 'Enter') {
                e.preventDefault();
                const target = matches[cursor];
                if (target) window.location.href = target.href;
            } else if (e.key === 'Escape') {
                e.preventDefault();
                close();
            }
        });
    }

    function open() {
        if (!box) build();
        clearTimeout(closeTimer);
        box.classList.remove('is-closing');
        box.hidden = false;
        document.body.classList.add('palette-open');

        activeSection = 'all';
        input.value = '';
        renderTabs();
        matches = filter('');
        cursor = 0;
        render(true);

        // Trigger CSS spring entrance on the next frame
        box.classList.remove('is-open');
        requestAnimationFrame(() => {
            requestAnimationFrame(() => {
                box.classList.add('is-open');
            });
        });

        input.focus();
    }

    function close() {
        if (!box || box.hidden) return;
        box.classList.remove('is-open');
        box.classList.add('is-closing');
        document.body.classList.remove('palette-open');

        clearTimeout(closeTimer);
        closeTimer = setTimeout(() => {
            box.hidden = true;
            box.classList.remove('is-closing');
        }, 220);
    }

    function typing(el) {
        if (!el) return false;
        const tag = el.tagName;
        return tag === 'INPUT' || tag === 'TEXTAREA' || tag === 'SELECT' || el.isContentEditable;
    }

    document.addEventListener('DOMContentLoaded', () => {
        items = destinations();
        if (!items.length) return;
        sections = buildSections(items);

        document.addEventListener('click', (e) => {
            if (e.target.closest('[data-palette-open]')) {
                e.preventDefault();
                open();
            }
        });

        document.addEventListener('keydown', (e) => {
            if ((e.ctrlKey || e.metaKey) && (e.key === 'k' || e.key === 'K')) {
                e.preventDefault();
                if (box && !box.hidden && !box.classList.contains('is-closing')) {
                    close();
                } else {
                    open();
                }
                return;
            }
            if (e.key === 'Escape' && box && !box.hidden) {
                close();
                return;
            }
            if (e.key === '/' && !typing(document.activeElement) && (!box || box.hidden)) {
                const search = document.querySelector(
                    '.toolbar-search input[type="search"], .toolbar input[type="search"]'
                );
                if (search) {
                    e.preventDefault();
                    search.focus();
                    search.select();
                }
            }
        });
    });
})();
