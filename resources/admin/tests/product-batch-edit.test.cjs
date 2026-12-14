const assert = require('node:assert/strict');
const {readSource} = require('../tools/source-files.cjs');
const path = require('node:path');
const vm = require('node:vm');
const {test} = require('node:test');
const {parseComponent, compile, compileToFunctions} = require('vue-template-compiler');
const Vue = require('vue');
const asyncToGenerator = require('@babel/runtime/helpers/asyncToGenerator');
const regeneratorRuntime = require('regenerator-runtime');

const descriptor = parseComponent(readSource(path.join(__dirname, '../src/views/ProductServer.vue')));
const plain = object => JSON.parse(JSON.stringify(object));
const success = data => ({data: {status: 200, data}});
const tree = () => [{id: 1, name: 'First', groups: [
    {id: 2, name: 'Group', products: [{id: 1, name: 'One'}, {id: '2', name: 'Two'}]},
    {id: 3, name: 'Other', products: [{id: 4, name: 'Four'}]},
    {id: 4, name: 'Empty', products: []},
]}];
const keys = ['allow_qty', 'hidden', 'is_truename', 'is_bind_phone', 'clientscount', 'clientscount_rule', 'cancel_control', 'catalog_publication'];

function fixture(request = async () => success({updated_count: 1}), list = async () => success(tree())) {
    const requests = [], messages = [], timers = [], sorters = [];
    let guid = 0;
    const factory = vm.runInNewContext('(' + descriptor.script.content.replace('export default ', '') + ')', {
        AbortController, __adminRender0() {}, __adminStaticRenderFns0: [], regeneratorRuntime,
        window: {zjmf_cw_lang: {}}, location: {href: 'http://fixture.test/admin/#/product-server'},
        sessionStorage: {getItem: () => 'http://fixture.test'},
        document: {querySelector: selector => ({selector})},
        setTimeout: callback => {timers.push(callback); return timers.length;}, clearTimeout() {},
    });
    const modules = {
        '1da1': {a: asyncToGenerator}, '2877': {a: component => ({exports: component})},
        '2118': {a: () => 'guid-' + (++guid)}, 'f421': {x: list},
        aa47: {a: {create: (target, options) => sorters.push({target, options})}},
        a27e: {a: input => {requests.push(plain(input)); return request(input);}},
    };
    const requireModule = id => modules[id] || {};
    requireModule.r = () => {};
    const exports = {};
    factory({}, exports, requireModule);
    const component = exports.default;
    const page = {$lang: {}, $route: {query: {}}, $urlUpdate() {},
        $message: {success: message => messages.push(message)}};
    Object.assign(page, component.data.call(page));
    for (const [name, method] of Object.entries(component.methods)) page[name] = method.bind(page);
    for (const [name, getter] of Object.entries(component.computed)) Object.defineProperty(page, name, {get: () => getter.call(page)});
    page.tableData = tree();
    return {component, page, requests, messages, timers, sorters};
}

function findNode(nodes, matches) {
    for (const node of nodes) {
        if (matches(node)) return node;
        const child = findNode(node.children || [], matches);
        if (child) return child;
    }
}

function open(page) {
    page.batchSelectAll();
    page.openBatchEdit();
}

