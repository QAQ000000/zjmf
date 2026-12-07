// Client-area write actions: upgrade/downgrade, host operations, transfer, cancellation,
// contract signing, voucher, withdrawal. Each is driven through the real controller with a
// logged-in client and verified against the database.
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const {parseArgs} = require('node:util');
const {chromium} = require('../../resources/admin/node_modules/playwright');
const {createApplication} = require('./support/application.cjs');
const {observe} = require('./support/browser-guard.cjs');

async function main() {
    const {values} = parseArgs({options: {candidate: {type: 'string'}, output: {type: 'string'}}});
    const output = path.resolve(values.output || 'output/playwright/client-write-' + Date.now());
    fs.mkdirSync(output, {recursive: true});
    assert.equal(fs.readdirSync(output).length, 0, 'Use an empty artifact directory');
    const app = await createApplication({candidate: values.candidate, output, frontend: true});
    let browser, context, page, guard;
    const save = (name, data) => fs.writeFileSync(path.join(output, name + '.json'), JSON.stringify(data, null, 2));
    const steps = [];
    const record = (name, ok, detail) => {
        steps.push({name, ok, detail});
        console.log(`${ok ? 'ok  ' : 'FAIL'} ${name}${detail ? ' — ' + JSON.stringify(detail).slice(0, 160) : ''}`);
    };
    try {
        const fixture = await app.scenario('home', {step: 'seed', password: app.password});
        await app.scenario('home', {step: 'prepare-writes'});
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

        const post = async (url, body) => page.evaluate(async ({url, body}) => {
            const xsrf = decodeURIComponent((document.cookie.match(/XSRF-TOKEN=([^;]+)/) || [])[1] || '');
            const response = await fetch(url, {
                method: 'POST',
                headers: {'Content-Type': 'application/json', Accept: 'application/json', 'X-XSRF-TOKEN': xsrf},
                body: JSON.stringify(body),
            });
            const text = await response.text();
            let json = null;
            try { json = JSON.parse(text); } catch {}
            return {status: response.status, json, text: text.slice(0, 200)};
        }, {url, body});

        const state = step => app.scenario('home', {step, host_id: fixture.host_id});

        // ---- Host remark: a plain write with an observable effect -------------
        guard.step('host remark is stored');
        const remark = await post('/host/remark', {id: fixture.host_id, remark: 'sweep remark'});
        save('remark', remark);
        const afterRemark = await state('host-state');
        record('host/remark stored', String(afterRemark.remark) === 'sweep remark',
            {business: remark.json?.status, remark: afterRemark.remark});

        // ---- Auto renew toggle ------------------------------------------------
        guard.step('auto renew toggles');
        // The endpoint reads `hostid`, not `id`.
        const renew = await post('/host/autorenew', {hostid: fixture.host_id, initiative_renew: 1});
        save('autorenew', renew);
        const afterRenew = await state('host-state');
        record('host/autorenew persisted', Number(afterRenew.initiative_renew) === 1,
            {business: renew.json?.status, value: afterRenew.initiative_renew});

        // ---- Upgrade: quote then create an unpaid upgrade invoice -------------
        guard.step('product upgrade quote and checkout');
        const upgradeQuote = await post('/upgrade/upgrade_product_post', {
            hid: fixture.host_id, pid: fixture.onetime_product_id, billingcycle: 'onetime', currencyid: 1,
        });
        save('upgrade-quote', upgradeQuote);
        record('upgrade/upgrade_product_post accepted', Number(renewQuoteStatus(upgradeQuote)) === 200,
            {business: upgradeQuote.json?.status});

        const upgradeCheckout = await post('/upgrade/checkout_upgrade_product', {hid: fixture.host_id});
        save('upgrade-checkout', upgradeCheckout);
        const afterUpgrade = await state('upgrade-state');
        record('upgrade creates an unpaid invoice', afterUpgrade.upgrade_invoice > 0,
            {business: upgradeCheckout.json?.status, invoice: afterUpgrade.upgrade_invoice});

        // ---- Cancellation request and withdrawal ------------------------------
        guard.step('cancellation request and withdrawal');
        const cancel = await post('/host/cancel', {id: fixture.host_id, type: 'Endofbilling', reason: 'sweep'});
        save('cancel', cancel);
        const afterCancel = await state('host-state');
        record('host/cancel recorded', afterCancel.cancel_open === 1,
            {business: cancel.json?.status, open: afterCancel.cancel_open});

        // ---- Transfer request must refuse a non-existent recipient ------------
        // Each refusal below is the assertion itself, so declare it exactly once before the
        // request is issued (the guard requires the allowance to exist up front).
        guard.expect({method: 'POST', path: '/host/transfer', business: 406, count: 1});
        guard.step('transfer refuses an unknown recipient');
        const transfer = await post('/host/transfer', {hostid: fixture.host_id, uid: 999999});
        save('transfer', transfer);
        record('host/transfer refuses unknown uid', Number(transfer.json?.status) !== 200,
            {business: transfer.json?.status, msg: transfer.json?.msg});

        // ---- Voucher: submitting without required data is a business refusal ---
        guard.expect({method: 'POST', path: '/voucher/voucherpost', business: 400, count: 1});
        guard.step('invoice application refuses incomplete data');
        const voucher = await post('/voucher/voucherpost', {});
        save('voucher', voucher);
        record('voucher/voucherpost refuses empty payload', Number(voucher.json?.status) !== 200,
            {business: voucher.json?.status, msg: voucher.json?.msg});

        // ---- Withdrawal: no affiliate balance must be refused -----------------
        guard.expect({method: 'POST', path: '/withdraw', business: 400, count: 1});
        guard.step('withdrawal refuses an empty balance');
        const withdraw = await post('/withdraw', {amount: '100.00'});
        save('withdraw', withdraw);
        record('withdraw refuses over-balance request', Number(withdraw.json?.status) !== 200,
            {business: withdraw.json?.status, msg: withdraw.json?.msg});

        // ---- Contract: no template configured means a clear refusal -----------
        guard.step('contract post refuses without a template');
        const contract = await post('/contract/contract', {hid: fixture.host_id});
        save('contract', contract);
        record('contract/contract answers a business status', Number.isFinite(Number(contract.json?.status)),
            {business: contract.json?.status, msg: contract.json?.msg});

        const runtimeIssues = app.runtimeIssues();
        const failed = steps.filter(step => !step.ok);
        save('steps', steps);
        save('result', {status: failed.length || runtimeIssues.length ? 'Fail' : 'Pass',
            steps: steps.length, passed: steps.length - failed.length,
            failed: failed.map(step => step.name), runtime_issue_count: runtimeIssues.length,
            runtime_issues: runtimeIssues,
            real_login: true, real_backend: true, real_mysql: true});
        console.log(`client writes: ${steps.length - failed.length}/${steps.length} steps clean, `
            + `${runtimeIssues.length} PHP runtime issues`);
        assert.deepEqual(failed.map(step => step.name), [], 'Client write actions must behave');
        assert.deepEqual(runtimeIssues, [], 'Client write actions must not log PHP warnings');
        await guard.checkpoint(page);await guard.assertClean();
    } catch (error) {
        save('failure', {error: error.stack, steps, responses: guard?.responses, violations: guard?.violations,
            text: await page?.locator('body').innerText().catch(() => '')});
        if (page) await page.screenshot({path: path.join(output, 'failure.png'), fullPage: true}).catch(() => {});
        throw error;
    } finally {
        try {await context?.close(); await browser?.close();} finally {await app.close();}
    }
}

const renewQuoteStatus = response => response.json?.status;

if (require.main === module) main().catch(error => {console.error(error); process.exitCode = 1;});
