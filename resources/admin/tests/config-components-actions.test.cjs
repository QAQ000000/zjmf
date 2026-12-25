'use strict';

const assert = require('node:assert/strict');
const path = require('node:path');
const {test} = require('node:test');
const vm = require('node:vm');
const {parseComponent} = require('vue-template-compiler');
const {readSource} = require('../tools/source-files.cjs');

const commodity = 'ConfigureEdit~commodityList~31ecd969/d1c8';
const taskQueue = 'ConfigureEdit~taskQueue~31ecd969/1789';
const products = ['ConfigureEdit~f71cff67/81e2', 'productList~31ecd969/81e2'];
const href = 'http://fixture.test';
const offline = new Error('offline');
const response = (status, fields = {}) => ({data: {status, ...fields}});
const assignKey = (object, key, value) => { object[key] = value; return object; };

function mount(component, modules, query = {}) {
    const source = readSource(path.join(__dirname, '../src/components', component + '.vue'));
    const script = parseComponent(source).script.content.replace('export default ', '');
    assert.doesNotMatch(script, /regeneratorRuntime/);
    const storage = {getItem: () => null};
    const factory = vm.runInNewContext('(' + script + ')', {
        __adminRender0() {}, __adminStaticRenderFns0: [],
        __adminRender1() {}, __adminStaticRenderFns1: [],
        localStorage: storage, sessionStorage: storage, location: {href},
    });
    const imports = [];
    const exports = {};
    factory({}, exports, id => {
        assert.ok(id !== '96cf' && id !== '1da1', `unexpected runtime import ${id}`);
        imports.push(id);
        if (id === 'renewal-task-queue') {
            const module = {};
            const code = readSource(path.join(__dirname, '../src/factories/renewal-task-queue.js'));
            vm.runInNewContext('(' + code.replace('export default ', '') + ')', {location: {href}, setTimeout, clearTimeout})(module);
            return module.exports;
        }
        if (id === '2877') return {a: options => ({exports: options})};
        return modules[id] ?? {};
    });
    const events = [];
    const page = {
        $route: {query}, $lang: {}, $moment: value => ({unix: () => value / 1000}),
        $message: Object.assign(message => events.push(['message', structuredClone(message)]), {
            success: message => events.push(['success', message]),
            error: message => events.push(['error', message]),
        }),
    };
    Object.assign(page, exports.a.data.call(page), exports.a.methods);
    if (component === taskQueue) {
        const mixin = exports.a.mixins[0];
        Object.assign(page, mixin.methods);
        mixin.created.call(page);
    }
    return {page, events, imports};
}

test('commodity aliases and group dialogs preserve request branches and status handling', async () => {
    const calls = [];
    const groups = [{id: 3}];
    const themes = ['theme'];
    const productGroup = {id: 5, alias: 'existing'};
    let aliasResult = response(200, {data: true});
    let groupStatus = 200;
    const {page, events, imports} = mount(commodity, {
        '6a8e': {a(params) {
            assert.equal(this, undefined);
            assert.equal(page.bmVerifyLoding, true);
            calls.push(['alias', {...params}]);
            return aliasResult;
        }},
        f421: {
            w(...args) {
                assert.equal(this, undefined);
                calls.push(['product group', ...args]);
                return response(groupStatus, {data: {firstGroups: groups, cart_themes: themes, productgroup: productGroup}});
            },
            o(params) {
                assert.equal(this, undefined);
                calls.push(['first group', {...params}]);
                return response(groupStatus, {data: {productfirstgroup: {name: 'First', hidden: 1}}});
            },
        },
    });
    assert.deepEqual(imports, ['4160', 'b0c0', 'ac1f', '841c', '1276', '159b', '5530', '0085', '2118', '6a8e', 'f421', 'supplier-product-import', '2877', '03f5']);
    assert.equal(await page.bmVerify(), undefined);
    assert.deepEqual(calls, []);
    assert.equal(await page.getGroupDialogData(), undefined);
    assert.equal(page.firstGroups, groups);
    assert.equal(page.cart_themes, themes);
    assert.equal(page.addGroupForm.gid, 3);

    Object.assign(page.addGroupForm, {id: 5, alias: 'existing'});
    const verifying = page.bmVerify();
    assert.equal(page.bmVerifyLoding, true);
    assert.equal(await verifying, undefined);
    assert.equal(page.isUsed, true);
    assert.equal(page.bmVerifyLoding, false);
    assert.equal(await page.getGroupDialogData(), undefined);
    assert.equal(page.addGroupForm, productGroup);

    page.createType = '2';
    aliasResult = response('200', {msg: 'strict status'});
    assert.equal(await page.bmVerify(), undefined);
    assert.deepEqual(events, [['error', 'strict status']]);
    assert.equal(page.isUsed, true);
    assert.equal(page.bmVerifyLoding, false);
    assert.equal(await page.getGroupDialogData(), undefined);
    assert.deepEqual(productGroup, {id: 5, alias: 'existing', name: 'First', hidden: 1});
    groupStatus = '200';
    assert.equal(await page.getGroupDialogData(), false);
    assert.deepEqual(calls, [
        ['product group'], ['alias', {alias: 'existing', id: 5}], ['product group', 5],
        ['alias', {alias: 'existing'}], ['first group', {id: 5}], ['first group', {id: 5}],
    ]);
    aliasResult = Promise.reject(offline);
    await assert.rejects(page.bmVerify(), error => error === offline);
    assert.equal(page.bmVerifyLoding, true);
});