test('the rendered selection column precedes dragging and group checkboxes display partial selection', () => {
    assert.deepEqual(compile(descriptor.template.content).errors, []);
    const {page, component} = fixture();
    const rendered = compileToFunctions(descriptor.template.content);
    const vue = new Vue({...rendered, data: () => plain(component.data.call(page)), methods: component.methods, computed: component.computed});
    vue.$lang = {};
    vue.tableData = tree();
    vue.batchSelectedIds = [1];
    const table = findNode([vue._render()], node => node.tag === 'el-table' && node.data?.ref === 'singleTable');
    const columns = table.children.filter(node => node.tag === 'el-table-column');
    assert.equal(columns[0].data.attrs['class-name'], 'product-batch-selection');
    assert.equal(columns[1].data.attrs.type, 'index');
    const checkbox = findNode(columns[0].data.scopedSlots.default({row: vue.tableData[0].groups[0]}), node => node.tag === 'el-checkbox');
    assert.equal(checkbox.data.attrs.value, false);
    assert.equal(checkbox.data.attrs.indeterminate, true);
    const wrapper = columns[0].data.scopedSlots.default({row: vue.tableData[0].groups[0]})[0];
    let clickStops = 0;
    wrapper.data.on.click({stopPropagation: () => clickStops++});
    wrapper.data.on.mousedown({stopPropagation: () => clickStops++});
    assert.equal(clickStops, 2);
    assert.equal(typeof columns[0].data.scopedSlots.header, 'function', 'Element UI must reevaluate the scoped header instead of caching its initial loading vnode');
    const header = () => findNode(columns[0].data.scopedSlots.header({}), node => node.tag === 'el-checkbox');
    assert.equal(header().data.attrs.indeterminate, true);
    assert.equal(header().data.attrs.disabled, false);
    vue.tableLoading = true;
    assert.equal(header().data.attrs.disabled, true);
    vue.tableLoading = false;
    vue.batchToggleAll(true);
    assert.equal(header().data.attrs.disabled, false);
    assert.equal(header().data.attrs.value, true);
    assert.equal(header().data.attrs.indeterminate, false);
    vue.batchToggleAll(false);
    assert.equal(header().data.attrs.value, false);
    vue.batchToggleAll(true);
    vue.openBatchEdit();
    vue.batchValues.clientscount = 7;
    const countInput = () => findNode([vue._render()], node => node.tag === 'el-input-number' && node.data?.staticClass === 'product-batch-value');
    assert.equal(countInput().data.attrs.disabled, true);
    const disabledKey = countInput().key;
    vue.batchEnabled.clientscount = true;
    assert.equal(countInput().data.attrs.disabled, false);
    assert.notEqual(countInput().key, disabledKey, 'Element UI 2.13 InputNumber must remount to refresh its mounted-only aria-disabled state');
    assert.equal(countInput().data.model.value, 7);
    const enabledKey = countInput().key;
    vue.batchSaving = true;
    assert.equal(countInput().key, disabledKey);
    vue.batchSaving = false;
    assert.equal(countInput().key, enabledKey);
    assert.equal(countInput().data.model.value, 7);
    vue.$destroy();
});

test('select all, inverse and nested group selection use unique product IDs including collapsed descendants', () => {
    const {page} = fixture();
    assert.deepEqual(plain(page.batchProductIds), [1, 2, 4]);
    page.expandRows = [];
    page.batchToggleRow(page.tableData[0].groups[0], true);
    assert.deepEqual(plain(page.batchSelectedIds), [1, 2]);
    assert.equal(page.batchRowState(page.tableData[0]).indeterminate, true);
    page.batchInvert();
    assert.deepEqual(plain(page.batchSelectedIds), [4]);
    page.batchToggleAll(true);
    assert.equal(page.batchAllSelected, true);
    assert.equal(page.batchPartSelected, false);
    page.batchToggleRow(page.tableData[0].groups[0], false);
    assert.deepEqual(plain(page.batchSelectedIds), [4]);
    assert.equal(page.batchRowState(page.tableData[0].groups[2]).empty, true);
    page.clearBatchSelection();
    assert.deepEqual(plain(page.batchSelectedIds), []);
    page.batchToggleRow(page.tableData[0], true);
    assert.deepEqual(plain(page.batchSelectedIds), [1, 2, 4]);
});

test('dialog starts with all fields unchanged and validates selected numeric inputs', async () => {
    const {page, requests} = fixture();
    page.openBatchEdit();
    assert.equal(page.batchDialogVisible, false);
    open(page);
    assert.deepEqual(plain(page.batchFields.map(field => field.key)), keys);
    assert.equal(page.batchCanSubmit, false);
    assert.ok(Object.values(page.batchEnabled).every(enabled => enabled === false));
    await page.submitBatchEdit();
    assert.deepEqual(requests, []);
    page.batchEnabled.clientscount = true;
    for (const invalid of [undefined, null, '', -1, 1.1, NaN, 2147483648]) {
        page.batchValues.clientscount = invalid;
        assert.equal(page.batchCanSubmit, false);
    }
    page.batchValues.clientscount = 0;
    assert.equal(page.batchCanSubmit, true);
    page.batchDialogVisible = false;
    page.openBatchEdit();
    assert.equal(page.batchEnabled.clientscount, false);
});

