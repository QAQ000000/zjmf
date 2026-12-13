const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');
const {test} = require('node:test');
const {parseComponent, compile, compileToFunctions} = require('vue-template-compiler');
const Schema = require('async-validator');
const Vue = require('vue');

const descriptor = parseComponent(fs.readFileSync(path.join(__dirname, '../src/views/Safe.vue'), 'utf8'));
const plain = value => JSON.parse(JSON.stringify(value));
const defaults = {
    required_pwstrength: 'alpha_num', admin_login_pair_limit: 5, admin_login_ip_limit: 30,
    admin_login_window: 300, admin_login_cooldown: 300,
    client_login_pair_limit: 5, client_login_ip_limit: 30,
    client_login_window: 300, client_login_cooldown: 300,
    resource_api_login_pair_limit: 5, resource_api_login_ip_limit: 30,
    resource_api_login_window: 300, resource_api_login_cooldown: 300,
    password_reset_code_ttl: 600, password_reset_max_attempts: 5,
    oauth_redirect_allowlist: '',
    client_email_code_login: 0, admin_email_code_login: 0,
};
const success = (config = {}) => ({data: {status: 200, data: {
    config_value: {...defaults, ...config}, pass_strength_list: {none: '不限', alpha_num: '字母数字'},
}}});
const deferred = () => {
    let resolve;
    const promise = new Promise(done => {resolve = done;});
    return {promise, resolve};
};
const tick = () => new Promise(resolve => setImmediate(resolve));

function fixture(get = async () => success(), post = async () => ({data: {status: 200, msg: '已保存'}})) {
    const requests = [], messages = [], clears = [];
    const factory = vm.runInNewContext('(' + descriptor.script.content.replace('export default ', '') + ')', {
        __adminRender0() {}, __adminStaticRenderFns0: [], URL,
    });
    const modules = {'2877': {a: component => ({exports: component})}, a494: {
        m: get, y: payload => {requests.push(plain(payload)); return post(payload);},
    }};
    const requireModule = id => modules[id] || {};
    requireModule.r = () => {};
    const exports = {};
    factory({}, exports, requireModule);
    const component = exports.default;
    const attach = page => {
        page.$lang = {save_the_changes: '保存', cancel_changes: '取消', pwd_strength: '密码强度'};
        page.$message = message => messages.push(plain(message));
        page.$refs = {generalSafeForm: {
            clearValidate: () => clears.push(true),
            validate(callback) {
                new Schema(page.generalSafeFormRules).validate(page.generalSafeFormData, errors => callback(!errors));
            },
        }};
        return page;
    };
    const page = attach(component.data());
    for (const [name, method] of Object.entries(component.methods)) page[name] = method.bind(page);
    const renderPage = () => {
        const rendered = compileToFunctions(descriptor.template.content);
        const vue = new Vue({...rendered, data: () => component.data(), methods: component.methods});
        return attach(vue);
    };
    return {page, component, requests, messages, clears, renderPage};
}

function findNode(nodes, matches) {
    for (const node of nodes) {
        if (matches(node)) return node;
        const child = findNode(node.children || [], matches);
        if (child) return child;
    }
}

function inputs(vue) {
    return vue.policyFields.map(field => {
        const item = findNode([vue._render()], node => node.tag === 'el-form-item' && node.data?.attrs.prop === field.key);
        return findNode([item], node => node.tag === 'el-input-number');
    });
}

test('compiled settings form exposes fourteen bounded policies and submits rendered input changes only', async () => {
    assert.deepEqual(compile(descriptor.template.content).errors, []);
    assert.doesNotMatch(descriptor.template.content, /invalid_logins_banlength|_tips/);
    const {renderPage, requests, messages} = fixture(async () => success({
        admin_login_pair_limit: '8', invalid_logins_banlength: 60, secret: 'never-post',
        client_passkey_login: 1, admin_passkey_login: 1,
        client_login_pair_limit: '6', client_login_ip_limit: '40', client_login_window: '120', client_login_cooldown: '180',
    }));
    const vue = renderPage();
    let tree = vue._render();
    let save = findNode([tree], node => node.tag === 'el-button' && node.data?.attrs.type === 'primary');
    assert.equal(save.data.attrs.disabled, true, 'defaults cannot be saved before the first successful read');
    await vue.getData();
    const fields = inputs(vue);
    assert.equal(fields.length, 14);
    fields.forEach((input, index) => {
        assert.equal(input.data.attrs.min, vue.policyFields[index].min);
        assert.equal(input.data.attrs.max, vue.policyFields[index].max);
        assert.equal(input.data.attrs.disabled, false);
    });
    assert.equal(fields[0].data.model.value, 8);
    fields[0].data.model.callback(9);
    const clientChanges = {client_login_pair_limit: 7, client_login_ip_limit: 50, client_login_window: 90, client_login_cooldown: 150};
    for (const [key, value] of Object.entries(clientChanges)) {
        const index = vue.policyFields.findIndex(field => field.key === key);
        assert.equal(typeof fields[index].data.model.value, 'number', 'stored numeric strings populate numeric inputs');
        fields[index].data.model.callback(value);
    }
    tree = vue._render();
    save = findNode([tree], node => node.tag === 'el-button' && node.data?.attrs.type === 'primary');
    assert.equal(save.data.attrs.disabled, false);
    assert.equal(await save.data.on.click(), true);
    assert.deepEqual(requests, [{...defaults, admin_login_pair_limit: 9, ...clientChanges}]);
    assert.deepEqual(messages, [{message: '已保存', type: 'success'}]);
    vue.$destroy();
});

