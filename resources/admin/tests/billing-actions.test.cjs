'use strict';

const assert = require('node:assert/strict');
const {readSource} = require('../tools/source-files.cjs');
const path = require('node:path');
const {test} = require('node:test');
const vm = require('node:vm');

function readView(file) {
    return readSource(path.join(__dirname, '../src/views', file));
}

function loadMethods(file, modules, globals, lifecycle = {}) {
    const source = readView(file);
    assert.doesNotMatch(source, /\bregeneratorRuntime\b/);
    const credit = file === 'Credit/bill-actions.js';
    const view = credit ? readView('Credit.vue') : source;
    const script = view.match(/<script>([\s\S]*?)<\/script>/)[1];
    const factory = vm.runInNewContext(`(${script.replace('export default ', '')})`, {
        __adminRender0() {}, __adminStaticRenderFns0: [],
        __adminRender1() {}, __adminStaticRenderFns1: [],
        window: {zjmf_cw_lang: {}}, localStorage: {getItem: () => '25'},
        AbortController, location: {href: '/admin/'}, ...globals,
    });
    const exports = {};
    const requireModule = id => {
        if (!credit) assert.ok(id !== '96cf' && id !== '1da1', `Unused runtime import: ${id}`);
        return id === '2877' ? {a: component => ({exports: component})} : modules[id] ?? {};
    };
    requireModule.r = () => {};
    factory({}, exports, requireModule);
    lifecycle.beforeDestroy = exports.default.beforeDestroy;
    return credit ? exports.default.components.customerUserCredit.methods : exports.default.methods;
}

const plain = value => JSON.parse(JSON.stringify(value));
const settled = () => new Promise(resolve => setImmediate(resolve));

const bulkActions = [
    ['markPaidHandleClick', 'make_sure_mark_paid', 'p', 'paidLoading'],
    ['markUnpaidHandleClick', 'make_sure_mark_unpaid', 'q'],
    ['markCancelledHandleClick', 'make_sure_mark_cancelled', 'o', 'cancelLoading'],
    ['copyBillHandleClick', 'make_sure_copy', 'l', 'copyLoading'],
    ['deleteOrderHandleClick', 'will_delete_data', 'j', 'deleteLoading'],
];

for (const file of ['Bill.vue', 'BillManagement.vue', 'Credit/bill-actions.js']) {
    const customerBill = file === 'Bill.vue';
    const actions = customerBill ? [...bulkActions, ['deleteBillHandleClick', 'will_delete_data', 'j']] : bulkActions;
    for (const [action, prompt, api, loadingField] of actions) {
        test(`${file} ${action} preserves confirmation, payload, refresh and failures`, async () => {
            const single = action === 'deleteBillHandleClick';
            const loading = customerBill ? undefined : loadingField;
            const events = [];
            let confirmation;
            let request;
            const page = {
                selectedTableDataIds: [],
                $lang: {[prompt]: 'approve', hint: 'hint', confirm: 'yes', cancel: 'no', select_operate_data: 'select'},
                $confirm(...args) {
                    assert.equal(this, page);
                    events.push(['confirm', ...plain(args)]);
                    confirmation = Promise.withResolvers();
                    return confirmation.promise;
                },
                $message: {
                    success: msg => events.push(['success', msg, page[loading]]),
                    warning: msg => events.push(['warning', msg, page[loading]]),
                },
                getData() {
                    events.push(['refresh', this === page, this[loading]]);
                    return Promise.withResolvers().promise;
                },
            };
            if (loading) page[loading] = false;
            const methods = loadMethods(file, {8879: {[api](params) {
                events.push(['request', this, plain(params), page[loading]]);
                request = Promise.withResolvers();
                return request.promise;
            }}});
            const click = () => methods[action].call(page, 7);
            if (!single) {
                assert.equal(click(), undefined);
                assert.deepEqual(events.splice(0), [['warning', 'select', page[loading]]]);
            }

            const confirm = ['confirm', 'approve', 'hint', {confirmButtonText: 'yes', cancelButtonText: 'no', type: 'warning'}];
            page.selectedTableDataIds = [1];
            assert.equal(click(), undefined);
            assert.deepEqual(events.splice(0), [confirm]);
            if (file !== 'Credit/bill-actions.js') {
                click();
                assert.deepEqual(events, []);
            }
            confirmation.reject(new Error('cancel'));
            await settled();
            assert.deepEqual(events, []);
            if (loading) assert.equal(page[loading], false);

            for (const status of [200, '200', null]) {
                page.selectedTableDataIds = [1];
                assert.equal(click(), undefined);
                assert.deepEqual(events.splice(0), [confirm]);
                page.selectedTableDataIds = [3, 5];
                confirmation.resolve();
                await settled();
                const pending = loading ? true : undefined;
                assert.deepEqual(events.splice(0), [['request', undefined, {ids: single ? [7] : file === 'Credit/bill-actions.js' ? [3, 5] : [1]}, pending]]);
                if (file !== 'Credit/bill-actions.js') {
                    click();
                    assert.deepEqual(events, []);
                }
                if (status === null) {
                    request.reject(new Error('offline'));
                } else {
                    request.resolve({data: {status, msg: 'result'}});
                }
                await settled();
                const expected = [];
                if (status === 200) expected.push(['refresh', true, pending], ['success', 'result', pending]);
                if (status === '200') expected.push(['warning', 'result', pending]);
                assert.deepEqual(events.splice(0), expected);
                if (loading) assert.equal(page[loading], file === 'Credit/bill-actions.js' && status === null);
            }
        });
    }
}

