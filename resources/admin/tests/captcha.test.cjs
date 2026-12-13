const assert = require('node:assert/strict');
const {readFileSync} = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');
const {test} = require('node:test');

function loadView(name, services, globals = {}) {
    const vue = readFileSync(path.join(__dirname, '../src/views', name + '.vue'), 'utf8');
    const factory = vue.match(/<script>([\s\S]*?)<\/script>/)[1].replace('export default function', '(function') + ')';
    const exports = {};
    const modules = [];
    const requireModule = id => services[id] || (id === '2877' ? {
        a(component) { modules.push(component); return {exports: component}; },
    } : {});
    requireModule.r = () => {};
    vm.runInNewContext(factory, {
        __adminRender0() {}, __adminRender1() {}, __adminStaticRenderFns0: [], __adminStaticRenderFns1: [],
        ...globals,
    })({}, exports, requireModule);
    return {vue, modules};
}

function mount(component, props = {}) {
    const instance = {...props};
    Object.assign(instance, component.data.call(instance));
    for (const [name, method] of Object.entries(component.methods)) instance[name] = method.bind(instance);
    for (const [name, computed] of Object.entries(component.computed || {})) {
        Object.defineProperty(instance, name, {get: computed.bind(instance)});
    }
    return instance;
}

test('settings consume module schema and preserve masked secrets until replaced', async () => {
    const submissions = [];
    const data = {
        active_driver: 'fixture', trigger_mode: 'threshold', threshold: 5, admin_fallback_image: 1,
        allow_login_id_captcha: 1,
        driver_configs: {fixture: {key: '********', mode: 'one'}},
        drivers: [
            {key: 'image', fields: [{key: 'captcha_combination', type: 'select', default: 1}]},
            {key: 'fixture', fields: [{key: 'key', type: 'password', secret: true},
                {key: 'mode', type: 'radio', default: 'one', options: {one: 'One'}},
                {key: 'visible', type: 'switch', default: true}]},
        ],
    };
    const {vue, modules: [component]} = loadView('Captcha', {a494: {
        e: async () => ({data: {status: 200, data}}),
        E: async payload => { submissions.push(payload); return {data: {status: 200}}; },
    }});
    const instance = mount(component, {$message: {error: assert.fail, success() {}}, $lang: {}});
    await instance.getData();
    assert.match(vue, /v-for="driver in drivers"/);
    assert.match(vue, /field\.type === 'radio'/);
    assert.equal(instance.driverConfig.key, '');
    assert.equal(instance.hasSavedSecret(instance.fields[0]), true);
    assert.equal(instance.driverConfig.visible, true);
    await instance.submitForm();
    assert.equal(submissions[0].active_driver, 'fixture');
    assert.equal(submissions[0].trigger_mode, 'threshold');
    assert.equal(submissions[0].allow_login_id_captcha, 1);
    assert.equal(Object.hasOwn(submissions[0].driver_config, 'key'), false);
    instance.driverConfig.key = 'replacement';
    await instance.submitForm();
    assert.equal(submissions[1].driver_config.key, 'replacement');
    instance.activeDriver = 'image';
    instance.selectDriver();
    assert.equal(instance.driverConfig.captcha_combination, '1');
});

test('admin login challenge switches modes and sends only four public proof fields', async () => {
    const emitted = [];
    const sdk = [];
    const events = [];
    const widget = {
        showCaptcha() {}, destroy() { events.push('destroy'); },
        onSuccess(callback) { this.success = callback; },
        getValidate: () => ({lot_number: 'lot', captcha_output: 'out', pass_token: 'token', gen_time: '42', captcha_key: 'private'}),
    };
    const window = {zjmf_cw_lang: {login: 'Login'}, initGeetest4(config, callback) { sdk.push(config); callback(widget); }};
    const queue = [
        {required: false},
        {required: true, driver: 'image', challenge: {image: 'data:image/png;base64,QUJD'}},
        {required: true, driver: 'geetest', challenge: {
            script_url: 'https://static.geetest.com/v4/gt4.js', product: 'bind', captcha_id: 'fixture',
        }},
        {required: true, driver: 'geetest', challenge: {script_url: 'https://example.invalid/v4/gt4.js'}},
    ];
    const {vue, modules: [component]} = loadView('Login', {'7ded': {
        async f(params) {
            assert.equal(params.format, 'json');
            return {data: {status: 200, data: queue.shift()}};
        },
    }}, {
        window, document: {
            createElement: () => ({}),
            head: {appendChild(script) { assert.equal(script.src, 'https://static.geetest.com/v4/gt4.js'); script.onload(); }},
        },
    });
    const instance = mount(component, {$emit: (...args) => emitted.push(args), $refs: {widget: {replaceChildren() {}}}});
    await instance.getVerify();
    assert.equal(instance.driver, '');
    assert.match(vue, /data\.require_captcha === true \|\| this\.formLabelAlignCaptcha/);
    await instance.getVerify(true);
    assert.equal(instance.driver, 'image');
    assert.equal(instance.captchaImage, 'data:image/png;base64,QUJD');
    await instance.getVerify(true);
    assert.equal(instance.driver, 'geetest');
    assert.equal(sdk[0].product, 'bind');
    widget.success();
    assert.deepEqual(JSON.parse(emitted.at(-1)[1]), {lot_number: 'lot', captcha_output: 'out', pass_token: 'token', gen_time: '42'});
    await instance.getVerify(true);
    assert.equal(instance.retry, true);
    assert.deepEqual(events, ['destroy']);
});
