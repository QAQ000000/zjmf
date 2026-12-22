const assert = require('node:assert/strict');
const {readSource} = require('../tools/source-files.cjs');
const path = require('node:path');
const test = require('node:test');
const vm = require('node:vm');
const asyncToGenerator = require('@babel/runtime/helpers/asyncToGenerator');
const defineProperty = require('@babel/runtime/helpers/defineProperty');
const regeneratorRuntime = require('regenerator-runtime');
const {parseComponent} = require('vue-template-compiler');

function loadFactory(file, globals, dependencies) {
    const source = readSource(path.join(__dirname, '../src', file));
    const script = file.endsWith('.vue') ? parseComponent(source).script.content : source;
    const factory = vm.runInNewContext('(' + script.replace('export default ', '') + ')', globals);
    const requireModule = id => dependencies[id] ?? {};
    requireModule.n = dependency => ({a: dependency});
    requireModule.r = () => {};
    const module = {exports: {}};
    factory(module, module.exports, requireModule);
    return module.exports.default ?? module.exports.a ?? module.exports;
}

function fixtureLocation(href) {
    let url = new URL(href);
    return {
        get href() { return url.href; },
        get origin() { return url.origin; },
        set href(destination) { url = new URL(destination, url); },
    };
}

function requestFixture() {
    const location = fixtureLocation('https://fixture.example/management/#/login');
    const messages = [];
    const cancelled = [];
    const menuWrites = [];
    let handlers;
    let configure;
    const client = {defaults: {}, interceptors: {
        request: {use(handler) { configure = handler; }},
        response: {use(...args) { handlers = args; }},
    }};
    loadFactory('request.js', {
        location, regeneratorRuntime, URL, FormData, document: {baseURI: location.href},
        localStorage: {getItem: () => 'CN'}, window: {location},
    }, {
        '1da1': {a: asyncToGenerator},
        bc3a: {create: () => client, CancelToken: class {
            constructor(set) { set(reason => cancelled.push(reason)); }
        }},
        '5c96': {Message: {error: message => messages.push(message)}},
        '4360': {a: {commit() {}}},
        'admin-menu': {cacheMenus: (rule, store) => menuWrites.push({rule, store})},
        fa7d: {d: value => value == null},
    });
    return {location, messages, configure, cancelled, menuWrites, fulfilled: handlers[0], rejected: handlers[1]};
}

test('an uninitialized site gives the CLI setup instruction in place', () => {
    const {location, messages, fulfilled} = requestFixture();
    const response = {status: 200, data: {status: 302, msg: '系统未安装'}};
    assert.strictEqual(fulfilled(response), response);
    assert.equal(location.href, 'https://fixture.example/management/#/login');
    assert.equal(messages.length, 1);
    assert.match(messages[0], /php artisan zjmf:install/);
});

test('an HTTP redirect rejection never navigates to the retired installer', async () => {
    const {location, messages, rejected} = requestFixture();
    const failure = Object.assign(new Error('Request failed with status code 302'), {response: {status: 302}});
    await assert.rejects(rejected(failure), error => error === failure);
    assert.equal(location.href, 'https://fixture.example/management/#/login');
    assert.deepEqual(messages, []);
});

test('parallel supplier and option loads are exempt from request deduplication under a custom prefix', async () => {
    const {configure, cancelled} = requestFixture();
    for (const url of ['zjmf_finance_api/upstreamhost', '/options/edit_config/18',
        'https://fixture.example/management/options/edit_config/23?language=CN']) {
        for (let index = 0; index < 2; index++) await configure({url, baseURL: '.', method: 'get'});
    }
    assert.deepEqual(cancelled, []);

    for (let index = 0; index < 2; index++) {
        await configure({url: '/options/edit_config_post', baseURL: '.', method: 'post'});
    }
    assert.deepEqual(cancelled, ['取消重复请求']);
});

test('identical order row configuration and cycle reads may run in parallel', async () => {
    const {configure, cancelled} = requestFixture();
    for (const [url, params] of [
        ['orders/set_config', {pid: 17}],
        ['order/create_page', {pid: 17, uid: 8, flag: 1}],
        ['https://fixture.example/management/order/create_page/?pid=17&flag=1', {}],
    ]) {
        await configure({url, params: {...params}, baseURL: '.', method: 'get'});
        await configure({url, params: {...params}, baseURL: '.', method: 'get'});
    }
    assert.deepEqual(cancelled, []);

    for (const [url, method, params] of [
        ['order/create_page', 'get', {}],
        ['order/create_page', 'get', {pid: 17, flag: 0}],
        ['orders/set_config', 'post', {pid: 17}],
        ['order/create_page', 'post', {pid: 17, flag: 1}],
    ]) {
        await configure({url, method, params: {...params}, baseURL: '.'});
        await configure({url, method, params: {...params}, baseURL: '.'});
    }
    assert.deepEqual(cancelled, Array(4).fill('取消重复请求'));
});

