'use strict';

const assert = require('node:assert/strict');
const {readFileSync} = require('node:fs');
const path = require('node:path');
const {test} = require('node:test');
const vm = require('node:vm');
const {parseComponent} = require('vue-template-compiler');

function loadMethods(name, modules, globals = {}) {
    const file = path.join(__dirname, '../src/views', `${name}.vue`);
    const {script} = parseComponent(readFileSync(file, 'utf8'));
    assert.doesNotMatch(script.content, /\bregeneratorRuntime\b|"(?:96cf|1da1)"/);
    const factory = vm.runInNewContext(`(${script.content.replace('export default ', '')})`, {
        __adminRender0() {}, __adminStaticRenderFns0: [],
        __adminRender1() {}, __adminStaticRenderFns1: [],
        window: {zjmf_cw_lang: {}}, location: {href: '#/customer-list'},
        localStorage: {getItem: () => '15'}, ...globals,
    }, {filename: file});
    const load = id => id === '2877' ? {a: options => ({exports: options})} : modules[id] ?? {};
    load.r = () => {};
    load.n = module => ({a: module});
    const exports = {};
    factory({}, exports, load);
    return exports.default.methods;
}

const plain = value => JSON.parse(JSON.stringify(value));

test('advanced customer search waits for metadata and pagination replaces the latest route after results', async () => {
    const metadata = Promise.withResolvers();
    const results = Promise.withResolvers();
    const pagination = Promise.withResolvers();
    const started = Promise.withResolvers();
    const calls = [];
    const serialized = Symbol('serialized search');
    const methods = loadMethods('CustomerList', {
        f6b0: {r(...args) { calls.push(['metadata', ...args]); return metadata.promise; }},
        dd77: {a(payload) {
            assert.equal(this, undefined);
            calls.push(['search', payload === serialized ? payload : plain(payload)]);
            if (payload !== serialized) return pagination.promise;
            started.resolve();
            return results.promise;
        }},
    });
    const page = {
        search: {page: 1}, $route: {query: {type: 'clients', page: '3', customize: '2', value: 'match'}},
        $urlUpdate() { assert.equal(this, page); calls.push('url'); },
        $qs: {stringify(params) { calls.push(['serialize', plain(params)]); return serialized; }},
        $router: {replace({query}) {
            calls.push(['replace', plain(query), page.btnLoading]);
            return new Promise(() => {});
        }},
        btnLoading: true,
    };
    const load = methods.getData.call(page);
    assert.deepEqual(calls, ['url', ['metadata']]);
    metadata.resolve({data: {seachData: [], search: {first: 'First', last: 'Last'}}});
    await started.promise;
    assert.deepEqual(calls.slice(2), [
        ['serialize', {page: '3', value: 'match', table: 'clients', limit: 15, customfields: [null, null, 'match']}],
        ['search', serialized],
    ]);
    assert.equal(page.search.page, 3);
    assert.equal(page.adPageFlag, true);
    assert.deepEqual(Array.from(page.searchOptions, option => option.value), ['last', 'first']);
    const levels = [];
    const list = [{id: 7}];
    results.resolve({data: {level_search: levels, list, total: 21}});
    assert.equal(await load, undefined);
    assert.equal(page.customerListTableData, list);
    assert.equal(page.levelOptions, levels);
    assert.equal(page.vuexTotal, 21);

    page.btnLoading = true;
    const nextPage = methods.adSearch.call(page, 4);
    assert.deepEqual(calls.at(-1), ['search', {type: 'clients', page: 4, customize: '2', value: 'match', table: 'clients', limit: 15}]);
    page.$route.query = {type: 'clients', request_time: 1, filter: 'latest'};
    pagination.resolve({data: {list: [], total: 0}});
    assert.equal(await nextPage, undefined);
    assert.deepEqual(calls.at(-1), ['replace', {type: 'clients', filter: 'latest', page: 4}, false]);
});

test('customer list consumes cached results once, then preserves filter and rejection behavior', async () => {
    const cached = [{id: 1}];
    const failure = new Error('request failed');
    const calls = [];
    const methods = loadMethods('CustomerList', {f6b0: {r(payload) {
        calls.push(payload);
        return Promise.reject(failure);
    }}});
    const page = {
        $urlUpdate() {}, $route: {query: {}}, $qs: {stringify: plain},
        $store: {state: {adFlag: true, searchObj: {list: cached, total: 1}}, commit: (...args) => calls.push(args)},
        search: {page: 3, status: 0, empty: '', 5: 'custom value', 6: 0}, first: true, btnLoading: true,
    };
    assert.equal(await methods.getData.call(page), undefined);
    assert.equal(page.customerListTableData, cached);
    assert.equal(page.first, false);
    assert.equal(page.btnLoading, false);
    assert.deepEqual(calls, [['setAdFlag', false]]);
    page.btnLoading = true;
    const request = methods.getData.call(page);
    assert.equal(page.tableLoading, true);
    await assert.rejects(request, error => error === failure);
    assert.deepEqual(calls.at(-1), {page: 3, status: 0, 'custom[5]': 'custom value'});
    assert.equal(page.btnLoading, true);
    assert.equal(page.tableLoading, true);

    page.getData = function () {
        assert.equal(this, page);
        assert.equal(this.search.page, 1);
        return new Promise(() => {});
    };
    assert.equal(await methods.handleSizeChange.call(page), undefined);
});

