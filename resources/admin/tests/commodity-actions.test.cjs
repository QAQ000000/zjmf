const assert = require('node:assert/strict');
const path = require('node:path');
const vm = require('node:vm');
const {test} = require('node:test');
const {parseComponent} = require('vue-template-compiler');
const {readSource} = require('../tools/source-files.cjs');

const response = (status, fields = {}) => ({data: {status, ...fields}});
const tick = () => new Promise(resolve => setImmediate(resolve));

function mount(view, modules, expectedImports) {
    const source = readSource(path.join(__dirname, '../src/views', `${view}.vue`));
    const script = parseComponent(source).script.content.replace('export default ', '');
    const factory = vm.runInNewContext(`(${script})`, {
        __adminRender0() {}, __adminStaticRenderFns0: [], window: {zjmf_cw_lang: {}},
        localStorage: {getItem: () => null},
    });
    const imported = [];
    let guid = 0;
    const imports = id => {
        imported.push(id);
        if (id === '2877') return {a: component => ({exports: component})};
        if (id === '2118') return {a: () => ++guid};
        return modules[id] ?? {};
    };
    imports.r = () => {};
    const exports = {};
    factory({}, exports, imports);
    assert.deepEqual(imported, expectedImports.split(' '));

    const events = [];
    const page = {
        $lang: {cancel_del_text: 'cancelled', connection_succeed: 'connected'},
        $moment: () => ({format: format => format === 'MM' ? '06' : '2026'}),
        $message: Object.fromEntries(['error', 'success', 'info'].map(type => [type, msg => {
            events.push([type, msg]);
            return type;
        }])),
    };
    Object.assign(page, exports.default.data.call(page), exports.default.methods);
    return {page, events};
}

test('business list sends filters, initializes statuses and preserves errors', async () => {
    const requests = [];
    const rows = [{id: 7}];
    const offline = new Error('offline');
    const {page, events} = mount('BusinessManagement', {db75: {y(query) {
        requests.push({...query});
        if (requests.length === 2) return response(400, {msg: 'blocked'});
        if (requests.length === 3) throw offline;
        return response('200', {data: {status: {active: {name: 'Active'}}, rows, count: 1}});
    }}}, 'a9e3 ac1f 841c db75 1ee9 2877');
    Object.assign(page.search, {page: 2, limit: 15, keywords: 'host', status: 'active'});
    const loading = page.getData('1');
    assert.equal(page.tableLoading, true);
    assert.deepEqual(requests[0], {page: 2, limit: 15, order: '', sort: '', keywords: 'host', status: 'active'});
    assert.equal(await loading, undefined);
    assert.equal(page.tableLoading, false);
    assert.equal(page.tableList, rows);
    assert.equal(page.total, 1);
    assert.equal(page.searchOptions[1].type, 'active');
    assert.equal(await page.getData(), 'error');
    assert.deepEqual(events, [['error', 'blocked']]);
    await assert.rejects(page.getData(), error => error === offline);
    assert.equal(page.tableLoading, true);
});

const commodityImports = '4160 b0c0 ac1f 841c 159b 2118 db75 f421 6a8e 706a 2877';

test('commodity dialog and validation preserve the request branches and refresh timing', async () => {
    const calls = [];
    const offline = new Error('offline');
    const dialogData = {resourceFirstGroups: ['group'], cart_themes: ['cart'], resource: 8};
    let validate;
    const {page, events} = mount('CommodityManagement', {
        f421: {
            w: () => response(200, {data: dialogData}),
            p: form => { calls.push(['product', {...form}]); return response(200, {msg: 'saved'}); },
            B: form => {
                calls.push(['group', {...form}]);
                if (calls.length === 5) throw offline;
                return response(400, {msg: 'blocked'});
            },
        },
        '6a8e': {a: query => { calls.push(['alias', {...query}]); return response(200, {data: true}); }},
    }, commodityImports);
    page.$refs = {form: {validate: callback => { validate = callback; }}};
    page.getlist = () => { events.push(['refresh', page.btnLoading]); return new Promise(() => {}); };
    assert.equal(await page.getGroupDialogData(), undefined);
    assert.equal(page.resourceFirstGroups, dialogData.resourceFirstGroups);
    assert.equal(page.cart_themes, dialogData.cart_themes);
    assert.equal(await page.bmVerify(), undefined);
    assert.deepEqual(calls, []);
    Object.assign(page.addGroupForm, {alias: 'servers', id: 3});
    const verifying = page.bmVerify();
    assert.equal(page.bmVerifyLoding, true);
    await verifying;
    assert.deepEqual(calls[0], ['alias', {alias: 'servers', id: 3}]);
    assert.equal(page.isUsed, true);
    assert.equal(page.bmVerifyLoding, false);

    page.addGroupDialogVisible = true;
    page.createType = 1;
    await page.bmVerify();
    assert.deepEqual(calls[1], ['alias', {alias: 'servers'}]);
    assert.equal(await page.addGroupSubmit('form'), undefined);
    assert.equal(await validate(false), false);
    assert.equal(calls.length, 2);
    const saving = validate(true);
    assert.equal(page.btnLoading, true);
    const [kind, form] = calls[2];
    assert.deepEqual([kind, form.zjfm_api_id, form.zjmf_api_id, form.is_upstream, form.order_frm_tpl],
        ['product', 8, undefined, '1', 'default']);
    assert.equal(await saving, undefined);
    assert.deepEqual(events, [['success', 'saved'], ['refresh', true]]);
    assert.equal(page.btnLoading, false);
    assert.equal(page.addGroupDialogVisible, false);

    page.createType = '2';
    page.addGroupDialogVisible = true;
    assert.equal(await page.addGroupSubmit('form'), undefined);
    assert.equal(await validate(true), 'error');
    assert.equal(calls[3][0], 'group');
    assert.equal(calls[3][1].zjmf_api_id, 8);
    assert.equal(page.btnLoading, true);
    assert.equal(page.addGroupDialogVisible, true);
    await assert.rejects(validate(true), error => error === offline);
    assert.deepEqual(events.slice(2), [['error', 'blocked']]);
});

