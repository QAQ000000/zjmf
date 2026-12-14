const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const {parseArgs} = require('node:util');
const {chromium, devices, webkit} = require('../../resources/admin/node_modules/playwright');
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
        '.zddbsx .std-1:nth-of-type(1)': [true, true, true, true],
        '.zddbsx .std-1:nth-of-type(2)': [true, true, true, true],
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

function rgb(value) {
    if (value.startsWith('#')) {
        const hex = value.slice(1);
        const channels = hex.length === 3 ? [...hex].map(digit => digit.repeat(2)) : hex.match(/../g);
        return channels.map(channel => parseInt(channel, 16));
    }
    if (value.startsWith('color(srgb ')) {
        return value.slice('color(srgb '.length, -1).split(/\s+/).slice(0, 3).map(channel => Number(channel) * 255);
    }
    assert.match(value, /^rgba?\(/);
    return value.match(/[\d.]+/g).slice(0, 3).map(Number);
}

function contrast(first, second) {
    const luminance = color => rgb(color)
        .map(value => value / 255)
        .map(value => value <= 0.04045 ? value / 12.92 : ((value + 0.055) / 1.055) ** 2.4)
        .reduce((total, value, index) => total + value * [0.2126, 0.7152, 0.0722][index], 0);
    const [darker, lighter] = [luminance(first), luminance(second)].sort((left, right) => left - right);
    return (lighter + 0.05) / (darker + 0.05);
}

async function palette(element, token = '') {
    await element.waitFor({state: 'visible'});
    return element.evaluate((node, tokenName) => {
        const css = getComputedStyle(node);
        let surface = css;
        for (let ancestor = node.parentElement;
            surface.backgroundColor === 'rgba(0, 0, 0, 0)' && ancestor;
            ancestor = ancestor.parentElement) {
            surface = getComputedStyle(ancestor);
        }
        return {
            text: css.color, background: surface.backgroundColor, image: css.backgroundImage,
            border: css.borderTopColor, outline: css.outlineStyle,
            token: css.getPropertyValue(tokenName).trim(),
        };
    }, token);
}

async function checkThemeColors(page, name, appearance, mobile) {
    const dark = appearance === 'dark';
    const read = (selector, token) => palette(page.locator(selector).first(), token);
    const readable = async selector => {
        const colors = await read(selector);
        const ratio = contrast(colors.text, colors.background);
        assert.ok(ratio >= 4.5, `${name} ${appearance} ${selector} text contrast is ${ratio.toFixed(2)}:1`);
    };
    const followsSurface = async (selector, token) => {
        const colors = await read(selector, token);
        assert.deepEqual(rgb(colors.background), rgb(colors.token), selector);
        assert.equal(colors.image, 'none', selector);
    };

    if (name === 'article-news' || name === 'article-help') {
        assert.equal(await page.locator('#viewcontent').count(), 0);
        if (dark) {
            await followsSurface('.qr-article .qr-card', '--qr-color-surface');
            await followsSurface('.qr-article .text-center', '--qr-color-surface');
        }
        for (const selector of ['.qr-article-content p', '.qr-article-content h2', '.qr-article-content a',
            '.qr-article-content blockquote', '.qr-article-content code', '.qr-article-content td']) await readable(selector);
        const pre = page.locator('.qr-article-content pre');
        assert.equal(await pre.evaluate(node => getComputedStyle(node).overflowX), 'auto');
        assert.equal(await page.locator('.qr-article-content table').count(), 1);
    }
    if (name === 'detail') {
        const notices = page.locator('.qr-service-notice');
        assert.equal(await notices.count(), 2);
        for (const panel of await notices.all()) {
            const surface = await palette(panel, '--qr-color-surface');
            if (dark) {
                assert.deepEqual(rgb(surface.background), rgb(surface.token));
                assert.equal(surface.image, 'none');
            }
            assert.ok(contrast(surface.text, surface.background) >= 4.5);
        }
        await readable('.qr-service-notice a');
        await readable('.qr-service-notice-hint');
        await readable('.qr-service-summary h1');
        await readable('.qr-service-domain');
    }
    if (name === 'verified') {
        await readable('.qr-verified-tutorial h3');
        await readable('.verified_not_certified .type-title');
        if (dark) assert.ok(contrast('#fff', (await read('.qr-verified-tutorial')).background) >= 10);
    }
    if (name === 'ticket') {
        await readable('.ticket-actions .qr-button.btn-danger');
        await readable('#filelist .deletefileBtn.qr-button');
        await readable('#addFileBtn');
        await readable('.qr-ticket-status');
        if (dark) assert.ok(contrast('#fff', (await read('.qr-ticket-thread')).background) >= 10);
    }
    if (name === 'ticket-start') {
        await readable('.qr-ticket-start .os-chat__textarea-box > div');
        await readable(mobile ? '.qr-ticket-start .os-tag .os-text' : '.qr-ticket-start .os-menu__item.is-active .os-text');
    }
    if (name === 'ticket-form') await readable('#addFileBtn');
    if (name === 'billing') {
        await readable('.qr-status.status-paid');
        await readable('.qr-status.status-unpaid');
        const sort = page.locator('th[prop="subtotal"]');
        assert.equal(await sort.getAttribute('aria-sort'), 'ascending');
        const ascending = await palette(sort.locator('.bx-caret-up'), '--qr-color-link');
        const descending = await palette(sort.locator('.bx-caret-down'));
        assert.deepEqual(rgb(ascending.text), rgb(ascending.token));
        assert.notEqual(ascending.text, descending.text);
    }
    if (name === 'service') {
        await readable('#serviceTbody .qr-status.status-active');
        await readable('#serviceTbody .qr-status.status-suspended');
    }
    if (dark && (name === 'service' || name === 'billing')) {
        const label = page.locator('label[for="customCheck"]');
        const boundary = await label.evaluate(node => getComputedStyle(node, '::before').borderTopColor);
        const ratio = contrast(boundary, (await read('th:has(#customCheck)')).background);
        assert.ok(ratio >= 3, `${name} checkbox boundary contrast is ${ratio.toFixed(2)}:1`);
    }
    if (name === 'addfunds') {
        const alternate = page.locator('.addfunds-payment[data-payment="e2e_alternate"]');
        const unselected = await palette(alternate, '--qr-color-surface');
        if (dark) assert.ok(contrast(unselected.border, unselected.token) >= 3);
        const radio = alternate.locator('input[type=radio]');
        await radio.focus();
        assert.notEqual((await palette(alternate)).outline, 'none');
        if (mobile) await alternate.click();
        else await radio.press('Space');
        assert.equal(await radio.isChecked(), true);
        const selected = await palette(alternate);
        assert.notEqual(selected.background, unselected.background);
        assert.ok(contrast(selected.text, selected.background) >= 4.5);
    }
    if (name === 'api') {
        await readable('#closeApi');
        await readable('.date-select-item-active');
        await page.waitForFunction(() => window.echarts?.getInstanceByDom(document.getElementById('api-charts-main'))?.getOption());
        const chart = await page.locator('#api-charts-main').evaluate(node => {
            const option = window.echarts.getInstanceByDom(node).getOption();
            const css = getComputedStyle(node);
            return {
                actual: [option.xAxis[0].axisLabel.color, option.yAxis[0].axisLabel.color, option.yAxis[0].splitLine.lineStyle.color],
                expected: ['muted', 'muted', 'border'].map(name => css.getPropertyValue('--qr-color-' + name).trim()),
            };
        });
        assert.deepEqual(chart.actual, chart.expected);
        assert.ok(contrast(chart.actual[0], (await read('#api-charts-main')).background) >= 4.5);
    }
    if (name === 'catalogue' || name === 'catalogue-products') {
        if (!mobile) await readable('.project-item-name > span');
        await readable('.firstgroup_item.active a');
        await readable('.firstgroup_item:not(.active) a');
        if (dark && name === 'catalogue') {
            await followsSurface('.qr-cart-catalog .qr-empty', '--qr-color-surface');
            await readable('.qr-cart-catalog .qr-empty .empty p');
        }
        if (name === 'catalogue-products') {
            await readable('.qr-cart-product .product-wrap-title');
            await readable('.secondgroup_item.active a');
        }
    }
    if (name === 'configure') {
        const banner = page.locator('.qr-cart-configure .subtop');
        if (dark && !mobile) {
            assert.equal(await banner.isVisible(), true);
            await followsSurface('.qr-cart-configure .subtop', '--qr-color-surface-muted');
            await readable('.qr-cart-configure .subtop-title');
        }
        if (mobile) {
            await readable('.qr-cart-configure .mobile-bottom-total .total');
            if (dark) await followsSurface('.qr-cart-configure .mobile-bottom-total', '--qr-color-surface');
        }
        const add = page.locator('#addToCartBtn:visible, #addToCartBtnTwo:visible').first();
        await readable('#addToCartBtn:visible, #addToCartBtnTwo:visible');
        await add.focus();
        await readable('#addToCartBtn:visible, #addToCartBtnTwo:visible');
    }
    if (name === 'checkout') {
        await readable('.qr-cart-checkout .qr-cart-muted');
        await readable('.qr-cart-checkout .qr-cart-item-price');
        await readable('.qr-cart-checkout .qr-cart-update');
        const alternate = page.locator('.addfunds-payment[data-payment="e2e_alternate"]');
        const surface = await palette(alternate, '--qr-color-surface');
        assert.ok(contrast(surface.text, surface.background) >= 4.5);
        if (dark) assert.ok(contrast(surface.border, surface.token) >= 3);
        const radio = alternate.locator('input[type="radio"]');
        await radio.focus();
        assert.notEqual((await palette(alternate)).outline, 'none');
        if (mobile) await alternate.click();
        else await radio.press('Space');
        assert.equal(await radio.isChecked(), true);
        assert.equal(await page.locator('.addfunds-payment:has(input:checked)').count(), 1);
        assert.equal(await page.locator('#paymt').isChecked(), false);
        assert.notEqual((await palette(alternate)).border, surface.border);
    }
    if (name === 'invoices') await readable('a[href="invoicelist?action=invoiceapply"]');
    if (name === 'overview') {
        await page.waitForFunction(() => window.echarts?.getInstanceByDom(document.getElementById('balanceCharts'))?.getOption());
        const chart = await page.locator('#balanceCharts').evaluate(node => {
            const options = window.echarts.getInstanceByDom(node).getOption();
            const title = options.title[0].textStyle.rich;
            const stops = options.series[0].axisLine.lineStyle.color;
            const css = getComputedStyle(node);
            return {
                actual: [title.a.color, title.c.color, stops[0][1], stops.at(-1)[1]],
                expected: ['link', 'muted', 'link', 'border'].map(name => css.getPropertyValue('--qr-color-' + name).trim()),
            };
        });
        assert.deepEqual(chart.actual, chart.expected);
        assert.ok(contrast(chart.actual[0], (await read('#balanceCharts')).background) >= 4.5);
        assert.ok(contrast(chart.actual[2], chart.actual[3]) >= 3);
    }
}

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
        await page.screenshot({
            path: path.join(output, `${name}-${expected}.png`), animations: 'disabled',
            mask: name === 'api' ? [page.locator('.api-manage-top-item .flex-between .api-manage-top-item-title').first()] : [],
        });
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

        const catalogue = `/cart?fid=${fixture.product_first_group_id}&gid=${fixture.product_group_id}`;
        const product = `/cart?action=configureproduct&pid=${fixture.product_id}`;
        guard.step('catalogue with linked product options opens its configuration');
        await visit(catalogue);
        await Promise.all([
            page.waitForURL(app.url + product, {waitUntil: 'networkidle'}),
            page.locator(`.qr-cart-buy[href="${product}"]`).click(),
        ]);
        await Promise.all([page.waitForURL(url => url.searchParams.get('action') === 'viewcart'),
            page.locator(contextOptions.isMobile ? '#addToCartBtnTwo' : '#addToCartBtn').click()]);
        await page.waitForLoadState('networkidle');

        const pages = {
            'article-news': '/newsview?id=99601', 'article-help': '/knowledgebaseview?id=99701',
            overview: '/clientarea', news: '/news', service: '/service', detail: `/servicedetail?id=${fixture.host_id}`,
            verified: '/verified', api: '/apimanage', billing: '/billing?sort=asc&orderby=subtotal', addfunds: '/addfunds',
            invoices: '/invoicelist', ticket: `/viewticket?tid=${fixture.ticket_thread_id}`,
            'ticket-start': '/submitticket', 'ticket-form': `/submitticket?step=2&dptid=${fixture.department_id}`,
            catalogue: '/cart', 'catalogue-products': catalogue,
            configure: product, checkout: '/cart?action=viewcart',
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
                await checkThemeColors(page, name, appearance, contextOptions.isMobile);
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
        await app.scenario('home', {step: 'prepare-openapi'});
        await app.scenario('home', {step: 'enable-certifi'});
        for (const [label, engine, options] of [
            ['chromium-desktop', chromium, {viewport: {width: 1440, height: 1000}}],
            ['webkit-mobile', webkit, {
                viewport: devices['iPhone 13'].viewport, userAgent: devices['iPhone 13'].userAgent, isMobile: true, hasTouch: true,
            }],
        ]) {
            const browser = await engine.launch();
            const folder = path.join(output, label);
            fs.mkdirSync(folder);
            try {
                await captureTheme(browser, options, app, fixture, folder);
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
