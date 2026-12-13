const assert = require('node:assert/strict');
const path = require('node:path');
const vm = require('node:vm');
const {test} = require('node:test');
const {parseComponent} = require('vue-template-compiler');
const {readSource} = require('../tools/source-files.cjs');

const response = (status, fields = {}) => ({data: {status, ...fields}});
const tick = () => new Promise(resolve => setImmediate(resolve));
const offline = new Error('offline');

function mount(view, modules, globals = {}) {
    const source = readSource(path.join(__dirname, '../src/views', `${view}.vue`));
    const script = parseComponent(source).script.content.replace('export default ', '');
    const factory = vm.runInNewContext(`(${script})`, {
        __adminRender0() {}, __adminStaticRenderFns0: [], window: {zjmf_cw_lang: {}},
        sessionStorage: {getItem: () => null}, ...globals,
    });
    const imports = id => ({2877: {a: component => ({exports: component})}, ...modules}[id] ?? {});
    imports.r = () => {};
    const exports = {};
    factory({}, exports, imports);

    const events = [];
    let validate;
    const form = {
        validate: callback => { validate = callback; },
        resetFields: () => { events.push(['reset']); },
    };
    const message = ({type, message}) => { events.push([type, message]); };
    for (const type of ['success', 'warning', 'error']) {
        message[type] = text => { events.push([type, text]); };
    }
    const page = {
        $lang: {please_drag_correct_group: 'invalid drag', successfully_added: 'added'},
        $route: {query: {}}, $message: message,
        $refs: {addProductRef: form, copyProductFormRef: form, elForm: form},
        $router: {push: route => { events.push(['route', structuredClone(route)]); }},
    };
    Object.assign(page, exports.default.data.call(page), exports.default.methods);
    if (view === 'ProductServer') {
        page.getData = (...args) => {
            events.push(['refresh', ...args]);
            return new Promise(() => {});
        };
    }
    return {page, events, validate: valid => validate.call({}, valid)};
}

test('drag sorting keeps its predecessor payloads and detaches requests and refreshes', async () => {
    let drag, timer, finishSort;
    const requests = [];
    const {page, events} = mount('ProductServer', {
        aa47: {a: {create: (body, options) => { assert.equal(body, 'tbody'); drag = options; }}},
        f421: {
            D: payload => { requests.push({...payload}); return response(200, {msg: 'first group'}); },
            E: payload => { requests.push({...payload}); return response(409, {msg: 'blocked'}); },
            F: payload => {
                requests.push({...payload});
                return new Promise(resolve => { finishSort = resolve; });
            },
        },
    }, {
        document: {querySelector: selector => selector.split(' ')[1]},
        setTimeout: (callback, delay) => { assert.equal(delay, 500); timer = callback; },
    });
    function firstGroup(id, groupId, productId) {
        const products = [{id: productId, gid: groupId}];
        const groups = [{id: groupId, gid: id, products, children: products}];
        return {id, groups, children: groups};
    }
    page.tableData = [firstGroup(10, 11, 12), firstGroup(20, 21, 22)];
    page.batchSelectedIds = [12];
    assert.equal(page.rowDrag(), undefined);
    timer();
    drag.onStart();
    assert.equal(page.batchSelectedIds.length, 0);
    page.batchSaving = true;
    Object.defineProperty(page, 'batchBusy', {get: () => page.batchSaving});
    assert.equal(drag.onMove(), false);
    assert.equal(await drag.onEnd({oldIndex: 1, newIndex: 1}), false);
    assert.equal(await drag.onEnd({oldIndex: 0, newIndex: 2}), false);
    assert.equal(await drag.onEnd({oldIndex: 2, newIndex: 3}), false);
    assert.deepEqual(events.splice(0), [['refresh'], ['warning', 'invalid drag'], ['refresh']]);

    assert.equal(await drag.onEnd({oldIndex: 3, newIndex: 0}), undefined);
    assert.equal(await drag.onEnd({oldIndex: 1, newIndex: 5}), undefined);
    assert.equal(await drag.onEnd({oldIndex: 5, newIndex: 2}), undefined);
    assert.deepEqual(requests, [
        {gid: 20, pre_gid: 0}, {pid: 11, gid: 10, pre_pid: 21, current_gid: 20},
        {pid: 22, gid: 21, pre_pid: 0, current_gid: 11},
    ]);
    assert.deepEqual(events, [['success', 'first group'], ['refresh'], ['error', 'blocked']]);
    finishSort(response(200, {msg: 'sorted'}));
    await tick();
    assert.deepEqual(events.slice(-2), [['success', 'sorted'], ['refresh', 21]]);
});

