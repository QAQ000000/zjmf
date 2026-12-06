const assert = require('node:assert/strict');
const http = require('node:http');
const {test} = require('node:test');
const {chromium} = require('../../resources/admin/node_modules/playwright');
const {observe} = require('./support/browser-guard.cjs');
test('browser guard rejects real JS/console/HTTP/business failures and consumes exact negative allowances', async () => {
    const server = http.createServer((request, response) => {
        if (request.url === '/business') {response.setHeader('Content-Type', 'application/json');return response.end('{"status":400}');}
        if (request.url === '/check_order') {response.setHeader('Content-Type', 'application/json');return response.end('{"status":1001}');}
        if (request.url === '/server') {response.writeHead(500);return response.end('Injected server error');}
        response.setHeader('Content-Type', 'text/html');response.end('<html><body>Guard probe</body></html>');
    });
    await new Promise(resolve => server.listen(0, '127.0.0.1', resolve));
    const origin = `http://127.0.0.1:${server.address().port}`;
    let browser;
    try {
        browser = await chromium.launch({executablePath: process.env.PLAYWRIGHT_CHROMIUM_EXECUTABLE});
        const context = await browser.newContext();
        const guard = observe(context, origin);await guard.install();
        const page = await context.newPage();await page.goto(origin);
        const error = page.waitForEvent('pageerror');
        await page.evaluate(async () => {
            console.error('Injected console error');
            setTimeout(() => {throw new Error('Injected uncaught exception');}, 0);
            await fetch('/business');await fetch('/server');
        });
        await error;await page.waitForLoadState('networkidle');
        await assert.rejects(guard.assertClean(), /Unexpected browser\/HTTP\/business failures/);
        assert.ok(guard.violations.some(row => row.kind === 'pageerror'));
        assert.ok(guard.violations.some(row => row.kind === 'console.error'));
        assert.ok(guard.violations.some(row => row.http === 500));
        assert.ok(guard.violations.some(row => row.http === 200 && row.business === 400));
        await context.close();
        const allowedContext = await browser.newContext();
        const allowed = observe(allowedContext, origin);await allowed.install();
        allowed.expect({method: 'GET', path: '/business', http: 200, business: 400, count: 1});
        const allowedPage = await allowedContext.newPage();await allowedPage.goto(origin);
        await allowedPage.evaluate(() => fetch('/business').then(response => response.json()));
        await allowed.assertClean();
        allowed.expect({method: 'POST', path: '/not-executed', business: 400});
        await assert.rejects(allowed.assertClean(), /expected negative response was not observed/);
        await allowedContext.close();
        const pollingContext = await browser.newContext();
        const polling = observe(pollingContext, origin);await polling.install();
        polling.acceptBusiness({method: 'POST', path: '/check_order', statuses: [1000, 1001]});
        const pollingPage = await pollingContext.newPage();await pollingPage.goto(origin);
        await pollingPage.evaluate(() => fetch('/check_order', {method: 'POST'}).then(response => response.json()));
        await polling.assertClean();
        await pollingPage.evaluate(() => fetch('/check_order').then(response => response.json()));
        await assert.rejects(polling.assertClean(), /Unexpected browser\/HTTP\/business failures/);
        assert.ok(polling.violations.some(row => row.method === 'GET' && row.business === 1001));
        await pollingContext.close();
    } finally {
        await browser?.close();await new Promise(resolve => server.close(resolve));
    }
});
