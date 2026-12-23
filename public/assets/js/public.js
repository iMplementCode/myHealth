/* ============================================================
   myHealth — Public Clinical OS Interactions (public.js)
   ------------------------------------------------------------
   Zero dependencies, strict-CSP safe (zero inline handlers).
   Powers:
     - Night Shift / Clinical Day theme toggle
     - Floating header scroll elevation & mobile menu drawer
     - Hero 4-tab Interactive Clinical Command Deck
     - Split-Canvas 3-slide Auth Spotlight Carousel
     - Interactive Role Scope Explorer on signup.php
     - Cursor-following radial spotlight on Bento cards
     - Scroll-triggered staggered reveals & metric count-ups
   ============================================================ */
(function () {
    'use strict';

    const prefersReduced = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;

    /* ── 1. Night Shift / Clinical Day Theme Toggle ──────── */
    document.querySelectorAll('[data-public-theme-toggle]').forEach((btn) => {
        btn.addEventListener('click', () => {
            const cur  = document.documentElement.getAttribute('data-theme') === 'light' ? 'light' : 'dark';
            const next = cur === 'light' ? 'dark' : 'light';
            document.documentElement.setAttribute('data-theme', next);
            try { localStorage.setItem('myhealth-public-theme', next); } catch (e) {}
        });
    });

    /* ── 2. Sticky Floating Header & Mobile Drawer ───────── */
    const nav = document.querySelector('[data-public-nav]');
    if (nav) {
        const syncNav = () => nav.classList.toggle('is-scrolled', window.scrollY > 18);
        syncNav();
        window.addEventListener('scroll', syncNav, { passive: true });
    }

    const menuBtn = document.querySelector('[data-nav-menu-toggle]');
    const menuEl  = document.querySelector('[data-nav-menu]');
    if (menuBtn && menuEl) {
        menuBtn.addEventListener('click', () => {
            const open = menuEl.classList.toggle('is-open');
            menuBtn.setAttribute('aria-expanded', open ? 'true' : 'false');
        });
        menuEl.querySelectorAll('a').forEach((link) => {
            link.addEventListener('click', () => {
                menuEl.classList.remove('is-open');
                menuBtn.setAttribute('aria-expanded', 'false');
            });
        });
    }

    /* ── 3. Hero Interactive 4-Tab Clinical Command Deck ─── */
    const deck = document.querySelector('[data-command-deck]');
    if (deck) {
        const tabs   = Array.from(deck.querySelectorAll('[data-deck-tab]'));
        const panels = Array.from(deck.querySelectorAll('[data-deck-panel]'));
        let activeIdx = 0;
        let userLocked = false;
        let deckTimer = null;

        const showTab = (idx) => {
            activeIdx = idx;
            const key = tabs[idx]?.getAttribute('data-deck-tab');
            tabs.forEach((t, i) => {
                const on = i === idx;
                t.classList.toggle('is-active', on);
                t.setAttribute('aria-selected', on ? 'true' : 'false');
            });
            panels.forEach((p) => {
                p.classList.toggle('is-active', p.getAttribute('data-deck-panel') === key);
            });
        };

        tabs.forEach((tab, idx) => {
            tab.addEventListener('click', () => {
                userLocked = true;
                if (deckTimer) clearInterval(deckTimer);
                showTab(idx);
            });
        });

        if (!prefersReduced && tabs.length > 1) {
            const startCycle = () => {
                if (userLocked) return;
                deckTimer = setInterval(() => {
                    if (!userLocked && !deck.matches(':hover')) {
                        showTab((activeIdx + 1) % tabs.length);
                    }
                }, 6500);
            };
            startCycle();
        }
    }

    /* ── 4. Auth Portal 3-Slide Clinical Carousel ────────── */
    const carousel = document.querySelector('[data-carousel]');
    if (carousel) {
        const slides = Array.from(carousel.querySelectorAll('[data-slide]'));
        const tabs   = Array.from(carousel.querySelectorAll('[data-slide-to]'));
        const delay  = parseInt(carousel.getAttribute('data-carousel-ms') || '5500', 10);
        let current  = 0;
        let timer    = null;

        const activate = (idx) => {
            current = idx % slides.length;
            slides.forEach((s, i) => s.classList.toggle('is-active', i === current));
            tabs.forEach((t, i) => {
                const on = i === current;
                t.classList.remove('is-active');
                // Reflow to restart progress animation smoothly
                if (on) {
                    void t.offsetWidth;
                    t.classList.add('is-active');
                }
                t.setAttribute('aria-selected', on ? 'true' : 'false');
            });
        };

        const schedule = () => {
            if (prefersReduced) return;
            clearTimeout(timer);
            timer = setTimeout(() => {
                if (!carousel.classList.contains('is-paused')) {
                    activate(current + 1);
                }
                schedule();
            }, delay);
        };

        tabs.forEach((tab, idx) => {
            tab.addEventListener('click', () => {
                activate(idx);
                schedule();
            });
        });

        carousel.addEventListener('mouseenter', () => carousel.classList.add('is-paused'));
        carousel.addEventListener('mouseleave', () => {
            carousel.classList.remove('is-paused');
            activate(current);
            schedule();
        });

        schedule();
    }

    /* ── 5. Interactive Role Scope Explorer (signup.php) ─── */
    const explorer = document.querySelector('[data-role-explorer]');
    if (explorer) {
        const roleBtns   = Array.from(explorer.querySelectorAll('[data-role-key]'));
        const rolePanels = Array.from(explorer.querySelectorAll('[data-role-panel]'));
        roleBtns.forEach((btn) => {
            btn.addEventListener('click', () => {
                const key = btn.getAttribute('data-role-key');
                roleBtns.forEach((b) => {
                    const on = b === btn;
                    b.classList.toggle('is-active', on);
                    b.setAttribute('aria-selected', on ? 'true' : 'false');
                });
                rolePanels.forEach((p) => {
                    p.hidden = p.getAttribute('data-role-panel') !== key;
                });
            });
        });
    }

    /* ── 6. Bento Card Cursor Spotlight ──────────────────── */
    if (!prefersReduced) {
        document.querySelectorAll('[data-spotlight]').forEach((card) => {
            card.addEventListener('pointermove', (e) => {
                const rect = card.getBoundingClientRect();
                card.style.setProperty('--mx', (e.clientX - rect.left) + 'px');
                card.style.setProperty('--my', (e.clientY - rect.top) + 'px');
            });
        });
    }

    /* ── 7. Scroll Reveals & Animated Metric Count-Up ────── */
    const reveals = Array.from(document.querySelectorAll('[data-reveal]'));
    if (reveals.length && !prefersReduced && 'IntersectionObserver' in window) {
        document.documentElement.classList.add('mh-js-ready');
        const io = new IntersectionObserver((entries) => {
            entries.forEach((entry) => {
                if (!entry.isIntersecting) return;
                entry.target.classList.add('is-visible');
                const counter = entry.target.querySelector('[data-count-to]');
                if (counter && !counter.dataset.counted) {
                    counter.dataset.counted = '1';
                    animateCount(counter);
                }
                io.unobserve(entry.target);
            });
        }, { threshold: 0.12, rootMargin: '0px 0px -30px 0px' });

        reveals.forEach((el, i) => {
            el.style.transitionDelay = ((i % 4) * 55) + 'ms';
            io.observe(el);
        });
    }

    function animateCount(el) {
        const target = parseInt(el.getAttribute('data-count-to') || '0', 10);
        const suffix = el.getAttribute('data-count-suffix') || '';
        const duration = 900;
        const start = performance.now();

        const step = (now) => {
            const p = Math.min(1, (now - start) / duration);
            const eased = 1 - Math.pow(1 - p, 3);
            el.textContent = Math.round(target * eased) + suffix;
            if (p < 1) requestAnimationFrame(step);
        };
        requestAnimationFrame(step);
    }
})();
