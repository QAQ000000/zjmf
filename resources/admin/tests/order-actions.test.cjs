const assert = require('node:assert/strict');
const {readFileSync} = require('node:fs');
const path = require('node:path');
const {test} = require('node:test');
const vm = require('node:vm');

function loadView(file, apiId, api) {
    const source = readFileSync(path.join(__dirname, '../src/views', file), 'utf8');
    const script = file.endsWith('.vue') ? source.match(/<script>([\s\S]*?)<\/script>/)[1] : source;
    const factory = vm.runInNewContext(`(${script.replace('export default ', '')})`, {
        __adminRender0() {}, __adminStaticRenderFns0: [],
        __adminRender1() {}, __adminStaticRenderFns1: [],
        __adminRender2() {}, __adminStaticRenderFns2: [],
        window: {zjmf_cw_lang: {}},
    });
    const exports = {};
    const requireModule = id => {
        if (id === apiId) return api;
        if (id === '2877') return {a: component => ({exports: component})};
        assert.ok(id !== '96cf' && id !== '1da1', `Unused runtime import: ${id}`);
        return {};
    };
    requireModule.r = () => {};
    factory({}, exports, requireModule);
    return exports.default;
}

const response = (status, fields) => ({data: {status, ...fields}});
const plain = value => JSON.parse(JSON.stringify(value));
const settled = () => new Promise(resolve => setImmediate(resolve));

function deferred() {
    let resolve, reject;
    const promise = new Promise((yes, no) => { resolve = yes; reject = no; });
    return {promise, resolve, reject};
}

test('order detail audit waits for approval and refreshes before notifying while loading', async () => {
    const confirmation = deferred();
    const request = deferred();
    const events = [];
    const {methods} = loadView('OrderDetail.vue', 'af9c', {
        p(form) {
            'use strict';
            assert.equal(this, undefined);
            events.push(['audit', form === page.ordersActiveForm, plain(form), page.examLoading]);
            return request.promise;
        },
    });
    const page = {
        $lang: {audit_confirm: 'audit', hint: 'hint', confirm: 'yes', cancel: 'no'},
        $confirm(...args) { events.push(['confirm', ...plain(args)]); return confirmation.promise; },
        $message: {success: msg => events.push(['success', msg, page.examLoading])},
        orderItemTableData: [{id: 7, username: 'user', serverid: 9, runcreate: true, sendwolcome: false}],
        ordersActiveForm: {id: 3, status: 'Pending', host: [{id: 0}]},
        examLoading: false,
        getOrderDetail() { events.push(['refresh', this.examLoading]); return deferred().promise; },
    };
    assert.equal(methods.examPassHandleClick.call(page), undefined);
    const prompt = ['confirm', 'audit', 'hint', {confirmButtonText: 'yes', cancelButtonText: 'no', type: 'warning'}];
    assert.deepEqual(events, [prompt]);
    confirmation.resolve();
    await settled();
    const payload = {id: 3, status: 'Pending', host: [{id: 7, username: 'user', server: 9, runcreate: 1, sendwolcome: 0}]};
    const audit = ['audit', true, payload, true];
    assert.deepEqual(events, [prompt, audit]);
    request.resolve(response(200, {msg: 'approved'}));
    await settled();
    assert.deepEqual(events, [prompt, audit, ['refresh', true], ['success', 'approved', true]]);
    assert.equal(page.examLoading, false);
});

test('order detail deletion handles confirmation cancellation and API rejection', async () => {
    const cancelled = new Error('cancelled');
    const rejected = new Error('offline');
    const events = [];
    const {methods} = loadView('OrderDetail.vue', 'af9c', {
        e: payload => { events.push(['delete', plain(payload)]); return Promise.reject(rejected); },
    });
    const page = {
        id: 4, deleteLoading: false, $lang: {}, $message: {warning: assert.fail, success: assert.fail},
        $router: {go: assert.fail}, $confirm: () => Promise.reject(cancelled),
    };
    assert.equal(methods.deleteOrderHandleClick.call(page), undefined);
    await settled();
    assert.deepEqual(events, []);
    assert.equal(page.deleteLoading, false);
    page.$confirm = () => Promise.resolve();
    assert.equal(methods.deleteOrderHandleClick.call(page), undefined);
    await settled();
    assert.deepEqual(events, [['delete', {ids: 4}]]);
    assert.equal(page.deleteLoading, true);
});

test('order list autocomplete reports empty results, business errors and rejected requests', async () => {
    const rejected = new Error('offline');
    const rows = [{id: 8, username: 'Alice'}];
    const {methods} = loadView('OrderList.vue', 'af9c', {
        f: query => {
            if (query === 'offline') return Promise.reject(rejected);
            if (query === 'denied') return response(403, {msg: 'denied'});
            return response(200, {data: query === 'Alice' ? rows : []});
        },
    });
    const events = [];
    const page = {$lang: {no_relevant_data_could_be_found: 'empty'}, $message: {error: msg => events.push(msg)}};
    const search = methods.querySearchAsync.bind(page);
    assert.equal(await search('Alice', result => assert.equal(result, rows)), undefined);
    assert.equal(await search('', result => {
        assert.deepEqual(plain(result), [{username: 'empty', type: 'notFound'}]);
    }), undefined);
    assert.equal(await search('denied', assert.fail), undefined);
    await assert.rejects(search('offline', assert.fail), error => error === rejected);
    assert.deepEqual(events, ['denied']);
});

