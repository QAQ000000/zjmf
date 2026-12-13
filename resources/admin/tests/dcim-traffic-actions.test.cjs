const assert = require('node:assert/strict');
const path = require('node:path');
const vm = require('node:vm');
const {test} = require('node:test');
const {parseComponent} = require('vue-template-compiler');
const {readSource} = require('../tools/source-files.cjs');

const response = (status, fields = {}) => ({data: {status, ...fields}});
const tick = () => new Promise(resolve => setImmediate(resolve));
const offline = new Error('offline');

function mount(view, modules) {
    const file = view ? `views/${view}.vue` : 'factories/dcim~31ecd969.js';
    const source = readSource(path.join(__dirname, '../src', file));
    const script = view ? parseComponent(source).script.content : source;
    const factory = vm.runInNewContext(`(${script.replace('export default ', '')})`, {
        __adminRender0() {}, __adminStaticRenderFns0: [], window: {zjmf_cw_lang: {}},
        location: {href: '/admin?searchObj=filters'}, localStorage: {getItem: () => '25'},
    });
    const imports = id => {
        assert.ok(!['96cf', '1da1'].includes(id));
        return ({2877: {a: component => ({exports: component})}, ...modules})[id] ?? {};
    };
    imports.r = () => {};
    const exports = {};
    (view ? factory : factory['0:2370'])({}, exports, imports);
    const component = view ? exports.default : exports.a;
    const events = [];
    let validate;
    const form = {validate: callback => { validate = callback; }};
    const page = {
        $lang: {connection_succeed: 'connected', successfully_delete: 'deleted', cancel_operation: 'canceled'},
        $route: {query: {id: 7}}, $arrangeUrl: () => '{"search":"node"}',
        $urlUpdate: ({search}, href, query) => events.push(['url', search, href, query]),
        $refs: {addServerForm: form, addTrafficFormRef: form, editTrafficFormRef: form, editServerFormRef: form},
        $message: ({type, message}) => events.push([type, message]),
        $router: {push: route => events.push(['route', route])},
    };
    page.$message.error = message => events.push(['error', message]);
    Object.assign(page, component.data.call(page), component.methods);
    return {page, events, validate: valid => validate(valid), created: () => component.created.call(page)};
}

test('DCIM loads the list before dispatching status checks', async () => {
    const row = {id: 7};
    const calls = [];
    let finishList, finishStatus;
    const {page, events, created, validate} = mount('Dcim', {5446: {
        d: (...params) => {
            calls.push(params);
            return new Promise(resolve => { finishList = resolve; });
        },
        e: id => {
            calls.push(id);
            return new Promise(resolve => { finishStatus = resolve; });
        },
        a: form => { calls.push(form); return Promise.reject(offline); },
    }});
    let createdFinished = false;
    const loading = created().then(() => { createdFinished = true; });
    assert.deepEqual(calls, [[1, 25, 'id', 'desc', 'node']]);
    assert.deepEqual(events[0], ['url', 'node', '/admin?searchObj=filters', page.$route.query]);
    assert.equal(page.tableLoading, true);
    finishList(response(200, {data: {list: [row], sum: 1, orderby: 'name'}}));
    await tick();
    assert.deepEqual(calls, [[1, 25, 'id', 'desc', 'node'], 7]);
    assert.deepEqual([page.tableLoading, page.total, page.orderby, row.statusLoading], [false, 1, 'name', true]);
    assert.equal(createdFinished, true);
    await loading;
    finishStatus(response(200, {server_status: 1}));
    await tick();
    assert.deepEqual(row, {id: 7, statusLoading: false, api_status: 1, msg: 'connected'});

    assert.equal(page.handelConfirm(), undefined);
    assert.equal(await validate(false), false);
    await assert.rejects(validate(true), offline);
    assert.equal(calls[2], page.addServerFormData);
});