test('product dialogs preserve validation, routing and delete confirmation', async () => {
    const requests = [];
    const {page, events, validate} = mount('ProductServer', {f421: {
        s: payload => { requests.push({...payload}); return response(200, {data: {type: {}, ptype: ['new']}}); },
        c: form => { requests.push(form); return response(200, {id: 8}); },
        h: form => { requests.push(form); return Promise.reject(offline); },
        m: id => {
            requests.push(id);
            return id === 9 ? response(200, {msg: 'deleted'}) : Promise.reject(offline);
        },
    }, '6a8e': {f: () => response(400, {msg: 'copy unavailable'})}});
    const options = page.pTypeOptions;
    assert.equal(await page.showAddProduct({id: 5}), undefined);
    assert.equal(page.formData.gid, 5);
    assert.equal(page.pTypeOptions, options);
    assert.equal(page.submitForm(), undefined);
    assert.equal(await validate(false), false);
    assert.deepEqual(requests, [{type: 1}]);
    const saving = validate(true);
    assert.equal(page.btnLoading, true);
    assert.equal(requests[1], page.formData);
    assert.equal(await saving, undefined);
    assert.equal(page.btnLoading, false);
    assert.equal(page.addProductDialog, false);
    assert.deepEqual(events.splice(0), [['success', 'added'], ['reset'], ['route', {path: '/edit-product', query: {id: 8}}]]);

    await page.showCopyProduct();
    assert.equal(page.copyProductDialog, true);
    assert.equal(page.copyProduct(), undefined);
    await assert.rejects(validate(true), error => error === offline);
    assert.equal(requests[2], page.copyProductFormData);
    assert.equal(page.btnLoading, true);
    assert.deepEqual(events.splice(0), [['error', 'copy unavailable']]);

    let confirm;
    page.$confirm = () => new Promise(resolve => { confirm = resolve; });
    assert.equal(page.deleteProduct(9), undefined);
    assert.equal(requests.length, 3);
    confirm();
    page.$confirm = () => Promise.reject('cancel');
    page.deleteProduct(10);
    page.$confirm = () => Promise.resolve();
    page.deleteProduct(11);
    await tick();
    assert.deepEqual(requests.slice(3), [9, 11]);
    assert.deepEqual(events, [['success', 'deleted'], ['refresh']]);
});

test('alias, stock and OS actions preserve payloads and loading on failure', async () => {
    const requests = [];
    const finishSync = new Map();
    const products = [{pid: 1}, {pid: 2}];
    const {page, events} = mount('ProductServer', {
        '6a8e': {a: payload => { requests.push({...payload}); return response(200, {data: true}); }},
        f421: {
            r: payload => { requests.push({...payload}); return Promise.reject(offline); },
            f: () => response(200, {products}),
            g: pid => new Promise(resolve => { finishSync.set(pid, resolve); }),
        },
    });
    assert.equal(await page.bmVerify(), undefined);
    assert.deepEqual(requests, []);
    Object.assign(page.addGroupForm, {id: 4, alias: 'group'});
    page.createType = 1;
    await page.bmVerify();
    page.createType = '2';
    await page.bmVerify();
    assert.equal(page.isUsed, true);
    assert.equal(page.bmVerifyLoding, false);

    const stock = {id: 7, newQty: 0, editStock: true};
    await assert.rejects(page.editStockHandleClick(stock), error => error === offline);
    assert.deepEqual(stock, {id: 7, newQty: 0, editStock: true, loading: true});
    assert.deepEqual(requests, [{alias: 'group', id: 4}, {alias: 'group'}, {id: 7, qty: 0}]);
    assert.deepEqual(events, []);

    const listing = page.getOsList();
    assert.equal(page.asyncOsTableLoading, true);
    await listing;
    assert.equal(page.asyncOsTableLoading, false);
    assert.equal(page.asyncOsTableData, products);
    assert.deepEqual(products[0], {pid: 1, loading: false, status: 200, msg: ''});
    page.handleSelectionChange(products);
    assert.equal(page.asyncOsPost(), undefined);
    assert.deepEqual([...finishSync.keys()], [1, 2]);
    assert.equal(page.btnLoading, true);
    finishSync.get(2)(response(400, {msg: 'failed'}));
    await tick();
    assert.equal(page.btnLoading, false);
    assert.deepEqual(products[1], {pid: 2, loading: false, status: 400, msg: 'failed'});
    assert.equal(products[0].loading, true);
    finishSync.get(1)(response(200, {msg: 'done'}));
    await tick();
    assert.deepEqual(products[0], {pid: 1, loading: false, status: 200, msg: 'done'});
});

test('supplier fetch and submit preserve request dispatch, routing and rejection', async () => {
    const requests = [];
    const supplier = {id: '8', name: 'supplier', hostname: '', username: '', password: '', des: '', type: 'zjmf_api', contact_way: ''};
    const {page, events, validate} = mount('AddSupplier', {e52a: {
        c: id => { requests.push(id); return Promise.resolve(response(200, {data: supplier})); },
        a: form => { requests.push(['create', form]); return response(200, {msg: 'created', data: {id: '7'}}); },
        f: form => {
            requests.push(['edit', form]);
            if (form.type === 'manual') return Promise.reject(offline);
            return response(200, {msg: 'edited'});
        },
    }});
    assert.equal(page.submit(), undefined);
    assert.equal(await validate(false), false);
    assert.deepEqual(requests, []);
    assert.equal(await validate(true), undefined);
    assert.equal(requests[0][1], page.formData);

    page.$route.query.id = '8';
    assert.equal(page.getData(), undefined);
    assert.equal(requests[1], '8');
    assert.equal(page.formData.id, 0);
    await tick();
    assert.deepEqual({...page.formData}, supplier);
    page.submit();
    assert.equal(await validate(true), undefined);
    assert.deepEqual(events, [
        ['success', 'created'], ['route', {name: 'ZjmfApi', params: {refreshId: 7}}],
        ['success', 'edited'], ['route', {name: 'ZjmfApi', params: {refreshId: '8'}}],
    ]);
    assert.equal(page.btnLoading, false);

    page.formData.type = 'manual';
    await assert.rejects(validate(true), error => error === offline);
    assert.equal(page.btnLoading, true);
    assert.deepEqual(requests.filter(Array.isArray).map(([action]) => action), ['create', 'edit', 'edit']);
});
