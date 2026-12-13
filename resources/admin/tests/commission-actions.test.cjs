'use strict';

const assert = require('node:assert/strict');
const path = require('node:path');
const {test} = require('node:test');
const vm = require('node:vm');
const {readSource} = require('../tools/source-files.cjs');

const reply = (status, fields = {}) => ({data: {status, ...fields}});
const tick = () => new Promise(resolve => setImmediate(resolve));

function mount(ladders = {}, settings = {}) {
    const source = readSource(path.join(__dirname, '../src/views/Promotion_plan.vue'));
    const script = source.match(/<script>([\s\S]*?)<\/script>/)[1];
    const factory = vm.runInNewContext(`(${script.replace('export default ', '')})`, {
        __adminRender0() {}, __adminStaticRenderFns0: [], window: {zjmf_cw_lang: {}},
        location: {href: '/promotion-plan'},
    });
    const imports = [];
    const modules = {'3d8d': ladders, '2fd6': settings, '2877': {a: component => ({exports: component})}};
    const requireModule = id => { imports.push(id); return modules[id] ?? {}; };
    requireModule.r = () => {};
    const exports = {};
    factory({}, exports, requireModule);
    assert.deepEqual(imports, ['99af', 'a9e3', 'ac1f', '841c', '1276', '3d8d', '2fd6', '6a6c', '2877']);

    const events = [];
    const validations = [];
    const form = {validate: callback => validations.push(callback), resetFields: () => events.push('reset')};
    const page = Object.assign({
        id: 12, pageInfo2: {}, pageInfo3: {}, pageInfo4: {}, $route: {query: {}},
        $refs: {elLadderForm: form, tab1elForm: form, tab1elForm2: form},
        $lang: {ladder_delete: 'deleted', ladder_will_delete: 'delete?', hint: 'hint', confirm: 'yes', cancel: 'no'},
        $message: {error: msg => events.push(['error', msg]), success: msg => events.push(['success', msg])},
    }, exports.default.methods);
    return {page, events, validations};
}

test('ladder validations capture their action independently and preserve loading and close timing', async () => {
    const create = Promise.withResolvers();
    const update = Promise.withResolvers();
    const calls = [];
    const {page, events, validations} = mount({
        a(data) { assert.equal(this, undefined); calls.push(['create', data]); return create.promise; },
        c(data) { calls.push(['edit', data]); return update.promise; },
    });
    page.getLadder = () => { events.push('refresh'); return new Promise(() => {}); };
    assert.equal(page.handelLadderConfirm(), undefined);
    assert.equal(validations.length, 0);
    const opening = page.addLadder();
    assert.equal(page.ladderVis, true);
    assert.equal(await opening, undefined);
    assert.equal(page.handelLadderConfirm(), undefined);
    page.isLadderAdd = false;
    page.isLadderEdit = true;
    page.handelLadderConfirm();
    assert.equal(await validations[0](false), undefined);
    assert.deepEqual(calls, []);
    const savingCreate = validations[0](true);
    const editingData = page.ladderFormData = {id: 9};
    const savingEdit = validations[1](true);
    assert.deepEqual(calls.map(([action]) => action), ['create', 'edit']);
    assert.equal(calls[1][1], editingData);
    assert.equal(page.btnLoading, true);
    update.reject(new Error('offline'));
    assert.equal(await savingEdit, undefined);
    assert.equal(page.btnLoading, false);
    assert.equal(page.ladderVis, true);
    assert.deepEqual(events, []);
    create.resolve(reply(200, {msg: 'saved'}));
    assert.equal(await savingCreate, undefined);
    assert.deepEqual(events, [['success', 'saved'], 'refresh', 'reset']);
    assert.equal(page.ladderVis, false);
});

test('ladder edit and listing preserve business errors, payloads and request rejection', async () => {
    const ladder = {id: 9};
    const offline = new Error('offline');
    const {page, events} = mount({
        d: id => id === 9 ? reply(200, {data: {ladder}}) : reply(404, {msg: 'missing'}),
        e: pagination => pagination.page === 1 ? reply(200, {list: [ladder], total: 4}) : Promise.reject(offline),
    });
    assert.equal(await page.editRow02({id: 9}), undefined);
    assert.equal(page.ladderFormData, ladder);
    assert.equal(page.isLadderEdit, true);
    await page.editRow02({id: 8});
    assert.deepEqual(events, [['error', 'missing']]);
    page.pageInfo2.page = 1;
    assert.equal(await page.getLadder(), undefined);
    assert.deepEqual(page.tableData02, [ladder]);
    assert.equal(page.pageInfo2.total02, 4);
    page.pageInfo2.page = 2;
    await assert.rejects(page.getLadder(), error => error === offline);
});

