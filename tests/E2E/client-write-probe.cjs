// Client-area write probe: send a minimal payload to client-area POST/PUT/DELETE
// routes through a real logged-in client against real PHP + isolated MySQL 5.7.
//
// Same contract as admin-write-probe.cjs: the failure we guard against is an
// HTTP 500 (PHP 8 warning promoted by the global handler) on an omitted key,
// not a business 400/406, which is a legitimate refusal.
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const {parseArgs} = require('node:util');
const {chromium} = require('../../resources/admin/node_modules/playwright');
const {createApplication, invoke} = require('./support/application.cjs');

// Routes that authenticate, redirect or log out change the session the probe needs;
// routes that only accept multipart uploads cannot be exercised by a JSON body.
const SKIP = new Set([
    '/login', '/logout', '/logOut', '/mobile_login', '/login_pass_email', '/login_pass_phone',
    '/login_send', '/login_sms_reminder', '/login_email_reminder', '/pwreset', '/register',
    '/register_email', '/register_phone', '/register_email_send', '/register_phone_send',
    '/reset_email', '/reset_phone', '/reset_email_send', '/reset_phone_send', '/remind_send',
    '/remind_email_send', '/second_verify_send', '/login/second_verify_send',
    '/bind_phone_code', '/bind_phone_change', '/bind_phone_handle', '/bind_phone',
    '/bind_email', '/bind_email_handle', '/change_email', '/change_email_handle',
    '/oauth/bind_email_send', '/oauth/bind_login_email', '/oauth/bind_login_phone', '/oauth/bind_phone_send',
    '/home/upload_file', '/upload_image', '/uploads', '/upload',
]);

async function clientWriteRoutes(app) {
    const out = await invoke(app.env.APP_PHP, ['artisan', 'route:list', '--except-vendor', '--json'], {cwd: app.root, env: app.env});
    return JSON.parse(out)
        .filter(row => /^(?!admin\/|api\/|openapi\/)/.test(row.uri))
        .filter(row => /POST|PUT|DELETE|PATCH/.test(row.method))
        .filter(row => (row.middleware || []).includes('user.check') || (row.middleware || []).includes('zjmf.check'))
        .map(row => {
            const method = row.method.split('|').find(verb => ['POST', 'PUT', 'DELETE', 'PATCH'].includes(verb));
            return {method, uri: '/' + row.uri.replace(/\{[^}]+\}/g, '1'), action: row.action};
        })
        .filter(row => !SKIP.has(row.uri.replace(/\/1(?=\/|$)/g, '')));
}

async function main() {
    const {values} = parseArgs({options: {candidate: {type: 'string'}, output: {type: 'string'}, limit: {type: 'string'}}});
    const output = path.resolve(values.output || 'output/playwright/client-write-probe-' + Date.now());
    fs.mkdirSync(output, {recursive: true});
    assert.equal(fs.readdirSync(output).length, 0, 'Use an empty artifact directory');
    const app = await createApplication({candidate: values.candidate, output});
    const save = (name, data) => fs.writeFileSync(path.join(output, name + '.json'), JSON.stringify(data, null, 2));
    let browser, context, page;
    try {
        const fixture = await app.scenario('home', {step: 'seed', password: app.password});
        const routes = await clientWriteRoutes(app);
        browser = await chromium.launch({executablePath: process.env.PLAYWRIGHT_CHROMIUM_EXECUTABLE});
        context = await browser.newContext({viewport: {width: 1440, height: 1000}});
        page = await context.newPage();
        page.setDefaultTimeout(20000);
        await page.goto(app.url + '/login');
        await page.locator('#emailInp').waitFor({state: 'visible'});
        await page.locator('#emailInp').fill(fixture.email);
        await page.locator('#emailPwdInp').fill(app.password);
        await Promise.all([
            page.waitForURL(url => url.pathname === '/clientarea', {timeout: 30000}),
            page.locator('#email form button[type=submit]').click(),
        ]);
        await page.waitForLoadState('networkidle');

        const call = async (method, url) => page.evaluate(async ({method, url}) => {
            const xsrf = decodeURIComponent((document.cookie.match(/XSRF-TOKEN=([^;]+)/) || [])[1] || '');
            const response = await fetch(url, {method, headers: {'Content-Type': 'application/json', Accept: 'application/json', 'X-XSRF-TOKEN': xsrf}, body: method === 'GET' ? undefined : '{}'});
            const text = await response.text();
            let json = null;
            try { json = JSON.parse(text); } catch {}
            return {status: response.status, json, text: text.slice(0, 200)};
        }, {method, url});

        const results = [];
        const limit = Number(values.limit) || 0;
        for (const route of limit ? routes.slice(0, limit) : routes) {
            let response;
            try { response = await call(route.method, route.uri); }
            catch (error) { response = {status: -1, text: String(error).slice(0, 200)}; }
            results.push({method: route.method, uri: route.uri, action: route.action,
                status: response.status, business: response.json?.status ?? null,
                message: response.json?.msg ?? null, text: response.status === 500 ? response.text : null});
        }

        const runtimeIssues = app.runtimeIssues();
        const serverErrors = results.filter(row => row.status === 500);
        save('probe', {total: results.length, server_errors: serverErrors.length, runtime_issues: runtimeIssues, results});
        console.log(`client write probe: ${results.length} routes, ${serverErrors.length} HTTP 500, ${runtimeIssues.length} PHP runtime issues`);
        assert.deepEqual(runtimeIssues, [], 'Client write routes must not log PHP warnings');
    } finally {
        try {await context?.close(); await browser?.close();} finally {await app.close();}
    }
}

if (require.main === module) main().catch(error => {console.error(error); process.exitCode = 1;});