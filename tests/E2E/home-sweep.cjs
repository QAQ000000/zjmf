// Front-end sweep: opens every public and client-area page against real PHP + MySQL 5.7,
// twice: once as a guest and once as a logged-in client.
//
// Unlike the admin sweep, the front end answers many failures with a 302 back to the
// previous page or a rendered .alert-danger rather than a 4xx, so those are failures too.
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const {parseArgs} = require('node:util');
const {chromium} = require('../../resources/admin/node_modules/playwright');
const {createApplication} = require('./support/application.cjs');

const repo = path.resolve(__dirname, '../..');

// Pages reachable without a session. Everything else needs a logged-in client.
const PUBLIC_PAGES = ['/', '/login', '/register', '/pwreset', '/news', '/knowledgebase', '/knowledgebase/aliases'];

// Client-area and cart routes opened as the seeded client. `query` supplies the record
// each detail page needs; `optional` marks pages whose main area is legitimately sparse.
const CLIENT_PAGES = [
    ['/clientarea', ''],
    ['/details', ''],
    ['/security', ''],
    ['/verified', ''],
    ['/bind', ''],
    ['/message', ''],
    ['/systemlog', ''],
    ['/loginlog', ''],
    ['/apilog', ''],
    ['/apimanage', ''],
    ['/service', ''],
    ['/servicedetail', 'id=91001'],
    ['/contract', ''],
    ['/contracthost', ''],
    ['/billing', ''],
    ['/combinebilling', ''],
    ['/viewbilling', 'id=93001'],
    ['/transaction', ''],
    ['/addfunds', ''],
    ['/credit', ''],
    ['/creditdetail', ''],
    ['/invoicelist', ''],
    ['/invoicecompany', ''],
    ['/invoiceaddress', ''],
    ['/supporttickets', ''],
    ['/submitticket', ''],
    ['/viewticket', 'id=98001'],
    ['/downloads', ''],
    ['/affiliates', ''],
    ['/cart', ''],
    ['/cart?action=viewcart', ''],
    ['/cart?action=configureproduct&pid=9001', ''],
];

// Retired or intentionally dead entries: opening them must not be treated as a page.
const EXPECTED_GONE = new Set(['/apps', '/appincome', '/apptransaction', '/applog']);

// A guest must never see these; the guard checks the redirect target instead.
const GUARDED = ['/clientarea', '/service', '/billing', '/supporttickets', '/details'];

// `.alert-danger` is the theme's generic message box: addfunds uses it for a balance-limit
// notice and servicedetail for a shutdown warning, so it cannot be a failure signal on its
// own. Failures are detected through HTTP status, page errors, console errors, request
// failures and PHP logs instead; only Blade's maintenance/error screens are matched here.
const ERROR_ALERTS = ['body > .exception', '.error-page', '.alert-error'];

