const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const {parseArgs} = require('node:util');
const {chromium} = require('../../resources/admin/node_modules/playwright');
const {createApplication} = require('./support/application.cjs');
const {observe} = require('./support/browser-guard.cjs');
async function main() {
    const {values} = parseArgs({options: {candidate: {type: 'string'}, output: {type: 'string'}}});
    const output = path.resolve(values.output || 'output/playwright/billing-fullstack');
    fs.mkdirSync(output, {recursive: true});
    assert.equal(fs.readdirSync(output).length, 0, 'Use an empty artifact directory to avoid stale Pass results');
    const app = await createApplication({candidate: values.candidate, output});
    let browser, context, page, guard;
    try {
    browser = await chromium.launch({executablePath: process.env.PLAYWRIGHT_CHROMIUM_EXECUTABLE});
    context = await browser.newContext({viewport: {width: 1440, height: 1000}});
    guard = observe(context, app.url);
    await guard.install();
    // Presentation preference only. Authentication/menu state starts empty.
    await context.addInitScript(() => {
        if (!/^https?:$/.test(location.protocol)) return;
        localStorage.setItem('zjmf_lang_type', 'CN');
        localStorage.setItem('zjmf_lang_file_name', 'zh');
        localStorage.setItem('zjmf_lang_country_imgUrl', 'country/CN.png');
    });
    page = await context.newPage();page.setDefaultTimeout(15000);
        guard.step('real login');
        await page.goto(app.url + '/admin/#/login');
        await page.locator('input').first().fill('codex-e2e-admin');
        await page.locator('input[type=password]').fill(app.password);
        await page.getByRole('button', {name: '登录', exact: true}).click();
        await page.waitForURL(url => !url.hash.includes('/login'));
        await page.waitForLoadState('networkidle');
        await page.goto(app.url + '/admin/#/customer-view/bill?id=2');
        await page.getByText('添加账单', {exact: true}).waitFor();
        await guard.checkpoint(page);guard.step('create empty invoice through UI');
        await page.getByText('添加账单', {exact: true}).click();
        await page.waitForURL(url => url.hash.includes('/bill-detail?id='));
        const invoiceId = Number(new URLSearchParams(page.url().split('?')[1]).get('id'));
        assert.ok(invoiceId > 0);
        await page.getByRole('button', {name: '手动入账', exact: true}).waitFor();
        const empty = await app.snapshot(invoiceId);
        assert.equal(empty.invoice.type, '');assert.equal(empty.invoice.subtotal, '0.00');assert.equal(empty.items.length, 0);
        fs.writeFileSync(path.join(output, 'empty.json'), JSON.stringify(empty, null, 2));
        await page.waitForLoadState('networkidle');
        await guard.checkpoint(page);guard.step('empty invoice renders in customer and global lists');
        await page.goto(app.url + '/admin/#/customer-view/bill?id=2');
        await page.locator('.el-table__body').getByText(String(invoiceId), {exact: true}).first().waitFor();
        await page.waitForLoadState('networkidle');
        await guard.checkpoint(page);
        await page.goto(app.url + '/admin/#/bill-management');
        await page.locator('.el-table__body').getByText(String(invoiceId), {exact: true}).first().waitFor();
        await page.waitForLoadState('networkidle');
        await guard.checkpoint(page);
        await page.goto(app.url + `/admin/#/bill-detail?id=${invoiceId}&uid=2`);
        guard.step('zero amount input stays unchanged and cannot post');
        await page.getByRole('button', {name: '手动入账', exact: true}).click();
        let dialog = page.locator('.el-dialog__wrapper:visible');
        await dialog.locator('form input').first().fill('12.34');
        await dialog.getByRole('button', {name: '确定', exact: true}).click();
        await dialog.getByText('该账单当前无待入账金额，请先核对账单项目与金额。', {exact: true}).first().waitFor();
        assert.equal(await dialog.locator('form input').first().inputValue(), '12.34');
        assert.equal(guard.responses.filter(r => r.path === '/admin/invoice/addpay').length, 0);
        await dialog.getByRole('button', {name: '取消', exact: true}).click();
        await guard.checkpoint(page);guard.step('add actual invoice item');
        const itemTable = page.locator('.el-table').nth(1);
        await itemTable.locator('textarea').fill('E2E manual service');
        await itemTable.locator('input').fill('20.00');
        const saved = page.waitForResponse(r => new URL(r.url()).pathname === '/admin/invoice/edit_item' && r.request().method() === 'POST');
        await page.getByRole('button', {name: '保存更改', exact: true}).click();
        assert.equal((await (await saved).json()).status, 200);
        await page.getByText('¥20.00元', {exact: true}).first().waitFor();
        await guard.checkpoint(page);guard.step('partial receipt');
        await postPayment('12.34', 'e2e-first');
        const partial = await app.snapshot(invoiceId);
        assert.equal(partial.invoice.status, 'Unpaid');assert.equal(partial.paid, '12.34');assert.equal(partial.unpaid, '7.66');
        assert.equal(partial.accounts.length, 1);assert.equal(partial.dispatches.length, 0);
        fs.writeFileSync(path.join(output, 'partial.json'), JSON.stringify(partial, null, 2));
        await guard.checkpoint(page);guard.step('settle remaining amount');
        await postPayment('7.66', 'e2e-final');
        const paid = await app.snapshot(invoiceId);
        fs.writeFileSync(path.join(output, 'paid.json'), JSON.stringify(paid, null, 2));
        assert.equal(paid.invoice.status, 'Paid');assert.equal(paid.invoice.payment_status, 'Paid');
        assert.equal(paid.invoice.subtotal, '20.00');assert.equal(paid.items.length, 1);assert.equal(paid.items[0].amount, '20.00');
        assert.equal(paid.paid, '20.00');assert.equal(paid.unpaid, '0.00');assert.equal(paid.accounts.length, 2);
        assert.deepEqual(paid.accounts.map(row => row.amount_in), ['12.34', '7.66']);
        assert.equal(paid.client_credit, '0.00');assert.equal(paid.dispatches.length, 1);assert.equal(paid.queue_jobs, 1);assert.ok(paid.login_tokens > 0);
        assert.equal(paid.invoice.total, '20.00');assert.equal(paid.credit_entries.length, 0);
        assert.equal(paid.dispatches[0].status, 'queued');assert.equal(paid.dispatches[0].email, 0);
        assert.deepEqual(paid.queue_entries, [{queue: 'billing', attempts: 0, class: 'App\\Jobs\\InvoicePaidJob'}]);
        assert.equal(paid.accounts[0].trans_id, 'e2e-first');assert.equal(paid.accounts[1].trans_id, 'e2e-final');
        assert.ok(paid.accounts.every(row => row.uid === 2 && row.gateway === 'e2e_manual'));
        assert.equal(paid.activity_logs.length, 4, 'Creation, item save and both receipts must leave actual activity logs');
        fs.writeFileSync(path.join(output, 'paid.json'), JSON.stringify(paid, null, 2));
        await guard.checkpoint(page);await guard.assertClean();app.assertRuntimeClean();
        fs.writeFileSync(path.join(output, 'browser.json'), JSON.stringify({responses: guard.responses, violations: guard.violations, longtasks: guard.tasks}, null, 2));
        fs.writeFileSync(path.join(output, 'result.json'), JSON.stringify({status: 'Pass', invoice_id: invoiceId, database: app.database,
            real_login: true, real_backend: true, real_mysql: true, seeded_browser_auth: false, stubbed_business_routes: false}, null, 2));
        console.log('PASS real admin billing: login → create empty invoice → lists → edit item → partial receipt → settle → MySQL ledger');
        async function postPayment(amount, reference) {
            await page.getByRole('button', {name: '手动入账', exact: true}).click();
            dialog = page.locator('.el-dialog__wrapper:visible');
            await dialog.locator('form input').first().fill(amount);
            await dialog.locator('input[placeholder="请输入付款流水号"]').fill(reference);
            const posted = page.waitForResponse(r => new URL(r.url()).pathname === '/admin/invoice/addpay' && r.request().method() === 'POST');
            await dialog.getByRole('button', {name: '确定', exact: true}).click();
            assert.equal((await (await posted).json()).status, 200);
            await dialog.waitFor({state: 'hidden'});
            await page.waitForLoadState('networkidle');
        }
    } catch (error) {
        fs.writeFileSync(path.join(output, 'failure.json'), JSON.stringify({error: error.stack, responses: guard?.responses, violations: guard?.violations,
            rejections: await page?.evaluate(() => window.__e2eRejections), text: await page?.locator('body').innerText()}, null, 2));
        if (page) fs.writeFileSync(path.join(output, 'failure.html'), await page.content());
        await page?.screenshot({path: path.join(output, 'failure.png'), fullPage: true});
        throw error;
    } finally {
        try {await context?.close();await browser?.close();} finally {await app.close();}
    }
}
if (require.main === module) main().catch(error => {console.error(error);process.exitCode = 1;});
