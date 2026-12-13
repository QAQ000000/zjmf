"use strict";

const assert = require('node:assert/strict');
const {readFileSync} = require('node:fs');
const path = require('node:path');
const {test} = require('node:test');
const vm = require('node:vm');

function loadMethods(page, services) {
    const source = readFileSync(path.join(__dirname, '../src/views', `${page}.vue`), 'utf8');
    const script = source.match(/<script>([\s\S]*?)<\/script>/)[1];
    const exports = {};
    const requireModule = id => services[id] ?? {
        '2877': {a: component => ({exports: component})},
    }[id] ?? {};
    requireModule.r = () => {};
    const factory = vm.runInNewContext(`(${script.replace('export default ', '')})`, {
        __adminRender0() {}, __adminStaticRenderFns0: [],
        window: {zjmf_cw_lang: {}},
        localStorage: {getItem: () => '25'}, location: {href: '/admin/'},
    });
    factory({}, exports, requireModule);
    return exports.default.methods;
}

const plain = value => JSON.parse(JSON.stringify(value));

for (const page of ['RenewalOrder', 'SupplierRenewalOrder', 'SupplierOrderList']) {
    test(`${page} preserves customer lookup callbacks and errors`, async () => {
        const matches = [{id: 7, username: 'alice'}];
        const failure = new Error('lookup failed');
        const messages = [];
        const received = [];
        let response = {status: 200, data: matches};
        const methods = loadMethods(page, {af9c: {async f(query) {
            assert.equal(this, undefined);
            assert.equal(query, 'ali');
            if (response === failure) throw failure;
            return {data: response};
        }}});
        const instance = {
            $message: {error: message => messages.push(message)},
            $lang: {no_relevant_data_could_be_found: 'No matches'},
        };
        const lookup = () => methods.querySearchAsync.call(instance, 'ali', function (rows) {
            assert.equal(this, undefined);
            received.push(rows);
            return 'ignored';
        });

        assert.equal(await lookup(), undefined);
        assert.equal(received[0], matches);
        response = {status: 200, data: []};
        assert.equal(await lookup(), undefined);
        assert.deepEqual(plain(received[1]), [{username: 'No matches', type: 'notFound'}]);
        response = {status: '200', msg: 'Lookup refused'};
        assert.equal(await lookup(), undefined);
        response = failure;
        await assert.rejects(lookup(), error => error === failure);
        assert.deepEqual(messages, ['Lookup refused']);
        assert.equal(received.length, 2);
    });

    test(`${page} updates search options in response order on numeric success`, async () => {
        let status = '200';
        const data = {list: [], user: [], pay_status: [], type: [], gateway: []};
        const methods = loadMethods(page, {af9c: {async n(...args) {
            assert.equal(this, undefined);
            assert.deepEqual(args, []);
            return {data: {status, ...data}};
        }}});
        const changes = [];
        const instance = new Proxy({}, {set(target, key, value) {
            changes.push([key, value]);
            return Reflect.set(target, key, value);
        }});
        assert.equal(await methods.orderSearchPage.call(instance), undefined);
        assert.deepEqual(changes, []);
        status = 200;
        assert.equal(await methods.orderSearchPage.call(instance), undefined);
        const expected = page === 'SupplierOrderList' ? [
            ['sale_idOptions', data.list], ['usernameOptions', data.user],
            ['pay_statusOptions', data.pay_status], ['statusOptions', data.type],
        ] : [];
        assert.deepEqual(changes, [...expected, ['paymentOptions', data.gateway]]);
    });
}

