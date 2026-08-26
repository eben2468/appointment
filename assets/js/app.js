/* ==========================================================================
   VVU Executive Appointment Management System — client runtime
   Office of the Vice-Chancellor, Valley View University

   No frameworks and no CDN: one file, progressive enhancement throughout.
   Every screen works with JavaScript disabled (forms post normally); this layer
   removes page reloads, adds confirmation dialogs, toasts and the calendar.

   Modules
     Core        — small helpers, CSRF-aware fetch, formatting
     Toast       — transient confirmations
     Modal       — dialogs, confirmations and AJAX-loaded panels
     Dropdown    — menus and the notification tray
     Forms       — validation hints, character counters, dirty-state guard
     Tables      — sortable headers, row selection, responsive labels
     Search      — global search with keyboard navigation
     Calendar    — month / week / day / agenda views with drag-and-drop
     Charts      — inline SVG bar, line and distribution charts
     Stepper     — the multi-step public request form
     Sidebar     — off-canvas drawer on small screens
   ========================================================================== */

(function () {
    'use strict';

    /* ======================================================================
       Core
       ====================================================================== */

    const App = {
        base: document.documentElement.dataset.base || '',
        csrf: '',
        reduceMotion: window.matchMedia('(prefers-reduced-motion: reduce)').matches
    };

    const $  = (selector, scope) => (scope || document).querySelector(selector);
    const $$ = (selector, scope) => Array.from((scope || document).querySelectorAll(selector));

    const el = (tag, attrs, children) => {
        const node = document.createElement(tag);

        Object.entries(attrs || {}).forEach(([key, value]) => {
            if (value === null || value === undefined || value === false) return;
            if (key === 'class') node.className = value;
            else if (key === 'text') node.textContent = value;
            else if (key === 'html') node.innerHTML = value;
            else if (key.startsWith('on') && typeof value === 'function') {
                node.addEventListener(key.slice(2).toLowerCase(), value);
            } else node.setAttribute(key, value);
        });

        (Array.isArray(children) ? children : children ? [children] : []).forEach((child) => {
            if (child === null || child === undefined) return;
            node.appendChild(typeof child === 'string' ? document.createTextNode(child) : child);
        });

        return node;
    };

    const url = (path) => App.base + (path.startsWith('/') ? path : '/' + path);

    const escapeHtml = (value) => String(value === null || value === undefined ? '' : value)
        .replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;')
        .replace(/"/g, '&quot;').replace(/'/g, '&#039;');

    /**
     * Run the <script> blocks inside freshly injected markup.
     *
     * Assigning to innerHTML parses script elements but the HTML specification
     * requires that they never execute. The server-rendered panels — approve,
     * reschedule, complete and the rest — carry their submit handler in an
     * inline script, so without this they load looking perfectly normal while
     * none of their buttons are wired to anything.
     */
    function runScripts(scope) {
        if (!scope) return;

        scope.querySelectorAll('script').forEach((old) => {
            const fresh = document.createElement('script');

            Array.prototype.forEach.call(old.attributes, (attribute) => {
                fresh.setAttribute(attribute.name, attribute.value);
            });

            fresh.textContent = old.textContent;
            old.parentNode.replaceChild(fresh, old);
        });
    }

    /** SVG icon markup, matching the server-side icon set for the few the client draws. */
    const ICONS = {
        check: '<path d="M20 6.5 9 17.5l-5-5"/>',
        'check-circle': '<circle cx="12" cy="12" r="9"/><path d="m8.2 12.3 2.6 2.6 5-5"/>',
        'alert-circle': '<circle cx="12" cy="12" r="9"/><path d="M12 7.5v5M12 16.2h.01"/>',
        'alert-triangle': '<path d="M10.3 3.9 2 18.2a2 2 0 0 0 1.7 3h16.6a2 2 0 0 0 1.7-3L13.7 3.9a2 2 0 0 0-3.4 0Z"/><path d="M12 9v4.2M12 17h.01"/>',
        info: '<circle cx="12" cy="12" r="9"/><path d="M12 16.5v-5M12 8h.01"/>',
        close: '<path d="M18 6 6 18M6 6l12 12"/>',
        search: '<circle cx="10.8" cy="10.8" r="7.3"/><path d="m20.5 20.5-4.4-4.4"/>',
        calendar: '<rect x="3" y="4" width="18" height="17" rx="2"/><path d="M16 2v4M8 2v4M3 10h18"/>',
        user: '<path d="M19 21v-1.5A4.5 4.5 0 0 0 14.5 15h-5A4.5 4.5 0 0 0 5 19.5V21"/><circle cx="12" cy="7.5" r="4"/>',
        clock: '<circle cx="12" cy="12" r="9"/><path d="M12 7.5V12l3.2 2"/>',
        'chevron-left': '<path d="m15 18-6-6 6-6"/>',
        'chevron-right': '<path d="m9 18 6-6-6-6"/>',
        lock: '<rect x="4" y="10.5" width="16" height="11" rx="2"/><path d="M7.8 10.5V7a4.2 4.2 0 0 1 8.4 0v3.5"/>',
        'file-text': '<path d="M14 2.5H7a2 2 0 0 0-2 2v15a2 2 0 0 0 2 2h10a2 2 0 0 0 2-2V7.5Z"/><path d="M14 2.5v5h5M8.5 13h7M8.5 17h4.5"/>',
        inbox: '<path d="M21.5 12h-5.5l-2 3h-4l-2-3H2.5"/><path d="M6 4.5h12l3.5 7.5V19a2 2 0 0 1-2 2h-15a2 2 0 0 1-2-2v-7Z"/>'
    };

    const icon = (name, classes) => '<svg class="' + (classes || 'icon') + '" viewBox="0 0 24 24" fill="none" '
        + 'stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">'
        + (ICONS[name] || ICONS.info) + '</svg>';

    /** fetch() wrapper that always sends the CSRF token and understands our JSON envelope. */
    async function request(path, options) {
        const config = Object.assign({ method: 'GET', headers: {} }, options || {});

        config.headers['X-Requested-With'] = 'XMLHttpRequest';
        config.headers['Accept'] = 'application/json';

        if (config.method !== 'GET') {
            config.headers['X-CSRF-Token'] = App.csrf;
        }

        if (config.json) {
            config.headers['Content-Type'] = 'application/json';
            config.body = JSON.stringify(config.json);
            delete config.json;
        }

        let response;

        try {
            response = await fetch(url(path), config);
        } catch (error) {
            throw new Error('The server could not be reached. Please check your connection and try again.');
        }

        let payload = {};
        const text = await response.text();

        if (text) {
            try {
                payload = JSON.parse(text);
            } catch (error) {
                throw new Error('The server sent an unexpected response. Please refresh the page.');
            }
        }

        // A rejected CSRF token or a lost session means signing in again; a plain
        // 403 means the user simply may not do this, and should stay put.
        if (response.status === 401 || (response.status === 403 && payload.code === 'csrf')) {
            Toast.error(payload.message || 'Your session has expired.', 'Please sign in again');
            window.setTimeout(() => { window.location.href = url('/login'); }, 1800);
            throw new Error(payload.message || 'Session expired');
        }

        if (!response.ok || payload.ok === false) {
            const error = new Error(payload.message || 'That did not work. Please try again.');
            error.payload = payload;
            error.status = response.status;
            throw error;
        }

        return payload;
    }

    /* ======================================================================
       Toast
       ====================================================================== */

    const Toast = (function () {
        let stack = null;

        function container() {
            if (!stack) {
                stack = el('div', { class: 'toast-stack', role: 'status', 'aria-live': 'polite' });
                document.body.appendChild(stack);
            }
            return stack;
        }

        function show(type, message, title, duration) {
            const iconName = { success: 'check-circle', error: 'alert-circle', warning: 'alert-triangle', info: 'info' }[type] || 'info';

            const toast = el('div', { class: 'toast toast--' + type });
            toast.innerHTML =
                '<span class="toast__icon">' + icon(iconName) + '</span>'
                + '<div class="toast__body">'
                + (title ? '<div class="toast__title">' + escapeHtml(title) + '</div>' : '')
                + '<div class="toast__text">' + escapeHtml(message) + '</div>'
                + '</div>'
                + '<button type="button" class="toast__close" aria-label="Dismiss">' + icon('close') + '</button>';

            toast.querySelector('.toast__close').addEventListener('click', () => dismiss(toast));
            container().appendChild(toast);

            const life = duration || (type === 'error' ? 8000 : 4600);
            const timer = window.setTimeout(() => dismiss(toast), life);

            toast.addEventListener('mouseenter', () => window.clearTimeout(timer));

            return toast;
        }

        function dismiss(toast) {
            if (!toast || toast.classList.contains('is-leaving')) return;
            toast.classList.add('is-leaving');
            window.setTimeout(() => toast.remove(), App.reduceMotion ? 0 : 200);
        }

        return {
            success: (message, title) => show('success', message, title),
            error:   (message, title) => show('error', message, title || null),
            warning: (message, title) => show('warning', message, title),
            info:    (message, title) => show('info', message, title),
            show
        };
    })();

    /* ======================================================================
       Modal
       ====================================================================== */

    const Modal = (function () {
        let root = null;
        let lastFocus = null;
        let currentResolve = null;

        function ensure() {
            if (root) return root;

            root = el('div', { class: 'modal-root', role: 'dialog', 'aria-modal': 'true' });
            root.appendChild(el('div', { class: 'modal' }));

            root.addEventListener('mousedown', (event) => {
                if (event.target === root) close(null);
            });

            document.body.appendChild(root);
            return root;
        }

        function trapFocus(event) {
            if (event.key !== 'Tab' || !root || !root.classList.contains('is-open')) return;

            const focusables = $$('a[href], button:not([disabled]), input:not([disabled]), select:not([disabled]), textarea:not([disabled]), [tabindex]:not([tabindex="-1"])', root)
                .filter((node) => node.offsetParent !== null);

            if (!focusables.length) return;

            const first = focusables[0];
            const last = focusables[focusables.length - 1];

            if (event.shiftKey && document.activeElement === first) {
                event.preventDefault();
                last.focus();
            } else if (!event.shiftKey && document.activeElement === last) {
                event.preventDefault();
                first.focus();
            }
        }

        function open(html, options) {
            const settings = options || {};
            ensure();

            const panel = $('.modal', root);
            panel.className = 'modal' + (settings.size ? ' modal--' + settings.size : '');
            panel.innerHTML = html;

            lastFocus = document.activeElement;
            root.classList.add('is-open');
            document.body.style.overflow = 'hidden';

            $$('[data-modal-close]', panel).forEach((node) => {
                node.addEventListener('click', (event) => {
                    event.preventDefault();
                    close(null);
                });
            });

            window.setTimeout(() => {
                const target = $('[autofocus]', panel) || $('.modal__close', panel) || panel;
                if (target && target.focus) target.focus();
            }, 60);

            if (typeof settings.onOpen === 'function') settings.onOpen(panel);

            return panel;
        }

        function close(result) {
            if (!root) return;

            root.classList.remove('is-open');
            document.body.style.overflow = '';

            if (currentResolve) {
                currentResolve(result);
                currentResolve = null;
            }

            window.setTimeout(() => {
                if (root && !root.classList.contains('is-open')) $('.modal', root).innerHTML = '';
            }, App.reduceMotion ? 0 : 220);

            if (lastFocus && lastFocus.focus) lastFocus.focus();
        }

        /** Confirmation dialog. Resolves true when the user confirms. */
        function confirm(options) {
            const settings = Object.assign({
                title: 'Are you sure?',
                message: '',
                confirmLabel: 'Confirm',
                cancelLabel: 'Cancel',
                tone: 'warn',
                iconName: 'alert-triangle',
                requireReason: false,
                reasonLabel: 'Reason',
                reasonHint: '',
                reasonRequired: true,
                reasonValue: ''
            }, options || {});

            const toneClass = { danger: 'confirm__icon--danger', info: 'confirm__icon--info', ok: 'confirm__icon--ok' }[settings.tone] || '';
            const buttonClass = { danger: 'btn--danger', info: 'btn--primary', ok: 'btn--success' }[settings.tone] || 'btn--primary';

            const html =
                '<div class="modal__body">'
                + '<div class="confirm">'
                + '<div class="confirm__icon ' + toneClass + '">' + icon(settings.iconName, 'icon icon-lg') + '</div>'
                + '<div class="confirm__body">'
                + '<h3 class="modal__title">' + escapeHtml(settings.title) + '</h3>'
                + (settings.message ? '<p>' + settings.message + '</p>' : '')
                + (settings.requireReason
                    ? '<div class="field mt-2">'
                      + '<label class="field__label" for="modal-reason">' + escapeHtml(settings.reasonLabel)
                      + (settings.reasonRequired ? ' <span class="req" aria-hidden="true">*</span>' : '')
                      + '</label>'
                      + (settings.reasonHint ? '<p class="field__hint">' + escapeHtml(settings.reasonHint) + '</p>' : '')
                      + '<textarea class="textarea" id="modal-reason" rows="3" autofocus>' + escapeHtml(settings.reasonValue) + '</textarea>'
                      + '<div class="field__error hidden" data-reason-error>' + icon('alert-circle') + '<span></span></div>'
                      + '</div>'
                    : '')
                + '</div></div></div>'
                + '<div class="modal__foot">'
                + '<button type="button" class="btn btn--ghost" data-modal-close>' + escapeHtml(settings.cancelLabel) + '</button>'
                + '<button type="button" class="btn ' + buttonClass + '" data-confirm>' + escapeHtml(settings.confirmLabel) + '</button>'
                + '</div>';

            return new Promise((resolve) => {
                currentResolve = resolve;

                const panel = open(html, { size: 'sm' });
                const reason = $('#modal-reason', panel);
                const errorBox = $('[data-reason-error]', panel);

                $('[data-confirm]', panel).addEventListener('click', () => {
                    if (settings.requireReason && settings.reasonRequired) {
                        const value = (reason.value || '').trim();

                        if (value.length < 3) {
                            errorBox.classList.remove('hidden');
                            errorBox.querySelector('span').textContent = 'Please give a short reason — it is recorded and sent to the visitor.';
                            reason.classList.add('is-invalid');
                            reason.focus();
                            return;
                        }
                    }

                    const payload = settings.requireReason ? { confirmed: true, reason: (reason.value || '').trim() } : true;
                    currentResolve = null;
                    resolve(payload);
                    close(undefined);
                });

                if (reason) {
                    reason.addEventListener('input', () => {
                        errorBox.classList.add('hidden');
                        reason.classList.remove('is-invalid');
                    });
                }
            });
        }

        /** Load a server-rendered panel into the modal. */
        async function load(path, options) {
            const settings = options || {};

            open('<div class="modal__body"><div class="skeleton skeleton--title"></div>'
                + '<div class="skeleton skeleton--line mb-1"></div>'
                + '<div class="skeleton skeleton--line mb-1"></div>'
                + '<div class="skeleton skeleton--line-short"></div></div>', settings);

            try {
                const response = await fetch(url(path), {
                    headers: { 'X-Requested-With': 'XMLHttpRequest' }
                });

                if (!response.ok) throw new Error('Request failed with status ' + response.status);

                const html = await response.text();
                const panel = open(html, settings);

                Forms.bind(panel);
                Charts.render(panel);
                runScripts(panel);

                return panel;
            } catch (error) {
                open('<div class="modal__body"><div class="notice notice--danger">' + icon('alert-circle')
                    + '<div><div class="notice__title">Could not load that</div><p>'
                    + escapeHtml(error.message) + '</p></div></div></div>'
                    + '<div class="modal__foot"><button type="button" class="btn btn--secondary" data-modal-close>Close</button></div>',
                    { size: 'sm' });
                return null;
            }
        }

        document.addEventListener('keydown', (event) => {
            if (event.key === 'Escape' && root && root.classList.contains('is-open')) close(null);
            trapFocus(event);
        });

        return { open, close, confirm, load };
    })();

    /* ======================================================================
       Dropdown
       ====================================================================== */

    const Dropdown = (function () {
        function closeAll(except) {
            $$('.dropdown.is-open').forEach((node) => {
                if (node !== except) {
                    node.classList.remove('is-open');
                    const trigger = $('[data-dropdown-toggle]', node);
                    if (trigger) trigger.setAttribute('aria-expanded', 'false');
                }
            });
        }

        function init() {
            document.addEventListener('click', (event) => {
                const trigger = event.target.closest('[data-dropdown-toggle]');

                if (trigger) {
                    event.preventDefault();
                    const parent = trigger.closest('.dropdown');
                    const wasOpen = parent.classList.contains('is-open');

                    closeAll(parent);
                    parent.classList.toggle('is-open', !wasOpen);
                    trigger.setAttribute('aria-expanded', String(!wasOpen));

                    if (!wasOpen && trigger.dataset.dropdownLoad) {
                        loadPanel(parent, trigger.dataset.dropdownLoad);
                    }

                    return;
                }

                if (!event.target.closest('.dropdown__panel')) closeAll(null);
            });

            document.addEventListener('keydown', (event) => {
                if (event.key === 'Escape') closeAll(null);
            });
        }

        async function loadPanel(parent, path) {
            const target = $('[data-dropdown-body]', parent);
            if (!target || target.dataset.loaded === '1') return;

            target.innerHTML = '<div class="p-0">'
                + '<div class="skeleton-row"><div class="skeleton skeleton--avatar"></div><div class="flex-1">'
                + '<div class="skeleton skeleton--line mb-1"></div><div class="skeleton skeleton--line-short"></div></div></div>'
                + '<div class="skeleton-row"><div class="skeleton skeleton--avatar"></div><div class="flex-1">'
                + '<div class="skeleton skeleton--line mb-1"></div><div class="skeleton skeleton--line-short"></div></div></div></div>';

            try {
                const response = await fetch(url(path), { headers: { 'X-Requested-With': 'XMLHttpRequest' } });
                target.innerHTML = await response.text();
                runScripts(target);
                target.dataset.loaded = '1';
            } catch (error) {
                target.innerHTML = '<p class="small muted p-0" style="padding:.8rem">Could not load these right now.</p>';
            }
        }

        return { init, closeAll };
    })();

    /* ======================================================================
       Forms
       ====================================================================== */

    const Forms = (function () {
        /** Buttons that submit and should show progress. */
        function bindSubmitState(scope) {
            $$('form[data-loading]', scope).forEach((form) => {
                if (form.dataset.boundLoading) return;
                form.dataset.boundLoading = '1';

                form.addEventListener('submit', () => {
                    const button = form.querySelector('[type="submit"]');
                    if (!button) return;

                    button.classList.add('is-loading');
                    button.disabled = true;

                    // Re-enable if the browser restores the page from cache.
                    window.setTimeout(() => {
                        button.classList.remove('is-loading');
                        button.disabled = false;
                    }, 12000);
                });
            });
        }

        function bindCounters(scope) {
            $$('[data-counter]', scope).forEach((input) => {
                if (input.dataset.boundCounter) return;
                input.dataset.boundCounter = '1';

                const max = parseInt(input.getAttribute('maxlength') || input.dataset.counter, 10);
                if (!max) return;

                const output = el('span', { class: 'field__count' });
                const label = input.closest('.field') ? input.closest('.field').querySelector('.field__label') : null;
                (label || input.parentNode).appendChild(output);

                const update = () => {
                    const used = input.value.length;
                    output.textContent = used + ' / ' + max;
                    output.classList.toggle('is-near', used > max * 0.85 && used <= max);
                    output.classList.toggle('is-over', used > max);
                };

                input.addEventListener('input', update);
                update();
            });
        }

        function bindPasswordToggles(scope) {
            $$('[data-password-toggle]', scope).forEach((button) => {
                if (button.dataset.bound) return;
                button.dataset.bound = '1';

                button.addEventListener('click', () => {
                    const input = document.getElementById(button.dataset.passwordToggle);
                    if (!input) return;

                    const showing = input.type === 'text';
                    input.type = showing ? 'password' : 'text';
                    button.setAttribute('aria-label', showing ? 'Show password' : 'Hide password');
                    button.innerHTML = showing
                        ? '<svg class="icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round"><path d="M2.5 12S6 5.5 12 5.5 21.5 12 21.5 12 18 18.5 12 18.5 2.5 12 2.5 12Z"/><circle cx="12" cy="12" r="3"/></svg>'
                        : '<svg class="icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round"><path d="M10.6 10.6a3 3 0 0 0 4.2 4.2"/><path d="M17.9 17.8A10.2 10.2 0 0 1 12 18.5C6 18.5 2.5 12 2.5 12a17 17 0 0 1 4-4.9"/><path d="M9.8 5.7A9.9 9.9 0 0 1 12 5.5c6 0 9.5 6.5 9.5 6.5a17 17 0 0 1-2.2 3.1"/><path d="m2.5 2.5 19 19"/></svg>';
                });
            });
        }

        function bindStrength(scope) {
            $$('[data-strength]', scope).forEach((input) => {
                if (input.dataset.bound) return;
                input.dataset.bound = '1';

                const wrap = el('div', { class: 'strength' });
                wrap.innerHTML = '<div class="strength__bars">'
                    + '<span class="strength__bar"></span><span class="strength__bar"></span>'
                    + '<span class="strength__bar"></span><span class="strength__bar"></span></div>'
                    + '<div class="strength__text"></div>';

                (input.closest('.field') || input.parentNode).appendChild(wrap);

                input.addEventListener('input', () => {
                    const value = input.value;
                    let score = 0;

                    if (value.length >= 10) score++;
                    if (/[A-Z]/.test(value) && /[a-z]/.test(value)) score++;
                    if (/\d/.test(value)) score++;
                    if (/[^A-Za-z0-9]/.test(value) || value.length >= 16) score++;

                    const levels = ['', 'is-weak', 'is-fair', 'is-good', 'is-strong'];
                    const labels = ['', 'Too weak', 'Getting there', 'Good', 'Strong'];

                    wrap.className = 'strength ' + (value ? levels[score] : '');
                    wrap.querySelector('.strength__text').textContent = value
                        ? labels[score] + (score < 2 ? ' — use at least 10 characters with a capital and a number.' : '')
                        : '';
                });
            });
        }

        /** Warn before leaving a form with unsaved changes. */
        function bindDirtyGuard(scope) {
            $$('form[data-guard]', scope).forEach((form) => {
                if (form.dataset.boundGuard) return;
                form.dataset.boundGuard = '1';

                let dirty = false;

                form.addEventListener('input', () => { dirty = true; });
                form.addEventListener('submit', () => { dirty = false; });

                window.addEventListener('beforeunload', (event) => {
                    if (!dirty) return;
                    event.preventDefault();
                    event.returnValue = '';
                });
            });
        }

        /** Submit a form over AJAX and act on the JSON envelope. */
        function bindAjaxForms(scope) {
            $$('form[data-ajax]', scope).forEach((form) => {
                if (form.dataset.boundAjax) return;
                form.dataset.boundAjax = '1';

                form.addEventListener('submit', async (event) => {
                    event.preventDefault();

                    const button = form.querySelector('[type="submit"]');
                    const original = button ? button.textContent : '';

                    if (button) {
                        button.classList.add('is-loading');
                        button.disabled = true;
                    }

                    clearErrors(form);

                    try {
                        const response = await fetch(form.action, {
                            method: form.method || 'POST',
                            body: new FormData(form),
                            headers: {
                                'X-Requested-With': 'XMLHttpRequest',
                                'X-CSRF-Token': App.csrf,
                                'Accept': 'application/json'
                            }
                        });

                        const payload = await response.json().catch(() => ({}));

                        if (!response.ok || payload.ok === false) {
                            if (payload.errors) showErrors(form, payload.errors);
                            Toast.error(payload.message || 'Please check the form and try again.');
                            return;
                        }

                        Toast.success(payload.message || 'Saved.');

                        if (form.dataset.ajax === 'reload' || payload.reload) {
                            window.setTimeout(() => window.location.reload(), 700);
                        } else if (payload.redirect) {
                            window.setTimeout(() => { window.location.href = payload.redirect; }, 700);
                        } else if (form.dataset.ajax === 'close') {
                            Modal.close(payload);
                            window.setTimeout(() => window.location.reload(), 500);
                        }

                        form.dispatchEvent(new CustomEvent('ajax:success', { detail: payload }));
                    } catch (error) {
                        Toast.error(error.message || 'The server could not be reached.');
                    } finally {
                        if (button) {
                            button.classList.remove('is-loading');
                            button.disabled = false;
                            button.textContent = original;
                        }
                    }
                });
            });
        }

        function clearErrors(form) {
            $$('.field__error[data-generated]', form).forEach((node) => node.remove());
            $$('.is-invalid', form).forEach((node) => node.classList.remove('is-invalid'));
        }

        function showErrors(form, errors) {
            Object.entries(errors).forEach(([field, message]) => {
                const input = form.querySelector('[name="' + field + '"]');
                if (!input) return;

                input.classList.add('is-invalid');

                const box = el('div', { class: 'field__error', 'data-generated': '1' });
                box.innerHTML = icon('alert-circle') + '<span>' + escapeHtml(message) + '</span>';
                (input.closest('.field') || input.parentNode).appendChild(box);
            });

            const first = form.querySelector('.is-invalid');
            if (first) first.focus();
        }

        /** Selectable choice cards backed by hidden radio inputs. */
        function bindChoices(scope) {
            $$('.choice', scope).forEach((choice) => {
                if (choice.dataset.bound) return;
                choice.dataset.bound = '1';

                const input = choice.querySelector('input');
                if (!input) return;

                const sync = () => {
                    const name = input.name;

                    if (input.type === 'radio' && name) {
                        $$('input[name="' + name + '"]').forEach((sibling) => {
                            const card = sibling.closest('.choice');
                            if (card) card.classList.toggle('is-selected', sibling.checked);
                        });
                    } else {
                        choice.classList.toggle('is-selected', input.checked);
                    }
                };

                choice.addEventListener('click', (event) => {
                    if (event.target.tagName !== 'INPUT') {
                        input.checked = input.type === 'checkbox' ? !input.checked : true;
                        input.dispatchEvent(new Event('change', { bubbles: true }));
                    }
                });

                input.addEventListener('change', sync);
                sync();
            });
        }

        /** Copy-to-clipboard buttons. */
        function bindCopy(scope) {
            $$('[data-copy]', scope).forEach((button) => {
                if (button.dataset.bound) return;
                button.dataset.bound = '1';

                button.addEventListener('click', async () => {
                    const value = button.dataset.copy;

                    try {
                        if (navigator.clipboard) {
                            await navigator.clipboard.writeText(value);
                        } else {
                            const temp = el('textarea', { style: 'position:fixed;opacity:0' });
                            temp.value = value;
                            document.body.appendChild(temp);
                            temp.select();
                            document.execCommand('copy');
                            temp.remove();
                        }

                        button.classList.add('is-copied');
                        const label = button.querySelector('span');
                        const previous = label ? label.textContent : null;
                        if (label) label.textContent = 'Copied';

                        Toast.success((button.dataset.copyLabel || 'Copied') + ' to the clipboard.');

                        window.setTimeout(() => {
                            button.classList.remove('is-copied');
                            if (label && previous) label.textContent = previous;
                        }, 2200);
                    } catch (error) {
                        Toast.error('Your browser would not allow copying. Please select the text manually.');
                    }
                });
            });
        }

        /** Auto-submitting filter controls. */
        function bindAutoSubmit(scope) {
            $$('[data-autosubmit]', scope).forEach((control) => {
                if (control.dataset.bound) return;
                control.dataset.bound = '1';

                const form = control.closest('form');
                if (!form) return;

                if (control.tagName === 'INPUT' && (control.type === 'text' || control.type === 'search')) {
                    let timer = null;

                    control.addEventListener('input', () => {
                        window.clearTimeout(timer);
                        timer = window.setTimeout(() => form.submit(), 480);
                    });
                } else {
                    control.addEventListener('change', () => form.submit());
                }
            });
        }

        /** File pickers with a visible list of chosen files. */
        function bindFileDrop(scope) {
            $$('[data-filedrop]', scope).forEach((drop) => {
                if (drop.dataset.bound) return;
                drop.dataset.bound = '1';

                const input = drop.querySelector('input[type="file"]');
                const list = drop.parentNode.querySelector('[data-filelist]');
                if (!input) return;

                const render = () => {
                    if (!list) return;
                    list.innerHTML = '';

                    Array.from(input.files || []).forEach((file) => {
                        const size = file.size < 1024 * 1024
                            ? Math.round(file.size / 1024) + ' KB'
                            : (file.size / 1048576).toFixed(1) + ' MB';

                        const item = el('div', { class: 'file-item' });
                        item.innerHTML = icon('file-text')
                            + '<span class="file-item__name">' + escapeHtml(file.name) + '</span>'
                            + '<span class="file-item__size">' + size + '</span>';
                        list.appendChild(item);
                    });
                };

                input.addEventListener('change', render);

                ['dragenter', 'dragover'].forEach((type) => {
                    drop.addEventListener(type, (event) => {
                        event.preventDefault();
                        drop.classList.add('is-dragover');
                    });
                });

                ['dragleave', 'drop'].forEach((type) => {
                    drop.addEventListener(type, (event) => {
                        event.preventDefault();
                        drop.classList.remove('is-dragover');
                    });
                });

                drop.addEventListener('drop', (event) => {
                    if (event.dataTransfer && event.dataTransfer.files.length) {
                        input.files = event.dataTransfer.files;
                        render();
                    }
                });
            });
        }

        function bind(scope) {
            bindSubmitState(scope);
            bindCounters(scope);
            bindPasswordToggles(scope);
            bindStrength(scope);
            bindDirtyGuard(scope);
            bindAjaxForms(scope);
            bindChoices(scope);
            bindCopy(scope);
            bindAutoSubmit(scope);
            bindFileDrop(scope);
        }

        return { bind, showErrors, clearErrors };
    })();

    /* ======================================================================
       Actions — data-action buttons that hit the API
       ====================================================================== */

    const Actions = (function () {
        /** Descriptors for each workflow action the UI can trigger. */
        const CONFIG = {
            approve: {
                title: 'Approve this appointment?',
                message: 'The visitor will be sent a confirmation with the date, time, venue and a QR code for reception.',
                confirmLabel: 'Approve appointment',
                tone: 'ok',
                iconName: 'check-circle'
            },
            decline: {
                title: 'Decline this request?',
                message: 'The requester will be told the office cannot grant the appointment, along with the reason you give.',
                confirmLabel: 'Decline request',
                tone: 'danger',
                requireReason: true,
                reasonLabel: 'Reason for declining',
                reasonHint: 'This wording is included in the email to the requester, so please keep it courteous.'
            },
            cancel: {
                title: 'Cancel this appointment?',
                message: 'The time will be freed for someone else and the visitor will be notified.',
                confirmLabel: 'Cancel appointment',
                tone: 'danger',
                requireReason: true,
                reasonLabel: 'Reason for cancelling',
                reasonHint: 'Included in the notice sent to the visitor.'
            },
            'request-info': {
                title: 'Ask for more information?',
                message: 'The requester will be emailed and the request will wait until they reply.',
                confirmLabel: 'Send the query',
                tone: 'info',
                requireReason: true,
                reasonLabel: 'What do you need to know?',
                reasonHint: 'This wording is sent to the requester, so please be specific.'
            },
            complete: {
                title: 'Mark as completed?',
                message: 'This records that the meeting took place. You can add the outcome and notes afterwards.',
                confirmLabel: 'Mark completed',
                tone: 'ok',
                iconName: 'check-circle'
            },
            'no-show': {
                title: 'Record a no-show?',
                message: 'This records that the visitor did not attend. It appears in the no-show report.',
                confirmLabel: 'Record no-show',
                tone: 'warn',
                requireReason: true,
                reasonLabel: 'Note (optional)',
                reasonRequired: false,
                reasonHint: 'For example: telephoned twice, no answer.'
            },
            'check-in': {
                title: 'Check this visitor in?',
                message: 'The arrival time is recorded and the Vice-Chancellor is told the visitor is waiting.',
                confirmLabel: 'Check in',
                tone: 'info',
                iconName: 'user'
            },
            'check-out': {
                title: 'Check this visitor out?',
                message: 'This records the departure time.',
                confirmLabel: 'Check out',
                tone: 'info',
                iconName: 'user'
            },
            'send-reminder': {
                title: 'Send a reminder now?',
                message: 'The visitor will receive the reminder email immediately, in addition to any scheduled ones.',
                confirmLabel: 'Send reminder',
                tone: 'info'
            },
            delete: {
                title: 'Delete this record?',
                message: 'This cannot be undone. The activity log will keep a record of the deletion.',
                confirmLabel: 'Delete permanently',
                tone: 'danger'
            }
        };

        function init() {
            document.addEventListener('click', async (event) => {
                const button = event.target.closest('[data-action]');
                if (!button) return;

                event.preventDefault();

                const action = button.dataset.action;
                const endpoint = button.dataset.endpoint;

                if (!endpoint) return;

                const settings = Object.assign({}, CONFIG[action] || {
                    title: 'Confirm this action?',
                    confirmLabel: 'Continue',
                    tone: 'info'
                });

                // Per-button overrides declared in the markup.
                if (button.dataset.confirmTitle) settings.title = button.dataset.confirmTitle;
                if (button.dataset.confirmMessage) settings.message = button.dataset.confirmMessage;
                if (button.dataset.confirmLabel) settings.confirmLabel = button.dataset.confirmLabel;

                let body = {};

                if (button.dataset.skipConfirm !== '1') {
                    const result = await Modal.confirm(settings);
                    if (!result) return;
                    if (typeof result === 'object' && result.reason !== undefined) body.reason = result.reason;
                }

                if (button.dataset.payload) {
                    try {
                        body = Object.assign(body, JSON.parse(button.dataset.payload));
                    } catch (error) { /* ignore malformed payload */ }
                }

                button.classList.add('is-loading');
                button.disabled = true;

                try {
                    const payload = await request(endpoint, { method: 'POST', json: body });

                    Toast.success(payload.message || 'Done.');

                    if (button.dataset.after === 'reload' || !button.dataset.after) {
                        window.setTimeout(() => window.location.reload(), 750);
                    } else if (button.dataset.after === 'redirect' && payload.redirect) {
                        window.setTimeout(() => { window.location.href = payload.redirect; }, 750);
                    } else if (button.dataset.after === 'remove') {
                        const row = button.closest('tr, .card, li');
                        if (row) {
                            row.style.transition = 'opacity .2s, transform .2s';
                            row.style.opacity = '0';
                            row.style.transform = 'translateX(-8px)';
                            window.setTimeout(() => row.remove(), 220);
                        }
                        button.classList.remove('is-loading');
                        button.disabled = false;
                    }
                } catch (error) {
                    Toast.error(error.message);
                    button.classList.remove('is-loading');
                    button.disabled = false;
                }
            });

            // Buttons that open a server-rendered modal.
            document.addEventListener('click', (event) => {
                const trigger = event.target.closest('[data-modal-load]');
                if (!trigger) return;

                event.preventDefault();
                Modal.load(trigger.dataset.modalLoad, { size: trigger.dataset.modalSize || null });
            });
        }

        return { init };
    })();

    /* ======================================================================
       Tables
       ====================================================================== */

    const Tables = (function () {
        /** Copy each header's text onto its cells, for the mobile card layout. */
        function labelCells(scope) {
            $$('table.table--responsive', scope).forEach((table) => {
                if (table.dataset.labelled) return;
                table.dataset.labelled = '1';

                const headers = $$('thead th', table).map((th) => (th.dataset.label || th.textContent || '').trim());

                $$('tbody tr', table).forEach((row) => {
                    $$('td', row).forEach((cell, index) => {
                        if (!cell.hasAttribute('data-label')) {
                            cell.setAttribute('data-label', headers[index] || '');
                        }
                    });
                });
            });
        }

        /** Select-all checkbox plus a contextual action bar. */
        function bindSelection(scope) {
            $$('[data-select-all]', scope).forEach((master) => {
                if (master.dataset.bound) return;
                master.dataset.bound = '1';

                const table = master.closest('table');
                if (!table) return;

                const boxes = () => $$('tbody [data-row-select]', table);
                const bar = document.querySelector('[data-selection-bar]');

                const sync = () => {
                    const checked = boxes().filter((box) => box.checked);

                    boxes().forEach((box) => {
                        const row = box.closest('tr');
                        if (row) row.classList.toggle('is-selected', box.checked);
                    });

                    if (bar) {
                        bar.classList.toggle('hidden', checked.length === 0);
                        const count = bar.querySelector('[data-selection-count]');
                        if (count) count.textContent = String(checked.length);
                        const field = bar.querySelector('[data-selection-ids]');
                        if (field) field.value = checked.map((box) => box.value).join(',');
                    }

                    master.indeterminate = checked.length > 0 && checked.length < boxes().length;
                    master.checked = boxes().length > 0 && checked.length === boxes().length;
                };

                master.addEventListener('change', () => {
                    boxes().forEach((box) => { box.checked = master.checked; });
                    sync();
                });

                boxes().forEach((box) => box.addEventListener('change', sync));
                sync();
            });
        }

        /** Whole-row navigation without breaking the buttons inside it. */
        function bindRowLinks(scope) {
            $$('tr[data-href]', scope).forEach((row) => {
                if (row.dataset.bound) return;
                row.dataset.bound = '1';
                row.style.cursor = 'pointer';

                row.addEventListener('click', (event) => {
                    if (event.target.closest('a, button, input, label, select, .row-actions')) return;
                    window.location.href = row.dataset.href;
                });
            });
        }

        function bind(scope) {
            labelCells(scope);
            bindSelection(scope);
            bindRowLinks(scope);
        }

        return { bind };
    })();

    /* ======================================================================
       Search
       ====================================================================== */

    const Search = (function () {
        function init() {
            const input = $('[data-global-search]');
            if (!input) return;

            const box = input.closest('.global-search');
            let panel = null;
            let timer = null;
            let highlighted = -1;

            const close = () => {
                if (panel) { panel.remove(); panel = null; }
                highlighted = -1;
            };

            const run = async (term) => {
                if (term.length < 2) { close(); return; }

                try {
                    const payload = await request('/api/search?q=' + encodeURIComponent(term));
                    render(payload.groups || []);
                } catch (error) {
                    close();
                }
            };

            const render = (groups) => {
                close();

                panel = el('div', { class: 'search-results' });

                if (!groups.length) {
                    panel.innerHTML = '<div class="empty empty--tight"><div class="empty__title">Nothing found</div>'
                        + '<p class="empty__text">Try an appointment reference, a name, an organisation or a phone number.</p></div>';
                } else {
                    groups.forEach((group) => {
                        panel.appendChild(el('div', { class: 'search-results__group', text: group.label }));

                        group.items.forEach((item) => {
                            const link = el('a', { class: 'search-result', href: url(item.href) });
                            link.innerHTML = icon(item.icon || 'file-text')
                                + '<span class="flex-1"><span class="search-result__title">' + escapeHtml(item.title) + '</span>'
                                + '<span class="search-result__meta">' + escapeHtml(item.meta || '') + '</span></span>';
                            panel.appendChild(link);
                        });
                    });
                }

                box.appendChild(panel);
            };

            input.addEventListener('input', () => {
                window.clearTimeout(timer);
                timer = window.setTimeout(() => run(input.value.trim()), 260);
            });

            input.addEventListener('keydown', (event) => {
                if (!panel) return;

                const results = $$('.search-result', panel);

                if (event.key === 'ArrowDown' || event.key === 'ArrowUp') {
                    event.preventDefault();
                    highlighted += event.key === 'ArrowDown' ? 1 : -1;
                    highlighted = Math.max(0, Math.min(results.length - 1, highlighted));

                    results.forEach((node, index) => node.classList.toggle('is-highlighted', index === highlighted));
                    if (results[highlighted]) results[highlighted].scrollIntoView({ block: 'nearest' });
                } else if (event.key === 'Enter' && results[highlighted]) {
                    event.preventDefault();
                    window.location.href = results[highlighted].href;
                } else if (event.key === 'Escape') {
                    close();
                    input.blur();
                }
            });

            document.addEventListener('click', (event) => {
                if (!event.target.closest('.global-search')) close();
            });

            // "/" focuses search, as in most professional tools.
            document.addEventListener('keydown', (event) => {
                const typing = /^(INPUT|TEXTAREA|SELECT)$/.test(document.activeElement.tagName);

                if (event.key === '/' && !typing) {
                    event.preventDefault();
                    input.focus();
                }
            });
        }

        return { init };
    })();

    /* ======================================================================
       Calendar
       ====================================================================== */

    const Calendar = (function () {
        const MONTHS = ['January', 'February', 'March', 'April', 'May', 'June',
            'July', 'August', 'September', 'October', 'November', 'December'];
        const DOWS = ['Sun', 'Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat'];

        const SCHEDULED = ['confirmed', 'rescheduled', 'checked_in'];

        const STATUS_LABELS = {
            pending: 'Pending', confirmed: 'Confirmed', rescheduled: 'Rescheduled',
            checked_in: 'Checked in', completed: 'Completed', cancelled: 'Cancelled',
            declined: 'Declined', no_show: 'No show', blocked: 'Blocked time'
        };

        function iso(date) {
            const month = String(date.getMonth() + 1).padStart(2, '0');
            const day = String(date.getDate()).padStart(2, '0');
            return date.getFullYear() + '-' + month + '-' + day;
        }

        function parse(value) {
            const parts = String(value).split('-').map(Number);
            return new Date(parts[0], parts[1] - 1, parts[2]);
        }

        function formatTime(time, twelveHour) {
            const parts = String(time).split(':');
            let hour = parseInt(parts[0], 10);
            const minute = parts[1] || '00';

            if (!twelveHour) return String(hour).padStart(2, '0') + ':' + minute;

            const suffix = hour >= 12 ? 'PM' : 'AM';
            hour = hour % 12 || 12;

            return hour + ':' + minute + ' ' + suffix;
        }

        /* --------------------------------------------------------------
           Colour

           Every appointment carries the colour of its category, so the shape
           of a week can be read before a single word of it. The colour is
           mixed here rather than in the stylesheet: `color-mix` is too new for
           some of the handsets the office uses, and a chip with no background
           is worse than no colour at all.
           -------------------------------------------------------------- */

        function channels(hex) {
            const clean = String(hex || '').replace('#', '').trim();
            const full = clean.length === 3 ? clean.split('').map((c) => c + c).join('') : clean;
            const value = parseInt(full, 16);

            if (full.length !== 6 || isNaN(value)) return [21, 87, 176];

            return [(value >> 16) & 255, (value >> 8) & 255, value & 255];
        }

        function tint(hex, alpha) {
            const c = channels(hex);
            return 'rgba(' + c[0] + ',' + c[1] + ',' + c[2] + ',' + alpha + ')';
        }

        function darken(hex, amount) {
            return 'rgb(' + channels(hex).map((v) => Math.round(v * (1 - amount))).join(',') + ')';
        }

        /** Paint one node with its category colour, as custom properties. */
        function paint(node, colour) {
            if (!colour) return node;

            node.style.setProperty('--cal-colour', colour);
            node.style.setProperty('--cal-wash', tint(colour, .12));
            node.style.setProperty('--cal-wash-hover', tint(colour, .22));
            node.style.setProperty('--cal-edge', tint(colour, .32));
            node.style.setProperty('--cal-ink', darken(colour, .45));

            return node;
        }

        function init() {
            const mount = $('[data-calendar]');
            if (!mount) return;

            const state = {
                view: mount.dataset.view || 'month',
                cursor: mount.dataset.date ? parse(mount.dataset.date) : new Date(),
                twelveHour: mount.dataset.twelveHour !== '0',
                canManage: mount.dataset.canManage === '1',
                events: [],
                days: {},
                loading: false,
                hidden: new Set(),
                status: 'all'
            };

            const toolbar = $('[data-calendar-toolbar]', mount.parentNode) || null;
            const filterBar = $('[data-calendar-filters]', mount.parentNode) || null;
            const body = $('[data-calendar-body]', mount) || mount;

            let nowTimer = null;

            async function load() {
                state.loading = true;
                body.classList.add('is-busy');

                const range = rangeFor(state);

                try {
                    const payload = await request('/api/calendar?from=' + range.from + '&to=' + range.to + '&view=' + state.view);
                    state.events = payload.events || [];
                    state.days = payload.days || {};
                } catch (error) {
                    Toast.error(error.message || 'The calendar could not be loaded.');
                    state.events = [];
                } finally {
                    state.loading = false;
                    body.classList.remove('is-busy');
                    draw();
                }
            }

            function rangeFor() {
                const cursor = state.cursor;

                if (state.view === 'day') {
                    return { from: iso(cursor), to: iso(cursor) };
                }

                if (state.view === 'week') {
                    const start = new Date(cursor);
                    start.setDate(start.getDate() - start.getDay());
                    const end = new Date(start);
                    end.setDate(end.getDate() + 6);
                    return { from: iso(start), to: iso(end) };
                }

                if (state.view === 'agenda') {
                    const end = new Date(cursor);
                    end.setDate(end.getDate() + 30);
                    return { from: iso(cursor), to: iso(end) };
                }

                // month: pad to whole weeks
                const first = new Date(cursor.getFullYear(), cursor.getMonth(), 1);
                const last = new Date(cursor.getFullYear(), cursor.getMonth() + 1, 0);
                const start = new Date(first);
                start.setDate(start.getDate() - start.getDay());
                const end = new Date(last);
                end.setDate(end.getDate() + (6 - end.getDay()));

                return { from: iso(start), to: iso(end) };
            }

            function periodLabel() {
                const cursor = state.cursor;

                if (state.view === 'day') {
                    return DOWS[cursor.getDay()] + ', ' + cursor.getDate() + ' ' + MONTHS[cursor.getMonth()] + ' ' + cursor.getFullYear();
                }

                if (state.view === 'week') {
                    const start = new Date(cursor);
                    start.setDate(start.getDate() - start.getDay());
                    const end = new Date(start);
                    end.setDate(end.getDate() + 6);

                    const sameMonth = start.getMonth() === end.getMonth();

                    return start.getDate() + (sameMonth ? '' : ' ' + MONTHS[start.getMonth()].slice(0, 3))
                        + ' – ' + end.getDate() + ' ' + MONTHS[end.getMonth()] + ' ' + end.getFullYear();
                }

                if (state.view === 'agenda') return 'Next 30 days';

                return MONTHS[cursor.getMonth()] + ' ' + cursor.getFullYear();
            }

            /* ---------------------------------------------------- filtering */

            function filterKey(event) {
                if (event.kind === 'block') return 'kind:block';
                if (event.is_private) return 'private';
                return 'cat:' + (event.category_id || 0);
            }

            function matches(event) {
                if (state.hidden.has(filterKey(event))) return false;
                if (event.kind === 'block') return true;

                if (state.status === 'all') return true;
                if (state.status === 'scheduled') return SCHEDULED.indexOf(event.status) !== -1;

                return event.status === state.status;
            }

            function visibleEvents() {
                return state.events.filter(matches);
            }

            function eventsOn(dateIso) {
                return visibleEvents()
                    .filter((event) => event.date === dateIso)
                    .sort((a, b) => (b.all_day ? 1 : 0) - (a.all_day ? 1 : 0)
                        || String(a.start).localeCompare(String(b.start)));
            }

            /** The counts beside each filter chip, so a quiet category is obvious. */
            function refreshFilterCounts() {
                if (!filterBar) return;

                const counts = {};
                state.events.forEach((event) => {
                    const key = filterKey(event);
                    counts[key] = (counts[key] || 0) + 1;
                });

                $$('[data-filter]', filterBar).forEach((chip) => {
                    const slot = $('[data-filter-count]', chip);
                    if (slot) slot.textContent = String(counts[chip.dataset.filter] || 0);
                    chip.classList.toggle('is-empty', !counts[chip.dataset.filter]);
                });
            }

            /* ------------------------------------------------------- chips */

            function statusDot(event) {
                return '<span class="cal-event__dot" aria-hidden="true"></span>';
            }

            function eventChip(event) {
                const classes = ['cal-event', 'cal-event--' + (event.kind === 'block' ? 'block' : event.status)];
                if (event.is_private) classes.push('cal-event--private');
                if (event.kind !== 'block') classes.push('cal-event--tinted');

                const when = event.all_day ? 'All day' : formatTime(event.start, state.twelveHour);

                const node = el(event.kind === 'block' ? 'div' : 'a', {
                    class: classes.join(' '),
                    href: event.kind === 'block' ? null : url('/appointments/' + event.id),
                    title: when + ' — ' + event.title
                        + (event.category ? ' · ' + event.category : '')
                        + (event.location ? ' · ' + event.location : '')
                        + ' · ' + (STATUS_LABELS[event.status] || event.status),
                    draggable: state.canManage && event.kind !== 'block' && event.movable ? 'true' : 'false',
                    'data-event-id': event.id,
                    'data-event-kind': event.kind
                });

                // A month cell is barely eighty pixels wide. The name is worth
                // more of that than the time is, and the time is on the chip's
                // tooltip and in every other view, so it is left off here.
                node.innerHTML = statusDot(event)
                    + '<span class="cal-event__title">' + escapeHtml(event.title) + '</span>'
                    + (event.is_private ? '<span class="cal-event__lock" aria-hidden="true">' + icon('lock') + '</span>' : '');

                paint(node, event.colour);
                makeDraggable(node, event);

                return node;
            }

            function makeDraggable(node, event) {
                if (node.getAttribute('draggable') !== 'true') return;

                node.addEventListener('dragstart', (dragEvent) => {
                    dragEvent.dataTransfer.setData('text/plain', JSON.stringify({
                        id: event.id, date: event.date, start: event.start, title: event.title
                    }));
                    dragEvent.dataTransfer.effectAllowed = 'move';
                    node.classList.add('is-dragging');
                });

                node.addEventListener('dragend', () => node.classList.remove('is-dragging'));
            }

            function goToDay(dateIso) {
                state.view = 'day';
                state.cursor = parse(dateIso);
                load();
            }

            /* ------------------------------------------------------- month */

            function drawMonth() {
                const cursor = state.cursor;
                const range = rangeFor();
                const start = parse(range.from);
                const end = parse(range.to);
                const today = iso(new Date());

                const wrap = el('div', { class: 'cal-month' });
                const dows = el('div', { class: 'cal-month__dows' });

                DOWS.forEach((dow, index) => dows.appendChild(el('div', {
                    class: 'cal-month__dow' + (index === 0 || index === 6 ? ' is-weekend' : ''),
                    html: '<span class="cal-month__dow-long">' + dow + '</span>'
                        + '<span class="cal-month__dow-short">' + dow.charAt(0) + '</span>'
                })));

                wrap.appendChild(dows);

                const grid = el('div', { class: 'cal-month__grid' });
                const walker = new Date(start);

                while (walker <= end) {
                    const dateIso = iso(walker);
                    const info = state.days[dateIso] || {};
                    const outside = walker.getMonth() !== cursor.getMonth();
                    const weekend = walker.getDay() === 0 || walker.getDay() === 6;

                    const classes = ['cal-day'];
                    if (outside) classes.push('is-outside');
                    if (weekend) classes.push('is-weekend');
                    if (dateIso === today) classes.push('is-today');
                    if (info.state === 'closed') classes.push('is-nonworking');
                    if (info.state === 'holiday') classes.push('is-holiday');
                    if (info.state === 'blocked') classes.push('is-blocked');

                    const cell = el('div', { class: classes.join(' '), 'data-date': dateIso });

                    const head = el('div', { class: 'cal-day__head' });

                    const num = el('button', {
                        type: 'button',
                        class: 'cal-day__num',
                        text: String(walker.getDate()),
                        title: 'Open this day'
                    });
                    num.addEventListener('click', (event) => {
                        event.stopPropagation();
                        goToDay(dateIso);
                    });
                    head.appendChild(num);

                    if (info.state === 'holiday') {
                        head.appendChild(el('span', { class: 'cal-day__tag', text: 'Holiday' }));
                    } else if (state.canManage) {
                        const add = el('button', {
                            type: 'button', class: 'cal-day__add', 'aria-label': 'New appointment on ' + dateIso
                        });
                        add.innerHTML = '<svg class="icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round"><path d="M12 5.5v13M5.5 12h13"/></svg>';
                        add.addEventListener('click', (event) => {
                            event.stopPropagation();
                            Modal.load('/appointments/create?date=' + dateIso, { size: 'lg' });
                        });
                        head.appendChild(add);
                    }

                    cell.appendChild(head);

                    const dayEvents = eventsOn(dateIso);
                    const limit = 3;

                    const list = el('div', { class: 'cal-day__events' });
                    dayEvents.slice(0, limit).forEach((event) => list.appendChild(eventChip(event)));
                    cell.appendChild(list);

                    if (dayEvents.length > limit) {
                        const more = el('button', {
                            type: 'button',
                            class: 'cal-day__more',
                            html: '+' + (dayEvents.length - limit)
                                + '<span class="cal-day__more-word"> more</span>'
                        });
                        more.addEventListener('click', (event) => {
                            event.stopPropagation();
                            goToDay(dateIso);
                        });
                        cell.appendChild(more);
                    }

                    // On a handset the chips collapse to coloured dots, and there
                    // is no room for anything but the count, so the whole cell
                    // becomes the way through to the day.
                    if (dayEvents.length) {
                        cell.classList.add('has-events');
                        cell.setAttribute('data-count', String(dayEvents.length));
                        cell.addEventListener('click', () => {
                            if (window.matchMedia('(max-width: 700px)').matches) goToDay(dateIso);
                        });
                    }

                    if (state.canManage) attachDrop(cell, dateIso, null);

                    grid.appendChild(cell);
                    walker.setDate(walker.getDate() + 1);
                }

                wrap.appendChild(grid);
                return wrap;
            }

            /* --------------------------------------------- week and day */

            /**
             * The working window, widened to take in anything that falls
             * outside it. A 6am flight or an 8pm dinner used to be drawn off
             * the top or bottom of the grid where nobody could see it.
             */
            function hourWindow(dates) {
                let first = 7;
                let last = 19;

                visibleEvents().forEach((event) => {
                    if (event.all_day || dates.indexOf(event.date) === -1) return;

                    const startHour = parseInt(String(event.start).split(':')[0], 10);
                    const endHour = parseInt(String(event.end || event.start).split(':')[0], 10);

                    if (!isNaN(startHour)) first = Math.min(first, startHour);
                    if (!isNaN(endHour)) last = Math.max(last, endHour);
                });

                return { first: Math.max(0, first), last: Math.min(23, Math.max(last, first + 1)) };
            }

            function drawTimeGrid(dayCount) {
                const start = new Date(state.cursor);

                if (dayCount === 7) start.setDate(start.getDate() - start.getDay());

                const today = iso(new Date());
                const dates = [];

                for (let i = 0; i < dayCount; i++) {
                    const date = new Date(start);
                    date.setDate(date.getDate() + i);
                    dates.push(iso(date));
                }

                const window_ = hourWindow(dates);
                const scroller = el('div', { class: 'cal-time-wrap' });
                const grid = el('div', { class: 'cal-time' });
                grid.style.setProperty('--cal-cols', String(dayCount));

                grid.appendChild(el('div', { class: 'cal-time__corner' }));

                dates.forEach((dateIso) => {
                    const date = parse(dateIso);
                    const info = state.days[dateIso] || {};
                    const count = eventsOn(dateIso).filter((event) => event.kind !== 'block').length;
                    const weekend = date.getDay() === 0 || date.getDay() === 6;

                    const classes = ['cal-time__dayhead'];
                    if (dateIso === today) classes.push('is-today');
                    if (weekend) classes.push('is-weekend');
                    if (info.state === 'holiday') classes.push('is-holiday');

                    const head = el('div', { class: classes.join(' '), 'data-date': dateIso });
                    head.innerHTML = '<span class="dow">' + DOWS[date.getDay()] + '</span>'
                        + '<span class="num">' + date.getDate() + '</span>'
                        + (count ? '<span class="cal-time__count">' + count + '</span>'
                            : '<span class="cal-time__count is-empty">–</span>');

                    head.addEventListener('click', () => { if (dayCount === 7) goToDay(dateIso); });
                    grid.appendChild(head);
                });

                // All-day bar: blocked periods and anything without a time.
                const allDay = {};
                let anyAllDay = false;

                dates.forEach((dateIso) => {
                    allDay[dateIso] = eventsOn(dateIso).filter((event) => event.all_day);
                    if (allDay[dateIso].length) anyAllDay = true;
                });

                if (anyAllDay) {
                    grid.appendChild(el('div', { class: 'cal-time__allday-label', text: 'All day' }));

                    dates.forEach((dateIso) => {
                        const cell = el('div', { class: 'cal-time__allday' });
                        allDay[dateIso].forEach((event) => cell.appendChild(eventChip(event)));
                        grid.appendChild(cell);
                    });
                }

                const cellsByKey = {};

                for (let hour = window_.first; hour <= window_.last; hour++) {
                    grid.appendChild(el('div', {
                        class: 'cal-time__hour',
                        text: formatTime(String(hour).padStart(2, '0') + ':00', state.twelveHour)
                    }));

                    dates.forEach((dateIso) => {
                        const info = state.days[dateIso] || {};
                        const date = parse(dateIso);
                        const classes = ['cal-time__cell'];

                        if (info.state === 'closed' || info.state === 'holiday') classes.push('is-nonworking');
                        if (info.state === 'blocked') classes.push('is-blocked');
                        if (date.getDay() === 0 || date.getDay() === 6) classes.push('is-weekend');

                        const cell = el('div', {
                            class: classes.join(' '),
                            'data-date': dateIso,
                            'data-hour': String(hour)
                        });

                        cellsByKey[dateIso + '|' + hour] = cell;

                        if (state.canManage) {
                            attachDrop(cell, dateIso, String(hour).padStart(2, '0') + ':00');

                            cell.addEventListener('dblclick', () => {
                                Modal.load('/appointments/create?date=' + dateIso + '&time='
                                    + String(hour).padStart(2, '0') + ':00', { size: 'lg' });
                            });
                        }

                        // Position the events that begin in this hour. Where two
                        // meetings overlap they share the width rather than one
                        // hiding the other.
                        const starting = eventsOn(dateIso).filter((event) => !event.all_day
                            && parseInt(String(event.start).split(':')[0], 10) === hour);

                        starting.forEach((event, index) => {
                            const parts = String(event.start).split(':').map(Number);
                            const top = (parts[1] / 60) * 52;
                            const height = Math.max(22, ((event.duration || 30) / 60) * 52 - 2);
                            const width = 100 / starting.length;

                            const node = el(event.kind === 'block' ? 'div' : 'a', {
                                class: 'cal-slot-event cal-event--' + (event.kind === 'block' ? 'block' : event.status)
                                    + (event.is_private ? ' cal-event--private' : '')
                                    + (event.kind === 'block' ? '' : ' cal-event--tinted'),
                                href: event.kind === 'block' ? null : url('/appointments/' + event.id),
                                style: 'top:' + top + 'px;height:' + height + 'px;'
                                    + 'left:calc(' + (width * index) + '% + 2px);width:calc(' + width + '% - 4px)',
                                draggable: state.canManage && event.kind !== 'block' && event.movable ? 'true' : 'false',
                                title: formatTime(event.start, state.twelveHour) + ' — ' + event.title
                                    + (event.category ? ' · ' + event.category : '')
                                    + (event.location ? ' · ' + event.location : '')
                            });

                            node.innerHTML = '<strong>' + escapeHtml(formatTime(event.start, state.twelveHour)) + '</strong>'
                                + '<span>' + escapeHtml(event.title) + '</span>'
                                + (event.location ? '<em>' + escapeHtml(event.location) + '</em>' : '');

                            paint(node, event.colour);
                            makeDraggable(node, event);

                            cell.appendChild(node);
                        });

                        grid.appendChild(cell);
                    });
                }

                scroller.appendChild(grid);

                // The line showing where we are in the day.
                const placeNow = () => {
                    $$('.cal-now', grid).forEach((node) => node.parentNode.removeChild(node));

                    const now = new Date();
                    const key = iso(now) + '|' + now.getHours();
                    const host = cellsByKey[key];

                    if (!host) return;

                    const marker = el('div', { class: 'cal-now' });
                    marker.style.top = ((now.getMinutes() / 60) * 52) + 'px';
                    marker.innerHTML = '<span class="cal-now__bead"></span>';
                    host.appendChild(marker);
                };

                placeNow();

                if (nowTimer) clearInterval(nowTimer);
                nowTimer = setInterval(placeNow, 60000);

                return scroller;
            }

            /* ------------------------------------------------------ agenda */

            function drawAgenda() {
                const wrap = el('div', { class: 'cal-agenda' });
                const today = iso(new Date());

                const byDate = {};
                visibleEvents().forEach((event) => {
                    byDate[event.date] = byDate[event.date] || [];
                    byDate[event.date].push(event);
                });

                const dates = Object.keys(byDate).sort();

                if (!dates.length) {
                    wrap.innerHTML = '<div class="empty"><div class="empty__icon">' + icon('calendar', 'icon icon-lg')
                        + '</div><div class="empty__title">Nothing in the next thirty days</div>'
                        + '<p class="empty__text">When appointments are confirmed they will appear here in date order. '
                        + 'If you have narrowed the calendar with the filters above, clear them to see everything.</p></div>';
                    return wrap;
                }

                dates.forEach((dateIso) => {
                    const date = parse(dateIso);
                    const row = el('div', { class: 'cal-agenda__day' });

                    const dateCell = el('div', { class: 'cal-agenda__date' + (dateIso === today ? ' is-today' : '') });
                    dateCell.innerHTML = '<span class="dow">' + DOWS[date.getDay()] + '</span>'
                        + '<span class="num">' + date.getDate() + '</span>'
                        + '<span class="mon">' + MONTHS[date.getMonth()].slice(0, 3) + ' ' + date.getFullYear() + '</span>'
                        + (dateIso === today ? '<span class="cal-agenda__today">Today</span>' : '');

                    const items = el('div', { class: 'cal-agenda__items' });

                    byDate[dateIso]
                        .sort((a, b) => String(a.start).localeCompare(String(b.start)))
                        .forEach((event) => items.appendChild(agendaRow(event)));

                    row.appendChild(dateCell);
                    row.appendChild(items);
                    wrap.appendChild(row);
                });

                return wrap;
            }

            function agendaRow(event) {
                const node = el(event.kind === 'block' ? 'div' : 'a', {
                    class: 'cal-row cal-event--' + (event.kind === 'block' ? 'block' : event.status)
                        + (event.is_private ? ' cal-event--private' : ''),
                    href: event.kind === 'block' ? null : url('/appointments/' + event.id)
                });

                const meta = [];
                if (event.category) meta.push(escapeHtml(event.category));
                if (event.location) meta.push(escapeHtml(event.location));
                if (event.subtitle) meta.push(escapeHtml(event.subtitle));

                node.innerHTML = '<span class="cal-row__rail" aria-hidden="true"></span>'
                    + '<span class="cal-row__when">'
                    + (event.all_day ? '<strong>All day</strong>'
                        : '<strong>' + escapeHtml(formatTime(event.start, state.twelveHour)) + '</strong>'
                          + '<span>' + escapeHtml(formatTime(event.end || event.start, state.twelveHour)) + '</span>')
                    + '</span>'
                    + '<span class="cal-row__body">'
                    + '<span class="cal-row__title">' + escapeHtml(event.title)
                    + (event.is_private ? '<span class="cal-row__lock">' + icon('lock') + '</span>' : '')
                    + '</span>'
                    + (meta.length ? '<span class="cal-row__meta">' + meta.join(' · ') + '</span>' : '')
                    + '</span>'
                    + '<span class="cal-row__status">' + escapeHtml(STATUS_LABELS[event.status] || event.status) + '</span>';

                paint(node, event.colour);

                return node;
            }

            function attachDrop(cell, dateIso, time) {
                cell.addEventListener('dragover', (event) => {
                    event.preventDefault();
                    cell.classList.add('is-dragover');
                });

                cell.addEventListener('dragleave', () => cell.classList.remove('is-dragover'));

                cell.addEventListener('drop', async (event) => {
                    event.preventDefault();
                    cell.classList.remove('is-dragover');

                    let data;

                    try {
                        data = JSON.parse(event.dataTransfer.getData('text/plain'));
                    } catch (error) {
                        return;
                    }

                    const newTime = time || data.start;

                    if (data.date === dateIso && String(data.start).slice(0, 5) === String(newTime).slice(0, 5)) return;

                    const result = await Modal.confirm({
                        title: 'Move this appointment?',
                        message: '<strong>' + escapeHtml(data.title) + '</strong> would move to <strong>'
                            + escapeHtml(dateIso) + ' at ' + escapeHtml(formatTime(newTime, state.twelveHour))
                            + '</strong>. The visitor will be notified.',
                        confirmLabel: 'Move and notify',
                        tone: 'info',
                        iconName: 'calendar',
                        requireReason: true,
                        reasonLabel: 'Reason for the change',
                        reasonHint: 'Included in the email to the visitor and recorded in the activity log.'
                    });

                    if (!result) return;

                    try {
                        const payload = await request('/api/appointments/' + data.id + '/reschedule', {
                            method: 'POST',
                            json: { appointment_date: dateIso, start_time: newTime, reason: result.reason }
                        });

                        Toast.success(payload.message || 'Appointment moved.');
                        load();
                    } catch (error) {
                        Toast.error(error.message);
                    }
                });
            }

            /** The running total under the toolbar: what this period actually holds. */
            function summarise() {
                const shown = visibleEvents().filter((event) => event.kind !== 'block');
                const hiddenCount = state.events.filter((event) => event.kind !== 'block').length - shown.length;
                const minutes = shown.reduce((total, event) => total + (event.duration || 0), 0);

                const parts = [shown.length + (shown.length === 1 ? ' appointment' : ' appointments')];

                if (minutes >= 60) parts.push(Math.round(minutes / 60 * 10) / 10 + ' hours committed');
                else if (minutes > 0) parts.push(minutes + ' minutes committed');

                if (hiddenCount > 0) parts.push(hiddenCount + ' hidden by the filters');

                return parts.join(' · ');
            }

            function draw() {
                body.innerHTML = '';

                if (toolbar) {
                    const label = $('[data-calendar-period]', toolbar);
                    if (label) label.textContent = periodLabel();

                    $$('[data-calendar-view]', toolbar).forEach((button) => {
                        button.classList.toggle('is-active', button.dataset.calendarView === state.view);
                    });
                }

                const summary = $('[data-calendar-summary]', mount.parentNode);
                if (summary) summary.textContent = summarise();

                refreshFilterCounts();

                if (state.view === 'month') body.appendChild(drawMonth());
                else if (state.view === 'week') body.appendChild(drawTimeGrid(7));
                else if (state.view === 'day') body.appendChild(drawTimeGrid(1));
                else body.appendChild(drawAgenda());

                // Open the grid where the day actually is: on the now-line when
                // today is in view, otherwise at the first hour that holds
                // anything. Landing halfway down a row reads as a broken grid.
                const scroller = $('.cal-time-wrap', body);
                if (scroller) {
                    const now = $('.cal-now', scroller);

                    if (now) {
                        // Measured from the rectangles rather than offsetTop:
                        // the cell is positioned, so its offsetParent is not
                        // the scroller and offsetTop lands somewhere else
                        // entirely. Snapped to whole rows, or the grid opens
                        // halfway through one and reads as broken.
                        const cell = now.parentNode;
                        const delta = cell.getBoundingClientRect().top - scroller.getBoundingClientRect().top;
                        const rows = Math.round((scroller.clientHeight / 2) / 52) * 52;

                        // The day heads are sticky, so a row parked at the top
                        // of the scroller sits underneath them: clear their
                        // height as well.
                        const head = $(".cal-time__dayhead", scroller);
                        const headH = head ? head.offsetHeight : 0;

                        scroller.scrollTop = Math.max(0, scroller.scrollTop + delta - rows - headH);
                    } else {
                        scroller.scrollTop = 0;
                    }
                }
            }

            if (toolbar) {
                $$('[data-calendar-view]', toolbar).forEach((button) => {
                    button.addEventListener('click', () => {
                        state.view = button.dataset.calendarView;
                        load();
                    });
                });

                const shift = (direction) => {
                    const cursor = state.cursor;

                    if (state.view === 'month') cursor.setMonth(cursor.getMonth() + direction);
                    else if (state.view === 'week') cursor.setDate(cursor.getDate() + 7 * direction);
                    else cursor.setDate(cursor.getDate() + direction);

                    load();
                };

                const prev = $('[data-calendar-prev]', toolbar);
                const next = $('[data-calendar-next]', toolbar);
                const todayButton = $('[data-calendar-today]', toolbar);

                if (prev) prev.addEventListener('click', () => shift(-1));
                if (next) next.addEventListener('click', () => shift(1));
                if (todayButton) todayButton.addEventListener('click', () => { state.cursor = new Date(); load(); });
            }

            if (filterBar) {
                $$('[data-filter]', filterBar).forEach((chip) => {
                    chip.addEventListener('click', () => {
                        const key = chip.dataset.filter;

                        if (state.hidden.has(key)) state.hidden.delete(key);
                        else state.hidden.add(key);

                        chip.classList.toggle('is-off', state.hidden.has(key));
                        chip.setAttribute('aria-pressed', state.hidden.has(key) ? 'false' : 'true');
                        draw();
                    });
                });

                const statusPicker = $('[data-calendar-status]', filterBar);
                if (statusPicker) {
                    statusPicker.addEventListener('change', () => {
                        state.status = statusPicker.value;
                        draw();
                    });
                }

                const reset = $('[data-filter-reset]', filterBar);
                if (reset) {
                    reset.addEventListener('click', () => {
                        state.hidden.clear();
                        state.status = 'all';

                        $$('[data-filter]', filterBar).forEach((chip) => {
                            chip.classList.remove('is-off');
                            chip.setAttribute('aria-pressed', 'true');
                        });

                        if (statusPicker) statusPicker.value = 'all';
                        draw();
                    });
                }

                // Beside a month the colours are the fastest way to find
                // anything, so the panel is open on the desk; above a month on
                // a handset it is only height, so it starts folded away.
                const toggle = $('[data-filter-toggle]', filterBar.parentNode);
                const narrow = window.matchMedia('(max-width: 700px)').matches;

                if (narrow) filterBar.classList.add('is-collapsed');

                const syncToggle = () => {
                    const open = !filterBar.classList.contains('is-collapsed');
                    if (toggle) {
                        toggle.classList.toggle('is-active', open);
                        toggle.setAttribute('aria-expanded', open ? 'true' : 'false');
                    }
                };

                syncToggle();

                if (toggle) {
                    toggle.addEventListener('click', () => {
                        filterBar.classList.toggle('is-collapsed');
                        syncToggle();
                    });
                }
            }

            document.addEventListener('keydown', (event) => {
                if (/^(INPUT|TEXTAREA|SELECT)$/.test(document.activeElement.tagName)) return;
                if ($('.modal-root.is-open')) return;

                if (event.key === 'ArrowLeft' && $('[data-calendar-prev]')) $('[data-calendar-prev]').click();
                if (event.key === 'ArrowRight' && $('[data-calendar-next]')) $('[data-calendar-next]').click();
                if (event.key === 't' && $('[data-calendar-today]')) $('[data-calendar-today]').click();

                const views = { m: 'month', w: 'week', d: 'day', a: 'agenda' };
                if (views[event.key]) {
                    const button = $('[data-calendar-view="' + views[event.key] + '"]');
                    if (button) button.click();
                }
            });

            load();
        }

        return { init };
    })();

    /* ======================================================================
       Availability picker (public form and reschedule dialogs)
       ====================================================================== */

    const Availability = (function () {
        const MONTHS = ['January', 'February', 'March', 'April', 'May', 'June',
            'July', 'August', 'September', 'October', 'November', 'December'];

        function init(scope) {
            $$('[data-availability]', scope || document).forEach(setup);
        }

        function setup(mount) {
            if (mount.dataset.bound) return;
            mount.dataset.bound = '1';

            const dateField = document.getElementById(mount.dataset.dateField);
            const timeField = document.getElementById(mount.dataset.timeField);
            const durationField = mount.dataset.durationField ? document.getElementById(mount.dataset.durationField) : null;
            const excludeId = mount.dataset.exclude || '';
            const minDate = mount.dataset.min || '';
            const maxDate = mount.dataset.max || '';

            const calendarBox = el('div', { class: 'mini-cal' });
            const slotBox = el('div', { class: 'mt-3' });

            mount.appendChild(calendarBox);
            mount.appendChild(slotBox);

            const state = {
                cursor: dateField && dateField.value ? new Date(dateField.value + 'T00:00:00') : new Date(),
                selectedDate: dateField ? dateField.value : '',
                selectedTime: timeField ? timeField.value : '',
                days: {}
            };

            async function loadMonth() {
                calendarBox.classList.add('is-busy');

                const year = state.cursor.getFullYear();
                const month = state.cursor.getMonth() + 1;
                const duration = durationField ? durationField.value : '';

                try {
                    const payload = await request('/api/availability/month?year=' + year + '&month=' + month
                        + (duration ? '&duration=' + encodeURIComponent(duration) : '')
                        + (excludeId ? '&exclude=' + encodeURIComponent(excludeId) : ''));
                    state.days = payload.days || {};
                } catch (error) {
                    state.days = {};
                    Toast.error(error.message || 'Availability could not be loaded.');
                } finally {
                    calendarBox.classList.remove('is-busy');
                    drawCalendar();
                }
            }

            function drawCalendar() {
                const year = state.cursor.getFullYear();
                const month = state.cursor.getMonth();
                const first = new Date(year, month, 1);
                const daysInMonth = new Date(year, month + 1, 0).getDate();
                const todayIso = new Date().toISOString().slice(0, 10);

                calendarBox.innerHTML = '';

                const head = el('div', { class: 'row row--between mb-2' });
                const prev = el('button', { type: 'button', class: 'icon-btn', 'aria-label': 'Previous month' });
                prev.innerHTML = icon('chevron-left');
                const next = el('button', { type: 'button', class: 'icon-btn', 'aria-label': 'Next month' });
                next.innerHTML = icon('chevron-right');

                head.appendChild(prev);
                head.appendChild(el('strong', { text: MONTHS[month] + ' ' + year }));
                head.appendChild(next);
                calendarBox.appendChild(head);

                prev.addEventListener('click', () => {
                    state.cursor = new Date(year, month - 1, 1);
                    loadMonth();
                });

                next.addEventListener('click', () => {
                    state.cursor = new Date(year, month + 1, 1);
                    loadMonth();
                });

                const grid = el('div', { class: 'mini-cal__grid' });

                ['S', 'M', 'T', 'W', 'T', 'F', 'S'].forEach((dow, index) => {
                    grid.appendChild(el('div', { class: 'mini-cal__dow', text: dow, key: index }));
                });

                for (let i = 0; i < first.getDay(); i++) {
                    grid.appendChild(el('div', { class: 'mini-day is-empty' }));
                }

                for (let day = 1; day <= daysInMonth; day++) {
                    const dateIso = year + '-' + String(month + 1).padStart(2, '0') + '-' + String(day).padStart(2, '0');
                    const info = state.days[dateIso] || { state: 'closed', free: 0 };

                    const selectable = info.free > 0
                        && (!minDate || dateIso >= minDate)
                        && (!maxDate || dateIso <= maxDate);

                    const classes = ['mini-day'];
                    if (dateIso === state.selectedDate) classes.push('is-selected');
                    if (dateIso === todayIso) classes.push('is-today');
                    if (info.state === 'open') classes.push('mini-day--open');
                    if (info.state === 'limited') classes.push('mini-day--limited');
                    if (info.state === 'full') classes.push('mini-day--full');

                    const button = el('button', {
                        type: 'button',
                        class: classes.join(' '),
                        disabled: !selectable,
                        title: (info.label || '') + (info.note ? ' — ' + info.note : ''),
                        'data-date': dateIso
                    }, [String(day)]);

                    if (info.state !== 'closed') {
                        button.appendChild(el('span', { class: 'mini-day__mark' }));
                    }

                    if (selectable) {
                        button.addEventListener('click', () => {
                            state.selectedDate = dateIso;
                            state.selectedTime = '';
                            if (dateField) {
                                dateField.value = dateIso;
                                dateField.dispatchEvent(new Event('change', { bubbles: true }));
                            }
                            if (timeField) timeField.value = '';
                            drawCalendar();
                            loadSlots();
                        });
                    }

                    grid.appendChild(button);
                }

                calendarBox.appendChild(grid);

                const legend = el('div', { class: 'legend mt-2' });
                legend.innerHTML =
                    '<span class="legend__item"><span class="legend__key" style="background:var(--ok)"></span>Times available</span>'
                    + '<span class="legend__item"><span class="legend__key" style="background:var(--warn)"></span>Almost full</span>'
                    + '<span class="legend__item"><span class="legend__key" style="background:var(--danger)"></span>Fully booked</span>'
                    + '<span class="legend__item"><span class="legend__key" style="background:var(--line-strong)"></span>Office closed</span>';
                calendarBox.appendChild(legend);
            }

            async function loadSlots() {
                if (!state.selectedDate) {
                    slotBox.innerHTML = '<p class="small muted">Choose a date to see the times that are free.</p>';
                    return;
                }

                slotBox.innerHTML = '<div class="slot-grid">'
                    + Array(8).fill('<div class="skeleton" style="height:34px"></div>').join('')
                    + '</div>';

                const duration = durationField ? durationField.value : '';

                try {
                    const payload = await request('/api/availability/slots?date=' + state.selectedDate
                        + (duration ? '&duration=' + encodeURIComponent(duration) : '')
                        + (excludeId ? '&exclude=' + encodeURIComponent(excludeId) : ''));

                    drawSlots(payload);
                } catch (error) {
                    slotBox.innerHTML = '<div class="notice notice--danger">' + icon('alert-circle')
                        + '<div>' + escapeHtml(error.message || 'Times could not be loaded.') + '</div></div>';
                }
            }

            function drawSlots(payload) {
                const slots = payload.slots || [];
                slotBox.innerHTML = '';

                const heading = el('div', { class: 'row row--between mb-2' });
                heading.appendChild(el('strong', { class: 'small', text: 'Available times on ' + (payload.date_label || state.selectedDate) }));

                if (payload.free_count !== undefined) {
                    heading.appendChild(el('span', {
                        class: 'small muted',
                        text: payload.free_count + ' of ' + (payload.total_count || 0) + ' free'
                    }));
                }

                slotBox.appendChild(heading);

                if (!slots.length) {
                    const empty = el('div', { class: 'notice notice--warn' });
                    empty.innerHTML = icon('alert-circle') + '<div><div class="notice__title">No times available</div>'
                        + '<p>' + escapeHtml(payload.reason || 'The Vice-Chancellor has no free time on this date.')
                        + ' Please choose another date'
                        + (payload.waiting_list_enabled ? ', or join the waiting list below.' : '.') + '</p></div>';
                    slotBox.appendChild(empty);

                    const waitToggle = document.querySelector('[data-waiting-list-toggle]');
                    if (waitToggle) waitToggle.classList.remove('hidden');

                    return;
                }

                const waitToggle = document.querySelector('[data-waiting-list-toggle]');
                if (waitToggle) waitToggle.classList.add('hidden');

                const grid = el('div', { class: 'slot-grid' });

                slots.forEach((slot) => {
                    const button = el('button', {
                        type: 'button',
                        class: 'slot' + (slot.start === state.selectedTime ? ' is-selected' : ''),
                        text: slot.label,
                        'data-time': slot.start
                    });

                    button.addEventListener('click', () => {
                        state.selectedTime = slot.start;

                        if (timeField) {
                            timeField.value = slot.start;
                            timeField.dispatchEvent(new Event('change', { bubbles: true }));
                        }

                        $$('.slot', grid).forEach((node) => node.classList.remove('is-selected'));
                        button.classList.add('is-selected');
                    });

                    grid.appendChild(button);
                });

                slotBox.appendChild(grid);
            }

            if (durationField) {
                durationField.addEventListener('change', () => {
                    loadMonth();
                    loadSlots();
                });
            }

            loadMonth();
            loadSlots();
        }

        return { init };
    })();

    /* ======================================================================
       Charts — inline SVG, drawn from data-* payloads
       ====================================================================== */

    const Charts = (function () {
        const NS = 'http://www.w3.org/2000/svg';

        function svgEl(tag, attrs) {
            const node = document.createElementNS(NS, tag);
            Object.entries(attrs || {}).forEach(([key, value]) => {
                if (value !== null && value !== undefined) node.setAttribute(key, String(value));
            });
            return node;
        }

        function bars(mount, data, options) {
            const settings = Object.assign({ height: 210, colour: '#1557B0', showValues: true }, options || {});
            const width = 640;
            const padLeft = 34;
            const padRight = 8;
            const padTop = 14;
            const padBottom = 34;

            const plotW = width - padLeft - padRight;
            const plotH = settings.height - padTop - padBottom;
            const max = Math.max(1, ...data.map((d) => Number(d.total) || 0));
            const step = plotW / Math.max(1, data.length);
            const barW = Math.min(46, step * 0.62);

            const svg = svgEl('svg', { viewBox: '0 0 ' + width + ' ' + settings.height, role: 'img' });
            const gridGroup = svgEl('g', { class: 'chart__grid' });

            for (let i = 0; i <= 4; i++) {
                const y = padTop + (plotH / 4) * i;
                gridGroup.appendChild(svgEl('line', { x1: padLeft, y1: y, x2: width - padRight, y2: y }));

                const value = Math.round(max - (max / 4) * i);
                const label = svgEl('text', { x: padLeft - 6, y: y + 3.5, class: 'chart__label', 'text-anchor': 'end' });
                label.textContent = String(value);
                gridGroup.appendChild(label);
            }

            svg.appendChild(gridGroup);

            data.forEach((item, index) => {
                const value = Number(item.total) || 0;
                const barH = max > 0 ? (value / max) * plotH : 0;
                const x = padLeft + step * index + (step - barW) / 2;
                const y = padTop + plotH - barH;

                const rect = svgEl('rect', {
                    x, y: padTop + plotH, width: barW, height: 0,
                    rx: 2, fill: item.colour || settings.colour, class: 'chart__bar'
                });

                const title = svgEl('title');
                title.textContent = (item.label || '') + ': ' + value;
                rect.appendChild(title);
                svg.appendChild(rect);

                // Animate up from the baseline, unless motion is reduced.
                if (App.reduceMotion) {
                    rect.setAttribute('y', String(y));
                    rect.setAttribute('height', String(Math.max(0, barH)));
                } else {
                    window.setTimeout(() => {
                        rect.style.transition = 'y .5s cubic-bezier(.32,.72,.35,1), height .5s cubic-bezier(.32,.72,.35,1)';
                        rect.setAttribute('y', String(y));
                        rect.setAttribute('height', String(Math.max(0, barH)));
                    }, 40 + index * 28);
                }

                if (settings.showValues && value > 0) {
                    const valueLabel = svgEl('text', {
                        x: x + barW / 2, y: y - 5, class: 'chart__value', 'text-anchor': 'middle'
                    });
                    valueLabel.textContent = String(value);
                    svg.appendChild(valueLabel);
                }

                const axisLabel = svgEl('text', {
                    x: x + barW / 2, y: settings.height - 12, class: 'chart__label', 'text-anchor': 'middle'
                });
                axisLabel.textContent = item.short || item.label || '';
                svg.appendChild(axisLabel);
            });

            mount.appendChild(svg);
        }

        function lines(mount, data, series) {
            const height = 232;
            const width = 640;
            const padLeft = 34;
            const padRight = 10;
            const padTop = 14;
            const padBottom = 32;

            const plotW = width - padLeft - padRight;
            const plotH = height - padTop - padBottom;

            let max = 1;
            series.forEach((line) => {
                data.forEach((point) => { max = Math.max(max, Number(point[line.key]) || 0); });
            });

            const step = data.length > 1 ? plotW / (data.length - 1) : plotW;
            const svg = svgEl('svg', { viewBox: '0 0 ' + width + ' ' + height, role: 'img' });
            const gridGroup = svgEl('g', { class: 'chart__grid' });

            for (let i = 0; i <= 4; i++) {
                const y = padTop + (plotH / 4) * i;
                gridGroup.appendChild(svgEl('line', { x1: padLeft, y1: y, x2: width - padRight, y2: y }));

                const label = svgEl('text', { x: padLeft - 6, y: y + 3.5, class: 'chart__label', 'text-anchor': 'end' });
                label.textContent = String(Math.round(max - (max / 4) * i));
                gridGroup.appendChild(label);
            }

            svg.appendChild(gridGroup);

            series.forEach((line) => {
                const points = data.map((point, index) => {
                    const value = Number(point[line.key]) || 0;
                    return {
                        x: padLeft + step * index,
                        y: padTop + plotH - (value / max) * plotH,
                        value
                    };
                });

                if (points.length > 1) {
                    const area = 'M' + points.map((p) => p.x + ' ' + p.y).join(' L ')
                        + ' L ' + points[points.length - 1].x + ' ' + (padTop + plotH)
                        + ' L ' + points[0].x + ' ' + (padTop + plotH) + ' Z';

                    svg.appendChild(svgEl('path', { d: area, fill: line.colour, class: 'chart__area' }));
                    svg.appendChild(svgEl('path', {
                        d: 'M' + points.map((p) => p.x + ' ' + p.y).join(' L '),
                        stroke: line.colour, class: 'chart__line'
                    }));
                }

                points.forEach((point, index) => {
                    const dot = svgEl('circle', {
                        cx: point.x, cy: point.y, r: 3.2, fill: line.colour, class: 'chart__point'
                    });
                    const title = svgEl('title');
                    title.textContent = (data[index].label || '') + ' — ' + line.label + ': ' + point.value;
                    dot.appendChild(title);
                    svg.appendChild(dot);
                });
            });

            data.forEach((point, index) => {
                if (data.length > 8 && index % 2 !== 0) return;

                const label = svgEl('text', {
                    x: padLeft + step * index, y: height - 11, class: 'chart__label', 'text-anchor': 'middle'
                });
                label.textContent = point.short || point.label || '';
                svg.appendChild(label);
            });

            mount.appendChild(svg);

            const legend = el('div', { class: 'chart-legend' });
            series.forEach((line) => {
                legend.innerHTML += '<span class="chart-legend__item">'
                    + '<span class="chart-legend__key" style="background:' + line.colour + '"></span>'
                    + escapeHtml(line.label) + '</span>';
            });
            mount.appendChild(legend);
        }

        /** Horizontal distribution — used where a pie chart would be less readable. */
        function distribution(mount, data) {
            const total = data.reduce((sum, item) => sum + (Number(item.total) || 0), 0);
            const wrap = el('div', { class: 'dist' });

            if (!total) {
                wrap.innerHTML = '<p class="small muted">No data for this period.</p>';
                mount.appendChild(wrap);
                return;
            }

            data.forEach((item) => {
                const value = Number(item.total) || 0;
                const percent = Math.round((value / total) * 1000) / 10;

                const row = el('div', { class: 'dist__row' });
                row.innerHTML =
                    '<span class="dist__label"><span class="swatch" style="background:'
                    + (item.colour || '#1557B0') + '"></span>' + escapeHtml(item.label) + '</span>'
                    + '<span class="dist__value">' + value + ' <span class="muted small">(' + percent + '%)</span></span>'
                    + '<span class="dist__track"><span class="dist__fill" style="width:0;background:'
                    + (item.colour || '#1557B0') + '"></span></span>';

                wrap.appendChild(row);

                const fill = row.querySelector('.dist__fill');

                if (App.reduceMotion) fill.style.width = percent + '%';
                else window.setTimeout(() => { fill.style.width = percent + '%'; }, 60);
            });

            mount.appendChild(wrap);
        }

        function render(scope) {
            $$('[data-chart]', scope || document).forEach((mount) => {
                if (mount.dataset.rendered === '1') return;
                mount.dataset.rendered = '1';

                let payload;

                try {
                    payload = JSON.parse(mount.dataset.chartData || '[]');
                } catch (error) {
                    mount.innerHTML = '<p class="small muted">This chart could not be drawn.</p>';
                    return;
                }

                if (!Array.isArray(payload) || !payload.length) {
                    mount.innerHTML = '<div class="empty empty--tight"><div class="empty__title">No data yet</div>'
                        + '<p class="empty__text">Figures will appear here once appointments have been recorded '
                        + 'for this period.</p></div>';
                    return;
                }

                mount.innerHTML = '';
                mount.classList.add('chart');

                const type = mount.dataset.chart;

                if (type === 'bars') {
                    bars(mount, payload, {
                        colour: mount.dataset.colour || '#1557B0',
                        height: parseInt(mount.dataset.height || '210', 10),
                        showValues: mount.dataset.values !== '0'
                    });
                } else if (type === 'lines') {
                    let series = [];
                    try {
                        series = JSON.parse(mount.dataset.chartSeries || '[]');
                    } catch (error) { series = []; }

                    if (!series.length) {
                        series = [{ key: 'total', label: 'Appointments', colour: '#1557B0' }];
                    }

                    lines(mount, payload, series);
                } else {
                    distribution(mount, payload);
                }
            });
        }

        return { render };
    })();

    /* ======================================================================
       Stepper — the multi-step public request form
       ====================================================================== */

    const Stepper = (function () {
        function init() {
            const form = $('[data-stepper]');
            if (!form) return;

            const panels = $$('[data-step-panel]', form);
            const markers = $$('[data-step]', form);
            const backButton = $('[data-step-back]', form);
            const nextButton = $('[data-step-next]', form);
            const submitButton = $('[data-step-submit]', form);

            let current = 0;

            function show(index) {
                current = Math.max(0, Math.min(panels.length - 1, index));

                panels.forEach((panel, i) => panel.classList.toggle('is-active', i === current));

                markers.forEach((marker, i) => {
                    marker.classList.toggle('is-current', i === current);
                    marker.classList.toggle('is-done', i < current);

                    if (i < current) {
                        const dot = marker.querySelector('.step__marker');
                        if (dot) dot.innerHTML = icon('check');
                    } else {
                        const dot = marker.querySelector('.step__marker');
                        if (dot && dot.dataset.number) dot.textContent = dot.dataset.number;
                    }
                });

                if (backButton) backButton.classList.toggle('hidden', current === 0);
                if (nextButton) nextButton.classList.toggle('hidden', current === panels.length - 1);
                if (submitButton) submitButton.classList.toggle('hidden', current !== panels.length - 1);

                if (current === panels.length - 1) buildReview();

                window.scrollTo({ top: form.getBoundingClientRect().top + window.scrollY - 90, behavior: App.reduceMotion ? 'auto' : 'smooth' });
            }

            /** Validate only the fields inside the current panel. */
            function validateCurrent() {
                const panel = panels[current];
                const fields = $$('input, select, textarea', panel);
                let firstBad = null;

                Forms.clearErrors(panel);

                fields.forEach((field) => {
                    if (field.disabled || field.type === 'hidden') return;

                    let message = '';

                    if (field.required && !String(field.value).trim()) {
                        message = 'This is required.';
                    } else if (field.type === 'email' && field.value && !/^[^\s@]+@[^\s@]+\.[^\s@]{2,}$/.test(field.value)) {
                        message = 'Enter a valid email address.';
                    } else if (field.dataset.requireOneOf) {
                        const group = $$('[name="' + field.dataset.requireOneOf + '"]:checked', form);
                        if (!group.length) message = 'Please choose an option.';
                    } else if (!field.checkValidity()) {
                        message = field.validationMessage || 'Please check this field.';
                    }

                    if (message) {
                        field.classList.add('is-invalid');

                        const box = el('div', { class: 'field__error', 'data-generated': '1' });
                        box.innerHTML = icon('alert-circle') + '<span>' + escapeHtml(message) + '</span>';
                        (field.closest('.field') || field.parentNode).appendChild(box);

                        if (!firstBad) firstBad = field;
                    }
                });

                if (firstBad) {
                    firstBad.focus();
                    Toast.error('Please complete the highlighted fields before continuing.');
                    return false;
                }

                return true;
            }

            function buildReview() {
                const target = $('[data-review]', form);
                if (!target) return;

                target.innerHTML = '';

                panels.slice(0, -1).forEach((panel, index) => {
                    const rows = [];

                    $$('[data-review-label]', panel).forEach((field) => {
                        let value = '';

                        if (field.type === 'radio' || field.type === 'checkbox') {
                            if (!field.checked) return;
                            const label = field.closest('label');
                            const title = label ? label.querySelector('.choice__title, .check__title') : null;
                            value = title ? title.textContent.trim() : field.value;
                        } else if (field.tagName === 'SELECT') {
                            value = field.options[field.selectedIndex] ? field.options[field.selectedIndex].text : '';
                            if (!field.value) value = '';
                        } else if (field.type === 'file') {
                            value = field.files && field.files.length
                                ? Array.from(field.files).map((f) => f.name).join(', ')
                                : '';
                        } else {
                            value = field.value;
                        }

                        if (!String(value).trim()) return;

                        rows.push('<dt>' + escapeHtml(field.dataset.reviewLabel) + '</dt><dd>'
                            + escapeHtml(String(value).trim()) + '</dd>');
                    });

                    if (!rows.length) return;

                    const heading = panel.dataset.stepTitle || 'Step ' + (index + 1);
                    const group = el('div', { class: 'review-group' });

                    group.innerHTML = '<div class="review-group__head"><h3>' + escapeHtml(heading) + '</h3>'
                        + '<button type="button" class="btn btn--ghost btn--sm" data-goto-step="' + index + '">Edit</button></div>'
                        + '<dl class="detail-list detail-list--compact">' + rows.join('') + '</dl>';

                    target.appendChild(group);
                });

                $$('[data-goto-step]', target).forEach((button) => {
                    button.addEventListener('click', () => show(parseInt(button.dataset.gotoStep, 10)));
                });
            }

            if (nextButton) {
                nextButton.addEventListener('click', () => {
                    if (validateCurrent()) show(current + 1);
                });
            }

            if (backButton) backButton.addEventListener('click', () => show(current - 1));

            markers.forEach((marker, index) => {
                marker.addEventListener('click', () => {
                    if (index < current) show(index);
                });
            });

            form.addEventListener('submit', (event) => {
                if (!validateCurrent()) {
                    event.preventDefault();
                    return;
                }

                const button = form.querySelector('[data-step-submit]');
                if (button) {
                    button.classList.add('is-loading');
                    button.disabled = true;
                }
            });

            // Enter should advance rather than submit, except on the final step.
            form.addEventListener('keydown', (event) => {
                if (event.key === 'Enter' && event.target.tagName !== 'TEXTAREA' && current < panels.length - 1) {
                    event.preventDefault();
                    if (nextButton) nextButton.click();
                }
            });

            show(0);
        }

        return { init };
    })();

    /* ======================================================================
       Sidebar
       ====================================================================== */

    const Sidebar = (function () {
        function init() {
            const sidebar = $('[data-sidebar]');
            // The top bar carries one toggle; the bottom navigation carries
            // "More". Either may open the drawer, and both stay in step.
            const toggles = $$('[data-sidebar-toggle]');
            if (!sidebar || toggles.length === 0) return;

            const backdrop = el('div', { class: 'sidebar-backdrop' });
            document.body.appendChild(backdrop);

            const setOpen = (open) => {
                sidebar.classList.toggle('is-open', open);
                backdrop.classList.toggle('is-open', open);
                toggles.forEach((button) => button.setAttribute('aria-expanded', String(open)));
                document.body.style.overflow = open ? 'hidden' : '';
            };

            toggles.forEach((button) => {
                button.addEventListener('click', () => setOpen(!sidebar.classList.contains('is-open')));
            });
            backdrop.addEventListener('click', () => setOpen(false));

            document.addEventListener('keydown', (event) => {
                if (event.key === 'Escape') setOpen(false);
            });

            // Close the drawer after following a link.
            $$('.nav-item', sidebar).forEach((link) => link.addEventListener('click', () => setOpen(false)));

            window.addEventListener('resize', () => {
                if (window.innerWidth > 960) setOpen(false);
            });
        }

        return { init };
    })();

    /* ======================================================================
       Notifications tray
       ====================================================================== */

    const Notifications = (function () {
        function init() {
            document.addEventListener('click', async (event) => {
                const button = event.target.closest('[data-mark-all-read]');
                if (!button) return;

                event.preventDefault();

                try {
                    const payload = await request('/api/notifications/read-all', { method: 'POST' });
                    Toast.success(payload.message || 'All notifications marked as read.');
                    window.setTimeout(() => window.location.reload(), 600);
                } catch (error) {
                    Toast.error(error.message);
                }
            });

            // Mark a single notification read as it is followed.
            document.addEventListener('click', (event) => {
                const link = event.target.closest('[data-notification-id]');
                if (!link) return;

                const id = link.dataset.notificationId;
                request('/api/notifications/' + id + '/read', { method: 'POST' }).catch(() => {});
            });
        }

        return { init };
    })();

    /* ======================================================================
       Boot
       ====================================================================== */

    function readFlashes() {
        const holder = $('[data-flashes]');
        if (!holder) return;

        let flashes = [];

        try {
            flashes = JSON.parse(holder.textContent || '[]');
        } catch (error) { flashes = []; }

        flashes.forEach((flash, index) => {
            window.setTimeout(() => Toast.show(flash.type || 'info', flash.message), 180 + index * 140);
        });

        holder.remove();
    }

    function init() {
        App.csrf = (document.querySelector('meta[name="csrf-token"]') || {}).content || '';
        App.base = document.documentElement.dataset.base || '';

        Sidebar.init();
        Dropdown.init();
        Actions.init();
        Search.init();
        Notifications.init();
        Calendar.init();
        Stepper.init();

        Forms.bind(document);
        Tables.bind(document);
        Charts.render(document);
        Availability.init(document);

        readFlashes();

        // Any dynamically inserted markup gets the same treatment.
        document.addEventListener('content:updated', (event) => {
            const scope = event.detail && event.detail.scope ? event.detail.scope : document;
            Forms.bind(scope);
            Tables.bind(scope);
            Charts.render(scope);
            Availability.init(scope);
        });
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', init);
    } else {
        init();
    }

    // Exposed for the few inline scripts that need it.
    window.EAMS = { Toast, Modal, request, Charts, Forms, Tables, icon, escapeHtml, url };
})();
