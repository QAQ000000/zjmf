'use strict';

const assert = require('node:assert/strict');
const {readFileSync} = require('node:fs');
const {join} = require('node:path');
const {test} = require('node:test');
const vm = require('node:vm');

const response = data => ({data: {status: 200, ...data}});
const href = 'https://admin.example.test/resource';

function load(view, apiId, api) {
    const source = readFileSync(join(__dirname, '../src/views', `${view}.vue`), 'utf8');
    const script = source.match(/<script>([\s\S]*?)<\/script>/)[1];
    const factory = vm.runInNewContext(`(${script.replace('export default ', '')})`, {
        window: {zjmf_cw_lang: {}, document: {body: {clientWidth: 1024}}},
        location: {href}, localStorage: {getItem: () => '25'},
        __adminRender0: null, __adminStaticRenderFns0: [],
        __adminRender1: null, __adminStaticRenderFns1: [],
        __adminRender2: null, __adminStaticRenderFns2: [],
    }, {filename: `${view}.vue`});
    const imports = id => {
        assert.ok(!['96cf', '1da1'].includes(id), `Unexpected async import ${id}`);
        if (id === apiId) return api;
        if (id === '2877') return {a: options => ({exports: options})};
        return {};
    };
    imports.r = () => {};
    const exports = {};
    factory({}, exports, imports);
    return exports.default;
}

function mount(component, query = {}) {
    const calls = [];
    let validate;
    const form = {validate(callback) { validate = callback; }};
    const page = {
        $route: {query},
        $lang: {successfully_added: 'added', update_data_successful: 'edited'},
        $refs: {elForm: form, addSaleFormRef: form},
        $message: {
            success: msg => calls.push(['success', msg]),
            error: msg => calls.push(['error', msg]),
        },
        $router: {push: route => calls.push(['push', route.name, route.params.id, route.params.type])},
    };
    Object.assign(page, component.data.call(page), component.methods);
    return {page, calls, validate: valid => validate(valid)};
}

test('resource editor preserves validation, create and edit payloads, and save errors', async () => {
    let request = Promise.withResolvers();
    let payload;
    function save(data) {
        assert.equal(this, undefined);
        payload = data;
        return request.promise;
    }
    const component = load('AddOrEditResource', '4e25', {a: save, n: save});
    for (const id of [undefined, '07']) {
        const editor = mount(component, {id});
        const {page, calls, validate} = editor;
        Object.assign(page, {paid_time: 2500, ipListString: 'one, two'});
        Object.assign(page.formData, {id: 8, control_mode: 'ipmi'});
        payload = undefined;
        request = Promise.withResolvers();
        assert.equal(await page.submitForm(), undefined);
        assert.equal(await validate(false), -1);
        assert.equal(payload, undefined);
        const saving = validate(true);
        assert.equal(page.btnLoading, true);
        assert.equal(payload, id ? page.submitFormInfo : page.formData);
        assert.deepEqual([payload.id, payload.paid_time, ...payload.ip], [id ? 7 : 8, 2.5, 'one', ' two']);
        request.resolve(response({id: 19}));
        await saving;
        assert.equal(page.btnLoading, false);
        assert.deepEqual(calls.splice(0), [['success', id ? 'edited' : 'added'], ['push', 'munualResource', id ? 8 : 19, 'ipmi']]);

        request = Promise.withResolvers();
        const failed = validate(true);
        request.resolve(response({status: '200', msg: 42}));
        await failed;
        assert.equal(page.btnLoading, false);
        assert.deepEqual(calls.splice(0), [['error', '42']]);

        request = Promise.withResolvers();
        const rejected = validate(true);
        const error = new Error('save rejected');
        request.reject(error);
        await assert.rejects(rejected, error);
        assert.equal(page.btnLoading, true);
        assert.deepEqual(calls, []);
    }
});

test('resource editor starts upstream and add data together and uses the raw edit route ID', async () => {
    const upstream = Promise.withResolvers();
    const order = [];
    const options = ['ipmi'];
    const resource = {paid_time: 10};
    const component = load('AddOrEditResource', '4e25', {
        s({type}) { order.push(type); return upstream.promise; },
        c() { order.push('add'); return response({control_mode: options}); },
        m(id) { order.push(id); return response({res: resource, ip: [{ip: 'one'}, {ip: 'two'}]}); },
    });
    const {page: add} = mount(component, {supplier: '1', aid: '04'});
    component.mounted.call(add);
    assert.deepEqual(order, ['all', 'add']);
    assert.equal(add.formData.pid, '04');
    await Promise.resolve();
    assert.equal(add.control_modeOptions, options);
    upstream.resolve(response({data: []}));

    const {page: edit} = mount(component, {id: '07'});
    component.mounted.call(edit);
    assert.deepEqual(order, ['all', 'add', '07']);
    await Promise.resolve();
    assert.equal(edit.formData, resource);
    assert.equal(edit.paid_time, 10000);
    assert.equal(edit.ipListString, 'one,two');
});

