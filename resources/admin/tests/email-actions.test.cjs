'use strict';

const assert = require('node:assert/strict');
const path = require('node:path');
const {test} = require('node:test');
const vm = require('node:vm');
const {parseComponent} = require('vue-template-compiler');
const {readSource} = require('../tools/source-files.cjs');

const response = (status, fields) => ({data: {status, ...fields}});
const pending = () => new Promise(() => {});
const nextTurn = () => new Promise(resolve => setImmediate(resolve));

function mount(view, modules, options = {}) {
    const {component, query = {}, window: windowOverrides, ...globals} = options;
    const source = readSource(path.join(__dirname, '../src/views', view + '.vue'));
    const script = parseComponent(source).script.content.replace('export default ', '');
    const factory = vm.runInNewContext('(' + script + ')', {
        __adminRender0() {}, __adminStaticRenderFns0: [],
        __adminRender1() {}, __adminStaticRenderFns1: [],
        window: {zjmf_cw_lang: {}, document: {body: {clientWidth: 1200}}, ...windowOverrides},
        localStorage: {getItem: () => null}, location: {href: 'http://fixture.test'}, ...globals,
    });
    const imports = id => {
        assert.ok(!['96cf', '1da1'].includes(id), `unexpected async helper ${id}`);
        return id === '2877' ? {a: definition => ({exports: definition})} : modules[id] ?? {};
    };
    imports.r = () => {};
    const exports = {};
    factory({}, exports, imports);
    const definition = component ? exports.default.components[component] : exports.default;
    const events = [];
    let validate;
    const $message = ({type, message}) => events.push([type, message]);
    for (const type of ['success', 'error', 'warning']) {
        $message[type] = message => { events.push([type, message]); return 'notification'; };
    }
    const page = {
        $lang: {complete_required_information: 'required'}, $baseUrl: '/admin', $route: {query}, $message,
        $refs: {}, $qs: {stringify: structuredClone},
        $router: {push: route => { events.push(['push', route]); return pending(); }},
    };
    for (const ref of ['addFormRef', 'emailFormRef', 'elForm']) {
        page.$refs[ref] = {validate: callback => { validate = callback; }};
    }
    Object.assign(page, definition.data.call(page), definition.methods);
    return {page, events, validate: valid => validate(valid)};
}

test('mail drivers preserve overlapping loads, toggle order and drag placement', async () => {
    const loads = [];
    const table = [{id: 1, status: 1, module: 'mail'}, {id: 2, status: '3', module: 'mail'}];
    let onEnd;
    const {page, events} = mount('Email', {
        '8180': {
            a: () => new Promise(resolve => loads.push(resolve)),
            i(payload) {
                assert.equal(this, undefined);
                assert.equal(payload, page.toggleparam);
                assert.deepEqual({...payload}, {id: 1, disable: undefined, enable: 'enable'});
                return response(200, {msg: 'enabled'});
            },
            h: payload => { events.push(['sort', {...payload}]); return response(409, {msg: 'sort failed'}); },
        },
        aa47: {a: {create: (body, options) => { onEnd = options.onEnd; }}},
    }, {
        component: 'mailSettingsTable1', document: {querySelector: () => ({})},
        setTimeout: (callback, delay) => { assert.equal(delay, 500); callback(); },
    });
    const first = page.getData();
    const second = page.getData();
    assert.equal(loads.length, 2);
    loads[1](response(200, {data: []}));
    await second;
    assert.equal(page.tableLoading, false);
    loads[0](response('200', {data: table}));
    await first;
    assert.equal(page.tableData, table);
    assert.deepEqual([...page.apiList], [table[0]]);
    await page.plToggleHandleClick(1, 'disable');
    assert.equal(page.uninstallDialogVisible, true);
    await page.plToggleHandleClick(1, 'enable');
    assert.equal(loads.length, 3);
    assert.equal(page.tableLoading, true);
    assert.equal(page.uninstallDialogVisible, false);
    page.rowDrag();
    assert.equal(await onEnd({oldIndex: 0, newIndex: 0}), false);
    await onEnd({oldIndex: 1, newIndex: 0});
    await onEnd({oldIndex: 0, newIndex: 1});
    assert.deepEqual(events, [
        ['success', 'enabled'], ['sort', {id: 2, moduleName: 'mail', pre_id: 0}], ['error', 'sort failed'],
        ['sort', {id: 1, moduleName: 'mail', pre_id: 2}], ['error', 'sort failed'],
    ]);
});

test('SMS settings save callback preserves validation, detached refresh and rejection', async () => {
    const offline = new Error('offline');
    let error;
    const {page, events, validate} = mount('Email', {'6770': {
        l: form => {
            assert.equal(form, page.formData);
            assert.equal(page.btnLoading, true);
            assert.equal('sms_operator_list' in form, false);
            if (error) return Promise.reject(error);
            return response(200, {msg: 'saved'});
        },
    }});
    page.$delete = (object, key) => { delete object[key]; };
    page.formData.sms_operator_list = [];
    page.smsInit = () => { events.push(['refresh', page.btnLoading]); return pending(); };
    assert.equal(page.submitForm(), undefined);
    assert.equal(await validate(false), undefined);
    assert.equal('sms_operator_list' in page.formData, true);
    await validate(true);
    assert.equal(page.btnLoading, false);
    assert.deepEqual(events, [['error', 'required'], ['refresh', true], ['success', 'saved']]);
    error = offline;
    await assert.rejects(validate(true), offline);
    assert.equal(page.btnLoading, true);
});

