// Six backend CRUD contracts plus thirteen read-only checks against real PHP,
// isolated MySQL 5.7 and an administrator session obtained through /admin/login.
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const {parseArgs} = require('node:util');
const {chromium} = require('../../resources/admin/node_modules/playwright');
const {createApplication} = require('./support/application.cjs');

const {assertSuccess, roundTrip} = require('./support/admin-write-contract.cjs');

function resources() {
    const group = {group_name: 'Sweep CRUD Group', group_colour: '#123456', discount_percent: 0, susptermexempt: 0, separateinvoices: 0};
    const department = {name: 'Sweep CRUD Dept', description: 'crud', email: 'dept@example.invalid', hidden: 0};
    const care = {trigger: 'product_after_order', name: 'Sweep CRUD care', ids: [9001], method: ['email'],
        time: 7, range_type: 1, status: 0, mailtemp_id: 0, message_id: 0};
    const currency = {code: 'SWC', prefix: 'S', suffix: '', format: 1, rate: 1};
    const promo = {code: 'SWEEPCRUD1', type: 'fixed', value: '5.00', max_times: 10,
        start_time: Math.floor(Date.now() / 1000) - 3600,
        expiration_time: Math.floor(Date.now() / 1000) + 86400};
    let sentinelId;
    return [
        {name: 'client_group', markerKey: 'group_name',
            create: ['POST', '/admin/client_group', group], createBusiness: [201], createHttp: [201],
            list: ['GET', '/admin/client_group'], rows: json => json.data,
            read: id => ['GET', `/admin/client_group/${id}`], readRow: json => json.data,
            update: id => ['PUT', `/admin/client_group/${id}`, {...group, group_name: group.group_name + ' Renamed', discount_percent: 5}],
            updateBusiness: [203], remove: id => ['DELETE', `/admin/client_group/${id}`],
            created: {group_name: group.group_name, discount_percent: 0},
            updated: {group_name: group.group_name + ' Renamed', discount_percent: 5}},
        {name: 'ticket_department', markerKey: 'name',
            create: ['POST', '/admin/add_ticket_department', department],
            list: ['GET', '/admin/list_ticket_department'], rows: json => json.data,
            read: id => ['GET', `/admin/list_ticket_department/${id}`], readRow: json => json.data,
            update: id => ['POST', '/admin/save_ticket_department', {id, name: department.name + ' Renamed', email: department.email}],
            remove: id => ['POST', '/admin/delete_ticket_department', {id}],
            created: {name: department.name}, updated: {name: department.name + ' Renamed'}},
        {name: 'client_care', markerKey: 'name', idKey: 'care_id',
            before: async call => {
                // A second rule prevents update()'s affected-row count (1) from masquerading as its ID.
                assertSuccess(await call(['POST', '/admin/client_care/create_care_post',
                    {...care, name: 'Sweep CRUD care sentinel', trigger: 'register_surpass', ids: undefined}]), 'care sentinel create');
                const json = assertSuccess(await call(['GET', '/admin/client_care/care_list']), 'care sentinel list');
                sentinelId = Number(json.care_list.find(row => row.name === 'Sweep CRUD care sentinel')?.care_id);
                assert.ok(sentinelId > 0);
                const condition = assertSuccess(await call(['GET', '/admin/client_care/search_condition']), 'care trigger catalogue');
                assert.deepEqual(condition.trigger.map(row => row.name), ['product_after_order', 'product_before_order_due',
                    'register_no_order', 'register_order_no_pay', 'register_surpass']);
            },
            create: ['POST', '/admin/client_care/create_care_post', care],
            list: ['GET', '/admin/client_care/care_list?limit=100'], rows: json => json.care_list,
            read: id => ['GET', `/admin/client_care/edit_care/${id}`], readRow: json => json.care,
            update: id => ['POST', '/admin/client_care/edit_care_post', {...care, id, name: care.name + ' Renamed', ids: [9002], time: 9}],
            remove: id => ['DELETE', `/admin/client_care/delete_care/${id}`],
            created: {name: care.name, time: 7}, updated: {name: care.name + ' Renamed', time: 9},
            verifyRead: (json, step, id) => {
                assert.notEqual(id, sentinelId);
                assert.deepEqual(json.link_products.map(Number), step === 'read' ? [9001] : [9002]);
            },
            afterUpdate: async (call, id, record) => {
                const request = ['POST', '/admin/client_care/edit_care_post', {...care, id, name: care.name + ' Renamed',
                    trigger: 'register_no_order', ids: undefined}];
                const changed = await call(request);
                record.steps.changeToRegistration = changed;
                assertSuccess(changed, 'care change to registration');
                const json = assertSuccess(await call(['GET', `/admin/client_care/edit_care/${id}`]), 'care registration readback');
                assert.equal(json.care.trigger, 'register_no_order');
                assert.deepEqual(json.link_products, [], 'registration rules must clear former product links');
                const sentinel = assertSuccess(await call(['GET', `/admin/client_care/edit_care/${sentinelId}`]), 'care sentinel unchanged');
                assert.deepEqual(sentinel.link_products, [], 'editing another rule must not attach links to the first rule');
            },
            afterDelete: async (call, id) => {
                const json = assertSuccess(await call(['GET', `/admin/client_care/edit_care/${id}`]), 'care deleted read');
                assert.deepEqual(json.care, []);
                assert.deepEqual(json.link_products, []);
                assertSuccess(await call(['DELETE', `/admin/client_care/delete_care/${sentinelId}`]), 'care sentinel delete');
            }},
        {name: 'currency', markerKey: 'code', create: ['POST', '/admin/currency/add_currency', currency],
            list: ['GET', '/admin/currency/currency_list'], rows: json => json.currencies,
            read: id => ['GET', `/admin/currency/edit_currency/${id}`], readRow: json => json.currency,
            update: id => ['POST', '/admin/currency/edit_currency_post', {...currency, id, code: 'SWR', rate: 1.23}],
            remove: id => ['DELETE', `/admin/currency/delete_currency/${id}`],
            created: {code: currency.code, rate: 1}, updated: {code: 'SWR', rate: 1.23}},
        {name: 'promo_code', markerKey: 'code', create: ['POST', '/admin/add_promo_code', promo],
            list: ['GET', '/admin/list_promo_code?type=all'], rows: json => json.data,
            // The per-id detail route is explicitly unimplemented; use the actual edit form contract.
            read: id => ['GET', `/admin/save_promo_code/page?id=${id}`], readRow: json => json.promo_code,
            update: id => ['POST', '/admin/save_promo_code', {id, code: 'SWEEPCRUD2', type: promo.type, value: '6.34', appliesto: [9001], start_time: promo.start_time, expiration_time: promo.expiration_time}],
            remove: id => ['POST', '/admin/delete_promo_code', {id}],
            created: {code: promo.code, value: 5}, updated: {code: 'SWEEPCRUD2', value: 6.34}},
        {name: 'menu', markerKey: 'name', create: ['POST', '/admin/menu/create', {name: 'Sweep CRUD Menu', type: 'client'}],
            list: ['GET', '/admin/menu/position_page'], rows: json => json.data.client_menu_item,
            read: id => ['GET', `/admin/menu/setting_page?menuid=${id}`],
            readRow: (json, id) => json.data.menu.find(row => Number(row.id) === id),
            update: id => ['POST', '/admin/menu/edit', {id, name: 'Sweep CRUD Menu Renamed', nav: [
                {id: 'e2e-nav', name: 'Sweep navigation', url: '/e2e-menu', pid: 0, order: 0, fa_icon: '', nav_type: 1, relid: []}]}],
            remove: id => ['DELETE', '/admin/menu/delete', {id}],
            created: {name: 'Sweep CRUD Menu'}, updated: {name: 'Sweep CRUD Menu Renamed'},
            verifyRead: (json, step) => {
                if (step === 'afterUpdate') assert.equal(json.data.nav[0]?.name, 'Sweep navigation');
            }},
    ];
}