test('editing a certification retains the saved document region when changing status', async () => {
    let submitted;
    const view = loadFactory('views/AddRecords.vue', {
        __adminRender0: () => {}, __adminStaticRenderFns0: [],
    }, {
        '2877': {a: options => ({exports: options})},
        '78e3': {
            c: async () => ({data: {status: 200, data: {config: {}, log: {type: 1, card_type: '0', status: 2}}}}),
            a: async data => { submitted = {...data}; return {data: {status: 200}}; },
        },
    });
    const page = {...view.data.call({$route: {query: {uid: 7}}, $lang: {}}), ...view.methods,
        $refs: {form: {validate: done => done(true)}}, $message: {success() {}},
    };
    await page.getData();
    assert.equal(page.formData.auth_card_type, 0);
    page.formData.status = 1;
    page.submit();
    assert.equal(submitted.auth_card_type, 0);
    assert.equal(submitted.status, 1);
});

for (const [file, method] of [['AddRecords.vue', 'downloadAuth'], ['AuthenticationSetting.vue', 'downloadFile']]) {
    test(`${file} authorization downloads use the active API base`, () => {
        const location = fixtureLocation('https://fixture.example/management/#/login');
        const view = loadFactory('views/' + file, {
            location, window: {zjmf_cw_lang: {}}, __adminRender0: () => {}, __adminStaticRenderFns0: [],
            __adminRender1: () => {}, __adminStaticRenderFns1: [],
        }, {'2877': {a: options => ({exports: options})}});
        const page = {$baseUrl: '.'};
        view.methods[method].call(page);
        assert.equal(location.href, 'https://fixture.example/management/config_certifi/authorDown');

        page.$baseUrl = 'https://fixture.example/api-entry/';
        view.methods[method].call(page);
        assert.equal(location.href, 'https://fixture.example/api-entry/config_certifi/authorDown');
    });
}

test('opening a customer product uses the current SPA document, regardless of API base', () => {
    const documentUrl = 'https://fixture.example/management/#/login';
    const window = {open: url => new URL(url, documentUrl)};
    const view = loadFactory('views/CustomerProductInnerpage.script.js', {window}, {ade3: {a: defineProperty}});
    const page = {$baseUrl: 'https://fixture.example/api-entry'};
    view.methods.toInnerPage.call(page, 37, 55);
    assert.equal(page.preWindow.href, 'https://fixture.example/management/#/customer-view/product-innerpage?id=37&hid=55');
});

function mountEditor(post, overrides = {}) {
    let component;
    let options;
    const plugin = loadFactory('components/TinymceEditor.vue', {
        __adminRender0: () => {}, __adminStaticRenderFns0: [], localStorage: {getItem: () => 'CN'}, FormData,
        window: {hugerte: {baseURL: '/management/hugerte/1.0.15', init(init) { options = init; return Promise.resolve([]); }}},
    }, {
        '2877': {a: component => ({exports: component})},
        a27e: {a: {post}},
    });
    plugin.install({component(name, definition) { assert.equal(name, 'TinymceEditor'); component = definition; }});
    const page = {$refs: {target: {}}, ...overrides};
    for (const [name, method] of Object.entries(component.methods)) page[name] = method.bind(page);
    component.created.call(page);
    component.mounted.call(page);
    return {component, options, page};
}

async function upload(response, error) {
    const blob = new Blob(['upload test fixture'], {type: 'image/png'});
    let request;
    const {options} = mountEditor((url, data) => {
        request = {url, image: data.get('image')};
        return error ? Promise.reject(error) : Promise.resolve(response);
    });
    try {
        return await options.images_upload_handler({blob: () => blob, filename: () => 'example.png'});
    } finally {
        assert.equal(request.url, '/upload');
        assert.equal(request.image.name, 'example.png');
        assert.equal(await request.image.text(), await blob.text());
    }
}

test('HugeRTE accepts a valid upload URL from the business response', async () => {
    const url = 'https://fixture.example/upload/test.png';
    assert.equal(await upload({status: 200, data: {status: 200, data: url}}), url);
});

