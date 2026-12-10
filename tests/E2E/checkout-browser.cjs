const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const {parseArgs} = require('node:util');
const {chromium} = require('../../resources/admin/node_modules/playwright');
const {createApplication} = require('./support/application.cjs');
const {observe} = require('./support/browser-guard.cjs');
async function main() {
    const {values} = parseArgs({options: {candidate: {type: 'string'}, output: {type: 'string'}}});
    const output = path.resolve(values.output || 'output/playwright/phase3-checkout-' + Date.now());
    fs.mkdirSync(output, {recursive: true});assert.equal(fs.readdirSync(output).length, 0);
    const app = await createApplication({candidate: values.candidate, output, frontend: true});
    let browser, context, page, guard;
    const posts = [];
    let quantityPosts = 0;
    const save = (name, data) => fs.writeFileSync(path.join(output, name + '.json'), JSON.stringify(data, null, 2));
    try {
        const fixture = await app.scenario('checkout', {step: 'seed', password: app.password});save('fixture', fixture);
        browser = await chromium.launch({executablePath: process.env.PLAYWRIGHT_CHROMIUM_EXECUTABLE});
        context = await browser.newContext({viewport: {width: 1440, height: 1000}});
        guard = observe(context, app.url);guard.acceptBusiness({method: 'POST', path: '/check_order', statuses: [1000, 1001]});await guard.install();
        context.on('request', request => {
            const url = new URL(request.url());
            if (url.pathname === '/cart' && request.method() === 'POST' && url.searchParams.get('statuscart') === 'checkout') posts.push(request.postData());
            if (url.pathname === '/cart/modify_product_qty' && request.method() === 'POST') quantityPosts++;
        });
        page = await context.newPage();page.setDefaultTimeout(20000);
        guard.step('real frontend email login');await page.goto(app.url + '/login');
        await page.locator('#emailInp').fill(fixture.email);await page.locator('#emailPwdInp').fill(app.password);
        await Promise.all([page.waitForURL(url => url.pathname === '/clientarea'), page.locator('#email form button[type=submit]').click()]);
        await page.waitForLoadState('networkidle');
        guard.step('real configure and add to cart');await addProduct(page);
        guard.step('manual cart quantity respects stock');
        const quantity = page.locator('.cart_qty input[name=qty]');
        const updateQuantity = page.locator('.cart_qty button');
        assert.equal(await quantity.getAttribute('max'), '10');
        await quantity.fill('11');
        await updateQuantity.click();
        assert.equal(await quantity.evaluate(input => input.validity.rangeOverflow), true);
        await quantity.fill('1');
        const [updated] = await Promise.all([
            page.waitForResponse(response => new URL(response.url()).pathname === '/cart/modify_product_qty'),
            page.waitForNavigation({waitUntil: 'networkidle'}),
            updateQuantity.click(),
        ]);
        assert.equal(updated.status(), 200);
        assert.equal(quantityPosts, 1);
        assert.equal(await quantity.inputValue(), '1');
        await app.scenario('checkout', {step: 'block'});
        guard.step('real purchase restriction fails without writes');
        await readyForm(page);await submit(page);
        assert.match(page.url(), /cart\?action=viewcart&statuscart=checkout/);
        await page.locator('.alert-danger').filter({hasText: '绑定手机'}).waitFor();
        const failed = await app.scenario('checkout', {step: 'snapshot'});save('failed', failed);
        assert.equal(failed.orders.length, 0);assert.equal(failed.invoices.length, 0);assert.equal(failed.balance, '3.34');assert.equal(failed.stock, 10);
        await app.scenario('checkout', {step: 'unblock'});
        const duplicate = await context.newPage();duplicate.setDefaultTimeout(20000);
        await duplicate.goto(app.url + '/cart?action=viewcart');await readyForm(duplicate);
        guard.step('retry unchanged checkout through real controller');
        await readyForm(page);await submit(page);await page.waitForURL(url => url.pathname === '/viewbilling');
        const invoiceId = Number(new URL(page.url()).searchParams.get('id'));assert.ok(invoiceId > 0);
        const partial = await app.scenario('checkout', {step: 'snapshot'});save('partial', partial);
        assert.equal(partial.orders.length, 1);assert.equal(partial.hosts.length, 1);assert.equal(partial.invoices[0].id, invoiceId);
        assert.equal(partial.invoices[0].subtotal, '20.66');assert.equal(partial.invoices[0].total, '17.32');assert.equal(partial.invoices[0].credit, '0.00');
        assert.equal(partial.balance, '3.34');assert.equal(partial.accounts.length, 0);assert.equal(partial.credit_entries.length, 0);assert.equal(partial.stock, 9);
        assert.equal(posts[0], posts[1], 'The restriction failure must allow the exact same checkout POST to retry');
        guard.step('repeated successful checkout reuses original invoice');
        await submit(duplicate);await duplicate.waitForURL(url => url.pathname === '/viewbilling');
        assert.equal(Number(new URL(duplicate.url()).searchParams.get('id')), invoiceId);
        assert.deepEqual(await app.scenario('checkout', {step: 'snapshot'}), partial);await duplicate.close();
        guard.step('real gateway selection and signed simulated callback');
        await page.locator('#pay .modal-dialog').waitFor({state: 'visible'});
        const payNow = page.locator('#pay button.pay-now');
        if (await payNow.isVisible()) await payNow.click();
        const payButton = page.locator('#pay #e2e-gateway button');await payButton.waitFor();
        const callbackUrl = await page.locator('#e2e-gateway').evaluate(form => new URL(form.action + '?' + new URLSearchParams(new FormData(form)), location.href).href);
        await Promise.all([page.waitForURL(url => url.pathname === '/viewbilling' && !url.searchParams.has('wakeup')), payButton.click()]);
        await page.waitForLoadState('networkidle');
        const paid = await app.scenario('checkout', {step: 'snapshot'});save('paid', paid);
        assert.equal(paid.invoices[0].status, 'Paid');assert.equal(paid.invoices[0].credit, '3.34');assert.equal(paid.balance, '0.00');
        assert.equal(paid.accounts.length, 1);assert.equal(paid.accounts[0].amount_in, '17.32');assert.equal(paid.accounts[0].gateway, 'E2eCheckout');
        assert.equal(paid.accounts[0].currency, 'CNY');assert.equal(paid.credit_entries.length, 1);assert.equal(paid.credit_entries[0].amount, '3.34');
        assert.equal(paid.dispatches.length, 1);
        const replay = await context.request.get(callbackUrl);assert.equal(replay.status(), 200);
        assert.deepEqual(await app.scenario('checkout', {step: 'snapshot'}), paid, 'Signed callback replay must not create a second receipt or debit');
        await guard.checkpoint(page);guard.step('new identical cart and full balance checkout');
        await app.scenario('checkout', {step: 'full-wallet'});await addProduct(page);await readyForm(page);
        const fullDuplicate = await context.newPage();await fullDuplicate.goto(app.url + '/cart?action=viewcart');await readyForm(fullDuplicate);
        await submit(page);
        await page.waitForURL(url => url.pathname === '/viewbilling');
        const fullId = Number(new URL(page.url()).searchParams.get('id'));assert.notEqual(fullId, invoiceId);
        const full = await app.scenario('checkout', {step: 'snapshot'});save('full-wallet', full);
        assert.equal(full.orders.length, 2);assert.equal(full.hosts.length, 2);assert.equal(full.balance, '10.00');assert.equal(full.stock, 8);
        assert.equal(full.invoices[1].status, 'Paid');assert.equal(full.invoices[1].credit, '20.66');assert.equal(full.invoices[1].total, '0.00');
        assert.equal(full.accounts.length, 1);assert.equal(full.credit_entries.length, 2);assert.equal(full.dispatches.length, 2);
        assert.equal(posts.at(-1), posts[1], 'Identical form with a newly populated cart must create a fresh invoice');
        await submit(fullDuplicate);await fullDuplicate.waitForURL(url => url.pathname === '/viewbilling');
        assert.equal(Number(new URL(fullDuplicate.url()).searchParams.get('id')), fullId);
        assert.deepEqual(await app.scenario('checkout', {step: 'snapshot'}), full, 'Full wallet retry must not debit again');await fullDuplicate.close();
        await page.goto(app.url + '/clientarea');await page.waitForLoadState('networkidle');await guard.checkpoint(page);
        await guard.assertClean();app.assertRuntimeClean();
        save('browser', {responses: guard.responses, violations: guard.violations, longtasks: guard.tasks});
        save('result', {status: 'Pass', invoice_id: invoiceId, full_invoice_id: fullId, checkout_posts: posts.length,
            real_login: true, real_backend: true, real_mysql: true, gateway_stub_only: true, stubbed_business_routes: false});
        console.log('PASS real frontend checkout: login → product → restriction failure → identical retry → partial wallet → signed gateway callback/replay → new cart/full wallet');
        async function addProduct(target) {
            await target.goto(app.url + '/cart?action=configureproduct&pid=811');
            await target.locator('#addToCartBtn').waitFor();
            await Promise.all([target.waitForURL(url => url.pathname === '/cart' && url.searchParams.get('action') === 'viewcart'), target.locator('#addToCartBtn').click()]);
            await target.locator('#submit-form').waitFor();
        }
        async function readyForm(target) {
            const wallet = target.locator('input[name=paymt][value=credit]');if (!await wallet.isChecked()) await wallet.check();
            if (!await target.locator('#terms').isChecked()) await target.locator('label[for=terms]').click({position: {x: 1, y: 5}});
        }
        async function submit(target) {await Promise.all([target.waitForNavigation(), target.locator('#submit-form button[type=submit]').click()]);}
    } catch (error) {
        save('failure', {error: error.stack, responses: guard?.responses, violations: guard?.violations, text: await page?.locator('body').innerText()});
        if (page) {fs.writeFileSync(path.join(output, 'failure.html'), await page.content());await page.screenshot({path: path.join(output, 'failure.png'), fullPage: true});}
        throw error;
    } finally {try {await context?.close();await browser?.close();} finally {await app.close();}}
}
if (require.main === module) main().catch(error => {console.error(error);process.exitCode = 1;});
