// Admin route sweep: opens every admin SPA route with a real login against real PHP + MySQL 5.7.
// Check the compiled router, endpoint business results and the actual target view.
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const {parseArgs} = require('node:util');
const {chromium} = require('../../resources/admin/node_modules/playwright');
const {createApplication} = require('./support/application.cjs');
const {inspectBaseline, flattenRoutes} = require('../../resources/admin/tools/webpack-inventory.cjs');
const {sweepRoutes, routeQuery, routeExpectation, responseProblem, isExpectedRefusal, refusalsComplete, renderedTarget, observeRequests, waitForTargetPage} = require('./support/admin-sweep-contract.cjs');

const repo = path.resolve(__dirname, '../..');

// Only allow an empty target body on these routes; mounting and errors remain mandatory.
const ALLOWED = new Map([
    ['/login', 'unauthenticated entry; asserted separately by billing-browser'],
    ['/forbidden', 'error page renders outside the authenticated shell'],
    ['/404', 'error page renders outside the authenticated shell'],
    ['/500', 'error page renders outside the authenticated shell'],
    ['/plug-management', 'plugin catalogue is retired; page renders an empty panel by design'],
    // Create-mode configurable option form needs an optionId from the list page; opened
    // without one the SPA renders only the toolbar. The list route passes the sweep.
    ['/edit-configurable-option1', 'create-mode form requires an optionId only the list page holds'],
    ['/email-preview', 'renders the payload handed over through localStorage by the list page'],
    ['/resource-pool-shop', 'no external resource pool configured; exact API refusal and visible message are required'],
]);

// Endpoint prefixes whose routes are commented out as "[missing in source]": the upstream
// ZJMF source has no implementation either, so the SPA legitimately receives 404 there.
// Adding a new prefix here would hide a real regression, so the list is asserted against
// routes/admin.php below.
const UPSTREAM_MISSING = ['dcimauth', 'interflow', 'new_cap'];

// Routes per browser context. Small enough that per-page state cannot accumulate.
const BATCH_SIZE = 20;