async function main() {
    const {values} = parseArgs({options: {candidate: {type: 'string'}, output: {type: 'string'}}});
    const output = path.resolve(values.output || 'output/playwright/home-sweep-' + Date.now());
    fs.mkdirSync(output, {recursive: true});
    assert.equal(fs.readdirSync(output).length, 0, 'Use an empty artifact directory to avoid stale Pass results');

    const app = await createApplication({candidate: values.candidate, output, frontend: true});
    const seed = await app.scenario('home', {step: 'seed', password: app.password});
    fs.writeFileSync(path.join(output, 'seed.json'), JSON.stringify(seed, null, 2));

    const results = [];
    const save = (name, data) => fs.writeFileSync(path.join(output, name + '.json'), JSON.stringify(data, null, 2));
    let browser, context, page;
    try {
        browser = await chromium.launch({executablePath: process.env.PLAYWRIGHT_CHROMIUM_EXECUTABLE});

        const visit = async (target, {client, expect404 = false}) => {
            const record = {page: target, client, ok: true, http: [], pageerrors: [], consoleerrors: [],
                requestfailed: [], redirects: [], alerts: [], title: '', mainLength: 0, finalUrl: ''};
            const onPageError = error => {
                // The front end uses the same RouteCancel identity as the admin SPA.
                if (error.name === 'RouteCancel') return;
                record.pageerrors.push(error.stack || error.message);
            };
            const onConsole = message => {
                if (message.type() !== 'error') return;
                const text = message.text();
                if (text.startsWith('RouteCancel: ')) return;
                // Answering 404 is the correct behaviour for a retired route; Chrome still
                // logs the failed resource, so it is not counted against that check.
                if (expect404 && /status of 404/.test(text)) return;
                record.consoleerrors.push(text);
            };
            const onResponse = response => {
                const url = new URL(response.url());
                if (url.origin !== app.url) return;
                if (response.status() >= 400) record.http.push({status: response.status(), path: url.pathname});
            };
            const onFailed = request => {
                if (/ERR_ABORTED/.test(request.failure()?.errorText || '')) return;
                record.requestfailed.push({path: new URL(request.url()).pathname, error: request.failure()?.errorText});
            };
            const onNav = frame => {
                if (frame !== page.mainFrame()) return;
                record.redirects.push(new URL(frame.url()).pathname);
            };
            page.on('pageerror', onPageError);
            page.on('console', onConsole);
            page.on('response', onResponse);
            page.on('requestfailed', onFailed);
            page.on('framenavigated', onNav);
            try {
                await page.goto(app.url + target, {waitUntil: 'domcontentloaded', timeout: 20000});
                await page.waitForLoadState('networkidle', {timeout: 10000}).catch(() => {});
                await page.waitForTimeout(300);
                record.finalUrl = new URL(page.url()).pathname;
                record.title = (await page.title().catch(() => '')) || '';
                record.mainLength = (await page.locator('body').innerText().catch(() => '')).trim().length;
                for (const selector of ERROR_ALERTS) {
                    const visible = await page.locator(selector).count().catch(() => 0);
                    if (visible > 0) record.alerts.push(selector);
                }
            } catch (error) {
                record.pageerrors.push('navigation: ' + error.message);
            } finally {
                page.off('pageerror', onPageError);
                page.off('console', onConsole);
                page.off('response', onResponse);
                page.off('requestfailed', onFailed);
                page.off('framenavigated', onNav);
            }
            // A redirect back to /login for a client page means the session was rejected;
            // any rendered error alert means the page answered with a business failure.
            record.loginBounce = client && record.finalUrl === '/login';
            // A retired route is expected to answer 404; its own check below decides pass.
            const statuses = record.http.map(row => row.status);
            const httpOk = expect404 ? (statuses.length === 1 && statuses[0] === 404) : record.http.length === 0;
            record.ok = record.pageerrors.length === 0 && record.consoleerrors.length === 0
                && httpOk && record.requestfailed.length === 0
                && record.alerts.length === 0 && !record.loginBounce
                && (expect404 || record.mainLength > 0);
            results.push(record);
            return record;
        };

        // ---- Guest round -------------------------------------------------------
        context = await browser.newContext({viewport: {width: 1440, height: 1000}});
        page = await context.newPage();
        page.setDefaultTimeout(20000);
        for (const target of PUBLIC_PAGES) {
            const record = await visit(target, {client: false});
            if (!record.ok) console.log('FAIL guest ' + target + ' ' + describe(record));
        }
        // Guarded pages must send a guest away instead of rendering the page.
        for (const target of GUARDED) {
            const record = await visit(target, {client: false});
            const bounced = record.redirects.includes('/login') || record.finalUrl === '/login';
            if (!bounced) {
                record.ok = false;
                record.pageerrors.push('guest reached a guarded page without being sent to /login');
                console.log('FAIL guest-guard ' + target + ' ' + describe(record));
            }
        }
        await context.close();

        // ---- Client round ------------------------------------------------------
        context = await browser.newContext({viewport: {width: 1440, height: 1000}});
        page = await context.newPage();
        page.setDefaultTimeout(20000);
        // The seeded configuration keeps phone login off so the email tab is active by
        // default (the template's ?action=email branch reads an unbound $Get variable).
        await page.goto(app.url + '/login');
        await page.locator('#emailInp').waitFor({state: 'visible', timeout: 20000});
        await page.locator('#emailInp').fill(seed.email);
        await page.locator('#emailPwdInp').fill(app.password);
        await Promise.all([
            page.waitForURL(url => url.pathname === '/clientarea', {timeout: 30000}),
            page.locator('#email form button[type=submit]').click(),
        ]);
        await page.waitForLoadState('networkidle');
        for (const [target, query] of CLIENT_PAGES) {
            const url = query ? target + (target.includes('?') ? '&' : '?') + query : target;
            const record = await visit(url, {client: true});
            if (!record.ok) console.log('FAIL client ' + url + ' ' + describe(record));
        }
        // Retired entries must answer 404 (a route left pointing at a removed controller
        // used to answer 500 and log a binding error). Any content or 5xx is a regression.
        for (const target of EXPECTED_GONE) {
            const record = await visit(target, {client: true, expect404: true});
            record.retired = true;
            const statuses = record.http.map(row => row.status);
            const answered404 = statuses.length === 1 && statuses[0] === 404;
            if (!answered404) {
                record.ok = false;
                record.pageerrors.push('retired route must answer 404, saw ' + (statuses.join(',') || 'no status'));
                console.log('FAIL retired ' + target + ' -> ' + (statuses.join(',') || 'no status'));
            }
        }
        await context.close();

        const runtimeIssues = app.runtimeIssues();
        const failed = results.filter(row => !row.ok);
        save('sweep', {total: results.length, passed: results.length - failed.length,
            failed: failed.length, runtime_issues: runtimeIssues, results});
        save('result', {status: failed.length || runtimeIssues.length ? 'Fail' : 'Pass',
            pages: results.length, passed: results.length - failed.length,
            failed: failed.map(row => row.page), runtime_issue_count: runtimeIssues.length,
            real_login: true, real_backend: true, real_mysql: true, seeded_records: seed});
        console.log(`home sweep: ${results.length - failed.length}/${results.length} pages clean, `
            + `${runtimeIssues.length} PHP runtime issues`);
        assert.deepEqual(failed.map(row => row.page), [], 'Front-end pages must render without errors');
        assert.deepEqual(runtimeIssues, [], 'Front-end pages must not log PHP warnings or errors');
    } catch (error) {
        save('failure', {error: error.stack, results: results.filter(row => !row.ok)});
        if (page) {
            await page.screenshot({path: path.join(output, 'failure.png'), fullPage: true}).catch(() => {});
            fs.writeFileSync(path.join(output, 'failure.html'), await page.content().catch(() => ''));
        }
        throw error;
    } finally {
        try {await context?.close(); await browser?.close();} finally {await app.close();}
    }
}

function describe(record) {
    const bits = [];
    if (record.pageerrors.length) bits.push('pageerror=' + record.pageerrors.length);
    if (record.consoleerrors.length) bits.push('console=' + record.consoleerrors.length);
    if (record.http.length) bits.push('http=' + record.http.map(x => x.status + ' ' + x.path).join(','));
    if (record.requestfailed.length) bits.push('reqfail=' + record.requestfailed.length);
    if (record.alerts.length) bits.push('alert=' + record.alerts.join(','));
    if (record.loginBounce) bits.push('login-bounce');
    if (record.mainLength === 0) bits.push('empty-body');
    return bits.join(' ') + (record.finalUrl ? ' -> ' + record.finalUrl : '');
}

if (require.main === module) main().catch(error => {console.error(error); process.exitCode = 1;});
