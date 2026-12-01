const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');
const { webcrypto } = require('node:crypto');

const asset = path.resolve(__dirname, '../../public/themes/clientarea/QRuser/assets/js/captcha.js');
const purpose = 'allow_login_email_captcha';
const url = 'https://static.geetest.com/v4/gt4.js';
const image = 'data:image/png;base64,QUJD';
const wait = async () => { await new Promise(resolve => setImmediate(resolve)); };
const fields = {
    image: '[data-captcha-image]', input: '[name="captcha"]', payload: '[name="captcha_payload"]',
    instance: '[name="captcha_instance"]', widget: '[data-captcha-widget]', show: '[data-captcha-show]',
    retry: '[data-captcha-retry]', picture: '[data-captcha-picture]', refresh: '[data-captcha-refresh]',
    content: '[data-captcha-content]', layout: '[data-captcha-layout]',
};

function element() {
    return {
        hidden: true, value: '', disabled: true,
        addEventListener(event, callback) { this[event] = callback; },
        removeAttribute(name) { delete this[name]; },
        replaceChildren() {},
    };
}

function form() {
    const elements = Object.fromEntries(Object.entries(fields).map(([name]) => [name, element()]));
    elements.image.closest = () => elements.picture;
    const scope = {querySelector: () => null, querySelectorAll: () => [root]};
    const root = {
        dataset: {captchaPurpose: purpose}, isConnected: true,
        querySelector: selector => elements[Object.keys(fields).find(name => fields[name] === selector)],
        closest: () => scope, getClientRects: () => [1], hasAttribute: () => false,
    };
    return {root, elements, scope};
}

async function run() {
    const first = form();
    const second = form();
    const requests = [];
    const widgets = [];
    const scripts = [];
    const responses = [
        {required: false}, {required: true, driver: 'image', challenge: {image}},
        {required: true, driver: 'image', challenge: {image}},
        {required: true, driver: 'image', challenge: {image}},
        {required: true, driver: 'geetest', challenge: {script_url: url, product: 'bind', captcha_id: 'public-id'}},
        {required: true, driver: 'geetest', challenge: {script_url: 'https://static.geetest.com.evil.test/v4/gt4.js'}},
    ];
    const sandbox = {
        crypto: webcrypto, Uint8Array, URLSearchParams,
        MutationObserver: class { observe() {} },
        document: {
            readyState: 'complete', createElement: element, addEventListener() {},
            querySelectorAll: () => [first.root, second.root],
            head: {appendChild(script) { scripts.push(script.src); script.onload(); }},
        },
        fetch: async url => {
            requests.push(new URL(url, 'https://site.test').searchParams);
            const data = responses.shift();
            return {ok: true, json: async () => ({status: 200, data})};
        },
        initGeetest4(options, callback) {
            const widget = {
                options, visible: false, destroyed: false,
                showCaptcha() { this.visible = true; },
                destroy() { this.destroyed = true; },
                onSuccess(success) { this.success = success; },
                onError(error) { this.error = error; },
                getValidate: () => ({lot_number: 'lot', captcha_output: 'proof', pass_token: 'token',
                    gen_time: 42, captcha_key: 'private', markup: '<img onerror=alert(1)>'}),
            };
            widgets.push(widget);
            callback(widget);
        },
    };
    sandbox.window = sandbox;
    vm.runInNewContext(fs.readFileSync(asset, 'utf8'), sandbox, {filename: asset});
    const captcha = sandbox.ZjmfCaptcha;
    await wait();

    assert.notEqual(requests[0].get('captcha_instance'), requests[1].get('captcha_instance'));
    assert.equal(first.elements.layout.hidden, true);
    assert.equal(second.elements.image.src, image);
    second.elements.input.value = 'SECOND';
    await captcha.after(purpose, first.scope, {require_captcha: true});
    assert.equal(first.elements.layout.hidden, false);
    assert.equal(first.elements.image.src, image);
    assert.equal(second.elements.input.value, 'SECOND');

    first.elements.input.value = 'FIRST';
    assert.equal(captcha.values(purpose, first.scope).captcha, 'FIRST');
    await first.elements.refresh.click();
    assert.equal(first.elements.input.value, '');
    assert.equal(requests[3].get('captcha_instance'), requests[0].get('captcha_instance'));

    await captcha.after(purpose, first.scope, {status: 400});
    assert.equal(first.elements.input.disabled, true);
    assert.equal(first.elements.show.hidden, false);
    first.elements.show.click();
    assert.equal(widgets[0].visible, true);
    widgets[0].success();
    assert.deepEqual(JSON.parse(captcha.values(purpose, first.scope).captcha_payload),
        {lot_number: 'lot', captcha_output: 'proof', pass_token: 'token', gen_time: 42});
    await captcha.after(purpose, first.scope, {require_captcha: true});
    assert.equal(widgets[0].destroyed, true);
    assert.equal(first.elements.payload.value, '');
    assert.equal(first.elements.retry.hidden, false);
    assert.deepEqual(scripts, [url]);
    assert.equal(second.elements.input.value, 'SECOND');
    console.log('Captcha checks passed for isolation, image refresh, threshold, Geetest payload and trusted SDK URL');
}

run().catch(error => { console.error(error); process.exitCode = 1; });