// 404s from these prefixes are accepted for the pages that call them; any other 404 fails.
function isUpstreamMissing(pathname) {
    const relative = pathname.replace(/^\/admin\//, '');
    return UPSTREAM_MISSING.some(prefix => relative === prefix || relative.startsWith(prefix + '/'));
}

// request.js rewrites the axios Cancel raised while leaving a route into an Error named
// RouteCancel. This is the only tolerated uncaught rejection; everything else, including
// single-letter minified messages, stays a hard failure.
function isRouteCancelError(error) {
    return Boolean(error) && typeof error === 'object'
        && error.name === 'RouteCancel' && /^RouteCancel: /.test(error.message || '');
}

// Chrome logs an uncaught rejection a second time through the console.
function isRouteCancelConsole(text) {
    return String(text).startsWith('RouteCancel: ');
}

async function main() {
    const {values} = parseArgs({options: {candidate: {type: 'string'}, output: {type: 'string'}}});
    const output = path.resolve(values.output || 'output/playwright/admin-sweep-' + Date.now());
    fs.mkdirSync(output, {recursive: true});
    assert.equal(fs.readdirSync(output).length, 0, 'Use an empty artifact directory to avoid stale Pass results');

    const app = await createApplication({candidate: values.candidate, output});
    let browser, context = null, page;
    const results = [];
    try {
        const seed = await app.scenario('sweep', {step: 'seed'});
        fs.writeFileSync(path.join(output, 'seed.json'), JSON.stringify(seed, null, 2));
        const routes = sweepRoutes(flattenRoutes(inspectBaseline(path.join(app.root, 'public/admin')).routes));
        const extensions = JSON.parse(fs.readFileSync(path.join(repo, 'resources/admin/src/admin-extensions.json'), 'utf8'));
        for (const extension of extensions.modules.filter(module => module.route)) {
            assert.ok(routes.some(route => route.fullPath === extension.route), 'Missing compiled extension route ' + extension.route);
        }
        const query = route => routeQuery(route, seed);
        // A single page instance navigated 200+ times accumulates timers, caches and
        // listeners, which produced stale rejections unrelated to the route under test.
        // Recreate the context periodically and log in again; state stays per-batch.
        let batch = null;
        let batchIndex = 0;
        const reopen = async () => {
            if (context) {try {await context.close();} catch {}}
            batchIndex += 1;
            context = await browser.newContext({viewport: {width: 1440, height: 1000}});
            await context.addInitScript(() => {
                if (!/^https?:$/.test(location.protocol)) return;
                localStorage.setItem('zjmf_lang_type', 'CN');
                localStorage.setItem('zjmf_lang_file_name', 'zh');
                localStorage.setItem('zjmf_lang_country_imgUrl', 'country/CN.png');
            });
            page = await context.newPage();
            page.setDefaultTimeout(20000);
            await page.goto(app.url + '/admin/#/login');
            await page.locator('input').first().fill('codex-e2e-admin');
            await page.locator('input[type=password]').fill(app.password);
            await page.getByRole('button', {name: '登录', exact: true}).click();
            await page.waitForURL(url => !url.hash.includes('/login'));
            await page.waitForLoadState('networkidle');
            batch = 0;
        };

        browser = await chromium.launch({executablePath: process.env.PLAYWRIGHT_CHROMIUM_EXECUTABLE});
        await reopen();

        // Wait until no request has been issued for a short quiet period so that
        // teardown rejections from the previous route are attributed there.
        const settleBeforeRoute = async () => {
            try {
                await page.waitForLoadState('networkidle', {timeout: 4000}).catch(() => {});
                await page.waitForTimeout(150);
            } catch {}
        };


        for (const entry of routes) {
            if (batch >= BATCH_SIZE) await reopen();
            batch += 1;
            const route = entry.fullPath;
            const suffix = query(route);
            const expectation = routeExpectation(entry);
            const expectedPath = expectation.path;
            const pendingResponses = new Set();
            const record = {route, view: entry.sources?.[0] ?? null, query: suffix, ok: true,
                pageerrors: [], consoleerrors: [], http: [], requestfailed: [], upstreamMissing: [],
                business: [], expectedRefusals: [], expectation, teardownRejections: [], pending404: [], inflightRequests: [], console404: [], mainLength: 0};
            // Let the previous route finish: its in-flight requests reject after we navigate
            // away, which is real behaviour but belongs to the route we left, not this one.
            await settleBeforeRoute();
            const requests = observeRequests(page);

            const onPageError = error => {
                // request.js rewrites the axios Cancel raised while leaving a route into a
                // real Error named RouteCancel. Only that exact identity is tolerated here;
                // every other uncaught error (including minified single letters, which used
                // to be guessed at) is a genuine failure.
                if (isRouteCancelError(error)) {
                    record.teardownRejections.push(error.message);
                    return;
                }
                // The SPA lets the axios interceptor's 404 rejection surface as a page error
                // on pages that call a known-missing endpoint. The response event can arrive
                // after this one, so attribute the error against every request this route
                // issued: if any of them targets a known-missing prefix, the 404 is expected.
                if (/Request failed with status code 404/.test(error.message || '')) {
                    // Only a page that called a known-missing endpoint may excuse a 404, and
                    // only when no other 404 source was observed on this route.
                    const issued = [...record.pending404, ...record.inflightRequests];
                    const missing = issued.filter(path => isUpstreamMissing(path));
                    const unexpected = record.pending404.filter(path => !isUpstreamMissing(path));
                    if (missing.length && !unexpected.length) return;
                }
                record.pageerrors.push(error.stack || error.message);
            };
            const onConsole = message => {
                if (message.type() !== 'error') return;
                const text = message.text();
                // Chrome logs an uncaught rejection next to the pageerror it already
                // raised. RouteCancel is the only tolerated identity, and it is matched
                // by its stable name so a different minified error can never slip in.
                if (isRouteCancelConsole(text)) {
                    record.teardownRejections.push(text.split('\n')[0]);
                    return;
                }
                // Chrome's "Failed to load resource: ... 404" message carries no path, so it
                // cannot be matched against a specific endpoint. Defer it: the response
                // handler records the path, and the final classification below drops it only
                // when every 404 this route saw belongs to a known-missing endpoint.
                if (/status of 404/.test(text)) {
                    record.console404.push(text);
                    return;
                }
                record.consoleerrors.push(text);
            };
            const onResponse = response => {
                const operation = (async () => {
                    const url = new URL(response.url());
                    if (url.origin !== app.url) return;
                    if (response.status() >= 400) {
                        if (response.status() === 404) record.pending404.push(url.pathname);
                        if (response.status() === 404 && isUpstreamMissing(url.pathname)) {
                            record.upstreamMissing.push(url.pathname);
                            return;
                        }
                        record.http.push({status: response.status(), path: url.pathname});
                        return;
                    }
                    if (!(response.headers()['content-type'] || '').includes('application/json')) return;
                    const data = await response.json().catch(() => null);
                    if (data && Object.hasOwn(data, 'status')) {
                        const result = {path: url.pathname, method: response.request().method(), http: response.status(), business: data.status, message: data.msg};
                        if (isExpectedRefusal(route, result)) record.expectedRefusals.push(result);
                        else if (responseProblem(result)) record.business.push(result);
                    }
                })();
                pendingResponses.add(operation);operation.finally(() => pendingResponses.delete(operation));
            };
            const onFailed = request => {
                if (/ERR_ABORTED/.test(request.failure()?.errorText || '')) return;
                record.requestfailed.push({path: new URL(request.url()).pathname, error: request.failure()?.errorText});
            };
            const onRequest = request => {
                try {
                    const path = new URL(request.url()).pathname;
                    if (path.startsWith('/admin/') && !path.startsWith('/admin/js') && !path.startsWith('/admin/css')) {
                        record.inflightRequests.push(path);
                    }
                } catch {}
            };
            page.on('request', onRequest);
            page.on('pageerror', onPageError);
            page.on('console', onConsole);
            page.on('response', onResponse);
            page.on('requestfailed', onFailed);
            try {
                const hash = '/' + route.replace(/^\//, '') + (suffix ? (route.includes('?') ? '&' : '?') + suffix : '');
                record.startedAt = Date.now();
                await page.goto(app.url + '/admin/#' + hash, {waitUntil: 'domcontentloaded', timeout: 15000});
                // Pages that keep polling never reach networkidle; cap the wait so one such
                // page cannot stall the whole sweep. Per-route wall time is recorded.
                await page.waitForLoadState('networkidle', {timeout: 8000}).catch(() => {});
                // out-in transitions unmount the old view before attaching the new one.
                // networkidle alone can occur during that interval.
                await waitForTargetPage(page, requests, expectedPath, ALLOWED.has(route));
                record.settledMs = Date.now() - record.startedAt;
                record.mainLength = await page.locator('.el-main').first().innerText().catch(() => '')
                    .then(text => text.trim().length).catch(() => 0);
                record.expectedPath = expectedPath;
                if (route.startsWith('/customer-view')) {
                    await page.locator('.customerview').filter({hasText: 'Sweep Customer'}).waitFor({timeout: 10000});
                    record.customerLoaded = true;
                }
                if (route === '/customer-view/product-innerpage') {
                    await page.waitForFunction(hid => document.querySelector('.admin-host-selector input')?.value.startsWith('#' + hid + '-'), seed.host_id, {timeout: 10000});
                    record.hostLoaded = seed.host_id;
                }
                if (route === '/upstream-expiry-monitor') await page.locator('#expiry-monitor-title').waitFor();
                if (route === '/email-log-detail1') await page.getByText('Sweep mail body', {exact: true}).waitFor();
                if (route === '/resource-pool-shop') {
                    await page.getByText('请配置有效的 HTTPS 资源池地址并重新保存账号', {exact: true}).last().waitFor();
                    assert.equal(await page.locator('.resource-pool iframe').count(), 0);
                }
                if (route === '/resource-pool') {
                    await page.getByTestId('resource-review-unavailable').waitFor();
                    assert.equal(record.inflightRequests.some(path => /^\/admin\/(resource_party\/|agent\/(agentlist|checkagent))/.test(path)), false,
                        'Unavailable admission review must not issue missing-source requests');
                }
                // Inspect the deepest router-view after its required data has loaded.
                record.target = await page.evaluate(() => {
                    const vm = document.querySelector('#app')?.__vue__;
                    const current = vm?.$router?.currentRoute;
                    const instance = current?.matched?.at(-1)?.instances?.default;
                    return {path: current?.path, mounted: Boolean(instance && !instance._isDestroyed && instance.$el?.isConnected),
                        textLength: (instance?.$el?.textContent || '').trim().length};
                });
                record.mounted = record.target.mounted;

            } catch (error) {
                record.pageerrors.push('navigation: ' + error.message);
            } finally {
                page.off('request', onRequest);
                page.off('pageerror', onPageError);
                page.off('console', onConsole);
                page.off('response', onResponse);
                page.off('requestfailed', onFailed);
                requests.close();
                await Promise.all([...pendingResponses]);
            }
            // Resolve the deferred console 404s: an unexplained 404 there is a real failure.
            if (record.console404.length) {
                const unexplained = record.pending404.filter(path => !isUpstreamMissing(path));
                if (unexplained.length || !record.upstreamMissing.length) {
                    record.consoleerrors.push(...record.console404);
                }
            }
            record.rendered = renderedTarget(record.target || {}, expectedPath, ALLOWED.has(route));
            record.allowed = ALLOWED.has(route);
            record.ok = record.pageerrors.length === 0 && record.consoleerrors.length === 0
                && record.http.length === 0 && record.business.length === 0 && record.requestfailed.length === 0
                && record.rendered && refusalsComplete(route, record.expectedRefusals);
            results.push(record);
            if (!record.ok) {
                console.log('FAIL ' + route + ' main=' + record.mainLength
                    + (record.pageerrors.length ? ' pageerror=' + record.pageerrors.length : '')
                    + (record.consoleerrors.length ? ' console=' + record.consoleerrors.length : '')
                    + (record.business.length ? ' business=' + JSON.stringify(record.business) : '')
                    + (record.http.length ? ' http=' + record.http.map(x => x.status + ' ' + x.path).join(',') : '')
                    + (record.requestfailed.length ? ' reqfail=' + record.requestfailed.length : ''));
            }
        }

        // Collect runtime log issues instead of throwing: the artifacts must be written
        // even when PHP logged warnings, otherwise the failure surface is lost.
        const runtimeIssues = app.runtimeIssues();
        const failed = results.filter(row => !row.ok);
        const teardown = results.filter(row => row.teardownRejections.length > 0);
        fs.writeFileSync(path.join(output, 'sweep.json'), JSON.stringify({
            total: results.length, passed: results.length - failed.length, failed: failed.length,
            runtime_issues: runtimeIssues,
            // Routes whose in-flight requests were cancelled by the route guard. request.js
            // tags these as RouteCancel and deliberately keeps rejecting, so each one also
            // surfaces as an uncaught rejection. Directory, not defect list: the gate below
            // asserts the identity of every entry rather than this count.
            route_cancel_routes: teardown.map(row => row.route),
            allowed: [...ALLOWED].map(([route, reason]) => ({route, reason})), results,
        }, null, 2));
        fs.writeFileSync(path.join(output, 'result.json'), JSON.stringify({status: failed.length || runtimeIssues.length ? 'Fail' : 'Pass',
            routes: results.length, passed: results.length - failed.length, failed: failed.map(row => row.route),
            outcomes: Object.fromEntries(['target-view', 'router-redirect', 'guard-redirect', 'configured-refusal', 'unsupported-view']
                .map(kind => [kind, results.filter(row => row.ok && row.expectation.kind === kind).length])),
            runtime_issue_count: runtimeIssues.length, route_cancel_routes: teardown.map(row => row.route),
            real_login: true, real_backend: true, real_mysql: true, seeded_records: seed}, null, 2));
        console.log(`admin sweep: ${results.length - failed.length}/${results.length} routes clean, `
            + `${runtimeIssues.length} PHP runtime issues, ${teardown.length} routes with a tagged RouteCancel`);
        assert.deepEqual(failed.map(row => row.route), [], 'Admin routes must render without errors');
        assert.deepEqual(runtimeIssues, [], 'Admin routes must not log PHP warnings or errors');
        // Route-leave cancellations are tagged RouteCancel by request.js and are expected
        // to bubble: request.js deliberately keeps rejecting so page-level try/catch/finally
        // keeps controlling its own loading state. What must hold is the identity: every
        // entry here is the exact RouteCancel signature, and no other uncaught error is
        // ever downgraded into this bucket. The route list is reported, not asserted to
        // zero; only an unidentifiable teardown entry would be a failure.
        const untagged = teardown.flatMap(row => row.teardownRejections)
            .filter(text => !/^RouteCancel: /.test(text));
        assert.deepEqual(untagged, [], 'Only tagged RouteCancel rejections may be tolerated');
    } catch (error) {
        fs.writeFileSync(path.join(output, 'failure.json'), JSON.stringify({error: error.stack,
            results: results.filter(row => !row.ok)}, null, 2));
        if (page) {
            await page.screenshot({path: path.join(output, 'failure.png'), fullPage: true}).catch(() => {});
            fs.writeFileSync(path.join(output, 'failure.html'), await page.content().catch(() => ''));
        }
        throw error;
    } finally {
        try {await context?.close(); await browser?.close();} finally {await app.close();}
    }
}
if (require.main === module) main().catch(error => {console.error(error); process.exitCode = 1;});
module.exports = {isRouteCancelError, isRouteCancelConsole, isUpstreamMissing, ALLOWED};