test('public introduction is opt-in per batch, submits both directions and explains group inheritance', async () => {
    const {page, requests} = fixture();
    open(page);
    assert.equal(page.batchEnabled.catalog_publication, false);
    assert.equal(page.batchValues.catalog_publication, 1);
    assert.equal(page.batchCanSubmit, false);
    assert.match(descriptor.template.content, /同组其他“跟随分组”的商品也会公开/);
    assert.match(descriptor.template.content, /关闭仅影响所选商品/);
    const field = page.batchFields.find(field => field.key === 'catalog_publication');
    assert.deepEqual(plain(field.options.map(option => option.value)), [1, 0]);
    for (const value of [1, 0]) {
        open(page);
        page.batchEnabled.catalog_publication = true;
        page.batchValues.catalog_publication = value;
        assert.equal(page.batchCanSubmit, true);
        await page.submitBatchEdit();
        assert.deepEqual(requests.at(-1).data, {ids: [1, 2, 4], changes: {catalog_publication: value}});
    }
    open(page);
    assert.equal(page.batchEnabled.catalog_publication, false);
    assert.equal(page.batchValues.catalog_publication, 1);
    page.batchEnabled.catalog_publication = true;
    for (const value of [null, undefined, '', 'on', 'inherit', 2, -1]) {
        page.batchValues.catalog_publication = value;
        assert.equal(page.batchCanSubmit, false);
    }
});

test('batch submission sends only enabled values including zero and refreshes after success', async () => {
    const {page, requests, messages} = fixture(async () => success({selected_count: 3, updated_count: 2}));
    open(page);
    page.batchEnabled.hidden = page.batchEnabled.is_bind_phone = page.batchEnabled.clientscount = true;
    page.batchValues.allow_qty = 1;
    page.batchValues.hidden = page.batchValues.is_bind_phone = page.batchValues.clientscount = 0;
    await page.submitBatchEdit();
    assert.deepEqual(requests, [{url: 'batch_edit_product', method: 'post',
        data: {ids: [1, 2, 4], changes: {hidden: 0, is_bind_phone: 0, clientscount: 0}}, localStatuses: [401, 406]}]);
    assert.deepEqual(messages, ['已修改 2 个商品']);
    assert.equal(page.batchDialogVisible, false);
    assert.equal(page.batchSaving, false);
    assert.deepEqual(plain(page.batchSelectedIds), []);
    assert.equal(page.tableData[0].groups[0].products[0].guid.startsWith('guid-'), true);
});

test('business failure keeps selected IDs, values and actionable per-product errors for retry', async () => {
    const invalid = [{id: 4, name: 'Four', reason: '上游控制该字段'}];
    const {page, requests} = fixture(async () => ({data: {status: 400, msg: '本次未保存', data: {invalid_products: invalid}}}));
    open(page);
    page.batchEnabled.cancel_control = true;
    page.batchValues.cancel_control = 0;
    await page.submitBatchEdit();
    assert.equal(page.batchDialogVisible, true);
    assert.equal(page.batchSaving, false);
    assert.equal(page.batchEnabled.cancel_control, true);
    assert.equal(page.batchValues.cancel_control, 0);
    assert.equal(page.batchErrorMessage, '本次未保存');
    assert.deepEqual(plain(page.batchErrors), invalid);
    assert.deepEqual(plain(page.batchSelectedIds), [1, 2, 4]);
    await page.submitBatchEdit();
    assert.equal(requests.length, 2);
});

test('network and validation failures preserve inputs and release the submitting state', async () => {
    for (const response of [new Error('network'), {response: {data: {msg: '请求参数不正确'}}}]) {
        const {page} = fixture(async () => {throw response;});
        open(page);
        page.batchEnabled.is_truename = true;
        page.batchValues.is_truename = 1;
        await page.submitBatchEdit();
        assert.equal(page.batchDialogVisible, true);
        assert.equal(page.batchSaving, false);
        assert.equal(page.batchValues.is_truename, 1);
        assert.deepEqual(plain(page.batchSelectedIds), [1, 2, 4]);
        assert.equal(page.batchErrorMessage, response.response ? '请求参数不正确' : '请求失败，请稍后重试');
    }
});

