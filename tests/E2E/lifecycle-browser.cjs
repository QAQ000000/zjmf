const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const {parseArgs} = require('node:util');
const {chromium} = require('../../resources/admin/node_modules/playwright');
const {createApplication} = require('./support/application.cjs');
const {observe} = require('./support/browser-guard.cjs');
async function main() {
    const {values} = parseArgs({options: {candidate: {type: 'string'}, output: {type: 'string'}}});
    const output = path.resolve(values.output || 'output/playwright/phase3-lifecycle-' + Date.now());
    fs.mkdirSync(output, {recursive: true});assert.equal(fs.readdirSync(output).length, 0);
    const app = await createApplication({candidate: values.candidate, output});
    let browser, context, page, guard;
    const workers = [];
    async function paymentState() {
        return page.evaluate(() => {
            const component = document.querySelector('#app')?.__vue__?.$router?.currentRoute?.matched?.at(-1)?.instances?.default;
            return {hash: location.hash, form: component?.newPayFormData, loading: component?.tabBtnLoading,
                surplus: component?.billInfo?.surplus,
                inputs: [...document.querySelectorAll('.el-dialog__wrapper:not([style*="display: none"]) input')].map(input => ({placeholder: input.placeholder, value: input.value, disabled: input.disabled})),
                validation: component?.$refs?.newPayForm?.fields?.map(field => ({prop: field.prop, state: field.validateState, message: field.validateMessage}))};
        });
    }
    try {
        const fixture = await app.scenario('lifecycle', {step: 'seed'});
        browser = await chromium.launch({executablePath: process.env.PLAYWRIGHT_CHROMIUM_EXECUTABLE});
        context = await browser.newContext({viewport: {width: 1440, height: 1100}});
        guard = observe(context, app.url);await guard.install();
        await context.addInitScript(() => {
            if (!/^https?:$/.test(location.protocol)) return;
            localStorage.setItem('zjmf_lang_type', 'CN');localStorage.setItem('zjmf_lang_file_name', 'zh');
        });
        page = await context.newPage();page.setDefaultTimeout(20000);
        guard.step('real administrator login');await page.goto(app.url + '/admin/#/login');
        await page.locator('input').first().fill('codex-e2e-admin');await page.locator('input[type=password]').fill(app.password);
        await page.getByRole('button', {name: '登录', exact: true}).click();
        await page.waitForURL(url => !url.hash.includes('/login'));await page.waitForLoadState('networkidle');
        guard.step('real authenticated renewal endpoint creates an unpaid invoice');
        const renewal = await page.evaluate(async host => {
            const response = await fetch(`/admin/clients_services/host_renew?hostid=${host}&billingcycles=monthly`, {headers: {'Accept': 'application/json'}});
            return response.json();
        }, fixture.renew_host);
        assert.equal(renewal.status, 200, JSON.stringify(renewal));
        const renewalId = renewal.data.invoice_id;assert.ok(renewalId > 0);
        await pay(renewalId, '12.34', 'e2e-renewal');
        let snapshot = await app.scenario('lifecycle', {step: 'snapshot'});
        assert.equal(snapshot.hosts[0].nextduedate, fixture.original_due);assert.equal(snapshot.renewals[0].status, 'Pending');
        assert.equal(snapshot.dispatches[0].status, 'queued');assert.equal(snapshot.jobs, 1);
        fs.writeFileSync(path.join(output, 'renewal-queued.json'), JSON.stringify(snapshot, null, 2));
        guard.step('independent database worker completes renewal');
        workers.push(JSON.parse(await app.consume()));
        snapshot = await app.scenario('lifecycle', {step: 'snapshot'});
        assert.equal(snapshot.hosts[0].nextduedate, fixture.expected_due);assert.equal(snapshot.hosts[0].nextinvoicedate, fixture.expected_due);
        assert.equal(snapshot.renewals[0].status, 'Completed');assert.equal(snapshot.renewals[0].paid, 'Y');
        assert.equal(snapshot.dispatches[0].status, 'completed');assert.equal(snapshot.jobs, 0);assert.equal(snapshot.failed_jobs, 0);
        assert.ok(snapshot.effects.some(row => row.action === 'renew' && row.status === 'completed'));
        assert.ok(snapshot.effects.every(row => row.status === 'completed'));
        fs.writeFileSync(path.join(output, 'renewal-completed.json'), JSON.stringify(snapshot, null, 2));
        workers.push(JSON.parse(await app.consume()));
        assert.deepEqual(await app.scenario('lifecycle', {step: 'snapshot'}), snapshot, 'Empty worker must not repeat renewal or ledger effects');
        await guard.checkpoint(page);guard.step('CLI production upgrade quote and order writer');
        const quote = await app.scenario('lifecycle', {step: 'quote'});
        fs.writeFileSync(path.join(output, 'upgrade-quote.json'), JSON.stringify(quote, null, 2));
        assert.equal(quote.status, 200);assert.equal(quote.data.amount_total, '8.32');
        const upgrade = await app.scenario('lifecycle', {step: 'upgrade'});
        assert.equal(upgrade.status, 200, JSON.stringify(upgrade));
        const upgradeId = upgrade.data.invoiceid;assert.ok(upgradeId > 0);
        snapshot = await app.scenario('lifecycle', {step: 'snapshot'});
        assert.equal(snapshot.upgrades[0].amount, '8.32');assert.equal(snapshot.upgrades[0].paid, 'N');
        assert.equal(snapshot.hosts[1].productid, 8812);
        await pay(upgradeId, '8.32', 'e2e-upgrade');
        guard.step('independent database worker completes product upgrade');
        workers.push(JSON.parse(await app.consume()));
        snapshot = await app.scenario('lifecycle', {step: 'snapshot'});
        assert.equal(snapshot.upgrades[0].paid, 'Y');assert.equal(snapshot.upgrades[0].status, 'Completed');
        assert.equal(snapshot.hosts[1].productid, fixture.new_product);assert.equal(snapshot.hosts[1].amount, '20.66');
        assert.ok(snapshot.effects.some(row => row.action === 'upgrade' && row.status === 'completed'));
        assert.ok(snapshot.dispatches.every(row => row.status === 'completed'));
        assert.equal(snapshot.jobs, 0);assert.equal(snapshot.failed_jobs, 0);
        fs.writeFileSync(path.join(output, 'upgrade-completed.json'), JSON.stringify(snapshot, null, 2));
        workers.push(JSON.parse(await app.consume()));
        assert.deepEqual(await app.scenario('lifecycle', {step: 'snapshot'}), snapshot, 'Empty worker must not repeat upgrade or ledger effects');
        await guard.checkpoint(page);guard.step('real billing UI refunds a non-integer amount to credit');
        await page.reload();await page.waitForLoadState('networkidle');
        await page.locator('.el-table').first().locator('.el-table__row').filter({hasText: 'e2e-upgrade'}).locator('button').filter({hasText: '退款'}).click();
        const dialog = page.locator('.el-dialog__wrapper:visible');
        await dialog.locator('.el-input-number input').fill('3.34');
        const refunded = page.waitForResponse(response => new URL(response.url()).pathname === '/admin/invoice/refund' && response.request().method() === 'POST');
        await dialog.getByRole('button', {name: '确定', exact: true}).click();
        assert.equal((await (await refunded).json()).status, 200);await dialog.waitFor({state: 'hidden'});await page.waitForLoadState('networkidle');
        snapshot = await app.scenario('lifecycle', {step: 'snapshot'});
        assert.equal(snapshot.client_credit, '3.34');assert.equal(snapshot.credit.length, 1);
        assert.equal(snapshot.credit[0].operation_type, 'refund_to_credit');assert.equal(snapshot.credit[0].amount, '3.34');
        assert.equal(snapshot.credit[0].invoice_id, upgradeId);
        const receipt = snapshot.accounts.find(row => row.trans_id === 'e2e-upgrade');
        const refund = snapshot.accounts.find(row => row.refund === receipt.id);
        assert.equal(refund.amount_out, '3.34');assert.equal(refund.invoice_id, upgradeId);
        assert.equal(snapshot.invoices.find(row => row.id === upgradeId).status, 'Refunded');
        assert.equal(snapshot.hosts[1].productid, fixture.new_product, 'Refund does not silently reverse an already fulfilled upgrade');
        assert.equal(snapshot.jobs, 0);assert.equal(snapshot.failed_jobs, 0);
        fs.writeFileSync(path.join(output, 'refunded.json'), JSON.stringify(snapshot, null, 2));
        await guard.checkpoint(page);guard.step('CLI production downgrade returns negative price difference to credit');
        const downgradeQuote = await app.scenario('lifecycle', {step: 'downgrade_quote'});
        assert.equal(downgradeQuote.status, 200);assert.equal(downgradeQuote.data.amount_total, '-8.32');
        const downgrade = await app.scenario('lifecycle', {step: 'downgrade'});
        assert.equal(downgrade.status, 1001);assert.ok(downgrade.data.orderid > 0);
        snapshot = await app.scenario('lifecycle', {step: 'snapshot'});
        assert.equal(snapshot.hosts[2].productid, 8812);assert.equal(snapshot.hosts[2].amount, '12.34');
        assert.equal(snapshot.hosts[1].productid, fixture.new_product, 'Independent downgrade must preserve the already upgraded host');
        assert.equal(snapshot.upgrades[1].status, 'Completed');assert.equal(snapshot.upgrades[1].amount, '-8.32');
        assert.equal(snapshot.client_credit, '11.66');assert.equal(snapshot.credit.length, 2);
        assert.equal(snapshot.credit[1].amount, '8.32');assert.equal(snapshot.credit[1].relid, snapshot.upgrades[1].id);
        const downgradedBill = snapshot.invoices.find(row => row.id !== renewalId && row.id !== upgradeId);
        assert.equal(downgradedBill.status, 'Refunded');assert.equal(downgradedBill.subtotal, '8.32');
        const downgradeAccounts = snapshot.accounts.filter(row => row.invoice_id === downgradedBill.id);
        assert.equal(downgradeAccounts.length, 2);
        const paidBack = downgradeAccounts.find(row => row.amount_in === '8.32');
        const paidOut = downgradeAccounts.find(row => row.amount_out === '8.32');
        assert.equal(paidOut.refund, paidBack.id);
        assert.equal(snapshot.jobs, 0);assert.equal(snapshot.failed_jobs, 0);
        fs.writeFileSync(path.join(output, 'downgraded.json'), JSON.stringify(snapshot, null, 2));
        assert.deepEqual(workers.map(row => row.billing_before), [1, 0, 1, 0]);
        assert.deepEqual(workers.flatMap(row => row.processed.map(job => job.class)), ['App\\Jobs\\InvoicePaidJob', 'App\\Jobs\\InvoicePaidJob']);
        await guard.checkpoint(page);await guard.assertClean();app.assertRuntimeClean();
        fs.writeFileSync(path.join(output, 'browser.json'), JSON.stringify({responses: guard.responses, violations: guard.violations, longtasks: guard.tasks}, null, 2));
        fs.writeFileSync(path.join(output, 'result.json'), JSON.stringify({status: 'Pass', fixture, workers,
            renewal_entry: 'authenticated production HTTP', upgrade_entry: 'CLI production Upgrade use case', downgrade_entry: 'CLI production Upgrade use case on independent historical high-tier host', payments_refund: 'real compiled admin UI',
            external_notifications: 'disabled in isolated fixture; delivery not tested', real_queue_worker: true, real_mysql: true}, null, 2));
        console.log('PASS lifecycle: unpaid renewal → UI receipt → real worker → renewal dates; CLI upgrade → UI receipt → real worker → product change; UI refund → credit; independent historical host downgrade → credit');
        async function pay(invoiceId, amount, reference) {
            const ready = Promise.all([
                page.waitForResponse(response => new URL(response.url()).pathname === `/admin/invoice/summary/${invoiceId}` && response.request().method() === 'GET'),
                page.waitForResponse(response => new URL(response.url()).pathname === '/admin/common/get_getways' && response.request().method() === 'GET'),
            ]);
            await page.goto(app.url + `/admin/#/bill-detail?id=${invoiceId}&uid=2`);
            for (const response of await ready) {
                assert.equal(response.status(), 200);
                assert.equal((await response.json()).status, 200);
            }
            await page.getByRole('button', {name: '手动入账', exact: true}).click();
            const dialog = page.locator('.el-dialog__wrapper:visible');
            // Hash navigation can retain an old networkidle flag. A receipt needs both
            // the current invoice summary and its asynchronously loaded gateway selection.
            await page.waitForFunction(() => [...document.querySelectorAll('.el-dialog__wrapper')]
                .filter(element => getComputedStyle(element).display !== 'none')
                .some(element => element.querySelector('input[placeholder="请选择付款方式"]')?.value.trim()));
            const amountInput = dialog.locator('form input').first();
            await amountInput.click();
            await amountInput.press('Control+A');
            await amountInput.pressSequentially(amount, {delay: 20});
            await amountInput.blur();
            assert.equal(await amountInput.inputValue(), amount);
            await dialog.locator('input[placeholder="请输入付款流水号"]').fill(reference);
            fs.writeFileSync(path.join(output, reference + '-before-submit.json'), JSON.stringify(await paymentState(), null, 2));
            const paid = page.waitForResponse(response => new URL(response.url()).pathname === '/admin/invoice/addpay' && response.request().method() === 'POST');
            await dialog.getByRole('button', {name: '确定', exact: true}).click();
            assert.equal((await (await paid).json()).status, 200);await dialog.waitFor({state: 'hidden'});await page.waitForLoadState('networkidle');
        }
    } catch (error) {
        if (page) fs.writeFileSync(path.join(output, 'payment-state.json'), JSON.stringify(await paymentState().catch(() => null), null, 2));
        fs.writeFileSync(path.join(output, 'failure.json'), JSON.stringify({error: error.stack, workers, responses: guard?.responses, violations: guard?.violations, text: await page?.locator('body').innerText()}, null, 2));
        if (page) {fs.writeFileSync(path.join(output, 'failure.html'), await page.content());await page.screenshot({path: path.join(output, 'failure.png'), fullPage: true});}
        throw error;
    } finally {try {await context?.close();await browser?.close();} finally {await app.close();}}
}
if (require.main === module) main().catch(error => {console.error(error);process.exitCode = 1;});
