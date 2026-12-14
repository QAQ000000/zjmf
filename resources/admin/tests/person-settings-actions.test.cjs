const assert = require('node:assert/strict');
const {readFileSync} = require('node:fs');
const path = require('node:path');
const {test} = require('node:test');
const vm = require('node:vm');

const dependencies = {
    Person: ['4160', 'a9e3', 'ac1f', '1276', '159b', 'dc57', '6a8e', 'f6b0', '89d6', '2877'],
    EditPerson: ['caad', '2532', '4aaa', '7ded', 'bbcf', 'admin-alert-contact', 'bot-bindings', 'alternative-auth', '2877'],
    Second: ['4de4', 'caad', '2532', 'a494', 'bbcf', '7ded', '2877'],
    TwiceConfirm: ['caad', 'ac1f', '2532', '1276', 'ce3c', '7ded', 'bbcf', '1319', '2877'],
};

function load(name, modules) {
    const source = readFileSync(path.join(__dirname, `../src/views/${name}.vue`), 'utf8');
    const script = source.split('<script>\n')[1].split('</script>')[0];
    assert.doesNotMatch(script, /regeneratorRuntime|96cf|1da1/);
    assert.ok(source.trimEnd().split('\n').length <= 600);

    const events = [];
    const factory = vm.runInNewContext(`(${script.replace('export default ', '')})`, {
        __adminRender0() {}, __adminStaticRenderFns0: [],
        document: {body: {clientWidth: 1024}},
        window: {document: {body: {clientWidth: 1024}}, zjmf_cw_lang: {}},
        sessionStorage: {setItem: (...args) => events.push(['storage', ...args])},
    });
    const exports = {};
    const loaded = [];
    factory({}, exports, Object.assign(id => {
        loaded.push(id);
        if (id === '2877') return {a: component => ({exports: component})};
        return modules[id] ?? {};
    }, {r() {}}));
    assert.deepEqual(loaded, dependencies[name]);

    const component = exports.default;
    const page = {
        $lang: {no_relevant_data_could_be_found: 'no matches', update_success: 'updated'},
        $message: Object.assign(
            ({type, message}) => events.push([type, message]),
            {error: message => events.push(['error', message]), success: message => events.push(['success', message])},
        ),
        $router: {push: ({path, query}) => events.push(['push', path, query.id])},
    };
    Object.assign(page, component.data.call(page), component.methods);
    return {component, page, events};
}

const response = (status, data, msg) => ({data: {status, data, msg}});

test('customer lookup uses the current username and keeps callback and status handling', async () => {
    const matches = [{id: 3, username: 'match'}];
    const {page, events} = load('Person', {f6b0: {u(id, params) {
        assert.equal(id, 12);
        assert.equal(params.username, page.username);
        if (params.username === 'blocked') return response(403, null, 'blocked');
        return response(200, params.username === 'match' ? matches : []);
    }}});
    page.id = 12;
    page.username = 'match';
    assert.equal(await page.querySearchAsync('unused', rows => {
        assert.equal(rows, matches);
        return 'ignored';
    }), undefined);
    page.username = 'empty';
    await page.querySearchAsync('unused', ([row]) => {
        assert.equal(row.username, 'no matches');
        assert.equal(row.type, 'notFound');
    });
    page.username = 'blocked';
    assert.equal(await page.querySearchAsync('unused', () => assert.fail('unexpected callback')), undefined);
    assert.deepEqual(events, [['error', 'blocked']]);
});

test('customer data and options start in order and preserve form normalization', async () => {
    const calls = [];
    const profile = {
        language: '', province: 'P', city: 'C', region: 'R', phone_code: '86', status: '2',
        defaultgateway: 'bank', aff_id_username: 'partner', avatar: '/avatar',
    };
    const payload = {
        profile, currencies: ['CNY'], client_status: ['active'], language: {zh: '中文'},
        custom: [{id: 4}], custom_value: [{id: 4, value: 'note'}], sale: ['seller'],
    };
    const {component, page, events} = load('Person', {
        f6b0: {s: id => { calls.push(['profile', id]); return {data: payload}; }},
        '6a8e': {
            d: () => { calls.push('gateways'); return {data: {status: 200, gateway: ['bank']}}; },
            b: () => { calls.push('groups'); return response(500, null, 'groups failed'); },
            h: () => { calls.push('countries'); return {data: {status: 200, sms_country: ['CN']}}; },
        },
    });
    page.$route = {query: {id: 21}};
    assert.equal(component.created.call(page), undefined);
    assert.deepEqual(calls, [['profile', 21], 'gateways', 'groups', 'countries']);
    assert.equal(page.customerForm.client_id, undefined);
    await Promise.resolve();
    assert.equal(page.customerForm, profile);
    assert.equal(profile.language, 'zh');
    assert.equal(profile.client_id, 21);
    assert.equal(profile.phone_code, 86);
    assert.equal(profile.status, 2);
    assert.deepEqual([...page.selectedOptions], ['P', 'C', 'R']);
    assert.equal(page.customForm[4], 'note');
    assert.equal(page.username, 'partner');
    assert.equal(page.imageUrl, '/avatar');
    assert.equal(page.sale_idOptions, payload.sale);
    assert.deepEqual(page.gatewayOptions, ['bank']);
    assert.equal(page.client_groupsOptions.length, 0);
    assert.deepEqual(page.sms_countryOptions, ['CN']);
    assert.deepEqual(events, [['error', 'groups failed']]);
});

