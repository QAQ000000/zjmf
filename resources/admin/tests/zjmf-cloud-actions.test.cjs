const assert = require('node:assert/strict');
const path = require('node:path');
const vm = require('node:vm');
const {test} = require('node:test');
const {parseComponent} = require('vue-template-compiler');
const {readSource} = require('../tools/source-files.cjs');

const response = (status, fields = {}) => ({data: {status, ...fields}});
const tick = () => new Promise(resolve => setImmediate(resolve));
const pending = () => new Promise(() => {});
const offline = new Error('offline');

function mount(view, modules, globals = {}) {
    const source = readSource(path.join(__dirname, '../src/views', `${view}.vue`));
    const script = parseComponent(source).script.content.replace('export default ', '');
    const factory = vm.runInNewContext(`(${script})`, {
        AbortController, __adminRender0() {}, __adminStaticRenderFns0: [], window: {zjmf_cw_lang: {}},
        localStorage: {getItem: () => '25'}, ...globals,
    });
    const imports = id => {
        assert.ok(!['96cf', '1da1'].includes(id));
        return ({2877: {a: component => ({exports: component})}, ...modules})[id] ?? {};
    };
    imports.r = () => {};
    const exports = {};
    factory({}, exports, imports);

    const events = [];
    let validate;
    const form = {
        validate: callback => { validate = callback; },
        resetFields: () => events.push(['reset']),
    };
    const message = ({type, message}) => events.push([type, message]);
    for (const type of ['success', 'warning', 'error']) {
        message[type] = text => events.push([type, text]);
    }
    const page = {
        $lang: {connection_succeed: 'connected', canceled: 'canceled', drag_to_the_correct_product_group: 'invalid drag'},
        $route: {query: {}, params: {}}, $message: message,
        $refs: {elForm: form, addServerForm: form, addProductRef: form, copyProductFormRef: form},
        $router: {push: route => events.push(['route', structuredClone(route)])},
    };
    Object.assign(page, exports.default.data.call(page), exports.default.methods);
    return {page, events, validate: valid => validate(valid), created: () => exports.default.created.call(page)};
}

test('supplier balances are sequential and route refresh checks the first row', async () => {
    const rows = [{id: 1, status: 1}, {id: 2, status: 0}];
    const requests = [];
    let finishCredit;
    const {page, events} = mount('ZjmfApi', {e52a: {
        d: search => { requests.push(search); return response(200, {data: {list: rows, sum: 2}}); },
        g: ({id}) => {
            requests.push(id);
            return id === 1 ? new Promise(resolve => { finishCredit = resolve; }) : Promise.resolve(response(400));
        },
        e: id => { requests.push(['status', id]); return pending(); },
    }});
    page.$route.params.refreshId = '2';
    const listing = page.getData();
    assert.equal(page.tableLoading, true);
    await tick();
    assert.deepEqual(requests, [page.search, 1]);
    assert.equal(rows[1].desc, '链接失败');
    assert.equal(rows[1].loadingTwo, true);
    finishCredit(response('200', {data: {credit: '12.5', currency: {prefix: '¥'}}}));
    await listing;
    assert.deepEqual(requests, [page.search, 1, 2]);
    assert.deepEqual(rows.map(({credit, prefix, loadingTwo}) => [credit, prefix, loadingTwo]), [[12.5, '¥', false], ['', '', false]]);
    assert.equal(page.total, 2);
    assert.equal(page.tableLoading, false);
    assert.deepEqual(events, []);

    page.$route.params.refreshId = '1';
    const listingWithStatus = page.getData();
    await tick();
    finishCredit(response(400));
    await listingWithStatus;
    assert.deepEqual(requests.at(-1), ['status', 1]);
    assert.equal(rows[0].loading, true);
    assert.equal(page.tableLoading, false);
});

test('supplier submit waits for the list and dispatches the selected status refresh', async () => {
    const requests = [];
    let finishList;
    const {page, events, validate} = mount('ZjmfApi', {e52a: {
        a: form => { requests.push(['create', form]); return response(200, {msg: 'created'}); },
        f: form => { requests.push(['edit', form]); return Promise.reject(offline); },
    }});
    page.getData = () => new Promise(resolve => { finishList = resolve; });
    page.refreashStatus = row => { requests.push(['status', row]); return pending(); };
    page.dialogVisiable = true;
    assert.equal(page.submit(), undefined);
    assert.equal(await validate(false), false);
    assert.deepEqual(requests, []);
    const saving = validate(true);
    await tick();
    assert.deepEqual(requests, [['create', page.formData]]);
    assert.equal(page.dialogVisiable, false);
    assert.equal(page.btnLoading, true);
    page.tableData = [{id: 3}];
    finishList();
    await saving;
    assert.deepEqual(requests.at(-1), ['status', page.tableData[0]]);
    assert.equal(page.btnLoading, false);
    page.formData.id = 3;
    await assert.rejects(validate(true), error => error === offline);
    assert.deepEqual(requests.at(-1), ['edit', page.formData]);
    assert.equal(page.btnLoading, true);
    assert.deepEqual(events, [['success', 'created']]);
});

