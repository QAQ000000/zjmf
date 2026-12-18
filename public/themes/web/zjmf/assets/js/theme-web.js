/* Navigation behaviour for the zjmf web theme: dropdown toggles stay reachable on
   touch devices, where :hover alone cannot open a menu. No dependencies. */
(function () {
    'use strict';

    var nav = document.querySelector('.zj-nav');
    if (!nav) return;

    var items = nav.querySelectorAll('.zj-menu__item');

    var close = function (item) {
        item.classList.remove('is-open');
        var toggle = item.querySelector('.zj-menu__toggle');
        if (toggle) toggle.setAttribute('aria-expanded', 'false');
    };

    var closeAll = function (except) {
        items.forEach(function (item) {
            if (item !== except) close(item);
        });
    };

    items.forEach(function (item) {
        var toggle = item.querySelector('.zj-menu__toggle');
        if (!toggle) return;
        toggle.addEventListener('click', function (event) {
            event.preventDefault();
            var open = item.classList.contains('is-open');
            closeAll(item);
            item.classList.toggle('is-open', !open);
            toggle.setAttribute('aria-expanded', open ? 'false' : 'true');
        });
    });

    document.addEventListener('click', function (event) {
        if (!nav.contains(event.target)) closeAll(null);
    });

    document.addEventListener('keydown', function (event) {
        if (event.key === 'Escape') closeAll(null);
    });
})();
