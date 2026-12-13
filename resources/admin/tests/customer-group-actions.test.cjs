const assert = require('node:assert/strict');
const path = require('node:path');
const {test} = require('node:test');
const vm = require('node:vm');
const {parseComponent} = require('vue-template-compiler');
const {readSource} = require('../tools/source-files.cjs');

const response = (status, fields = {}) => ({data: {status, ...fields}});
const tick = () => new Promise(resolve => setImmediate(resolve));

function mount(request, globals = {}) {
    const source = readSource(path.join(__dirname, '../src/views/CustomerGroup.vue'));
    const script = parseComponent(source).script.content.replace('export default ', '');
    const factory = vm.runInNewContext(`(${script})`, {
        __adminRender0() {}, __adminStaticRenderFns0: [], window: {zjmf_cw_lang: {}},
        localStorage: {getItem: () => null}, ...globals,
    });
    const modules = {
        a27e: {a: request}, '2877': {a: component => ({exports: component})},
        b0c0: {}, a9e3: {}, ac1f: {}, '841c': {}, e22a: {},
    };
    const imports = id => {
        assert.ok(Object.hasOwn(modules, id), `Unexpected module ${id}`);
        return modules[id];
    };
    imports.r = () => {};
    const exports = {};
    factory({}, exports, imports);

    const events = [];
    let validate;
    const form = {validate: callback => { validate = callback; }, resetFields: () => events.push('reset')};
    const page = {
        $refs: {elForm: form, addCustomerArray: form},
        $lang: {something_error: 'page error', add_group_success: 'added', modify_group_success: 'edited', group_has_been_deleted: 'product deleted'},
        $message: Object.assign(({message}) => events.push(['success', message]), {
            success: message => events.push(['success', message]), error: message => events.push(['error', message]),
        }),
    };
    const component = exports.default;
    Object.assign(page, component.data.call(page), component.methods);
    return {page, events, component, validate: valid => validate(valid)};
}

function stubRefreshes(page, events) {
    for (const name of ['getData', 'getProduct', 'getDiscount']) {
        page[name] = () => {
            events.push(name);
            return new Promise(() => {});
        };
    }
}

test('customer group validation dispatches create or edit and preserves loading and refresh timing', async () => {
    let finish;
    const requests = [];
    const {page, events, validate} = mount(request => {
        requests.push(request);
        return new Promise(resolve => { finish = resolve; });
    });
    stubRefreshes(page, events);
    page.addDialogVisible = true;
    Object.assign(page.addCustomerArray, {name: 'VIP', color: '#fff', discounts: 10, immunity: true});
    assert.equal(await page.groupAdd('addCustomerArray'), undefined);
    assert.equal(validate(false), false);
    assert.equal(requests.length, 0);
    assert.equal(validate(true), undefined);
    assert.equal(page.btnLoading, true);
    assert.deepEqual({...requests[0].data}, {
        group_id: undefined, group_name: 'VIP', group_colour: '#fff', discount_percent: 10,
        susptermexempt: 1, separateinvoices: 0,
    });
    assert.deepEqual([requests[0].method, requests[0].url], ['post', 'client_group']);
    assert.deepEqual(events, ['getDiscount']);
    finish(response(201));
    await tick();
    assert.deepEqual(events, ['getDiscount', ['success', 'added'], 'getData', 'getProduct', 'getDiscount', 'reset']);
    assert.equal(page.addDialogVisible, false);
    assert.equal(page.btnLoading, false);

    page.addDialogVisible = true;
    page.addCustomerArray.id = 4;
    await page.groupAdd('addCustomerArray');
    validate(true);
    assert.deepEqual([requests[1].method, requests[1].url, requests[1].data.group_id], ['put', 'client_group/4', 4]);
    finish(response(200));
    await tick();
    assert.equal(page.addDialogVisible, true);
    assert.equal(page.btnLoading, false);
    assert.equal(events.at(-1), 'getDiscount');
    const saving = page.eidGroup(requests[1].data, 'addCustomerArray');
    finish(response(203));
    await saving;
    assert.deepEqual(events.slice(-5), [['success', 'edited'], 'getData', 'getProduct', 'getDiscount', 'reset']);
});