test('traffic dialogs preserve payloads, refresh timing and delete errors', async () => {
    const request = [];
    const products = [{id: 3}];
    const flowpacket = {id: 7, name: 'Extra', capacity: 10, price: 2, status: 1, stock: 0, allow_products: [0, 0, 3]};
    let result;
    const {page, events, validate} = mount('DcimTraffic', {a27e: {a: params => {
        request.push(structuredClone(params));
        return result();
    }}});
    result = () => response(200, {data: {list: [flowpacket], sum: 1, orderby: 'name'}});
    await page.getData();
    assert.deepEqual(request.shift(), {url: 'dcim/flowpacket', params: {page: 1, limit: 25, orderby: 'id', sort: 'desc', search: ''}});
    assert.deepEqual([page.tableData[0], page.total, page.orderby], [flowpacket, 1, 'name']);
    result = () => response(200, {data: {products}});
    await page.showDialog();
    result = () => response(200, {flowpacket, products});
    await page.showEditDialog(7);
    assert.deepEqual(request.splice(0), [{url: 'dcim/flowpacket_page'}, {url: 'dcim/flowpacket_page/7'}]);
    assert.deepEqual([page.addDialogVisible, page.options, page.editDialogVisible, page.editOptions], [true, products, true, products]);
    assert.equal(page.editTrafficFormData.allow_products, flowpacket.allow_products);
    assert.deepEqual(flowpacket.allow_products, [0, 3]);

    page.getData = () => { events.push(['refresh']); return new Promise(() => {}); };
    page.$message = ({type, message}) => events.push([type, message, page.addDialogVisible, page.editDialogVisible]);
    events.length = 0;
    result = () => response(200, {msg: 'saved'});
    assert.equal(page.addTraffic(), undefined);
    assert.equal(await validate(false), false);
    assert.deepEqual(request, []);
    await validate(true);
    assert.equal(page.editTraffic(), undefined);
    await validate(true);
    result = () => response(409, {msg: 'blocked'});
    assert.equal(await page.changeSataus(0, 7), false);
    page.$confirm = () => Promise.reject('cancel');
    assert.equal(page.deleteTraffic(7), undefined);
    await tick();
    page.$confirm = () => Promise.resolve();
    result = () => Promise.reject(offline);
    page.deleteTraffic(7);
    await tick();
    assert.deepEqual(request, [
        {url: 'dcim/flowpacket', method: 'post', data: structuredClone(page.addTrafficFormData)},
        {url: 'dcim/flowpacket', method: 'put', data: flowpacket},
        {url: 'dcim/flowpacket', method: 'put', data: {id: 7, status: 0}},
        {url: 'dcim/flowpacket', method: 'delete', data: {id: 7}},
    ]);
    assert.deepEqual(events, [
        ['success', 'saved', false, true], ['refresh'], ['success', 'saved', false, true], ['refresh'],
        ['error', 'blocked', false, false], ['info', 'canceled', false, false], ['info', 'canceled', false, false],
    ]);
});

test('DCIM detail keeps errors in the form and routes after successful save', async () => {
    const form = {reinstall_times: 0, buy_times: 3, area: [{id: 2, name: 'Area'}]};
    let status = 409;
    const {page, events, created, validate} = mount('DcimView', {5446: {
        f: id => { assert.equal(id, 7); return response(200, {data: form}); },
        c: payload => {
            assert.equal(payload, form);
            assert.equal(payload.buy_times, 0);
            assert.equal(payload.area.length, 3);
            assert.equal(payload.area[2], 'Area');
            return response(status, {msg: 'save'});
        },
    }});
    assert.equal(created(), undefined);
    await tick();
    assert.equal(page.editServerFormData, form);
    assert.equal(page.editServer(), undefined);
    assert.equal(await validate(false), false);
    assert.equal(await validate(true), false);
    assert.equal(page.btnLoading, true);
    status = 200;
    await validate(true);
    assert.equal(page.btnLoading, false);
    assert.deepEqual(events, [['error', 'save'], ['success', 'save'], ['route', '/dcim']]);
});

test('DCIM list mixin resets page and preserves loading on request rejection', async () => {
    const {page, events} = mount();
    page.search.page = 4;
    let finishList;
    page.listFunction = search => {
        assert.equal(search, page.search);
        assert.equal(search.page, 1);
        return new Promise(resolve => { finishList = resolve; });
    };
    await page.handleSizeChange();
    assert.equal(page.tableLoading, true);
    finishList(response(200, {data: {list: [7], sum: '2'}}));
    await tick();
    assert.deepEqual([page.tableLoading, page.tableData, page.total], [false, [7], 2]);
    page.listFunction = () => response(409, {msg: 'blocked'});
    await page.getData();
    assert.equal(page.tableLoading, false);
    assert.deepEqual(events, [['error', 'blocked']]);
    page.listFunction = () => Promise.reject(offline);
    await assert.rejects(page.getData(), offline);
    assert.equal(page.tableLoading, true);
});
