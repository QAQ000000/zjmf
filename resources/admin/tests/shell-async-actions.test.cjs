const assert = require('node:assert/strict');
const {readFileSync} = require('node:fs');
const {join} = require('node:path');
const {test} = require('node:test');
const vm = require('node:vm');
const {navigation} = require('./menu-fixture.cjs');

const plain = value => JSON.parse(JSON.stringify(value));
const isEmpty = value => value == null || value.length === 0;

function load(file, dependencies = {}, globals = {}, expectedImports) {
    let source = readFileSync(join(__dirname, '../src', file), 'utf8');
    if (file.endsWith('.vue')) source = source.match(/<script>([\s\S]*?)<\/script>/)[1];
    const factory = vm.runInNewContext('(' + source.replace('export default ', '') + ')', globals, {filename: file});
    const imports = [];
    const requireModule = id => {
        assert.ok(id !== '96cf' && id !== '1da1', id);
        imports.push(id);
        return dependencies[id] ?? {};
    };
    requireModule.n = dependency => ({a: dependency});
    const module = {exports: {}};
    factory(module, module.exports, requireModule);
    if (expectedImports) assert.deepEqual(imports, expectedImports);
    return module.exports;
}

function deferred() {
    let resolve, reject;
    const promise = new Promise((done, fail) => { resolve = done; reject = fail; });
    return {promise, resolve, reject};
}

function storage(initial = {}) {
    const values = {...initial};
    return {
        values,
        getItem: key => values[key] ?? null,
        setItem: (key, value) => { values[key] = String(value); },
        removeItem: key => { delete values[key]; },
    };
}

function appFixture(initial, api) {
    const localStorage = storage(initial);
    const actions = [];
    const timers = [];
    const component = load('App.vue', {'7ded': api, '2877': {a: options => ({exports: options})}}, {
        localStorage, __adminRender0() {}, __adminStaticRenderFns0: [],
        setTimeout: (callback, delay) => timers.push({callback, delay}),
        location: {reload: () => actions.push(['reload'])},
    }, ['d81d', '7ded', '4aaa', '034f', '2877']).a;
    const page = {
        ...component.data(),
        $valIsNull: isEmpty,
        $router: {push: route => actions.push(['push', route])},
        $message: {error: message => actions.push(['error', message])},
    };
    return {component, page, values: localStorage.values, actions, timers};
}

const language = flag => ({display_flag: flag, file_name: `${flag}.js`, country_imgUrl: `${flag}.png`});

test('App creation restores the saved route before loading languages and uses US before CN or HK', async () => {
    const languages = deferred();
    const settings = deferred();
    const f = appFixture({prePath: '/orders', common: '{"company_name":"Fixture"}'}, {
        c() {
            assert.deepEqual(f.actions, [['push', '/orders']]);
            assert.equal(f.values.prePath, undefined);
            assert.equal(f.page.isRouterAlive, false);
            assert.equal(f.timers[0].delay, 1000);
            return languages.promise;
        },
        e() {
            assert.equal(f.values.lang_first, 'true');
            assert.deepEqual(JSON.parse(f.values.zjmf_cw_lang_obj), options);
            return settings.promise;
        },
    });
    const options = [language('HK'), language('CN'), language('US'), {...language('US'), file_name: 'last-US.js'}];
    const result = f.component.created.call(f.page);
    f.timers[0].callback();
    assert.equal(f.page.common.company_name, 'Fixture');
    languages.resolve({data: {status: '200', data: options}});
    await Promise.resolve();
    assert.deepEqual(f.actions, [['push', '/orders']]);
    settings.resolve({data: {data: {languageSystem: 'DE'}}});
    assert.equal(await result, undefined);
    assert.equal(f.values.zjmf_lang_type, 'US');
    assert.equal(f.values.zjmf_lang_file_name, 'last-US.js');
    assert.equal(f.values.zjmf_lang_country_imgUrl, 'US.png');
    assert.equal(f.page.isRouterAlive, false);
    assert.deepEqual(f.actions, [['push', '/orders'], ['reload']]);
});

