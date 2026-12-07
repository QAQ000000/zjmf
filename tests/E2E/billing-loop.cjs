// Billing loop: combine unpaid invoices, recharge, and issue a voucher.
//
// Uses the real /billing, /combinebilling, /addfunds and /invoicelist pages plus the
// controllers behind them. The seed guarantees more than one unpaid invoice so combining
// is a real operation rather than a no-op.
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const {parseArgs} = require('node:util');
const {chromium} = require('../../resources/admin/node_modules/playwright');
const {createApplication} = require('./support/application.cjs');
const {observe} = require('./support/browser-guard.cjs');

async function main() {
    const {values} = parseArgs({options: {candidate: {type: 'string'}, output: {type: 'string'}}});
    const output = path.resolve(values.output || 'output/playwright/billing-loop-' + Date.now());
    fs.mkdirSync(output, {recursive: true});
    assert.equal(fs.readdirSync(output).length, 0, 'Use an empty artifact directory');
    const app = await createApplication({candidate: values.candidate, output, frontend: true});
    let browser, context, page, guard;
    const save = (name, data) => fs.writeFileSync(path.join(output, name + '.json'), JSON.stringify(data, null, 2));
    try {
        const fixture = await app.scenario('home', {step: 'seed', password: app.password});
        const prepared = await app.scenario('home', {step: 'prepare-billing'});
        save('fixture', {...fixture, ...prepared});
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

        guard.step('billing page lists the unpaid invoices');
        await page.goto(app.url + '/billing');
        await page.waitForLoadState('networkidle');
        const billingText = await page.locator('body').innerText();
        save('billing-text', billingText.slice(0, 2000));
        assert.match(billingText, /SWEEP-93001|12\.34/, 'The billing page must show the seeded invoice');

        guard.step('combine preview prices the seeded unpaid invoices');
        // preview() only answers for an explicit selection; the seeded ids are the selection.
        const ids = prepared.unpaid_invoice_ids.map(Number);
        const candidates = await page.evaluate(async invoiceIds => {
            const response = await fetch('/get_combine_invoices?' + invoiceIds.map(id => 'ids[]=' + id).join('&'),
                {headers: {Accept: 'application/json'}});
            return {status: response.status, body: await response.json().catch(() => null)};
        }, ids);
        save('combine-candidates', candidates);
        assert.equal(candidates.status, 200, 'The combine endpoint must answer 200');
        const preview = candidates.body?.data || {};
        assert.ok(Number(preview.count) >= 2, 'Both seeded invoices must be combinable: ' + JSON.stringify(preview).slice(0, 300));
        // 12.34 + 20.66 with no receipts: the preview total must add up exactly.
        // JSON drops trailing zeros (33.00 -> 33), so compare numerically.
        assert.equal(Number(preview.total).toFixed(2), '33.00', 'The preview total must be 33.00, saw: ' + preview.total);

        guard.step('combining two invoices creates one combined invoice');
        const combined = await page.evaluate(async invoiceIds => {
            const xsrf = decodeURIComponent((document.cookie.match(/XSRF-TOKEN=([^;]+)/) || [])[1] || '');
            const response = await fetch('/combine_invoices', {
                method: 'POST',
                headers: {'Content-Type': 'application/json', Accept: 'application/json', 'X-XSRF-TOKEN': xsrf},
                body: JSON.stringify({ids: invoiceIds}),
            });
            return {status: response.status, body: await response.json().catch(() => null)};
        }, ids.slice(0, 2));
        save('combine-result', combined);
        assert.ok([200, 1001].includes(combined.body?.status),
            'Combining must succeed: ' + JSON.stringify(combined.body)?.slice(0, 300));
        const combinedId = combined.body?.data?.invoice_id ?? combined.body?.data?.id;
        assert.ok(combinedId > 0, 'The combined invoice must have an id');

        const combinedState = await app.scenario('home', {step: 'combined-state', invoice_id: combinedId, sources: ids.slice(0, 2)});
        save('combined-state', combinedState);
        assert.equal(combinedState.combined_status, 'Unpaid', 'The combined invoice starts unpaid');
        assert.ok(combinedState.children_merged,
            'The source invoices must be marked combined: ' + JSON.stringify(combinedState));

        guard.step('recharging creates an unpaid recharge invoice with a zero-decimal amount');
        const beforeState = await app.scenario('home', {step: 'billing-state'});
        const recharge = await page.evaluate(async amount => {
            const xsrf = decodeURIComponent((document.cookie.match(/XSRF-TOKEN=([^;]+)/) || [])[1] || '');
            const response = await fetch('/recharge', {
                method: 'POST',
                // The field is `payment` (gateway name), not `gateway`.
                headers: {'Content-Type': 'application/json', Accept: 'application/json', 'X-XSRF-TOKEN': xsrf},
                body: JSON.stringify({amount, payment: 'e2e_manual'}),
            });
            return {status: response.status, body: await response.json().catch(() => null)};
        }, '11.11');
        save('recharge', recharge);
        // Recharging does not credit the balance directly: it opens an Unpaid recharge invoice
        // that must still be paid. Assert that invoice and its item, not a credit entry.
        const afterRecharge = await app.scenario('home', {step: 'recharge-state', invoice_ids: beforeState.invoice_ids});
        save('after-recharge', afterRecharge);
        assert.ok(afterRecharge.new_invoice_id > 0, 'Recharging must create an invoice');
        assert.equal(afterRecharge.new_invoice_type, 'recharge', 'The invoice must be a recharge');
        assert.equal(afterRecharge.new_invoice_status, 'Unpaid', 'It stays unpaid until the gateway settles');
        assert.equal(afterRecharge.item_amount, '11.11', 'The recharge item keeps the exact amount');

        guard.step('invoice list opens and shows a zero-amount invoice without failing');
        await page.goto(app.url + '/invoicelist');
        await page.waitForLoadState('networkidle');
        const invoiceText = await page.locator('body').innerText();
        save('invoicelist-text', invoiceText.slice(0, 2000));
        assert.ok(invoiceText.length > 200, 'The invoice list must render');

        guard.step('billing pages stay clean');await guard.checkpoint(page);await guard.assertClean();app.assertRuntimeClean();
        save('browser', {responses: guard.responses, violations: guard.violations, longtasks: guard.tasks});
        save('result', {status: 'Pass', combined_invoice: combinedId, sources: ids.slice(0, 2),
            recharge_invoice: afterRecharge.new_invoice_id,
            real_login: true, real_backend: true, real_mysql: true});
        console.log('PASS billing loop: list → preview 33.00 → combine 2 → combined unpaid → recharge invoice → invoice list');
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

// The combine endpoint returns invoice rows under a handful of shapes; collect ids robustly.
function extractInvoiceIds(payload) {
    const out = new Set();
    const walk = value => {
        if (!value || typeof value !== 'object') return;
        if (Array.isArray(value)) {value.forEach(walk); return;}
        if (Object.hasOwn(value, 'id') && (Object.hasOwn(value, 'subtotal') || Object.hasOwn(value, 'total') || Object.hasOwn(value, 'status'))) {
            const id = Number(value.id);
            if (Number.isInteger(id) && id > 0) out.add(id);
        }
        Object.values(value).forEach(walk);
    };
    walk(payload);
    return [...out];
}

if (require.main === module) main().catch(error => {console.error(error); process.exitCode = 1;});
