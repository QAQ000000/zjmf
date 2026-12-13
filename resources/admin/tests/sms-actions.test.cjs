const assert = require('node:assert/strict');
const {test} = require('node:test');
const path = require('node:path');
const vm = require('node:vm');
const {parseComponent} = require('vue-template-compiler');
const {readSource} = require('../tools/source-files.cjs');

const src = path.join(__dirname, '../src');
const response = (status, fields = {}) => ({data: {status, ...fields}});
const offline = new Error('offline');
const pending = () => new Promise(() => {});
const tick = () => new Promise(resolve => setImmediate(resolve));

function mount(name, api = {}, id) {
    const events = [];
    const timers = new Map();
    let validate, drag;
    const context = {
        __adminRender0() {}, __adminStaticRenderFns0: [], __adminRender1() {}, __adminStaticRenderFns1: [],
        window: {zjmf_cw_lang: {}, document: {body: {clientWidth: 1000}}},
        document: {querySelector: selector => selector}, location: {href: '/sms'},
        localStorage: {getItem: () => null},
        setTimeout(callback, ms) {
            assert.equal(ms, 500);
            const timer = Symbol();
            timers.set(timer, callback);
            return timer;
        },
        clearTimeout: timer => timers.delete(timer),
    };
    const debounce = {};
    const define = {d: (exports, key, get) => Object.defineProperty(exports, key, {get})};
    const helpers = readSource(path.join(src, 'factories/app~5a11b65b.js')).replace('export default ', '');
    vm.runInNewContext(`(${helpers})`, context)['0:dc57']({}, debounce, define);
    const imports = key => {
        assert.ok(!['96cf', '1da1'].includes(key), `obsolete import ${key}`);
        return {
            2877: {a: component => ({exports: component})}, dc57: debounce,
            aa47: {a: {create: (_body, options) => { drag = options.onEnd; }}}, ...api,
        }[key];
    };
    imports.r = () => {};
    const source = readSource(path.join(src, 'views', `${name}.vue`));
    const script = parseComponent(source).script.content.replace('export default ', '');
    assert.doesNotMatch(script, /regeneratorRuntime/);
    const exports = {};
    vm.runInNewContext(`(${script})`, context)({}, exports, imports);
    const component = exports.default;
    function page(definition) {
        const instance = {
            $lang: new Proxy({}, {get: (_, key) => key}), $route: {query: {id}},
            $refs: {elForm: {validate: callback => { validate = callback; }}},
            $message: Object.fromEntries(['error', 'warning', 'success'].map(type => [type, msg => value(type, msg)])),
            $urlUpdate: () => {}, $valIsNull: item => item == null || item === '',
            $delete: (object, key) => { delete object[key]; }, $set: (object, key, item) => { object[key] = item; },
            $router: {go: offset => value('go', offset)},
        };
        return Object.assign(instance, definition.data.call(instance), definition.methods);
    }
    function value(...args) { events.push(args); }
    return {
        page: page(component), table: component.components && page(component.components.smsSettingsTable),
        events, created: component.created, validate: valid => validate.call({}, valid),
        flushTimer() {
            assert.equal(timers.size, 1);
            const [[id, callback]] = timers;
            timers.delete(id);
            return callback();
        },
        drag: (...args) => drag(...args),
    };
}

test('driver install keeps debounce, undefined return and detached list refresh', async () => {
    const calls = [];
    const {table, events, flushTimer} = mount('Sms', {8180: {
        b: module => { calls.push(module); return pending(); },
        e: payload => { calls.push({...payload}); return response(200, {msg: 'installed'}); },
    }});
    table.plAzClick({name: 'first', sms_type: [{name: 'cn'}]});
    assert.equal(table.plInstallHandleClick(), undefined);
    table.plAzClick({name: 'second', sms_type: [{name: 'cnpro'}]});
    assert.equal(table.plInstallHandleClick(), undefined);
    assert.deepEqual(calls, []);
    assert.equal(flushTimer(), undefined);
    await tick();
    assert.deepEqual(calls, [{name: 'second', module: 'sms', sms_default_send: '0'}, 'sms']);
    assert.deepEqual(events, [['success', 'installed']]);
    assert.equal(table.dialogVisibleAz, false);
    assert.equal(table.tableLoading, true);
});

