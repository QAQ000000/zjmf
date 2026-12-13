const assert = require('node:assert/strict');
const path = require('node:path');
const {parseArgs} = require('node:util');
const {chromium} = require('playwright');
const {startSite} = require('./browser.cjs');

async function main() {
    const {values} = parseArgs({options: {candidate: {type: 'string'}}});
    assert.ok(values.candidate, 'Supply --candidate <isolated admin candidate directory>');
    const site = await startSite(path.resolve(values.candidate), false);
    const browser = await chromium.launch({executablePath: process.env.PLAYWRIGHT_CHROMIUM_EXECUTABLE});
    const context = await browser.newContext({viewport: {width: 360, height: 620}});
    await context.addCookies([{name: 'admin_fixture', value: 'login-methods', url: site.url}]);
    const ok = data => ({status: 200, msg: '成功', data});
    const provider = {provider: 'Fixture', label: 'Fixture OAuth'};
    const user = {id: 2, user_login: 'fixture-operator', user_nickname: 'Fixture', language: 'CN'};
    const pending = {second_required: true, pending: 'pending-oauth', channels: ['email']};
    let bound = true;
    const authCall = (request, body, expected, data) => {
        assert.equal(request.headers['x-xsrf-token'], 'fixture-xsrf');
        assert.deepEqual(body, expected);
        return ok(data);
    };
    site.flows.set('login-methods', {fixtures: {
        'GET auth/methods': () => ok({email_code: true, passkey: true, oauth: [provider]}),
        'GET auth/oauth-result': () => ok(pending),
        'POST auth/second-send': ({request, body}) => authCall(request, body, {pending: pending.pending, channel: 'email'}, {challenge: 'oauth-code'}),
        'POST auth/second-verify': ({request, body}) => authCall(request, body, {pending: pending.pending, challenge: 'oauth-code', code: '123456'}, {user, rule: []}),
        'POST auth/email-send': ({request, body}) => authCall(request, body,
            {email: 'admin@example.invalid', username: 'admin@example.invalid', captcha: '2468', captcha_payload: ''}, {challenge: 'email-code'}),
        'POST auth/email-verify': ({request, body}) => authCall(request, body, {challenge: 'email-code', code: '123456'}, pending),
        'GET me/passkeys': () => ok({enabled: false, credentials: []}),
        'GET me/bots/bindings': () => ok([]),
        'GET me/oauth': () => ok([{...provider, bound}]),
        'DELETE me/oauth/Fixture': ({request, body}) => {
            const result = authCall(request, body, {password: 'fixture-password'}, {});
            bound = false;
            return result;
        },
        'POST me/oauth/Fixture': ({request, body}) => {
            const result = authCall(request, body, {password: 'fixture-password'}, {url: site.url + '?oauth_status=bound#/edit-person'});
            bound = true;
            return result;
        },
    }});
    const origin = new URL(site.url).origin;
    await context.route('**/*', route => new URL(route.request().url()).origin === origin ? route.continue() : route.abort());
    const page = await context.newPage();
    page.setDefaultTimeout(8000);
    const errors = [];
    page.on('pageerror', error => errors.push(error.message));
    try {
        await page.goto(site.url + '#/login');
        const login = page.getByTestId('alternative-login');
        const submit = login.locator('button[type=submit]');
        const passkey = login.getByRole('button', {name: 'Passkey 登录', exact: true});
        const oauth = login.getByRole('link', {name: 'Fixture OAuth', exact: true});
        await oauth.waitFor();
        assert.equal(await login.locator('input[type=password]').isVisible(), true);
        assert.equal(await oauth.getAttribute('href'), '/admin/auth/oauth/Fixture');
        assert.equal((await passkey.boundingBox()).y, (await oauth.boundingBox()).y);
        await login.getByRole('tab', {name: '邮箱验证码', exact: true}).click();
        assert.equal(await login.locator('input[type=password]').count(), 0);
        assert.equal(await submit.count(), 1);
        const email = login.getByLabel('登录邮箱', {exact: true});
        await email.fill(' admin@example.invalid ');
        await login.locator('.captcha input').fill('2468');
        const send = login.getByRole('button', {name: '发送登录验证码', exact: true});
        assert.ok((await submit.boundingBox()).y > (await send.boundingBox()).y);
        assert.ok((await submit.boundingBox()).x + (await submit.boundingBox()).width <= 360);
        await send.click();
        await login.getByLabel('邮箱登录验证码', {exact: true}).fill('123456');
        await submit.click();
        await login.getByLabel('二次验证码', {exact: true}).waitFor();
        await login.getByRole('button', {name: '返回', exact: true}).click();
        await email.waitFor();
        await login.getByRole('tab', {name: '账号密码', exact: true}).click();
        assert.equal(await login.locator('input[type=password]').isVisible(), true);

        await page.goto(site.url + '?oauth_result=1#/login');
        await login.getByRole('button', {name: '发送二次验证码', exact: true}).click();
        await login.getByLabel('二次验证码', {exact: true}).fill('123456');
        await submit.click();
        await page.waitForFunction(() => localStorage.getItem('token') === 'success');
        assert.equal(new URL(page.url()).search, '');
        await page.goto(site.url + '#/edit-person');
        const manage = page.getByTestId('oauth-management');
        const password = manage.getByLabel('当前密码', {exact: true});
        await password.fill('fixture-password');
        page.once('dialog', dialog => dialog.accept());
        await manage.getByRole('button', {name: '解绑', exact: true}).click();
        const bind = manage.getByRole('button', {name: '绑定', exact: true});
        await bind.waitFor();
        assert.equal(await password.inputValue(), '');
        await password.fill('fixture-password');
        await bind.click();
        await manage.getByRole('button', {name: '解绑', exact: true}).waitFor();
        assert.equal(new URL(page.url()).search, '');
        assert.deepEqual(errors, []);
        assert.deepEqual(site.unexpected, []);
        console.log('PASS admin login form, shortcuts, email captcha, OAuth MFA, bind and unbind');
    } finally {
        await browser.close();
        await site.close();
    }
}

main().catch(error => { console.error(error); process.exitCode = 1; });
