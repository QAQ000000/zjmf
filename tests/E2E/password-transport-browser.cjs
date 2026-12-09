const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const {parseArgs} = require('node:util');
const {chromium} = require('../../resources/admin/node_modules/playwright');
const {createApplication} = require('./support/application.cjs');
const {observe} = require('./support/browser-guard.cjs');

async function main() {
    const {values} = parseArgs({options: {candidate: {type: 'string'}, output: {type: 'string'}}});
    const output = path.resolve(values.output || 'output/playwright/password-transport-' + Date.now());
    fs.mkdirSync(output, {recursive: true});assert.equal(fs.readdirSync(output).length, 0);
    const app = await createApplication({candidate: values.candidate, output, frontend: true});
    const save = (name, value) => fs.writeFileSync(path.join(output, name + '.json'), JSON.stringify(value, null, 2));
    const password = 'Review-password-600';
    const results = [];
    let browser, page, context, guard;
    try {
        const fixture = await app.scenario('password-transport', {step: 'seed', password});
        const scriptPath = path.join(app.root, 'public/themes/clientarea/QRuser/assets/js/publictfs.js');
        const publicScriptPath = path.join(app.root, 'public/themes/clientarea/QRuser/assets/js/public.js');
        const currentScript = fs.readFileSync(scriptPath, 'utf8');
        assert.ok(currentScript.includes("version.value = 'aes-cbc-2026'"));
        const legacySubmit = `function encryptPass (id) {
  let pwd = document.getElementById(id)
  pwd.value = encrypt(pwd.value)
  return true
}
`;
        const unversioned = currentScript.slice(0, currentScript.lastIndexOf('function encryptPass')) + legacySubmit;
        const oldScript = unversioned.replace('BibrIyAiQ8kd1EsK', 'idcsmart.finance').replace('cd4b8b5f1c4305f1', '9311019310287172');
        assert.notEqual(oldScript, unversioned);
        browser = await chromium.launch({executablePath: process.env.PLAYWRIGHT_CHROMIUM_EXECUTABLE});
        const cases = [
            {name: 'versioned-new-script-old-server', script: currentScript, oldServer: true, version: 'aes-cbc-2026'},
            {name: 'versioned-id-login', script: currentScript, id: true, version: 'aes-cbc-2026'},
            {name: 'unversioned-new-script-old-server-valid-wrong-padding', script: unversioned, oldServer: true},
            {name: 'cached-old-script-new-server', script: oldScript},
        ];
        for (const scenario of cases) {
            fs.writeFileSync(path.join(app.root, '.env'), scenario.oldServer
                ? 'ZJMF_AES_KEY=idcsmart.finance\nZJMF_AES_IV=9311019310287172\n' : '');
            fs.writeFileSync(scriptPath, scenario.script);
            context = await browser.newContext({viewport: {width: 1440, height: 1000}});
            guard = observe(context, app.url);
            guard.acceptBusiness({method: 'POST', path: '/check_order', statuses: [1000, 1001]});
            await guard.install();guard.step(scenario.name);
            page = await context.newPage();page.setDefaultTimeout(20000);
            await page.goto(app.url + '/login');
            assert.match(await page.locator('#email form').getAttribute('onsubmit'), /encryptPass/);
            await page.locator('#emailInp').fill(scenario.id ? String(fixture.client_id) : fixture.email);
            await page.locator('#emailPwdInp').fill(password);
            const posted = page.waitForRequest(request => new URL(request.url()).pathname === '/login' && request.method() === 'POST');
            await Promise.all([page.waitForURL(url => url.pathname === '/clientarea'), page.locator('#email form button[type=submit]').click()]);
            const body = new URLSearchParams((await posted).postData());
            assert.equal(body.get('password_transport'), scenario.version || null);
            assert.notEqual(body.get('password'), password);
            await page.waitForLoadState('networkidle');
            // OpenAPI is stateless; reuse the token issued by the real form login.
            const cookie = (await context.cookies()).find(item => item.name.startsWith('e2e_password_transport') && item.value.split('.').length === 3);
            assert.ok(cookie, 'The real login must issue a client JWT cookie');
            const profile = await context.request.get(app.url + '/openapi/user', {headers: {Authorization: 'JWT ' + cookie.value}});
            assert.equal(profile.status(), 200);
            const user = await profile.json();assert.equal(user.status, 200);
            assert.equal(user.data.client.email, fixture.email);
            const authenticatedId = Number(JSON.parse(Buffer.from(cookie.value.split('.')[1], 'base64url')).userinfo.id);
            assert.equal(authenticatedId, fixture.client_id);
            const stored = await app.scenario('password-transport', {step: 'snapshot', password});
            assert.equal(stored.password_matches, true);assert.ok(stored.lastlogin > 0);
            await guard.checkpoint(page);await guard.assertClean();
            results.push({name: scenario.name, status: 'Pass', password_transport: body.get('password_transport'),
                real_session_client: authenticatedId, database: stored, responses: guard.responses, violations: guard.violations});
            await context.close();context = null;
        }
        for (const cached of [true, false]) {
            const name = cached ? 'cached-old-registration-requires-refresh' : 'versioned-registration-stores-32-character-password';
            const registrationPassword = cached ? 'Short-8!' : 'a'.repeat(32);
            fs.writeFileSync(scriptPath, cached ? oldScript : currentScript);
            // Register also loads public.js after publictfs.js; both must model the same release.
            fs.writeFileSync(publicScriptPath, cached ? oldScript : currentScript);
            context = await browser.newContext({viewport: {width: 1440, height: 1000}});
            guard = observe(context, app.url);
            guard.acceptBusiness({method: 'POST', path: '/check_order', statuses: [1000, 1001]});
            await guard.install();guard.step(name);
            page = await context.newPage();page.setDefaultTimeout(20000);
            await page.goto(app.url + '/register?action=email');
            await page.locator('#emailInp').fill('registered-transport@example.invalid');
            await page.locator('#emailPwd').fill(registrationPassword);
            await page.locator('#emailPwdCheck').fill(registrationPassword);
            await page.locator('label[for=agreePrivacy]').click({position: {x: 2, y: 8}});
            assert.equal(await page.locator('#agreePrivacy').isChecked(), true);
            const [posted] = await Promise.all([
                page.waitForRequest(request => new URL(request.url()).pathname === '/register' && request.method() === 'POST'),
                page.waitForNavigation(), page.locator('#email form button[type=submit]').click(),
            ]);
            const body = new URLSearchParams(posted.postData());
            assert.equal(body.get('password_transport'), cached ? null : 'aes-cbc-2026');
            assert.notEqual(body.get('password'), registrationPassword);
            assert.equal(body.get('password'), body.get('checkPassword'));
            const stored = await app.scenario('password-transport', {step: 'snapshot', password, registration_password: registrationPassword});
            if (cached) {
                await page.getByText('请刷新页面后重新注册', {exact: true}).waitFor();
                assert.equal(stored.registered, null);
                assert.equal(stored.clients, results[0].database.clients);
            } else {
                await page.waitForURL(url => url.pathname === '/clientarea');
                assert.equal(stored.registered.password_matches, true);
                assert.equal(stored.clients, results[0].database.clients + 1);
            }
            await page.waitForLoadState('networkidle');await guard.checkpoint(page);await guard.assertClean();
            results.push({name, status: 'Pass', database: stored, responses: guard.responses, violations: guard.violations});
            await context.close();context = null;
        }
        app.assertRuntimeClean();save('result', {status: 'Pass', cases: results,
            real_browser: true, real_php: true, real_mysql: true, stubbed_business_routes: false, seeded_auth: false});
        console.log('PASS real encrypted email/ID login, cached-script compatibility, safe registration refresh and decoded registration');
    } catch (error) {
        save('result', {status: 'Fail', cases: results, error: error.stack, violations: guard?.violations, responses: guard?.responses});
        if (page && !page.isClosed()) await page.screenshot({path: path.join(output, 'failure.png'), fullPage: true}).catch(() => {});
        throw error;
    } finally {try {await context?.close();await browser?.close();} finally {await app.close();}}
}
if (require.main === module) main().catch(error => {console.error(error);process.exitCode = 1;});
