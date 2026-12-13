const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const {chromium} = require('../../resources/admin/node_modules/playwright');
const {createApplication} = require('./support/application.cjs');
const {observe} = require('./support/browser-guard.cjs');

async function main() {
  const output = path.resolve(process.env.AUTH_E2E_OUTPUT || 'output/playwright/alternative-logins-' + Date.now());
  fs.mkdirSync(output, {recursive: true});
  const app = await createApplication({candidate: process.env.AUTH_E2E_CANDIDATE, output, frontend: true, hostname: 'localhost'});
  let browser; const stages = [];
  const mark = name => {stages.push({name, state: 'Pass'}); console.log(name);};
  const mailCode = address => {
    const mails = fs.readFileSync(path.join(app.root, 'auth-mail.jsonl'), 'utf8').trim().split('\n').map(JSON.parse);
    const mail = mails.filter(m => m.to === address).at(-1); assert.ok(mail);
    return mail.body.match(/\b\d{6}\b/)[0];
  };
  try {
    const fixture = await app.scenario('alternative-logins', {step: 'seed', password: app.password});
    browser = await chromium.launch({executablePath: process.env.PLAYWRIGHT_CHROMIUM_EXECUTABLE});
    const admin = await browser.newContext(), client = await browser.newContext();
    const ag = observe(admin, app.url), cg = observe(client, app.url);
    cg.acceptBusiness({method: 'POST', path: '/check_order_num', statuses: [405]});
    await ag.install(); await cg.install();
    const ap = await admin.newPage(), cp = await client.newPage();
    const auth = async page => {
      const cdp = await page.context().newCDPSession(page); await cdp.send('WebAuthn.enable');
      const {authenticatorId} = await cdp.send('WebAuthn.addVirtualAuthenticator', {options: {
        protocol: 'ctap2', ctap2Version: 'ctap2_1', transport: 'internal', hasResidentKey: true,
        hasUserVerification: true, isUserVerified: true, automaticPresenceSimulation: true,
      }});
      return {cdp, authenticatorId};
    };
    const aa = await auth(ap), ca = await auth(cp);
    const root = page => page.getByTestId('alternative-login');
    async function emailLogin(page, address, adminSide) {
      await page.goto(app.url + (adminSide ? '/admin/#/login' : '/login'));
      const box = root(page);
      if (adminSide) {
        await box.getByRole('tab', {name: '邮箱验证码', exact: true}).click();
        assert.equal(await box.locator('input[type=password]').count(), 0);
        assert.equal(await box.locator('button[type=submit]').count(), 1);
      } else {
        await page.setViewportSize({width: 1280, height: 530});
        const tabs = page.locator('.QRLoginSwitchDiv');
        await tabs.waitFor();
        const tabsBelowHeader = await tabs.evaluate(element => {
          const header = document.querySelector('#page-topbar');
          return element.getBoundingClientRect().top >= header.getBoundingClientRect().bottom;
        });
        assert.equal(tabsBelowHeader, true, 'short desktop windows keep the login tabs below the fixed header');
        const submit = page.locator('#emailPasswordForm .loginBtn button:visible');
        await submit.scrollIntoViewIfNeeded();
        await page.evaluate(() => window.scrollTo(0, 0));
        await page.setViewportSize({width: 444, height: 900});
        await page.locator('#emailCodeSwitch [data-email-mode]').waitFor();
        await page.screenshot({path: path.join(output, 'client-password-login.png'), fullPage: true});
        await page.locator('#emailCodeSwitch [data-email-mode]').click();
        await page.locator('#emailCodeForm button[type=submit]').waitFor();
        await page.waitForFunction(() => {
          const form = document.getElementById('emailCodeForm');
          return form.querySelector('button[type=submit]').getBoundingClientRect().top >= form.querySelector('[data-email-send]').getBoundingClientRect().bottom;
        });
        const layout = await page.locator('#emailCodeForm').evaluate(form => {
          const account = form.elements.email.getBoundingClientRect();
          const code = form.elements.code.getBoundingClientRect();
          const send = form.querySelector('[data-email-send]').getBoundingClientRect();
          const submit = form.querySelector('button[type=submit]').getBoundingClientRect();
          return {aligned: Math.abs(account.left - code.left) < 2 && Math.abs(account.right - send.right) < 2,
            submitBelow: submit.top >= send.bottom, overflow: send.right > innerWidth};
        });
        assert.deepEqual(layout, {aligned: true, submitBelow: true, overflow: false});
        await page.screenshot({path: path.join(output, 'client-email-code-login.png'), fullPage: true, animations: 'disabled'});
        assert.equal(await page.locator('#emailPasswordForm').isVisible(), false);
        assert.equal(await page.locator('#emailCodeForm').isVisible(), true);
        assert.equal(await page.locator('.otherLoginWays [data-passkey-login]').isVisible(), true);
      }
      await box.getByLabel('登录邮箱', {exact: true}).fill(address);
      await Promise.all([page.waitForResponse(r => r.url().endsWith('/email-send') && r.request().method() === 'POST'),
        box.getByRole('button', {name: '发送登录验证码', exact: true}).click()]);
      await box.getByLabel('邮箱登录验证码', {exact: true}).fill(mailCode(address));
      if (adminSide) await box.locator('button[type=submit]').click();
      else {
        await page.locator('#emailCodeForm button[type=submit]').click();
        await page.setViewportSize({width: 1280, height: 800});
      }
    }
    await emailLogin(ap, fixture.admin_email, true);
    await ap.waitForURL(url => !url.hash.includes('/login')); await ap.waitForLoadState('networkidle'); mark('administrator email login creates a real session');
    // Settings are saved through the existing real administrator form.
    await ap.goto(app.url + '/admin/#/general-settings/safe');
    await ap.getByText('客户邮箱验证码登录', {exact: true}).waitFor();
    const switchRow = ap.locator('.el-form-item').filter({has: ap.getByText('管理员邮箱验证码登录', {exact: true})}).locator('.el-switch');
    const saveSettings = async value => {
      await switchRow.click();
      await Promise.all([ap.waitForResponse(r => new URL(r.url()).pathname === '/admin/config_general/safe' && r.request().method() === 'POST'),
        ap.locator('.generalsafe button.el-button--primary').click()]);
      const {policy} = await app.scenario('alternative-logins', {step: 'snapshot'}); assert.equal(policy.admin_email_code_login, value);
      assert.equal(policy.client_email_code_login, 1); assert.equal(policy.client_passkey_login, 1); assert.equal(policy.admin_passkey_login, 1);
    };
    await saveSettings(0); await saveSettings(1);
    mark('four independent method switches are saved through the real settings page');
    await ap.goto(app.url + '/admin/#/edit-person');
    const am = ap.getByTestId('passkey-management'); await am.getByLabel('当前密码', {exact: true}).fill(app.password);
    await am.getByLabel('Passkey 名称', {exact: true}).fill('Admin device');
    await am.getByRole('button', {name: '添加 Passkey', exact: true}).click();
    await am.getByText('Admin device', {exact: true}).waitFor(); mark('administrator registers a resident credential using the real UI');
    await emailLogin(cp, fixture.email, false); await cp.waitForURL(url => url.pathname === '/clientarea');
    mark('customer email login creates the real JWT cookie');
    await cp.goto(app.url + '/security');
    const cm = cp.getByTestId('passkey-management'); await cm.getByLabel('当前密码', {exact: true}).fill(app.password);
    await cm.getByLabel('Passkey 名称', {exact: true}).fill('Client device');
    await cm.getByRole('button', {name: '添加 Passkey', exact: true}).click();
    await cm.getByText('Client device', {exact: true}).waitFor(); mark('customer registers a separate credential');
    const initial = await app.scenario('alternative-logins', {step: 'snapshot'}); assert.equal(initial.credentials.length, 2);
    assert.deepEqual(initial.credentials.map(c => c.account_type).sort(), ['admin', 'client']);
    const logout = async (page, adminSide) => {
      await page.evaluate(async adminSide => {
        const token = decodeURIComponent(document.cookie.match(/(?:^|; )XSRF-TOKEN=([^;]+)/)[1]);
        await fetch(adminSide ? '/admin/logout' : '/logout', {method: 'POST', headers: {'X-XSRF-TOKEN': token, 'Accept': 'application/json'}});
      }, adminSide);
    };
    await logout(cp, false); await logout(ap, true);
    await app.scenario('alternative-logins', {step: 'mfa'});
    await cp.goto(app.url + '/login'); await root(cp).getByRole('button', {name: 'Passkey 登录', exact: true}).click();
    await cp.locator('#alternativeSecondModal').getByLabel('二次验证码', {exact: true}).waitFor();
    assert.equal((await (await client.request.get(app.url + '/security/passkeys')).json()).status, 405);
    await Promise.all([cp.waitForResponse(r => r.url().endsWith('/second-send')), cp.locator('#alternativeSecondModal').getByRole('button', {name: '发送二次验证码', exact: true}).click()]);
    await cp.locator('#alternativeSecondModal').getByLabel('二次验证码', {exact: true}).fill(mailCode(fixture.email));
    await cp.locator('#alternativeSecondModal').getByRole('button', {name: '确认登录', exact: true}).click(); await cp.waitForURL(url => url.pathname === '/clientarea');
    mark('customer Passkey authentication still requires independent MFA');
    await ap.goto(app.url + '/admin/#/login'); await root(ap).getByRole('button', {name: 'Passkey 登录', exact: true}).click();
    await root(ap).getByLabel('二次验证码', {exact: true}).waitFor();
    assert.equal((await (await admin.request.get(app.url + '/admin/me/passkeys')).json()).status, 405);
    await Promise.all([ap.waitForResponse(r => r.url().endsWith('/second-send')), root(ap).getByRole('button', {name: '发送二次验证码', exact: true}).click()]);
    await root(ap).getByLabel('二次验证码', {exact: true}).fill(mailCode(fixture.admin_email));
    await root(ap).getByRole('button', {name: '确认登录', exact: true}).click(); await ap.waitForURL(url => !url.hash.includes('/login')); await ap.waitForLoadState('networkidle');
    mark('administrator Passkey authentication still requires independent MFA');
    const post = (page, url, data) => page.evaluate(async ({url, data}) => {
      const token = decodeURIComponent(document.cookie.match(/(?:^|; )XSRF-TOKEN=([^;]+)/)[1]);
      return (await fetch(url, {method: 'POST', headers: {'X-XSRF-TOKEN': token, 'Accept': 'application/json',
        'Content-Type': 'application/json'}, body: JSON.stringify(data)})).json();
    }, {url, data});
    const proof = async (page, scope, mutateOptions = false) => {
      if (!await page.evaluate(() => !!window.SimpleWebAuthnBrowser)) await page.addScriptTag({url: app.url + '/vendor/simplewebauthn/browser.min.js?v=13.3.0'});
      const prefix = scope === 'admin' ? '/admin/auth/' : '/auth/';
      const response = await post(page, prefix + 'passkey-options', {});
      assert.equal(response.status, 200);
      const optionsJSON = response.data.publicKey;
      if (mutateOptions) optionsJSON.userVerification = 'discouraged';
      const credential = await page.evaluate(optionsJSON => SimpleWebAuthnBrowser.startAuthentication({optionsJSON}), optionsJSON);
      return {challenge: response.data.challenge, credential};
    };
    const originProof = await proof(cp, 'client');
    const clientData = JSON.parse(Buffer.from(originProof.credential.response.clientDataJSON, 'base64url').toString());
    clientData.origin = 'https://wrong.example.invalid';
    originProof.credential.response.clientDataJSON = Buffer.from(JSON.stringify(clientData)).toString('base64url');
    cg.expect({method: 'POST', path: '/auth/passkey-verify', business: 400});
    assert.equal((await post(cp, '/auth/passkey-verify', originProof)).status, 400);
    await ca.cdp.send('WebAuthn.setUserVerified', {authenticatorId: ca.authenticatorId, isUserVerified: false});
    const unverified = await proof(cp, 'client', true);
    await ca.cdp.send('WebAuthn.setUserVerified', {authenticatorId: ca.authenticatorId, isUserVerified: true});
    cg.expect({method: 'POST', path: '/auth/passkey-verify', business: 400});
    assert.equal((await post(cp, '/auth/passkey-verify', unverified)).status, 400);
    const once = await proof(cp, 'client');
    assert.equal((await post(cp, '/auth/passkey-verify', once)).data.second_required, true);
    cg.expect({method: 'POST', path: '/auth/passkey-verify', business: 400});
    assert.equal((await post(cp, '/auth/passkey-verify', once)).status, 400);
    mark('real signed assertions reject wrong origin, missing user verification and challenge replay');
    await ap.goto(app.url + '/admin/#/edit-person');
    await ap.getByTestId('passkey-management').getByText('Admin device', {exact: true}).waitFor();
    await ap.screenshot({path: path.join(output, 'admin-passkeys.png'), fullPage: true});
    await cp.goto(app.url + '/security'); await cm.getByText('Client device', {exact: true}).waitFor();
    await cp.screenshot({path: path.join(output, 'client-passkeys.png'), fullPage: true});
    // Import only the client key into a fresh administrator browser. The signature is real but the scope is wrong.
    const creds = (await ca.cdp.send('WebAuthn.getCredentials', {authenticatorId: ca.authenticatorId})).credentials;
    const cross = await browser.newContext(), xp = await cross.newPage(), xa = await auth(xp), xg = observe(cross, app.url);
    await xg.install();
    await xa.cdp.send('WebAuthn.addCredential', {authenticatorId: xa.authenticatorId, credential: creds[0]});
    await xp.goto(app.url + '/admin/#/login');
    xg.expect({method: 'POST', path: '/admin/auth/passkey-verify', business: 400});
    await root(xp).getByRole('button', {name: 'Passkey 登录', exact: true}).click();
    await xp.getByRole('alert').filter({hasText: '验证失败'}).waitFor();
    assert.equal(new URL(xp.url()).hash, '#/login'); mark('a valid customer credential cannot authenticate an administrator');
    const adminCreds = (await aa.cdp.send('WebAuthn.getCredentials', {authenticatorId: aa.authenticatorId})).credentials;
    await xa.cdp.send('WebAuthn.removeCredential', {authenticatorId: xa.authenticatorId, credentialId: creds[0].credentialId});
    await xa.cdp.send('WebAuthn.addCredential', {authenticatorId: xa.authenticatorId, credential: adminCreds[0]});
    await xp.goto(app.url + '/login');
    xg.expect({method: 'POST', path: '/auth/passkey-verify', business: 400});
    await root(xp).getByRole('button', {name: 'Passkey 登录', exact: true}).click();
    await root(xp).getByRole('alert').filter({hasText: '验证失败'}).waitFor();
    mark('a valid administrator credential cannot authenticate a customer');
    // Delete through the authenticated customer's UI, then attempt the same credential again.
    await cp.goto(app.url + '/security'); await cm.getByLabel('当前密码', {exact: true}).fill(app.password);
    cp.once('dialog', dialog => dialog.accept()); await cm.getByRole('button', {name: '删除', exact: true}).click();
    await cm.getByText('Client device', {exact: true}).waitFor({state: 'hidden'}); await logout(cp, false);
    await cp.goto(app.url + '/login'); cg.expect({method: 'POST', path: '/auth/passkey-verify', business: 400});
    await root(cp).getByRole('button', {name: 'Passkey 登录', exact: true}).click();
    await root(cp).getByRole('alert').filter({hasText: '验证失败'}).waitFor(); mark('deleted credentials cannot log in again');
    await ag.checkpoint(ap); await cg.checkpoint(cp); await xg.checkpoint(xp);
    await ag.assertClean(); await cg.assertClean(); await xg.assertClean(); app.assertRuntimeClean();
    fs.writeFileSync(path.join(output, 'ledger.json'), JSON.stringify({stages, state: 'Pass',
      final: await app.scenario('alternative-logins', {step: 'snapshot'})}, null, 2));
  } catch (error) {
    if (browser) for (const [index, context] of browser.contexts().entries()) for (const page of context.pages()) {
      fs.writeFileSync(path.join(output, `failure-${index}.html`), await page.content());
      await page.screenshot({path: path.join(output, `failure-${index}.png`), fullPage: true}).catch(() => {});
    }
    fs.writeFileSync(path.join(output, 'ledger.json'), JSON.stringify({stages, state: 'Fail', error: error.stack}, null, 2)); throw error;
  } finally {if (browser) await browser.close(); await app.close();}
}
main().catch(error => {console.error(error); process.exitCode = 1;});