test('commodity group submit and delete keep validation, confirmation and refresh timing', async () => {
    let validated;
    let confirmed;
    let confirmation;
    let saveResult = response(200, {msg: 'saved'});
    let deleteResult = response(200, {msg: 'deleted'});
    const {page, events} = mount(commodity, {
        '5530': {a: Object.assign},
        f421: {
            p(params) {
                assert.equal(this, undefined);
                assert.equal(page.btnLoading, true);
                assert.equal(params.order_frm_tpl, 'default');
                assert.equal(params.zjmf_api_id, '7');
                assert.equal(params.is_upstream, 1);
                assert.notEqual(params, page.addGroupForm);
                events.push(['save product group']);
                return saveResult;
            },
            B(params) {
                assert.equal(this, undefined);
                assert.equal(page.btnLoading, true);
                assert.equal(params.order_frm_tpl, 'custom');
                assert.equal(params.zjmf_api_id, '7');
                assert.equal(params.is_upstream, 1);
                events.push(['save first group']);
                return saveResult;
            },
            m(id) {
                assert.equal(this, undefined);
                events.push(['delete', id]);
                return deleteResult;
            },
        },
    }, {id: '7'});
    page.$refs = {addGroupFormRef: {validate(callback) { validated = callback; return 'validation'; }}};
    page.$lang = {delete_the_goods_confirm: 'Delete?', hint: 'Hint', confirm: 'Yes', cancel: 'No'};
    page.$confirm = (message, title, options) => {
        assert.deepEqual([message, title, {...options}], ['Delete?', 'Hint', {
            confirmButtonText: 'Yes', cancelButtonText: 'No', type: 'warning',
        }]);
        const pending = new Promise((resolve, reject) => { confirmed = {resolve, reject}; });
        return {then(callback) {
            const action = pending.then(callback);
            return {catch(onError) { confirmation = action.catch(onError); }};
        }};
    };
    page.getData = () => {
        events.push(['refresh', page.btnLoading, page.addGroupVis]);
        return new Promise(() => {});
    };
    page.addGroupVis = true;
    assert.equal(page.editGroupSubmit(), undefined);
    assert.equal(await validated.call({}, false), false);
    assert.deepEqual(events, []);
    assert.equal(await validated.call({}, true), undefined);
    assert.deepEqual(events.splice(0), [['save product group'], ['refresh', true, true], ['success', 'saved']]);
    assert.equal(page.addGroupVis, false);
    assert.equal(page.btnLoading, false);

    page.createType = '2';
    page.addGroupVis = true;
    page.addGroupForm.order_frm_tpl = 'custom';
    saveResult = response('200', {msg: 'strict status'});
    assert.equal(await validated(true), undefined);
    assert.deepEqual(events.splice(0), [['save first group'], ['error', 'strict status']]);
    assert.equal(page.addGroupVis, true);
    assert.equal(page.btnLoading, false);

    assert.equal(page.deleteProduct(13), undefined);
    assert.deepEqual(events, []);
    confirmed.reject(new Error('cancelled'));
    assert.equal(await confirmation, undefined);
    assert.deepEqual(events, []);
    assert.equal(page.deleteProduct(14), undefined);
    confirmed.resolve();
    assert.equal(await confirmation, undefined);
    assert.deepEqual(events.splice(0), [['delete', 14], ['success', 'deleted'], ['refresh', false, true]]);
    page.deleteProduct(15);
    deleteResult = Promise.reject(offline);
    confirmed.resolve();
    assert.equal(await confirmation, undefined);
    assert.deepEqual(events.splice(0), [['delete', 15]]);

    saveResult = Promise.reject(offline);
    await assert.rejects(validated(true), error => error === offline);
    assert.deepEqual(events, [['save first group']]);
    assert.equal(page.addGroupVis, true);
    assert.equal(page.btnLoading, true);
});