for (const page of ['RenewalOrder', 'SupplierRenewalOrder']) {
    const supplier = page === 'SupplierRenewalOrder';

    test(`${page} sends advanced search parameters and updates the latest route after the response`, async () => {
        const list = [{id: 1}];
        const response = Promise.withResolvers();
        const routeUpdate = Promise.withResolvers();
        const requests = [];
        const replacements = [];
        const methods = loadMethods(page, {dd77: {a(params) {
            assert.equal(this, undefined);
            requests.push(plain(params));
            return response.promise;
        }}});
        const firstQuery = {flag: '', type: 'Orders', request_time: 1};
        const instance = {
            $route: {query: firstQuery}, btnLoading: true,
            $router: {replace(update) {
                assert.equal(instance.orderTableData, list);
                assert.equal(instance.vuexTotal, 12);
                assert.equal(instance.total, 12);
                assert.equal(instance.btnLoading, false);
                replacements.push(plain(update));
                return routeUpdate.promise;
            }},
        };
        const pending = methods.adSearch.call(instance, 2);
        assert.deepEqual(requests[0], {...firstQuery, page: 2, limit: 25, table: 'Orders'});
        const latestQuery = {flag: 'changed', type: 'Renewal', request_time: 3};
        instance.$route.query = latestQuery;
        assert.deepEqual(replacements, []);
        response.resolve({data: {list, count: 12}});
        assert.equal(await pending, undefined);
        assert.deepEqual(replacements, [{query: {flag: 'changed', type: 'Renewal', page: 2}}]);
        assert.equal(await methods.adSearch.call(instance, 2), undefined);
        assert.deepEqual(requests[1], {type: 'Renewal', request_time: 3, page: 2, limit: 25, table: 'Renewal'});
        assert.equal(latestQuery.request_time, 3);
    });

    test(`${page} preserves cached results, request payload and rejection state`, async () => {
        const events = [];
        const cached = [{id: 1}];
        const list = [{id: 2}];
        const failure = new Error('request failed');
        let response = {status: 200, list, count: 8, data: {lists: list, count: 8}};
        const instance = {
            first: true, search: {page: 2, searchTime: [1, 2]}, $route: {query: {}},
            $urlUpdate(search, href, query) {
                assert.equal(this, instance);
                assert.equal(search, this.search);
                assert.equal(href, '/admin/');
                assert.equal(query, this.$route.query);
                events.push('url');
            },
            $store: {state: {adFlag: true, searchObj: {list: cached, total: 5}}, commit(name, flag) {
                assert.deepEqual([name, flag], ['setAdFlag', false]);
                events.push('commit');
            }},
        };
        const methods = loadMethods(page, {af9c: {[supplier ? 'h' : 'g']: async function (params) {
            assert.equal(this, undefined);
            assert.equal(instance.btnLoading, true);
            assert.equal(instance.tableLoading, true);
            if (supplier) {
                assert.notEqual(params, instance.search);
                assert.deepEqual(plain(params), {page: 2});
            } else {
                assert.equal(params, instance.search);
            }
            events.push('request');
            if (response === failure) throw failure;
            return {data: response};
        }}});
        const getData = () => methods.getData.call(instance);

        assert.equal(await getData(), undefined);
        assert.deepEqual(events.splice(0), ['url', 'commit']);
        assert.equal(instance.orderTableData, cached);
        assert.equal(instance.vuexTotal, 5);
        assert.equal(instance.first, false);
        assert.equal(await getData(), undefined);
        assert.deepEqual(events.splice(0), ['url', 'request']);
        assert.equal(instance.orderTableData, list);
        assert.equal(instance.total, 8);
        assert.deepEqual(instance.search.searchTime, [1, 2]);
        assert.equal(instance.btnLoading, false);
        assert.equal(instance.tableLoading, false);
        response = failure;
        await assert.rejects(getData(), error => error === failure);
        assert.equal(instance.btnLoading, true);
        assert.equal(instance.tableLoading, true);
    });

    test(`${page} pagination discards the refresh result and keeps synchronous errors as rejections`, async () => {
        const methods = loadMethods(page, {});
        const failure = new Error('refresh failed');
        for (const [method, expectedPage] of [['handleSizeChange', 1], ['handleCurrentChange', 3]]) {
            const refresh = Promise.withResolvers();
            const instance = {search: {page: 3, limit: 25}, orderTableData: [{id: 1}], getData() {
                assert.equal(this, instance);
                assert.deepEqual(this.search, {page: expectedPage, limit: 25});
                assert.equal(this.orderTableData.length, 0);
                return refresh.promise;
            }};
            assert.equal(await methods[method].call(instance, 50), undefined);
            refresh.resolve();
            instance.getData = () => { throw failure; };
            await assert.rejects(methods[method].call(instance, 50), error => error === failure);
        }
    });
}
