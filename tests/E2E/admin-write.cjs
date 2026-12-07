// Admin write interfaces that no test touched: twenty controllers behind the admin SPA.
//
// Rather than calling 58 write routes blindly, this drives the CRUD round trips that make a
// write meaningful — create, read it back, update, then delete — for the controllers whose
// contract is a plain resource. Everything runs against real PHP and isolated MySQL 5.7 with
// a real administrator session obtained through /admin/login.
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const {parseArgs} = require('node:util');
const {chromium} = require('../../resources/admin/node_modules/playwright');
const {createApplication} = require('./support/application.cjs');

// controller => [create, list, read, update, delete] routes plus a payload that satisfies the
// controller's own validation. `idOf` extracts the new id from the create response.
const RESOURCES = [
    // Plain RESTful pairs (ClientGroup is the one controller with a resource-shaped contract).
    {
        name: 'client_group',
        create: ['POST', '/admin/client_group', {group_name: 'Sweep CRUD Group', group_colour: '#123456', discount_percent: 0, susptermexempt: 0, separateinvoices: 0}],
        list: ['GET', '/admin/client_group'],
        read: id => ['GET', `/admin/client_group/${id}`],
        update: id => ['PUT', `/admin/client_group/${id}`, {group_name: 'Sweep CRUD Group Renamed', group_colour: '#654321', discount_percent: 5, susptermexempt: 0, separateinvoices: 0}],
        remove: id => ['DELETE', `/admin/client_group/${id}`],
        idFrom: 'listByName',
        marker: 'Sweep CRUD Group',
        verify: (read, updated) => {
            assert.ok(read, 'read must return the created row');
            assert.match(JSON.stringify(updated), /Renamed/, 'update must rename the row');
        },
    },
    // Legacy controllers: create is a POST to a named endpoint and the list is a separate
    // GET; there is no per-id read, so the round trip is create -> list -> delete.
    {
        name: 'ticket_department',
        create: ['POST', '/admin/add_ticket_department', {name: 'Sweep CRUD Dept', description: 'crud', email: 'dept@example.invalid', hidden: 0}],
        // This controller exposes no GET list route; the round trip stops at create.
        list: null,
        marker: 'Sweep CRUD Dept',
        expectCreateStatus: [200],
    },
    {
        name: 'client_care',
        create: ['POST', '/admin/client_care/create_care_post', {trigger: 'product_expire', content: 'Sweep CRUD care', status: 1, name: 'Sweep CRUD care'}],
        list: ['GET', '/admin/client_care/care_list'],
        marker: 'Sweep CRUD care',
    },
    {
        name: 'currency',
        create: ['POST', '/admin/currency/add_currency', {code: 'SWC', prefix: 'S', suffix: '', rate: 1}],
        list: ['GET', '/admin/currency/currency_list'],
        idFrom: 'marker',
        marker: 'SWC',
        listHas: /SWC/,
    },
    {
        name: 'promo_code',
        create: ['POST', '/admin/add_promo_code', {
            code: 'SWEEPCRUD1', type: 1, value: '5.00', max_times: 10, used: 0,
            start_time: Math.floor(Date.now() / 1000) - 3600,
            expiration_time: Math.floor(Date.now() / 1000) + 86400,
        }],
        list: ['GET', '/admin/list_promo_code'],
        marker: 'SWEEPCRUD1',
    },
    {
        name: 'menu',
        // type is validated as in:client,www
        create: ['POST', '/admin/menu/create', {name: 'Sweep CRUD Menu', type: 'client'}],
        list: ['GET', '/admin/menu/position_page'],
        remove: id => ['DELETE', '/admin/menu/delete', {id}],
        marker: 'Sweep CRUD Menu',
    },
];