test('commodity list updates URL before requesting and builds the expansion tree', async () => {
    const product = {id: 10};
    let guid = 0;
    let result = response('200', {data: {prefix: 'prefix', products: {Root: {Child: [product]}}}});
    const {page, events} = mount(commodity, {
        '0085': {j(params) {
            assert.equal(this, undefined);
            assert.deepEqual({...params}, {keyword: 'search', id: 7});
            assert.deepEqual([...page.tableList], []);
            assert.equal(page.tableLoading, true);
            events.push(['list']);
            return result;
        }},
        '2118': {a: () => ++guid},
    }, {id: 7});
    page.search.keywords = 'search';
    page.expandRows.push('old');
    page.$urlUpdate = (search, url, query) => {
        assert.equal(search, page.search);
        assert.equal(url, href);
        assert.equal(query, page.$route.query);
        assert.equal(page.tableLoading, false);
        events.push(['url']);
    };
    assert.equal(await page.getlist(), undefined);
    const [row] = page.tableList;
    const [group] = row.groups;
    assert.deepEqual([row.name, row.guid, group.name, group.guid, product.guid], ['Root', 1, 'Child', 2, 3]);
    assert.equal(row.children, row.groups);
    assert.equal(group.children, group.products);
    assert.equal(page.prefix, 'prefix');
    assert.deepEqual([...page.expandRows], ['old', 1, 2]);
    result = response(500, {msg: 'failed'});
    assert.equal(await page.getlist(), undefined);
    assert.equal(page.tableLoading, false);
    assert.deepEqual(events.splice(0), [['url'], ['list'], ['url'], ['list'], ['error', 'failed']]);
    result = Promise.reject(offline);
    await assert.rejects(page.getlist(), error => error === offline);
    assert.equal(page.tableLoading, true);
});

