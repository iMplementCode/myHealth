/**
 * ============================================================
 *  User Provisioning Helpers (user_form.js)
 * ------------------------------------------------------------
 *  Shared by the Add User modal (users/index.php) and the
 *  standalone Add User form (users/create.php):
 *    • Autogenerate collision-free username from Name or Email
 *    • Autogenerate strong CSPRNG policy-compliant password
 *      (fills both Password & Confirm Password and reveals it)
 *    • One-click Copy password to clipboard
 * ============================================================
 */

(function () {
    'use strict';

    function toast(msg, type) {
        if (window.App && typeof window.App.toast === 'function') {
            window.App.toast(msg, type || 'info');
        }
    }

    function clientDeriveUsername(source, first, last, email) {
        var raw = '';
        if (source === 'email') {
            raw = (email || '').trim().split('@')[0] || '';
        } else {
            var f = (first || '').trim().toLowerCase().replace(/[^a-z0-9]+/g, '');
            var l = (last || '').trim().toLowerCase().replace(/[^a-z0-9]+/g, '');
            raw = f && l ? (f + '.' + l) : (f || l);
        }
        var clean = raw.toLowerCase()
            .replace(/[^a-z0-9._-]+/g, '.')
            .replace(/[._-]{2,}/g, '.')
            .replace(/^[._-]+|[._-]+$/g, '')
            .slice(0, 42);
        while (clean.length > 0 && clean.length < 3) {
            clean += '0';
        }
        return clean;
    }

    function clientGeneratePassword(length) {
        var lower  = 'abcdefghjkmnpqrstuvwxyz';
        var upper  = 'ABCDEFGHJKLMNPQRSTUVWXYZ';
        var digits = '23456789';
        var sym    = '!@#$%&*?-';
        var pool   = lower + upper + digits + sym;
        var len    = Math.max(16, length || 16);

        function pick(str) {
            if (window.crypto && window.crypto.getRandomValues) {
                var arr = new Uint32Array(1);
                window.crypto.getRandomValues(arr);
                return str[arr[0] % str.length];
            }
            return str[Math.floor(Math.random() * str.length)];
        }

        var chars = [
            pick(lower), pick(lower),
            pick(upper), pick(upper),
            pick(digits), pick(digits),
            pick(sym)
        ];
        while (chars.length < len) {
            chars.push(pick(pool));
        }
        for (var i = chars.length - 1; i > 0; i--) {
            var j = 0;
            if (window.crypto && window.crypto.getRandomValues) {
                var r = new Uint32Array(1);
                window.crypto.getRandomValues(r);
                j = r[0] % (i + 1);
            } else {
                j = Math.floor(Math.random() * (i + 1));
            }
            var tmp = chars[i];
            chars[i] = chars[j];
            chars[j] = tmp;
        }
        return chars.join('');
    }

    function setPasswordVisible(form, fieldName, visible) {
        var input = form.querySelector('[name="' + fieldName + '"]');
        var btn   = form.querySelector('[data-toggle-password="' + fieldName + '"]');
        if (input) {
            input.type = visible ? 'text' : 'password';
        }
        if (btn) {
            btn.textContent = visible ? 'Hide' : 'Show';
            btn.setAttribute('aria-label', visible ? 'Hide password' : 'Show password');
            btn.setAttribute('aria-pressed', visible ? 'true' : 'false');
        }
    }

    function revealCopyButton(form) {
        var pwdEl   = form.querySelector('[name="password"]');
        var copyBtn = form.querySelector('[data-copy-password]');
        if (copyBtn && pwdEl) {
            copyBtn.hidden = pwdEl.value.trim() === '';
        }
    }

    function postHelper(form, payload) {
        var fd = new FormData();
        var csrf = form.querySelector('[name="csrf_token"]');
        if (csrf) fd.append('csrf_token', csrf.value);
        Object.keys(payload).forEach(function (k) {
            fd.append(k, payload[k] || '');
        });
        return fetch(form.getAttribute('action') || window.location.href, {
            method: 'POST',
            body: fd,
            headers: {
                'X-Requested-With': 'XMLHttpRequest',
                'Accept': 'application/json'
            }
        }).then(function (r) {
            return r.json();
        });
    }

    /* ── Delegated handlers (work on both modal & standalone form) ── */
    document.addEventListener('click', function (e) {
        // 1. Autogenerate username (from Name or from Email)
        var userBtn = e.target.closest('[data-gen-username]');
        if (userBtn) {
            var form = userBtn.closest('form');
            if (!form) return;

            var source = userBtn.getAttribute('data-gen-username') === 'email' ? 'email' : 'name';
            var first  = (form.querySelector('[name="first_name"]')?.value || '').trim();
            var last   = (form.querySelector('[name="last_name"]')?.value || '').trim();
            var email  = (form.querySelector('[name="email"]')?.value || '').trim();
            var target = form.querySelector('[name="username"]');
            if (!target) return;

            if (source === 'email' && !email) {
                toast('Enter an email address first to generate a username from it.', 'warning');
                form.querySelector('[name="email"]')?.focus();
                return;
            }
            if (source === 'name' && !first && !last) {
                toast('Enter a first name or last name first.', 'warning');
                form.querySelector('[name="first_name"]')?.focus();
                return;
            }

            // Instant local preview, then refine with DB-unique suggestion
            var localVal = clientDeriveUsername(source, first, last, email);
            if (localVal) {
                target.value = localVal;
            }

            userBtn.disabled = true;
            postHelper(form, {
                _action: 'suggest_username',
                source: source,
                first_name: first,
                last_name: last,
                email: email
            }).then(function (data) {
                if (data && data.success && data.username) {
                    target.value = data.username;
                    target.dispatchEvent(new Event('input', { bubbles: true }));
                } else if (data && data.message) {
                    toast(data.message, 'warning');
                }
            }).catch(function () {
                // Keep clean local derivation if network request fails
            }).finally(function () {
                userBtn.disabled = false;
            });
            return;
        }

        // 2. Autogenerate strong password
        var pwdBtn = e.target.closest('[data-gen-password]');
        if (pwdBtn) {
            var pForm = pwdBtn.closest('form');
            if (!pForm) return;
            var pwdInput = pForm.querySelector('[name="password"]');
            var cfmInput = pForm.querySelector('[name="confirm_password"]');
            if (!pwdInput) return;

            var applyPwd = function (val) {
                pwdInput.value = val;
                if (cfmInput) cfmInput.value = val;
                setPasswordVisible(pForm, 'password', true);
                setPasswordVisible(pForm, 'confirm_password', true);
                revealCopyButton(pForm);
                pwdInput.dispatchEvent(new Event('input', { bubbles: true }));
                if (cfmInput) cfmInput.dispatchEvent(new Event('input', { bubbles: true }));
            };

            pwdBtn.disabled = true;
            postHelper(pForm, {
                _action: 'generate_password',
                first_name: pForm.querySelector('[name="first_name"]')?.value || '',
                last_name: pForm.querySelector('[name="last_name"]')?.value || '',
                email: pForm.querySelector('[name="email"]')?.value || ''
            }).then(function (data) {
                if (data && data.success && data.password) {
                    applyPwd(data.password);
                } else {
                    applyPwd(clientGeneratePassword(16));
                }
            }).catch(function () {
                applyPwd(clientGeneratePassword(16));
            }).finally(function () {
                pwdBtn.disabled = false;
            });
            return;
        }

        // 3. Copy generated/typed password to clipboard
        var copyBtn = e.target.closest('[data-copy-password]');
        if (copyBtn) {
            var cForm = copyBtn.closest('form');
            var val   = cForm?.querySelector('[name="password"]')?.value || '';
            if (!val) return;

            var done = function () {
                var prev = copyBtn.textContent;
                copyBtn.textContent = 'Copied!';
                setTimeout(function () { copyBtn.textContent = prev; }, 1600);
            };

            if (navigator.clipboard && navigator.clipboard.writeText) {
                navigator.clipboard.writeText(val).then(done).catch(function () {
                    toast('Could not copy automatically — select the visible password to copy.', 'info');
                });
            } else {
                var ta = document.createElement('textarea');
                ta.value = val;
                ta.style.position = 'fixed';
                ta.style.opacity = '0';
                document.body.appendChild(ta);
                ta.select();
                try { document.execCommand('copy'); done(); } catch (err) { /* ignore */ }
                ta.remove();
            }
        }
    });

    // Show/hide Copy button dynamically as password is typed
    document.addEventListener('input', function (e) {
        if (e.target && e.target.name === 'password') {
            var form = e.target.closest('form');
            if (form) revealCopyButton(form);
        }
    });
})();