test('commodity list builds the tree and deletion keeps confirmation and rejection behavior', async () => {
    const requests = [];
    const product = {id: 3};
    const {page, events} = mount('CommodityManagement', {
        db75: {f: query => {
            requests.push({...query});
            return response(200, {data: {prefix: '/buy', products: {shop: {group: [product]}}}});
        }},
        f421: {m: id => {
            requests.push(id);
            if (id === 4) throw new Error('offline');
            return response(id === 3 ? 200 : 400, {msg: 'delete result'});
        }},
    }, commodityImports);
    page.id = 7;
    page.search.keywords = 'server';
    page.expandRows.push(99);
    const loading = page.getlist();
    assert.equal(page.tableLoading, true);
    assert.equal(page.tableList.length, 0);
    assert.equal(await loading, undefined);
    const [shop] = page.tableList;
    assert.equal(page.prefix, '/buy');
    assert.equal(shop.children, shop.groups);
    assert.equal(shop.groups[0].children, shop.groups[0].products);
    assert.equal(product.guid, 3);
    assert.deepEqual([...page.expandRows], [99, 1, 2]);

    let confirm;
    page.$confirm = () => new Promise(resolve => { confirm = resolve; });
    page.getData = () => events.push(['refresh']);
    assert.equal(page.deleteProduct(3), undefined);
    assert.deepEqual(requests, [{keyword: 'server', id: 7}]);
    confirm();
    await tick();
    page.$confirm = () => Promise.reject('cancel');
    page.deleteProduct(2);
    await tick();
    page.$confirm = () => Promise.resolve();
    page.deleteProduct(4);
    page.deleteProduct(5);
    await tick();
    assert.deepEqual(requests.slice(1), [3, 4, 5]);
    assert.deepEqual(events, [['success', 'delete result'], ['refresh'], ['error', 'delete result']]);
});

test('interface status and deletion keep loading, confirmation and return values', async () => {
    const requests = [];
    const server = {id: 8};
    const {page, events} = mount('GroupList', {bdf0: {
        a: id => { requests.push(['status', id]); return response(200, {data: {server_status: 0, msg: 'down'}}); },
        g: id => { requests.push(['delete', id]); return response(id === 8 ? 200 : 400, {msg: 'delete result'}); },
    }}, '4160 159b bdf0 4662 2877');
    page.$forceUpdate = () => events.push(['update', server.statusLoading]);
    const checking = page.getSingleStatus(server);
    assert.equal(server.statusLoading, true);
    assert.equal(await checking, undefined);
    assert.deepEqual(server, {id: 8, statusLoading: false, link_status: 0, msg: 'down'});
    page.$confirm = () => Promise.reject('cancel');
    assert.equal(await page.deleteServer(server), 'info');
    assert.deepEqual(requests, [['status', 8]]);
    page.$confirm = () => Promise.resolve('confirm');
    page.getInterface = () => { events.push(['refresh']); return new Promise(() => {}); };
    assert.equal(await page.deleteServer({id: 9}), 'error');
    assert.equal(await page.deleteServer(server), undefined);
    assert.deepEqual(requests.slice(1), [['delete', 9], ['delete', 8]]);
    assert.deepEqual(events, [['update', true], ['update', false], ['info', 'cancelled'],
        ['error', 'delete result'], ['success', 'delete result'], ['refresh']]);
});

test('product revenue flattens rows, selects a year and retains rows on a business error', async () => {
    const entries = [{products: [{id: 4}]}, {id: 5}];
    const years = [{value: 2025}, {value: 2026}];
    const requests = [];
    const {page} = mount('ProductRevenue', {'48fb': {c: query => {
        requests.push(query);
        return requests.length === 1 ? response(200, {data: entries, years, groups_count: 2}) : response(400, {total: 9});
    }}}, '4160 159b 2118 48fb 773a 2877');
    const loading = page.getProduct();
    assert.equal(page.tableLoading, true);
    assert.equal(requests[0], page.query);
    assert.equal(await loading, undefined);
    assert.deepEqual([...page.tableData], [entries[0], entries[0].products[0], entries[1]]);
    assert.deepEqual(Array.from(page.tableData, row => row.uid), [1, 2, 3]);
    assert.equal(entries[1].products.length, 0);
    assert.equal(page.total, 2);
    assert.equal(page.query.year, 2026);
    assert.equal(page.monthOptions.length, 6);
    const rows = page.tableData;
    assert.equal(await page.getProduct(), false);
    assert.equal(page.total, 9);
    assert.equal(page.tableLoading, false);
    assert.equal(page.tableData, rows);
});
