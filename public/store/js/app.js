// Block double submits of POST forms: buttons are disabled only after the browser has
// captured the submitter, so name/value buttons (cart +/-, locale switch) still send their value.
document.addEventListener('submit', function (e) {
    var form = e.target;
    if (e.defaultPrevented || !(form instanceof HTMLFormElement)) return;
    if ((form.getAttribute('method') || '').toLowerCase() !== 'post') return;
    if (form.hasAttribute('data-allow-resubmit')) return;
    if (form.getAttribute('data-mq-submitting') === '1') {
        e.preventDefault();
        return;
    }
    form.setAttribute('data-mq-submitting', '1');
    form.setAttribute('aria-busy', 'true');
    setTimeout(function () {
        form.querySelectorAll('button[type="submit"], button:not([type]), input[type="submit"]').forEach(function (btn) {
            if (btn.disabled) return;
            btn.disabled = true;
            btn.setAttribute('data-mq-busy-disabled', '1');
        });
        if (form.id) {
            document.querySelectorAll('button[form="' + form.id + '"]').forEach(function (btn) {
                if (btn.disabled) return;
                btn.disabled = true;
                btn.setAttribute('data-mq-busy-disabled', '1');
            });
        }
    }, 0);
});

// Coming back through the back/forward cache must not leave forms stuck
window.addEventListener('pageshow', function () {
    document.querySelectorAll('[data-mq-busy-disabled]').forEach(function (btn) {
        btn.disabled = false;
        btn.removeAttribute('data-mq-busy-disabled');
    });
    document.querySelectorAll('form[data-mq-submitting]').forEach(function (form) {
        form.removeAttribute('data-mq-submitting');
        form.removeAttribute('aria-busy');
    });
});