// These checks require HTTP 200, business status 200 and no PHP runtime warning.
const READ_ONLY = [
    ['GET', '/admin/cancel_request/cancellist'],
    ['GET', '/admin/cancel_request/list'],
    ['GET', '/admin/community/configLang'],
    ['GET', '/admin/community/clientConfigLang'],
    ['GET', '/admin/certifi_alipay_detail'],
    ['GET', '/admin/certifi_alipay_biz_code'],
    ['GET', '/admin/certifi_three_type'],
    ['GET', '/admin/ticket_prereply_list'],
    ['GET', '/admin/add_ticket_prereply_category/page'],
    ['GET', '/admin/add_ticket_prereply/page'],
    ['GET', '/admin/get_ticket_deliver'],
    ['GET', '/admin/provision/list'],
    ['GET', '/admin/provision/metadata'],
];

async function main() {
    const {values} = parseArgs({options: {candidate: {type: 'string'}, output: {type: 'string'}}});
    const output = path.resolve(values.output || 'output/playwright/admin-write-' + Date.now());
    fs.mkdirSync(output, {recursive: true});
    assert.equal(fs.readdirSync(output).length, 0, 'Use an empty artifact directory');
    const app = await createApplication({candidate: values.candidate, output});
    const save = (name, data) => fs.writeFileSync(path.join(output, name + '.json'), JSON.stringify(data, null, 2));
    let browser, context, page;
    const results = [];
    try {
        await app.scenario('sweep', {step: 'seed'});
        browser = await chromium.launch({executablePath: process.env.PLAYWRIGHT_CHROMIUM_EXECUTABLE});
        context = await browser.newContext({viewport: {width: 1440, height: 1000}});
        await context.addInitScript(() => {
            if (!/^https?:$/.test(location.protocol)) return;
            localStorage.setItem('zjmf_lang_type', 'CN');
            localStorage.setItem('zjmf_lang_file_name', 'zh');
        });
        page = await context.newPage();
        page.setDefaultTimeout(20000);

        await page.goto(app.url + '/admin/#/login');
        await page.locator('input').first().fill('codex-e2e-admin');
        await page.locator('input[type=password]').fill(app.password);
        await page.getByRole('button', {name: '登录', exact: true}).click();
        await page.waitForURL(url => !url.hash.includes('/login'));
        await page.waitForLoadState('networkidle');

        const call = async ([method, url, body]) => {
            return page.evaluate(async ({method, url, body}) => {
                const xsrf = decodeURIComponent((document.cookie.match(/XSRF-TOKEN=([^;]+)/) || [])[1] || '');
                const response = await fetch(url, {
                    method,
                    headers: {'Content-Type': 'application/json', Accept: 'application/json', 'X-XSRF-TOKEN': xsrf},
                    body: body === undefined ? undefined : JSON.stringify(body),
                });
                const text = await response.text();
                let json = null;
                try { json = JSON.parse(text); } catch {}
                return {status: response.status, json, text: text.slice(0, 300)};
            }, {method, url, body});
        };

        for (const resource of resources()) {
            const record = {resource: resource.name, steps: {}, problems: []};
            try {await roundTrip(call, resource, record);}
            catch (error) {record.problems.push(error.message);}
            results.push(record);
        }

        assertSuccess(await call(['POST', '/admin/add_ticket_prereply_category', {name: 'Sweep CRUD preset category'}]), 'preset category setup');
        const categories = assertSuccess(await call(['GET', '/admin/ticket_prereply_list']), 'preset categories');
        const categoryId = Number(categories.prereply.find(row => row.name === 'Sweep CRUD preset category')?.id);
        assert.ok(categoryId > 0, 'read-only edit form needs an existing category');
        for (const [method, baseUrl] of READ_ONLY) {
            const url = baseUrl === '/admin/add_ticket_prereply_category/page' ? `${baseUrl}?id=${categoryId}` : baseUrl;
            const record = {resource: url, steps: {}, problems: []};
            const response = await call([method, url]);
            record.steps.read = {status: response.status, json: response.json};
            try {assertSuccess(response, url);}
            catch (error) {record.problems.push(error.message);}
            results.push(record);
        }
        assertSuccess(await call(['DELETE', `/admin/delete_ticket_prereply_category/${categoryId}`]), 'preset category cleanup');

        const runtimeIssues = app.runtimeIssues();
        const failed = results.filter(row => row.problems.length > 0);
        save('crud', {total: results.length, failed: failed.length, runtime_issues: runtimeIssues, results});
        save('result', {status: failed.length || runtimeIssues.length ? 'Fail' : 'Pass',
            resources: results.length, passed: results.length - failed.length,
            failed: failed.map(row => row.resource), runtime_issue_count: runtimeIssues.length,
            real_login: true, real_backend: true, real_mysql: true});
        console.log(`admin write crud: ${results.length - failed.length}/${results.length} resources clean, `
            + `${runtimeIssues.length} PHP runtime issues`);
        assert.deepEqual(failed.map(row => row.resource), [], 'Admin write interfaces must round-trip');
        assert.deepEqual(runtimeIssues, [], 'Admin write interfaces must not log PHP warnings');
    } catch (error) {
        save('failure', {error: error.stack, results: results.filter(row => row.problems.length)});
        if (page) await page.screenshot({path: path.join(output, 'failure.png'), fullPage: true}).catch(() => {});
        throw error;
    } finally {
        try {await context?.close(); await browser?.close();} finally {await app.close();}
    }
}

if (require.main === module) main().catch(error => {console.error(error); process.exitCode = 1;});
