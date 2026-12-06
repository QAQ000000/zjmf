const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const {parseArgs} = require('node:util');
const {chromium} = require('../../resources/admin/node_modules/playwright');
const {createApplication} = require('./support/application.cjs');
const {observe} = require('./support/browser-guard.cjs');
async function main() {
    const {values} = parseArgs({options: {candidate: {type: 'string'}, output: {type: 'string'}}});
    const output = path.resolve(values.output || 'output/playwright/phase2-hosts-' + Date.now());
    fs.mkdirSync(output, {recursive: true});
    assert.equal(fs.readdirSync(output).length, 0, 'Use an empty artifact directory');
    const app = await createApplication({candidate: values.candidate, output});
    let browser, context, page, guard;
    const selectorResponses = [], leaves = [], readOnlySmoke = [], pendingSelectors = new Set();
    try {
        const fixture = await app.scenario('hosts', {step: 'seed'});
        assert.equal(fixture.candidates, 11112);
        fs.writeFileSync(path.join(output, 'fixture.json'), JSON.stringify(fixture, null, 2));
        browser = await chromium.launch({executablePath: process.env.PLAYWRIGHT_CHROMIUM_EXECUTABLE});
        context = await browser.newContext({viewport: {width: 1440, height: 1000}});
        guard = observe(context, app.url);await guard.install();
        await context.addInitScript(() => {
            if (!/^https?:$/.test(location.protocol)) return;
            localStorage.setItem('zjmf_lang_type', 'CN');localStorage.setItem('zjmf_lang_file_name', 'zh');
            localStorage.setItem('zjmf_lang_country_imgUrl', 'country/CN.png');
        });
        page = await context.newPage();page.setDefaultTimeout(20000);
        page.on('response', response => {
            const url = new URL(response.url());
            if (url.pathname !== '/admin/common/host_list') return;
            const reading = response.json().then(data => selectorResponses.push({query: Object.fromEntries(url.searchParams), data}));
            pendingSelectors.add(reading);reading.finally(() => pendingSelectors.delete(reading));
        });
        guard.step('real login');
        await page.goto(app.url + '/admin/#/login');
        await page.locator('input').first().fill('codex-e2e-admin');
        await page.locator('input[type=password]').fill(app.password);
        await page.getByRole('button', {name: '登录', exact: true}).click();
        await page.waitForURL(url => !url.hash.includes('/login'));
        await page.waitForLoadState('networkidle');await guard.checkpoint(page);
        guard.step('11112-host customer detail initial selection');
        await page.goto(app.url + `/admin/#/customer-view/product-innerpage?id=2&hid=${fixture.current_host}`);
        const selector = page.locator('.admin-host-selector');
        await selector.waitFor();await page.waitForLoadState('networkidle');
        await page.waitForFunction(id => document.querySelector('.admin-host-selector input')?.value.startsWith('#' + id + '-'), fixture.current_host);
        assert.match(await selector.locator('input').inputValue(), new RegExp('#' + fixture.current_host + '-'));
        await Promise.all([...pendingSelectors]);
        const initial = selectorResponses.find(row => row.query.hid === String(fixture.current_host) && !row.query.keywords);
        assert.ok(initial, 'Real initial host selector request must complete');
        assert.equal(initial.query.selector, '1');assert.equal(initial.data.host_list.length, 50);
        assert.equal(initial.data.selected_host.id, fixture.current_host);
        assert.ok(!initial.data.host_list.some(row => row.id === fixture.current_host), 'Current host must exercise separate selected_host');
        assert.ok(initial.data.host_list.every(row => row.id !== fixture.foreign_host));
        await selector.click();
        await page.locator('.el-select-dropdown:visible .el-select-dropdown__item').first().waitFor();
        assert.equal(await page.locator('.el-select-dropdown:visible .el-select-dropdown__item').count(), 51);
        guard.step('bounded next and previous batches');
        await Promise.all([
            page.waitForResponse(response => response.url().includes('/common/host_list') && new URL(response.url()).searchParams.has('before_id')),
            page.getByRole('button', {name: '加载更多', exact: true}).click(),
        ]);
        await page.waitForLoadState('networkidle');
        assert.ok(await page.locator('.el-select-dropdown:visible .el-select-dropdown__item').count() <= 51);
        await Promise.all([
            page.waitForResponse(response => response.url().includes('/common/host_list') && !new URL(response.url()).searchParams.has('before_id')),
            page.getByRole('button', {name: '上一批', exact: true}).click(),
        ]);
        await page.waitForLoadState('networkidle');
        guard.step('remote ID, IP and product-name searches use real MySQL');
        await selector.locator('input').fill('#' + fixture.switch_host);await selector.locator('input').press('End');
        const idSearch = await page.waitForResponse(response => response.url().includes('/common/host_list') && new URL(response.url()).searchParams.get('keywords') === '#' + fixture.switch_host);
        assert.equal((await idSearch.json()).host_list.length, 1);
        await page.waitForLoadState('networkidle');
        const switchedSelector = page.waitForResponse(response => response.url().includes('/common/host_list') && new URL(response.url()).searchParams.get('hid') === String(fixture.switch_host));
        await page.locator('.el-select-dropdown:visible .el-select-dropdown__item').filter({hasText: '#' + fixture.switch_host + '-'}).click();
        await page.waitForURL(url => url.hash.includes('hid=' + fixture.switch_host));
        await switchedSelector;await page.locator('.admin-host-selector').waitFor();await page.waitForLoadState('networkidle');
        await page.waitForFunction(id => document.querySelector('.admin-host-selector input')?.value.startsWith('#' + id + '-'), fixture.switch_host);
        assert.match(await page.locator('.admin-host-selector input').inputValue(), new RegExp('#' + fixture.switch_host + '-'));
        await page.locator('.admin-host-selector').click();
        await page.locator('.admin-host-selector input').fill(fixture.search_ip);await page.locator('.admin-host-selector input').press('End');
        const ipSearch = await page.waitForResponse(response => response.url().includes('/common/host_list') && new URL(response.url()).searchParams.get('keywords') === fixture.search_ip);
        assert.deepEqual((await ipSearch.json()).host_list.map(row => row.id), [fixture.switch_host]);
        await page.waitForLoadState('networkidle');
        await page.locator('.admin-host-selector input').fill(fixture.product_name);await page.locator('.admin-host-selector input').press('End');
        const productSearch = await page.waitForResponse(response => response.url().includes('/common/host_list') && new URL(response.url()).searchParams.get('keywords') === fixture.product_name);
        assert.equal((await productSearch.json()).host_list.length, 50);
        await page.waitForLoadState('networkidle');
        assert.ok(await page.locator('.el-select-dropdown:visible .el-select-dropdown__item').count() <= 51);
        await page.keyboard.press('Escape');await guard.checkpoint(page);
        guard.step('foreign-host selection remains outside current customer');
        const foreignResponse = await context.request.get(app.url + `/admin/common/host_list?uid=2&selector=1&hid=${fixture.foreign_host}&keywords=%23${fixture.foreign_host}`);
        assert.equal(foreignResponse.status(), 200);
        const foreign = await foreignResponse.json();assert.equal(foreign.status, 200);
        assert.equal(foreign.selected_host, null);assert.deepEqual(foreign.host_list, []);
        await guard.checkpoint(page);
        guard.step('leave host page through customer billing navigation');
        const started = Date.now();
        await page.locator('a[href="#/customer-view/bill?id=2"]:visible').first().click();
        await page.waitForURL(url => url.hash.includes('/customer-view/bill'));
        await page.getByText('添加账单', {exact: true}).waitFor();
        await page.locator('.el-table__body').getByText('900001', {exact: true}).waitFor();
        await page.locator('.el-table__body').getByText('900002', {exact: true}).waitFor();
        await page.waitForLoadState('networkidle');leaves.push({wall_ms: Date.now() - started});
        await guard.checkpoint(page);
        const leaveTasks = guard.tasks.at(-1).entries;
        assert.ok(leaveTasks.every(entry => entry.duration <= 500), 'Leaving the bounded selector must not block the main thread for more than 500ms');
        for (const url of ['/admin/user_invoice?uid=2&page=1&limit=20', '/admin/invoice/index?uid=2&page=1&limit=20']) {
            const response = await context.request.get(app.url + url);
            assert.equal(response.status(), 200);
            const body = await response.json();assert.equal(body.status, 200);
            const rows = body.invocies || body.data;assert.equal(rows.length, 2);
            assert.deepEqual(rows.map(row => row.id).sort(), [900001, 900002]);
            readOnlySmoke.push({url, http: response.status(), business: body.status, ids: rows.map(row => row.id)});
        }
        guard.step('advanced invoice search accepts empty and unknown legacy types');
        const search = await page.evaluate(async () => {
            const token = document.cookie.split('; ').find(item => item.startsWith('XSRF-TOKEN='))?.slice('XSRF-TOKEN='.length);
            const response = await fetch('/admin/searchfornamelist', {method: 'POST', credentials: 'same-origin',
                headers: {'Accept': 'application/json', 'Content-Type': 'application/json', 'X-XSRF-TOKEN': decodeURIComponent(token || '')},
                body: JSON.stringify({table: 'Invoice', key: 'status', value: ['Paid', 'Unpaid'], page: 1, limit: 20})});
            return {http: response.status, body: await response.json()};
        });
        assert.equal(search.http, 200);assert.equal(search.body.status, 200);assert.equal(search.body.count, 2);
        assert.deepEqual(search.body.data.map(row => row.id).sort(), [900001, 900002]);
        assert.equal(search.body.price, '0.00');assert.equal(search.body.totalprice, '0.00');
        readOnlySmoke.push({url: '/admin/searchfornamelist', ...search});
        await Promise.all([...pendingSelectors]);
        for (const entry of selectorResponses) {
            assert.ok(entry.data.host_list.length <= 50);
            assert.ok(entry.data.host_list.every(row => row.id !== fixture.foreign_host));
        }
        assert.ok(selectorResponses.length >= 7, 'Initial, paging, searches and host switch must all hit real endpoint');
        const snapshot = await app.scenario('hosts', {step: 'snapshot'});
        assert.equal(snapshot.host_count, 11112);assert.equal(snapshot.foreign_host_count, 1);
        assert.equal(snapshot.current.domainstatus, 'Active');assert.equal(snapshot.switched.domainstatus, 'Active');
        await guard.assertClean();app.assertRuntimeClean();
        fs.writeFileSync(path.join(output, 'result.json'), JSON.stringify({status: 'Pass', fixture, snapshot, leaves,
            selector_responses: selectorResponses, read_only_smoke: readOnlySmoke, longtasks: guard.tasks, responses: guard.responses, violations: guard.violations,
            real_login: true, real_backend: true, real_mysql: true, seeded_browser_auth: false, stubbed_business_routes: false}, null, 2));
        console.log('PASS real 11112-host selector: current selection, bounded paging, ID/IP search, switch, customer scope and departure');
    } catch (error) {
        fs.writeFileSync(path.join(output, 'failure.json'), JSON.stringify({error: error.stack, selector_responses: selectorResponses,
            responses: guard?.responses, violations: guard?.violations, text: await page?.locator('body').innerText()}, null, 2));
        if (page) {fs.writeFileSync(path.join(output, 'failure.html'), await page.content());await page.screenshot({path: path.join(output, 'failure.png'), fullPage: true});}
        throw error;
    } finally {try {await context?.close();await browser?.close();} finally {await app.close();}}
}
if (require.main === module) main().catch(error => {console.error(error);process.exitCode = 1;});
