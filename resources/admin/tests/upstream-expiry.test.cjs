const assert = require('node:assert/strict');
const {readFileSync} = require('node:fs');
const {join} = require('node:path');
const vm = require('node:vm');
const {test} = require('node:test');

function load(source, services = {}, localStorage = {getItem: () => null}) {
    const script = readFileSync(join(__dirname, '../src', source), 'utf8').match(/<script>([\s\S]*?)<\/script>/)[1];
    const factory = vm.runInNewContext('(' + script.replace('export default ', '') + ')', {
        __adminRender0() {}, __adminStaticRenderFns0: [], window: {zjmf_cw_lang: {}, document: {body: {clientWidth: 1440}}},
        localStorage, Object, Array, Number,
    });
    const requireModule = id => services[id] || (id === '2877' ? {a: component => ({exports: component})} : {});
    requireModule.r = () => {};
    const exports = {};
    factory({}, exports, requireModule);
    return exports;
}

function mount(component, props = {}) {
    const page = {...props};
    Object.assign(page, component.data.call(page));
    for (const [key, method] of Object.entries(component.methods)) page[key] = method.bind(page);
    return page;
}

const contacts = load('components/AdminAlertContact.vue');
const feedback = {$message: {success() {}, warning: assert.fail, error: assert.fail}};
const rules = {
    enabled: 1, frequency: 'hourly', direction: 'both', diff_days: 1, max_alerts: 3,
    host_statuses: ['Active', 'Suspended'], admin_ids: [4], channels: ['email', 'sms'], sms_template_id: 2,
};
const ok = data => ({data: {status: 200, data}});

test('personal contacts can be edited and cleared with second verification and an empty password', async () => {
    const saves = [];
    const page = mount(load('views/EditPerson.vue', {
        'admin-alert-contact': contacts,
        '4aaa': {
            b: async () => ok({user: {
                user_email: 'previous@example.test', mobile: '+86-13800138000',
                other_contact_type: 'wecom', other_contact_configured: true, other_contact: 'https://example.test/key',
                user_pass: 'fixture-hash',
            }, lang: {CN: '中文'}}),
            a: async data => { saves.push(data); return ok({}); },
        },
    }).default, {
        ...feedback, $lang: {}, reload() {},
        $refs: {elForm: {validate: callback => callback(true), clearValidate() {}}},
    });
    await page.getAdminData();
    assert.equal(page.formData.mobile, '+86-13800138000');
    assert.equal(page.formData.other_contact, '');
    assert.equal(page.formData.user_pass, '');
    await page.editAdminDataApi();
    assert.equal(Object.hasOwn(saves[0], 'other_contact'), false);
    assert.equal(Object.hasOwn(saves[0], 'other_contact_type'), false);
    assert.equal(Object.hasOwn(saves[0], 'other_contact_configured'), false);
    saves.length = 0;
    contacts.default.methods.setType.call({form: page.formData}, '');
    assert.equal(page.formData.other_contact, '');
    page.resetForm();
    assert.equal(page.formData.other_contact_type, 'wecom');
    contacts.default.methods.setType.call({form: page.formData}, '');
    page.formData.user_email = 'updated@example.test';
    page.second_verify_admin = 1;
    page.second_verify_action_admin = ['modify_password'];
    page.submitForm();
    assert.equal(page.secondVerifyVis, true);
    assert.deepEqual(saves, []);
    await page.secondeVerifySuccess('123456');
    assert.equal(saves[0].code, '123456');
    assert.equal(saves[0].user_pass, '');
    assert.equal(saves[0].other_contact_type, '');
    assert.equal(saves[0].other_contact, '');
    assert.equal(saves[0].user_email, 'updated@example.test');
});

test('admin create and edit payloads include contact fields, with reset restoring loaded values', () => {
    const page = mount(load('views/AdminEdit.vue', {'admin-alert-contact': contacts}).default,
        {$lang: {}, $refs: {elForm: {resetFields() {}}}});
    const entered = {mobile: '+1-2025550199', other_contact_type: 'text', other_contact: 'On call'};
    Object.assign(page.formData, entered);
    page.assignment();
    for (const [key, value] of Object.entries(entered)) assert.equal(page.submitFormInfo[key], value);
    page.savedContact = contacts.values({...entered, other_contact_configured: true});
    contacts.default.methods.setType.call({form: page.formData}, '');
    page.assignment();
    assert.equal(page.submitFormInfo.other_contact, '');
    assert.equal(page.submitFormInfo.other_contact_type, '');
    page.resetForm();
    assert.equal(page.formData.other_contact_type, 'text');
    assert.equal(page.formData.other_contact, '');
    page.assignment();
    assert.equal(Object.hasOwn(page.submitFormInfo, 'other_contact_type'), false);
    assert.equal(Object.hasOwn(page.submitFormInfo, 'other_contact'), false);
    page.formData.other_contact = 'New number';
    page.assignment();
    assert.equal(page.submitFormInfo.other_contact, 'New number');
    assert.equal(page.submitFormInfo.other_contact_type, 'text');
});

