const assert = require('node:assert/strict');
const path = require('node:path');
const vm = require('node:vm');
const {test} = require('node:test');
const {parseComponent} = require('vue-template-compiler');
const {readSource} = require('../tools/source-files.cjs');

const response = (status, data = {}, msg = 'message') => ({data: {status, data, msg}});
const tick = () => new Promise(resolve => setImmediate(resolve));

function load(view, modules, page = {}) {
    const source = readSource(path.join(__dirname, '../src/views', `${view}.vue`));
    const script = parseComponent(source).script.content.replace('export default ', '');
    const factory = vm.runInNewContext(`(${script})`, {
        __adminRender0() {}, __adminStaticRenderFns0: [],
        window: {document: {body: {clientWidth: 1024}}, zjmf_cw_lang: {}},
        location: {href: '/resource'}, localStorage: {getItem: () => null},
    });
    const imports = id => ({2877: {a: component => ({exports: component})}, ...modules}[id] || {});
    imports.r = () => {};
    const exports = {};
    factory({}, exports, imports);
    const events = [];
    const form = {validate: callback => { page.validated = callback; }, resetFields() {}};
    Object.assign(page, {
        $lang: {}, $route: {query: {}}, $refs: {resourcePoolForm: form, elForm: form},
        $message: Object.assign(({type, message}) => events.push([type, message]), {
            success: message => events.push(['success', message]),
            error: message => events.push(['error', message]),
        }),
        $router: {push: route => events.push(['route', route])},
        $valIsNull: value => !value,
        $urlUpdate() {},
        $arrangeUrl: value => value,
    });
    Object.assign(page, page.overrides || {});
    Object.assign(page, exports.default.data.call(page), exports.default.methods);
    return {page, events};
}

test('resource pool settings testUrl saves before checking and reports result', async () => {
    const calls = [];
    const {page, events} = load('ResourcePoolSet', {'db75': {
        g: form => { calls.push(['save', form]); return response(200); },
        n: () => { calls.push(['check']); return response(200, {status: 1, desc: 'ok'}); },
    }});
    page.formData.username = 'user';
    page.testUrl();
    await page.validated(true);
    assert.deepEqual(calls, [['save', page.formData], ['check']]);
    assert.deepEqual(events, []);
    assert.equal(page.showAlert, true);
    assert.equal(page.alertTitle, 'ok');
});

test('task queue retry keeps row payload and success state', async () => {
    const requests = [];
    const {page, events} = load('ResourcePoolTaskQueue', {'4e25': {
        t: payload => { requests.push(payload); return response(200, {}, 'retried'); },
    }});
    const row = {id: 9, loading: false, status: 0};
    await page.handleClick(row);
    assert.equal(JSON.stringify(requests), JSON.stringify([{rm_id: 9}]));
    assert.equal(row.status, 1);
    assert.equal(JSON.stringify(events), JSON.stringify([['success', 'retried']]));
});

test('work order autocomplete returns fallback and upstream edit preserves request mode', async () => {
    let callback;
    const {page} = load('ResourcePoolWorkOrder', {'af9c': {
        f: () => response(200, []),
    }});
    page.$lang.no_relevant_data_could_be_found = 'none';
    await page.querySearchAsync('x', values => { callback = values; });
    assert.equal(JSON.stringify(callback), JSON.stringify([{username: 'none', type: 'notFound'}]));

    const requests = [];
    const upstream = load('UpStreamEdit', {'4e25': {
        s: () => response(200, [{}]),
        b: payload => { requests.push(['add', payload]); return response(400, {}, 'blocked'); },
        o: payload => { requests.push(['edit', payload]); return response(200); },
    }}, {overrides: {$route: {query: {id: 7}}}});
    upstream.page.submitForm();
    await upstream.page.validated(true);
    await tick();
    assert.equal(JSON.stringify(requests), JSON.stringify([['edit', {id: 7}]]));
});
