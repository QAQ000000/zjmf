'use strict';

const assert = require('node:assert/strict');
const path = require('node:path');
const {test} = require('node:test');
const vm = require('node:vm');
const {parseComponent} = require('vue-template-compiler');
const {readSource} = require('../tools/source-files.cjs');

const root = path.join(__dirname, '../src/views');
const response = (status, data = {}, msg = '') => ({data: {status, data, msg}});
const tick = () => new Promise(resolve => setImmediate(resolve));
const deferred = () => {
    let resolve;
    let reject;
    const promise = new Promise((done, fail) => { resolve = done; reject = fail; });
    return {promise, resolve, reject};
};

function load(view, modules = {}, query = {}) {
    const source = readSource(path.join(root, `${view}.vue`));
    const script = parseComponent(source).script.content.replace('export default ', '');
    const factory = vm.runInNewContext(`(${script})`, {
        __adminRender0() {}, __adminStaticRenderFns0: [],
        window: {zjmf_cw_lang: {}}, localStorage: {getItem: () => '25'},
    });
    const imports = id => {
        if (id === '2877') return {a: definition => ({exports: definition})};
        if (id === 'abe8') return modules.api || {};
        if (id === '2370') return {a: {}};
        if (id === 'a27e') return modules.http || {};
        return {};
    };
    imports.r = () => {};
    const exports = {};
    factory({}, exports, imports);
    const events = [];
    const page = {
        $route: {query},
        $lang: new Proxy({}, {get: (_, key) => key}),
        $refs: {elForm: {validate: callback => { page.validation = callback; }}},
        $message: {success: message => events.push(['success', message]), error: message => events.push(['error', message])},
        getData: () => events.push('refresh'),
        dialog: {show: false},
    };
    Object.assign(page, exports.default.data.call(page), exports.default.methods);
    return {page, events};
}

test('all DCIM views remove the old async state machine imports', () => {
    for (const view of ['DcimAuthorization', 'DcimAuthorizationUpdate', 'DcimDebugErrorLog', 'DcimLog']) {
        const source = readSource(path.join(root, `${view}.vue`));
        assert.doesNotMatch(source, /regeneratorRuntime|96cf|1da1/);
        assert.match(source, /async/);
    }
});

test('authorization deletion waits for confirmation before refreshing', async () => {
    const request = deferred();
    const confirm = deferred();
    const calls = [];
    const {page, events} = load('DcimAuthorization', {api: {b: payload => { calls.push(payload); return request.promise; }}});
    page.$confirm = () => confirm.promise;
    const row = {id: 7, license: 'key'};
    assert.equal(page.deleteRow(row), undefined);
    row.license = 'changed';
    await tick();
    assert.deepEqual(calls, []);
    confirm.resolve();
    await tick();
    assert.deepEqual(calls.map(payload => ({...payload})), [{id: 7, license: 'key'}]);
    request.resolve(response(200, {}, 'deleted'));
    await tick();
    assert.deepEqual(events, ['refresh', ['success', 'deleted']]);
});

test('DCIM log deletion preserves cancel handling and awaits the request', async () => {
    let request = deferred();
    const calls = [];
    const {page, events} = load('DcimLog', {http: {a: ({url, method, data}) => {
        calls.push([url, method, {...data}]);
        return request.promise;
    }}});
    page.$lang = {deletion_record_confirm: 'confirm', hint: 'hint', confirm: 'yes', cancel: 'no', successfully_delete: 'deleted', cancel_operation: 'cancel'};
    page.$message = payload => events.push([payload.type, payload.message]);
    page.$confirm = () => Promise.reject('cancelled');
    assert.equal(page.deleteLog(3), undefined);
    await tick();
    assert.deepEqual(calls, []);
    assert.deepEqual(events.splice(0), [['info', 'cancel']]);

    page.$confirm = () => Promise.resolve();
    page.getData = () => events.push('refresh');
    assert.equal(page.deleteLog(3), undefined);
    await tick();
    assert.deepEqual(calls, [['dcim/buy_record', 'delete', {id: 3}]]);
    assert.deepEqual(events, []);
    request.resolve(response(200));
    await tick();
    assert.deepEqual(events.splice(0), [['success', 'deleted'], 'refresh']);

    request = deferred();
    page.deleteLog(3);
    await tick();
    request.reject(new Error('offline'));
    await tick();
    assert.deepEqual(events, [['info', 'cancel']]);
});

test('DCIM form callbacks preserve validation, payloads and rejection', async () => {
    const failure = new Error('offline');
    const {page: detail, events: detailEvents} = load('DcimAuthorizationUpdate', {api: {k: form => {
        assert.equal(form, detail.formData);
        return response(200, {}, 'saved');
    }}});
    detail.getData = () => detailEvents.push('refresh');
    assert.equal(detail.submitForm(), undefined);
    assert.equal(await detail.validation(false), false);
    await detail.validation(true);
    assert.deepEqual(detailEvents, [['success', 'saved'], 'refresh']);

    const request = deferred();
    const {page: debug, events: debugEvents} = load('DcimDebugErrorLog', {api: {a: payload => {
        assert.equal(debug.btnLoading, true);
        assert.deepEqual({...payload}, {data: 'fixture', type: 1});
        return request.promise;
    }}});
    Object.assign(debug.formData, {data: 'fixture', type: 1});
    assert.equal(debug.handelConfirm(), undefined);
    assert.equal(await debug.validation(false), undefined);
    const pending = debug.validation(true);
    request.reject(failure);
    await assert.rejects(pending, error => error === failure);
    assert.equal(debug.btnLoading, true);
    assert.deepEqual(debugEvents, []);
});
