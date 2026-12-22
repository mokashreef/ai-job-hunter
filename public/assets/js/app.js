/* ==========================================================================
   AI Job Hunter — progressive enhancement (no dependencies)
   ========================================================================== */
(function () {
    'use strict';

    var doc = document;
    var root = doc.documentElement;

    /* ---------- Theme ---------- */
    function applyTheme(theme) {
        root.setAttribute('data-theme', theme);
        try { localStorage.setItem('aiih-theme', theme); } catch (e) {}
        try {
            document.cookie = 'aiih_theme=' + theme + '; path=/; max-age=31536000; samesite=lax'
                + (location.protocol === 'https:' ? '; secure' : '');
        } catch (e) {}
        doc.querySelectorAll('[data-theme-toggle]').forEach(function (btn) {
            btn.setAttribute('aria-pressed', theme === 'dark' ? 'true' : 'false');
        });
    }

    doc.querySelectorAll('[data-theme-toggle]').forEach(function (btn) {
        btn.addEventListener('click', function () {
            applyTheme(root.getAttribute('data-theme') === 'dark' ? 'light' : 'dark');
        });
    });

    /* ---------- Public mobile nav ---------- */
    doc.querySelectorAll('[data-nav-toggle]').forEach(function (toggle) {
        toggle.addEventListener('click', function () {
            var header = toggle.closest('.site-header');
            if (!header) return;
            var open = header.classList.toggle('nav-open');
            toggle.setAttribute('aria-expanded', open ? 'true' : 'false');
        });
    });

    /* ---------- App sidebar ---------- */
    var shell = doc.querySelector('.app-shell');
    function setSidebar(open) {
        if (!shell) return;
        shell.classList.toggle('sidebar-open', open);
        doc.querySelectorAll('[data-sidebar-open]').forEach(function (b) {
            b.setAttribute('aria-expanded', open ? 'true' : 'false');
        });
        var backdrop = doc.querySelector('.app-backdrop');
        if (backdrop) backdrop.hidden = !open;
        doc.body.style.overflow = open ? 'hidden' : '';
    }
    doc.querySelectorAll('[data-sidebar-open]').forEach(function (btn) {
        btn.addEventListener('click', function () { setSidebar(true); });
    });
    doc.querySelectorAll('[data-sidebar-close]').forEach(function (btn) {
        btn.addEventListener('click', function () { setSidebar(false); });
    });

    /* ---------- Dropdowns ---------- */
    function closeDropdowns(except) {
        doc.querySelectorAll('[data-dropdown].is-open').forEach(function (dd) {
            if (dd !== except) {
                dd.classList.remove('is-open');
                var t = dd.querySelector('[data-dropdown-toggle]');
                if (t) t.setAttribute('aria-expanded', 'false');
            }
        });
    }
    doc.querySelectorAll('[data-dropdown]').forEach(function (dd) {
        var toggle = dd.querySelector('[data-dropdown-toggle]');
        if (!toggle) return;
        toggle.addEventListener('click', function (event) {
            event.stopPropagation();
            var open = !dd.classList.contains('is-open');
            closeDropdowns(dd);
            dd.classList.toggle('is-open', open);
            toggle.setAttribute('aria-expanded', open ? 'true' : 'false');
        });
    });
    doc.addEventListener('click', function (event) {
        if (!event.target.closest('[data-dropdown]')) closeDropdowns();
    });
    doc.addEventListener('keydown', function (event) {
        if (event.key === 'Escape') {
            closeDropdowns();
            setSidebar(false);
        }
    });

    /* ---------- Dismissible alerts ---------- */
    doc.querySelectorAll('[data-dismiss]').forEach(function (btn) {
        btn.addEventListener('click', function () {
            var alert = btn.closest('[data-flash]') || btn.closest('.alert');
            if (!alert) return;
            alert.style.transition = 'opacity .18s ease';
            alert.style.opacity = '0';
            setTimeout(function () { alert.remove(); }, 180);
        });
    });
    // Auto-fade success alerts after a while
    doc.querySelectorAll('[data-flash].alert--success').forEach(function (alert) {
        setTimeout(function () {
            if (!alert.isConnected) return;
            alert.style.transition = 'opacity .4s ease';
            alert.style.opacity = '0';
            setTimeout(function () { alert.remove(); }, 400);
        }, 7000);
    });

    /* ---------- Confirm dialogs ---------- */
    doc.querySelectorAll('form[data-confirm]').forEach(function (form) {
        form.addEventListener('submit', function (event) {
            if (form.dataset.confirmed === '1') return;
            var message = form.getAttribute('data-confirm');
            if (message && !window.confirm(message)) {
                event.preventDefault();
            } else {
                form.dataset.confirmed = '1';
            }
        });
    });

    /* ---------- Installer: DB / mail field toggles ---------- */
    function toggleGroup(selector, show) {
        doc.querySelectorAll(selector).forEach(function (el) {
            el.hidden = !show;
            el.querySelectorAll('input, select, textarea').forEach(function (field) {
                if (field.dataset.alwaysRequired === '1') return;
                field.disabled = !show;
            });
        });
    }
    var dbSelect = doc.querySelector('[data-db-driver]');
    if (dbSelect) {
        var syncDb = function () {
            var mysql = dbSelect.value === 'mysql';
            toggleGroup('[data-db-mysql]', mysql);
            toggleGroup('[data-db-sqlite]', !mysql);
        };
        dbSelect.addEventListener('change', syncDb);
        syncDb();
    }
    var mailSelect = doc.querySelector('[data-mail-driver]');
    if (mailSelect) {
        var syncMail = function () {
            toggleGroup('[data-mail-smtp]', mailSelect.value === 'smtp');
        };
        mailSelect.addEventListener('change', syncMail);
        syncMail();
    }

    /* ---------- Settings: AI provider autofill ---------- */
    var providerSelect = doc.querySelector('[data-ai-provider]');
    if (providerSelect) {
        providerSelect.addEventListener('change', function () {
            var opt = providerSelect.options[providerSelect.selectedIndex];
            if (!opt) return;
            var baseUrl = opt.getAttribute('data-base-url') || '';
            var model = opt.getAttribute('data-model') || '';
            var baseField = doc.getElementById('base_url');
            var modelField = doc.getElementById('model');
            if (baseField && baseUrl) baseField.value = baseUrl;
            if (modelField && model) modelField.value = model;
        });
    }

    /* ---------- Smooth in-page anchors for section nav ---------- */
    doc.querySelectorAll('.section-nav a[href^="#"]').forEach(function (link) {
        link.addEventListener('click', function (event) {
            var id = link.getAttribute('href').slice(1);
            var target = doc.getElementById(id);
            if (!target) return;
            event.preventDefault();
            target.scrollIntoView({ behavior: 'smooth', block: 'start' });
            if (history.replaceState) history.replaceState(null, '', '#' + id);
        });
    });

    /* ---------- Disable double submits ---------- */
    doc.querySelectorAll('form[method="post"]').forEach(function (form) {
        form.addEventListener('submit', function () {
            if (form.dataset.submitting === '1') return;
            form.dataset.submitting = '1';
            var btn = form.querySelector('button[type="submit"]');
            if (btn) {
                setTimeout(function () {
                    btn.disabled = true;
                    btn.classList.add('is-loading');
                }, 0);
            }
        });
    });

    /* ---------- Keep forms usable if a submit is cancelled ---------- */
    window.addEventListener('pageshow', function () {
        doc.querySelectorAll('form[data-submitting="1"]').forEach(function (form) {
            form.dataset.submitting = '0';
            form.querySelectorAll('button[type="submit"]').forEach(function (b) {
                b.disabled = false;
                b.classList.remove('is-loading');
            });
        });
    });
})();