test('all numeric policies reject blanks, non-finite, fractional and out-of-range values', async () => {
    const {page, requests} = fixture();
    await page.getData();
    for (const field of page.policyFields) {
        for (const invalid of [undefined, null, '', ' ', '5', NaN, Infinity, field.min - 1, field.max + 1, field.min + 0.5, 0]) {
            page.generalSafeFormData[field.key] = invalid;
            assert.equal(await page.submitForm(), false, field.key + ': ' + String(invalid));
        }
        for (const valid of [field.min, field.max]) {
            page.generalSafeFormData[field.key] = valid;
            assert.equal(await page.submitForm(), true, field.key + ': ' + valid);
            assert.equal(requests.at(-1)[field.key], valid);
        }
        page.generalSafeFormData[field.key] = defaults[field.key];
    }
    assert.equal(requests.length, 28);
    page.generalSafeFormData.required_pwstrength = '';
    assert.equal(await page.submitForm(), false);
    page.generalSafeFormData.required_pwstrength = 'unknown';
    assert.equal(await page.submitForm(), false);
    assert.equal(requests.length, 28);
});

test('save is whitelisted even if unexpected response fields are added to the local form', async () => {
    const {page, requests} = fixture();
    await page.getData();
    Object.assign(page.generalSafeFormData, {invalid_logins_banlength: 0, unexpected: 'value'});
    assert.equal(await page.submitForm(), true);
    assert.deepEqual(requests, [defaults]);
});

test('transport and business read failures preserve inputs and block saving initial defaults', async () => {
    let mode = 'network';
    const {page, requests, messages} = fixture(async () => {
        if (mode === 'network') throw new Error('网络失败');
        if (mode === 'business') return {data: {status: 400, msg: '读取失败'}};
        return success();
    });
    assert.equal(await page.getData(), false);
    assert.equal(await page.submitForm(), false);
    assert.equal(page.formReady, false);
    assert.equal(page.loading, false);
    mode = 'business';
    assert.equal(await page.getData(), false);
    mode = 'success';
    assert.equal(await page.getData(), true);
    page.generalSafeFormData.admin_login_pair_limit = 12;
    mode = 'business';
    assert.equal(await page.resetForm(), false);
    assert.equal(page.generalSafeFormData.admin_login_pair_limit, 12);
    assert.deepEqual(requests, []);
    assert.deepEqual(messages.map(message => message.message), ['网络失败', '读取失败', '读取失败']);
});

test('cancel reloads server values without resetting fields before a successful response', async () => {
    let config = {};
    const {renderPage, clears} = fixture(async () => success(config));
    const vue = renderPage();
    await vue.getData();
    inputs(vue)[0].data.model.callback(17);
    config = {admin_login_pair_limit: '4'};
    const cancel = findNode([vue._render()], node => node.tag === 'el-button' && node.data?.attrs.type !== 'primary');
    assert.equal(await cancel.data.on.click(), true);
    assert.equal(inputs(vue)[0].data.model.value, 4);
    assert.equal(clears.length, 2);
    vue.$destroy();
});

