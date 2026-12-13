const assert = require('node:assert/strict');
const {readFileSync} = require('node:fs');
const path = require('node:path');
const {test} = require('node:test');
const vm = require('node:vm');

const directory = path.join(__dirname, '../src/views/manual-resource');
const [actions, list] = ['resource-and-supplier-actions.js', 'resource-list.js']
    .map(file => readFileSync(path.join(directory, file), 'utf8'));
const href = 'https://example.test/manual-resource';
const response = (status, fields = {}) => ({data: {status, ...fields}});
const offline = new Error('offline');

function deferred() {
    let resolve, reject;
    const promise = new Promise((yes, no) => { resolve = yes; reject = no; });
    return {promise, resolve, reject};
}

function mount(api) {
    const {methods} = vm.runInNewContext(`({methods: {${actions}${list}})`, {
        c: api, location: {href},
    });
    const events = [];
    const page = {
        ...methods,
        search: {}, search2: {type: 'manual'}, pageInfo: {}, pageInfo2: {},
        $route: {query: {}, params: {}},
        $urlUpdate: (...args) => events.push(['url', ...args]),
        $moment: ms => ({ms, diff: other => (ms - other.ms) / 86400000}),
        $message: {
            error: msg => events.push(['error', msg]),
            success: msg => events.push(['success', msg]),
        },
        refreshRow: row => { events.push(['ipmi', row]); return new Promise(() => {}); },
        dcimRefreshRow: row => { events.push(['dcim_client', row]); return new Promise(() => {}); },
    };
    return {page, events};
}

test('resource and supplier lists run independently and apply their own response', async () => {
    const resources = deferred();
    const suppliers = deferred();
    const requests = [];
    const {page, events} = mount({
        r: search => { requests.push(['resource', search]); return resources.promise; },
        s: search => { requests.push(['supplier', search]); return suppliers.promise; },
    });
    page.$route.query.id = 4;
    page.$route.params = {type: 'ipmi', id: 2};
    const resourceResult = page.getData();
    const supplierResult = page.getData2();
    assert.equal(page.tableLoading, true);
    assert.deepEqual(events.shift(), ['url', page.search, href, page.$route.query]);
    assert.deepEqual(requests, [['resource', {api_id: 4}], ['supplier', {type: 'all'}]]);
    assert.equal(requests[0][1], page.search);
    assert.equal(requests[1][1], page.search2);

    const supplierRows = [{id: 4}];
    suppliers.resolve(response(200, {data: supplierRows, total: 1}));
    assert.equal(await supplierResult, undefined);
    assert.equal(page.tableLoading, true);
    assert.equal(page.tableData02, supplierRows);
    assert.equal(page.typeSelectOption, supplierRows);
    assert.equal(page.pageInfo2.total02, 1);

    const rows = [
        {id: 2, nextduedate: 11 * 86400, paid_time: 0, button: ['reinstall']},
        {id: 2, nextduedate: 10 * 86400, paid_time: 0, button: ['crackPass']},
        {id: '2', button: []},
    ];
    const apis = [{id: 5}];
    resources.resolve(response(200, {data: rows, apis, total: 6}));
    assert.equal(await resourceResult, undefined);
    assert.equal(page.tableLoading, false);
    assert.equal(page.typeSelectOption, apis);
    assert.equal(page.tableData, rows);
    assert.equal(page.pageInfo.total, 6);
    assert.deepEqual(rows.map(row => [row.loading, row.timer, row.result, row.nextColor]), [
        [false, null, null, 'red'], [false, null, null, ''], [false, null, null, ''],
    ]);
    assert.deepEqual({...rows[0].reinstallObj}, {});
    assert.deepEqual({...rows[1].reinstallObj}, {});
    assert.equal(rows[2].reinstallObj, undefined);
    assert.equal(events[0][0], 'ipmi');
    assert.equal(events[0][1], rows[1]);

    page.$route.params = {type: 'dcim_client', id: 99};
    await page.getData();
    assert.equal(events.at(-1)[0], 'dcim_client');
    assert.deepEqual({...events.at(-1)[1]}, {});
});