for (const file of ['Bill.vue', 'BillManagement.vue']) {
    test(`${file} search options keep their assignment order and failure handling`, async () => {
        const events = [];
        const data = {status: '200', msg: 'denied', type_arr: {product: 'Product'},
            user: [], salelist: [], gateway: [], invoice_payment_status: {}};
        const failure = new Error('offline');
        const methods = loadMethods(file, {8879: {x(...args) {
            assert.equal(this, undefined);
            assert.equal(args[0], undefined);
            assert.equal(args[1].signal.aborted, false);
            if (data.status === failure) return Promise.reject(failure);
            return {data};
        }}});
        const page = new Proxy({$lang: {request_failed: 'offline'}, $message: {error: msg => events.push(['error', msg])}}, {
            set(target, key, value) {
                events.push([key, value]);
                return Reflect.set(target, key, value);
            },
        });
        const search = () => methods.searchPage.call(page);
        assert.equal(await search(), undefined);
        assert.deepEqual(events.splice(0), file === 'Bill.vue' ? [['error', 'denied']] : []);
        data.status = 200;
        assert.equal(await search(), undefined);
        const expected = [['usernameOptions', data.user], ['paymentOptions', data.gateway],
            ['pay_statusOptions', data.invoice_payment_status]];
        if (file === 'BillManagement.vue') {
            expected.unshift(['typeOptions', [{name: 'Product', value: 'product'}]]);
            expected.splice(2, 0, ['saleOptions', data.salelist]);
        }
        assert.deepEqual(plain(events.splice(0)), expected);
        data.status = failure;
        await search();
        assert.deepEqual(events, [['error', 'offline']]);
    });
}

test('Bill creates an invoice and routes after the 500 ms delay', async () => {
    const events = [];
    let timer;
    const page = {
        id: 12,
        $message: {success: msg => events.push(['success', msg])},
        $router: {push(route) {
            assert.equal(this, page.$router);
            events.push(['route', plain(route)]);
        }},
    };
    const methods = loadMethods('Bill.vue', {f6b0: {c(params) {
        assert.equal(this, undefined);
        events.push(['create', plain(params)]);
        return {data: {status: 200, msg: 'created', invoice_id: 93}};
    }}}, {setTimeout(callback, delay) {
        events.push(['timer', delay]);
        timer = callback;
    }});
    assert.equal(await methods.newBillHandleClick.call(page), undefined);
    assert.deepEqual(events.splice(0), [['create', {uid: 12}], ['success', 'created'], ['timer', 500]]);
    page.id = 13;
    timer();
    assert.deepEqual(events, [['route', {path: '/bill-detail', query: {id: 93, uid: 13}}]]);
});