test('add form returns synchronously while validation controls submission and loading', async () => {
    let validate;
    const calls = [];
    const reply = Promise.withResolvers();
    const methods = loadMethods('CustomerAdd', {f6b0: {a(payload) {
        calls.push(['request', plain(payload), page.btnLoading]);
        return reply.promise;
    }}});
    const page = {
        customerAddForm: {avatar: 'old'}, customList: [{id: 1}], customForm: {1: 'value'}, btnLoading: false,
        $refs: {customerAddFormRef: {validate(callback) { validate = callback; }}},
        $qs: {stringify: plain}, $message: value => calls.push(plain(value)),
        $router: {push(route) { calls.push([route, page.btnLoading]); return new Promise(() => {}); }},
    };
    assert.equal(methods.addForm.call(page), undefined);
    assert.equal(await validate(false), false);
    assert.deepEqual(calls, []);
    const submitted = validate.call({}, true);
    assert.equal(page.btnLoading, true);
    reply.resolve({data: {status: 200, msg: 'created'}});
    assert.equal(await submitted, undefined);
    assert.deepEqual(calls, [
        ['request', {avatar: '', custom: [null, 'value']}, true],
        {message: 'created', type: 'success'}, ['/customer-list', true],
    ]);
    assert.equal(page.btnLoading, false);
});

test('customer detail ignores a response for the previously selected customer', async () => {
    const reply = Promise.withResolvers();
    const methods = loadMethods('CustomerView', {f6b0: {q({uid}) {
        assert.equal(uid, '7');
        return reply.promise;
    }}});
    const page = {id: '7', customerStr: 'current', $message: {error: assert.fail}};
    const request = methods.getCustomerInfo.call(page);
    page.id = '8';
    reply.resolve({data: {status: 200, data: {id: 7, username: 'old'}}});
    assert.equal(await request, undefined);
    assert.equal(page.customerStr, 'current');
});

test('new customer statistics assign the selected year and rows before rendering the chart', async () => {
    const years = [{value: '2025'}, {value: '2026'}];
    const rows = [{day_string: '2026-01-01'}];
    let rendered = false;
    const page = {query: {year: ''}, creatEchart() {
        assert.equal(this, page);
        assert.equal(this.query.year, '2026');
        assert.equal(this.yearOptions, years);
        assert.equal(this.tableData, rows);
        assert.equal(this.tableLoading, false);
        rendered = true;
    }};
    const methods = loadMethods('NewCustomer', {'48fb': {b(query) {
        assert.equal(query, page.query);
        assert.equal(page.tableLoading, true);
        assert.equal(page.loading, true);
        return {data: {data: {new_client_years_group: years, client_data: rows}}};
    }}});
    assert.equal(await methods.getNewClient.call(page), undefined);
    assert.equal(rendered, true);
});

test('product login opens the tab before requesting and stores the token before navigating', async () => {
    const reply = Promise.withResolvers();
    const calls = [];
    const tab = {set location(route) { calls.push(['navigate', route]); }};
    const methods = loadMethods('CustomerProduct', {
        f6b0: {w(uid) { calls.push(['request', uid]); return reply.promise; }},
        a78e: {set(key, jwt, options) { calls.push(['cookie', key, jwt, options.path]); }},
    }, {
        window: {zjmf_cw_lang: {}, open(...args) { calls.push(['open', ...args]); return tab; }},
        localStorage: {setItem(...args) { calls.push(['storage', ...args]); }},
    });
    const login = methods.getJwt.call({id: '7'}, {button: 0});
    assert.deepEqual(calls, [['open', '', '_blank'], ['request', '7']]);
    reply.resolve({data: {status: 200, jwt: 'fixture-token'}});
    assert.equal(await login, undefined);
    const key = 'OrfLcI2IqQItv0vS';
    assert.deepEqual(calls.slice(2), [
        ['cookie', key, 'fixture-token', '/'], ['storage', key, 'fixture-token'], ['navigate', '/clientarea'],
    ]);
});
