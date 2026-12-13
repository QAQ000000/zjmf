const assert = require('node:assert/strict');
const path = require('node:path');
const {test} = require('node:test');
const vm = require('node:vm');
const {parseComponent} = require('vue-template-compiler');
const {readSource} = require('../tools/source-files.cjs');

const response = (status, fields = {}) => ({data: {status, ...fields}});
const tick = () => new Promise(resolve => setImmediate(resolve));
const offline = new Error('offline');

function mount(view, modules) {
    const source = readSource(path.join(__dirname, `../src/views/${view}.vue`));
    const {content} = parseComponent(source).script;
    assert.doesNotMatch(content, /\bregeneratorRuntime\b/);
    const factory = vm.runInNewContext(`(${content.replace('export default ', '')})`, {
        __adminRender0() {}, __adminStaticRenderFns0: [], window: {zjmf_cw_lang: {}},
        localStorage: {getItem: () => null}, location: {href: '/admin'},
    });
    const imports = id => {
        assert.ok(!['96cf', '1da1'].includes(id), `Unexpected async dependency ${id}`);
        return id === '2877' ? {a: component => ({exports: component})} : modules[id] || {};
    };
    imports.r = () => {};
    const exports = {};
    factory({}, exports, imports);
    const component = exports.default;
    const events = [];
    const callbacks = [];
    const form = name => ({validate: callback => callbacks.push(callback),
        resetFields: () => events.push(['reset', name]), clearValidate: () => events.push(['clear', name])});
    const page = {
        $lang: {something_error: 'page error', request_failed: 'list error', enter_associated_user: 'missing user'},
        $route: {query: {id: '7'}}, $options: component, $urlUpdate() {},
        $refs: {elForm: form('balance'), addForm: form('add'), editForm: form('edit')},
        $message: Object.fromEntries(['error', 'success', 'warning'].map(type => [type, msg => events.push([type, msg])])),
        $emit: (name, value) => events.push([name, value]),
    };
    Object.assign(page, component.data.call(page), component.methods);
    return {page, component, events, callbacks};
}

test('balance recharge preserves amount and completes independently of marking paid', async () => {
    let finishPayment;
    const {page, events} = mount('BalanceDetails1', {
        f6b0: {b: args => {
            assert.deepEqual({...args}, {uid: 7, amount: '100.0100', notes: 'note'});
            return response(200, {invoiceid: 42, msg: 'created'});
        }},
        '8879': {p: args => {
            assert.deepEqual([...args.ids], [42]);
            return new Promise(resolve => { finishPayment = resolve; });
        }},
    });
    Object.assign(page, {rechargeAmount: '100.0100', rechargeNotes: 'note', czDialogVisible: true});
    assert.equal(await page.creatBillHandleClick(), undefined);
    assert.equal(page.subLoading, false);
    assert.equal(page.czDialogVisible, true);
    finishPayment(response(400, {msg: 'unpaid'}));
    await tick();
    assert.deepEqual(events, [['success', 'created'], ['warning', 'unpaid']]);
    assert.equal(page.czDialogVisible, true);
});

test('balance confirms add and reduce concurrently and keeps distinct error branches', async () => {
    const pending = new Map();
    const {page, events, callbacks} = mount('BalanceDetails1', {
        a27e: {a: ({url, method, data}) => {
            if (!method) return {status: 400, msg: 'size error'};
            if (method === 'put') return Promise.reject(offline);
            assert.equal(data.amount, '0.0100');
            return new Promise(resolve => pending.set(url, resolve));
        }},
    });
    await page.handleSizeChange(25);
    await page.currentChange(3);
    page.getList = () => events.push('refresh');
    page.formData.amount = '0.0100';
    assert.equal(await page.handelConfirm(), undefined);
    assert.equal(await callbacks[0](false), false);
    const add = callbacks[0](true);
    page.formData.selectOpeartion = 2;
    assert.equal(await page.handelConfirm(), undefined);
    const reduce = callbacks[1](true);
    pending.get('credit/reduce')(response(400, {msg: 'reduce error'}));
    assert.equal(await reduce, undefined);
    pending.get('credit')({...response(400, {msg: 'nested'}), msg: 'add error'});
    assert.equal(await add, undefined);
    assert.deepEqual(events, [['error', 'size error'], ['error', 'page error'], ['error', 'reduce error'], 'refresh', ['error', 'add error']]);
    page.isEdit = true;
    await assert.rejects(page.handelConfirm(), error => error === offline);
    assert.equal(page.subLoading, true);
});