test('business and transport save failures retain the form and permit retry', async () => {
    let network = false;
    const {page, requests, messages} = fixture(undefined, async () => {
        if (network) throw new Error('网络失败');
        return {data: {status: 400, msg: '保存被拒绝'}};
    });
    await page.getData();
    page.generalSafeFormData.admin_login_pair_limit = 12;
    assert.equal(await page.submitForm(), false);
    assert.equal(page.generalSafeFormData.admin_login_pair_limit, 12);
    assert.equal(page.saving, false);
    network = true;
    assert.equal(await page.submitForm(), false);
    assert.equal(page.generalSafeFormData.admin_login_pair_limit, 12);
    assert.equal(page.saving, false);
    assert.equal(requests.length, 2);
    assert.deepEqual(messages.map(message => message.message), ['保存被拒绝', '网络失败']);
});

test('pending save and load disable interaction and suppress duplicate submissions', async () => {
    const response = deferred();
    const {renderPage, requests} = fixture(undefined, () => response.promise);
    const vue = renderPage();
    await vue.getData();
    const enabledKeys = inputs(vue).map(input => input.key);
    const pending = vue.submitForm();
    await tick();
    assert.equal(vue.saving, true);
    assert.ok(inputs(vue).every(input => input.data.attrs.disabled === true));
    inputs(vue).forEach((input, index) => {
        assert.notEqual(input.key, enabledKeys[index], 'Element UI 2.13 writes aria-disabled only at mount');
        assert.equal(input.data.model.value, defaults[vue.policyFields[index].key]);
    });
    const cancel = findNode([vue._render()], node => node.tag === 'el-button' && node.data?.attrs.type !== 'primary');
    assert.equal(cancel.data.attrs.disabled, true);
    assert.equal(await vue.submitForm(), false);
    assert.equal(await vue.resetForm(), false);
    assert.equal(requests.length, 1);
    response.resolve({data: {status: 200}});
    assert.equal(await pending, true);
    assert.equal(vue.saving, false);
    assert.deepEqual(inputs(vue).map(input => input.key), enabledKeys);
    vue.loading = true;
    inputs(vue).forEach((input, index) => assert.notEqual(input.key, enabledKeys[index]));
    assert.equal(await vue.submitForm(), false);
    assert.equal(await vue.resetForm(), false);
    const save = findNode([vue._render()], node => node.tag === 'el-button' && node.data?.attrs.type === 'primary');
    assert.equal(save.data.attrs.disabled, true);
    vue.$destroy();
});

test('stale and destroyed reads cannot overwrite the latest form or show stale errors', async () => {
    const first = deferred(), second = deferred(), third = deferred();
    const reads = [first, second, third];
    const {page, component, messages} = fixture(() => reads.shift().promise);
    const oldRead = page.getData();
    const latestRead = page.getData();
    second.resolve(success({admin_login_pair_limit: 9}));
    assert.equal(await latestRead, true);
    first.resolve({data: {status: 400, msg: '旧请求失败'}});
    assert.equal(await oldRead, false);
    assert.equal(page.generalSafeFormData.admin_login_pair_limit, 9);
    assert.equal(page.loading, false);
    const destroyedRead = page.getData();
    component.beforeDestroy.call(page);
    third.resolve(success({admin_login_pair_limit: 2}));
    assert.equal(await destroyedRead, false);
    assert.equal(page.generalSafeFormData.admin_login_pair_limit, 9);
    assert.deepEqual(messages, []);
});

test('rendered callback textarea saves only its value and rejects invalid address lists', async () => {
    const {renderPage, requests} = fixture();
    const vue = renderPage();
    await vue.getData();
    const textarea = findNode([vue._render()], node => node.tag === 'el-input' && node.data?.attrs.type === 'textarea');
    assert.equal(textarea.data.attrs.maxlength, 8192);
    assert.equal(textarea.data.attrs.disabled, false);
    const allowlist = 'https://partner.example.invalid/callback?keep=1#return\nhttps://second.example.invalid/oauth';
    textarea.data.model.callback(allowlist);
    assert.equal(await vue.submitForm(), true);
    assert.equal(requests.at(-1).oauth_redirect_allowlist, allowlist);
    const list = Array.from({length: 51}, (_, i) => 'https://partner.example.invalid/callback/' + i).join('\n');
    for (const value of ['javascript:alert(1)', '//partner.example.invalid/callback',
        'https://user:pass@partner.example.invalid/callback', 'https://*.example.invalid/callback', list, null, 'x'.repeat(8193)]) {
        vue.generalSafeFormData.oauth_redirect_allowlist = value;
        assert.equal(await vue.submitForm(), false);
    }
    assert.equal(requests.length, 1);
    vue.generalSafeFormData.oauth_redirect_allowlist = '';
    assert.equal(await vue.submitForm(), true);
    assert.equal(requests.at(-1).oauth_redirect_allowlist, '');
    vue.$destroy();
});
