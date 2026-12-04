const assert = require('node:assert/strict');
const {readFileSync} = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');
const {test} = require('node:test');
const asyncToGenerator = require('@babel/runtime/helpers/asyncToGenerator');
const regeneratorRuntime = require('regenerator-runtime');

function loadFactory(source, services = {}) {
    const vue = readFileSync(path.join(__dirname, '../src', source + '.vue'), 'utf8');
    const factory = vue.match(/<script>([\s\S]*?)<\/script>/)[1].replace('export default function', '(function') + ')';
    const exports = {};
    const requireModule = id => services[id] ?? {
        '1da1': {a: asyncToGenerator}, '2877': {a: component => ({exports: component})},
    }[id] ?? {};
    requireModule.r = () => {};
    vm.runInNewContext(factory, {
        __adminRender0() {}, __adminStaticRenderFns0: [], regeneratorRuntime,
        window: {document: {body: {clientWidth: 1440}}, zjmf_cw_lang: {}},
        localStorage: {getItem: () => '50'}, location: {href: '/admin/#/order-list'},
    })({}, exports, requireModule);
    return {vue, exports};
}

function mount(component, props = {}) {
    const instance = {
        $lang: {request_failed: 'Request failed'}, $message: {error: assert.fail},
        $urlUpdate() {}, $set(target, key, value) { target[key] = value; },
        $route: {query: {}}, $store: {state: {searchObj: {}, searchQuery: {}}, commit() {}},
        ...props,
    };
    for (const options of [...(component.mixins || []), component]) {
        Object.assign(instance, options.data.call(instance));
        for (const [name, method] of Object.entries(options.methods)) instance[name] = method.bind(instance);
    }
    return instance;
}

function deferred() {
    let resolve, reject;
    const promise = new Promise((success, failure) => { resolve = success; reject = failure; });
    return {promise, resolve, reject};
}

const host = (hostid, name = 'Host') => ({hostid, uid: 70, name, domain: 'example.test', dedicatedip: '192.0.2.1'});
const detail = (list, count = 35) => ({data: {status: 200, data: {list, count}}});
const orderList = (list, count = list.length) => ({data: {status: 200, list, count, price_total: 57.11, price_total_page: 31.52}});
const plain = value => JSON.parse(JSON.stringify(value));
const settleAction = () => new Promise(resolve => setImmediate(resolve));

function loadOrderActions(pageName, request) {
    const helper = readFileSync(path.join(__dirname, '../src/factories/order-batch-actions.js'), 'utf8');
    const orderActions = {exports: {}};
    vm.runInNewContext('(' + helper.replace('export default ', '') + ')')(orderActions, orderActions.exports);

    const chunk = pageName === 'OrderList' ? 'OrderList~31ecd969' : 'ConfigureEdit~taskQueue~31ecd969';
    const source = readFileSync(path.join(__dirname, '../src/factories', chunk + '.js'), 'utf8');
    const factory = vm.runInNewContext('(' + source.replace('export default ', '') + ')')['0:af9c'];
    const api = {exports: {}};
    const requireModule = id => {
        assert.equal(id, 'a27e');
        return {a: request};
    };
    requireModule.d = (exports, key, get) => Object.defineProperty(exports, key, {get});
    factory(api, api.exports, requireModule);
    const {exports: shared} = loadFactory('components/AdminOrderHosts');
    return loadFactory('views/' + pageName, {
        'admin-order-hosts': shared, 'admin-order-actions': orderActions.exports, af9c: api.exports,
    }).exports.default;
}

