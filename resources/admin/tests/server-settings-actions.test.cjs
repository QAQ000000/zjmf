const assert = require('node:assert/strict');
const {readFileSync} = require('node:fs');
const path = require('node:path');
const {test} = require('node:test');
const vm = require('node:vm');

const response = (status, msg = '', data = {}) => ({data: {status, msg, data}});
const tick = () => new Promise(resolve => setImmediate(resolve));

function load(name, api) {
    const source = readFileSync(path.join(__dirname, `../src/views/${name}.vue`), 'utf8');
    assert.doesNotMatch(source, /regeneratorRuntime|\("(?:96cf|1da1)"\)/);
    const script = source.split('<script>')[1].split('</script>')[0].replace('export default ', '');
    const factory = vm.runInNewContext(`(${script})`, {
        __adminRender0() {}, __adminStaticRenderFns0: [],
        window: {zjmf_cw_lang: {}, document: {body: {clientWidth: 1024}}},
        location: {href: 'https://example.test/admin'}, localStorage: {getItem: () => '25'},
    });
    const modules = {
        '2877': {a: component => ({exports: component})},
        'bdf0': api, 'a494': api, '90ba': api, 'd38b': {},
        c975: {}, d3b7: {}, '4d63': {}, ac1f: {}, '25f0': {},
        '4160': {}, b0c0: {}, '841c': {}, '1276': {}, '159b': {}, a9e3: {},
        '4764': {}, bc81: {}, '1b12': {},
    };
    const imports = id => {
        assert.ok(Object.hasOwn(modules, id), `unexpected module ${id}`);
        return modules[id];
    };
    imports.r = () => {};
    const exports = {};
    factory({}, exports, imports);
    const events = [];
    const page = {
        $lang: {
            connection_succeed: 'ok', connection_fail: 'fail', cancel_del_text: 'cancel',
            hint: 'hint', confirm: 'confirm', cancel: 'cancel', to_delete_operation: 'delete',
            will_delete_interface_group: 'delete group',
        },
        $route: {query: {}}, $refs: {elForm: {validate: callback => callback(true), resetFields() {}}},
        $message: {success: msg => events.push(['success', msg]), error: msg => events.push(['error', msg]), info: msg => events.push(['info', msg])},
        $forceUpdate() { events.push('force'); }, $urlUpdate() {}, $router: {go: value => events.push(['go', value])},
        $confirm: () => Promise.resolve('confirm'),
    };
    Object.assign(page, exports.default.data ? exports.default.data.call(page) : {}, exports.default.methods);
    return {page, events};
}

test('SourceApi and ApiSetUp preserve fetch-save-refresh timing', async () => {
    for (const name of ['SourceApi', 'ApiSetUp']) {
        const form = {allow_resource_api: '1'};
        const api = {a: async () => response(200, '', form)};
        const {page, events} = load(name, api);
        await page.getData();
        assert.equal(page.formData, form);
        api.a = () => {
            events.push(['refresh', page.btnLoading]);
            return new Promise(() => {});
        };
        api.b = async payload => {
            assert.equal(payload, form);
            return response(200, 'saved');
        };
        const save = page.submitForm();
        assert.equal(page.btnLoading, true);
        await save;
        assert.equal(page.btnLoading, false);
        assert.deepEqual(events, [['success', 'saved'], ['refresh', true]]);
        const offline = new Error('offline');
        api.b = () => Promise.reject(offline);
        await assert.rejects(page.submitForm(), error => error === offline);
        assert.equal(page.btnLoading, true);
    }
});

test('ServerSettings status refresh and delete await API results', async () => {
    const calls = [];
    const api = {
        a: async id => { calls.push(['status', id]); return response(200, '', {server_status: 0, msg: 'offline'}); },
        f: async id => { calls.push(['group-delete', id]); return response(200, 'deleted'); },
        g: async id => { calls.push(['delete', id]); return response(200, 'deleted'); },
        n: async (...args) => {
            calls.push(['list', ...args]);
            return {status: 200, data: {count: 1, data: [{id: 3}]}};
        },
        k: async (...args) => {
            calls.push(['groups', ...args]);
            return {data: {status: 200, count: 0, data: []}};
        },
    };
    const {page, events} = load('ServerSettings', api);
    const row = {id: 3, statusLoading: false};
    await page.getSingleStatus(row);
    assert.deepEqual(row, {id: 3, statusLoading: false, link_status: 0, msg: 'offline'});
    await page.deleteServerGroup(row);
    await page.deleteServer(row);
    await tick();
    assert.deepEqual(calls, [['status', 3], ['group-delete', 3], ['groups', 10, 1],
        ['delete', 3], ['list', 10, 1, ''], ['status', 3]]);
    assert.deepEqual(events.filter(Array.isArray), [['success', 'deleted'], ['success', 'deleted']]);
    page.$confirm = () => Promise.reject('cancel');
    await page.deleteServer(row);
    assert.deepEqual(events.at(-1), ['info', 'cancel']);
    assert.equal(calls.length, 6);
});

test('ApiLog clears table before awaited search and resets loading', async () => {
    let resolve;
    const pending = new Promise(done => { resolve = done; });
    const api = {b: search => { assert.equal(search.keywords, 'term'); return pending; }};
    const {page} = load('ApiLog', api);
    page.search.keywords = 'term';
    page.tableData = [{id: 1}];
    const request = page.getData('loading');
    assert.equal(page.btnLoading, true);
    assert.equal(page.tableLoading, true);
    assert.equal(page.tableData.length, 0);
    resolve(response(200, '', {user: [], list: [{id: 2}], count: 1}));
    await request;
    assert.deepEqual(page.tableData, [{id: 2}]);
    assert.equal(page.total, 1);
    assert.equal(page.btnLoading, false);
    assert.equal(page.tableLoading, false);
});

test('AddServer keeps validation and edit payload ordering', async () => {
    const calls = [];
    const api = {m: async id => ({data: {server: {id, password: 123, noc: ''}}}), c: async () => response(200, '', {groups: [{id: 1}]}), h: async form => { calls.push({...form}); return response(200, 'saved'); }};
    const {page, events} = load('AddServer', api);
    page.id = 9;
    await page.getDetail();
    await page.addServerInit();
    let validate;
    page.$refs.elForm.validate = callback => { validate = callback; };
    assert.equal(page.submitForm(), undefined);
    assert.equal(await validate(false), false);
    assert.deepEqual(calls, []);
    await validate(true);
    assert.equal(page.formData.password, '123');
    assert.deepEqual(calls, [{id: 9, password: '123', noc: ''}]);
    assert.deepEqual(events, [['success', 'saved'], ['go', -1]]);
});