test('template list preserves status handling and confirmation rollback', async () => {
    let status = 400;
    let confirmed = false;
    let transportError = false;
    const {page, events, validate} = mount('EmailList', {'2f11': {
        i: () => response(403), l: () => response(403, {msg: 'switch failed'}),
        c: () => response(status, {msg: 'create', id: 7}),
        f: payload => {
            events.push(['toggle', {...payload}]);
            if (transportError) return Promise.reject(new Error('offline'));
            return response(400, {msg: 'toggle failed'});
        },
    }});
    assert.equal(await page.getData(), false);
    assert.equal(page.tableLoading, true);
    assert.equal(await page.handleSwitchOperator(), 'notification');
    assert.equal(page.btnLoading, true);
    page.addEmailDialogVisible = true;
    assert.equal(page.createEmail(), undefined);
    assert.equal(await validate(false), false);
    assert.equal(await validate(true), false);
    assert.equal(page.addEmailDialogVisible, true);
    status = 201;
    await validate(true);
    assert.equal(page.addEmailDialogVisible, false);
    assert.equal(page.btnLoading, false);
    const template = {id: 7, disabled: 1};
    page.$confirm = () => confirmed ? Promise.resolve() : Promise.reject('cancel');
    assert.equal(page.disableEmail(template), undefined);
    await nextTurn();
    assert.equal(template.disabled, 0);
    confirmed = true;
    page.disableEmail(template);
    await nextTurn();
    assert.equal(template.disabled, 0);
    transportError = true;
    page.disableEmail(template);
    await nextTurn();
    assert.equal(template.disabled, 1);
    assert.deepEqual(events, [
        ['error', 'switch failed'], ['error', 'create'], ['success', 'create'], ['push', '/email-edit?id=7'],
        ['toggle', {id: 7, disabled: 0}], ['error', 'toggle failed'], ['toggle', {id: 7, disabled: 0}],
    ]);
});

test('template editor serializes sparse translations and both attachment types before reloading after failure', async () => {
    const emailtemplate = {fromemail: 'old', child: [{id: 3, subject: 'Subject', message: 'Body'}],
        attachments: [{savename: 'old.txt', url: '/old.txt'}]};
    const {page, events, validate} = mount('EmailEdit', {'2f11': {
        h: id => { assert.equal(id, '7'); return response(200, {emailtemplate, client_args: ['name']}); },
        g: payload => {
            assert.deepEqual(payload.subject, [, , , 'Subject']);
            assert.deepEqual(payload.message, [, , , 'Body']);
            assert.deepEqual(payload.file, ['old.txt', 'new.txt']);
            assert.deepEqual(payload.child, []);
            assert.equal(payload.attachments, undefined);
            assert.equal(page.btnLoading, true);
            return response(400, {msg: 'save failed'});
        },
    }}, {query: {id: '7'}});
    page.getId();
    await page.getData();
    assert.equal(page.emailForm.fromemail, undefined);
    assert.deepEqual([...page.base_args], ['name']);
    page.attachmentfileList.push({response: {data: {savename: 'new.txt'}}});
    page.getData = () => { events.push(['refresh', page.btnLoading]); return pending(); };
    assert.equal(page.submitForm(), undefined);
    assert.equal(await validate(false), false);
    await validate(true);
    assert.equal(page.btnLoading, false);
    assert.deepEqual(events, [['error', 'save failed'], ['refresh', true]]);
});

test('both log views retain their query scope, loading behavior and preview window', async () => {
    const offline = new Error('offline');
    const rows = [{id: 5}];
    for (const view of ['EmailLog-EmailLog~31ecd969-d45d', 'Emaillog']) {
        const customer = view === 'Emaillog';
        const calls = [];
        const preview = {close: () => calls.push('close')};
        let result = response(200, {count: 1, data: rows});
        const {page, events} = mount(view, {'90ba': {g: search => {
            assert.equal(search, page.search);
            assert.equal(search.search_time, undefined);
            assert.equal(search.uid, customer ? 7 : undefined);
            assert.equal(page.btnLoading && page.tableLoading, true);
            calls.push('request');
            return result;
        }}}, {query: {id: '7'}, window: {open: url => { calls.push(url); return preview; }}});
        page.$urlUpdate = () => calls.push('url');
        page.search.search_time = '';
        await page.getData('loading');
        assert.deepEqual(calls.splice(0), customer ? ['request'] : ['url', 'request']);
        assert.equal(page.tableData, rows);
        assert.equal(page.totalCount, 1);
        result = response(400, {msg: 'log failed'});
        await page.getData('loading');
        assert.equal(page.btnLoading || page.tableLoading, false);
        assert.deepEqual(events, [['error', 'log failed']]);
        result = {then: (_, reject) => reject(offline)};
        await assert.rejects(page.getData('loading'), offline);
        assert.equal(page.btnLoading && page.tableLoading, true);
        calls.length = 0;
        assert.equal(await page.subjectHandleClick(5), undefined);
        await page.subjectHandleClick(6);
        assert.deepEqual(calls, ['/admin/#/email-log-detail1?id=5', 'close', '/admin/#/email-log-detail1?id=6']);
    }
    const {page, events} = mount('EmailLogDetail1', {'90ba': {f: id => {
        assert.equal(id, 5);
        return response(403, {msg: 'detail failed'});
    }}}, {query: {id: '5'}});
    await page.getEmailDetail();
    assert.equal(page.emailDetail, null);
    assert.deepEqual(events, [['error', 'detail failed']]);
});