for (const page of ['OrderList', 'SupplierOrderList']) {
    for (const [action, messageKey, loadingKey, url, method, payloadKey] of [
        ['examPassHandleClick', 'verification_confirm', 'examLoading', 'order/check', 'post', 'data'],
        ['cancelOrderHandleClick', 'determine_cancel_confirm', 'cancelLoading', 'order/cancel', 'post', 'data'],
        ['deleteOrderHandleClick', 'delete_order_confirm', 'deleteLoading', 'orders/delete', 'delete', 'params'],
    ]) {
        test(page + ' ' + action + ' preserves confirmation, request and response behavior', async () => {
            const events = [];
            const confirmations = [];
            const requests = [];
            const refresh = deferred();
            const component = loadOrderActions(page, config => {
                const response = deferred();
                requests.push({config, response});
                events.push(['request', instance[loadingKey]]);
                return response.promise;
            });
            const instance = mount(component, {
                $lang: {select_operate_data: 'Select orders', [messageKey]: 'Confirm operation',
                    hint: 'Hint', confirm: 'Confirm', cancel: 'Cancel'},
                $message: {
                    success: message => events.push(['success', message, instance[loadingKey]]),
                    warning: message => events.push(['warning', message, instance[loadingKey]]),
                },
                $confirm(title, label, options) {
                    const confirmation = deferred();
                    confirmations.push(confirmation);
                    events.push(['confirm', title, label, plain(options)]);
                    return confirmation.promise;
                },
            });
            instance.getData = () => {
                events.push(['refresh', instance[loadingKey]]);
                return refresh.promise;
            };
            const prompt = ['confirm', 'Confirm operation', 'Hint', {
                confirmButtonText: 'Confirm', cancelButtonText: 'Cancel', type: 'warning',
            }];

            assert.equal(instance[action](), undefined);
            assert.deepEqual(events.splice(0), [['warning', 'Select orders', false]]);
            assert.equal(confirmations.length, 0);
            assert.equal(requests.length, 0);

            instance.selectedTableDataIds = [41];
            for (const reason of ['cancel', 'close']) {
                assert.equal(instance[action](), undefined);
                assert.deepEqual(events.splice(0), [prompt]);
                confirmations.at(-1).reject(reason);
                await settleAction();
                assert.deepEqual(events, []);
                assert.equal(requests.length, 0);
                assert.equal(instance[loadingKey], false);
            }

            for (const [status, expected] of [
                [200, [['refresh', true], ['success', 'Fixture response', true]]],
                ['200', [['warning', 'Fixture response', true]]],
                [400, [['warning', 'Fixture response', true]]],
                [null, []],
            ]) {
                instance.selectedTableDataIds = [41];
                assert.equal(instance[action](), undefined);
                assert.deepEqual(events.splice(0), [prompt]);
                assert.equal(instance[loadingKey], false);
                const requestCount = requests.length;

                instance.selectedTableDataIds = [53, 52];
                confirmations.at(-1).resolve();
                await settleAction();
                assert.equal(requests.length, requestCount + 1);
                assert.deepEqual(plain(requests.at(-1).config), {url, method, [payloadKey]: {ids: [53, 52]}});
                assert.equal(requests.at(-1).config[payloadKey].ids, instance.selectedTableDataIds);
                assert.deepEqual(events.splice(0), [['request', true]]);
                for (const other of ['examLoading', 'cancelLoading', 'deleteLoading'].filter(key => key !== loadingKey)) {
                    assert.equal(instance[other], false);
                }

                if (status === null) {
                    requests.at(-1).response.reject(new Error('Fixture request failure'));
                } else {
                    requests.at(-1).response.resolve({data: {status, msg: 'Fixture response'}});
                }
                await settleAction();
                assert.deepEqual(events.splice(0), expected);
                assert.equal(instance[loadingKey], status === null);
            }
            refresh.resolve();
        });
    }
}

