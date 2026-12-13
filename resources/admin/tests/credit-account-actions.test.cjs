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
        __adminRender0() {}, __adminStaticRenderFns0: [],
        __adminRender1() {}, __adminStaticRenderFns1: [],
        window: {zjmf_cw_lang: {}}, localStorage: {getItem: () => '25'},
    });
    const dependencies = [];
    const imports = id => {
        assert.ok(!['96cf', '1da1'].includes(id), `Unexpected async dependency ${id}`);
        dependencies.push(id);
        return id === '2877' ? {a: component => ({exports: component})} : api[id] || {};
    };
    imports.r = () => {};
    const exports = {};
    factory({}, exports, imports);
    const events = [];
    const createPage = (component, parent) => {
        const page = {
            $parent: parent, $route: {query: {id: '42'}}, $store: {state: {searchObj: {total: 0}}},
            $lang: {no_relevant_data_could_be_found: 'no results', credit_enable_success: 'enabled'},
            $message: Object.assign(({type, message}) => events.push([type, message]), {
                error: message => events.push(['error', message]),
            }),
            $emit: event => events.push(event),
            $router: {replace: ({query}) => events.push(['replace', {...query}])},
        };
        return Object.assign(page, component.data.call(page), component.methods);
    };
    const component = exports.default;
    const page = createPage(component);
    const child = component.components?.customerUserCredit;
    return {page, account: child && createPage(child, page), events, dependencies};
}

test('invoice details preserve request filters, date formatting and loading state', async () => {
    const requests = [];
    let finish;
    const {account, dependencies} = mount('Credit', {c600: {h: params => {
        requests.push({...params, create_time: [...params.create_time], due_time: [...params.due_time]});
        return new Promise(resolve => { finish = resolve; });
    }}});
    assert.ok(dependencies.includes('a9e3'));
    account.orderpage = 3;
    account.ordersize = 20;
    account.invoicedetail.create_time = [1000, 2000];
    account.invoicedetail.due_time = null;
    account.formatDate = time => `date:${time}`;

    const loading = account.showDialogOrderVisible(17);
    assert.equal(account.dialogOrderVisible, true);
    assert.equal(account.orderDetailLoading, true);
    assert.equal(account.orderDetail, '');
    assert.deepEqual(requests[0], {
        invoice_id: 17, page: 3, limit: 20, sort: 'desc', order: '', payment: undefined,
        status: '', create_time: [1, 2], due_time: [],
    });
    const details = response(200, {invoices: [{create_time: 8}]});
    finish(details);
    await loading;
    assert.equal(account.orderDetail, details.data);
    assert.equal(account.orderDetail.invoices[0].create_time, 'date:8000');
    assert.equal(account.orderDetailLoading, true);

    const empty = account.showDialogOrderVisible(18);
    finish(response(200, {invoices: []}));
    await empty;
    assert.equal(account.orderDetailLoading, false);
});

test('credit updates close dialogs before saving and refresh after the result message', async () => {
    const requests = [];
    let save = () => response(200, {msg: 'saved'});
    let remove = () => response(400, {msg: 'cannot remove'});
    const {account, events} = mount('Credit', {c600: {
        f: params => { requests.push({...params}); return save(); },
        e: uid => { requests.push(uid); return remove(); },
    }});
    account.creditLimitLog = (...args) => {
        events.push(['refresh', ...args]);
        return new Promise(() => {});
    };
    account.dialogFormVisible = account.dialogTime = true;
    const saving = account.putCreditLimit('time');
    assert.equal(account.dialogFormVisible, false);
    assert.equal(account.dialogTime, false);
    assert.deepEqual(events, []);
    assert.equal(await saving, undefined);
    assert.deepEqual(requests[0], {uid: '42', bill_generation_date: 7, bill_repayment_period: 15});
    assert.deepEqual(events, [['success', 'saved'], ['refresh', 1, 10]]);

    save = () => response(400, {msg: 'invalid limit'});
    await account.putCreditLimit('limit');
    assert.deepEqual(requests[1], {uid: '42', credit_limit: 2000});
    assert.deepEqual(events.slice(-2), [['error', 'invalid limit'], ['refresh', 1, 10]]);
    save = () => Promise.reject(offline);
    await assert.rejects(account.putCreditLimit('limit'), error => error === offline);
    assert.equal(events.length, 4);

    await account.deleteCreditLimit();
    assert.equal(requests[3], '42');
    assert.deepEqual(events.slice(-2), [['error', 'cannot remove'], 'childClik']);
    remove = () => response(200, {msg: 'removed'});
    await account.deleteCreditLimit();
    assert.deepEqual(events.slice(-2), [['success', 'removed'], 'childClik']);
});

