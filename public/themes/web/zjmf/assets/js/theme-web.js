/* Shared shell behaviour: navigation toggles, header search and float actions. No dependencies. */
(function () {
    'use strict';

    var header = document.querySelector('.qr-header');
    var nav = document.querySelector('.zj-nav');
    var menuItems = nav ? nav.querySelectorAll('.zj-menu__item') : [];
    var toggleButton = nav ? nav.querySelector('.zj-nav__toggle') : null;
    var searchTriggers = document.querySelectorAll('[data-qr-search-toggle]');
    var searchInput = header ? header.querySelector('.qr-search__input') : null;

    var closeMenu = function (item) {
        item.classList.remove('is-open');
        var toggle = item.querySelector('.zj-menu__toggle');
        if (toggle) toggle.setAttribute('aria-expanded', 'false');
    };

    var closeAllMenus = function (except) {
        menuItems.forEach(function (item) {
            if (item !== except) closeMenu(item);
        });
    };

    menuItems.forEach(function (item) {
        var toggle = item.querySelector('.zj-menu__toggle');
        if (!toggle) return;
        toggle.addEventListener('click', function (event) {
            event.preventDefault();
            var open = item.classList.contains('is-open');
            closeAllMenus(item);
            item.classList.toggle('is-open', !open);
            toggle.setAttribute('aria-expanded', open ? 'false' : 'true');
        });
    });

    if (nav && toggleButton) {
        toggleButton.addEventListener('click', function () {
            var open = nav.classList.toggle('is-open');
            toggleButton.setAttribute('aria-expanded', open ? 'true' : 'false');
            if (!open) closeAllMenus(null);
            if (header) header.classList.remove('is-search-open');
            searchTriggers.forEach(function (trigger) {
                trigger.setAttribute('aria-expanded', 'false');
            });
        });
    }

    var closeSearch = function () {
        if (!header) return;
        header.classList.remove('is-search-open');
        searchTriggers.forEach(function (trigger) {
            trigger.setAttribute('aria-expanded', 'false');
        });
    };

    searchTriggers.forEach(function (trigger) {
        trigger.addEventListener('click', function () {
            if (!header) return;
            var open = !header.classList.contains('is-search-open');
            closeSearch();
            if (open) {
                header.classList.add('is-search-open');
                if (nav) {
                    nav.classList.remove('is-open');
                    if (toggleButton) toggleButton.setAttribute('aria-expanded', 'false');
                    closeAllMenus(null);
                }
                searchTriggers.forEach(function (item) {
                    item.setAttribute('aria-expanded', 'true');
                });
                if (searchInput) {
                    window.setTimeout(function () { searchInput.focus(); }, 30);
                }
            }
        });
    });

    document.addEventListener('click', function (event) {
        if (nav && nav.classList.contains('is-open') && !nav.contains(event.target)) {
            nav.classList.remove('is-open');
            if (toggleButton) toggleButton.setAttribute('aria-expanded', 'false');
            closeAllMenus(null);
        }
        if (header && header.classList.contains('is-search-open') && !header.contains(event.target)) {
            closeSearch();
        }
    });

    document.addEventListener('keydown', function (event) {
        if (event.key !== 'Escape') return;
        closeAllMenus(null);
        if (nav && nav.classList.contains('is-open')) {
            nav.classList.remove('is-open');
            if (toggleButton) toggleButton.setAttribute('aria-expanded', 'false');
        }
        closeSearch();
    });

    var topButton = document.querySelector('[data-qr-top]');
    if (topButton) {
        var toggleTop = function () {
            topButton.classList.toggle('is-visible', window.scrollY > 480);
        };
        toggleTop();
        window.addEventListener('scroll', toggleTop, { passive: true });
        topButton.addEventListener('click', function () {
            var reduce = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;
            window.scrollTo({ top: 0, behavior: reduce ? 'auto' : 'smooth' });
        });
    }
})();