for (const name of ['OrderList', 'SupplierOrderList']) {
    test(name + ' requests one summary item, retains the supplier filter, and merges commission by ID', async () => {
        const lists = [];
        const commissions = [];
        const pendingCommission = deferred();
        const loadList = async params => {
            lists.push(params);
            return orderList([
                {id: 31, hosts: [host(1)], hosts_count: 9999, hosts_has_more: true},
                {id: 32, hosts: [host(0, 'Flow packet')]},
            ], 89);
        };
        const loadCommission = params => {
            commissions.push(params);
            return pendingCommission.promise;
        };
        const {exports: shared} = loadFactory('components/AdminOrderHosts', {a27e: {a: assert.fail}});
        const {vue, exports: {default: component}} = loadFactory('views/' + name, {
            'admin-order-hosts': shared, af9c: {m: loadList, i: loadCommission},
            '0085': {i: loadList, e: loadCommission},
        });
        const supplier = name === 'SupplierOrderList';
        const instance = mount(component, {$route: {query: supplier ? {id: '6'} : {}}});
        const loadOrderCommission = instance.loadOrderCommission;
        let commissionRequest;
        instance.loadOrderCommission = (...args) => { commissionRequest = loadOrderCommission(...args); return commissionRequest; };
        instance.search.page = 2;
        instance.search.limit = 100;
        await instance.getData();
        assert.equal(lists[0].hosts_mode, 'summary');
        assert.equal(lists[0].hosts_preview_limit, 1);
        assert.equal(lists[0].page, 2);
        assert.equal(lists[0].limit, 100);
        assert.equal(lists[0].zjmf_api_id, supplier ? '6' : undefined);
        assert.equal(commissions[0].zjmf_api_id, lists[0].zjmf_api_id);
        assert.equal(commissions[0].hosts_mode, undefined);
        assert.equal(instance.search.hosts_mode, undefined);
        assert.equal(instance.search.zjmf_api_id, undefined);
        assert.equal(instance.total, 89);
        assert.equal(instance.price, '31.52');
        const [large, synthetic] = instance.orderTableData;
        assert.equal(large.hosts.length, 1);
        assert.equal(large.hosts_count, 9999);
        assert.equal(synthetic.hosts_count, 1);
        assert.equal(large.loading, true);
        pendingCommission.resolve({data: {status: 200, list: [
            {id: '32', sum: '4.21'}, {id: '31', sum: '1.92', sum1: '0.21', sum2: '1.71', flag: true, ladder: {turnover: {bates: 2}}},
        ]}});
        await commissionRequest;
        assert.equal(large.sum, '1.92');
        assert.equal(large.sum1, '0.21');
        assert.equal(large.sum2, '1.71');
        assert.equal(large.ladder.turnover.bates, 2);
        assert.equal(synthetic.sum, '4.21');
        assert.equal(large.loading, false);
        assert.match(vue, /v-if="row.hosts_count > 1"[^\n]+data-order-hosts-trigger/);
        assert.match(vue, /v-if="hostDetails !== null"/);
        assert.doesNotMatch(vue, /v-for="[^"]*\brow\.hosts/);
        instance.showOrderHosts(large);
        assert.equal(instance.hostDetails, 31);
        instance.closeOrderHosts();
        assert.equal(instance.hostDetails, null);
    });
}

test('legacy Vuex results retain counts and an old commission response cannot update the current page', async () => {
    const originalHosts = Array.from({length: 200}, (_, offset) => host(offset + 1));
    const searchObj = {count: 6, list: [{id: 1, hosts: originalHosts}]};
    const searchQuery = {table: 'Orders', key: 'ID', value: '1'};
    const $store = {
        state: {adFlag: true, searchObj, searchQuery},
        commit(key, value) { if (key === 'setAdFlag') this.state.adFlag = value; },
    };
    const requests = [];
    const oldCommission = deferred();
    const {exports: shared} = loadFactory('components/AdminOrderHosts');
    const {exports: {default: component}} = loadFactory('views/OrderList', {
        'admin-order-hosts': shared,
        dd77: {a(params) { requests.push(params); return oldCommission.promise; }},
        af9c: {m: async () => orderList([{id: 1, hosts: []}]), i: async () => orderList([{id: 1, sum: '3.88'}])},
    });
    const instance = mount(component, {$store});
    await instance.getData();
    const [legacy] = instance.orderTableData;
    assert.equal(legacy.hosts_count, 200);
    assert.equal(legacy.hosts.length, 1);
    assert.equal(legacy.hosts[0], originalHosts[0]);
    assert.equal(instance.vuexTotal, 6);
    assert.equal(searchObj.list[0].hosts.length, 200);
    assert.equal(searchObj.list[0].loading, undefined);
    assert.deepEqual(plain(requests[0]), {...searchQuery, flag: 1});
    assert.equal(searchQuery.flag, undefined);
    await instance.getData();
    oldCommission.resolve(orderList([{id: 1, sum: '99.99'}]));
    await oldCommission.promise;
    assert.equal(instance.orderTableData[0].sum, '3.88');
    assert.equal(instance.orderTableData[0].loading, false);
});

