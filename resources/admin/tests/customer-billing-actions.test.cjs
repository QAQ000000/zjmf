'use strict';

const assert = require('node:assert/strict');
const path = require('node:path');
const {test} = require('node:test');
const vm = require('node:vm');
const {readSource} = require('../tools/source-files.cjs');

function loadMethods(file, services, globals = {}) {
    const source = readSource(path.join(__dirname, '../src/views', file));
    const script = file.endsWith('.vue') ? source.match(/<script>([\s\S]*?)<\/script>/)[1] : source;
    const factory = vm.runInNewContext(`(${script.replace('export default ', '')})`, {
        __adminRender0() {}, __adminStaticRenderFns0: [],
        __adminRender1() {}, __adminStaticRenderFns1: [],
        ...globals,
    }, {filename: file});
    const requireModule = id => services[id] ?? {
        '2877': {a: component => ({exports: component})},
        ade3: {a: (target, key, value) => Object.assign(target, {[key]: value})},
    }[id] ?? {};
    requireModule.r = () => {};
    requireModule.n = () => () => {};
    const exports = {};
    factory({}, exports, requireModule);
    return (exports.default ?? exports.a).methods;
}

const productPage = 'CustomerProductInnerpage.script.js';
const response = (status, fields) => ({data: {status, ...fields}});
const plain = value => JSON.parse(JSON.stringify(value));
const flush = () => new Promise(resolve => setImmediate(resolve));

test('customer billing keeps both UID types, navigation timing and error behavior', async () => {
    const calls = [];
    const invoice = Promise.withResolvers();
    const navigation = Promise.withResolvers();
    const failure = new Error('request failed');
    let recharge = response(200, {msg: 'recharged'});
    let navigateLater;
    const methods = loadMethods('Abstract.vue', {f6b0: {
        c(payload) {
            assert.equal(this, undefined);
            calls.push(['invoice', plain(payload)]);
            return invoice.promise;
        },
        b(payload) {
            assert.equal(this, undefined);
            calls.push(['recharge', plain(payload)]);
            if (recharge === failure) throw failure;
            return recharge;
        },
    }}, {setTimeout(callback, delay) {
        calls.push(['timer', delay]);
        navigateLater = callback;
    }});
    const page = {
        id: '7', rechargeAmount: '12.50', dialogVisible: true,
        $message: {
            success(msg) { calls.push(['success', msg, page.dialogVisible]); },
            error(msg) { calls.push(['error', msg]); },
        },
        $router: {push(route) {
            assert.equal(this, page.$router);
            calls.push(['push', plain(route), page.dialogVisible]);
            return navigation.promise;
        }},
    };
    const add = methods.addBillHandleClick.call(page);
    assert.deepEqual(calls.splice(0), [['invoice', {uid: '7'}]]);
    invoice.resolve(response(200, {msg: 'created', invoice_id: 42}));
    assert.equal(await add, undefined);
    assert.deepEqual(calls.splice(0), [['success', 'created', true], ['timer', 500]]);
    page.id = '8';
    assert.equal(navigateLater.call({}), undefined);
    assert.deepEqual(calls.splice(0), [['push', {path: '/bill-detail', query: {id: 42, uid: '8'}}, true]]);

    const create = methods.creatBillHandleClick.bind(page);
    assert.equal(await create(), undefined);
    const payload = ['recharge', {uid: 8, amount: '12.50'}];
    assert.deepEqual(calls.splice(0), [payload, ['success', 'recharged', true],
        ['push', {path: '/customer-view/bill', query: {id: '8'}}, false]]);
    navigation.resolve();
    recharge = response('200', {msg: 'denied'});
    page.dialogVisible = true;
    assert.equal(await create(), undefined);
    assert.deepEqual(calls.splice(0), [payload, ['error', 'denied']]);
    recharge = failure;
    await assert.rejects(create(), error => error === failure);
    assert.deepEqual(calls, [payload]);
    assert.equal(page.dialogVisible, true);
});