test('HugeRTE presents the business error and rejects a blank or malformed image URL', async () => {
    await assert.rejects(upload({status: 200, data: {status: 406, msg: '图片格式错误'}}), /图片格式错误/);
    for (const data of [{status: 200, data: ''}, {status: 200, data: {url: 'x'}}, null]) {
        await assert.rejects(upload({status: 200, data}), /图片上传失败，请重试/);
    }
});

test('HugeRTE delivers one error to the editor when Axios rejects the request', async () => {
    const error = Object.assign(new Error('HTTP request failed'), {response: {data: {msg: '无权上传图片'}}});
    await assert.rejects(upload(null, error), /无权上传图片/);
    await assert.rejects(upload(null, new Error('Network Error')), /图片上传失败，请重试/);
});

test('the editor loads the mail body and preserves the full document around edits', () => {
    const before = '<!DOCTYPE html><html lang="zh"><head><style>p{color:red}</style></head><body style="color:#333">';
    const after = '</body></html>';
    const emitted = [];
    const {component, options, page} = mountEditor(null, {
        value: `${before}<p>Hello</p>${after}`, height: 700,
        $emit: (...event) => emitted.push(event),
    });
    let html;
    const listeners = {};
    const editor = {
        initialized: false, resetContent: value => html = value, getContent: () => html,
        on(events, callback) { listeners[events] = callback; }, remove() { this.removed = true; },
        focus() {}, dom: {encode: text => text.replace('<', '&lt;')}, insertContent: text => html += text,
    };
    options.setup(editor);
    listeners['input change undo redo']();
    assert.equal(options.language_url, '/management/hugerte/1.0.15/langs/zh_CN.js');
    editor.initialized = true;
    listeners.init();
    assert.equal(html, '<p>Hello</p>');
    page.insertVariable('{CLIENT_NAME}');
    page.insertVariable('{CLIENT_NAME}');
    listeners['input change undo redo']();
    assert.deepEqual(emitted, [['input', `${before}<p>Hello</p>{CLIENT_NAME}{CLIENT_NAME}${after}`]]);
    component.watch.value.call(page, '<p>Second template</p>');
    assert.equal(html, '<p>Second template</p>');
    component.beforeDestroy.call(page);
    assert.equal(editor.removed, true);
});


test('response menu updates use the shared contract even when the authorized tree is empty', () => {
    const {fulfilled, menuWrites} = requestFixture();
    fulfilled({data: {status: 200}});assert.equal(menuWrites.length, 0);
    const empty = {data: {status: 200, rule: []}};
    assert.equal(fulfilled(empty), empty);assert.equal(menuWrites.length, 1);
    assert.equal(menuWrites[0].rule, empty.data.rule);assert.equal(typeof menuWrites[0].store.commit, 'function');
});

test('login completion persists only a complete menu contract and clears stale empty permissions', async () => {
    const {navigation} = require('./menu-fixture.cjs');
    for (const rule of [navigation([{id: 'root', name: 'custom', url: '/custom', list: [{id: 'leaf', url: '/custom'}]}]), [],
        [{id: 1895, name: 'appStore', url: '/app-store'}]]) {
        const cache = {activeNav: '[{"url":"/stale"}]', navIndex: '/stale', showAside: 'true'};
        const localStorage = {getItem: key => cache[key] ?? null, setItem: (key, value) => {cache[key] = String(value);}, removeItem: key => {delete cache[key];}};
        const menu = loadFactory('factories/admin-menu.js', {localStorage}, {});
        const component = loadFactory('views/Login.vue', {localStorage, window: {zjmf_cw_lang: {}},
            __adminRender0() {}, __adminRender1() {}, __adminStaticRenderFns0: [], __adminStaticRenderFns1: []}, {
            'admin-menu': menu, '2877': {a: value => ({exports: value})},
        });
        const dispatches = [];
        const page = {$message() {}, $store: {dispatch: (...args) => dispatches.push(args)}, $router: {push() {}},
            async getCommonData() {}, getSystemInfo() {}, prePath: '/custom'};
        await component.methods.finishLogin.call(page, {msg: 'OK', data: {rule, user: {id: 3}}});
        const actual = JSON.parse(cache.menuList);
        if (rule[0]?.navigation) assert.deepEqual(actual, rule);
        else {
            assert.deepEqual(actual, []);assert.deepEqual(JSON.parse(cache.activeNav), []);assert.equal(cache.showAside, 'false');
            assert.deepEqual(JSON.parse(JSON.stringify(dispatches)), [['addsubMenu', []], ['addshowAside', false]]);
        }
        assert.equal(cache.token, 'success');
    }
});
