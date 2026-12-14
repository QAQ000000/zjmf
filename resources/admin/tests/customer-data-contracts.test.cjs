const assert = require('node:assert/strict');
const {readSource} = require('../tools/source-files.cjs');
const {webcrypto} = require('node:crypto');
const {readFileSync} = require('node:fs');
const path = require('node:path');
const {test} = require('node:test');
const vm = require('node:vm');
const asyncToGenerator = require('@babel/runtime/helpers/asyncToGenerator');
const regeneratorRuntime = require('regenerator-runtime');
const moment = require('moment');
const {parseComponent} = require('vue-template-compiler');

const settled = () => new Promise(resolve => setImmediate(resolve));
const plain = object => JSON.parse(JSON.stringify(object));
const response = fields => ({data: {status: 200, ...fields}});

function mount(name, services, props = {}) {
    const externalScript = name.endsWith('.js');
    const file = readSource(path.join(__dirname, '../src/views', externalScript ? name : name + '.vue'));
    const source = externalScript ? file : parseComponent(file).script.content;
    const history = {state: {key: 'fixture'}, replaceState(state, title, href) {
        assert.equal(state, this.state);
        this.href = href;
    }};
    const globals = {
        AbortController,
        __adminRender0() {}, __adminStaticRenderFns0: [], regeneratorRuntime,
        __adminRender1() {}, __adminStaticRenderFns1: [],
        document: {getElementsByTagName: () => [{style: {}}]},
        window: {zjmf_cw_lang: {}, document: {body: {clientWidth: 1440}}, crypto: {
            getRandomValues: webcrypto.getRandomValues.bind(webcrypto),
        }},
        localStorage: {getItem: () => '10'}, location: {href: '/admin/#/fixture?id=7'}, history,
    };
    const loadFactory = script => vm.runInNewContext('(' + script.replace('export default ', '') + ')', globals);
    const factory = loadFactory(source);
    const modules = {
        '1da1': {a: asyncToGenerator}, '2877': {a: options => ({exports: options})},
        ade3: {a: (object, key, value) => Object.assign(object, {[key]: value})},
        ...services,
    };
    const imports = id => {
        if (!modules[id] && name === 'BillDetail' && ['bill-detail-queries', 'bill-detail-actions'].includes(id)) {
            const module = {exports: {}};
            loadFactory(readFileSync(path.join(__dirname, '../src/factories', id + '.js'), 'utf8'))(module, module.exports, imports);
            modules[id] = module.exports;
        }
        return modules[id] || {};
    };
    imports.r = () => {};
    imports.n = module => () => module;
    const exports = {};
    factory({exports}, exports, imports);
    const component = externalScript ? exports.a : exports.default;
    const page = {
        $lang: {request_failed: 'Request failed'},
        $message: {error: assert.fail}, $route: {path: '/customer-view/bill', query: {id: '7'}},
        $router: {resolve({path, query}) {
            return {href: '/admin/#' + path + '?' + new URLSearchParams(query)};
        }},
        $urlUpdate() {}, $moment: (value) => moment(value ?? '2026-04-01'),
        ...props,
    };
    Object.assign(page, component.data.call(page));
    for (const [name, method] of Object.entries(component.methods)) page[name] = method.bind(page);
    for (const [name, get] of Object.entries(component.computed || {})) Object.defineProperty(page, name, {get: get.bind(page)});
    return {page, component, history};
}

test('the customer view and its header share the concurrent customer-info request', async () => {
    const requests = [];
    let finish;
    const {page, component} = mount('CustomerView', {
        f6b0: {q(params) {
            requests.push(plain(params));
            return new Promise(resolve => { finish = resolve; });
        }},
    });
    page.id = '7';
    const loadView = page.getCustomerInfo();
    const loadHeader = component.components.Flag.methods.forcedRefresh.call({
        $route: {query: {id: '7'}},
    });
    assert.deepEqual(requests, [{uid: '7'}]);
    finish({data: null});
    await Promise.all([loadView, loadHeader]);
});

test('customer product queries preserve both currencies and the ID sort contract', async () => {
    for (const query of [{currency_id: '2'}, {currencyId: '2'}]) {
        const calls = [];
        const {page} = mount('ProductList', {f6b0: {
            async v(params) { calls.push(plain(params)); return response({hosts: [], total: 0}); },
        }}, {$route: {query: {id: '7', ...query}}});
        page.sortChange({prop: 'hid', order: 'ascending'});
        await settled();
        assert.deepEqual(calls, [{uid: '7', currency: '2', order: 'hid', sort: 'asc', limit: 10, page: 1}]);
    }
});

