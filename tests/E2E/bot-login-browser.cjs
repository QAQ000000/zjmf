const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const {parseArgs} = require('node:util');
const {chromium} = require('../../resources/admin/node_modules/playwright');
const {createApplication} = require('./support/application.cjs');
const {observe} = require('./support/browser-guard.cjs');

async function main() {
    const {values} = parseArgs({options: {candidate: {type: 'string'}, output: {type: 'string'}}});
    const output = path.resolve(values.output || 'output/playwright/bot-login-' + Date.now());
    fs.mkdirSync(output, {recursive: true});assert.equal(fs.readdirSync(output).length, 0);
    const save = (name, value) => fs.writeFileSync(path.join(output, name + '.json'), JSON.stringify(value, null, 2));
    const app = await createApplication({candidate: values.candidate, output, frontend: true});
    const phases = [];
    let browser, page, visitor, adminGuard, clientGuard;
    try {
        const fixture = await app.scenario('bot-login', {step: 'seed', password: app.password});save('fixture', fixture);
        browser = await chromium.launch({executablePath: process.env.PLAYWRIGHT_CHROMIUM_EXECUTABLE});
        const admin = await browser.newContext({viewport: {width: 1440, height: 1100}});
        const client = await browser.newContext({viewport: {width: 1440, height: 1100}});
        adminGuard = observe(admin, app.url);clientGuard = observe(client, app.url);
        await adminGuard.install();await clientGuard.install();
        await admin.addInitScript(() => {
            if (!/^https?:$/.test(location.protocol)) return;
            localStorage.setItem('zjmf_lang_type', 'CN');localStorage.setItem('zjmf_lang_file_name', 'zh');
        });
        page = await admin.newPage();visitor = await client.newPage();
        page.setDefaultTimeout(20000);visitor.setDefaultTimeout(20000);
        const mark = name => {phases.push(name);adminGuard.step(name);clientGuard.step(name);};
        const snapshot = async name => {const data = await app.scenario('bot-login', {step: 'snapshot'});save(name, data);return data;};
        const request = async (target, pathname, method, action) => {
            const pending = target.waitForResponse(response => new URL(response.url()).pathname === pathname && response.request().method() === method);
            await action();const response = await pending;const data = await response.json();
            assert.equal(response.status(), 200);assert.equal(data.status, 200, JSON.stringify(data));return data;
        };
        const adminLogin = async () => {
            await page.goto(app.url + '/admin/#/login');
            await page.locator('input').first().fill('codex-e2e-admin');await page.locator('input[type=password]').fill(app.password);
            await request(page, '/admin/login', 'POST', () => page.getByRole('button', {name: '登录', exact: true}).click());
            await page.waitForURL(url => !url.hash.includes('/login'));
            await page.goto(app.url + '/admin/#/edit-person');await page.locator('[data-testid=bot-bindings]').getByText('Legacy admin', {exact: true}).waitFor();
        };
        const clientLogin = async () => {
            await visitor.goto(app.url + '/login');await visitor.locator('#emailInp').fill(fixture.email);
            await visitor.locator('#emailPwdInp').fill(app.password);
            await Promise.all([visitor.waitForURL(url => url.pathname === '/clientarea'), visitor.locator('#email form button[type=submit]').click()]);
            await visitor.goto(app.url + '/security');await visitor.locator('#bot-bindings').getByText('Telegram · Legacy client', {exact: true}).waitFor();
        };
        const clientLogout = async () => {
            await visitor.locator('#page-header-user-dropdown').click();
            await Promise.all([visitor.waitForURL(url => url.pathname === '/login'), visitor.locator('form[action="/logout"] button').click()]);
        };
        const consume = async name => {save(name + '-worker', await app.scenario('bot-login', {step: 'consume'}));return snapshot(name);};
        const sends = data => data.calls.filter(call => call.method === 'sendMessage');
        const assertPreferences = data => {
            const bindings = Object.fromEntries(data.bindings.map(row => [row.owner_type, JSON.parse(row.preferences)]));
            assert.equal(bindings.client.product, false);assert.equal(bindings.admin.ticket, false);return bindings;
        };

        mark('legacy bindings without security preference receive real administrator and customer login alerts');
        const initial = await snapshot('legacy-bindings');
        assert.ok(initial.bindings.every(row => !Object.hasOwn(JSON.parse(row.preferences), 'security')));
        await adminLogin();await clientLogin();
        let data = await consume('first-logins');assert.equal(data.deliveries.length, 2);assert.equal(sends(data).length, 2);
        for (const type of ['client', 'admin']) {
            const delivery = data.deliveries.find(row => row.owner_type === type);
            assert.equal(delivery.owner_id, type === 'client' ? 2 : 1);assert.equal(delivery.status, 'sent');assert.equal(delivery.category, 'security');
            const details = data[type], ip = type === 'client' ? details.lastloginip : details.last_login_ip;
            assert.equal(ip, '127.0.0.1');assert.ok(delivery.content.includes(ip));assert.ok(delivery.content.includes(details.login_time));
            assert.ok(sends(data).some(call => String(call.payload.chat_id) === fixture[type + '_chat'] && call.payload.text === delivery.content));
            assert.equal(delivery.context[type === 'client' ? 'client_id' : 'admin_id'], type === 'client' ? 2 : 1);
        }
        assertPreferences(data);
        await visitor.screenshot({path: path.join(output, 'client-security.png'), fullPage: true});
        mark('administrator logout and subsequent true login produce only a new self notification');
        await page.locator('.user-logo').hover();
        await request(page, '/admin/logout', 'POST', () => page.locator('.el-dropdown-menu').getByText('退出登录', {exact: true}).click());
        await page.waitForURL(url => url.hash === '#/login');await adminLogin();
        data = await consume('admin-relogin');assert.equal(data.deliveries.length, 3);assert.equal(sends(data).length, 3);
        assert.equal(data.deliveries.at(-1).owner_type, 'admin');
        assert.equal(data.deliveries.filter(row => row.owner_type === 'client').length, 1);

        mark('customer DOM security opt-out blocks a real subsequent login and keeps previous product opt-out');
        await request(visitor, '/bots/telegram/binding', 'PUT', () => visitor.locator('input[data-preference=security]').uncheck());
        data = await snapshot('security-disabled');assert.equal(assertPreferences(data).client.security, false);
        await clientLogout();await clientLogin();data = await consume('opt-out-login');
        assert.equal(data.deliveries.length, 3);assert.equal(sends(data).length, 3);
        await request(visitor, '/bots/telegram/binding', 'PUT', () => visitor.locator('input[data-preference=security]').check());
        data = await snapshot('security-restored');assert.equal(assertPreferences(data).client.security, true);

        mark('the actual template editor disables only robot login delivery despite enabled security preference');
        await page.goto(app.url + '/admin/#/email-edit?id=' + fixture.login_template_id + '&type=general');
        const editor = page.locator('[data-testid=bot-template-editor]').first();await editor.locator('textarea').waitFor();
        const sourceButton = page.locator('.tinymce .mce-i-code').first().locator('..');
        await sourceButton.click();let sourceDialog = page.locator('.mce-window:visible');
        const originalSource = await sourceDialog.locator('textarea').inputValue();
        assert.ok(originalSource.includes('src="{SYSTEM_EMAIL_LOGO_URL}"'));
        const normalImage = '/admin/img/sys-logo.18a7d44b.png';
        const markup = '<img src="' + normalImage + '" alt="E2E ordinary image" />';
        await sourceDialog.locator('textarea').fill(originalSource.replace('</body>', markup + '</body>'));
        await sourceDialog.locator('button').filter({hasText: /^确定$/}).click();
        await page.frameLocator('.tinymce iframe').first().locator('img[alt="E2E ordinary image"]').waitFor();
        await sourceButton.click();sourceDialog = page.locator('.mce-window:visible');
        const serialized = await sourceDialog.locator('textarea').inputValue();
        assert.ok(serialized.includes('src="{SYSTEM_EMAIL_LOGO_URL}"'));
        assert.ok(serialized.includes('src="' + normalImage + '"'));
        assert.ok(!serialized.includes('data:image/gif'));
        save('template-image-roundtrip', {token_preserved: true, normal_url_preserved: true, placeholder_not_serialized: true});
        await sourceDialog.locator('button').filter({hasText: /^取消$/}).click();
        await editor.locator('.el-switch').click();
        await request(page, '/admin/bots/templates/' + fixture.login_template_id, 'PUT', () => editor.getByRole('button', {name: '保存机器人设置', exact: true}).click());
        data = await snapshot('login-template-disabled');assert.equal(Number(data.templates.find(row => Number(row.id) === Number(fixture.login_template_id)).bot_disabled), 1);
        await clientLogout();await clientLogin();data = await consume('template-disabled-login');
        assert.equal(data.deliveries.length, 3);assert.equal(sends(data).length, 3);
        await editor.locator('.el-switch').click();
        await request(page, '/admin/bots/templates/' + fixture.login_template_id, 'PUT', () => editor.getByRole('button', {name: '保存机器人设置', exact: true}).click());
        await clientLogout();await clientLogin();data = await consume('template-restored-login');
        assert.equal(data.deliveries.length, 4);assert.equal(sends(data).length, 4);assert.equal(data.deliveries.at(-1).owner_type, 'client');
        assert.equal(data.jobs, 0);assert.equal(data.failed_jobs, 0);assertPreferences(data);
        assert.deepEqual(data.templates.map(row => row.mail_sha256), initial.templates.map(row => row.mail_sha256));
        await adminGuard.checkpoint(page);await clientGuard.checkpoint(visitor);
        await adminGuard.assertClean();await clientGuard.assertClean();app.assertRuntimeClean();
        save('browser', {admin: {responses: adminGuard.responses, violations: adminGuard.violations},
            client: {responses: clientGuard.responses, violations: clientGuard.violations}});
        save('result', {status: 'Pass', phases, real_login: true, real_backend: true, real_mysql: true,
            telegram_http_stub_only: true, stubbed_business_routes: false});
        console.log('PASS real login alerts, legacy preferences, owner isolation, security opt-out and template disable');
    } catch (error) {
        if (page) await page.screenshot({path: path.join(output, 'admin-failure.png'), fullPage: true}).catch(() => {});
        if (visitor) await visitor.screenshot({path: path.join(output, 'client-failure.png'), fullPage: true}).catch(() => {});
        save('result', {status: 'Fail', phases, message: error.message, stack: error.stack,
            admin_violations: adminGuard?.violations, client_violations: clientGuard?.violations});throw error;
    } finally {
        if (browser) await browser.close();await app.close();
    }
}
main().catch(error => {console.error(error);process.exitCode = 1;});