test('editing administrator details sanitizes browser storage and only dispatches a display profile', async () => {
    const storage = new Map([['userInfo', JSON.stringify({id: '12', user_login: 'operator', user_pass: 'old-hash', other_contact: 'old-hook'})]]);
    const localStorage = {
        getItem: key => storage.get(key) ?? null,
        setItem: (key, value) => storage.set(key, value),
        removeItem: key => storage.delete(key),
    };
    const user = {id: 12, user_login: 'operator', user_nickname: 'Operator', user_pass: 'fixture-hash',
        other_contact: 'fixture-hook', other_contact_type: 'webhook', other_contact_configured: true};
    const dispatched = [];
    const page = mount(load('views/AdminEdit.vue', {'admin-alert-contact': contacts,
        c9da: {d: async () => ({data: {status: 200, user, depts: [], roles: [], dept_select: []}})},
    }, localStorage).default, {...feedback, $lang: {}, $route: {query: {id: 12}},
        $store: {dispatch: (action, payload) => dispatched.push([action, JSON.parse(JSON.stringify(payload))])},
    });

    await page.editInit();
    const expected = {id: 12, user_login: 'operator', user_nickname: 'Operator'};
    assert.deepEqual(JSON.parse(localStorage.getItem('userInfo')), expected);
    assert.deepEqual(dispatched, [['addmanagerInfo', expected]]);
    assert.equal(page.formData.other_contact, '');
    assert.equal(page.savedContact.other_contact_configured, true);
    assert.equal(Object.hasOwn(page.formData, 'user_pass'), false);
});

test('the cached administrator profile is scrubbed even without opening a form', () => {
    let raw = JSON.stringify({id: 12, user_login: 'operator', user_pass: 'old-hash', other_contact: 'old-hook'});
    const storage = {getItem: () => raw, setItem: (_, value) => { raw = value; }, removeItem: () => { raw = null; }};
    contacts.readProfile(storage);
    assert.deepEqual(JSON.parse(raw), {id: 12, user_login: 'operator', user_nickname: ''});
    raw = JSON.stringify('invalid profile');
    assert.equal(contacts.readProfile(storage), null);
    assert.equal(raw, null);
});

test('monitor saves only rule inputs and keeps a conflict on the current page', async () => {
    const calls = [];
    let result = {data: {status: 409, msg: '已有到期巡检正在运行'}};
    const warnings = [];
    const summary = {checked: 3, mismatch: 2, error: 0, delivery: {sent: 1, skipped: 0, failed: 0}};
    const page = mount(load('views/UpstreamExpiryMonitor.vue', {a27e: {a: {
        get: async (url, options) => {
            calls.push([url, options.params]);
            return url.endsWith('/config') ? ok({
                config: {...rules, last_run_at: 5},
                last_run: {}, admins: [], sms_templates: [], suppliers: [], host_status_options: [],
            }) : ok({list: [{id: 1}], count: 1});
        },
        post: async (url, body, options) => {
            calls.push([url, JSON.parse(JSON.stringify(body)), [...options.localStatuses]]);
            return url.endsWith('/config') ? ok(body) : result;
        },
    }}}).default, {$message: {...feedback.$message, warning: message => warnings.push(message)}});
    await page.loadConfig();
    page.rules.frequency = 'daily';
    await page.save();
    assert.deepEqual(calls[1], ['upstream_expiry_monitor/config', {...rules, frequency: 'daily'}, [401, 409]]);
    await page.run();
    assert.deepEqual(warnings, ['已有到期巡检正在运行']);
    assert.equal(page.running, false);
    assert.equal(calls.length, 3);

    result = ok(summary);
    await Promise.all([page.run(), page.run()]);
    assert.deepEqual(calls.slice(3).map(([url]) => url),
        ['upstream_expiry_monitor/run', 'upstream_expiry_monitor/list', 'upstream_expiry_monitor/logs']);
    assert.equal(page.lastRun, summary);
    page.tables.list.query.status = 'mismatch';
    await page.setPage('list', 2);
    await page.sortList({prop: 'diff_days', order: 'ascending'});
    assert.deepEqual(calls.at(-1), ['upstream_expiry_monitor/list', {
        page: 1, limit: 20, status: 'mismatch', order: 'diff_days', sort: 'asc',
    }]);
});

test('monitor fetches a full alert log only on demand and ignores closed requests', async () => {
    const calls = [];
    let resolveDetail;
    const page = mount(load('views/UpstreamExpiryMonitor.vue', {a27e: {a: {
        get: async (url, {params}) => {
            calls.push([url, params]);
            return params.id ? new Promise(resolve => { resolveDetail = resolve; }) : ok({list: [{id: 4}], count: 1});
        },
    }}}).default, feedback);
    await page.loadTable('logs');
    assert.equal(calls.length, 1);
    assert.equal(page.logDetail.row, null);

    const closed = page.openLog(4);
    assert.deepEqual(JSON.parse(JSON.stringify(calls[1])), ['upstream_expiry_monitor/logs', {id: 4}]);
    assert.equal(page.logDetail.loading, true);
    page.closeLog();
    resolveDetail(ok({id: 4, summary: 'Old'}));
    await closed;
    assert.equal(page.logDetail.row, null);

    const opened = page.openLog(5);
    resolveDetail(ok({id: 5, host_ids: [1, 2], summary: 'Full log'}));
    await opened;
    assert.equal(page.logDetail.row.summary, 'Full log');
    assert.equal(page.logDetail.loading, false);
});