document.addEventListener('DOMContentLoaded', function () {
    var i18n = document.body ? document.body.dataset : {};
    var toggle = document.getElementById('mqMenuToggle');
    var nav = document.getElementById('mqNav');

    function setNavOpen(open) {
        if (!toggle || !nav) return;
        nav.classList.toggle('is-open', open);
        toggle.setAttribute('aria-expanded', open ? 'true' : 'false');
    }

    if (toggle && nav) {
        toggle.addEventListener('click', function () {
            setNavOpen(!nav.classList.contains('is-open'));
        });
    }

    var key = 'maqam_store_theme';

    function currentTheme() {
        return document.documentElement.getAttribute('data-theme') === 'light' ? 'light' : 'dark';
    }

    function applyTheme(theme) {
        document.documentElement.setAttribute('data-theme', theme);
        try { localStorage.setItem(key, theme); } catch (e) {}
        document.querySelectorAll('[data-mq-theme-toggle]').forEach(function (btn) {
            btn.setAttribute('aria-pressed', theme === 'dark' ? 'true' : 'false');
            var label = theme === 'dark' ? i18n.i18nThemeLight : i18n.i18nThemeDark;
            if (label) btn.title = label;
        });
    }

    document.querySelectorAll('[data-mq-theme-toggle]').forEach(function (btn) {
        btn.addEventListener('click', function () {
            applyTheme(currentTheme() === 'dark' ? 'light' : 'dark');
        });
    });

    applyTheme(currentTheme());

    var filters = document.getElementById('mqShopFilters');
    var backdrop = document.querySelector('.mq-filters-backdrop');

    function setFiltersOpen(open) {
        if (!filters) return;
        filters.classList.toggle('is-open', open);
        if (backdrop) {
            backdrop.hidden = !open;
        }
        document.body.style.overflow = open ? 'hidden' : '';
    }

    document.querySelectorAll('[data-mq-filters-open]').forEach(function (btn) {
        btn.addEventListener('click', function () { setFiltersOpen(true); });
    });
    document.querySelectorAll('[data-mq-filters-close]').forEach(function (btn) {
        btn.addEventListener('click', function () { setFiltersOpen(false); });
    });

    var products = document.querySelector('[data-mq-products]');
    document.querySelectorAll('[data-mq-view]').forEach(function (btn) {
        btn.addEventListener('click', function () {
            var mode = btn.getAttribute('data-mq-view');
            document.querySelectorAll('[data-mq-view]').forEach(function (el) {
                el.classList.toggle('is-active', el === btn);
            });
            if (products) {
                products.classList.toggle('is-list', mode === 'list');
            }
        });
    });

    document.querySelectorAll('.mq-cat-item').forEach(function (chip) {
        chip.addEventListener('click', function () {
            document.querySelectorAll('.mq-cat-item').forEach(function (el) {
                el.classList.toggle('is-active', el === chip);
            });
        });
    });

    var searchModal = document.getElementById('mqSearchModal');
    var searchInput = document.getElementById('mqSearchInput');
    var searchOpeners = document.querySelectorAll('[data-mq-search-open]');

    function setSearchOpen(open) {
        if (!searchModal) return;
        searchModal.hidden = !open;
        searchModal.classList.toggle('is-open', open);
        document.body.classList.toggle('mq-search-open', open);
        if (open && searchInput) {
            setTimeout(function () { searchInput.focus(); }, 30);
        }
    }

    searchOpeners.forEach(function (btn) {
        btn.addEventListener('click', function () { setSearchOpen(true); });
    });

    document.querySelectorAll('[data-mq-search-close]').forEach(function (el) {
        el.addEventListener('click', function () { setSearchOpen(false); });
    });

    document.addEventListener('keydown', function (e) {
        if (e.key === 'Escape') {
            setSearchOpen(false);
            if (nav && nav.classList.contains('is-open')) {
                setNavOpen(false);
                if (toggle) toggle.focus();
            }
            if (filters && filters.classList.contains('is-open')) setFiltersOpen(false);
        }
        if ((e.key === 'k' || e.key === 'K') && (e.ctrlKey || e.metaKey)) {
            e.preventDefault();
            setSearchOpen(true);
        }
    });

    // Toast notification helper
    function showToast(message, type) {
        type = type || 'success';
        var existing = document.querySelector('.mq-toast');
        if (existing) existing.remove();

        var toast = document.createElement('div');
        toast.className = 'mq-toast mq-toast-' + type;
        toast.setAttribute('role', type === 'success' ? 'status' : 'alert');
        toast.setAttribute('aria-live', type === 'success' ? 'polite' : 'assertive');
        toast.style.position = 'fixed';
        toast.style.bottom = '24px';
        toast.style.left = '50%';
        toast.style.transform = 'translateX(-50%)';
        toast.style.background = type === 'success' ? '#10b981' : '#ef4444';
        toast.style.color = '#ffffff';
        toast.style.padding = '12px 24px';
        toast.style.borderRadius = '8px';
        toast.style.boxShadow = '0 10px 25px rgba(0,0,0,0.3)';
        toast.style.zIndex = '99999';
        toast.style.fontWeight = '600';
        toast.style.fontSize = '0.95rem';
        toast.style.transition = 'opacity 0.3s ease';
        toast.innerText = message;

        document.body.appendChild(toast);
        setTimeout(function () {
            toast.style.opacity = '0';
            setTimeout(function () { toast.remove(); }, 300);
        }, 3000);
    }

    // Ajax add to cart
    document.querySelectorAll('.mq-ajax-add-cart').forEach(function (form) {
        form.addEventListener('submit', function (e) {
            e.preventDefault();
            var submitBtn = form.querySelector('button[type="submit"]');
            if (submitBtn) submitBtn.disabled = true;

            var formData = new FormData(form);
            fetch(form.action, {
                method: 'POST',
                headers: {
                    'X-Requested-With': 'XMLHttpRequest',
                    'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]') ? document.querySelector('meta[name="csrf-token"]').getAttribute('content') : '',
                    'Accept': 'application/json'
                },
                body: formData
            })
            .then(function (res) { return res.json(); })
            .then(function (data) {
                if (data.success) {
                    var badge = document.getElementById('mqCartBadge');
                    if (badge && typeof data.count !== 'undefined') {
                        badge.textContent = data.count;
                    }
                    showToast(data.message || i18n.i18nCartAdded, 'success');
                } else {
                    showToast(data.message || i18n.i18nCartFailed, 'error');
                }
            })
            .catch(function () {
                showToast(i18n.i18nCartError, 'error');
            })
            .finally(function () {
                if (submitBtn) submitBtn.disabled = false;
            });
        });
    });
});

