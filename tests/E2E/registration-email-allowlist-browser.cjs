const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const {chromium} = require('../../resources/admin/node_modules/playwright');
const {createApplication} = require('./support/application.cjs');
const {observe} = require('./support/browser-guard.cjs');

const menuPath = '/general-settings/general';
const readPath = '/admin/config_general/register_login_page';
const writePath = '/admin/config_general/register_login';

function menuTrail(items, parents = []) {
    for (const item of items || []) {
        const trail = [...parents, item];
        const found = menuTrail(item.list, trail);
        if (found) return found;
        if (item.url === menuPath) return trail;
    }
}

async function main() {
    const output = path.resolve(process.env.ALLOWLIST_E2E_OUTPUT || 'output/playwright/registration-email-allowlist-' + Date.now());
    fs.mkdirSync(output, {recursive: true});
    const app = await createApplication({candidate: process.env.ALLOWLIST_E2E_CANDIDATE, output, frontend: true});
    let browser;
    try {
        browser = await chromium.launch({executablePath: process.env.PLAYWRIGHT_CHROMIUM_EXECUTABLE});
        const context = await browser.newContext({viewport: {width: 1440, height: 1000}});
        const guard = observe(context, app.url);
        await guard.install();
        await context.addInitScript(() => {
            if (!/^https?:$/.test(location.protocol)) return;
            localStorage.setItem('zjmf_lang_type', 'CN');
            localStorage.setItem('zjmf_lang_file_name', 'zh');
        });
        const page = await context.newPage();
        const waitFor = (method, endpoint) => page.waitForResponse(response =>
            response.request().method() === method && new URL(response.url()).pathname === endpoint);
        await page.goto(app.url + '/admin/#/login');
        await page.locator('input').first().fill('codex-e2e-admin');
        await page.locator('input[type=password]').first().fill(app.password);
        await page.getByRole('button', {name: '登录', exact: true}).click();
        await page.waitForURL(url => !url.hash.includes('/login'));
        await page.waitForLoadState('networkidle');

        const trail = menuTrail(await page.evaluate(() => JSON.parse(localStorage.getItem('menuList'))));
        assert.ok(trail?.length >= 2);
        const top = page.locator('.top_navs > ul > li').filter({hasText: new RegExp(`^${trail[0].title}\\s*`)});
        if (await top.locator('.el-submenu__title').count()) {
            await top.locator('.el-submenu__title').hover();
            await page.locator('.el-menu--horizontal:visible a.firstlevel').filter({hasText: trail[1].title}).click();
        } else {
            await top.locator('a.firstlevel').click();
        }
        await page.waitForURL(url => url.hash === '#' + menuPath);
        const settingsLink = page.getByTestId('registration-email-allowlist-link');
        const [initial] = await Promise.all([waitFor('GET', readPath), settingsLink.click()]);
        assert.equal((await initial.json()).data.register_email_allowlist_enabled, 0);
        const toggle = page.getByTestId('register-email-allowlist-enabled');
        const domainField = 'textarea[data-testid="register-email-allowlist"], [data-testid="register-email-allowlist"] textarea';
        const textarea = page.locator(domainField);
        const save = page.getByRole('button', {name: '保存更改', exact: true});
        await page.waitForFunction(selector => document.querySelector(selector)?.value.includes('qq.com'), domainField);
        assert.equal(await toggle.locator('input').isChecked(), false);
        assert.match(await textarea.inputValue(), /^qq\.com$/m);
        assert.match(await textarea.inputValue(), /^gmail\.com$/m);

        await toggle.click();
        await textarea.fill('@Example.TEST, QQ.COM\nexample.test');
        const [response, readback] = await Promise.all([waitFor('POST', writePath), waitFor('GET', readPath), save.click()]);
        assert.equal((await response.json()).status, 200);
        const expected = 'example.test\nqq.com';
        assert.equal((await readback.json()).data.register_email_allowlist, expected);
        const [reloaded] = await Promise.all([waitFor('GET', readPath), page.reload()]);
        const {data} = await reloaded.json();
        assert.equal(data.register_email_allowlist_enabled, 1);
        assert.equal(data.register_email_allowlist, expected);

        await textarea.fill('https://example.test');
        guard.expect({method: 'POST', path: writePath, http: 200, business: 400});
        const [rejected] = await Promise.all([waitFor('POST', writePath), save.click()]);
        assert.equal((await rejected.json()).status, 400);
        await page.getByText('请填写有效的邮箱域名', {exact: true}).waitFor();
        const [saved] = await Promise.all([waitFor('GET', readPath), page.reload()]);
        assert.equal((await saved.json()).data.register_email_allowlist, expected);
        await page.goto(app.url + '/admin/#/login-register');
        const [legacy] = await Promise.all([waitFor('GET', readPath), settingsLink.click()]);
        assert.equal((await legacy.json()).data.register_email_allowlist, expected);
        await guard.checkpoint(page);
        await guard.assertClean();
        app.assertRuntimeClean();
        console.log('PASS real admin menu, default allowlist, normalized save and reload, and rejected invalid edit');
    } finally {
        if (browser) await browser.close();
        await app.close();
    }
}

main().catch(error => {console.error(error); process.exitCode = 1;});