test('older advanced-search pages cannot replace rows or start stale commission requests', async () => {
    const old = deferred();
    const latest = deferred();
    const requests = [];
    const {exports: shared} = loadFactory('components/AdminOrderHosts');
    const {exports: {default: component}} = loadFactory('views/OrderList', {
        'admin-order-hosts': shared,
        dd77: {a(params) {
            requests.push(params);
            if (params.flag === 1) return Promise.resolve(orderList([{id: 48, sum: '2.30'}]));
            return params.page === 2 ? latest.promise : old.promise;
        }},
    });
    const routes = [];
    const instance = mount(component, {
        $route: {query: {type: 'Orders', key: 'ID', value: '4', page: '1'}},
        $router: {async replace(route) { routes.push(route); }},
    });
    const first = instance.getData();
    const second = instance.adSearch(2);
    latest.resolve(orderList([{id: 48, hosts: [host(1), host(2)]}], 98));
    await second;
    old.resolve(orderList([{id: 40, hosts: []}], 98));
    await first;
    assert.equal(instance.orderTableData[0].id, 48);
    assert.equal(instance.orderTableData[0].sum, '2.30');
    assert.equal(instance.orderTableData[0].hosts_count, 2);
    assert.equal(instance.search.page, 2);
    assert.equal(routes[0].query.page, 2);
    assert.equal(requests.length, 3);
    assert.equal(requests[2].page, 2);
    assert.equal(requests[2].flag, 1);
});

test('the dialog loads bounded detail on open, handles paging, and ignores stale failures', async () => {
    const requests = [];
    const {vue, exports: {default: component}} = loadFactory('components/AdminOrderHosts', {
        a27e: {a(options) {
            const pending = deferred();
            requests.push({options, ...pending});
            return pending.promise;
        }},
    });
    const emitted = [];
    const ordinary = mount(component, {orderId: 101, $emit: (...args) => emitted.push(args)});
    assert.equal(requests.length, 0);
    component.created.call(ordinary);
    assert.equal(requests[0].options.url, 'order/hosts');
    assert.deepEqual(plain(requests[0].options.params), {id: 101, page: 1, limit: 20});
    assert.equal(ordinary.loading, true);
    const page = ordinary.loadPage(2);
    assert.deepEqual(plain(requests[1].options.params), {id: 101, page: 2, limit: 20});
    requests[1].resolve(detail([host(20)]));
    await page;
    requests[0].reject(Error('stale'));
    await Promise.resolve();
    assert.equal(ordinary.error, '');
    assert.equal(ordinary.hosts[0].hostid, 20);
    assert.equal(ordinary.count, 35);
    const blocked = ordinary.loadPage(2);
    requests[2].resolve({data: {status: 401, msg: 'Permission denied'}});
    await blocked;
    assert.equal(ordinary.error, 'Permission denied');
    assert.equal(ordinary.loading, false);
    const closing = ordinary.loadPage(1);
    ordinary.close();
    requests[3].resolve(detail([host(1)]));
    await closing;
    assert.deepEqual(emitted, [['close']]);
    assert.equal(ordinary.hosts.length, 0);
    const supplier = mount(component, {supplier: true, supplierId: '6', orderId: 105});
    const removed = supplier.loadPage(1);
    assert.equal(requests[4].options.url, 'zjmf_finance_api/order_hosts');
    assert.deepEqual(plain(requests[4].options.params), {id: 105, page: 1, limit: 20, zjmf_api_id: '6'});
    component.beforeDestroy.call(supplier);
    requests[4].resolve(detail([host(19)]));
    await removed;
    assert.equal(supplier.hosts.length, 0);
    assert.match(vue, /v-if="row.hostid > 0"/);
    assert.match(vue, /role="alert"/);
    assert.doesNotMatch(vue, /v-html/);
});