test('Bill combine preview and submit preserve return values, loading and refresh order', async () => {
    const events = [];
    const failed = new Error('offline');
    const invoices = [{id: 7}];
    let previewStatus = 403;
    let submitResponse = {status: 403, msg: 'denied'};
    let submitAttempts = 0;
    const page = {
        id: 12, invoiceIds: [7], combineDialogVis: true, btnLoading: false, combineLoading: false,
        $message: {
            success: msg => events.push(['success', msg, page.combineDialogVis, page.combineLoading]),
            error: msg => events.push(['error', msg, page.combineDialogVis, page.combineLoading]),
        },
        getData() {
            assert.equal(this, page);
            events.push(['refresh', this.combineDialogVis, this.combineLoading]);
            return Promise.withResolvers().promise;
        },
    };
    const methods = loadMethods('Bill.vue', {f6b0: {
        p(params) {
            assert.equal(this, undefined);
            assert.deepEqual(plain(params.ids), page.invoiceIds);
            assert.equal(params.uid, 12);
            return {data: {status: previewStatus, data: invoices}};
        },
        j(params) {
            submitAttempts++;
            assert.equal(this, undefined);
            assert.equal(params.ids, page.invoiceIds);
            assert.equal(params.uid, 12);
            assert.equal(page.combineLoading, true);
            if (submitResponse === failed) throw failed;
            return Promise.resolve(submitResponse).then(data => ({data}));
        },
    }});
    assert.equal(await methods.getCombineInvoices.call(page), false);
    previewStatus = 200;
    assert.equal(await methods.getCombineInvoices.call(page), undefined);
    assert.equal(page.combineInvoice, invoices);
    assert.equal(await methods.combineSubmit.call(page), undefined);
    assert.deepEqual(events.splice(0), [['error', 'denied', true, false]]);
    submitResponse = {status: 200, msg: 'merged'};
    assert.equal(await methods.combineSubmit.call(page), undefined);
    assert.deepEqual(events.splice(0), [['success', 'merged', false, false], ['refresh', false, false]]);
    submitResponse = failed;
    await assert.rejects(methods.combineSubmit.call(page), error => error === failed);
    assert.equal(page.combineLoading, false);
    assert.deepEqual(events, []);

    const request = Promise.withResolvers();
    submitResponse = request.promise;
    const pending = methods.combineSubmit.call(page);
    const attemptsBeforeRepeatedClick = submitAttempts;
    await methods.combineSubmit.call(page);
    assert.equal(page.combineLoading, true);
    assert.equal(submitAttempts, attemptsBeforeRepeatedClick);
    request.resolve({status: 200, msg: 'retried'});
    await pending;
    assert.equal(page.combineLoading, false);
});

test('BillManagement uses distinct advanced search payloads and replaces the latest route', async () => {
    const calls = [];
    const list = [{id: 7}];
    const results = {data: list, count: 10, income: [], price: '12.5', totalprice: '0'};
    let request;
    const methods = loadMethods('BillManagement.vue', {dd77: {a(params) {
        assert.equal(this, undefined);
        calls.push(['request', plain(params)]);
        request = Promise.withResolvers();
        return request.promise;
    }}});
    const page = {
        search: {page: 1}, btnLoading: true,
        $route: {query: {type: 'Invoices', page: '3', request_time: 1}},
        $urlUpdate(search, href, query) {
            assert.equal(this, page);
            assert.equal(search, this.search);
            assert.equal(href, '/admin/');
            assert.equal(query, this.$route.query);
            calls.push(['url']);
        },
        $router: {replace(route) {
            assert.equal(this, page.$router);
            calls.push(['replace', plain(route), page.billTableData, page.vuexTotal, page.btnLoading]);
            return Promise.withResolvers().promise;
        }},
    };

    const getData = methods.getData.call(page);
    assert.deepEqual(calls.splice(0), [['url'], ['request', {page: '3', request_time: 1, table: 'Invoices', limit: 25}]]);
    assert.equal(page.search.page, '3');
    assert.equal(page.adPageFlag, true);
    assert.equal(page.tableLoading, true);
    request.resolve({data: results});
    assert.equal(await getData, undefined);
    assert.equal(page.billTableData, list);
    assert.equal(page.vuexTotal, 10);
    assert.equal(page.incomeArr, results.income);
    assert.equal(page.price, '12.50');
    assert.equal(page.totalPrice, '0.00');
    assert.equal(page.tableLoading, false);
    assert.equal(page.btnLoading, false);

    const adSearch = methods.adSearch.call(page, 4);
    assert.deepEqual(calls.splice(0), [['request', {type: 'Invoices', page: 4, request_time: 1, table: 'Invoices', limit: 25}]]);
    page.$route.query = {type: 'New', request_time: 2};
    request.resolve({data: results});
    assert.equal(await adSearch, undefined);
    assert.deepEqual(calls, [['replace', {query: {type: 'New', page: 4}}, list, 10, true]]);
    assert.equal(page.$route.query.request_time, 2);
});