test('task queue maps list rows and keeps retry messages in their loading order', async () => {
    let row = {id: 12, from_type: '400', active_type: '2', status: 0};
    let listResult = response('200', {data: {count: 4, list: [row]}});
    let retryResult = response('200', {msg: 'retried'});
    const {page, events, imports} = mount(taskQueue, {'ade3': {a: assignKey}, '4e25': {
        u(params, key, value) {
            assert.equal(this, undefined);
            assert.equal(page.tableLoading, true);
            assert.deepEqual({...params}, {page: 2, limit: 30, keywords: 'keyword', 'query[from_type]': 400, supplier_id: 8});
            events.push(['list', key, value]);
            return listResult;
        },
        t(params) {
            assert.equal(this, undefined);
            assert.deepEqual({...params}, {rm_id: 12});
            assert.equal(row.loading, true);
            return retryResult;
        },
    }}, {id: 8});
    assert.deepEqual(imports, ['d81d', 'a9e3', 'b64b', 'ac1f', '841c', '1276', 'ade3', '4e25', 'renewal-task-queue', 'f19e', '2877']);
    Object.assign(page, {
        $lang: {docking_upstream: 'Upstream', pause: 'Pause'},
        search: {page: 2, limit: 30}, searchSelect: 'status', searchStr: 0, searchInput: 'keyword',
        $urlUpdate(search, url, query) {
            assert.deepEqual({...search}, {searchSelect: page.searchSelect, searchStr: 0, searchInput: 'keyword'});
            assert.equal(url, href);
            assert.equal(query, page.$route.query);
            assert.equal(page.tableLoading, false);
            events.push(['url']);
        },
        $message: Object.assign(message => {
            assert.equal(row.loading, true);
            assert.equal(row.status, 0);
            events.push(['message', {...message}]);
        }, {error: message => events.push(['error', message, row.loading])}),
    });
    assert.equal(await page.getData(), undefined);
    assert.equal(page.total, 4);
    row = page.tableList[0];
    assert.deepEqual({...row}, {retry_state: null, id: 12, from_type: 'Upstream', active_type: 'Pause', status: 0, loading: false});
    assert.equal(await page.handleClick(row), undefined);
    assert.equal(row.status, 1);
    assert.equal(row.loading, false);
    row.status = 0;
    retryResult = response(500, {msg: 'retry failed'});
    assert.equal(await page.handleClick(row), undefined);
    page.searchSelect = '';
    listResult = response(500, {msg: 'list failed'});
    assert.equal(await page.getData(), undefined);
    assert.equal(page.tableList[0], row);
    assert.equal(page.tableLoading, false);
    assert.deepEqual(events, [
        ['url'], ['list', 'status', 0], ['message', {message: 'retried', type: 'success'}],
        ['error', 'retry failed', true], ['url'], ['list', undefined, undefined], ['error', 'list failed', false],
    ]);
    retryResult = Promise.reject(offline);
    await page.handleClick(row);
    assert.equal(row.loading, false);
    assert.match(events.at(-1)[1], /请求结果未确认/);
    listResult = Promise.reject(offline);
    await page.getData();
    assert.equal(page.tableLoading, false);
    assert.equal(events.at(-1)[1], '任务列表加载失败');
});

for (const component of products) {
    test(`${component} saves supplier details and closes before notifying or refreshing`, async () => {
        let result = response('200', {msg: 'updated'});
        const api = {c(params) {
            assert.equal(this, api);
            assert.equal(page.btnLoading, true);
            assert.equal(page.dialogVisiable, true);
            assert.deepEqual({...params}, {
                hid: 5, regate: 2, amount: '15.00', billingcycle: 'monthly',
                assignedips: 'other', dedicatedip: 'primary', create_time: 1,
            });
            return result;
        }};
        const {page, events, imports} = mount(component, {'ade3': {a: assignKey}, '0085': api});
        assert.deepEqual(imports, ['a630', 'c975', 'd81d', 'a9e3', 'd3b7', 'ac1f', '6062', '3ca3', '841c', '1276', 'ddb0', 'b85c', 'ade3', '0085', '2877']);
        Object.assign(page, {
            editId: 5, dialogVisiable: true,
            formData: {regate: 2000, amount: '15.00', billingcycle: 'monthly', assignedips: 'other', dedicatedip: 'primary', create_time: 1000},
            $message: {
                success: msg => events.push(['success', msg, page.btnLoading, page.dialogVisiable]),
                error: msg => events.push(['error', msg, page.btnLoading, page.dialogVisiable]),
            },
            getlist() {
                assert.equal(this, page);
                events.push(['refresh', this.btnLoading, this.dialogVisiable]);
                return new Promise(() => {});
            },
        });
        const saving = page.submit();
        assert.equal(page.btnLoading, true);
        assert.equal(await saving, undefined);
        page.dialogVisiable = true;
        result = response(500, {msg: 'failed'});
        assert.equal(await page.submit(), undefined);
        assert.deepEqual(events, [['success', 'updated', false, false], ['refresh', false, false], ['error', 'failed', false, false]]);
        page.dialogVisiable = true;
        result = Promise.reject(offline);
        await assert.rejects(page.submit(), error => error === offline);
        assert.equal(page.btnLoading, true);
        assert.equal(page.dialogVisiable, true);
    });
}