test('bill upper bounds alone reach the endpoint and both loading flags are released after failures', async () => {
    const calls = [];
    const errors = [];
    const results = [
        () => response({status: 400, msg: 'Invalid filter'}),
        () => { throw new Error('Fixture transport failure'); },
        () => response({invocies: [{id: 11}], count: 1, invoice_status: {}}),
    ];
    const {page} = mount('Bill', {f6b0: {
        async k(params) { calls.push(plain(params)); return results.shift()(); },
    }}, {$store: {state: {billList: {}}}, $message: {error: message => errors.push(message)}});
    page.search.subtotal_big = 20;
    for (let attempt = 0; attempt < 3; attempt += 1) {
        const loaded = page.getData();
        assert.equal(page.tableLoading, true);
        assert.equal(page.btnLoading, true);
        await loaded;
        assert.equal(page.tableLoading, false);
        assert.equal(page.btnLoading, false);
    }
    assert.equal(calls.length, 3);
    for (const params of calls) {
        assert.equal(params.subtotal_small, undefined);
        assert.equal(params.subtotal_big, 20);
    }
    assert.deepEqual(errors, ['Invalid filter', 'Request failed']);
    assert.deepEqual(plain(page.billList), [{id: 11}]);
});

for (const flow of [
    {method: 'searchFlow', route: 'transactions', name: 'Transactions', filter: 'hid', module: '19d6', call: 'g', storeKey: 'flowList', mutation: 'setFlow', data: {data: [{id: 12}], page: {total: 11}, count: {}}, load: 'getTableData', rows: 'tableData'},
    {method: 'searchBill', route: 'bill', name: 'Bill', filter: 'hid', module: 'f6b0', call: 'k', storeKey: 'billList', mutation: 'setBill', data: {invocies: [{id: 12}], count: 11, invoice_status: {}}, load: 'getData', rows: 'billList'},
    {method: 'searchWork', route: 'tickets', name: 'Tickets', filter: 'hostid', module: 'f6b0', call: 'g', storeKey: 'workList', mutation: 'setWorkOrder', data: {data: {ticket_data: [{id: 12}], meta: {total: 11}}}, load: 'getTableData', rows: 'tableData'},
]) {
    test(flow.name + ' uses the same host-scoped endpoint for the first page and subsequent requests', async () => {
        const calls = [];
        const routes = [];
        const request = async params => {
            calls.push(plain(params));
            return response(flow.data);
        };
        const store = {
            state: {[flow.storeKey]: {stale: true}},
            commit(mutation, value) {
                assert.equal(mutation, flow.mutation);
                this.state[flow.storeKey] = value;
            },
        };
        const {page: details} = mount('CustomerProductInnerpage.script.js', {}, {
            $store: store, $router: {push: route => routes.push(plain(route))},
        });
        details.hid = 42;
        await details[flow.method]();
        assert.deepEqual(plain(store.state[flow.storeKey]), {});
        assert.deepEqual(calls, []);
        assert.deepEqual(routes, [{name: flow.route, query: {id: '7', [flow.filter]: 42}}]);

        const {page, component, history} = mount(flow.name, {
            [flow.module]: {[flow.call]: request},
            '8879': {x: async () => response({})},
        }, {
            $route: {path: '/customer-view/' + flow.route, query: routes[0].query}, $store: store,
        });
        component.created.call(page);
        await settled();
        assert.deepEqual(plain(store.state[flow.storeKey]), {});
        assert.deepEqual(plain(page[flow.rows]), [{id: 12}]);
        assert.equal(calls.length, 1);
        assert.equal(calls[0][flow.filter], 42);
        assert.equal(calls[0].page, 1);
        assert.equal(calls[0].limit, 10);

        page.search.page = 2;
        if (page.handleCurrentChange) page.handleCurrentChange();
        else await page[flow.load]();
        await settled();
        assert.equal(calls[1][flow.filter], 42);
        assert.equal(calls[1].uid, 7);
        assert.equal(calls[1].page, 2);

        if (flow.name === 'Bill') {
            page.clearSearchHandleClick();
            page.search.subtotal_small = 0;
            page.search.subtotal_big = 20;
            page.search.lineitem_desc = 'A & B';
            await page.getData();
            assert.equal(calls[2].hid, 42);
            assert.equal(calls[2].subtotal_big, 20);
            const [routePath, search] = history.href.split('#')[1].split('?');
            const refreshedQuery = Object.fromEntries(new URLSearchParams(search));
            assert.equal(routePath, '/customer-view/bill');
            assert.equal(refreshedQuery.id, '7');
            assert.equal(refreshedQuery.hid, '42');
            assert.equal(refreshedQuery.subtotal_small, '0');
            assert.equal(refreshedQuery.lineitem_desc, 'A & B');

            const reload = mount('Bill', {
                f6b0: {k: request},
                '8879': {x: async () => response({})},
            }, {$route: {path: routePath, query: refreshedQuery}, $store: store});
            reload.component.created.call(reload.page);
            await settled();
            assert.equal(calls[3].uid, 7);
            assert.equal(calls[3].hid, '42');
            assert.equal(calls[3].subtotal_small, 0);
            assert.equal(calls[3].subtotal_big, 20);
            assert.equal(calls[3].lineitem_desc, 'A & B');
        }
        if (flow.name === 'Tickets') {
            page.changeSort({prop: 'last_replay', order: 'descending'});
            await settled();
            assert.equal(calls[2].order, 'last_replay');
            assert.equal(calls[2].hostid, 42);
        }
    });
}

