const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const {parseArgs} = require('node:util');
const {chromium} = require('../../resources/admin/node_modules/playwright');
const {createApplication} = require('./support/application.cjs');
const {observe} = require('./support/browser-guard.cjs');
async function main() {
    const {values} = parseArgs({options: {candidate: {type: 'string'}, output: {type: 'string'}}});
    const output = path.resolve(values.output || 'output/playwright/order-payment-' + Date.now());
    fs.mkdirSync(output, {recursive: true});assert.equal(fs.readdirSync(output).length, 0);
    const app = await createApplication({candidate: values.candidate, output});
    let browser, context, page, guard;
    try {
        const fixture = await app.scenario('orders', {step: 'seed'});
        browser = await chromium.launch({executablePath: process.env.PLAYWRIGHT_CHROMIUM_EXECUTABLE});
        context = await browser.newContext({viewport: {width: 1440, height: 1100}});
        guard = observe(context, app.url);await guard.install();
        await context.addInitScript(() => {
            if (!/^https?:$/.test(location.protocol)) return;
            localStorage.setItem('zjmf_lang_type', 'CN');localStorage.setItem('zjmf_lang_file_name', 'zh');
        });
        page = await context.newPage();page.setDefaultTimeout(20000);
        guard.step('real login');await page.goto(app.url + '/admin/#/login');
        await page.locator('input').first().fill('codex-e2e-admin');await page.locator('input[type=password]').fill(app.password);
        await page.getByRole('button', {name: '登录', exact: true}).click();
        await page.waitForURL(url => !url.hash.includes('/login'));await page.waitForLoadState('networkidle');
        guard.step('order product currency and period switching');
        await page.goto(app.url + '/admin/#/add-order');
        await page.locator('.order-info .el-autocomplete input').waitFor();await page.waitForLoadState('networkidle');
        await chooseCustomer('E2E USD Customer');
        await chooseSelect('产品/服务', 0, 'E2E Product A');
        await chooseSelect('付款周期', 0, '月付');await total('$6.78');
        await chooseSelect('付款周期', 0, '年付');await total('$67.89');
        await chooseSelect('产品/服务', 0, 'E2E Product B');await chooseSelect('付款周期', 0, '年付');await total('$45.67');
        await chooseCustomer('E2E Billing Customer');await total('¥88.66元');
        await chooseSelect('产品/服务', 0, 'E2E Product A');await chooseSelect('付款周期', 0, '年付');await total('¥123.66元');
        await chooseSelect('付款周期', 0, '月付');await total('¥12.34元');
        await page.getByText('添加其他产品', {exact: true}).click();
        await chooseSelect('产品/服务', 1, 'E2E Product B');await chooseSelect('付款周期', 1, '月付');await total('¥20.66元');
        for (const label of ['订单确认', '发送邮件']) {
            const checkbox = page.locator('.order-info label.el-checkbox').filter({hasText: label});
            if (await checkbox.locator('input').isChecked()) await checkbox.locator('.el-checkbox__label').click();
            assert.equal(await checkbox.locator('input').isChecked(), false);
        }
        const createdResponse = page.waitForResponse(r => new URL(r.url()).pathname === '/admin/order/create' && r.request().method() === 'POST');
        await page.getByText('提交订单', {exact: true}).click();
        const created = await (await createdResponse).json();assert.equal(created.status, 200, JSON.stringify(created));
        const invoiceId = Number(created.data.invoiceid);assert.ok(invoiceId > 0);
        await page.waitForURL(url => url.hash.includes('/order-detail'));await page.waitForLoadState('networkidle');
        const ordered = await app.scenario('orders', {step: 'snapshot'});
        assert.equal(ordered.order.amount, '20.66');assert.equal(ordered.hosts.length, 2);
        assert.equal(ordered.order.invoiceid, invoiceId);
        assert.deepEqual(ordered.hosts.map(row => row.billingcycle), ['monthly', 'monthly']);
        assert.deepEqual(ordered.hosts.map(row => row.firstpaymentamount), ['12.34', '8.32']);
        fs.writeFileSync(path.join(output, 'ordered.json'), JSON.stringify(ordered, null, 2));
        await guard.checkpoint(page);guard.step('apply non-integer balance');
        await page.goto(app.url + `/admin/#/bill-detail?id=${invoiceId}&uid=2`);
        await page.getByRole('button', {name: '余额支付', exact: true}).click();
        let dialog = page.locator('.el-dialog__wrapper:visible');await dialog.locator('input').fill('3.34');
        const appliedResponse = page.waitForResponse(r => new URL(r.url()).pathname === '/admin/invoice/add_pay_invoice' && r.request().method() === 'POST');
        await dialog.getByRole('button', {name: '确定', exact: true}).click();
        assert.equal((await (await appliedResponse).json()).status, 200);await dialog.waitFor({state: 'hidden'});await page.waitForLoadState('networkidle');
        const wallet = await app.snapshot(invoiceId);
        assert.equal(wallet.invoice.credit, '3.34');assert.equal(wallet.invoice.total, '17.32');assert.equal(wallet.unpaid, '17.32');
        assert.equal(wallet.client_credit, '0.00');assert.equal(wallet.accounts.length, 0);assert.equal(wallet.credit_entries.length, 1);
        fs.writeFileSync(path.join(output, 'wallet.json'), JSON.stringify(wallet, null, 2));
        await guard.checkpoint(page);guard.step('settle balance and external cash combination');
        await page.getByRole('button', {name: '手动入账', exact: true}).click();
        dialog = page.locator('.el-dialog__wrapper:visible');await dialog.locator('form input').first().fill('17.32');
        await dialog.locator('input[placeholder="请输入付款流水号"]').fill('e2e-combined-cash');
        const paidResponse = page.waitForResponse(r => new URL(r.url()).pathname === '/admin/invoice/addpay' && r.request().method() === 'POST');
        await dialog.getByRole('button', {name: '确定', exact: true}).click();
        assert.equal((await (await paidResponse).json()).status, 200);await dialog.waitFor({state: 'hidden'});await page.waitForLoadState('networkidle');
        const paid = await app.snapshot(invoiceId);fs.writeFileSync(path.join(output, 'paid.json'), JSON.stringify(paid, null, 2));
        assert.equal(paid.invoice.status, 'Paid');assert.equal(paid.invoice.subtotal, '20.66');assert.equal(paid.invoice.credit, '3.34');
        assert.equal(paid.paid, '17.32');assert.equal(paid.unpaid, '0.00');assert.equal(paid.accounts.length, 1);assert.equal(paid.accounts[0].currency, 'CNY');
        assert.equal(paid.accounts[0].gateway, 'e2e_manual');assert.equal(paid.accounts[0].amount_in, '17.32');
        assert.equal(paid.accounts[0].trans_id, 'e2e-combined-cash');assert.equal(paid.accounts[0].invoice_id, invoiceId);
        assert.equal(paid.credit_entries.length, 1);assert.equal(paid.credit_entries[0].operation_type, 'invoice_apply');
        assert.equal(paid.credit_entries[0].amount, '3.34');assert.equal(paid.credit_entries[0].invoice_id, invoiceId);
        assert.equal(paid.dispatches.length, 1);assert.equal(paid.dispatches[0].status, 'queued');assert.equal(paid.queue_jobs, 1);
        // Real authenticated query. Keep its observed precision explicit in artifacts.
        const search = await page.evaluate(async () => {
            const xsrf = decodeURIComponent(document.cookie.split('; ').find(row => row.startsWith('XSRF-TOKEN='))?.split('=').slice(1).join('=') || '');
            const response = await fetch('/admin/searchfornamelist', {method: 'POST', headers: {'Content-Type': 'application/json', 'Accept': 'application/json', 'X-XSRF-TOKEN': xsrf},
                body: JSON.stringify({table: 'Invoice', key: 'status', value: ['Paid'], limit: 20})});
            return response.json();
        });
        assert.equal(search.status, 200);assert.equal(search.count, 1);assert.equal(search.data[0].id, invoiceId);
        assert.equal(search.price, '20.66');assert.equal(search.totalprice, '20.66');
        fs.writeFileSync(path.join(output, 'search.json'), JSON.stringify({actual: search, exact_invoice_subtotal: '20.66'}, null, 2));
        await guard.checkpoint(page);await guard.assertClean();app.assertRuntimeClean();
        fs.writeFileSync(path.join(output, 'browser.json'), JSON.stringify({responses: guard.responses, violations: guard.violations, longtasks: guard.tasks}, null, 2));
        fs.writeFileSync(path.join(output, 'result.json'), JSON.stringify({status: 'Pass', fixture, order_id: ordered.order.id, invoice_id: invoiceId,
            real_login: true, real_backend: true, real_mysql: true, invoice_search_price: search.price, invoice_search_totalprice: search.totalprice}, null, 2));
        console.log('PASS real order: currency/period/product changes → 20.66 order → 3.34 balance + 17.32 cash → MySQL ledger');
        async function total(expected) {await page.locator('h3.total').filter({hasText: expected}).waitFor();await page.waitForLoadState('networkidle');}
        async function chooseCustomer(name) {
            const field = page.locator('.order-info .el-autocomplete input');await field.fill(name);
            await page.locator('.el-autocomplete-suggestion:visible li').filter({hasText: name}).click();await page.waitForLoadState('networkidle');
            assert.ok(page.url().includes('#/add-order'), 'Customer autocomplete must stay on the order form');
        }
        async function chooseSelect(label, index, option) {
            const item = page.locator('.order-info .el-form-item').filter({has: page.locator('.el-form-item__label').filter({hasText: label})}).nth(index);
            await item.locator('.el-select input').click();
            await page.locator('.el-select-dropdown:visible .el-select-dropdown__item').filter({hasText: new RegExp('^' + option + '$')}).click();
            await page.waitForLoadState('networkidle');
        }
    } catch (error) {
        fs.writeFileSync(path.join(output, 'failure.json'), JSON.stringify({error: error.stack, url: page?.url(), responses: guard?.responses, violations: guard?.violations,
            text: await page?.locator('body').innerText()}, null, 2));
        if (page) {fs.writeFileSync(path.join(output, 'failure.html'), await page.content());await page.screenshot({path: path.join(output, 'failure.png'), fullPage: true});}
        throw error;
    } finally {try {await context?.close();await browser?.close();} finally {await app.close();}}
}
if (require.main === module) main().catch(error => {console.error(error);process.exitCode = 1;});