test('customer resources updates the URL before loading and refreshes before closing the sales dialog', async () => {
    const list = Promise.withResolvers();
    let result = response({status: 500, msg: 'failed'});
    const component = load('CustomerResources', 'a2e7', {
        d(search) {
            assert.equal(search, page.search);
            calls.push(['list', page.tableLoading, page.addSaleVis]);
            return list.promise;
        },
        c(form) {
            assert.equal(form, page.addSaleForm);
            calls.push(['assign', form.uid, form.sale_id, page.btnLoading]);
            return result;
        },
    });
    const {page, calls, validate} = mount(component);
    const getData = page.getData.bind(page);
    let refresh;
    page.getData = () => { refresh = getData(); };
    page.$urlUpdate = (search, url, query) => {
        assert.equal(search, page.search);
        assert.equal(query, page.$route.query);
        calls.push(['url', url, page.tableLoading]);
    };
    page.addSale({id: 7});
    page.addSaleForm.sale_id = 3;
    assert.equal(page.addSaleSubmit(), undefined);
    assert.equal(await validate(false), false);
    assert.deepEqual(calls, []);
    await validate(true);
    assert.deepEqual(calls.splice(0), [['assign', 7, 3, true], ['error', 'failed']]);
    assert.equal(page.addSaleVis, true);
    result = response({msg: 'saved'});
    await validate(true);
    assert.deepEqual(calls, [['assign', 7, 3, true], ['success', 'saved'], ['url', href, false], ['list', true, true]]);
    assert.equal(page.btnLoading, false);
    assert.equal(page.addSaleVis, false);
    const rows = [{id: 7}];
    list.resolve(response({list: rows, total: 1}));
    await refresh;
    assert.equal(page.tableLoading, false);
    assert.equal(page.tableData, rows);
    assert.equal(page.total, 1);
});

for (const [child, action, listApi, field, sendApi] of [
    ['tableResource', 'auditResource', 'l', 'resource_party', 'b'],
    ['tableAgent', 'auditAgent', 'd', 'agent', 'a'],
]) {
    test(`${child} waits for the dialog and preserves audit payloads and list errors`, async () => {
        const rows = [{id: 7}];
        let result = response({data: {[field]: rows, count: 1}});
        let sent = response({msg: 'saved'});
        const component = load('ResourceRool', '26476', {
            [listApi](search) {
                assert.equal(search, page.search);
                calls.push(['list', page.tableLoading]);
                return result;
            },
            [sendApi](payload) { calls.push({...payload}); return sent; },
        });
        const {page, calls} = mount(component.components[child]);
        for (const [status, value, fields] of [
            ['Cancelled', '', {cancelled_reason: '手工驳回'}],
            ['Suspended', 'reason', {suspended_reason: 'reason'}],
            ['Active', undefined, {}],
        ]) {
            const dialog = Promise.withResolvers();
            page.$prompt = page.$confirm = () => dialog.promise;
            assert.equal(await page[action](7, status), undefined);
            assert.deepEqual(calls, []);
            dialog.resolve({value});
            await new Promise(resolve => setImmediate(resolve));
            assert.deepEqual(calls.splice(0), [{id: 7, status, ...fields}, ['success', 'saved'], ['list', true]]);
            assert.equal(page.tableData, rows);
            assert.equal(page.total, 1);
        }

        sent = response({status: 500, msg: 'audit failed'});
        const payload = {id: 7, status: 'Active'};
        await page[`${action}Send`](payload);
        assert.deepEqual(calls.splice(0), [payload, ['error', 'audit failed']]);
        result = response({status: 500, msg: 'list failed'});
        page.searchLoading = page.resetLoading = true;
        await page.getData();
        assert.deepEqual(calls, [['list', true], ['error', 'list failed']]);
        assert.deepEqual([page.tableLoading, page.searchLoading, page.resetLoading], [false, false, false]);
        assert.equal(page.tableData, rows);
    });
}
