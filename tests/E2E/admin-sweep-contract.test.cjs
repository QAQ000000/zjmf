const assert = require('node:assert/strict');
const {test} = require('node:test');
const {sweepRoutes, routeQuery, routeExpectation, responseProblem, expectedRefusals, refusalsComplete, isExpectedRefusal, renderedTarget, observeRequests, waitForTargetPage} = require('./support/admin-sweep-contract.cjs');
const {inspectBaseline, flattenRoutes} = require('../../resources/admin/tools/webpack-inventory.cjs');
const path = require('node:path');

test('compiled sweep includes the extension route omitted by the original manifest', () => {
    const routes = sweepRoutes(flattenRoutes(inspectBaseline(path.resolve(__dirname, '../../public/admin')).routes));
    assert.ok(routes.some(route => route.fullPath === '/upstream-expiry-monitor'));
    assert.equal(new Set(routes.map(route => route.fullPath)).size, routes.length);
});

test('every customer tab receives the id its real view reads, with a separate host id', () => {
    const seed = {client_id: 2, host_id: 91001};
    for (const route of ['/customer-view', '/customer-view/invoice', '/customer-view/product-innerpage']) {
        const query = new URLSearchParams(routeQuery(route, seed));
        assert.equal(query.get('id'), '2');
        assert.equal(query.has('uid'), false);
        assert.equal(query.get('hid'), route.endsWith('product-innerpage') ? '91001' : null);
    }
});

test('HTTP 200 with a business failure cannot pass the route sweep', () => {
    assert.equal(responseProblem({http: 200, business: 400}), 'business 400');
    assert.equal(responseProblem({http: 200, business: 406}), 'business 406');
    assert.equal(responseProblem({http: 401, business: 200}), 'HTTP 401');
    assert.equal(responseProblem({http: 200, business: 200}), null);
});

test('only declared router redirects and the update-page missing-param guard change the expected path', () => {
    assert.equal(routeExpectation({fullPath: '/system-updata'}).path, '/home-page');
    assert.equal(routeExpectation({fullPath: '/system-updata'}).kind, 'guard-redirect');
    assert.equal(routeExpectation({fullPath: '/', redirect: 'home-page'}).path, '/home-page');
    assert.equal(routeExpectation({fullPath: '/customer-list'}).path, '/customer-list');
});

test('linked billing, mail and configuration pages receive their real source identifiers', () => {
    const seed = {client_id: 2, product_id: 9001, email_log_id: 99402, email_template_id: 99401, dcim_server_id: 9102, upstream_id: 9103};
    assert.equal(new URLSearchParams(routeQuery('/balance-details1', seed)).get('id'), '2');
    assert.equal(new URLSearchParams(routeQuery('/email-log-detail1', seed)).get('id'), '99402');
    assert.equal(new URLSearchParams(routeQuery('/senior-config', seed)).get('id'), '9001');
    assert.equal(new URLSearchParams(routeQuery('/email-edit', seed)).get('id'), '99401');
    assert.equal(new URLSearchParams(routeQuery('/dcim-view', seed)).get('id'), '9102');
    assert.equal(new URLSearchParams(routeQuery('/configure-edit', seed)).get('id'), '9103');
});

test('each unavailable resource-pool page must produce exactly its declared requests, with no missing or duplicate refusal', () => {
    const route = '/order-management-list';
    const records = expectedRefusals(route);
    assert.equal(records.length, 2);
    assert.equal(refusalsComplete(route, records), true);
    assert.equal(refusalsComplete(route, []), false);
    assert.equal(refusalsComplete(route, records.slice(0, 1)), false);
    assert.equal(refusalsComplete(route, [records[0], records[0]]), false);
    assert.equal(refusalsComplete('/refund-detail', records), false);
    assert.equal(refusalsComplete('/home-page', []), true);
});

test('the unconfigured resource-pool refusal cannot excuse another route, method, code or error', () => {
    const record = {path: '/admin/agent/token', method: 'POST', http: 200,
        business: 400, message: '请配置有效的 HTTPS 资源池地址并重新保存账号'};
    assert.equal(isExpectedRefusal('/resource-pool-shop', record), true);
    assert.equal(isExpectedRefusal('/home-page', record), false);
    for (const patch of [{path: '/admin/other'}, {method: 'GET'}, {http: 500}, {business: 405}, {message: 'Other error'}]) {
        assert.equal(isExpectedRefusal('/resource-pool-shop', {...record, ...patch}), false);
    }
});

test('a mounted layout or wrong route cannot stand in for the target component', () => {
    assert.equal(renderedTarget({path: '/customer-view', mounted: true, textLength: 100}, '/customer-view/invoice'), false);
    assert.equal(renderedTarget({path: '/customer-view/invoice', mounted: false, textLength: 100}, '/customer-view/invoice'), false);
    assert.equal(renderedTarget({path: '/customer-view/invoice', mounted: true, textLength: 100}, '/customer-view/invoice'), true);
    assert.equal(renderedTarget({path: '/email-preview', mounted: true, textLength: 0}, '/email-preview'), false);
    assert.equal(renderedTarget({path: '/email-preview', mounted: true, textLength: 0}, '/email-preview', true), true);
    assert.equal(renderedTarget({path: '/404', mounted: true, textLength: 0}, '/email-preview', true), false);
});

test('errors from requests issued after the target mounts remain inside the observation window', async () => {
    const http = require('node:http');
    const {chromium} = require('../../resources/admin/node_modules/playwright');
    const server = http.createServer((request, response) => {
        if (request.url === '/late-api') {
            setTimeout(() => {
                response.writeHead(200, {'Content-Type': 'application/json'});
                response.end(JSON.stringify({status: 400, msg: 'injected late business failure'}));
            }, 700);
        } else {
            response.writeHead(200, {'Content-Type': 'text/html'});
            response.end(`<div id="app"></div><script>
                setTimeout(() => {
                    const app = document.getElementById('app');app.textContent = 'Target title';
                    app.__vue__ = {$router: {currentRoute: {path: '/target', matched: [{instances: {default: {$el: app}}}]}}};
                    fetch('/late-api');
                }, 700);
            </script>`);
        }
    });
    await new Promise(resolve => server.listen(0, '127.0.0.1', resolve));
    let browser;
    try {
        browser = await chromium.launch({executablePath: process.env.PLAYWRIGHT_CHROMIUM_EXECUTABLE});
        const page = await browser.newPage();
        const requests = observeRequests(page);
        const pending = [];
        const problems = [];
        const listen = response => {
            if (response.url().endsWith('/late-api')) pending.push(response.json().then(body => {
                problems.push(responseProblem({http: response.status(), business: body.status}));
            }));
        };
        page.on('response', listen);
        await page.goto(`http://127.0.0.1:${server.address().port}`, {waitUntil: 'domcontentloaded'});
        // The first idle interval finishes before this target mounts and issues its API call.
        await page.waitForLoadState('networkidle');
        await waitForTargetPage(page, requests, '/target');
        page.off('response', listen);
        requests.close();
        await Promise.all(pending);
        assert.deepEqual(problems, ['business 400']);
    } finally {
        await browser?.close();
        await new Promise(resolve => server.close(resolve));
    }
});