test('renew submission guards loading, handles confirmation and returns synchronously', async () => {
    const methods = loadMethods(productPage, {});
    const calls = [];
    let confirmation = Promise.withResolvers();
    const failure = new Error('create failed');
    const page = {
        btnLoading: true, renewUseCredit: 1, renewDialogVis: false,
        pageData: {credit: '2', host_data: {amount: '10'}},
        $lang: {balance_less_than_total_amount: 'low', hint: 'hint', confirm: 'yes', cancel: 'no'},
        $confirm(...args) {
            assert.equal(this, page);
            calls.push(plain(args));
            return confirmation.promise;
        },
        createBill() {
            assert.equal(this, page);
            calls.push('create');
            return new Promise(() => {});
        },
    };
    const opened = methods.renewHandleClick.call(page);
    assert.equal(page.renewDialogVis, true);
    assert.equal(await opened, undefined);
    const submit = methods.renewSubmit.bind(page);
    assert.equal(submit(), undefined);
    assert.deepEqual(calls, []);
    page.btnLoading = false;
    assert.equal(submit(), undefined);
    const prompt = ['low', 'hint', {confirmButtonText: 'yes', cancelButtonText: 'no', type: 'warning'}];
    assert.deepEqual(calls.splice(0), [prompt]);
    confirmation.reject(new Error('cancelled'));
    await flush();
    assert.deepEqual(calls, []);
    confirmation = Promise.withResolvers();
    assert.equal(submit(), undefined);
    confirmation.resolve();
    await flush();
    assert.deepEqual(calls.splice(0), [prompt, 'create']);
    page.createBill = () => { throw failure; };
    assert.equal(submit(), undefined);
    await flush();
    assert.deepEqual(calls.splice(0), [prompt]);
    page.pageData.credit = '10';
    assert.throws(submit, error => error === failure);
});

test('renewal dispatches payment or refresh in order and preserves loading on rejection', async () => {
    const calls = [];
    const failure = new Error('renewal request failed');
    let reply = response(200, {msg: 'renewed', data: {invoice_id: 19}});
    let reset;
    const methods = loadMethods(productPage, {'6e81': {f(payload) {
        assert.equal(this, undefined);
        calls.push(['request', plain(payload), page.btnLoading]);
        if (reply === failure) return Promise.reject(failure);
        return reply;
    }}});
    const page = {
        hid: 3, formData: {billingcycle: 'monthly'},
        pageData: {credit: '2', host_data: {amount: '10'}},
        $message: {
            success(msg) { calls.push(['success', msg, page.renewDialogVis]); },
            error(msg) { calls.push(['error', msg]); },
        },
        useCredit(id) {
            assert.equal(this, page);
            calls.push(['credit', id, this.renewDialogVis]);
            return new Promise(() => {});
        },
        markPaid(id) {
            assert.equal(this, page);
            calls.push(['paid', id, this.renewDialogVis]);
            return new Promise(() => {});
        },
        getData() {
            assert.equal(this, page);
            calls.push('refresh');
            return new Promise(() => {});
        },
        scheduleHostAction(callback, delay) {
            assert.equal(this, page);
            calls.push(['timer', delay, this.btnLoading]);
            reset = callback;
        },
    };
    const create = methods.createBill.bind(page);
    const request = ['request', {hostid: 3, billingcycles: 'monthly'}, true];
    const timer = ['timer', 500, true];
    for (const [mode, credit, actions] of [
        [1, '2', [['credit', 19, false], ['paid', 19, false]]],
        [1, '10', [['credit', 19, false]]],
        [2, '2', [['paid', 19, false]]],
        [0, '2', ['refresh']],
    ]) {
        page.renewUseCredit = mode;
        page.pageData.credit = credit;
        page.renewDialogVis = true;
        assert.equal(await create(), undefined);
        assert.deepEqual(calls.splice(0), [request, ['success', 'renewed', true], ...actions, timer]);
        assert.equal(page.btnLoading, true);
        reset.call({});
        assert.equal(page.btnLoading, false);
    }
    reply = response(400, {msg: 'denied'});
    page.renewDialogVis = true;
    assert.equal(await create(), undefined);
    assert.deepEqual(calls.splice(0), [request, ['error', 'denied'], timer]);
    assert.equal(page.renewDialogVis, true);
    reset();
    reply = failure;
    await assert.rejects(create(), error => error === failure);
    assert.deepEqual(calls, [request]);
    assert.equal(page.btnLoading, true);
});

