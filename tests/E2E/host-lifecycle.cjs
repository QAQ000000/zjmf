// Client host lifecycle loop: /service list -> /servicedetail -> renewal -> cancellation.
//
// Everything goes through the real controllers with the seeded client; no route is stubbed.
// The renewal is verified from the database because the page only redirects to the invoice.
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const {parseArgs} = require('node:util');
const {chromium} = require('../../resources/admin/node_modules/playwright');
const {createApplication} = require('./support/application.cjs');
const {observe} = require('./support/browser-guard.cjs');

async function main() {
    const {values} = parseArgs({options: {candidate: {type: 'string'}, output: {type: 'string'}}});
    const output = path.resolve(values.output || 'output/playwright/host-lifecycle-' + Date.now());
    fs.mkdirSync(output, {recursive: true});
    assert.equal(fs.readdirSync(output).length, 0, 'Use an empty artifact directory');
    const app = await createApplication({candidate: values.candidate, output, frontend: true});
    let browser, context, page, guard;
    const save = (name, data) => fs.writeFileSync(path.join(output, name + '.json'), JSON.stringify(data, null, 2));
    try {
        const fixture = await app.scenario('home', {step: 'seed', password: app.password});
        save('fixture', fixture);
        browser = await chromium.launch({executablePath: process.env.PLAYWRIGHT_CHROMIUM_EXECUTABLE});
        context = await browser.newContext({viewport: {width: 1440, height: 1000}});
        guard = observe(context, app.url);
        await guard.install();
        page = await context.newPage();
        page.setDefaultTimeout(20000);

        guard.step('real client login');
        await page.goto(app.url + '/login');
        await page.locator('#emailInp').waitFor({state: 'visible'});
        await page.locator('#emailInp').fill(fixture.email);
        await page.locator('#emailPwdInp').fill(app.password);
        await Promise.all([
            page.waitForURL(url => url.pathname === '/clientarea', {timeout: 30000}),
            page.locator('#email form button[type=submit]').click(),
        ]);
        await page.waitForLoadState('networkidle');

        guard.step('service list renders the seeded host');
        // /service is server-rendered from HostController::getList(), not fetched by script.
        await page.goto(app.url + '/service');
        await page.waitForLoadState('networkidle');
        const listText = await page.locator('body').innerText();
        save('service-list-text', listText.slice(0, 2000));
        assert.match(listText, /Sweep Monthly|sweep-91001|Sweep One Time/,
            'The rendered list must show a seeded host, saw: ' + listText.replace(/\s+/g, ' ').slice(0, 400));
        // The same payload the page rendered, read through the authenticated endpoint.
        const listJson = await page.evaluate(async () => {
            const response = await fetch('/host/list', {headers: {Accept: 'application/json'}});
            return {status: response.status, body: await response.json().catch(() => null)};
        });
        save('service-list', listJson);
        assert.equal(listJson.status, 200, 'The host list endpoint must answer 200');
        assert.ok((listJson.body?.data?.list || []).length >= 1, 'The host list must contain a seeded host');

        guard.step('host detail renders for the owned host');
        await page.goto(app.url + `/servicedetail?id=${fixture.host_id}`);
        await page.waitForLoadState('networkidle');
        assert.equal(new URL(page.url()).pathname, '/servicedetail', 'The owned host must not be redirected away');
        const detailText = await page.locator('body').innerText();
        assert.match(detailText, /sweep-91001/, 'The detail page must show the host domain');

        guard.step('a foreign host id is refused');
        await page.goto(app.url + '/servicedetail?id=99999999');
        await page.waitForLoadState('networkidle');
        assert.notEqual(new URL(page.url()).pathname, '/servicedetail', 'An unknown host must be redirected');

        guard.step('renewal quote opens for the host');
        await page.goto(app.url + `/servicedetail?id=${fixture.host_id}`);
        await page.waitForLoadState('networkidle');
        const renewTrigger = page.locator('[onclick*="renew"], .renew, [data-action="renew"], a:has-text("续费")').first();
        if (await renewTrigger.count()) {
            await renewTrigger.click().catch(() => null);
            await page.waitForLoadState('networkidle').catch(() => {});
        }
        // The renewal endpoint is the same one the page's own script calls.
        const renewal = await page.evaluate(async hostId => {
            // The renewal endpoint takes `hostid`, not `id`.
            const response = await fetch(`/host/renewpage?hostid=${hostId}`, {headers: {Accept: 'application/json'}});
            return {status: response.status, body: await response.text()};
        }, fixture.host_id);
        save('renewal-quote', renewal);
        assert.equal(renewal.status, 200, 'The renewal quote must answer 200');
        assert.match(renewal.body, /status/, 'The renewal quote must be a jsonrule payload');

        guard.step('renewal creates an invoice and the host is unchanged until payment');
        const created = await app.scenario('home', {step: 'renew', host_id: fixture.host_id});
        save('renewal-created', created);
        assert.ok(created.invoice_id > 0, 'Renewal must create an invoice: ' + JSON.stringify(created));
        assert.equal(created.host_due_before, created.host_due_after,
            'Paying nothing must not advance the due date');

        guard.step('cancellation request is recorded');
        const cancelPage = await page.evaluate(async hostId => {
            // cancelpage reads `id` while renewpage reads `hostid`; keep both accurate.
            const response = await fetch(`/host/cancelpage?id=${hostId}`, {headers: {Accept: 'application/json'}});
            return {status: response.status, body: await response.text()};
        }, fixture.host_id);
        save('cancel-page', cancelPage);
        assert.equal(cancelPage.status, 200, 'The cancellation page must answer 200');

        const cancelled = await app.scenario('home', {step: 'request-cancel', host_id: fixture.host_id});
        save('cancel-requested', cancelled);
        assert.ok(cancelled.reason_id > 0 || cancelled.recorded, 'A cancellation request must be recorded');

        guard.step('the request can be withdrawn');
        const withdrawn = await app.scenario('home', {step: 'withdraw-cancel', host_id: fixture.host_id});
        save('cancel-withdrawn', withdrawn);
        assert.equal(withdrawn.remaining, 0, 'Withdrawing must clear the request');

        guard.step('lifecycle pages stay clean');await guard.checkpoint(page);await guard.assertClean();app.assertRuntimeClean();
        save('browser', {responses: guard.responses, violations: guard.violations, longtasks: guard.tasks});
        save('result', {status: 'Pass', host_id: fixture.host_id, invoice_id: created.invoice_id,
            real_login: true, real_backend: true, real_mysql: true, seeded: fixture});
        console.log('PASS host lifecycle: list → detail → foreign id refused → renewal invoice → cancel request → withdraw');
    } catch (error) {
        save('failure', {error: error.stack, responses: guard?.responses, violations: guard?.violations,
            text: await page?.locator('body').innerText().catch(() => '')});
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