test('delete confirmations are independent and only confirmed rows are sent', async () => {
    const requests = [];
    const confirmations = [];
    const {page, events} = mount({b: id => {
        requests.push(id);
        return Promise.resolve(id === 3 ? reply(400, {msg: 'denied'}) : reply(200));
    }});
    page.$confirm = () => {
        const confirmation = Promise.withResolvers();
        confirmations.push(confirmation);
        return confirmation.promise;
    };
    page.getLadder = () => events.push('refresh');
    const row = {id: 2};
    assert.equal(page.deleteRow02({id: 1}), undefined);
    assert.equal(page.deleteRow02(row), undefined);
    page.deleteRow02({id: 3});
    assert.deepEqual(requests, []);
    row.id = 4;
    confirmations[2].resolve();
    confirmations[0].reject('cancel');
    confirmations[1].resolve();
    await tick();
    assert.deepEqual(requests, [3, 4]);
    assert.deepEqual(events, [['error', 'denied'], ['success', 'deleted'], 'refresh']);
});

test('customer saves retain validation return values and distinct loading and error behavior', async () => {
    const pending = Promise.withResolvers();
    const offline = new Error('offline');
    const plan = {affiliate_type: 2};
    const balance = {balance: 8};
    const {page, events, validations} = mount({}, {
        j: data => { assert.equal(data, plan); return pending.promise; },
        i: data => { assert.equal(data, balance); return reply(400, {msg: 'invalid'}); },
    });
    Object.assign(page, {dataFormData: plan, dataUserFormData: balance, btnLoading: false});
    page.getData = () => { events.push('refresh'); return new Promise(() => {}); };
    assert.equal(page.submitUseraffi(), undefined);
    assert.equal(await validations[0](false), undefined);
    const saving = validations[0](true);
    assert.equal(page.btnLoading, true);
    pending.reject(offline);
    await assert.rejects(saving, error => error === offline);
    assert.equal(page.btnLoading, true);
    page.btnLoading = false;
    assert.equal(page.editMoney(), undefined);
    assert.equal(await validations[1](true), undefined);
    assert.equal(page.btnLoading, false);
    assert.deepEqual(events, [['error', 'invalid']]);
});

test('record lists preserve URL update order, pagination and existing loading flags', async () => {
    const calls = [];
    const offline = new Error('offline');
    const {page, events} = mount({}, {
        e: info => { calls.push(['settings', info.id]); return reply(200, {data: ['customer'], total: 3}); },
        f: info => { calls.push(['withdrawals', info.id]); return reply(200, {data: [], total: 0}); },
        g: () => Promise.reject(offline),
    });
    page.$urlUpdate = info => calls.push(['url', info.id, page.tableLoading02]);
    assert.equal(await page.getUserSettingList(), undefined);
    assert.deepEqual(calls, [['url', undefined, undefined], ['settings', 12]]);
    assert.deepEqual(page.tableData02, ['customer']);
    assert.equal(page.total02, 3);
    assert.equal(page.tableLoading02, false);
    assert.equal(await page.getUserGetMoneyRecordList(), undefined);
    assert.equal(page.tableLoading04, true);
    await assert.rejects(page.getUserBuyRecordList(), error => error === offline);
    assert.equal(page.tableLoading03, true);
    page.getUserSettingList = () => {
        assert.equal(page.pageInfo4.page, 5);
        events.push('refresh');
        return new Promise(() => {});
    };
    assert.equal(await page.currentChange02(5), undefined);
    assert.deepEqual(events, ['refresh']);
});

test('customer data preserves shared form objects and numeric normalization', async () => {
    const plan = {affiliate_enabled: '0', affiliate_type: '2', affiliate_reorder_type: '', affiliate_renew_type: '0'};
    const balance = {balance: 8};
    const {page} = mount({}, {d: query => {
        assert.equal(query.id, 12);
        return reply(200, {data: plan, datauser: balance});
    }});
    assert.equal(await page.getData(), undefined);
    assert.equal(page.dataFormData, plan);
    assert.equal(page.initdataFormData, plan);
    assert.equal(page.dataUserFormData, balance);
    assert.equal(page.initdataUserFormData, balance);
    assert.equal(page.isEnabledChecked, true);
    assert.equal(page.isEnabledCheckedOrder, false);
    assert.deepEqual([plan.affiliate_type, plan.affiliate_reorder_type, plan.affiliate_renew_type], [2, undefined, 0]);
});
