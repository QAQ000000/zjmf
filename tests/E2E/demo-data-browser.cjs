const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const {parseArgs} = require('node:util');
const {chromium} = require('../../resources/admin/node_modules/playwright');
const {createApplication} = require('./support/application.cjs');
const {observe} = require('./support/browser-guard.cjs');

async function main() {
    const {values} = parseArgs({options: {candidate: {type: 'string'}, output: {type: 'string'}}});
    const output = path.resolve(values.output || 'output/playwright/demo-data-' + Date.now());
    fs.mkdirSync(output, {recursive: true});assert.equal(fs.readdirSync(output).length, 0);
    const app = await createApplication({candidate: values.candidate, output, frontend: true, emptyBusiness: true});
    const save = (name, value) => fs.writeFileSync(path.join(output, name + '.json'), JSON.stringify(value, null, 2));
    let browser, admin, client, adminPage, clientPage, adminGuard, clientGuard;
    const phases = [];
    try {
        const seeded = await app.scenario('demo-data', {step: 'seed', password: app.password});
        assert.equal(seeded.already_seeded, false);save('seed', seeded);
        const seed = seeded.data, labels = seeded.labels, uid = seed.clients.cny.id;
        browser = await chromium.launch({executablePath: process.env.PLAYWRIGHT_CHROMIUM_EXECUTABLE});
        admin = await browser.newContext({viewport: {width: 1440, height: 1000}});
        client = await browser.newContext({viewport: {width: 1440, height: 1000}});
        adminGuard = observe(admin, app.url);clientGuard = observe(client, app.url);
        clientGuard.acceptBusiness({method: 'POST', path: '/check_order', statuses: [1000, 1001]});
        await adminGuard.install();await clientGuard.install();
        await admin.addInitScript(() => {
            if (!/^https?:$/.test(location.protocol)) return;
            localStorage.setItem('zjmf_lang_type', 'CN');localStorage.setItem('zjmf_lang_file_name', 'zh');
        });
        adminPage = await admin.newPage();clientPage = await client.newPage();
        adminPage.setDefaultTimeout(20000);clientPage.setDefaultTimeout(20000);
        const mark = name => {phases.push(name);adminGuard.step(name);clientGuard.step(name);};
        mark('real administrator login');await adminPage.goto(app.url + '/admin/#/login');
        await adminPage.locator('input').first().fill('codex-e2e-admin');
        await adminPage.locator('input[type=password]').fill(app.password);
        await adminPage.getByRole('button', {name: '登录', exact: true}).click();
        await adminPage.waitForURL(url => !url.hash.includes('/login'));await adminPage.waitForLoadState('networkidle');

        mark('customer and global invoice lists include zero amount invoice');
        for (const route of ['/customer-view/bill?id=' + uid, '/bill-management']) {
            await adminPage.goto(app.url + '/admin/#' + route);
            await adminPage.locator('.el-table__body').getByText(String(seed.invoices.empty), {exact: true}).first().waitFor();
            await adminPage.waitForLoadState('networkidle');await adminGuard.checkpoint(adminPage);
        }
        mark('partial and settled invoices have exact remaining amounts');
        for (const [kind, remaining] of [['partial', '8.32'], ['paid', '0.00']]) {
            const id = seed.invoices[kind];
            const [response] = await Promise.all([
                adminPage.waitForResponse(r => new URL(r.url()).pathname === '/admin/invoice/summary/' + id),
                adminPage.goto(app.url + `/admin/#/bill-detail?id=${id}&uid=${uid}`),
            ]);
            const summary = await response.json();assert.equal(summary.status, 200);assert.equal(summary.invoices.surplus, remaining);
            await adminPage.getByRole('button', {name: '手动入账', exact: true}).waitFor();
            await adminPage.waitForLoadState('networkidle');await adminGuard.checkpoint(adminPage);
        }
        mark('administrator ticket detail renders the stored reply');
        await adminPage.goto(app.url + `/admin/#/support-ticket-detail?id=${seed.tickets.open}&tid=${labels.ticket_number}`);
        await adminPage.getByText(labels.reply, {exact: false}).first().waitFor();
        await adminPage.waitForLoadState('networkidle');await adminGuard.checkpoint(adminPage);

        mark('customer logs in with the seeded password');await clientPage.goto(app.url + '/login');
        await clientPage.locator('#emailInp').fill(seed.clients.cny.email);
        await clientPage.locator('#emailPwdInp').fill(app.password);
        await Promise.all([clientPage.waitForURL(url => url.pathname === '/clientarea'),
            clientPage.locator('#email form button[type=submit]').click()]);
        await clientPage.waitForLoadState('networkidle');await clientGuard.checkpoint(clientPage);
        mark('seeded local product can be configured at its actual price');
        await clientPage.goto(app.url + '/cart');
        await clientPage.getByText('基础月付服务', {exact: false}).first().waitFor();
        await clientPage.goto(app.url + '/cart?action=configureproduct&pid=' + seed.products.monthly_basic);
        await clientPage.locator('#addToCartBtn').waitFor();
        assert.match(await clientPage.locator('body').innerText(), /12\.34/);
        await clientPage.waitForLoadState('networkidle');await clientGuard.checkpoint(clientPage);
        mark('customer ticket detail renders the matching reply');
        await clientPage.goto(app.url + '/viewticket?tid=' + labels.ticket_number);
        await clientPage.getByText(labels.reply, {exact: false}).first().waitFor();
        await clientPage.waitForLoadState('networkidle');await clientGuard.checkpoint(clientPage);
        mark('news and help articles appear in their public lists');
        for (const [route, title] of [['/news', labels.news], ['/knowledgebase', labels.help]]) {
            await clientPage.goto(app.url + route);await clientPage.getByText(title, {exact: false}).first().waitFor();
            await clientPage.waitForLoadState('networkidle');await clientGuard.checkpoint(clientPage);
        }
        const snapshot = await app.scenario('demo-data', {step: 'snapshot'});save('snapshot', snapshot);
        assert.equal(snapshot.clients, 3);assert.equal(snapshot.invoices, 6);
        assert.equal(snapshot.jobs, 0);assert.equal(snapshot.dispatches, 0);
        await adminGuard.assertClean();await clientGuard.assertClean();app.assertRuntimeClean();
        save('result', {status: 'Pass', phases, real_login: true, real_php: true, real_mysql: true,
            admin: {responses: adminGuard.responses, violations: adminGuard.violations},
            client: {responses: clientGuard.responses, violations: clientGuard.violations}});
        console.log('PASS optional demo command: real admin/customer login, invoice balances, ticket replies, product pricing and public content');
    } catch (error) {
        save('result', {status: 'Fail', phases, error: error.stack,
            admin_violations: adminGuard?.violations, client_violations: clientGuard?.violations});
        if (adminPage) await adminPage.screenshot({path: path.join(output, 'admin-failure.png'), fullPage: true}).catch(() => {});
        if (clientPage) await clientPage.screenshot({path: path.join(output, 'client-failure.png'), fullPage: true}).catch(() => {});
        throw error;
    } finally {try {await browser?.close();} finally {await app.close();}}
}
if (require.main === module) main().catch(error => {console.error(error);process.exitCode = 1;});