test('order goods returns false for a failed load and refreshes after save without waiting', async () => {
    const request = deferred();
    const events = [];
    const {methods} = loadView('OrderGoods.vue', 'a494', {
        c: () => response(403), d: form => { assert.equal(form, page.formData); return request.promise; },
    });
    const page = {
        formData: {}, btnLoading: false,
        $message: message => events.push([plain(message), page.btnLoading]),
        getData() { events.push(['refresh', this.btnLoading]); return deferred().promise; },
    };
    assert.equal(await methods.getData.call(page), false);
    const save = methods.submitForm.call(page);
    assert.equal(page.btnLoading, true);
    request.resolve(response(200, {msg: 'saved'}));
    assert.equal(await save, undefined);
    assert.deepEqual(events, [[{message: 'saved', type: 'success'}, true], ['refresh', true]]);
    assert.equal(page.btnLoading, false);
});

for (const [action, ref, api, dialog, expectedPayload, clearsUpload] of [
    ['submitForm', 'refundForm', 'o', 'DialogVisiable', {invoiceid: 3, amount: '4', subtotal: 5, refund_reason: 'refund'}, false],
    ['submitFormTwo', 'interventionForm', 'b', 'DialogVisiableTwo', {orderid: 6, reason: 'after sale', agent_img: ['proof']}, true],
]) {
    test(`order management ${action} snapshots its payload before validation and accepts string status`, async () => {
        const events = [];
        const {components: {OrderDetail: {methods}}} = loadView('OrderManagementList/orders-and-renewals.js', 'db75', {
            [api]: payload => {
                events.push(['request', plain(payload), page.btnloding]);
                return response('200', {msg: 'ok'});
            },
        });
        let validate;
        const page = {
            formData: {invoiceid: 3, amount: '4', subtotal: 5, refundReason: 'refund', orderNum: 6, applyReason: 'after sale', agent_img: ['proof']},
            btnloding: false, [dialog]: true,
            $refs: {[ref]: {validate: callback => { validate = callback; return 'ignored'; }},
                afterUpload: {clearFiles: () => events.push(['clear', page[dialog]])}},
            $message: {error: assert.fail, success: msg => events.push(['success', msg, page.btnloding])},
            getData() { events.push(['refresh', this[dialog]]); },
        };
        assert.equal(methods[action].call(page), undefined);
        page.formData = {};
        assert.equal(await validate(false), undefined);
        assert.deepEqual(events, []);
        assert.equal(await validate.call({}, true), undefined);
        const expected = [['request', expectedPayload, true], ['success', 'ok', false]];
        if (clearsUpload) expected.push(['clear', true]);
        expected.push(['refresh', false]);
        assert.deepEqual(events, expected);
    });
}

test('order and renewal list failures preserve their distinct returns and loading state', async () => {
    const notice = {};
    const rejected = new Error('offline');
    const {components: {OrderDetail, RenewOrder}} = loadView('OrderManagementList/orders-and-renewals.js', 'db75', {
        e: search => { assert.equal(search, order.search); return response(403, {msg: 'denied'}); },
        q: form => { assert.equal(form, renew.formData); return response(403, {msg: 'denied'}); },
        v: () => Promise.reject(rejected),
    });
    const $message = {error: msg => { assert.equal(msg, 'denied'); return notice; }};
    const order = {search: {}, $message, tableLoading: false};
    const renew = {formData: {}, $message, tableLoading: false};
    assert.equal(await OrderDetail.methods.getData.call(order), undefined);
    assert.equal(order.tableLoading, false);
    assert.equal(await RenewOrder.methods.getData.call(renew), notice);
    assert.equal(renew.tableLoading, true);
    await assert.rejects(OrderDetail.methods.getSearchStatus.call(order), error => error === rejected);
});

for (const view of ['OrderDetail', 'RenewOrder']) {
    test(`${view} evaluation returns false for invalid input and preserves success side effect order`, async () => {
        const events = [];
        const {components} = loadView('OrderManagementList/orders-and-renewals.js', 'db75', {
            j: form => { events.push(['request', form === page.evaluationForm, plain(form)]); return response(200, {msg: 'ok'}); },
        });
        let validate;
        const page = {
            evaluationForm: {id: 3, supplier_username: 'supplier'}, evaluationDialogVisible: true,
            $refs: {form: {validate: callback => { validate = callback; }},
                evaluateUpload: {clearFiles: () => events.push(['clear', page.evaluationDialogVisible])}},
            $message: {success: msg => events.push(['success', msg])},
            getData() { events.push(['refresh', this.evaluationDialogVisible]); },
        };
        assert.equal(components[view].methods.handleEvaluation.call(page, 'form'), undefined);
        assert.equal(await validate(false), false);
        assert.deepEqual(events, []);
        assert.equal(page.evaluationForm.supplier_username, 'supplier');
        assert.equal(await validate.call({}, true), undefined);
        assert.deepEqual(events, [['request', true, {id: 3}], ['success', 'ok'], ['refresh', true], ['clear', true]]);
        assert.equal(page.evaluationDialogVisible, false);
    });
}
