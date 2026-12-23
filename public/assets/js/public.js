/* ============================================================
   myHealth — Public Clinical OS Interactions (public.js)
   ------------------------------------------------------------
   Zero dependencies, strict-CSP safe (zero inline handlers).
   Powers:
     - Seamless Night Shift / Clinical Day theme morph
     - Floating header scroll elevation & smooth mobile drawer
     - Hero 4-tab Interactive Clinical Command Deck w/ gliding pill
     - Split-Canvas 3-slide Auth Spotlight Carousel w/ directional
       cross-fade & true in-place hover pause/resume
     - Interactive Role Scope Explorer w/ gliding capsule & cross-fade
     - Cursor-following radial spotlight on Bento cards
     - Scroll-triggered staggered reveals & metric count-ups
   ============================================================ */
(function () {
    'use strict';

    const prefersReduced = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;

    /**
     * Reusable GPU-composited gliding highlight capsule for any tab group.
     * Supports both single-row and multi-row wrapped pill groups smoothly.
     */
    function attachGlider(container, buttons, className) {
        if (!container || !buttons.length) return { moveTo: () => {} };

        const glide = document.createElement('span');
        glide.className = className;
        glide.setAttribute('aria-hidden', 'true');
        container.prepend(glide);
        container.classList.add('has-glide');

        let activeBtn = buttons.find((b) => b.classList.contains('is-active')) || buttons[0];

        const position = (btn, animate) => {
            if (!btn) return;
            activeBtn = btn;
            if (!animate) glide.classList.remove('is-ready');
            glide.style.width = btn.offsetWidth + 'px';
            glide.style.height = btn.offsetHeight + 'px';
            glide.style.transform = 'translate3d(' + btn.offsetLeft + 'px, ' + btn.offsetTop + 'px, 0)';
            if (!animate) {
                requestAnimationFrame(() => {
                    requestAnimationFrame(() => glide.classList.add('is-ready'));
                });
            }
        };

        position(activeBtn, false);

        if ('ResizeObserver' in window) {
            const ro = new ResizeObserver(() => position(activeBtn, false));
            ro.observe(container);
        } else {
            window.addEventListener('resize', () => position(activeBtn, false), { passive: true });
        }

        if (document.fonts && document.fonts.ready) {
            document.fonts.ready.then(() => position(activeBtn, false));
        }

        return {
            moveTo: (btn) => position(btn, true),
        };
    }

    /* ── 1. Night Shift / Clinical Day Smooth Theme Morph ── */
    let themeTimer = null;
    document.querySelectorAll('[data-public-theme-toggle]').forEach((btn) => {
        btn.addEventListener('click', () => {
            const root = document.documentElement;
            const cur  = root.getAttribute('data-theme') === 'light' ? 'light' : 'dark';
            const next = cur === 'light' ? 'dark' : 'light';

            if (!prefersReduced) {
                root.classList.add('mh-theme-switching');
                clearTimeout(themeTimer);
                themeTimer = setTimeout(() => root.classList.remove('mh-theme-switching'), 460);
            }

            root.setAttribute('data-theme', next);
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
        const tabBar = deck.querySelector('.mh-deck-tabs');
        const tabs   = Array.from(deck.querySelectorAll('[data-deck-tab]'));
        const panels = Array.from(deck.querySelectorAll('[data-deck-panel]'));
        const glider = attachGlider(tabBar, tabs, 'mh-deck-glide');
        let activeIdx = 0;
        let userLocked = false;
        let deckTimer = null;

        panels.forEach((p, i) => {
            p.setAttribute('aria-hidden', i === 0 ? 'false' : 'true');
        });

        const showTab = (idx) => {
            if (idx === activeIdx) return;
            const dir = idx > activeIdx ? 'next' : 'prev';
            const prevIdx = activeIdx;
            activeIdx = idx;

            const key = tabs[idx]?.getAttribute('data-deck-tab');
            deck.setAttribute('data-deck-dir', dir);

            tabs.forEach((t, i) => {
                const on = i === idx;
                t.classList.toggle('is-active', on);
                t.setAttribute('aria-selected', on ? 'true' : 'false');
            });
            glider.moveTo(tabs[idx]);

            panels.forEach((p, i) => {
                const on = p.getAttribute('data-deck-panel') === key;
                if (on && !prefersReduced) {
                    p.style.transition = 'none';
                    p.classList.remove('is-prev');
                    p.style.transform = dir === 'next' ? 'translate3d(22px, 0, 0) scale(0.988)' : 'translate3d(-22px, 0, 0) scale(0.988)';
                    p.style.opacity = '0';
                    void p.offsetWidth;
                    p.style.transition = '';
                    p.style.transform = '';
                    p.style.opacity = '';
                }
                p.classList.toggle('is-active', on);
                p.classList.toggle('is-prev', !on && i === prevIdx);
                p.setAttribute('aria-hidden', on ? 'false' : 'true');

                // Replay SVG spline draw cleanly whenever the finance lens activates
                if (on) {
                    const spline = p.querySelector('.mh-spline-line');
                    if (spline) {
                        spline.classList.remove('is-drawing');
                        void spline.getBoundingClientRect();
                        spline.classList.add('is-drawing');
                    }
                }
            });
        };

        tabs.forEach((tab, idx) => {
            tab.addEventListener('click', () => {
                userLocked = true;
                if (deckTimer) clearInterval(deckTimer);
                showTab(idx);
            });
        });

        let deckInView = true;
        if ('IntersectionObserver' in window) {
            const deckIo = new IntersectionObserver((entries) => {
                entries.forEach((entry) => {
                    deckInView = entry.isIntersecting;
                });
            }, { threshold: 0.05 });
            deckIo.observe(deck);
        }

        if (!prefersReduced && tabs.length > 1) {
            deckTimer = setInterval(() => {
                if (deckInView && !document.hidden && !userLocked && !deck.matches(':hover')) {
                    showTab((activeIdx + 1) % tabs.length);
                }
            }, 6500);
        }
    }

    /* ── 4. Auth Portal 3-Slide Clinical Carousel ────────── */
    const carousel = document.querySelector('[data-carousel]');
    if (carousel) {
        const slides = Array.from(carousel.querySelectorAll('[data-slide]'));
        const tabs   = Array.from(carousel.querySelectorAll('[data-slide-to]'));
        const delay  = parseInt(carousel.getAttribute('data-carousel-ms') || '5500', 10);
        let current   = 0;
        let timer     = null;
        let startedAt = performance.now();
        let remaining = delay;
        let paused    = false;

        carousel.style.setProperty('--carousel-ms', delay + 'ms');

        const syncAria = () => {
            slides.forEach((s, i) => {
                s.setAttribute('aria-hidden', i === current ? 'false' : 'true');
            });
        };
        syncAria();

        const restartProgress = (idx) => {
            tabs.forEach((t, i) => {
                const on = i === idx;
                t.classList.remove('is-active');
                t.setAttribute('aria-selected', on ? 'true' : 'false');
                if (on) {
                    const bar = t.querySelector('.mh-carousel-bar i');
                    if (bar) {
                        bar.style.animation = 'none';
                        void bar.offsetWidth;
                        bar.style.animation = '';
                    }
                    t.classList.add('is-active');
                }
            });
        };

        const activate = (nextIdx, explicitDir) => {
            const target = ((nextIdx % slides.length) + slides.length) % slides.length;
            if (target === current) return;

            const dir = explicitDir || (target > current || (current === slides.length - 1 && target === 0) ? 'next' : 'prev');
            const prev = current;
            current = target;

            carousel.setAttribute('data-dir', dir);

            slides.forEach((s, i) => {
                s.classList.remove('is-active', 'is-exiting-left', 'is-exiting-right');
                if (i === prev) {
                    s.classList.add(dir === 'next' ? 'is-exiting-left' : 'is-exiting-right');
                } else if (i === current) {
                    if (!prefersReduced) {
                        s.style.transition = 'none';
                        s.style.transform = dir === 'next' ? 'translate3d(24px, 0, 0) scale(0.982)' : 'translate3d(-24px, 0, 0) scale(0.982)';
                        s.style.opacity = '0';
                        void s.offsetWidth;
                        s.style.transition = '';
                        s.style.transform = '';
                        s.style.opacity = '';
                    }
                    s.classList.add('is-active');
                }
            });

            syncAria();
            restartProgress(current);
            remaining = delay;
            startedAt = performance.now();
        };

        const schedule = (waitMs) => {
            if (prefersReduced) return;
            clearTimeout(timer);
            startedAt = performance.now();
            timer = setTimeout(() => {
                if (!paused) {
                    activate(current + 1, 'next');
                    schedule(delay);
                }
            }, waitMs);
        };

        tabs.forEach((tab, idx) => {
            tab.addEventListener('click', () => {
                if (idx === current) return;
                const dir = idx > current ? 'next' : 'prev';
                activate(idx, dir);
                if (!paused) schedule(delay);
            });
        });

        carousel.addEventListener('mouseenter', () => {
            if (prefersReduced) return;
            paused = true;
            carousel.classList.add('is-paused');
            clearTimeout(timer);
            remaining = Math.max(300, remaining - (performance.now() - startedAt));
        });

        carousel.addEventListener('mouseleave', () => {
            if (prefersReduced) return;
            paused = false;
            carousel.classList.remove('is-paused');
            schedule(remaining);
        });

        // Pause quietly when tab is hidden so progress never desyncs
        document.addEventListener('visibilitychange', () => {
            if (prefersReduced) return;
            if (document.hidden) {
                clearTimeout(timer);
                carousel.classList.add('is-paused');
                remaining = Math.max(300, remaining - (performance.now() - startedAt));
            } else if (!paused) {
                carousel.classList.remove('is-paused');
                schedule(remaining);
            }
        });

        schedule(delay);
    }

    /* ── 5. Interactive Role Scope Explorer (signup.php) ─── */
    const explorer = document.querySelector('[data-role-explorer]');
    if (explorer) {
        const tabBar     = explorer.querySelector('.mh-role-tabs');
        const roleBtns   = Array.from(explorer.querySelectorAll('[data-role-key]'));
        const rolePanels = Array.from(explorer.querySelectorAll('[data-role-panel]'));
        const glider     = attachGlider(tabBar, roleBtns, 'mh-role-glide');

        roleBtns.forEach((btn) => {
            btn.addEventListener('click', () => {
                const key = btn.getAttribute('data-role-key');
                roleBtns.forEach((b) => {
                    const on = b === btn;
                    b.classList.toggle('is-active', on);
                    b.setAttribute('aria-selected', on ? 'true' : 'false');
                });
                glider.moveTo(btn);

                rolePanels.forEach((p) => {
                    const on = p.getAttribute('data-role-panel') === key;
                    p.classList.toggle('is-active', on);
                    p.setAttribute('aria-hidden', on ? 'false' : 'true');
                });
            });
        });
    }

    /* ── 6. Bento Card Cursor Spotlight (rAF-throttled) ──── */
    if (!prefersReduced) {
        document.querySelectorAll('[data-spotlight]').forEach((card) => {
            let raf = 0;
            let lastX = 0;
            let lastY = 0;
            card.addEventListener('pointermove', (e) => {
                const rect = card.getBoundingClientRect();
                lastX = e.clientX - rect.left;
                lastY = e.clientY - rect.top;
                if (!raf) {
                    raf = requestAnimationFrame(() => {
                        card.style.setProperty('--mx', lastX + 'px');
                        card.style.setProperty('--my', lastY + 'px');
                        raf = 0;
                    });
                }
            }, { passive: true });
        });
    }

    /* ── 7. Offscreen Animation Pause & Scroll Reveals ───── */
    if (!prefersReduced && 'IntersectionObserver' in window) {
        const animZones = document.querySelectorAll('.mh-hero, .mh-sec-radar, .mh-cta-banner');
        if (animZones.length) {
            const animIo = new IntersectionObserver((entries) => {
                entries.forEach((entry) => {
                    entry.target.classList.toggle('is-offscreen', !entry.isIntersecting);
                });
            }, { threshold: 0.01 });
            animZones.forEach((z) => animIo.observe(z));
        }
    }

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
        }, { threshold: 0.10, rootMargin: '0px 0px -24px 0px' });

        reveals.forEach((el, i) => {
            el.style.transitionDelay = ((i % 4) * 65) + 'ms';
            io.observe(el);
        });
    }

    function animateCount(el) {
        const target = parseInt(el.getAttribute('data-count-to') || '0', 10);
        const suffix = el.getAttribute('data-count-suffix') || '';
        const duration = 1050;
        const start = performance.now();

        const step = (now) => {
            const p = Math.min(1, (now - start) / duration);
            // Smooth quartic ease-out
            const eased = 1 - Math.pow(1 - p, 4);
            el.textContent = Math.round(target * eased) + suffix;
            if (p < 1) requestAnimationFrame(step);
        };
        requestAnimationFrame(step);
    }
})();