test('App creation handles an existing language, absent language packs and transport rejection', async () => {
    const failure = new Error('language request failed');
    const f = appFixture({zjmf_lang_type: 'CN', lang_first: 'false'}, {
        c: () => ({data: {status: 400, msg: 'language error'}}),
        e: () => assert.fail('unexpected settings request'),
    });
    assert.equal(await f.component.created.call(f.page), undefined);
    assert.equal(f.page.isRouterAlive, true);
    assert.equal(f.values.lang_first, undefined);
    assert.deepEqual(f.actions, [['error', 'language error']]);

    const empty = appFixture({}, {c: () => ({data: {status: 200, data: []}})});
    assert.equal(await empty.component.created.call(empty.page), undefined);
    assert.equal(empty.page.isRouterAlive, true);
    assert.equal(empty.values.lang_first, 'true');
    assert.deepEqual(empty.actions, [['error', '请至少引入一个语言包']]);

    const rejected = appFixture({}, {c: () => Promise.reject(failure)});
    await assert.rejects(rejected.component.created.call(rejected.page), error => error === failure);
    assert.equal(rejected.page.isRouterAlive, false);
});

test('App logout clears both caches before the request and navigates on numeric 200 only', async () => {
    for (const status of [200, '200']) {
        const request = deferred();
        const f = appFixture({menuList: '[]', userInfo: '{}'}, {
            h() {
                assert.deepEqual(f.values, {});
                return request.promise;
            },
        });
        const result = f.component.methods.logout.call(f.page);
        assert.deepEqual(f.actions, []);
        request.resolve({data: {status}});
        assert.equal(await result, undefined);
        assert.deepEqual(f.actions, status === 200 ? [['push', '/login']] : []);
    }
});

function requestFixture() {
    const hooks = {};
    const actions = [];
    const location = new URL('https://fixture.example/admin/');
    const window = {location};
    const client = {defaults: {}, interceptors: {
        request: {use(fulfilled, rejected) { Object.assign(hooks, {fulfilled, rejected}); }},
        response: {use() {}},
    }};
    class CancelToken {
        constructor(executor) { executor(reason => actions.push(['cancel', reason])); }
    }
    class FormData {}
    class Clock { getTime() { return 1700000000000; } }
    const configured = load('request.js', {
        '53ca': {a: value => typeof value}, dee4: {a: '.'},
        bc3a: {create: options => { actions.push(['create', plain(options)]); return client; }, CancelToken},
        '4360': {a: {commit: (event, token) => actions.push([event, token.cancelToken])}},
        fa7d: {d: isEmpty},
    }, {URL, FormData, Date: Clock, document: {baseURI: location.href}, window,
        localStorage: {getItem(key) { actions.push(['read', key]); return key === 'zjmf_lang_type' ? 'CN' : null; }},
    }, ['4160', 'c975', 'a15b', 'b0c0', 'd3b7', 'ac1f', '25f0', '5319', '1276', '159b', '53ca', 'dee4',
        'a18c', 'bc3a', '5c96', '4360', 'fa7d', '4328']).a;
    assert.equal(configured, client);
    assert.equal(client.defaults.withCredentials, true);
    assert.deepEqual(actions.shift(), ['create', {
        baseURL: '.', timeout: 6000000, xsrfCookieName: 'XSRF-TOKEN', xsrfHeaderName: 'X-XSRF-TOKEN',
    }]);
    return {hooks, actions, window, FormData};
}

test('request interceptor registers cancellation before normalization and resolves the original config after awaiting', async () => {
    const {hooks, actions, window} = requestFixture();
    const original = {url: 'https://api.fixture.example/orders', method: 'post',
        data: {date: 1700000000000, exact: 1700000000001, blank: ''}, params: {date: '1700000000000'}};
    const result = hooks.fulfilled(original);
    assert.equal(original.withCredentials, false);
    assert.equal(original.xsrfCookieName, null);
    assert.deepEqual(actions, [['pushToken', window.cancel], ['read', 'lang_first'], ['read', 'zjmf_lang_type']]);
    assert.deepEqual(plain(original.data), {date: 1700000000, exact: 1700000000001, blank: ''});
    assert.deepEqual(plain(original.params), {date: 1700000000, request_time: 1700000000, languagesys: 'CN'});
    const order = [];
    result.then(() => order.push('fulfilled'));
    queueMicrotask(() => order.push('queued'));
    assert.equal(await result, original);
    assert.deepEqual(order, ['queued', 'fulfilled']);
});