test('product group save refreshes after business errors and closes only after success', async () => {
    const offline = new Error('offline');
    const requests = [];
    const {page, events, validate} = mount(request => {
        requests.push(request);
        if (requests.length === 3) return Promise.reject(offline);
        return response(requests.length === 1 ? 400 : 200, {msg: 'saved'});
    });
    stubRefreshes(page, events);
    page.isAdd = page.addProVis = true;
    page.formData = {group_name: 'Servers', pids: [5]};
    assert.equal(page.handelConfirm(), undefined);
    assert.equal(await validate(false), false);
    assert.deepEqual(events, ['getDiscount']);
    await validate(true);
    assert.equal(requests[0].url, 'product/add_productgroup');
    assert.equal(page.addProVis, true);
    assert.deepEqual(events.slice(1), [['error', 'saved'], 'getData', 'getProduct', 'getDiscount']);

    page.isAdd = false;
    page.isEdit = true;
    page.row = {id: 9};
    page.handelConfirm();
    await validate(true);
    assert.equal(requests[1].url, 'product/edit_productgroup');
    assert.deepEqual({...requests[1].data}, {id: 9, group_name: 'Servers', pids: [5]});
    assert.deepEqual(events.slice(-6), ['getDiscount', ['success', 'saved'], 'getData', 'getProduct', 'getDiscount', 'reset']);
    assert.equal(page.addProVis, false);
    assert.equal(page.row.id, undefined);

    page.isAdd = true;
    page.handelConfirm();
    const eventsBeforeRejection = events.slice();
    await assert.rejects(validate(true), error => error === offline);
    assert.deepEqual(events, eventsBeforeRejection);
});

test('deletion keeps confirmation timing and the two refresh orders', async () => {
    let finishProductDeletion;
    const requests = [];
    const {page, events} = mount(({url}) => {
        requests.push(url);
        if (url === 'client_group/3') return Promise.reject(new Error('offline'));
        if (url === 'product/del_productgroup') return new Promise(resolve => { finishProductDeletion = resolve; });
        return Promise.resolve(response(200, {msg: 'customer deleted'}));
    });
    stubRefreshes(page, events);
    let confirm;
    page.$confirm = () => new Promise(resolve => { confirm = resolve; });
    const customer = {id: 1};
    assert.equal(page.deletePrompt(customer), undefined);
    customer.id = 2;
    assert.deepEqual(requests, []);
    confirm();
    await tick();
    assert.deepEqual(requests, ['client_group/1']);
    assert.deepEqual(events, ['getData', 'getProduct', 'getDiscount', ['success', 'customer deleted']]);

    page.$confirm = () => Promise.reject('cancel');
    assert.equal(await page.delPro({id: 8}), undefined);
    await tick();
    assert.equal(requests.length, 1);
    page.$confirm = () => Promise.resolve();
    page.deletePrompt({id: 3});
    await page.delPro({id: 9});
    assert.deepEqual(requests.slice(1), ['client_group/3', 'product/del_productgroup']);
    assert.equal(events.length, 4);
    finishProductDeletion(response(200));
    await tick();
    assert.deepEqual(events.slice(4), [['success', 'product deleted'], 'getData', 'getProduct', 'getDiscount']);
});

test('discount updates clamp percentages and lists retain their error and debounce behavior', async () => {
    const requests = [];
    const timers = new Map();
    let timerId = 0;
    const {page, events, component} = mount(request => {
        requests.push(request);
        if (request.params?.group_name) return response(200, {total: 1, list: ['match']});
        return response(400, {msg: 'blocked'});
    }, {
        setTimeout(callback, delay) {
            assert.equal(delay, 200);
            timers.set(++timerId, callback);
            return timerId;
        },
        clearTimeout: id => timers.delete(id),
    });
    stubRefreshes(page, events);
    const discount = {id: 1, type: 1, bates: 120, user: 4};
    await page.changeTypr(discount, {products: [6]});
    assert.equal(discount.bates, 100);
    assert.deepEqual({...requests[0].data}, {id: 1, type: 1, bates: 100, products: [6], user: 4});
    await page.changeTypr({...discount, bates: null}, {products: [6]});
    assert.equal(requests[1].data.bates, 1);
    assert.deepEqual(events, [['error', 'blocked'], 'getDiscount', ['error', 'blocked'], 'getDiscount']);

    await component.methods.getData.call(page);
    await component.methods.getProduct.call(page);
    assert.equal(page.tableLoading, false);
    assert.equal(page.tableLoading02, true);
    await page.handleSizeChange(25);
    await page.currentChange(3);
    assert.deepEqual(events.slice(-2), [['error', 'blocked'], ['error', 'page error']]);
    const watchSearch = component.watch['search.input'].handler;
    watchSearch.call(page);
    watchSearch.call(page);
    assert.deepEqual([...timers.keys()], [2]);
    assert.equal(page.currentPage, 3);
    page.search.input = 'latest';
    await timers.get(2)();
    assert.deepEqual({...requests.at(-1).params}, {page: 1, limit: 25, group_name: 'latest', order: undefined, sort: 'desc'});
    assert.deepEqual(page.tableData, ['match']);
    assert.equal(page.total, 1);
});
