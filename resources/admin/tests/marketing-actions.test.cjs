const assert = require('node:assert/strict');
const path = require('node:path');
const {test} = require('node:test');
const vm = require('node:vm');
const {parseComponent} = require('vue-template-compiler');
const {readSource} = require('../tools/source-files.cjs');

const response = (status, fields = {}) => ({data: {status, ...fields}});
const offline = new Error('offline');

function mount(view, api) {
    const source = readSource(path.join(__dirname, `../src/views/${view}.vue`));
    const script = parseComponent(source).script.content.replace('export default ', '');
    const factory = vm.runInNewContext(`(${script})`, {
        __adminRender0() {}, __adminStaticRenderFns0: [], window: {zjmf_cw_lang: {}, document: {body: {}}},
        localStorage: {getItem: () => null}, location: {href: '/admin'},
    });
    const imports = id => {
        assert.ok(!['96cf', '1da1'].includes(id), `Unexpected async dependency ${id}`);
        return id === '2877' ? {a: component => ({exports: component})} : api[id] || {};
    };
    imports.r = () => {};
    const exports = {};
    factory({}, exports, imports);
    const component = exports.default;
    const events = [];
    const callbacks = [];
    const form = {validate: callback => callbacks.push(callback), resetFields: () => events.push('reset')};
    const page = {
        $lang: {}, $route: {query: {}}, $urlUpdate: () => events.push('url'),
        $refs: {elForm: form, elLadderForm: form},
        $message: {
            error: msg => events.push(['error', msg]),
            success: msg => events.push(['success', msg]),
        },
        $valIsNull: items => items.length === 0,
    };
    Object.assign(page, component.data.call(page), component.methods);
    return {page, component, events, callbacks};
}

test('promotion settings preserve request errors and ladder confirmations keep their selected action', async () => {
    const pending = {};
    const requests = [];
    const saveLadder = action => form => {
        requests.push([action, form]);
        return new Promise((resolve, reject) => { pending[action] = {resolve, reject}; });
    };
    const {page, events, callbacks} = mount('PromotionPlan', {
        '3d8d': {a: saveLadder('add'), c: saveLadder('edit'), g: () => Promise.reject(offline)},
    });
    page.getLadder = () => {
        events.push('refresh');
        return new Promise(() => {});
    };
    assert.equal(page.submitForm(), undefined);
    assert.equal(await callbacks[0](false), undefined);
    assert.equal(page.btnLoading, false);
    await assert.rejects(callbacks[0](true), error => error === offline);
    assert.equal(page.btnLoading, true);
    await page.addLadder();
    assert.equal(page.ladderVis, true);
    assert.equal(page.handelLadderConfirm(), undefined);
    page.isLadderAdd = false;
    page.isLadderEdit = true;
    page.handelLadderConfirm();
    const add = callbacks[1](true);
    const edit = callbacks[2](true);
    assert.deepEqual(requests, [['add', page.ladderFormData], ['edit', page.ladderFormData]]);
    assert.equal(page.btnLoading, true);
    pending.edit.reject(offline);
    assert.equal(await edit, undefined);
    assert.equal(page.btnLoading, false);
    assert.equal(page.ladderVis, true);
    pending.add.resolve(response(200, {msg: 'saved'}));
    assert.equal(await add, undefined);
    assert.deepEqual(events, [['success', 'saved'], 'refresh', 'reset']);
    assert.equal(page.ladderVis, false);
});

test('customer promotion preserves pagination, list failure state and withdrawal outcomes', async () => {
    const requests = [];
    let withdrawal = () => response(400, {msg: 'invalid'});
    const {page, events, callbacks} = mount('CustomerPromotionplan', {
        '2fd6': {
            a: () => response(400, {msg: 'withdrawals unavailable'}),
            c: () => response(400, {msg: 'customers unavailable'}),
            h: form => {
                requests.push({...form});
                return withdrawal();
            },
        },
    });
    await page.getData();
    await page.getLadder();
    assert.equal(page.tableLoading, false);
    assert.equal(page.tableLoading02, true);
    assert.deepEqual(events, ['url', ['error', 'customers unavailable'], ['error', 'withdrawals unavailable']]);
    page.getData = () => new Promise(() => {});
    page.search.page = 3;
    assert.equal(await page.handleSizeChange(25), undefined);
    assert.deepEqual([page.search.page, page.search.limit], [1, 25]);

    page.operating({id: 9}, 1);
    page.handelConfirm();
    await callbacks[0](true);
    assert.equal(requests[0].status, 2);
    assert.equal(page.withdrawDepositVis, true);
    assert.equal(page.btnLoading, false);
    assert.deepEqual(events.at(-1), ['error', 'invalid']);
    page.operating({id: 9}, 2);
    page.handelConfirm();
    withdrawal = () => Promise.reject(offline);
    await callbacks[1](true);
    assert.equal(requests[1].status, 3);
    assert.equal(page.btnLoading, false);
    assert.equal(page.withdrawDepositVis, true);
});

test('marketing loads its requests concurrently and preserves audience mapping and errors', async () => {
    let finish;
    const calls = [];
    const {page, component, events} = mount('MarketingPush', {
        ce3c: {a: () => { calls.push('config'); return new Promise(() => {}); }},
        '0fe6': {f: () => {
            calls.push('audience');
            return new Promise((resolve, reject) => { finish = {resolve, reject}; });
        }},
        '7ded': {b: () => { calls.push('common'); return response(400, {msg: 'unavailable'}); }},
    });
    assert.equal(component.created.call(page), undefined);
    assert.deepEqual(calls, ['config', 'audience', 'common']);
    const emptyGroup = {client: []};
    const group = {client: [{id: 1}]};
    finish.resolve(response(200, {data: {
        clients: {groups_user: [emptyGroup, group]}, products: [{product: [1]}], api_type: [{child: [2]}],
        domainstatus: {Active: 'active'}, client_status: [{id: 5}],
    }}));
    await new Promise(resolve => setImmediate(resolve));
    assert.deepEqual(page.pageData.clients.groups_user, [group]);
    assert.equal(emptyGroup.flag, 'group');
    assert.equal(page.pageData.products[0].flag, 'group');
    assert.equal(page.pageData.api_type[0].flag, 'group');
    assert.deepEqual({...page.pageData.domainstatus[0]}, {label: 'active', value: 'Active'});
    assert.deepEqual([...page.customerFormData.client_status], [5]);
    assert.deepEqual(events, [['error', 'unavailable']]);
    const loading = page.getData();
    finish.reject(offline);
    await assert.rejects(loading, error => error === offline);
});