test('BillManagement consumes the cached search before issuing a normal request', async () => {
    const events = [];
    const failure = new Error('offline');
    let status = 200;
    const results = {page: {total: 3}, data: [{id: 1}], income: [], price: 12, totalprice: 0};
    const methods = loadMethods('BillManagement.vue', {8879: {f(search) {
        assert.equal(this, undefined);
        assert.notEqual(search, page.search);
        assert.deepEqual({...search}, {username: undefined, payment: 'card', status: undefined,
            total_small: undefined, total_big: undefined, create_time: [], due_time: undefined,
            paid_time: undefined, invoice_id: undefined});
        assert.equal(page.tableLoading, true);
        assert.equal(page.billTableData.length, 0);
        events.push(['request']);
        if (status === failure) return Promise.reject(failure);
        return {data: {status, ...results}};
    }}});
    const cached = [{id: 8}];
    const page = {
        first: true, btnLoading: true, $route: {query: {}},
        $lang: {request_failed: 'offline'}, $message: {error: msg => events.push(msg)},
        search: {username: '', payment: 'card', status: false, total_small: 0, create_time: []},
        $urlUpdate() { events.push(['url', this.search.username]); },
        $store: {state: {adFlag: true, searchObj: {count: 1, data: cached, price: 0}}, commit(...args) {
            assert.equal(page.first, false);
            events.push(args);
        }},
    };
    const getData = () => methods.getData.call(page);
    assert.equal(await getData(), undefined);
    assert.deepEqual(events.splice(0), [['url', ''], ['setAdFlag', false]]);
    assert.equal(page.billTableData, cached);
    assert.equal(page.vuexTotal, 1);
    assert.equal(page.btnLoading, false);
    assert.equal(await getData(), undefined);
    assert.deepEqual(events.splice(0), [['url', ''], ['request']]);
    assert.equal(page.billTableData, results.data);
    assert.equal(page.total, 3);
    assert.equal(page.btnLoading, false);
    assert.equal(page.tableLoading, false);
    status = '200';
    assert.equal(await getData(), undefined);
    assert.equal(page.billTableData.length, 0);
    assert.equal(page.tableLoading, false);
    status = failure;
    await getData();
    assert.equal(events.at(-1), 'offline');
    assert.equal(page.tableLoading, false);
});

test('BillManagement lookup clears suggestions when requests fail and supports pagination', async () => {
    const failure = new Error('offline');
    const methods = loadMethods('BillManagement.vue', {af9c: {f(query) {
        assert.equal(this, undefined);
        if (query === 'offline') throw failure;
        if (query === 'denied') return {data: {status: 403, msg: 'denied'}};
        return {data: {status: 200, data: []}};
    }}});
    const messages = [];
    const page = {
        search: {}, $lang: {no_relevant_data_could_be_found: 'empty', request_failed: 'offline'},
        $message: {error: msg => messages.push(msg)},
        getData() {
            assert.equal(this, page);
            return Promise.withResolvers().promise;
        },
    };
    const lookup = methods.querySearchAsync.bind(page);
    assert.equal(await lookup('', function (rows) {
        assert.equal(this, undefined);
        assert.deepEqual(plain(rows), [{username: 'empty', type: 'notFound'}]);
        return 'ignored';
    }), undefined);
    assert.equal(await lookup('denied', rows => assert.deepEqual(plain(rows), [])), undefined);
    assert.deepEqual(messages, ['denied']);
    await lookup('offline', rows => assert.deepEqual(plain(rows), []));
    assert.deepEqual(messages, ['denied', 'offline']);
    assert.equal(await methods.handleSizeChange.call(page, 25), undefined);
    assert.equal(await methods.handleCurrentChange.call(page, 2), undefined);
    assert.deepEqual(page.search, {limit: 25, page: 2});
    page.getData = () => { throw failure; };
    await assert.rejects(methods.handleCurrentChange.call(page, 3), error => error === failure);
});