test('driver drag and removal preserve payloads, early returns and rejected loading', async () => {
    const calls = [];
    const {table, drag, flushTimer, events} = mount('Sms', {8180: {
        h: payload => { calls.push({...payload}); return response(409, {msg: 'drag blocked'}); },
        j: payload => { calls.push({...payload}); throw offline; },
    }, '6a8e': {d: () => response(500)}});
    table.tableData = [{id: 3, module: 'sms'}, {id: 4, module: 'sms'}];
    assert.equal(table.rowDrag(), undefined);
    flushTimer();
    assert.equal(await drag({oldIndex: 0, newIndex: 0}), false);
    await drag({oldIndex: 1, newIndex: 0});
    await drag({oldIndex: 0, newIndex: 1});
    assert.equal(await table.getGetways(), false);
    await table.plToggleHandleClick(4, 'disable');
    assert.equal(table.uninstallDialogVisible, true);
    table.xzMrApi = 'backup';
    table.delRadio = '0';
    await assert.rejects(table.plUnInstallApi(), error => error === offline);
    assert.equal(table.btnLoading, true);
    assert.deepEqual(calls, [
        {id: 4, moduleName: 'sms', pre_id: 0}, {id: 3, moduleName: 'sms', pre_id: 4},
        {id: 4, module: 'sms', sms_default_send_name: 'backup', sms_delete_template: '0'},
    ]);
    assert.deepEqual(events, [['error', 'drag blocked'], ['error', 'drag blocked']]);
});

test('SMS configuration validation keeps refresh detached and uses the configured test provider', async () => {
    const calls = [];
    const {page, events, validate} = mount('Sms', {6770: {
        k: () => { calls.push('refresh'); return pending(); },
        l: payload => { calls.push({...payload}); return response(200, {msg: 'saved'}); },
        j: payload => { calls.push(payload.sms_operator); return Promise.reject(offline); },
    }});
    page.formData = {smg_operator: 'provider', sms_operator_list: ['provider']};
    assert.equal(page.submitForm(), undefined);
    assert.equal(await validate(false), undefined);
    assert.deepEqual(calls, []);
    assert.equal(await validate(true), undefined);
    assert.equal(page.btnLoading, false);
    await assert.rejects(page.testSend(), error => error === offline);
    assert.equal(page.submitLoading, true);
    assert.deepEqual(calls, [{smg_operator: 'provider'}, 'refresh', 'provider']);
    assert.deepEqual(events, [['error', 'complete_required_information'], ['success', 'saved']]);
});

test('template creation and editing keep detached lookups and validation return values', async () => {
    const provider = {label: 'provider', sms_type: [{name: 'cn'}, {name: 'global'}]};
    const calls = [];
    let finishEdit;
    const api = {6770: {
        c: () => response(200, {allowedSmsOperator: [provider], base_args: ['base'], combine: {a: ['extra']}}),
        t: id => { calls.push(id); return new Promise(resolve => { finishEdit = resolve; }); },
        f: ({name}) => { calls.push(name); return pending(); },
        d: () => response(200, {msg: 'created'}), s: () => Promise.reject(offline),
    }};
    const create = mount('SmsCreateTemplate', api);
    assert.equal(await create.page.createTemplatePage(), undefined);
    assert.equal(create.page.formData.sms_operator, 'provider');
    assert.deepEqual([...create.page.base_args], ['base', 'extra']);
    assert.equal(create.page.submitForm(), undefined);
    assert.equal(await create.validate(false), false);
    await create.validate(true);
    assert.deepEqual(create.events, [['success', 'created'], ['go', -1]]);
    const edit = mount('SmsCreateTemplate', api, 7);
    assert.equal(await edit.page.createTemplatePage(), undefined);
    assert.deepEqual(calls, ['provider', 7]);
    finishEdit(response(200, {temp: {range_type: 1, sms_operator: 'provider'}, status: ['ready']}));
    await tick();
    assert.deepEqual(calls, ['provider', 7, 'provider']);
    assert.deepEqual([...edit.page.sms_operatorOptions], [provider]);
    assert.deepEqual(edit.page.statusOptions, ['ready']);
    edit.page.submitForm();
    await assert.rejects(edit.validate(true), error => error === offline);
    assert.equal(edit.page.btnLoading, true);
});

