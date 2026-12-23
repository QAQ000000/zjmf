const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const test = require('node:test');
const vm = require('node:vm');
const {compile, parseComponent} = require('vue-template-compiler');
const {readSource} = require('../tools/source-files.cjs');

const sourceRoot = path.join(__dirname, '../src');
const general = parseComponent(readSource(path.join(sourceRoot, 'views/General.vue')));
const plain = value => JSON.parse(JSON.stringify(value));
const settled = () => new Promise(resolve => setImmediate(resolve));
const pages = [
    {tab: '1', form: 'baseInfoForm', fields: ['company_name', 'seo_title', 'seo_desc', 'seo_keywords', 'domain', 'system_url'],
        values: {company_name: 'Fixture 品牌', seo_title: '首页标题', seo_desc: '云服务 & 托管', seo_keywords: '主机,托管',
            domain: 'https://billing.invalid', system_url: 'https://www.invalid'}},
    {tab: '2', form: 'localForm', fields: ['language', 'allow_user_language'],
        values: {language: 'chinese', allow_user_language: '1'}},
    {tab: '3', form: 'showForm', fields: ['per_page_limit', 'allow_custom_clients_id', 'custom_clients_id_start'],
        values: {per_page_limit: '50', allow_custom_clients_id: '1', custom_clients_id_start: '1000'}},
    {tab: '4', form: 'baseSafeForm', fields: ['cancellation_time', 'home_ip_check', 'admin_ip_check'],
        values: {cancellation_time: '60', home_ip_check: '1', admin_ip_check: '0'}},
    {tab: '5', form: 'modeForm', fields: ['main_tenance_mode', 'main_tenance_mode_message', 'main_tenance_mode_url'],
        values: {main_tenance_mode: '1', main_tenance_mode_message: 'Fixture 维护', main_tenance_mode_url: 'https://status.invalid'}},
];

function loadApi(filename, send) {
    const factories = vm.runInNewContext('(' + readSource(filename).replace('export default ', '') + ')');
    const exports = {};
    const imports = id => {
        assert.equal(id, 'a27e');
        return {a: send};
    };
    imports.d = (target, key, getter) => Object.defineProperty(target, key, {enumerable: true, get: getter});
    factories['0:ce3c']({}, exports, imports);
    return exports;
}

function fixture(tab = pages[0]) {
    const calls = [], messages = [], reset = [];
    const data = {...tab.values};
    const api = loadApi(path.join(sourceRoot, 'factories/General~31ecd969.js'), async request => {
        calls.push(plain(request));
        return {data: {status: 200, msg: 'Saved', data: request.url.endsWith('getConfigOption')
            ? {language: {lang_file_config: [{display_lang: 'chinese', display_flag: 'CN'}]}} : {...data}}};
    });
    const factory = vm.runInNewContext('(' + general.script.content.replace('export default ', '') + ')', {
        __adminRender0() {}, __adminStaticRenderFns0: [],
        window: {document: {body: {clientWidth: 1440}}},
        sessionStorage: {getItem: () => '1'},
    });
    const imports = id => ({ce3c: api, 2877: {a: options => ({exports: options})}}[id] || {});
    imports.r = () => {};
    const exports = {};
    factory({}, exports, imports);
    const options = exports.default;
    const page = {$lang: {}, $message: message => messages.push(plain(message)),
        $set: (object, key, value) => { object[key] = value; }};
    Object.assign(page, options.data.call(page));
    for (const [name, method] of Object.entries(options.methods)) page[name] = method.bind(page);
    page.$refs = Object.fromEntries(pages.map(({form}) => [form, {
        validate: callback => callback(true), resetFields: () => reset.push(form),
    }]));
    page.activeName = tab.tab;
    return {page, options, calls, messages, reset};
}

test('general settings keeps five supported tabs and drops the debug authorization lifecycle', () => {
    assert.deepEqual(compile(general.template.content).errors, []);
    assert.deepEqual([...general.template.content.matchAll(/<el-tab-pane[^>]*name="(\d+)"/g)].map(match => match[1]),
        ['1', '2', '3', '4', '5']);
    const {page, options} = fixture();
    for (const name of ['debugForm', 'now', 'endDate', 'PrefixInteger', 'onCopy']) assert.equal(name in page, false, name);
    assert.equal(options.mounted, undefined);
    assert.equal(options.computed, undefined);
    assert.doesNotMatch(general.template.content + general.script.content, /debugmodel|shd_debug_model|countDown|setInterval/);
});

for (const tab of pages) {
    test(`general tab ${tab.tab} keeps its fields, save request and refresh`, async () => {
        const {page, calls, messages} = fixture(tab);
        page.handleClick({name: tab.tab});
        await settled();
        assert.deepEqual(calls, [{url: 'config_general/getConfig', method: 'post', data: {param: tab.fields}}]);
        assert.deepEqual(plain(page[tab.form]), tab.values);
        if (tab.tab === '2') {
            page.getOptions();
            await settled();
            assert.equal(page.languageOptions[0].display_flag, 'CN');
        }
        const beforeSave = calls.length;
        page.submitForm();
        await settled();
        assert.deepEqual(calls[beforeSave], {url: 'config_general/newGeneral', method: 'post',
            data: {...tab.values, ...(tab.tab === '2' ? {language_system: 'CN'} : {})}});
        assert.deepEqual(calls.at(-1), {url: 'config_general/getConfig', method: 'post', data: {param: tab.fields}});
        assert.equal(page.btnLoading, false);
        assert.deepEqual(messages, [{message: 'Saved', type: 'success'}]);
    });
}

test('general settings creation and reset keep the language options and all supported forms', async () => {
    const {page, options, calls, reset} = fixture();
    options.created.call(page);
    await settled();
    assert.deepEqual(calls.map(call => call.url), ['config_general/getConfigOption', 'config_general/getConfig']);
    page.resetForm();
    await settled();
    assert.deepEqual(reset, pages.map(({form}) => form));
    assert.equal(calls.at(-1).url, 'config_general/getConfig');
});

test('all settings API copies keep their active request contracts without debug read or write exports', () => {
    const expected = {
        a: {url: 'config_general/getConfig', method: 'post'},
        b: {url: 'config_general/getConfigOption', method: 'post'},
        d: {url: 'config_general/new_login'}, e: {url: 'contract/setting'},
        f: {url: 'config_general/newGeneral', method: 'post'},
        h: {url: 'config_general/new_login', method: 'post'},
        i: {url: 'contract/setting', method: 'post'},
    };
    const directory = path.join(sourceRoot, 'factories');
    const files = fs.readdirSync(directory, {withFileTypes: true})
        .filter(entry => entry.isFile() && entry.name.endsWith('.js'))
        .map(entry => entry.name)
        .filter(file => readSource(path.join(directory, file)).includes('"0:ce3c"'));
    assert.equal(files.length, 9);
    for (const file of files) {
        const calls = [];
        const api = loadApi(path.join(directory, file), request => calls.push(plain(request)));
        assert.deepEqual(Object.keys(api).sort(), Object.keys(expected));
        for (const [key, request] of Object.entries(expected)) {
            const input = {message: '参数 a+b/?#&中', enabled: 0};
            api[key](input);
            assert.deepEqual(calls.at(-1), {...request, ...(request.method === 'post' ? {data: input} : {})}, file + '.' + key);
        }
    }
});

 test('general settings exposes the login method settings from its main page', () => {
    assert.match(general.template.content, /data-testid="login-security-settings"/);
    assert.match(general.template.content, /\$router\.push\('\/general-settings\/safe'\)/);
 });