test('product income keeps historical year selections when querying and paging', async () => {
    const calls = [];
    const years = [{value: 2025, label: '2025'}, {value: 2026, label: '2026'}];
    const {page} = mount('ProductRevenue', {'48fb': {
        async c(query) { calls.push(plain(query)); return response({years, groups_count: 2, data: []}); },
    }});
    await page.getProduct();
    assert.equal(page.query.year, 2026);
    assert.equal(page.monthOptions.length, 4);
    page.query.year = 2025;
    await page.getProduct();
    page.currentChange(2);
    await settled();
    assert.equal(page.query.year, 2025);
    assert.equal(calls[1].year, 2025);
    assert.equal(calls[2].year, 2025);
    assert.equal(calls[2].page, 2);
});

test('editing a contract name saves its existing reminder setting', async () => {
    const submissions = [];
    const message = () => {};
    message.error = assert.fail;
    const {page, component} = mount('AddContract', {f32a: {
        async f() {
            return response({data: {
                contract: {name: 'Existing', notes: '2', product_id: [], content: '<p>Contract</p>'},
                contract_args: [{}, {}], products: [],
            }});
        },
        async e(id, form) { submissions.push({id, form: plain(form)}); return response({}); },
    }}, {
        $valIsNull: value => value == null, $safeEditorHtml: value => value,
        $refs: {form: {validate: callback => callback(true)}},
        $message: message, $router: {push() {}},
    });
    await component.created.call(page);
    assert.equal(page.addContractForm.notes, 2);
    page.addContractForm.name = 'Edited';
    page.handleSubmitContract('form');
    await settled();
    assert.equal(submissions[0].form.notes, 2);
    assert.equal(submissions[0].form.name, 'Edited');
});

test('leaving a bill during initial reads handles cancellations while other failures remain visible', async () => {
    const errors = [], started = [];
    const {page, component} = mount('BillDetail', {}, {$message: {error: message => errors.push(message)}});
    for (const name of ['getBilldSummary', 'getEmailList', 'getGetways', 'optionPage', 'getLogListData']) {
        page[name] = async () => {
            started.push(name);
            if (name === 'getEmailList') throw new Error('Actual transport failure');
            throw {__CANCEL__: true, message: '路由跳转取消请求'};
        };
    }
    await component.created.call(page);
    assert.equal(started.length, 5);
    assert.deepEqual(errors, ['Request failed']);
});

test('manual bill payments default to an available gateway and tolerate an empty list', async () => {
    let gateway = [];
    const {page} = mount('BillDetail', {
        '8879': {d: async () => response({surplus: '13.40', gateway: []})},
        '6a8e': {d: async () => response({gateway})},
    });
    page.getLogListData = () => {};
    page.billInfo.surplus = '13.40';
    page.optionsFormData.create_time = moment('2026-04-01T12:30:00Z');
    page.rzClick();
    assert.equal(page.newPayRules.pay_time[0].type, 'number');
    assert.equal(page.newPayFormData.pay_time, Date.parse('2026-04-01T12:30:00Z'));
    await page.getGetways();
    await page.addpayPage();
    assert.equal(page.newPayFormData.gateway, '');
    assert.equal(page.newPayFormData.amount, 13.40);

    gateway = [{name: 'first', title: 'First gateway'}, {name: 'second', title: 'Second gateway'}];
    await page.getGetways();
    assert.equal(page.newPayFormData.gateway, 'first');
    page.newPayFormData.gateway = 'second';
    page.rzClick();
    await page.addpayPage();
    assert.equal(page.newPayFormData.gateway, 'second');
});