test('list errors, supplier filter and pagination preserve their return behavior', async () => {
    let resources = response(400, {msg: 'resource failed'});
    let suppliers = response(400);
    const {page, events} = mount({r: () => resources, s: () => suppliers});
    assert.equal(await page.getData(), undefined);
    assert.equal(page.tableLoading, true);
    assert.equal(await page.getData2(page.search2), undefined);
    assert.equal(page.search2.type, 'manual');
    suppliers = response(400, {msg: 'supplier failed'});
    await page.getData2(page.search2);
    assert.deepEqual(events.filter(([type]) => type === 'error'), [
        ['error', 'resource failed'], ['error', 'supplier failed'],
    ]);

    const options = [];
    page.typeSelectOption = options;
    const rows = [{id: 1}];
    suppliers = response(200, {data: rows, total: 1});
    await page.getData2(page.search2);
    assert.equal(page.typeSelectOption, options);
    assert.equal(page.tableData02, rows);

    resources = Promise.reject(offline);
    suppliers = Promise.reject(offline);
    await Promise.all([assert.rejects(page.getData(), offline), assert.rejects(page.getData2(), offline)]);
    assert.equal(page.tableLoading, true);

    const pending = new Promise(() => {});
    page.getData = (...args) => { events.push(['resource', ...args]); return pending; };
    page.getData2 = (...args) => { events.push(['supplier', ...args]); return pending; };
    assert.deepEqual(await Promise.all([
        page.handleSizeChange(20), page.currentChange(3),
        page.handleSizeChange02(30), page.currentChange02(4),
    ]), [undefined, undefined, undefined, undefined]);
    assert.deepEqual(page.search, {limit: 20, page: 3});
    assert.deepEqual(page.search2, {type: 'all', limit: 30, page: 4});
    assert.deepEqual(events.slice(-4), [['resource', page.search], ['resource', page.search], ['supplier'], ['supplier']]);
});

test('deletes wait for confirmation and preserve cancellation, failures and refreshes', async () => {
    const requests = [];
    const {page, events} = mount({
        k: ({id}) => {
            requests.push(['resource', id]);
            if (id === 4) return Promise.reject(offline);
            return response(id === 2 ? 409 : 200, {msg: id === 2 ? 'blocked' : 'deleted'});
        },
        l: ({id}) => { requests.push(['supplier', id]); return response(200, {msg: 'supplier deleted'}); },
    });
    const confirmations = [];
    page.$lang = {action_permanent_delete_resource: 'delete resource', hint: 'hint', confirm: 'yes', cancel: 'no'};
    page.$confirm = (message, title, options) => {
        const gate = deferred();
        const confirmation = {message, title, options: {...options}, ...gate};
        confirmations.push(confirmation);
        return {then: callback => (confirmation.result = gate.promise.then(callback))};
    };
    page.getData = search => { events.push(['resource', search]); return new Promise(() => {}); };
    page.getData2 = search => { events.push(['supplier', search]); return new Promise(() => {}); };

    assert.equal(page.deleteResourceManageData({id: 1}), undefined);
    assert.equal(page.deleteResource({id: 2}), undefined);
    assert.equal(page.deleteUpStream({id: 3}), undefined);
    page.deleteResource({id: 4});
    page.deleteUpStream({id: 5});
    assert.deepEqual(requests, []);
    assert.deepEqual(confirmations.slice(0, 3).map(({message, title, options}) => [message, title, options]), [
        ['此操作将永久删除该资源, 是否继续?', '提示', {confirmButtonText: '确定', cancelButtonText: '取消', type: 'warning'}],
        ['delete resource', 'hint', {confirmButtonText: 'yes', cancelButtonText: 'no', type: 'warning'}],
        ['此操作将永久删除该上游, 是否继续?', '提示', {confirmButtonText: '确定', cancelButtonText: '取消', type: 'warning'}],
    ]);
    confirmations[4].reject(new Error('cancel'));
    for (const index of [2, 1, 0, 3]) confirmations[index].resolve();
    assert.equal(await confirmations[2].result, undefined);
    assert.equal(await confirmations[1].result, false);
    assert.equal(await confirmations[0].result, undefined);
    await assert.rejects(confirmations[3].result, offline);
    assert.deepEqual(requests, [['supplier', 3], ['resource', 2], ['resource', 1], ['resource', 4]]);
    assert.deepEqual(events, [
        ['success', 'supplier deleted'], ['supplier', page.search2], ['error', 'blocked'],
        ['success', 'deleted'], ['resource', page.search],
    ]);
});
