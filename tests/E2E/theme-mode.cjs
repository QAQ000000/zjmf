const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const {parseArgs} = require('node:util');
const {chromium, webkit} = require('../../resources/admin/node_modules/playwright');
const {createApplication} = require('./support/application.cjs');
const {observe} = require('./support/browser-guard.cjs');

const geometryTargets = {
    register: {
        '#emailInp': [true, true, true, true],
        '#email #code': [true, false, false, true],
        '#email #code + .input-group-append button': [false, true, true, false],
    },
    overview: {
        '.qr-card': [true, true, true, true],
        '._ov-block-item': [true, true, true, true],
    },
    news: {
        '.card:has(#searchInp)': [true, true, true, true],
        '#searchInp': [true, true, true, true],
    },
    configure: {
        '.qr-cart-heading': [true, true, false, false],
        '.qr-cart-options': [false, false, true, true],
    },
    checkout: {'#submit-form .qr-card': [true, true, true, true]},
    'checkout-remove-modal': {'#customModal .modal-content': [true, true, true, true]},
};

async function captureTheme(browser, contextOptions, app, fixture, output) {
    const context = await browser.newContext(contextOptions);
    const guard = observe(context, app.url);
    await guard.install();
    const page = await context.newPage();
    const toggle = page.locator('[data-theme-toggle]:visible');
    const mode = () => page.locator('body').getAttribute('data-theme');
    const results = {};

    async function visit(url) {
        const response = await page.goto(app.url + url, {waitUntil: 'networkidle'});
        assert.equal(response.status(), 200, url);
        assert.equal(new URL(page.url()).pathname, new URL(url, app.url).pathname, url);
    }

    async function switchMode(next) {
        await toggle.waitFor({state: 'visible'});
        assert.equal(await toggle.count(), 1);
        const oldUrl = page.url();
        const documentUrl = oldUrl.split('#')[0];
        const [response] = await Promise.all([
            page.waitForResponse(response => response.url() === documentUrl
                && response.request().isNavigationRequest() && response.request().method() === 'GET'),
            toggle.click(),
        ]);
        assert.equal(response.status(), 200);
        await page.waitForFunction(({url, next}) => location.href === url && document.body?.dataset.theme === next,
            {url: oldUrl, next});
        await page.waitForLoadState('networkidle');
        assert.equal(page.url(), oldUrl);
        assert.equal(await mode(), next);
        const cookie = (await context.cookies()).find(entry => entry.name === 'zjmf_theme_mode');
        assert.equal(cookie?.value, next);
        assert.equal(cookie.path, '/');
        assert.equal(cookie.sameSite, 'Lax');
    }

    async function capture(name, expected) {
        assert.equal(await mode(), expected, name);
        const style = await page.evaluate(async () => {
            await document.fonts.ready;
            const body = getComputedStyle(document.body);
            return {background: body.backgroundColor, color: body.color,
                width: document.documentElement.scrollWidth, viewport: window.innerWidth};
        });
        assert.ok(style.width <= style.viewport + 1, `${name} ${expected} overflows (${style.width} > ${style.viewport})`);
        const light = results[name]?.light;
        if (expected === 'dark' && light) {
            assert.notEqual(style.background, light.background, name);
            assert.notEqual(style.color, light.color, name);
        }
        const geometry = {};
        for (const [selector, rounded] of Object.entries(geometryTargets[name] ?? {})) {
            const element = page.locator(selector).first();
            await element.waitFor({state: 'visible'});
            const surface = await element.evaluate(node => {
                const style = getComputedStyle(node);
                return {
                    corners: [style.borderTopLeftRadius, style.borderTopRightRadius,
                        style.borderBottomRightRadius, style.borderBottomLeftRadius],
                    background: style.backgroundColor,
                    backgroundImage: style.backgroundImage,
                };
            });
            const label = `${name} ${expected} ${selector}`;
            assert.deepEqual(surface.corners.map(radius => parseFloat(radius) > 0), rounded, label);
            if (light) {
                assert.deepEqual(surface.corners, light.geometry[selector].corners, label);
            }
            geometry[selector] = surface;
        }
        (results[name] ??= {})[expected] = {...style, geometry};
        await page.screenshot({path: path.join(output, `${name}-${expected}.png`), animations: 'disabled'});
        await guard.checkpoint(page);
        return geometry;
    }

    try {
        guard.step('registration geometry');
        await visit('/register?action=email');
        await capture('register', 'light');
        await switchMode('dark');
        await capture('register', 'dark');
        await switchMode('light');

        guard.step('login and theme choice');
        await visit('/login#theme-mode-check');
        await capture('login', 'light');
        await switchMode('dark');
        await capture('login', 'dark');
        await page.locator('#emailInp').fill(fixture.email);
        const [challenge] = await Promise.all([
            page.waitForResponse(response => {
                const url = new URL(response.url());
                return url.pathname === '/verify' && url.searchParams.get('account') === fixture.email;
            }),
            page.locator('#emailPwdInp').fill(app.password),
        ]);
        assert.equal((await challenge.json()).status, 200);
        await Promise.all([page.waitForURL(url => url.pathname === '/clientarea'),
            page.locator('#email form button[type=submit]').click()]);
        await page.waitForLoadState('networkidle');
        assert.equal(await mode(), 'dark', 'Login must preserve theme choice');
        await switchMode('light');

        const product = `/cart?action=configureproduct&pid=${fixture.product_id}`;
        await visit(product);
        await Promise.all([page.waitForURL(url => url.searchParams.get('action') === 'viewcart'),
            page.locator('#addToCartBtn').click()]);
        await page.waitForLoadState('networkidle');

        const pages = {
            overview: '/clientarea', news: '/news', service: '/service', detail: `/servicedetail?id=${fixture.host_id}`,
            invoices: '/invoicelist', ticket: `/viewticket?id=${fixture.ticket_id}`,
            catalogue: '/cart', configure: product, checkout: '/cart?action=viewcart',
        };
        for (const appearance of ['light', 'dark']) {
            if (appearance === 'dark') await switchMode('dark');
            for (const [name, url] of Object.entries(pages)) {
                guard.step(`${name} ${appearance}`);
                await visit(url);
                if (name === 'service') {
                    const badgeBackground = status => page.locator(`#serviceTbody .qr-status.status-${status}`)
                        .evaluate(node => getComputedStyle(node).backgroundColor);
                    const [active, suspended] = await Promise.all([badgeBackground('active'), badgeBackground('suspended')]);
                    assert.notEqual(active, suspended, `Service status colors must be distinct in ${appearance} mode`);
                }
                await capture(name, appearance);
            }
            guard.step(`checkout remove modal ${appearance}`);
            await page.locator('[data-cart-remove]').first().click();
            const selector = '#customModal .modal-content';
            const geometry = await capture('checkout-remove-modal', appearance);
            if (appearance === 'dark') {
                const modal = geometry[selector];
                assert.equal(modal.background, results.checkout.dark.geometry['#submit-form .qr-card'].background);
                assert.notEqual(modal.background, results['checkout-remove-modal'].light.geometry[selector].background);
                assert.equal(modal.backgroundImage, 'none', 'Dark modal must not inherit the light gradient');
            }
            await page.locator('#customModal .close').click();
            await page.locator('#customModal').waitFor({state: 'hidden'});
        }
        if (!contextOptions.isMobile) {
            guard.step('invoice PDF in dark mode');
            await visit(`/viewbilling?id=${fixture.paid_invoice_id}`);
            const invoice = page.locator('#pdfCentent');
            assert.equal(await invoice.evaluate(node => getComputedStyle(node).backgroundColor), 'rgb(255, 255, 255)');
            const [download] = await Promise.all([page.waitForEvent('download'), page.locator('.pdfdownload').click()]);
            const pdf = fs.readFileSync(await download.path());
            assert.equal(pdf.subarray(0, 5).toString(), '%PDF-');
            await download.saveAs(path.join(output, 'invoice-dark.pdf'));
            await guard.checkpoint(page);
        }
        await guard.assertClean();
        fs.writeFileSync(path.join(output, 'result.json'), JSON.stringify(results, null, 2));
    } finally {
        await context.close();
    }
}

async function main() {
    const {values} = parseArgs({options: {candidate: {type: 'string'}, output: {type: 'string'}}});
    const output = path.resolve(values.output || 'output/playwright/theme-mode-' + Date.now());
    fs.mkdirSync(output, {recursive: true});
    const app = await createApplication({candidate: values.candidate, output, frontend: true});
    try {
        const fixture = await app.scenario('home', {step: 'seed', password: app.password, theme_geometry: true});
        for (const [label, engine, viewport] of [
            ['chromium-desktop', chromium, {width: 1440, height: 1000}],
            ['webkit-mobile', webkit, {width: 390, height: 844}],
        ]) {
            const browser = await engine.launch();
            const folder = path.join(output, label);
            fs.mkdirSync(folder);
            try {
                await captureTheme(browser, {viewport, isMobile: label === 'webkit-mobile', hasTouch: label === 'webkit-mobile'}, app, fixture, folder);
                console.log(`${label} theme switching and screenshots passed`);
            } finally {
                await browser.close();
            }
        }
        app.assertRuntimeClean();
    } finally {
        await app.close();
    }
}

if (require.main === module) main().catch(error => { console.error(error); process.exitCode = 1; });