test('credit logs use current pagination and emit after assigning the response', async () => {
    const requests = [];
    let log = response(200, {data: [{create_time: 1}, {create_time: 2}]});
    const {account, events} = mount('Credit', {c600: {d: params => {
        requests.push({...params, type: [...params.type]});
        return log;
    }}});
    account.logpage = 3;
    account.logsize = 25;
    account.logSearch.type = 'Change Credit Limit';
    account.logSearch.start_time = 5;
    account.formatDate = time => `date:${time}`;
    account.$emit = event => events.push([event, account.limitLogData]);
    const loading = account.creditLimitLog(1, 10);
    assert.equal(account.limitLogLoading, true);
    await loading;
    assert.deepEqual(requests[0], {
        uid: '42', page: 3, size: 25, type: ['Change Credit Limit'], keywords: '', start_time: 5, end_time: '',
    });
    assert.equal(account.limitLogLoading, true);
    assert.deepEqual(log.data.data.map(row => row.create_time), ['date:1000', 'date:2000']);
    assert.deepEqual(events, [['childClik', log.data]]);
    log = response(200, {data: [{create_time: 6}]});
    await account.creditLimitLog();
    assert.equal(account.limitLogLoading, false);
});

test('credit overview preserves status handling, enable parameters and refresh order', async () => {
    const requests = [];
    const {page, events} = mount('Credit', {c600: {
        b: uid => { requests.push(uid); return response(400, {msg: 'missing', certifi_message: 'pending'}); },
        c: uid => {
            requests.push(uid);
            return response(200, {
                user: {this_month_bill: {due_time: 5, create_time: 1}},
                credit_limit_config: {
                    shd_credit_limit_amount: '500', shd_credit_limit_bill_generation_date: '4',
                    shd_credit_limit_bill_repayment_period: '20',
                },
            });
        },
        a: params => { requests.push({...params}); return response(200); },
    }});
    page.formatDate = time => `date:${time}`;
    await page.getPersonDetail();
    assert.equal(page.certifiInfo, 'pending');
    const loading = page.creditLimit();
    assert.equal(page.pageloding, true);
    await loading;
    assert.equal(page.pageloding, false);
    assert.deepEqual(page.creditLimitData.this_month_bill, {due_time: 'date:5000', create_time: 'date:1000'});
    assert.deepEqual(requests, [42, 42]);
    page.creditLimit = () => { events.push('refresh'); return new Promise(() => {}); };
    assert.equal(await page.MsgCreditLimit(), undefined);
    assert.deepEqual(requests[2], {uid: '42', credit_limit: '500', bill_generation_date: 4, bill_repayment_period: '20'});
    assert.deepEqual(events, [['error', 'missing'], ['success', 'enabled'], 'refresh']);
});

test('credit bill pagination dispatches immediately and advanced search uses the route after the response', async () => {
    let finish;
    const {account, events} = mount('Credit', {
        c600: {g: () => Promise.reject(offline)},
        dd77: {a: params => {
            assert.deepEqual({...params}, {type: 'invoice', request_time: 1, page: 3, table: 'invoice', limit: 25});
            return new Promise(resolve => { finish = resolve; });
        }},
    });
    await assert.rejects(account.getData(), error => error === offline);
    assert.equal(account.tableLoading, true);
    account.getData = () => { events.push(['page', account.search.page]); return new Promise(() => {}); };
    assert.equal(await account.handleCurrentChange(4), undefined);
    assert.deepEqual(events, [['page', 4]]);
    account.$route.query = {type: 'invoice', request_time: 1};
    account.btnLoading = true;
    const loading = account.adSearch(3);
    account.$route.query.next = 'latest';
    const rows = [{id: 2}];
    finish(response(200, {data: rows, count: 6}));
    await loading;
    assert.equal(account.billTableData, rows);
    assert.equal(account.vuexTotal, 6);
    assert.equal(account.btnLoading, false);
    assert.deepEqual(events.at(-1), ['replace', {type: 'invoice', next: 'latest', page: 3}]);
});

test('credit management filters search options and keeps autocomplete result and error handling', async () => {
    const entries = [{id: 2, username: 'match'}];
    const sales = [{id: 9}];
    const {page, events, dependencies} = mount('CreditManagement', {
        '8879': {x: () => response(200, {type_arr: {recharge: 'Recharge', down: 'Down', product: 'Product'}, salelist: sales})},
        af9c: {f: query => {
            if (query === 'offline') return Promise.reject(offline);
            if (query === 'invalid') return response(400, {msg: 'invalid search'});
            return response(200, {data: query === 'match' ? entries : []});
        }},
    });
    assert.ok(dependencies.includes('5530'));
    await page.searchPage();
    assert.deepEqual(Array.from(page.typeOptions, type => ({...type})), [{name: 'Product', value: 'product'}]);
    assert.equal(page.saleOptions, sales);

    const results = [];
    const callback = result => results.push(result);
    await page.querySearchAsync('invalid', callback);
    await assert.rejects(page.querySearchAsync('offline', callback), error => error === offline);
    assert.deepEqual(results, []);
    assert.deepEqual(events, [['error', 'invalid search']]);
    await page.querySearchAsync('empty', callback);
    await page.querySearchAsync('match', callback);
    assert.deepEqual({...results[0][0]}, {username: 'no results', type: 'notFound'});
    assert.equal(results[1], entries);
});