test('credit and mark-paid requests use distinct payloads and success statuses', async () => {
    const calls = [];
    const failure = new Error('payment failed');
    let reply = response(1001, {msg: 'payment'});
    function payment(operation) {
        return function (payload) {
            assert.equal(this, undefined);
            calls.push([operation, plain(payload)]);
            if (reply === failure) throw failure;
            return reply;
        };
    }
    const methods = loadMethods(productPage, {f6b0: {e: payment('credit'), x: payment('paid')}});
    const page = {
        id: '4',
        $message: {success: msg => calls.push(['success', msg]), error: msg => calls.push(['error', msg])},
        getData() {
            assert.equal(this, page);
            calls.push('refresh');
            return new Promise(() => {});
        },
    };
    assert.equal(await methods.useCredit.call(page, 19), undefined);
    assert.equal(await methods.markPaid.call(page, 19), undefined);
    reply = response(200, {msg: 'paid'});
    assert.equal(await methods.markPaid.call(page, 20), undefined);
    reply = failure;
    await assert.rejects(methods.useCredit.call(page, 20), error => error === failure);
    assert.deepEqual(calls, [
        ['credit', {invoiceid: 19, uid: '4'}], ['success', 'payment'], 'refresh',
        ['paid', {ids: 19}], ['error', 'payment'],
        ['paid', {ids: 20}], ['success', 'paid'], 'refresh',
        ['credit', {invoiceid: 20, uid: '4'}],
    ]);
});

test('product actions set the selected loading flag before requesting and reset after handling the response', async () => {
    const calls = [];
    const failure = new Error('product action failed');
    let reply = response(200, {msg: 'done'});
    const flags = () => [page.createLoading, page.unsuspendLoading, page.terminateLoading];
    const methods = loadMethods(productPage, {be12: {i(payload) {
        assert.equal(this, undefined);
        calls.push(['request', plain(payload), flags()]);
        if (reply === failure) return Promise.reject(failure);
        return reply;
    }}});
    const page = {
        hid: 9, createLoading: false, unsuspendLoading: false, terminateLoading: false,
        $message: {
            success: msg => calls.push(['success', msg, flags()]),
            error: msg => calls.push(['error', msg, flags()]),
        },
        getData() {
            assert.equal(this, page);
            calls.push(['refresh', flags()]);
            return new Promise(() => {});
        },
    };
    const run = methods.defaultHandleClick.bind(page);
    assert.equal(await run('create'), undefined);
    assert.deepEqual(flags(), [false, false, false]);
    reply = response(403, {msg: 'denied'});
    assert.equal(await run('unsuspend'), undefined);
    assert.deepEqual(flags(), [false, false, false]);
    reply = failure;
    await assert.rejects(run('terminate'), error => error === failure);
    assert.deepEqual(flags(), [false, false, true]);
    assert.deepEqual(calls, [
        ['request', {id: 9, func: 'create'}, [true, false, false]],
        ['success', 'done', [true, false, false]], ['refresh', [true, false, false]],
        ['request', {id: 9, func: 'unsuspend'}, [false, true, false]],
        ['error', 'denied', [false, true, false]],
        ['request', {id: 9, func: 'terminate'}, [false, false, true]],
    ]);
});

test('billing options preserve response references, error updates and promo ordering', async () => {
    const calls = [];
    const failure = new Error('options failed');
    let reply;
    const methods = loadMethods(productPage, {'6a8e': Object.fromEntries(['f', 'g', 'd'].map(key => [key, function (...args) {
        assert.equal(this, undefined);
        assert.deepEqual(args, []);
        calls.push(key);
        if (reply === failure) return Promise.reject(failure);
        return reply;
    }]))});
    const page = {$message: {error: msg => calls.push(msg)}};
    for (const [method, option, field, api] of [
        ['getProductsList', 'productidOptions', 'client_groups', 'f'],
        ['getGetways', 'paymentOptions', 'gateway', 'd'],
    ]) {
        const options = [];
        reply = response(200, {[field]: options});
        assert.equal(await methods[method].call(page), undefined);
        assert.equal(page[option], options);
        reply = response('200', {msg: 'denied', [field]: []});
        assert.equal(await methods[method].call(page), undefined);
        assert.equal(page[option], options);
        assert.deepEqual(calls.splice(0), [api, api, 'denied']);
    }
    const first = [];
    const second = [{id: 1}];
    reply = response(403, {msg: 'partial', promo_code: {first, second}});
    assert.equal(await methods.getPromo.call(page), undefined);
    assert.deepEqual(Array.from(page.promoidOptions, group => group.promo_codeGroupName), ['second', 'first']);
    assert.equal(page.promoidOptions[0].child, second);
    assert.equal(page.promoidOptions[1].child, first);
    const options = page.promoidOptions;
    reply = failure;
    await assert.rejects(methods.getPromo.call(page), error => error === failure);
    assert.equal(page.promoidOptions, options);
    assert.deepEqual(calls, ['g', 'partial', 'g']);
});