test('cloud servers preserve list/status order, update payload and delete errors', async () => {
    const row = {id: 7};
    const calls = [];
    let finishList, finishStatus;
    const {page, events, validate, created} = mount('Zjmfcloud', {a27e: {a: request => {
        calls.push(structuredClone(request));
        switch (request.method) {
        case 'post': return new Promise(resolve => { finishStatus = resolve; });
        case 'put': return Promise.resolve(response(409, {msg: 'invalid'}));
        case 'delete': return Promise.reject(offline);
        default: return new Promise(resolve => { finishList = resolve; });
        }
    }}}, {location: {href: '/cloud?searchObj=filters'}});
    page.$arrangeUrl = query => { assert.equal(query, '=filters'); return '{"search":"node"}'; };
    page.$urlUpdate = (params, href, query) => calls.push([params.search, href, query]);
    const loading = created();
    assert.deepEqual(calls, [
        ['node', '/cloud?searchObj=filters', page.$route.query],
        {url: 'dcimcloud/server', params: {page: 1, limit: 25, orderby: 'id', sort: 'desc', search: 'node'}},
    ]);
    finishList(response(200, {data: {list: [row], sum: 4, orderby: 'name'}}));
    await loading;
    assert.deepEqual(calls[2], {url: 'dcimcloud/server/7/status', method: 'post'});
    assert.equal(row.statusLoading, true);
    finishStatus(response(200, {server_status: 1}));
    await tick();
    assert.deepEqual(row, {id: 7, statusLoading: false, api_status: 1, msg: 'connected'});
    assert.equal(page.total, 4);
    assert.equal(page.orderby, 'name');

    page.dialog.type = 'update';
    page.addServerFormData.id = 7;
    assert.equal(page.handelConfirm(), undefined);
    assert.equal(await validate(false), false);
    assert.equal(await validate(true), false);
    assert.deepEqual(calls[3], {url: 'dcimcloud/server', method: 'put', data: {...page.addServerFormData}});
    assert.equal(calls[3].data.account_type, undefined);
    assert.equal(calls[3].data.reinstall_price, undefined);
    assert.equal(page.submitLoading, false);
    page.$confirm = () => Promise.reject('cancel');
    assert.equal(page.deleteServer(8), undefined);
    await tick();
    assert.equal(calls.length, 4);
    page.$confirm = () => Promise.resolve();
    page.deleteServer(7);
    await tick();
    assert.deepEqual(calls[4], {url: 'dcimcloud/server', method: 'delete', data: {id: 7}});
    assert.deepEqual(events, [['error', 'invalid'], ['info', 'canceled'], ['info', 'canceled']]);
});

test('cloud products preserve list flattening, copy routing and drag payloads', async () => {
    const product = {id: 2, gid: 1};
    const group = {id: 1, products: [product]};
    const other = {id: 3, products: []};
    const requests = [];
    let drag, uid = 0;
    const {page, events, validate} = mount('ZjmfcloudProduct', {
        aa47: {a: {create: (body, options) => { assert.equal(body, 'tbody'); drag = options; }}},
        2118: {a: () => ++uid},
        '6a8e': {f: () => response(400, {msg: 'unavailable'})},
        f421: {
            x: params => { requests.push({...params}); return response(200, {data: [group, other], total: 2}); },
            h: form => { requests.push(form); return response(200, {pid: 9, msg: 'copied'}); },
            F: params => { requests.push({...params}); return response(200, {msg: 'sorted'}); },
            E: params => { requests.push({...params}); return response(409, {msg: 'blocked'}); },
        },
    }, {
        document: {querySelector: selector => selector.split(' ')[1]},
        setTimeout: (callback, delay) => { assert.equal(delay, 500); callback(); },
    });
    await page.getData();
    assert.deepEqual(Array.from(page.tableData), [group, product, other]);
    assert.deepEqual([group.uid, product.uid, other.uid, page.total], [1, 2, 3, 2]);
    await page.showCopyProduct();
    assert.equal(page.copyProductDialog, true);
    assert.equal(page.copyProduct(), undefined);
    assert.equal(await validate(false), false);
    await validate(true);
    assert.equal(page.copyProductDialog, false);
    assert.equal(page.btnLoading, false);

    page.getData = () => { events.push(['refresh']); return pending(); };
    page.rowDrag();
    assert.equal(await drag.onEnd({oldIndex: 1, newIndex: 0}), false);
    await drag.onEnd({oldIndex: 1, newIndex: 2});
    await drag.onEnd({oldIndex: 2, newIndex: 0});
    assert.deepEqual(requests, [
        {type: 'dcimcloud'}, page.copyProductFormData,
        {pid: 2, gid: 1, pre_pid: undefined, current_gid: 3}, {gid: 3, pre_gid: 0},
    ]);
    assert.deepEqual(events, [
        ['error', 'unavailable'], ['success', 'copied'], ['reset'], ['route', {path: '/edit-product', query: {id: 9}}],
        ['warning', 'invalid drag'], ['refresh'], ['success', 'sorted'], ['refresh'], ['error', 'blocked'],
    ]);
});