test('statement starts both initial requests and keeps list status and totals', async () => {
    const calls = [];
    let list = () => response(400);
    const {page, component, events} = mount('BusinessStatement', {
        '19d6': {
            f: () => { calls.push('payment'); return new Promise(() => {}); },
            g: () => { calls.push('list'); return list(); },
        },
    });
    assert.equal(component.created.call(page), undefined);
    assert.deepEqual(calls, ['payment', 'list']);
    await tick();
    assert.deepEqual(events, [['error', 'list error']]);
    assert.equal(await page.getTableData(), false);
    assert.deepEqual([page.btnLoading, page.tableLoading, page.tableLoading02], [true, true, true]);
    const totals = {amount_in: '0.0100', amount_out: '0.0000'};
    list = () => response(200, {data: [], page: {total: 1}, count: {CNY: totals}, amount_in_totals: '0.0100'});
    assert.equal(await page.getTableData(), undefined);
    assert.equal(page.price, '0.0100');
    assert.equal(page.summary[0].info, totals);
    assert.deepEqual([page.btnLoading, page.tableLoading, page.tableLoading02], [false, false, false]);
    list = () => Promise.reject(offline);
    await assert.rejects(page.getTableData(), error => error === offline);
    assert.equal(page.tableLoading, true);
});

test('statement validation returns independently of requests and preserves callback results', async () => {
    const {page, events, callbacks} = mount('BusinessStatement', {
        '19d6': {
            a: data => {
                assert.equal(data.amount_in, '33.3100');
                return response(400, {msg: 'add failed'});
            },
            d: () => Promise.reject(offline),
        },
    });
    assert.equal(page.addSubmitForm(), undefined);
    assert.equal(await callbacks[0](false), false);
    assert.equal(await callbacks[0](true), undefined);
    Object.assign(page.addformData, {uid: 7, amount_in: '33.3100'});
    assert.equal(await callbacks[0](true), undefined);
    assert.equal(page.btnLoading, false);
    assert.deepEqual(events, [['error', 'missing user'], ['error', 'add failed']]);
    assert.equal(await page.handelConfirm(), undefined);
    assert.equal(await callbacks[1](false), false);
    await assert.rejects(callbacks[1](true), error => error === offline);
    assert.equal(page.btnLoading, true);
});

test('both delete actions return before confirmation and retain failure refresh behavior', async () => {
    for (const [view, action, refresh, refreshes] of [
        ['BalanceDetails1', 'deleteBalance', 'getList', true],
        ['BusinessStatement', 'handleDelete', 'getTableData', false],
    ]) {
        let finishDelete;
        let confirm;
        const remove = () => new Promise(resolve => { finishDelete = resolve; });
        const {page, events} = mount(view, {a27e: {a: remove}, '19d6': {b: remove}});
        page[refresh] = () => events.push('refresh');
        page.$confirm = () => Promise.reject('cancel');
        assert.equal(await page[action]({id: 5}), undefined);
        await tick();
        assert.equal(finishDelete, undefined);
        page.$confirm = () => new Promise(resolve => { confirm = resolve; });
        assert.equal(await page[action]({id: 5}), undefined);
        assert.equal(finishDelete, undefined);
        confirm();
        await tick();
        finishDelete(response(400, {msg: 'delete failed'}));
        await tick();
        assert.deepEqual(events, refreshes ? [['error', 'delete failed'], 'refresh'] : [['error', 'delete failed']]);
    }
});
