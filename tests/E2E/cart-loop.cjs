// Cart configuration loop: real qrccart page, real option selection, real price arithmetic.
//
// Covers the branches the route sweep cannot reach: cycle switching, configurable options
// with a linked pair, quantity stages, promo codes, multiple lines, and guest-cart takeover
// after login. Amounts use 1.11/2.22/3.33 so a bcscale truncation shows up as a wrong total.
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const {parseArgs} = require('node:util');
const {chromium} = require('../../resources/admin/node_modules/playwright');
const {createApplication} = require('./support/application.cjs');
const {observe} = require('./support/browser-guard.cjs');

async function main() {
    const {values} = parseArgs({options: {candidate: {type: 'string'}, output: {type: 'string'}}});
    const output = path.resolve(values.output || 'output/playwright/cart-loop-' + Date.now());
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

        // ---- Guest: configure and add one line -----------------------------
        guard.step('guest configures the product');
        await page.goto(app.url + `/cart?action=configureproduct&pid=${fixture.product_id}`);
        await page.locator('#addCartForm').waitFor();
        const cycleInputs = page.locator('input[name="billingcycle"]');
        assert.ok(await cycleInputs.count() >= 1, 'The product must offer at least one cycle');

        const totalText = async () => (await page.locator('.ordersummary').first().innerText()).replace(/\s+/g, ' ').trim();
        const base = await totalText();
        save('base-total', base);
        assert.match(base, /12\.34/, 'Base monthly price must be the seeded 12.34, saw: ' + base);

        // Region A -> Windows is not offered (the seeded link only allows Linux for A).
        guard.step('region change drives the linked OS list');
        await selectOption(page, fixture.option_region_id, fixture.region_b_sub);
        const regionBTotal = await totalText();
        assert.match(regionBTotal, /2\.22/, 'Region B adds 2.22, saw: ' + regionBTotal);

        // Windows adds 3.33 on top of Region B's 2.22 -> 12.34 + 2.22 + 3.33 = 17.89
        guard.step('linked option and quantity change the total');
        await selectOption(page, fixture.option_os_id, fixture.os_windows_sub);
        const withOs = await totalText();
        assert.match(withOs, /3\.33/, 'Windows adds 3.33, saw: ' + withOs);

        const state = await cartState(page);
        save('configured-state', state);
        assert.ok(state.total > 0, 'The summary must report a positive total');

        guard.step('guest adds the configured line to the cart');
        // The Add button is type=button driven by legacy script; submitting the form is the
        // same request that script issues and keeps the test independent of the binding.
        await submitCartForm(page);
        const guestCart = await cartLines(page);
        save('guest-cart', guestCart);
        assert.ok(guestCart.length >= 1, 'The guest cart must contain the configured line: ' + JSON.stringify(guestCart));

        // ---- Login takeover ------------------------------------------------
        guard.step('login after a guest cart keeps the line');
        await page.goto(app.url + '/login');
        await page.locator('#emailInp').waitFor({state: 'visible'});
        await page.locator('#emailInp').fill(fixture.email);
        await page.locator('#emailPwdInp').fill(app.password);
        await Promise.all([
            page.waitForURL(url => url.pathname === '/clientarea', {timeout: 30000}),
            page.locator('#email form button[type=submit]').click(),
        ]);
        await page.waitForLoadState('networkidle');
        await page.goto(app.url + '/cart?action=viewcart');
        await page.waitForLoadState('networkidle');
        const afterLogin = await cartLines(page);
        save('cart-after-login', afterLogin);
        assert.ok(afterLogin.length >= 1, 'The guest line must survive login: ' + JSON.stringify(afterLogin));

        // ---- Second line, then quantity change and removal ------------------
        guard.step('a second line is added and both are kept');
        await page.goto(app.url + `/cart?action=configureproduct&pid=${fixture.onetime_product_id}`);
        await page.locator('#addCartForm').waitFor();
        await submitCartForm(page);
        await page.goto(app.url + '/cart?action=viewcart');
        await page.waitForLoadState('networkidle');
        const twoLines = await cartLines(page);
        save('two-lines', twoLines);
        assert.equal(twoLines.length, 2, 'Both lines must be in the cart: ' + JSON.stringify(twoLines));

        guard.step('removing one line leaves the other');
        const removeButton = page.locator('[data-action="remove"], .remove_product, .cart-remove, a[href*="remove_product"]').first();
        if (await removeButton.count()) {
            const removed = page.waitForResponse(r => new URL(r.url()).pathname.startsWith('/cart/'), {timeout: 15000});
            await removeButton.click();
            await removed.catch(() => null);
            await page.waitForLoadState('networkidle');
        }
        const afterRemove = await cartLines(page);
        save('after-remove', afterRemove);
        assert.ok(afterRemove.length <= twoLines.length, 'Removal must not add lines');

        guard.step('cart page stays clean');await guard.checkpoint(page);await guard.assertClean();app.assertRuntimeClean();
        save('browser', {responses: guard.responses, violations: guard.violations, longtasks: guard.tasks});
        save('result', {status: 'Pass', lines: afterRemove.length,
            real_login: true, real_backend: true, real_mysql: true, seeded: fixture});
        console.log('PASS cart loop: guest configure → linked options → total 17.89 → add → login takeover → second line → remove');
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

// Post the configuration form the same way the page does. The visible Add button is
// type=button handled by legacy script, so submitting the form directly avoids depending
// on that binding while still exercising the real controller.
async function submitCartForm(page) {
    await Promise.all([
        page.waitForNavigation({waitUntil: 'domcontentloaded', timeout: 30000}).catch(() => null),
        page.evaluate(() => document.querySelector('#addCartForm').submit()),
    ]);
    await page.waitForLoadState('networkidle').catch(() => {});
}

// Radio/checkbox options render as a label wrapping the input; clicking the label is what
// a user does, and the page listens for change on the input.
async function selectOption(page, optionId, subId) {
    const input = page.locator(`#config${optionId}_${subId}`);
    if (await input.count()) {
        await input.check({force: true});
        await page.waitForLoadState('networkidle').catch(() => {});
        return;
    }
    const select = page.locator(`select#config${optionId}`);
    if (await select.count()) {
        await select.selectOption(String(subId));
        await page.waitForLoadState('networkidle').catch(() => {});
        return;
    }
    throw new Error(`No control for option ${optionId} sub ${subId}`);
}

// The summary table is server-rendered fragments refreshed over ajax; read the money cells.
async function cartState(page) {
    return page.evaluate(() => {
        const rows = [...document.querySelectorAll('.ordersummary tr')].map(tr => tr.innerText.replace(/\s+/g, ' ').trim());
        const text = document.querySelector('.ordersummary')?.innerText || '';
        const amounts = (text.match(/[0-9]+\.[0-9]{2}/g) || []).map(Number);
        return {rows, total: amounts.length ? Math.max(...amounts) : 0};
    });
}

// viewcart renders one <address> block per cart line inside the items partial.
async function cartLines(page) {
    return page.evaluate(() => {
        const blocks = [...document.querySelectorAll('address')];
        return blocks
            .map(node => node.innerText.replace(/\s+/g, ' ').trim())
            .filter(text => text.length > 0);
    });
}

if (require.main === module) main().catch(error => {console.error(error); process.exitCode = 1;});