test('request interceptor deduplicates before adding metadata, preserves parallel reads and rejects errors', async () => {
    const {hooks, actions, FormData} = requestFixture();
    for (let index = 0; index < 2; index++) {
        const config = {url: '/order/create_page?flag=1', method: 'get', data: new FormData()};
        const body = config.data;
        await hooks.fulfilled(config);
        assert.equal(config.data, body);
        assert.equal(config.withCredentials, undefined);
    }
    assert.deepEqual(actions.filter(([name]) => name === 'cancel'), []);
    for (let index = 0; index < 2; index++) {
        const config = {url: '/orders', method: 'post', data: 'date=1700000000000&skip&x=a=b'};
        await hooks.fulfilled(config);
        assert.equal(config.data, 'date=1700000000&x=a=b');
    }
    assert.deepEqual(actions.filter(([name]) => name === 'cancel'), [['cancel', '取消重复请求']]);
    const failure = new Error('invalid body');
    const config = {url: '/orders', method: 'post', data: {toJSON() { throw failure; }}};
    await assert.rejects(hooks.fulfilled(config), error => error === failure);
    await assert.rejects(hooks.rejected(failure), error => error === failure);
    const malformed = {url: '/orders', method: 'post', data: 42};
    const pending = hooks.fulfilled(malformed);
    assert.ok(malformed.cancelToken);
    await assert.rejects(pending, /indexOf is not a function/);
});

function asideFixture(search) {
    const actions = [];
    const methods = load('factories/layout-aside.js', {dd77: {a: search}}, {
        localStorage: storage({zjmf_lang_type: 'CN'}),
        Date: class { getTime() { return 1700000000000; } },
    }, ['841c', 'c7cd', 'dd77', 'admin-menu']).create().methods;
    const page = {
        ...methods,
        formData: {first: '', second: {ab_name: '', type: 1, fixed: 'customfields'}, third: ''},
        showSelect: 3,
        loading: false,
        $qs: {stringify: value => `table=${value.table}&value=${value.value}`},
        $store: {commit: (event, value) => actions.push([event, value])},
        $lang: {please_improve_search_criteria: 'missing criteria'},
        $message: {warning: message => actions.push(['warning', message])},
        $router: {push: route => { actions.push(['push', route]); return new Promise(() => {}); }},
    };
    return {actions, page};
}

test('aside submit validates criteria and starts the real search without waiting for it or navigation', async () => {
    const request = deferred();
    const {actions, page} = asideFixture(query => {
        assert.equal(query, 'table=Products&value=1700000000');
        assert.equal(page.loading, true);
        return request.promise;
    });
    assert.equal(await page.searchBtnSub(), undefined);
    assert.deepEqual(actions.splice(0), [['warning', 'missing criteria']]);
    const adSearch = page.adSearch;
    let searchResult;
    page.adSearch = function (...args) {
        searchResult = adSearch.apply(this, args);
        return searchResult;
    };
    Object.assign(page.formData, {first: 'Products', third: 1700000000000});
    assert.equal(await page.searchBtnSub(), undefined);
    assert.equal(page.loading, true);
    const [[event, search]] = actions;
    assert.equal(event, 'searchQuery');
    assert.deepEqual(plain(search), {page: 1, table: 'Products', key: 'ID', value: 1700000000, type: 1, customfields: []});
    assert.equal(search.customfields.ID, 1700000000);
    const payload = {data: {list: [{url: '/admin/#/product/5'}]}};
    request.resolve({data: payload});
    assert.equal(await searchResult, undefined);
    assert.equal(page.loading, false);
    assert.deepEqual(plain(actions.slice(1)), [
        ['adSearch', payload], ['setAdFlag', true], ['searchQuery', {}], ['push', {path: '/product/5'}], ['setAdFlag', false],
    ]);
    assert.equal(page.formData.first, 'Client');
});

test('aside result lists swallow navigation rejection and search failures preserve loading state', async () => {
    const failure = new Error('search failed');
    const f = asideFixture(() => Promise.resolve({data: {data: []}}));
    f.page.formData.first = 'Tickets';
    const query = {type: 'Tickets'};
    f.page.$router.push = route => {
        assert.equal(route.path, '/support-ticket');
        assert.equal(route.query, query);
        return Promise.reject(new Error('navigation failed'));
    };
    assert.equal(await f.page.adSearch({table: 'Tickets'}, query), undefined);
    assert.equal(f.page.formData.first, 'Client');

    const rejected = asideFixture(() => Promise.reject(failure));
    rejected.page.loading = true;
    await assert.rejects(rejected.page.adSearch({table: 'Orders'}, {}), error => error === failure);
    assert.equal(rejected.page.loading, true);
    assert.deepEqual(rejected.actions, []);
});