test('manual payment retains typed amount during summary and addpay-page refreshes, including a zero bill', async () => {
    let summary;
    const {page} = mount('BillDetail', {
        '8879': {
            g: () => new Promise(resolve => { summary = resolve; }),
            d: async () => response({surplus: '0.00'}),
        },
    });
    page.getLogListData = () => {};
    page.billInfo.surplus = '0.00';
    page.rzClick();
    assert.equal(page.newPayFormData.amount, undefined);
    page.newPayFormData.amount = '12.34';
    let validation;
    page.validateManualPaymentAmount('12.34', error => { validation = error; });
    assert.match(validation.message, /无待入账金额/);
    assert.equal(page.newPayFormData.amount, '12.34');
    const loaded = page.getBilldSummary();
    summary(response({invoices: {surplus: '0.00', create_time: 1, due_time: 1, uid: 2}, invoice_items: [], accounts: []}));
    await loaded;
    await page.addpayPage();
    assert.equal(page.newPayFormData.amount, '12.34');
    page.manualPosting = false;
    page.billInfo.surplus = '20.00';
    page.rzClick();
    assert.equal(page.newPayFormData.amount, 20);
});

test('manual confirmation keeps amount and dialog after rejection and transport errors, blocks repeat submit and snapshots payload', async () => {
    const sent = [], errors = [];
    let release;
    const {page} = mount('BillDetail', {'8879': {c: form => {
        sent.push(form);
        return new Promise(resolve => { release = resolve; });
    }}}, {$message: {error: message => errors.push(message), success() {}}});
    page.$refs = {newPayForm: {validate: async () => true, resetFields() {}}};
    page.billInfo.surplus = '20.00';page.rzClick();page.newPayFormData.amount = '12.34';
    page.getBilldSummary = () => {};page.getLogListData = () => {};
    const posted = page.newPayHandleClick();await settled();
    await page.newPayHandleClick();assert.equal(sent.length, 1);
    assert.equal(sent[0].amount, '12.34');assert.notEqual(sent[0], page.newPayFormData);
    release(response({status: 400, msg: '余额已变化'}));await posted;
    assert.equal(page.manualPosting, true);assert.equal(page.newPayFormData.amount, '12.34');assert.equal(page.tabBtnLoading, false);
    const retry = page.newPayHandleClick();await settled();
    release(response({status: 200, msg: '已入账'}));await retry;
    assert.equal(sent[1].amount, '12.34');assert.equal(page.manualPosting, false);assert.equal(page.tabBtnLoading, false);
    assert.deepEqual(errors, ['余额已变化']);
});

test('manual validation and transport failures preserve the draft and release submission loading', async () => {
    let valid = false, requests = 0;
    const {page} = mount('BillDetail', {'8879': {c: async () => {requests++;throw new Error('synthetic transport');}}}, {$message: {error() {}}});
    page.$refs = {newPayForm: {validate: () => valid ? Promise.resolve(true) : Promise.reject({amount: 'invalid'})}};
    page.billInfo.surplus = '20.00';page.rzClick();page.newPayFormData.amount = '12.34';
    await page.newPayHandleClick();assert.equal(requests,0);assert.equal(page.tabBtnLoading,false);
    valid = true;await page.newPayHandleClick();assert.equal(requests,1);
    assert.equal(page.newPayFormData.amount,'12.34');assert.equal(page.manualPosting,true);assert.equal(page.tabBtnLoading,false);
    for (const value of [0, -1, 'bad', 'Infinity', '21']) {
        let error;page.validateManualPaymentAmount(value, result => {error=result;});assert.ok(error);
    }
    let error;page.validateManualPaymentAmount('12.34', result => {error=result;});assert.equal(error,undefined);
});