test('send settings keep global provider, row order, save payload and detached refresh', async () => {
    const calls = [];
    let result = () => response(500, {msg: 'unavailable'});
    let save = () => response(200, {msg: 'saved'});
    const {page, events, created} = mount('SmsSendSettings', {6770: {
        i: (...args) => { calls.push(args); return result(); },
        m: form => { calls.push({...form, invoice: [...form.invoice], other: [...form.other]}); return save(); },
    }});
    const rows = [{name: 'invoice'}, {name: 'other'}];
    assert.equal(await page.dataInit(), false);
    result = () => response(200, {
        range_type: 1, sms_setting: {allowedSmsOperator: [], sms_operator_global: 'global', shd_allow_sms_send_global: 1},
        select_temp: [{type: 'invoice', sms_temp_id: 7, is_use: 0}], message_template_lists: {group: rows},
    });
    assert.equal(await page.dataInit('qhSure'), undefined);
    assert.equal(page.formData.sms_operator, 'global');
    assert.equal(page.oldGysVal, 'global');
    assert.equal(rows[1].name, 'invoice');
    assert.equal(rows[1].name_value, 7);
    page.formData.shd_allow_sms_send = 0;
    result = pending;
    assert.equal(await page.submitForm(), undefined);
    assert.equal(page.btnLoading, false);
    assert.equal(await created.call(page), undefined);
    assert.deepEqual(calls, [['', '0'], ['submail', '0'], {
        range_type: '1', sms_operator: 'global', zkg: true, invoice: [7, 0], other: [undefined, undefined],
        shd_allow_sms_send: 0, shd_allow_sms_send_global: 1, sms_operator_global: 'global',
    }, ['', '1'], ['', '1']]);
    page.formData.sms_operator = '';
    assert.equal(await page.submitForm(), undefined);
    assert.deepEqual(events, [['error', 'unavailable'], ['success', 'saved'], ['warning', 'select_suppliers']]);
    page.formData.sms_operator = 'global';
    save = () => Promise.reject(offline);
    await assert.rejects(page.submitForm(), error => error === offline);
    assert.equal(page.btnLoading, true);
});

for (const name of ['Smslog', 'SmsLog-SmsLog~31ecd969-063a']) {
    test(`${name} keeps URL update order, result mapping and rejected loading`, async () => {
        const customer = name === 'Smslog';
        const rows = [{id: 2}];
        let result = () => response(200, {data: rows, count: 1, user_list: [{id: 7, username: 'user'}]});
        const {page, events} = mount(name, {'90ba': {j: query => {
            assert.equal(query.search_time, undefined);
            assert.equal(query.uid, customer ? 7 : undefined);
            return result();
        }}}, '7');
        page.$urlUpdate = query => events.push([page.tableLoading, page.btnLoading, query.search_time]);
        page.search.search_time = '';
        assert.equal(await page.getData('loading'), undefined);
        assert.deepEqual(events[0], customer ? [false, false, ''] : [true, true, undefined]);
        assert.equal(page.search.username, customer ? 'user' : undefined);
        assert.equal(page.tableData, rows);
        assert.equal(page.total, 1);
        result = () => response(500, {msg: 'log error'});
        await page.getData('loading');
        assert.deepEqual(events.at(-1), ['error', 'log error']);
        assert.equal(page.btnLoading, false);
        assert.equal(page.tableLoading, false);
        result = () => Promise.reject(offline);
        await assert.rejects(page.getData('loading'), error => error === offline);
        assert.equal(page.btnLoading, true);
        assert.equal(page.tableLoading, true);
    });
}