test('aside initializes search form after the table-list request completes', async () => {
    const request = deferred();
    const {page} = asideFixture();
    page.$axios = {get(url) {
        assert.equal(this, page.$axios);
        assert.equal(url, 'tablelist?request_time=1700000000000&languagesys=CN');
        return request.promise;
    }};
    const result = page.getSearchData();
    assert.equal(page.formData.first, '');
    const payload = {name: ['Client'], data: {}};
    request.resolve({data: payload});
    assert.equal(await result, undefined);
    assert.equal(page.pageData, payload);
    assert.equal(page.firstOptions, payload.name);
    assert.deepEqual(plain(page.formData), {
        first: 'Client', second: {ab_name: 'ID', name: 'cli.id', type: 1, value: '客户id'}, third: '',
    });
});

function topFixture(api) {
    const localStorage = storage({menuList: '[{"id":1,"active":true}]'});
    const actions = [];
    const menu = load('factories/admin-menu.js', {}, {localStorage});
    const methods = load('factories/layout-top.js', {'7ded': api, 'admin-menu': menu}, {
        localStorage, location: {reload: () => actions.push(['reload'])},
    }, ['99af', '4160', 'c975', 'd81d', '2532', '466d', '159b', 'caad', 'b0c0', 'ac1f', '1276', '019f3', '7ded', 'a27e', 'admin-menu']).create().methods;
    const page = {
        ...methods,
        $route: {path: '/old-route'},
        $valIsNull: isEmpty,
        $router: {push: route => { actions.push(['push', plain(route)]); return new Promise(() => {}); }},
        $message: {error: message => actions.push(['error', message])},
        $set: (item, key, value) => {item[key] = value;},
        $store: {dispatch() {}}, menuList: [],
    };
    return {page, values: localStorage.values, actions};
}

test('top logout navigates before handling the top-level business status and propagates request rejection', async () => {
    const request = deferred();
    const f = topFixture({h: () => request.promise});
    const result = f.page.logout();
    assert.deepEqual(f.actions, []);
    request.resolve({status: 400, msg: 'logout failed', data: {status: 200}});
    assert.equal(await result, undefined);
    assert.deepEqual(f.actions, [['push', {name: 'login', params: {islogout: true}}], ['error', 'logout failed']]);

    const failure = new Error('logout request failed');
    const rejected = topFixture({h: () => Promise.reject(failure)});
    await assert.rejects(rejected.page.logout(), error => error === failure);
    assert.deepEqual(rejected.actions, []);
});

test('top language change requests after writing language preferences and refreshes menus before reload', async () => {
    const request = deferred();
    const f = topFixture({d(params) {
        assert.deepEqual(plain(params), {languagesys: 'US'});
        assert.deepEqual(f.values, {menuList: '[{"id":1,"active":true}]', zjmf_lang_type: 'US',
            zjmf_lang_file_name: 'US.js', zjmf_lang_country_imgUrl: 'US.png'});
        return request.promise;
    }});
    const result = f.page.countryChange(language('US'));
    assert.deepEqual(f.actions, []);
    f.page.$route = {path: '/new-route'};
    const group = {id: 2, url: '/group', list: [{id: 4, url: '/new-route'}]};
    const menus = navigation([{id: 1, url: '/root', list: [group]}, {id: 3, url: '/elsewhere'}]);
    request.resolve({data: {status: '200', data: menus}});
    assert.equal(await result, undefined);
    assert.deepEqual(plain(f.page.menuList[0].navigation), menus[0].navigation);
    assert.deepEqual(JSON.parse(f.values.activeNav), plain(f.page.menuList[0].list));
    assert.deepEqual(JSON.parse(f.values.menuList), plain(f.page.menuList));
    assert.deepEqual(plain(f.page.menuList.map(item => item.active)), [true, false]);
    assert.equal(menus[0].active, undefined, 'The response payload is not mutated');
    assert.deepEqual(f.actions, [['reload']]);
});

test('top language change handles business and transport errors after persisting preferences', async () => {
    const f = topFixture({d: () => ({data: {status: 403, msg: 'menu unavailable'}})});
    assert.equal(await f.page.countryChange(language('HK')), undefined);
    assert.equal(f.values.menuList, '[{"id":1,"active":true}]');
    assert.equal(f.values.zjmf_lang_type, 'HK');
    assert.deepEqual(f.actions, [['error', 'menu unavailable']]);

    const failure = new Error('menu request failed');
    const rejected = topFixture({d: () => Promise.reject(failure)});
    await assert.rejects(rejected.page.countryChange(language('CN')), error => error === failure);
    assert.equal(rejected.values.zjmf_lang_type, 'CN');
    assert.deepEqual(rejected.actions, []);
});
