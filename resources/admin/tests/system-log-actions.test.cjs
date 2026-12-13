const assert = require('node:assert/strict');
const {readFileSync} = require('node:fs');
const path = require('node:path');
const {test} = require('node:test');
const vm = require('node:vm');

const files = ['SystemAdminLog.vue', 'SystemLog.vue', 'Log.vue', 'LogCleanup.vue'];
const response = (status, msg = '', data = {}) => ({data: {status, msg, ...data}});

function load(file, api) {
    const source = readFileSync(path.join(__dirname, '../src/views', file), 'utf8');
    assert.doesNotMatch(source, /regeneratorRuntime|\("(?:96cf|1da1)"\)/);
    assert.ok(source.split('\n').length - 1 <= 600, `${file} exceeds 600 lines`);
    const script = source.split('<script>')[1].split('</script>')[0].replace('export default ', '');
    const modules = {
        '2877': {a: component => ({exports: component})},
        '90ba': api,
        'f6b0': api,
    };
    const imports = id => modules[id] || {};
    imports.r = () => {};
    const exports = {};
    const factory = vm.runInNewContext(`(${script})`, {
        __adminRender0() {}, __adminStaticRenderFns0: [],
        window: {zjmf_cw_lang: {}, document: {body: {clientWidth: 1024}}},
        location: {href: 'https://example.test/admin'},
        localStorage: {getItem: () => '25'},
    });
    factory({}, exports, imports);
    return exports.default;
}

function page(component, overrides = {}) {
    const events = [];
    const context = {
        $lang: {is_delete: 'delete ', prevenient: ' before ', owned_by_all: 'all ', strip_data: ' rows', hint: 'hint', confirm: 'confirm', cancel: 'cancel'},
        $refs: {elForm: {validate: callback => callback(true), clearValidate() {}, resetFields() {}}},
        $message: {error: message => events.push(['error', message]), success: message => events.push(['success', message])},
        $confirm: () => Promise.resolve(), $moment: value => ({format: () => String(value)}),
        $urlUpdate() {}, $route: {query: {}}, $nextTick: callback => callback(),
        ...overrides,
    };
    Object.assign(context, component.data ? component.data.call(context) : {}, component.methods);
    return {context, events};
}

test('log views use native async methods and preserve request behavior', async () => {
    const calls = [];
    const admin = load('SystemAdminLog.vue', {a: async search => { calls.push(['admin', {...search}]); return response(200, '', {count: 1, data: [{id: 1}], user_list: ['admin']}); }});
    const adminPage = page(admin);
    await adminPage.context.getData('loading');
    assert.equal(calls[0][0], 'admin');
    assert.equal(calls[0][1].page, 1);
    assert.equal(calls[0][1].limit, 25);
    assert.deepEqual(adminPage.context.tableData, [{id: 1}]);
    assert.equal(adminPage.context.btnLoading, false);
    assert.equal(adminPage.context.tableLoading, false);

    const system = load('SystemLog.vue', {k: async search => { calls.push(['system', {...search}]); return response(200, '', {data: {user_list: ['u'], log_list: [{id: 2}], count: 2}}); }});
    const systemPage = page(system);
    await systemPage.context.getData('loading');
    assert.equal(calls.at(-1)[0], 'system');
    assert.deepEqual(systemPage.context.tableData, [{id: 2}]);
    assert.equal(systemPage.context.btnLoading, false);

    const api = load('Log.vue', {d: async search => { calls.push(['api', {...search}]); return response(200, '', {data: {logs: [{id: 3}], count: 3}}); }});
    const apiPage = page(api);
    apiPage.context.apiType = 'api';
    await apiPage.context.getData('loading');
    assert.equal(calls.at(-1)[1].order, 'id');
    assert.equal(calls.at(-1)[1].sort, 'desc');
    assert.deepEqual(apiPage.context.tableData, [{id: 3}]);
    assert.equal(apiPage.context.search.orderby, undefined);
    assert.equal(apiPage.context.btnLoading, false);
});

test('log cleanup loads, previews, confirms, and refreshes deletion', async () => {
    const calls = [];
    const cleanup = load('LogCleanup.vue', {
        d: async form => { calls.push(['load', {...form}]); return response(200, '', {data: {type: {system_log: 'system'}, count: 4}}); },
        c: async form => { calls.push(['preview', {...form}]); return response(200, '', {data: {count: 2}}); },
        e: async form => { calls.push(['delete', {...form}]); return response(200, 'deleted'); },
    });
    const cleanupPage = page(cleanup, {$lang: {is_delete: 'delete ', prevenient: ' before ', owned_by_all: 'all ', strip_data: ' rows', hint: 'hint', confirm: 'confirm', cancel: 'cancel'}});
    cleanupPage.context.getData = async () => calls.push(['refresh']);
    cleanupPage.context.pageData = {type: {system_log: 'system'}};
    cleanupPage.context.formData.type = 'system_log';
    cleanupPage.context.formData.time_show = 1700000000000;
    await cleanupPage.context.submitForm();
    await new Promise(resolve => setImmediate(resolve));
    assert.deepEqual(calls.map(([kind]) => kind), ['preview', 'delete', 'refresh']);
    assert.equal(cleanupPage.context.formData.time, null);
    assert.equal(cleanupPage.context.formData.time_show, null);
    assert.deepEqual(cleanupPage.events, [['success', 'deleted']]);
});