test('refund retries the same operation after transport failure and refreshes the bill', async () => {
    const sent = [], errors = [], refreshed = [];
    let reject;
    const {page} = mount('BillDetail', {'8879': {u: form => {
        sent.push(form);
        if (sent.length === 1) return new Promise((_, fail) => { reject = fail; });
        return Promise.resolve(response({msg: 'Refunded'}));
    }}}, {$message: {error: message => errors.push(message), success() {}}});
    page.$refs = {refundForm: {resetFields() {}}};
    for (const name of ['getBilldSummary', 'getLogListData', 'optionPage']) {
        page[name] = async () => {
            refreshed.push(name);
            if (name === 'optionPage') throw new Error('Refresh failed');
        };
    }
    page.refund({id: 24, diff_amount: 10});
    const pending = page.refundHandleClick();
    assert.equal(page.tabBtnLoading, true);
    await page.refundHandleClick();
    page.closeRefund();
    assert.equal(sent.length, 1);
    assert.equal(page.refundShow, true);
    assert.match(sent[0].request_id, /^[a-f0-9]{32}$/);
    reject(new Error('Refund response lost'));
    await pending;
    assert.equal(page.tabBtnLoading, false);
    assert.equal(page.refundShow, true);
    assert.equal(page.refundFormData.amount, 10);
    assert.deepEqual(refreshed, ['getBilldSummary', 'getLogListData', 'optionPage']);
    assert.deepEqual(errors, ['Request failed']);
    await page.refundHandleClick();
    assert.deepEqual(sent[1], sent[0]);
    assert.equal(page.refundShow, false);
    assert.equal(page.tabBtnLoading, false);
    page.refund({id: 24, diff_amount: 10});
    await page.refundHandleClick();
    assert.notEqual(sent[2].request_id, sent[1].request_id);
});

test('editing a rejected refund or reopening after cancel creates a new request ID', async () => {
    const sent = [], errors = [];
    const {page} = mount('BillDetail', {'8879': {u: async form => {
        sent.push(form);
        return response({status: 400, msg: 'Refund rejected'});
    }}}, {$message: {error: message => errors.push(message)}});
    page.getBilldSummary = page.getLogListData = page.optionPage = () => {};
    page.refund({id: 24, diff_amount: 10});
    await page.refundHandleClick();
    assert.equal(page.refundShow, true);
    page.refundFormData.amount = 5;
    await page.refundHandleClick();
    assert.equal(sent[1].amount, 5);
    assert.notEqual(sent[1].request_id, sent[0].request_id);
    page.closeRefund();
    page.refund({id: 24, diff_amount: 5});
    await page.refundHandleClick();
    assert.notEqual(sent[2].request_id, sent[1].request_id);
    assert.deepEqual(errors, Array(3).fill('Refund rejected'));
});

for (const [apiMethod, action, open, amount, dialog] of [
    ['b', 'addPayInvoice', page => page.showPayModal('余额'), 'addPayAmount', 'payShow'],
    ['k', 'deletePay', page => page.refund({id: 0, diff_amount: 10}), 'deletePayAmount', 'refundDelShow'],
]) {
    test(`wallet ${action} reuses its request after a lost response`, async () => {
        const sent = [];
        const {page} = mount('BillDetail', {'8879': {[apiMethod]: async payload => {
            sent.push(payload);
            if (sent.length === 1) throw new Error('Wallet response lost');
            return response({msg: 'Success'});
        }}}, {$message: {error() {}, success() {}}});
        page.getBilldSummary = page.getLogListData = page.optionPage = page.balancePage = () => {};
        open(page);
        page[amount] = 2;
        await page[action]('余额');
        assert.equal(page[dialog], true);
        assert.equal(page[amount], 2);
        await page[action]('余额');
        assert.deepEqual(sent[1], sent[0]);
        assert.equal(page[dialog], false);
        open(page);
        page[amount] = 2;
        await page[action]('余额');
        assert.notEqual(sent[2].request_id, sent[1].request_id);
    });
}

test('direct server editing fills its selector from the nested groups response', async () => {
    const groups = [{id: 9, name: 'Fixture group'}];
    const {page} = mount('AddServer', {bdf0: {
        c: async () => response({data: {groups}}),
    }});
    await page.addServerInit();
    assert.deepEqual(plain(page.gidOptions), groups);
});

test('DCIM purchase-date sort sends the creation field through page changes', async () => {
    const calls = [];
    const {page} = mount('DcimLog', {a27e: {
        async a(config) { calls.push(plain(config)); return response({data: {list: [{id: 3}], sum: 20}}); },
    }});
    page.changeSort({prop: 'create_time', order: 'ascending'});
    await settled();
    page.handleCurrentChange(2);
    await settled();
    assert.deepEqual(calls[1], {
        url: 'dcim/buy_record',
        params: {page: 2, limit: 10, orderby: 'create_time', sort: 'asc', search: ''},
    });
    assert.deepEqual(plain(page.tableData), [{id: 3}]);
});
