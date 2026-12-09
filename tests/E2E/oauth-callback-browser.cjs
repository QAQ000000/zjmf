const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const {parseArgs} = require('node:util');
const {chromium} = require('../../resources/admin/node_modules/playwright');
const {createApplication} = require('./support/application.cjs');
const {observe} = require('./support/browser-guard.cjs');

async function main() {
    const {values} = parseArgs({options: {candidate: {type: 'string'}, output: {type: 'string'}}});
    const output = path.resolve(values.output || 'output/playwright/oauth-callback-' + Date.now());
    fs.mkdirSync(output, {recursive: true});assert.equal(fs.readdirSync(output).length, 0);
    const app = await createApplication({candidate: values.candidate, output, frontend: true});
    const save = (name, value) => fs.writeFileSync(path.join(output, name + '.json'), JSON.stringify(value, null, 2));
    const phases = [], requests = [], tokens = [];
    let browser, admin, client, page, visitor, adminGuard, clientGuard;
    try {
        const fixture = await app.scenario('oauth-callback', {step: 'seed', password: app.password});
        browser = await chromium.launch({executablePath: process.env.PLAYWRIGHT_CHROMIUM_EXECUTABLE});
        admin = await browser.newContext({viewport: {width: 1440, height: 1100}});
        client = await browser.newContext({viewport: {width: 1440, height: 1100}});
        adminGuard = observe(admin, app.url);clientGuard = observe(client, app.url);
        clientGuard.acceptBusiness({method: 'POST', path: '/check_order', statuses: [1000, 1001]});
        await adminGuard.install();await clientGuard.install();
        await admin.addInitScript(() => {
            if (!/^https?:$/.test(location.protocol)) return;
            localStorage.setItem('zjmf_lang_type', 'CN');localStorage.setItem('zjmf_lang_file_name', 'zh');
        });
        page = await admin.newPage();visitor = await client.newPage();
        page.setDefaultTimeout(20000);visitor.setDefaultTimeout(20000);
        const mark = name => {phases.push(name);adminGuard.step(name);clientGuard.step(name);};
        mark('real administrator login and callback allowlist configuration');
        await page.goto(app.url + '/admin/#/login');
        await page.locator('input').first().fill('codex-e2e-admin');
        await page.locator('input[type=password]').fill(app.password);
        await page.getByRole('button', {name: '登录', exact: true}).click();
        await page.waitForURL(url => !url.hash.includes('/login'));await page.waitForLoadState('networkidle');
        await page.goto(app.url + '/admin/#/general-settings/safe');
        const external = 'https://partner.example.invalid/oauth/callback?source=e2e#complete';
        const allowlistInput = page.locator('.el-form-item').filter({has: page.getByText('OAuth 回调白名单', {exact: true})}).locator('textarea');
        await allowlistInput.fill(external);await allowlistInput.blur();
        const [saved] = await Promise.all([
            page.waitForResponse(r => new URL(r.url()).pathname === '/admin/config_general/safe' && r.request().method() === 'POST'),
            page.getByRole('button', {name: '保存更改', exact: true}).click(),
        ]);
        assert.equal((await saved.json()).status, 200);
        assert.equal(saved.request().postDataJSON().oauth_redirect_allowlist, external);
        await page.reload();await page.waitForLoadState('networkidle');
        assert.equal(await allowlistInput.inputValue(), external);
        assert.equal((await snapshot()).allowlist, external);

        mark('unlisted callbacks are rejected before client authentication');
        const local = app.url + '/clientarea?source=oauth-e2e#confirmed';
        const denied = 'https://unlisted.example.invalid/oauth/callback';
        await visitor.goto(app.url + '/loginAccessToken?redirect_url=' + encodeURIComponent(local));
        assert.equal(new URL(visitor.url()).pathname, '/loginAccessToken');
        await visitor.locator('#emailInp').waitFor();
        assert.equal(await visitor.locator('#email form').getAttribute('action'), '/loginAccessToken?action=email');
        await request(client, 'GET', '/loginAccessToken?redirect_url=' + encodeURIComponent(denied), {http: 400});
        await request(client, 'POST', '/loginAccessToken?action=email', {http: 400,
            form: {redirect_url: denied, email: fixture.email, password: app.password}});
        for (const endpoint of ['accountGetAccessToken', 'automaticGetAccessToken']) {
            await request(client, 'POST', '/api/oauth/' + endpoint, {business: 400,
                data: {redirect_url: denied, email: fixture.email, password: app.password, authorize_json_web_token: 'not-a-real-challenge'}});
        }
        assert.equal(Number((await snapshot()).lastlogin), 0);
        assert.equal((await client.cookies()).some(cookie => cookie.name === fixture.cookie), false);

        mark('real browser authorization login preserves callback query fragment and token');
        await visitor.locator('#emailInp').fill(fixture.email);
        await visitor.locator('#emailPwdInp').fill(app.password);
        await Promise.all([
            visitor.waitForURL(url => url.pathname === '/clientarea'),
            visitor.locator('#email form button[type=submit]').click(),
        ]);
        await visitor.waitForLoadState('networkidle');
        const destination = new URL(visitor.url());
        assert.equal(destination.searchParams.get('source'), 'oauth-e2e');assert.equal(destination.hash, '#confirmed');
        const formToken = destination.searchParams.get('access_token');assert.match(formToken, /^[a-f0-9]{32}$/);
        tokens.push(formToken);
        await verifyGrant(formToken);
        const jwt = (await client.cookies()).find(cookie => cookie.name === fixture.cookie)?.value;
        assert.ok(jwt && jwt.split('.').length === 3, 'The actual authorization form must create the client session');

        mark('automatic authorization uses a real session challenge and exact external callback');
        const metadata = await request(client, 'GET', '/api/oauth/logined', {});
        assert.equal(metadata.data.user.email, fixture.email);
        const challenge = metadata.data.authorize_json_web_token;assert.match(challenge, /^[a-f0-9]{32}$/);
        await request(client, 'POST', '/api/oauth/automaticGetAccessToken', {business: 400,
            data: {redirect_url: external + '-unlisted', authorize_json_web_token: challenge}});
        const automatic = await request(client, 'POST', '/api/oauth/automaticGetAccessToken', {
            data: {redirect_url: external, authorize_json_web_token: challenge}});
        const automaticToken = verifyCallback(automatic.data.redirect_url, external);tokens.push(automaticToken);
        await verifyGrant(automaticToken);

        mark('password authorization rejects unlisted targets and issues valid allowed grants');
        await request(client, 'POST', '/api/oauth/accountGetAccessToken', {business: 400,
            data: {redirect_url: external.replace('/callback', '/other'), email: fixture.email, password: app.password}});
        const account = await request(client, 'POST', '/api/oauth/accountGetAccessToken', {
            data: {redirect_url: external, email: fixture.email, password: app.password}});
        const accountToken = verifyCallback(account.data.redirect_url, external);tokens.push(accountToken);
        await verifyGrant(accountToken);
        const final = await snapshot(tokens);
        assert.ok(Number(final.lastlogin) > 0);assert.equal(final.password_matches, true);
        assert.equal(final.allowlist, external);assert.deepEqual(final.grants, [true, true, true]);
        save('database', final);
        await adminGuard.checkpoint(page);await clientGuard.checkpoint(visitor);
        await adminGuard.assertClean();await clientGuard.assertClean();app.assertRuntimeClean();
        save('result', {status: 'Pass', phases, real_browser: true, real_php: true, real_mysql: true,
            seeded_auth: false, stubbed_business_routes: false, requests,
            admin: {responses: adminGuard.responses, violations: adminGuard.violations},
            client: {responses: clientGuard.responses, violations: clientGuard.violations}});
        console.log('PASS real OAuth callback settings, pre-authentication rejection, browser login and both API authorization flows');

        async function snapshot(grants = []) {
            return app.scenario('oauth-callback', {step: 'snapshot', password: app.password, tokens: grants});
        }
        async function verifyGrant(token) {
            const result = await request(client, 'GET', '/api/oauth/getUserInfo?access_token=' + token, {});
            assert.equal(result.data.email, fixture.email);
        }
        async function request(context, method, target, expected) {
            const url = new URL(target, app.url);assert.equal(url.origin, app.url);
            const csrf = (await context.cookies()).find(cookie => cookie.name === 'XSRF-TOKEN');
            const response = await context.request.fetch(url.href, {method, maxRedirects: 0,
                headers: {Origin: app.url, Referer: app.url + '/', ...(csrf ? {'X-XSRF-TOKEN': decodeURIComponent(csrf.value)} : {})},
                ...(expected.form ? {form: expected.form} : {}), ...(expected.data ? {data: expected.data} : {})});
            assert.equal(response.status(), expected.http ?? 200, method + ' ' + url.pathname + ' ' + (response.headers().location || ''));
            const json = (response.headers()['content-type'] || '').includes('application/json') ? await response.json() : null;
            if (json) assert.equal(json.status, expected.business ?? 200, method + ' ' + url.pathname);
            else assert.equal(await response.text(), '回调地址不被允许');
            requests.push({step: phases.at(-1), method, path: url.pathname, http: response.status(),
                ...(json ? {business: json.status} : {}), expected_rejection: expected.http === 400 || expected.business === 400});
            return json;
        }
    } catch (error) {
        save('result', {status: 'Fail', phases, requests, error: error.stack,
            admin: {responses: adminGuard?.responses, violations: adminGuard?.violations},
            client: {responses: clientGuard?.responses, violations: clientGuard?.violations}});
        for (const [name, target] of [['admin', page], ['client', visitor]]) {
            if (!target || target.isClosed()) continue;
            await target.screenshot({path: path.join(output, name + '-failure.png'), fullPage: true}).catch(() => {});
            fs.writeFileSync(path.join(output, name + '-failure.html'), await target.content().catch(() => ''));
        }
        throw error;
    } finally {try {await browser?.close();} finally {await app.close();}}
}

function verifyCallback(value, target) {
    const actual = new URL(value), expected = new URL(target);
    assert.equal(actual.origin, expected.origin);assert.equal(actual.pathname, expected.pathname);
    assert.equal(actual.hash, expected.hash);assert.equal(actual.searchParams.get('source'), expected.searchParams.get('source'));
    const token = actual.searchParams.get('access_token');assert.match(token, /^[a-f0-9]{32}$/);
    actual.searchParams.delete('access_token');assert.equal(actual.href, expected.href);
    return token;
}
if (require.main === module) main().catch(error => {console.error(error);process.exitCode = 1;});