test('submission blocks duplicate saves, selection changes, list refreshes and dialog dismissal', async () => {
    const pending = Promise.withResolvers();
    let lists = 0;
    const {page, requests} = fixture(() => pending.promise, async () => {lists++; return success(tree());});
    open(page);
    page.batchEnabled.hidden = true;
    const saving = page.submitBatchEdit();
    assert.equal(page.batchSaving, true);
    assert.equal(page.batchCanSubmit, false);
    await page.submitBatchEdit();
    page.clearBatchSelection();
    page.batchInvert();
    page.batchToggleRow(page.tableData[0], false);
    await page.getData();
    let closed = false;
    page.batchBeforeClose(() => {closed = true;});
    assert.equal(closed, false);
    assert.equal(requests.length, 1);
    assert.equal(lists, 0);
    assert.deepEqual(plain(page.batchSelectedIds), [1, 2, 4]);
    pending.resolve({data: {status: 406, msg: '参数错误'}});
    await saving;
    page.batchBeforeClose(() => {closed = true;});
    assert.equal(closed, true);
    assert.equal(page.batchErrorMessage, '参数错误');
});

test('refresh and keyword changes immediately clear selection and ignore stale list responses', async () => {
    const oldList = Promise.withResolvers(), newList = Promise.withResolvers();
    let calls = 0;
    const {page, component, timers} = fixture(undefined, () => (++calls === 1 ? oldList : newList).promise);
    open(page);
    const first = page.getData();
    assert.deepEqual(plain(page.batchSelectedIds), []);
    assert.equal(page.batchDialogVisible, false);
    const second = page.getData();
    newList.resolve(success([{id: 7, name: 'Latest', groups: [{id: 8, products: [{id: 9}]}]}]));
    await second;
    page.batchSelectAll();
    oldList.resolve(success(tree()));
    await first;
    assert.equal(page.tableData[0].name, 'Latest');
    assert.deepEqual(plain(page.batchSelectedIds), [9]);
    component.watch['search.keywords'].handler.call(page);
    assert.deepEqual(plain(page.batchSelectedIds), []);
    assert.equal(timers.length, 1);
});

test('typing a keyword immediately prevents selecting or opening the previous result during debounce', () => {
    const {page, component} = fixture();
    page.batchSelectAll();
    assert.equal(page.batchBusy, false);
    page.search.keywords = 'new query';
    component.watch['search.keywords'].handler.call(page);
    assert.equal(page.batchBusy, true);
    page.batchSelectAll();
    page.batchInvert();
    page.batchToggleRow(page.tableData[0], true);
    page.openBatchEdit();
    assert.deepEqual(plain(page.batchSelectedIds), []);
    assert.equal(page.batchDialogVisible, false);
});

test('keyword debounce immediately blocks the old result and invalidates its pending response', async () => {
    const oldList = Promise.withResolvers(), searchedList = Promise.withResolvers();
    let calls = 0;
    const {page, component, timers} = fixture(undefined, () => (++calls === 1 ? oldList : searchedList).promise);
    const pendingOld = page.getData();
    const originalTable = page.tableData;
    page.search.keywords = 'new query';
    component.watch['search.keywords'].handler.call(page);
    assert.equal(page.batchBusy, true);
    oldList.resolve(success([{id: 7, name: 'Obsolete response', groups: [{id: 8, products: [{id: 9}]}]}]));
    await pendingOld;
    assert.equal(page.tableData, originalTable, 'an old request cannot become current during the debounce');
    assert.equal(page.tableLoading, true);
    page.batchSelectAll();
    page.batchInvert();
    page.batchToggleRow(page.tableData[0], true);
    page.openBatchEdit();
    assert.deepEqual(plain(page.batchSelectedIds), []);
    assert.equal(page.batchDialogVisible, false);
    timers[0]();
    searchedList.resolve(success([{id: 10, name: 'Search result', groups: [{id: 11, products: [{id: 12}]}]}]));
    await new Promise(resolve => setImmediate(resolve));
    assert.equal(page.tableLoading, false);
    page.batchSelectAll();
    assert.deepEqual(plain(page.batchSelectedIds), [12]);
});

test('dragging keeps its original handle and clears bulk selection without using checkbox targets', () => {
    const {page, timers, sorters} = fixture();
    page.batchSelectAll();
    page.rowDrag();
    timers[0]();
    assert.equal(sorters[0].options.handle, '.el-icon-rank');
    sorters[0].options.onStart();
    assert.deepEqual(plain(page.batchSelectedIds), []);
    page.batchSaving = true;
    assert.equal(sorters[0].options.onMove(), false);
});
