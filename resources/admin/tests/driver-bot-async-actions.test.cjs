const assert = require('node:assert/strict');
const path = require('node:path');
const {setImmediate: flush} = require('node:timers/promises');
const {test} = require('node:test');
const vm = require('node:vm');
const {readSource} = require('../tools/source-files.cjs');

function loadView(view, modules = {}, globals = {}) {
    const source = readSource(path.join(__dirname, '../src/views', `${view}.vue`));
    const script = source.match(/<script>([\s\S]*?)<\/script>/)[1];
    assert.doesNotMatch(script, /regeneratorRuntime|["'](?:96cf|1da1)["']/);
    const context = {window: {zjmf_cw_lang: {}}, ...globals};
    for (let index = 0; index < 4; index++) {
        context[`__adminRender${index}`] = () => {};
        context[`__adminStaticRenderFns${index}`] = [];
    }
    const factory = vm.runInNewContext(`(${script.replace('export default ', '')})`, context);
    const required = [];
    const requireModule = id => {
        required.push(id);
        if (id === '2877') return {a: component => ({exports: component})};
        return modules[id];
    };
    requireModule.r = () => {};
    const exports = {};
    factory({}, exports, requireModule);
    return {component: exports.default, required};
}

function response(status, msg, data) {
    return {data: {status, msg, data}};
}

function messages(events) {
    return {
        success: msg => events.push(['success', msg]),
        warning: msg => events.push(['warning', msg]),
        error: msg => events.push(['error', msg]),
    };
}

test('loads the stitched components in the existing dependency order', () => {
    const auth = loadView('AuthenticationSetting');
    assert.deepEqual(auth.required, [
        '4160', 'caad', 'baa5', 'b0c0', 'd3b7', 'ac1f', '25f0', '2532', '1276', '159b',
        'a27e', 'a15b', 'd81d', 'ba28', 'aa47', '6a8e', '2877', '19c5',
    ]);
    assert.equal(typeof auth.component.components.apiSetting.methods.rowDrag, 'function');
    const bot = loadView('AutoReplySetting');
    assert.deepEqual(bot.required, ['4160', '159b', 'b0c0', '5530', '26476', 'c2df', '2877', '39c1', 'ba28']);
    assert.deepEqual(Object.keys(bot.component.components), ['plugInManagement', 'noticeSetting', 'acceptTheSet']);
});

test('certification forms preserve validation results, request data and refresh order', async () => {
    const events = [];
    const failure = new Error('save failed');
    const {component} = loadView('AuthenticationSetting', {a27e: {a(request) {
        events.push([request.url, request.method, request.data]);
        if (request.data.fail) return Promise.reject(failure);
        return response(200, 'saved');
    }}});
    let validate;
    const form = {validate(callback) { validate = callback; return true; }};
    const page = {
        formData: {certifi_select: ['ali']}, settingsFormData: {certifi_type: 'ali'},
        $refs: {elForm: form, elSettingForm: form}, $message: messages(events),
        getData() { events.push('refresh'); return new Promise(() => {}); },
    };
    assert.equal(component.methods.submitForm.call(page), undefined);
    assert.equal(await validate(false), false);
    assert.deepEqual(events, []);
    const saving = validate(true);
    assert.equal(page.btnLoading, true);
    assert.equal(await saving, undefined);
    assert.equal(page.btnLoading, false);
    assert.deepEqual(events.splice(0), [['config_certifi/setting', 'post', page.formData], ['success', 'saved'], 'refresh']);

    assert.equal(component.methods.submitSettingForm.call(page), undefined);
    assert.equal(await validate(true), undefined);
    assert.equal(page.settingsFormData.certifi_select, page.formData.certifi_select);
    assert.deepEqual(events.splice(0), [['certifi_alipay', 'put', page.settingsFormData], 'refresh', ['success', 'saved']]);
    page.settingsFormData.fail = true;
    await assert.rejects(validate(true), error => error === failure);
    assert.equal(page.btnLoading, true);
});

test('driver installation waits for confirmation and drag sends the preceding driver ID', async () => {
    const events = [];
    const failure = new Error('list failed');
    let confirm;
    let drag;
    const tbody = {};
    const {component} = loadView('AuthenticationSetting', {
        ba28: {
            a(module) { assert.equal(module, 'certification'); return Promise.reject(failure); },
            c(payload) { events.push(['install', {...payload}]); return response(200, 'installed'); },
            f(payload) { events.push(['move', {...payload}]); return response(200, 'moved'); },
        },
        aa47: {a: {create(element, options) {
            assert.equal(element, tbody);
            assert.equal(options.animation, 500);
            assert.equal(options.handle, '.el-icon-rank');
            drag = options.onEnd;
        }}},
        '6a8e': {d: () => response(400, 'unavailable')},
    }, {
        document: {querySelector: () => tbody},
        setTimeout(fn, delay) { assert.equal(delay, 500); fn(); },
    });
    const {methods} = component.components.apiSetting;
    const page = {
        moduleName: 'certification',
        tableData: [1, 2, 3].map(id => ({id, module: 'certification'})),
        $lang: {}, $message: messages(events), $confirm: () => confirm.promise,
        getData() { events.push('refresh'); },
    };
    await assert.rejects(methods.getData.call(page), error => error === failure);
    assert.equal(page.tableLoading, true);
    assert.equal(await methods.getGetways.call(page), false);
    confirm = Promise.withResolvers();
    assert.equal(methods.plInstallHandleClick.call(page, 'ali'), undefined);
    confirm.reject(new Error('cancelled'));
    await flush();
    assert.deepEqual(events, []);
    confirm = Promise.withResolvers();
    methods.plInstallHandleClick.call(page, 'ali');
    assert.deepEqual(events, []);
    confirm.resolve();
    await flush();
    assert.deepEqual(events.splice(0), [['install', {name: 'ali', module: 'certification'}], 'refresh', ['success', 'installed']]);

    methods.rowDrag.call(page);
    assert.equal(await drag({oldIndex: 0, newIndex: 0}), false);
    await drag({oldIndex: 2, newIndex: 0});
    await drag({oldIndex: 0, newIndex: 2});
    assert.deepEqual(events, [
        ['move', {id: 3, moduleName: 'certification', pre_id: 0}], ['success', 'moved'], 'refresh',
        ['move', {id: 1, moduleName: 'certification', pre_id: 3}], ['success', 'moved'], 'refresh',
    ]);
});

test('bot QR login preserves polling, request receiver and status error behavior', async () => {
    const events = [];
    const failure = new Error('offline');
    let poll;
    let status = 'pending';
    const api = {
        botLoginReq({id}) { assert.equal(this, api); events.push(['login', id]); return response(200, '', {qrcode: 'qr'}); },
        checkBotStatusReq({id}) {
            events.push(['status', id]);
            if (status instanceof Error) return Promise.reject(status);
            return response(200, '', {state: status});
        },
        botLoginOutReq: () => Promise.reject(failure),
    };
    const {component} = loadView('AutoReplySetting', {'26476': {c: api}}, {
        clearTimeout: id => events.push(['clear', id]),
        setInterval(callback, delay) { poll = callback; events.push(['interval', delay]); return 2; },
    });
    const {methods} = component.components.plugInManagement;
    const page = {timer: 1, $message: messages(events), ...methods};
    page.getAccountList = () => events.push(['accounts', page.imageDialogVisible]);
    const bot = {id: 7};
    assert.equal(await page.loginBot(bot), undefined);
    assert.equal(page.imgSrc, 'qr');
    assert.equal(page.imageDialogVisible, true);
    assert.equal(page.timer, 2);
    assert.deepEqual(events.splice(0), [['login', 7], ['clear', 1], ['interval', 3000]]);
    assert.equal(poll(), undefined);
    await flush();
    assert.deepEqual(events.splice(0), [['status', 7]]);
    assert.equal(page.imageDialogVisible, true);
    status = 'online';
    assert.equal(await page.getLoginStatus(7), undefined);
    assert.equal(page.imageDialogVisible, false);
    assert.deepEqual(events.splice(0), [['status', 7], ['clear', 2], ['accounts', true]]);
    status = failure;
    await assert.rejects(page.getLoginStatus(7), error => error === failure);
    assert.equal(await page.loginOutBot(bot), undefined);
});

test('bot management retains configuration payloads and toggle refreshes on a business error', async () => {
    const events = [];
    const api = {
        installManagementReq(payload) { events.push(['install', {...payload, config: {...payload.config}}]); return response(200, 'installed'); },
        managementSettingReq(payload) { events.push(['setting', {...payload, config: {...payload.config}}]); return Promise.reject(new Error('network')); },
        managementToggleReq(payload) { events.push(['toggle', {...payload}]); return response(400, 'denied'); },
    };
    const {component} = loadView('AutoReplySetting', {'26476': {c: api}, ba28: {a(module) {
        assert.equal(module, 'automatic');
        return response(200, '', [{title: 'Wx'}]);
    }}});
    const {methods} = component.components.plugInManagement;
    const page = {
        rowInfo: {name: 'telegram', id: 7}, dialog: {type: 'install', dialogVisible: true},
        dialogForm: {type: 'self', bot_serve_url: 'server', sign_key: 'synthetic'},
        $message: messages(events), getTableData() { events.push(['refresh', this.dialog.dialogVisible]); },
    };
    assert.equal(await methods.submit.call(page), undefined);
    assert.deepEqual(events.splice(0), [
        ['install', {module: 'automatic', name: 'telegram', config: {type: 'self', bot_serve_url: 'server', sign_key: 'synthetic'}}],
        ['success', 'installed'], ['refresh', false],
    ]);
    page.dialog = {type: 'setting', dialogVisible: true};
    page.dialogForm = {type: 'cloud', app_id: 'id', app_key: 'synthetic', bot_client_url: 'client'};
    assert.equal(await methods.submit.call(page), undefined);
    assert.equal(page.dialog.dialogVisible, true);
    await methods.toggle.call(page, {id: 7, status: 1});
    assert.deepEqual(events, [
        ['setting', {id: 7, module: 'automatic', name: 'telegram', config: {...page.dialogForm}}],
        ['toggle', {id: 7, disable: 1}], ['error', 'denied'], ['refresh', true],
    ]);
    assert.equal(await component.methods.getSmListInfo.call(page), undefined);
    assert.deepEqual({...page.plugInList}, {isQQopen: false, isWXopen: true});
});
