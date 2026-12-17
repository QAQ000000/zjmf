// Admin write endpoint probe: send a minimal payload to every admin POST/PUT/DELETE
// route through a real administrator session against real PHP + isolated MySQL 5.7.
// The contract exists to catch the class of 500 that a full-payload feature test hides:
// PHP 8 warnings (undefined array key / null offset) promoted by the global handler.
// Business 400/406/5xx-except-500 are legitimate; HTTP 500 and logged PHP warnings are not.
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const {parseArgs} = require('node:util');
const {chromium} = require('../../resources/admin/node_modules/playwright');
const {createApplication, invoke} = require('./support/application.cjs');

async function adminWriteRoutes(app) {
    const out = await invoke(app.env.APP_PHP, ['artisan', 'route:list', '--except-vendor', '--json'], {cwd: app.root, env: app.env});
    const routes = JSON.parse(out);
    return routes.filter(row => row.uri.startsWith('admin/') && /POST|PUT|DELETE|PATCH/.test(row.method))
        .map(row => {
            // Multi-method routes may list GET last; probe the write verb, not the tail.
            const method = row.method.split('|').find(verb => ['POST', 'PUT', 'DELETE', 'PATCH'].includes(verb));
            const uri = '/' + row.uri.replace(/\{[^}]+\}/g, '1');
            return {method, uri, action: row.action};
        });
}

async function main() {
    const {values} = parseArgs({options: {candidate: {type: 'string'}, output: {type: 'string'}, limit: {type: 'string'}}});
    const output = path.resolve(values.output || 'output/playwright/admin-write-probe-' + Date.now());
    fs.mkdirSync(output, {recursive: true});
    assert.equal(fs.readdirSync(output).length, 0, 'Use an empty artifact directory');
    const app = await createApplication({candidate: values.candidate, output});
    const save = (name, data) => fs.writeFileSync(path.join(output, name + '.json'), JSON.stringify(data, null, 2));
    let browser, context, page;
    try {
        await app.scenario('sweep', {step: 'seed'});
        const routes = await adminWriteRoutes(app);
        browser = await chromium.launch({executablePath: process.env.PLAYWRIGHT_CHROMIUM_EXECUTABLE});
        context = await browser.newContext({viewport: {width: 1440, height: 1000}});
        await context.addInitScript(() => {
            if (!/^https?:$/.test(location.protocol)) return;
            localStorage.setItem('zjmf_lang_type', 'CN');
            localStorage.setItem('zjmf_lang_file_name', 'zh');
        });
        page = await context.newPage();
        page.setDefaultTimeout(20000);
        await page.goto(app.url + '/admin/#/login');
        await page.locator('input').first().fill('codex-e2e-admin');
        await page.locator('input[type=password]').fill(app.password);
        await page.getByRole('button', {name: '登录', exact: true}).click();
        await page.waitForURL(url => !url.hash.includes('/login'));
        await page.waitForLoadState('networkidle');
        const call = async (method, url, body) => page.evaluate(async ({method, url, body}) => {
            const xsrf = decodeURIComponent((document.cookie.match(/XSRF-TOKEN=([^;]+)/) || [])[1] || '');
            const response = await fetch(url, {
                method,
                headers: {'Content-Type': 'application/json', Accept: 'application/json', 'X-XSRF-TOKEN': xsrf},
                body: body === undefined ? undefined : JSON.stringify(body),
            });
            const text = await response.text();
            let json = null;
            try { json = JSON.parse(text); } catch {}
            return {status: response.status, json, text: text.slice(0, 300)};
        }, {method, url, body});
        const results = [];
        const limit = Number(values.limit) || 0;
        for (const route of limit ? routes.slice(0, limit) : routes) {
            const response = await call(route.method, route.uri, {});
            const record = {method: route.method, uri: route.uri, action: route.action, status: response.status,
                business: response.json?.status ?? null, message: response.json?.msg ?? null, text: response.status === 500 ? response.text : null};
            results.push(record);
        }
        const runtimeIssues = app.runtimeIssues();
        const serverErrors = results.filter(row => row.status === 500);
        save('probe', {total: results.length, server_errors: serverErrors.length, runtime_issues: runtimeIssues, results});
        console.log(`admin write probe: ${results.length} routes, ${serverErrors.length} HTTP 500, ${runtimeIssues.length} PHP runtime issues`);
        assert.deepEqual(serverErrors.map(row => `${row.method} ${row.uri}`), [], 'Admin write routes must not answer HTTP 500');
        assert.deepEqual(runtimeIssues, [], 'Admin write routes must not log PHP warnings');
    } finally {
        try {await context?.close(); await browser?.close();} finally {await app.close();}
    }
}
if (require.main === module) main().catch(error => {console.error(error); process.exitCode = 1;});
