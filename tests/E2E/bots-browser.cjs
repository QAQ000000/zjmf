const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const {parseArgs} = require('node:util');
const {chromium} = require('../../resources/admin/node_modules/playwright');
const {createApplication} = require('./support/application.cjs');
const {observe} = require('./support/browser-guard.cjs');

async function main() {
    const {values} = parseArgs({options: {candidate: {type: 'string'}, output: {type: 'string'}}});
    const output = path.resolve(values.output || 'output/playwright/bots-' + Date.now());
    fs.mkdirSync(output, {recursive: true});assert.equal(fs.readdirSync(output).length, 0);
    const save = (name, value) => fs.writeFileSync(path.join(output, name + '.json'), JSON.stringify(value, null, 2));
    const app = await createApplication({candidate: values.candidate, output, frontend: true});
    let browser, admin, client, page, visitor, adminGuard, clientGuard;
    const phases = [];
    try {
        const fixture = await app.scenario('bots', {step: 'seed', password: app.password});
        save('fixture', {...fixture, token: '[test token omitted]'});
        browser = await chromium.launch({executablePath: process.env.PLAYWRIGHT_CHROMIUM_EXECUTABLE});
        admin = await browser.newContext({viewport: {width: 1440, height: 1100}});
        client = await browser.newContext({viewport: {width: 1440, height: 1100}});
        adminGuard = observe(admin, app.url);clientGuard = observe(client, app.url);
        await adminGuard.install();await clientGuard.install();
        await admin.addInitScript(() => {
            if (!/^https?:$/.test(location.protocol)) return;
            localStorage.setItem('zjmf_lang_type', 'CN');localStorage.setItem('zjmf_lang_file_name', 'zh');
        });
        page = await admin.newPage();visitor = await client.newPage();
        page.setDefaultTimeout(20000);visitor.setDefaultTimeout(20000);
        const mark = label => {phases.push(label);adminGuard.step(label);clientGuard.step(label);};
        const check = async response => {const json = await response.json();assert.equal(response.status(), 200);assert.equal(json.status, 200, JSON.stringify(json));return json;};
        const request = (target, pathname, method, click) => {
            const response = target.waitForResponse(response => new URL(response.url()).pathname === pathname && response.request().method() === method);
            return click().then(() => response).then(check);
        };
        const snapshot = async name => {const data = await app.scenario('bots', {step: 'snapshot'});save(name, data);return data;};
        const recharge = async amount => {
            const response = await visitor.evaluate(async amount => {
                const csrf = document.querySelector('meta[name="csrf-token"]').content;
                const result = await fetch('/recharge', {method: 'POST', headers: {'Content-Type': 'application/json',
                    Accept: 'application/json', 'X-CSRF-TOKEN': csrf}, body: JSON.stringify({amount, payment: 'e2e_manual'})});
                return {http: result.status, body: await result.json()};
            }, amount);
            assert.equal(response.http, 200);assert.equal(response.body.status, 200, JSON.stringify(response));
            return response.body.data.invoice_id;
        };
        mark('real administrator login and Telegram channel configuration');
        await page.goto(app.url + '/admin/#/login');
        await page.locator('input').first().fill('codex-e2e-admin');await page.locator('input[type=password]').fill(app.password);
        await page.getByRole('button', {name: '登录', exact: true}).click();await page.waitForURL(url => !url.hash.includes('/login'));
        await page.goto(app.url + '/admin/#/bot-channels');
        const channels = page.locator('[data-testid=bot-channels]');await channels.getByRole('button', {name: '配置', exact: true}).click();
        let dialog = page.locator('.el-dialog__wrapper:visible');
        await dialog.locator('input[type=password]').fill(fixture.token);
        await request(page, '/admin/bots/channels/telegram', 'PUT', () => dialog.getByRole('button', {name: '保存', exact: true}).click());
        await dialog.waitFor({state: 'hidden'});
        await request(page, '/admin/bots/channels/telegram/toggle', 'POST', () => channels.locator('.el-switch').click());
        let data = await snapshot('channel-configured');assert.equal(data.channel.enabled, true);assert.equal(data.channel.token_encrypted, true);
        assert.equal(data.channel.mode, 'polling');
        assert.ok(data.calls.some(call => call.method === 'getMe'));assert.ok(data.calls.some(call => call.method === 'deleteWebhook'));
        mark('administrator private start verifies but does not bind until website confirmation');
        await page.goto(app.url + '/admin/#/edit-person');
        const adminBindings = page.locator('[data-testid=bot-bindings]');
        await request(page, '/admin/me/bots/telegram/challenges', 'POST', () => adminBindings.getByRole('button', {name: '绑定', exact: true}).click());
        dialog = page.locator('.el-dialog__wrapper:visible');
        const adminStart = await dialog.getByRole('link', {name: '打开 Telegram', exact: true}).getAttribute('href');
        await app.scenario('bots', {step: 'receive', start_url: adminStart});
        data = await snapshot('admin-start-verified');assert.equal(data.bindings.length, 0);
        await dialog.getByText(fixture.telegram_name, {exact: true}).waitFor();
        await request(page, '/admin/me/bots/challenges/' + data.challenges[0].id + '/confirm', 'POST', () => dialog.getByRole('button', {name: '确认绑定', exact: true}).click());
        await adminBindings.getByText(fixture.telegram_name, {exact: true}).waitFor();
        await request(page, '/admin/me/bots/telegram/binding', 'PUT', () => adminBindings.locator('.el-checkbox').filter({hasText: /^工单$/}).click());
        data = await snapshot('admin-bound');assert.equal(data.bindings.length, 1);
        assert.equal(JSON.parse(data.bindings[0].preferences).ticket, false);
        mark('real customer login and separate binding to the same Telegram identity');
        await visitor.goto(app.url + '/login');await visitor.locator('#emailInp').fill(fixture.email);await visitor.locator('#emailPwdInp').fill(app.password);
        await Promise.all([visitor.waitForURL(url => url.pathname === '/clientarea'), visitor.locator('#email form button[type=submit]').click()]);
        await visitor.goto(app.url + '/security');
        const clientBindings = visitor.locator('#bot-bindings');await clientBindings.getByRole('button', {name: '绑定', exact: true}).waitFor();
        await request(visitor, '/bots/telegram/challenges', 'POST', () => clientBindings.getByRole('button', {name: '绑定', exact: true}).click());
        const clientDialog = visitor.locator('#botBindingModal');await clientDialog.waitFor({state: 'visible'});
        const clientStart = await clientDialog.getByRole('link', {name: '打开 Telegram', exact: true}).getAttribute('href');
        await app.scenario('bots', {step: 'receive', start_url: clientStart});
        data = await snapshot('client-start-verified');assert.equal(data.bindings.length, 1);
        await clientDialog.locator('[data-bot-account]').getByText(fixture.telegram_name, {exact: true}).waitFor();
        const clientChallenge = data.challenges.find(row => row.owner_type === 'client');
        await request(visitor, '/bots/challenges/' + clientChallenge.id + '/confirm', 'POST', () => clientDialog.getByRole('button', {name: '确认绑定', exact: true}).click());
        await clientDialog.waitFor({state: 'hidden'});await clientBindings.getByText('Telegram · ' + fixture.telegram_name, {exact: true}).waitFor();
        await request(visitor, '/bots/telegram/binding', 'PUT', () => clientBindings.locator('input[data-preference=product]').uncheck());
        data = await snapshot('both-bound');assert.equal(data.bindings.length, 2);
        assert.equal(new Set(data.bindings.map(row => row.external_id)).size, 1);
        assert.equal(JSON.parse(data.bindings.find(row => row.owner_type === 'client').preferences).product, false);
        mark('independent test sends and controlled real database queue consumption');
        await request(page, '/admin/me/bots/telegram/test', 'POST', () => adminBindings.getByRole('button', {name: '测试', exact: true}).click());
        await request(visitor, '/bots/telegram/test', 'POST', () => clientBindings.getByRole('button', {name: '测试', exact: true}).click());
        save('worker', await app.scenario('bots', {step: 'consume'}));
        data = await snapshot('delivered');assert.equal(data.deliveries.length, 2);assert.ok(data.deliveries.every(row => row.status === 'sent'));
        assert.ok(data.calls.filter(call => call.method === 'sendMessage').length >= 4);
        mark('same email template has independently saved plaintext bot override, preview, disable and restore');
        await page.goto(app.url + '/admin/#/email-edit?id=' + fixture.template_id + '&type=invoice');
        const editor = page.locator('[data-testid=bot-template-editor]').first();await editor.locator('textarea').waitFor();
        const originalTemplate = data.templates.find(row => Number(row.id) === Number(fixture.template_id));
        await editor.locator('textarea').fill('E2E 通知 {USERNAME} {INVOICE_TOTAL_FEE}');
        await request(page, '/admin/bots/templates/' + fixture.template_id + '/preview', 'POST', () => editor.getByRole('button', {name: '预览', exact: true}).click());
        assert.match(await editor.locator('pre').innerText(), /E2E 通知/);
        await request(page, '/admin/bots/templates/' + fixture.template_id, 'PUT', () => editor.getByRole('button', {name: '保存机器人设置', exact: true}).click());
        data = await snapshot('template-overridden');let template = data.templates.find(row => Number(row.id) === Number(fixture.template_id));
        assert.equal(template.bot_message, 'E2E 通知 {USERNAME} {INVOICE_TOTAL_FEE}');assert.equal(template.message, originalTemplate.message);assert.equal(template.subject, originalTemplate.subject);
        mark('real 20.66 recharge creates and delivers an invoice notification using the override');
        const invoiceId = await recharge('20.66');save('invoice-override-worker', await app.scenario('bots', {step: 'consume'}));
        data = await snapshot('invoice-override-delivered');
        assert.equal(data.invoices.find(row => Number(row.id) === Number(invoiceId)).total, '20.66');
        assert.ok(data.calls.some(call => call.method === 'sendMessage' && call.payload.text.includes('E2E 通知') && call.payload.text.includes('20.66')));
        assert.equal(data.deliveries.length, 3);assert.ok(data.deliveries.every(row => row.status === 'sent'));
        await editor.locator('.el-switch').click();
        await request(page, '/admin/bots/templates/' + fixture.template_id, 'PUT', () => editor.getByRole('button', {name: '保存机器人设置', exact: true}).click());
        await recharge('21.66');data = await snapshot('disabled-template-skipped');assert.equal(data.deliveries.length, 3);
        await request(page, '/admin/bots/templates/' + fixture.template_id, 'PUT', () => editor.getByRole('button', {name: '恢复默认', exact: true}).click());
        data = await snapshot('template-restored');template = data.templates.find(row => Number(row.id) === Number(fixture.template_id));
        assert.equal(template.bot_message, '');assert.equal(Number(template.bot_disabled), 1);assert.equal(template.message, originalTemplate.message);
        await editor.locator('.el-switch').click();
        await request(page, '/admin/bots/templates/' + fixture.template_id, 'PUT', () => editor.getByRole('button', {name: '保存机器人设置', exact: true}).click());
        mark('restored default template delivers a real noninteger invoice without the override');
        await recharge('22.66');save('invoice-default-worker', await app.scenario('bots', {step: 'consume'}));
        data = await snapshot('invoice-default-delivered');assert.equal(data.deliveries.length, 4);
        const defaultMessage = data.calls.filter(call => call.method === 'sendMessage').at(-1).payload.text;
        assert.ok(defaultMessage.includes('22.66'));assert.ok(!defaultMessage.includes('E2E 通知'));
        mark('real delivery log filters and channel disable preserve binding while blocking sends');
        await page.goto(app.url + '/admin/#/bot-deliveries');await page.locator('[data-testid=bot-deliveries] .el-table__row').first().waitFor();
        assert.equal(await page.locator('[data-testid=bot-deliveries] .el-table__row').count(), data.deliveries.length);
        await page.goto(app.url + '/admin/#/bot-channels');
        await request(page, '/admin/bots/channels/telegram/toggle', 'POST', () => page.locator('[data-testid=bot-channels] .el-switch').click());
        await visitor.reload();await visitor.locator('#bot-bindings').getByText('渠道已停用', {exact: true}).waitFor();
        assert.equal(await visitor.locator('#bot-bindings').getByRole('button', {name: '测试', exact: true}).isDisabled(), true);
        data = await snapshot('channel-disabled');assert.equal(data.bindings.length, 2);
        mark('self unbind removes only the customer binding');
        visitor.once('dialog', dialog => dialog.accept());
        await request(visitor, '/bots/telegram/binding', 'DELETE', () => visitor.locator('#bot-bindings').getByRole('button', {name: '解绑', exact: true}).click());
        data = await snapshot('client-unbound');assert.equal(data.bindings.length, 1);assert.equal(data.bindings[0].owner_type, 'admin');
        await adminGuard.checkpoint(page);await clientGuard.checkpoint(visitor);
        await adminGuard.assertClean();await clientGuard.assertClean();app.assertRuntimeClean();
        save('browser', {admin: {responses: adminGuard.responses, violations: adminGuard.violations},
            client: {responses: clientGuard.responses, violations: clientGuard.violations}});
        save('result', {status: 'Pass', phases, real_login: true, real_backend: true, real_mysql: true,
            telegram_http_stub_only: true, stubbed_business_routes: false});
        console.log('PASS real robot channel, administrator/customer binding, subscriptions, templates, worker and delivery-log flow');
    } catch (error) {
        if (page) await page.screenshot({path: path.join(output, 'admin-failure.png'), fullPage: true}).catch(() => {});
        if (visitor) await visitor.screenshot({path: path.join(output, 'client-failure.png'), fullPage: true}).catch(() => {});
        save('result', {status: 'Fail', phases, message: error.message, stack: error.stack,
            admin_violations: adminGuard?.violations, client_violations: clientGuard?.violations});
        throw error;
    } finally {
        if (browser) await browser.close();await app.close();
    }
}
main().catch(error => {console.error(error);process.exitCode = 1;});
