/* Homepage SSH terminal demo: one login loop, pause/play, viewport-aware. No dependencies. */
(function () {
    'use strict';

    var card = document.querySelector('[data-qr-ssh]');
    if (!card) return;

    var log = card.querySelector('.qr-ssh__log');
    var viewport = card.querySelector('.qr-ssh__viewport');
    var track = card.querySelector('[data-qr-ssh-track]');
    var button = card.querySelector('[data-qr-ssh-pause]');
    var status = card.querySelector('.qr-ssh__status-text');
    var lines = card.querySelectorAll('.qr-ssh__line');
    if (!log || !viewport || !track || !lines.length) return;

    var reduce = window.matchMedia ? window.matchMedia('(prefers-reduced-motion: reduce)') : null;
    if (reduce && reduce.matches) return;

    var mobile = window.matchMedia ? window.matchMedia('(max-width: 768px)') : null;
    var types = {
        cmd: card.querySelector('[data-qr-ssh-type="cmd"]'),
        yes: card.querySelector('[data-qr-ssh-type="yes"]'),
        pw: card.querySelector('[data-qr-ssh-type="pw"]')
    };
    var cycle = 12600;
    var events = [];
    var index = 0;
    var elapsed = 0;
    var since = 0;
    var timer = 0;
    var running = false;
    var paused = false;
    var inView = false;
    var active = 0;

    var clock = function () {
        return window.performance && window.performance.now ? window.performance.now() : Date.now();
    };
    var at = function (ms, fn) {
        events.push({ at: ms, fn: fn });
    };
    var pad = function () {
        var computed = window.getComputedStyle(log);
        return (parseFloat(computed.paddingTop) || 0) + (parseFloat(computed.paddingBottom) || 0);
    };
    var innerHeight = function () {
        return viewport.clientHeight;
    };
    var shown = function (i) {
        return !!(lines[i] && lines[i].offsetHeight > 0);
    };
    var nearestShown = function (i) {
        while (i > 0 && !shown(i)) i--;
        return i;
    };
    var finalHeight = function () {
        var height = pad();
        for (var i = 4; i < lines.length; i++) {
            if (!shown(i)) continue;
            height += lines[i].getBoundingClientRect().height;
        }
        return Math.ceil(height);
    };
    var lineText = function (i) {
        return lines[i].querySelector('.qr-ssh__line-text');
    };
    var showType = function (key, count) {
        var el = types[key];
        if (!el) return;
        var total = el.querySelector('.qr-ssh__type-text').textContent.length;
        var percent = total ? Math.min(count, total) / total * 100 : 100;
        el.style.setProperty('--qr-ssh-p', percent + '%');
    };
    var markType = function (key, mode) {
        var el = types[key];
        if (!el) return;
        el.classList.remove('is-typing', 'is-waiting');
        if (mode) el.classList.add(mode);
    };
    var scrollTo = function (i) {
        i = nearestShown(i);
        if (!shown(i)) return;
        var inner = innerHeight();
        var total = track.scrollHeight;
        var top = track.getBoundingClientRect().top;
        var bottom = lines[i].getBoundingClientRect().bottom - top;
        var y = total > inner ? Math.max(0, Math.min(bottom - inner, total - inner)) : 0;
        track.style.transform = 'translateY(' + (-y) + 'px)';
    };
    var printLine = function (i) {
        var line = lines[i];
        if (!line) return;
        line.classList.remove('is-waiting');
        var text = lineText(i);
        if (text) text.classList.remove('is-pending');
        active = i;
        scrollTo(i);
    };
    var measure = function () {
        if (mobile && mobile.matches) {
            log.style.height = finalHeight() + 'px';
        } else {
            log.style.height = '';
        }
    };
    var reset = function () {
        var i;
        for (i = 0; i < lines.length; i++) {
            lines[i].classList.remove('is-waiting');
            var text = lineText(i);
            if (text) text.classList.toggle('is-pending', i > 0);
        }
        showType('cmd', 0);
        showType('yes', 0);
        showType('pw', 0);
        markType('cmd', 'is-waiting');
        markType('yes', null);
        markType('pw', null);
        card.classList.remove('is-connected', 'is-auth', 'is-fading');
        card.classList.add('is-resetting');
        if (status) status.textContent = 'connecting';
        active = 0;
        measure();
        track.style.transform = 'translateY(0)';
        window.setTimeout(function () {
            card.classList.remove('is-resetting');
        }, 40);
    };
    var restore = function () {
        stop();
        var i;
        for (i = 0; i < lines.length; i++) {
            lines[i].classList.remove('is-waiting');
            var text = lineText(i);
            if (text) text.classList.remove('is-pending');
        }
        markType('cmd', null);
        markType('yes', null);
        markType('pw', null);
        ['cmd', 'yes', 'pw'].forEach(function (key) {
            if (types[key]) types[key].style.removeProperty('--qr-ssh-p');
        });
        card.classList.remove('is-enhanced', 'is-paused', 'is-fading', 'is-auth', 'is-resetting', 'is-switching');
        card.classList.add('is-connected');
        if (status) status.textContent = 'connected';
        log.style.height = '';
        track.style.transform = '';
    };

    var typeEvents = function (key, start, gap) {
        var el = types[key];
        if (!el) return;
        var total = el.querySelector('.qr-ssh__type-text').textContent.length;
        for (var n = 1; n <= total; n++) {
            (function (count) {
                at(start + count * gap, function () {
                    showType(key, count);
                });
            })(n);
        }
    };

    typeEvents('cmd', 300, 55);
    at(300, function () {
        markType('cmd', 'is-typing');
    });
    at(2140, function () {
        markType('cmd', null);
        lines[1].classList.add('is-waiting');
    });
    at(3050, function () {
        printLine(1);
    });
    at(3250, function () {
        printLine(2);
    });
    at(3450, function () {
        printLine(3);
        markType('yes', 'is-waiting');
    });
    at(4650, function () {
        markType('yes', 'is-typing');
    });
    typeEvents('yes', 4650, 90);
    at(4970, function () {
        markType('yes', null);
        lines[4].classList.add('is-waiting');
    });
    at(5550, function () {
        printLine(4);
        markType('pw', 'is-waiting');
    });
    at(5700, function () {
        markType('pw', 'is-typing');
    });
    typeEvents('pw', 5700, 80);
    at(6600, function () {
        markType('pw', null);
        lines[5].classList.add('is-waiting');
        card.classList.add('is-auth');
    });
    at(7200, function () {
        printLine(5);
        card.classList.remove('is-auth');
        card.classList.add('is-connected');
        if (status) status.textContent = 'connected';
    });
    at(7450, function () {
        printLine(6);
    });
    at(7650, function () {
        printLine(7);
    });
    at(7900, function () {
        printLine(8);
    });
    at(8100, function () {
        printLine(9);
    });
    at(8350, function () {
        printLine(10);
    });
    at(8600, function () {
        printLine(11);
    });
    at(8850, function () {
        printLine(12);
    });
    at(9100, function () {
        printLine(13);
    });
    at(11800, function () {
        card.classList.add('is-fading');
    });
    at(12050, function () {
        reset();
        card.classList.remove('is-fading');
    });
    at(cycle, function () {});
    events.sort(function (a, b) {
        return a.at - b.at;
    });

    var schedule = function () {
        if (!running || index >= events.length) return;
        var due = elapsed + (clock() - since);
        window.clearTimeout(timer);
        timer = window.setTimeout(fire, Math.max(0, events[index].at - due));
    };
    var fire = function () {
        if (!running) return;
        var now = clock();
        elapsed += now - since;
        since = now;
        try {
            while (index < events.length && events[index].at <= elapsed) {
                events[index].fn();
                index++;
            }
        } catch (error) {
            stop();
            try { restore(); } catch (ignored) {}
            return;
        }
        if (index >= events.length) {
            elapsed = 0;
            index = 0;
        }
        schedule();
    };
    var stop = function () {
        if (!running) return;
        elapsed += clock() - since;
        running = false;
        window.clearTimeout(timer);
    };
    var play = function () {
        if (running) return;
        since = clock();
        running = true;
        schedule();
    };
    var sync = function () {
        if (!paused && inView && !document.hidden) {
            play();
        } else {
            stop();
        }
    };

    var resizeTimer = 0;
    var start = function () {
        if (!('IntersectionObserver' in window)) return;
        var swap = !!(mobile && mobile.matches);
        if (swap) card.classList.add('is-switching');
        card.classList.add('is-enhanced');
        reset();
        if (swap) {
            window.requestAnimationFrame(function () {
                window.requestAnimationFrame(function () {
                    card.classList.remove('is-switching');
                });
            });
        }
        if (button) {
            button.addEventListener('click', function () {
                paused = !paused;
                card.classList.toggle('is-paused', paused);
                button.setAttribute('aria-pressed', paused ? 'true' : 'false');
                button.setAttribute('aria-label', paused ? '继续终端动画' : '暂停终端动画');
                sync();
            });
        }
        new window.IntersectionObserver(function (entries) {
            inView = !!(entries[0] && entries[0].isIntersecting);
            sync();
        }, { threshold: 0.3 }).observe(card);
        document.addEventListener('visibilitychange', sync);
        window.addEventListener('resize', function () {
            window.clearTimeout(resizeTimer);
            resizeTimer = window.setTimeout(function () {
                if (!card.classList.contains('is-enhanced')) return;
                measure();
                scrollTo(active);
            }, 120);
        }, { passive: true });
        if (reduce && reduce.addEventListener) {
            reduce.addEventListener('change', function () {
                if (reduce.matches) restore();
            });
        }
    };

    try {
        start();
    } catch (error) {
        try { restore(); } catch (ignored) {}
    }
})();
