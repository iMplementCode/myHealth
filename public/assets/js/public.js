/* ============================================================
   myHealth — Public Pages Interactivity (public.js)
   ------------------------------------------------------------
   Zero dependencies, strict-CSP safe (no inline handlers).
   Handles mobile nav drawer, sticky navbar elevation, and
   interactive step highlighting on the auth document deck.
   ============================================================ */
(function () {
    'use strict';

    /* ── Sticky navbar scroll elevation ──────────────────── */
    const nav = document.querySelector('[data-public-nav]');
    if (nav) {
        const syncNav = () => {
            nav.classList.toggle('is-scrolled', window.scrollY > 14);
        };
        syncNav();
        window.addEventListener('scroll', syncNav, { passive: true });
    }

    /* ── Mobile navigation toggle ────────────────────────── */
    const toggle = document.querySelector('[data-nav-menu-toggle]');
    const links  = document.querySelector('[data-nav-menu]');
    if (toggle && links) {
        toggle.addEventListener('click', () => {
            const open = links.classList.toggle('is-open');
            toggle.setAttribute('aria-expanded', open ? 'true' : 'false');
        });
        links.querySelectorAll('a').forEach((a) => {
            a.addEventListener('click', () => {
                links.classList.remove('is-open');
                toggle.setAttribute('aria-expanded', 'false');
            });
        });
    }

    /* ── Auth showcase: workflow step pills highlight deck ── */
    const deck  = document.querySelector('[data-doc-deck]');
    const pills = document.querySelectorAll('[data-deck-step]');
    if (deck && pills.length) {
        const layers = deck.querySelectorAll('[data-deck-layer]');
        pills.forEach((pill) => {
            pill.addEventListener('click', () => {
                const target = pill.getAttribute('data-deck-step');
                pills.forEach((p) => {
                    const active = p === pill;
                    p.classList.toggle('is-active', active);
                    p.setAttribute('aria-selected', active ? 'true' : 'false');
                });
                layers.forEach((layer) => {
                    layer.classList.toggle(
                        'is-highlighted',
                        layer.getAttribute('data-deck-layer') === target
                    );
                });
            });
        });
    }
})();