test('partially refunded bills retain their original status and show the refund amount on all admin bill pages', () => {
    const {compileToFunctions} = require('vue-template-compiler');
    const Vue = require('vue');
    const bill = {status: 'Paid', refunded_amount: '10.20', partially_refunded: true};
    const original = {name: '已支付', color: '#67C23A'};

    for (const [file, section, state] of [
        ['Bill.vue', /<el-table-column prop="status"[\s\S]*?<template slot-scope="[^"]+">([\s\S]*?)<\/template>/,
            {a: bill, invoice_status: {Paid: original}}],
        ['BillManagement.vue', /<el-table-column prop="status"[\s\S]*?<template slot-scope="[^"]+">([\s\S]*?)<\/template>/,
            {t: {row: {...bill, status: original}}}],
        ['BillDetail.vue', /<el-col v-if="updateInfo"[^>]*>([\s\S]*?<div v-if="billInfo\.partially_refunded[^\n]+)/,
            {billInfo: {...bill, status_zh: original}}],
    ]) {
        const content = readView(file).match(section)[1];
        const page = new Vue({data: () => state, ...compileToFunctions(`<div>${content}</div>`)});
        const row = state.a || state.t?.row || state.billInfo;
        const text = () => page._render().children.flatMap(child => child.children || [])
            .map(child => child.text.trim());
        assert.deepEqual(text(), ['已支付', '部分退款 10.20'], file);
        row.partially_refunded = false;
        assert.deepEqual(text(), ['已支付'], file);
        row.partially_refunded = undefined;
        assert.deepEqual(text(), ['已支付'], file);
    }
});


for (const file of ['Bill.vue', 'BillManagement.vue']) {
    test(`${file} ignores superseded and destroyed queries and recovers after failure`, async () => {
        const requests = [];
        const messages = [];
        const lifecycle = {};
        const respond = (params, {signal}) => {
            const pending = Promise.withResolvers();
            requests.push({params, signal, ...pending});
            return pending.promise;
        };
        const methods = loadMethods(file, {f6b0: {k: respond}, 8879: {f: respond}}, {
            history: {replaceState() {}},
        }, lifecycle);
        const page = {
            search: {page: 1}, OriginalSearch: true,
            $route: {query: {}}, $router: {resolve: () => ({href: '/'})},
            $urlUpdate() {}, $store: {state: {billList: {}}, commit() {}},
            $lang: {request_failed: 'offline'}, $message: {error: msg => messages.push(msg)},
        };
        const rows = () => page.billList || page.billTableData;
        const result = id => ({data: {status: 200, invocies: [{id}], data: [{id}], page: {total: 1}}});
        const first = methods.getData.call(page);
        page.search.page = 2;
        const second = methods.getData.call(page);
        assert.equal(requests[0].signal.aborted, true);
        assert.equal(requests[0].params.page, 1);
        requests[0].resolve(result(1));
        await first;
        assert.equal(page.tableLoading, true);
        requests[1].resolve(result(2));
        await second;
        assert.equal(rows()[0].id, 2);
        assert.equal(page.tableLoading, false);

        const failed = methods.getData.call(page);
        requests[2].reject(new Error('transport failure'));
        await failed;
        assert.deepEqual(messages, ['offline']);
        assert.equal(page.tableLoading, false);
        assert.equal(page.btnLoading, false);
        const retry = methods.getData.call(page);
        requests[3].resolve(result(3));
        await retry;
        assert.equal(rows()[0].id, 3);

        const destroyed = methods.getData.call(page);
        lifecycle.beforeDestroy.call(page);
        assert.equal(requests[4].signal.aborted, true);
        requests[4].resolve(result(4));
        await destroyed;
        assert.notEqual(rows()?.[0]?.id, 4);
        assert.deepEqual(messages, ['offline']);
    });
}
