const assert = require('node:assert/strict');

// Mirrors tests/E2E/admin-sweep.cjs: only an Error whose name AND message both carry the
// RouteCancel identity is tolerated, so a minified single-letter or an impostor still fails.
function isRouteCancelError(error) {
    return Boolean(error) && typeof error === 'object'
        && error.name === 'RouteCancel' && /^RouteCancel: /.test(error.message || '');
}

// Chrome reports the same uncaught rejection once more through the console.
function isRouteCancelConsole(text) {
    return String(text).startsWith('RouteCancel: ');
}
function observe(context, origin) {
    const violations = [], responses = [], tasks = [], pending = new Set(), expected = [], businessSuccess = [];
    let step = 'startup';
    const pages = new Set();
    const inspectPage = page => {
        if (pages.has(page)) return;
        pages.add(page);
        page.on('pageerror', error => {
            // RouteCancel is the router's own "the navigation made this request moot" signal.
            // app/request.js rejects with a named Error, and the SPA leaves it uncaught by
            // design, so it must not be counted against a page; every other uncaught error is.
            if (isRouteCancelError(error)) return;
            violations.push({step, kind: 'pageerror', name: error.name, message: error.message, stack: error.stack});
        });
        page.on('console', message => {
            if (message.type() !== 'error') return;
            if (isRouteCancelConsole(message.text())) return;
            violations.push({step, kind: 'console.error', message: message.text()});
        });
        page.on('requestfailed', request => {
            if (!/ERR_ABORTED/.test(request.failure()?.errorText || '')) violations.push({step, kind: 'requestfailed', url: request.url(), message: request.failure()?.errorText});
        });
    };
    context.on('page', inspectPage);
    context.on('response', response => {
        const operation = (async () => {
            const url = new URL(response.url());
            if (url.origin !== origin) return;
            const method = response.request().method();
            const record = {step, method, path: url.pathname, http: response.status()};
            if ((response.headers()['content-type'] || '').includes('application/json')) {
                const data = await response.json().catch(() => null);
                if (data && Object.hasOwn(data, 'status')) record.business = data.status;
            }
            responses.push(record);
            const accepted = record.http === 200 && businessSuccess.some(rule => rule.method === method
                && rule.path === url.pathname && rule.statuses.includes(record.business));
            const fails = record.http >= 400 || (Object.hasOwn(record, 'business') && ![200, '200', 'success', 'ok'].includes(record.business) && !accepted);
            if (!fails) return;
            const allowance = expected.find(rule => rule.remaining > 0 && rule.method === method && rule.path === url.pathname
                && (rule.http === undefined || rule.http === record.http) && (rule.business === undefined || rule.business === record.business));
            if (allowance) allowance.remaining--;
            else violations.push({...record, kind: 'response'});
        })();
        pending.add(operation);operation.finally(() => pending.delete(operation));
    });
    return {
        violations, responses, tasks,
        step(name) {step = name;},
        async checkpoint(page) {
            const entries = await page.evaluate(() => (window.__e2eLongTasks || []).splice(0));
            tasks.push({step, entries});
            for (const entry of entries) if (entry.duration > 1000) violations.push({step, kind: 'longtask', ...entry});
        },
        expect(rule) {expected.push({...rule, remaining: rule.count ?? 1});},
        acceptBusiness(rule) {businessSuccess.push(rule);},
        async install() {
            await context.addInitScript(() => {
                window.__e2eLongTasks = [];
                window.__e2eRejections = [];
                window.addEventListener('unhandledrejection', event => {
                    window.__e2eRejections.push({message: event.reason?.message, stack: event.reason?.stack,
                        cancelled: event.reason?.__CANCEL__, name: event.reason?.constructor?.name});
                });
                if (window.PerformanceObserver && PerformanceObserver.supportedEntryTypes.includes('longtask')) {
                    new PerformanceObserver(list => window.__e2eLongTasks.push(...list.getEntries().map(({startTime, duration}) => ({startTime, duration})))).observe({type: 'longtask', buffered: true});
                }
            });
            await context.route('**/*', route => {
                if (new URL(route.request().url()).origin === origin || route.request().url().startsWith('data:')) return route.continue();
                violations.push({step, kind: 'external-network', url: route.request().url()});
                return route.abort();
            });
        },
        async assertClean() {
            await Promise.all([...pending]);
            assert.deepEqual(violations, [], 'Unexpected browser/HTTP/business failures');
            assert.ok(expected.every(rule => rule.remaining === 0), 'An expected negative response was not observed');
        },
    };
}
module.exports = {observe};