test('customer save preserves validation callback result, payload, and loading on rejection', async () => {
    const offline = new Error('offline');
    let result = () => response(200);
    const requests = [];
    const {page, events} = load('Person', {f6b0: {n(payload) {
        requests.push(payload);
        return result();
    }}});
    let validate;
    page.$refs = {customerFormRef: {validate: callback => { validate = callback; }}};
    page.$qs = {stringify: form => {
        assert.equal(form, page.customerForm);
        assert.equal(form.custom[2], 'note');
        assert.equal(form.avatar, '');
        return 'encoded';
    }};
    page.id = 17;
    page.customList = [{id: 2}];
    page.customForm = {2: 'note'};
    page.customerForm.avatar = 'old';

    assert.equal(page.editCustomer(), undefined);
    assert.equal(page.customerForm.avatar, '');
    assert.equal(await validate(false), false);
    assert.deepEqual(requests, []);
    const save = validate(true);
    assert.equal(page.btnLoading, true);
    assert.equal(await save, undefined);
    assert.equal(page.btnLoading, false);
    assert.deepEqual(requests, ['encoded']);
    assert.deepEqual(events, [
        ['success', 'updated'], ['push', '/customer-view/abstract', 17], ['storage', 'navIndex', 'abstract'],
    ]);

    result = () => response(500, null, 'save failed');
    assert.equal(await validate(true), undefined);
    assert.equal(page.btnLoading, false);
    assert.deepEqual(events.at(-1), ['error', 'save failed']);
    result = () => Promise.reject(offline);
    await assert.rejects(validate(true), error => error === offline);
    assert.equal(page.btnLoading, true);
});

for (const name of ['EditPerson', 'Second', 'TwiceConfirm']) {
    test(`${name} preserves common verification settings and return values`, async () => {
        const offline = new Error('offline');
        let result = () => response(403);
        const {page, events} = load(name, {
            '7ded': {b: () => result()},
            'admin-alert-contact': {values: () => ({})},
        });
        const before = page.second_verify_admin;
        assert.equal(await page.getCommonData(), false);
        assert.equal(page.second_verify_admin, before);
        assert.deepEqual(events, []);

        const actions = ['modify_password'];
        result = () => response(200, {second_verify_admin: '1', second_verify_action_admin: actions});
        assert.equal(await page.getCommonData(), undefined);
        assert.equal(page.second_verify_admin, 1);
        assert.equal(page.second_verify_action_admin, actions);
        result = () => Promise.reject(offline);
        await assert.rejects(page.getCommonData(), error => error === offline);
    });
}

test('Second filters empty settings and starts its refresh before clearing save state', async () => {
    const settings = {
        second_verify_home: '1', second_verify_admin: '1',
        second_verify_action_home_type: ['', 'sms'], second_verify_action_home: [0, '', 'login'],
        second_verify_action_admin: ['', 'second_verify_set'],
    };
    const calls = [];
    let listResult = () => response(200, settings);
    let saveResult = () => response(200, null, 'saved');
    const {page, events} = load('Second', {a494: {
        D: () => listResult(),
        C: form => { calls.push(form); return saveResult(); },
    }});
    await page.getPageData();
    assert.equal(page.pageData, settings);
    assert.deepEqual([...page.formData.second_verify_action_home_type], ['sms']);
    assert.deepEqual([...page.formData.second_verify_action_home], [0, 'login']);
    assert.deepEqual([...page.formData.second_verify_action_admin], ['second_verify_set']);
    listResult = () => response(500, null, 'list failed');
    assert.equal(await page.getPageData(), undefined);
    assert.equal(page.pageData, settings);
    assert.deepEqual(events.pop(), ['error', 'list failed']);

    let validate;
    page.$refs = {elForm: {validate: callback => { validate = callback; }}};
    page.second_verify_admin = 1;
    page.second_verify_action_admin = ['second_verify_set'];
    assert.equal(page.submitForm(), undefined);
    assert.equal(await validate(false), false);
    assert.equal(await validate(true), undefined);
    assert.equal(page.secondVerifyVis, true);
    assert.deepEqual(calls, []);

    let finishRefresh;
    listResult = () => {
        assert.equal(page.btnLoading, true);
        assert.equal(page.secondVerifyVis, true);
        assert.deepEqual(events, []);
        return new Promise(resolve => { finishRefresh = resolve; });
    };
    assert.equal(await page.submitApi(), undefined);
    assert.equal(calls[0], page.formData);
    assert.equal(page.btnLoading, false);
    assert.equal(page.secondVerifyVis, false);
    assert.deepEqual(events, [['success', 'saved']]);
    finishRefresh(response(200, settings));

    page.secondVerifyVis = true;
    saveResult = () => response(500, null, 'save failed');
    assert.equal(await page.submitApi(), undefined);
    assert.equal(page.secondVerifyVis, true);
    assert.equal(page.btnLoading, false);
    assert.deepEqual(events.at(-1), ['error', 'save failed']);

    const offline = new Error('offline');
    saveResult = () => Promise.reject(offline);
    await assert.rejects(page.submitApi(), error => error === offline);
    assert.equal(page.btnLoading, true);
});
