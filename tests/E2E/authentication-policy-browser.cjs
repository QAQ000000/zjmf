const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const {parseArgs} = require('node:util');
const {chromium} = require('../../resources/admin/node_modules/playwright');
const {createApplication} = require('./support/application.cjs');
const {observe} = require('./support/browser-guard.cjs');

async function main() {
    const {values} = parseArgs({options: {candidate: {type: 'string'}, output: {type: 'string'}}});
    const output = path.resolve(values.output || 'output/playwright/authentication-policy-' + Date.now());
    fs.mkdirSync(output, {recursive: true});assert.equal(fs.readdirSync(output).length, 0);
    const app = await createApplication({candidate: values.candidate, output, frontend: true});
    const save = (name, value) => fs.writeFileSync(path.join(output, name + '.json'), JSON.stringify(value, null, 2));
    let browser, page, visitor, guard, visitorGuard, attemptPage, attemptGuard;
    const phases = [];
    try {
        const fixture = await app.scenario('authentication-policy', {step: 'seed', password: app.password});
        browser = await chromium.launch({executablePath: process.env.PLAYWRIGHT_CHROMIUM_EXECUTABLE});
        const admin = await browser.newContext({viewport: {width: 1440, height: 1000}});
        const client = await browser.newContext({viewport: {width: 1440, height: 1000}});
        const attempts = await browser.newContext({viewport: {width: 1440, height: 1000}});
        guard = observe(admin, app.url);visitorGuard = observe(client, app.url);attemptGuard = observe(attempts, app.url);
        visitorGuard.acceptBusiness({method: 'POST', path: '/check_order', statuses: [1000, 1001]});
        await guard.install();await visitorGuard.install();await attemptGuard.install();
        for (const context of [admin, attempts]) await context.addInitScript(() => {
            if (!/^https?:$/.test(location.protocol)) return;
            localStorage.setItem('zjmf_lang_type', 'CN');localStorage.setItem('zjmf_lang_file_name', 'zh');
        });
        page = await admin.newPage();visitor = await client.newPage();attemptPage = await attempts.newPage();
        for (const target of [page, visitor, attemptPage]) target.setDefaultTimeout(20000);
        const mark = name => {phases.push(name);for (const monitor of [guard, visitorGuard, attemptGuard]) monitor.step(name);};
        mark('real administrator login ignores retired automatic account locks');
        await page.goto(app.url + '/admin/#/login');await page.locator('input').first().fill('codex-e2e-admin');
        await page.locator('input[type=password]').fill(app.password);
        await page.getByRole('button', {name: '登录', exact: true}).click();
        await page.waitForURL(url => !url.hash.includes('/login'));await page.waitForLoadState('networkidle');
        mark('security policy saves through actual compiled controls');
        await page.goto(app.url + '/admin/#/general-settings/safe');
        const settings = [
            ['管理员账号与IP失败次数', 'admin_login_pair_limit', 2], ['管理员单IP失败次数', 'admin_login_ip_limit', 5],
            ['登录计数窗口', 'admin_login_window', 30], ['登录限制时长', 'admin_login_cooldown', 30],
            ['客户账号与IP失败次数', 'client_login_pair_limit', 2], ['客户单IP失败次数', 'client_login_ip_limit', 5],
            ['客户登录计数窗口', 'client_login_window', 30], ['客户登录限制时长', 'client_login_cooldown', 30],
            ['资源池账号与IP失败次数', 'resource_api_login_pair_limit', 2], ['资源池单IP失败次数', 'resource_api_login_ip_limit', 5],
            ['资源池登录计数窗口', 'resource_api_login_window', 30], ['资源池登录限制时长', 'resource_api_login_cooldown', 30],
            ['重置验证码有效期', 'password_reset_code_ttl', 60], ['重置验证码尝试次数', 'password_reset_max_attempts', 2],
        ];
        for (const [label, , value] of settings) {
            const input = page.locator('.el-form-item').filter({has: page.getByText(label, {exact: true})}).locator('input');
            await input.fill(String(value));await input.blur();
        }
        const [saved] = await Promise.all([
            page.waitForResponse(r => new URL(r.url()).pathname === '/admin/config_general/safe' && r.request().method() === 'POST'),
            page.getByRole('button', {name: '保存更改', exact: true}).click(),
        ]);
        assert.equal((await saved.json()).status, 200);
        const payload = saved.request().postDataJSON();
        assert.equal(Object.hasOwn(payload, 'invalid_logins_banlength'), false);
        const snapshot = await app.scenario('authentication-policy', {step: 'snapshot', password: app.password});
        for (const [, key, value] of settings) assert.equal(snapshot.policy[key], value);
        await page.reload();
        await page.waitForLoadState('networkidle');
        await page.locator('.el-form-item').filter({has: page.getByText(settings[0][0], {exact: true})}).locator('input').waitFor();
        for (const [label, , value] of settings) {
            const input = page.locator('.el-form-item').filter({has: page.getByText(label, {exact: true})}).locator('input');
            await input.waitFor();assert.equal(await input.inputValue(), String(value));
        }
        mark('bounded negative login checks enforce the configured source cooldown');
        await attemptPage.goto(app.url + '/admin/#/login');
        await attemptPage.locator('input').first().fill('codex-e2e-admin');
        await attemptPage.locator('input[type=password]').fill('Synthetic-invalid-password');
        for (let attempt = 1; attempt <= 2; attempt++) {
            attemptGuard.expect({method: 'POST', path: '/admin/login', business: 400});
            const [response] = await Promise.all([
                attemptPage.waitForResponse(r => new URL(r.url()).pathname === '/admin/login' && r.request().method() === 'POST'),
                attemptPage.getByRole('button', {name: '登录', exact: true}).click(),
            ]);
            const data = await response.json();assert.equal(data.status, 400);
            if (attempt === 1) assert.equal(data.msg, '账号或密码错误');
            else assert.ok(data.retry_after > 0 && data.retry_after <= 30);
        }
        mark('the existing administrator session remains usable during source cooldown');
        await page.reload();await page.getByRole('button', {name: '保存更改', exact: true}).waitFor();
        await page.waitForLoadState('networkidle');
        mark('the existing client session is created through the real login form');
        await visitor.goto(app.url + '/login');await visitor.locator('#emailInp').fill(fixture.email);
        await visitor.locator('#emailPwdInp').fill(app.password);
        await Promise.all([visitor.waitForURL(url => url.pathname === '/clientarea'), visitor.locator('#email form button[type=submit]').click()]);
        await visitor.locator('#page-header-user-dropdown').click();
        await Promise.all([visitor.waitForURL(url => url.pathname === '/login'), visitor.locator('form[action="/logout"] button').click()]);
        mark('Home OpenAPI and direct authorization share the client attempt budget');
        await visitor.locator('#emailInp').fill(fixture.email);
        await visitor.locator('#emailPwdInp').fill('Synthetic-invalid-client-password');
        await Promise.all([visitor.waitForNavigation(), visitor.locator('#email form button[type=submit]').click()]);
        await visitor.getByText('账号或密码错误', {exact: true}).waitFor();
        const apiFailure = await client.request.post(app.url + '/openapi/login', {
            data: {email: {email: fixture.email, password: 'Synthetic-invalid-api-password'}},
        });
        assert.equal(apiFailure.status(), 200);
        const apiData = await apiFailure.json();assert.equal(apiData.status, 400);
        assert.ok(apiData.retry_after > 0 && apiData.retry_after <= 30);
        const blockedDirect = await client.request.post(app.url + '/api/oauth/accountGetAccessTokenDirect', {
            data: {account: fixture.email, password: app.password},
        });
        assert.equal(blockedDirect.status(), 200);
        const directData = await blockedDirect.json();assert.equal(directData.status, 400);
        assert.ok(directData.retry_after > 0 && directData.retry_after <= 30);
        assert.equal(Object.hasOwn(directData.data || {}, 'access_token'), false);
        const shared = await app.scenario('authentication-policy', {step: 'snapshot', password: app.password});
        assert.equal(shared.password_matches, true);assert.equal(shared.legacy_client_lock, 1);
        mark('reset attempts exhaust only the current challenge and a new challenge can reset the password');
        assert.equal((await app.scenario('authentication-policy', {step: 'issue-reset'})).issued, true);
        const newPassword = 'Synthetic-new-password-2026!';
        for (const code of ['000000', '000001', '246810']) {
            await resetForm(code, newPassword);
            await visitor.getByText(code === '246810' ? '验证码已过期' : '验证码错误', {exact: true}).waitFor();
            const data = await app.scenario('authentication-policy', {step: 'snapshot', password: app.password});
            assert.equal(data.password_matches, true);
        }
        assert.equal((await app.scenario('authentication-policy', {step: 'snapshot', password: app.password})).challenge_exists, false);
        const replacementCode = '135791';
        assert.equal((await app.scenario('authentication-policy', {step: 'issue-reset', code: replacementCode})).issued, true);
        await resetForm(replacementCode, newPassword);await visitor.getByText('修改成功', {exact: true}).waitFor();
        const final = await app.scenario('authentication-policy', {step: 'snapshot', password: newPassword});
        assert.equal(final.password_matches, true);assert.equal(final.challenge_exists, false);
        assert.equal(Number(final.admin_status), 1);assert.equal(final.legacy_blacklist_rows, 0);
        save('database', final);
        await visitor.waitForURL(url => url.pathname === '/login');
        await visitor.waitForLoadState('networkidle');
        await guard.checkpoint(page);await visitorGuard.checkpoint(visitor);await attemptGuard.checkpoint(attemptPage);
        await guard.assertClean();await visitorGuard.assertClean();await attemptGuard.assertClean();app.assertRuntimeClean();
        save('result', {status: 'Pass', phases, real_browser: true, real_php: true, real_mysql: true,
            admin: {responses: guard.responses, violations: guard.violations},
            client: {responses: visitorGuard.responses, violations: visitorGuard.violations},
            attempts: {responses: attemptGuard.responses, violations: attemptGuard.violations}});
        console.log('PASS configured authentication policy: real settings, source cooldown, valid admin session and single-use password reset');
        async function resetForm(code, password) {
            await visitor.goto(app.url + '/pwreset?action=email');
            await visitor.locator('#emailInp').fill(fixture.email);await visitor.locator('#email #code').fill(code);
            await visitor.locator('#emailPwd').fill(password);await visitor.locator('#emailPwdCheck').fill(password);
            await Promise.all([visitor.waitForNavigation(), visitor.locator('#email form button[type=submit]').click()]);
        }
    } catch (error) {
        save('result', {status: 'Fail', phases, error: error.stack, admin: guard?.violations, client: visitorGuard?.violations, attempts: attemptGuard?.violations,
            responses: guard?.responses,
            state: await page?.evaluate(() => {
                const root = document.querySelector('.generalsafe');const vm = root?.__vue__;
                return {loading: vm?.loading, saving: vm?.saving, formReady: vm?.formReady,
                    inputs: [...(root?.querySelectorAll('input') || [])].map(el => ({disabled: el.disabled, value: el.value}))};
            }).catch(() => null)});
        if (page) fs.writeFileSync(path.join(output, 'admin-failure.html'), await page.content().catch(() => ''));
        for (const [name, target] of [['admin', page], ['client', visitor], ['attempt', attemptPage]]) {
            if (target) await target.screenshot({path: path.join(output, name + '-failure.png'), fullPage: true}).catch(() => {});
        }
        throw error;
    } finally {try {await browser?.close();} finally {await app.close();}}
}
if (require.main === module) main().catch(error => {console.error(error);process.exitCode = 1;});