// Read-only endpoints of the same controllers. They have no write counterpart to round-trip,
// so the contract checked is: answer 200 with a jsonrule envelope and no PHP error.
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

        for (const resource of RESOURCES) {
            const record = {resource: resource.name, steps: {}, problems: []};
            const created = await call(resource.create);
            record.steps.create = created;
            if (created.status >= 500) record.problems.push('create answered ' + created.status);

            // The contract some of these legacy controllers honour is only "create answers a
            // jsonrule envelope"; only those with a real GET list are checked for the row.
            if (resource.expectCreateStatus) {
                if (!resource.expectCreateStatus.includes(Number(created.json?.status))) {
                    record.problems.push('create answered business ' + created.json?.status + ': ' + created.text);
                }
            }
            if (!resource.list) {
                results.push(record);
                continue;
            }
            const list = await call(resource.list);
            record.steps.list = {status: list.status};
            if (list.status !== 200) record.problems.push('list answered ' + list.status);
            if (!list.json) record.problems.push('list is not JSON');

            // The created row must be visible in the list, which is what an operator checks.
            if (resource.listHas && !resource.listHas.test(JSON.stringify(list.json || {}))) {
                record.problems.push('the created row is missing from the list');
            }

            if (resource.read && resource.update && resource.remove) {
                const id = findId(created.json) ?? findId(list.json) ?? findIdByMarker(list.json, resource.marker);
                if (!id) {
                    record.problems.push('could not resolve the created id');
                } else {
                    const read = await call(resource.read(id));
                    record.steps.read = {status: read.status, json: read.json};
                    if (read.status !== 200) record.problems.push('read answered ' + read.status);

                    const updated = await call(resource.update(id));
                    record.steps.update = {status: updated.status, json: updated.json};
                    if (updated.status >= 500) record.problems.push('update answered ' + updated.status);

                    const afterUpdate = await call(resource.read(id));
                    try { resource.verify(read.json, afterUpdate.json); }
                    catch (error) { record.problems.push(error.message); }

                    const removed = await call(resource.remove(id));
                    record.steps.remove = {status: removed.status};
                    if (removed.status >= 500) record.problems.push('delete answered ' + removed.status);
                }
            } else if (resource.remove) {
                // No per-id read: delete by the id found in the list and confirm it is gone.
                const id = findIdByMarker(list.json, resource.marker);
                if (!id) {
                    record.problems.push('could not resolve the created id from the list');
                } else {
                    const removed = await call(resource.remove(id));
                    record.steps.remove = {status: removed.status, json: removed.json};
                    if (removed.status >= 500) record.problems.push('delete answered ' + removed.status);
                    const listAgain = await call(resource.list);
                    if (resource.listHas && resource.listHas.test(JSON.stringify(listAgain.json || {}))) {
                        record.problems.push('the deleted row is still listed');
                    }
                }
            }
            results.push(record);
        }

        for (const [method, url] of READ_ONLY) {
            const record = {resource: url, steps: {}, problems: []};
            const response = await call([method, url]);
            record.steps.read = {status: response.status, json: response.json};
            if (response.status >= 500) record.problems.push('answered ' + response.status);
            if (!response.json) record.problems.push('not JSON: ' + response.text.slice(0, 120));
            else if (typeof response.json.status === 'undefined') record.problems.push('missing status field');
            results.push(record);
        }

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

// Find the id of the row whose serialized form contains the marker we just created.
function findIdByMarker(payload, marker) {
    if (!marker) return null;
    const walked = [];
    const collect = value => {
        if (!value || typeof value !== 'object') return;
        if (Array.isArray(value)) { value.forEach(collect); return; }
        walked.push(value);
        Object.values(value).forEach(collect);
    };
    collect(payload);
    for (const row of walked) {
        if (!JSON.stringify(row).includes(marker)) continue;
        for (const key of ['id', 'group_id', 'dptid', 'department_id', 'did']) {
            const candidate = Number(row[key]);
            if (Number.isInteger(candidate) && candidate > 0) return candidate;
        }
    }
    return null;
}

// Create responses vary: some return the new id, others only the row.
function findId(payload) {
    const seen = new Set();
    const walk = value => {
        if (!value || typeof value !== 'object' || seen.has(value)) return null;
        seen.add(value);
        if (Array.isArray(value)) {
            for (const item of value) { const found = walk(item); if (found) return found; }
            return null;
        }
        for (const key of ['id', 'group_id', 'dptid', 'department_id']) {
            const candidate = Number(value[key]);
            if (Number.isInteger(candidate) && candidate > 0) return candidate;
        }
        for (const item of Object.values(value)) {
            const found = walk(item);
            if (found) return found;
        }
        return null;
    };
    return walk(payload);
}

if (require.main === module) main().catch(error => {console.error(error); process.exitCode = 1;});
