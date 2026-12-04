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
    const initializations = [];
    let initMode = 'ready';
    const geetestChallenge = () => ({required: true, driver: 'geetest',
        challenge: {script_url: url, product: 'bind', captcha_id: 'public-id'}});
    function widget(options) {
        return {
            options, visible: false, destroyed: false, validationReads: 0,
            showCaptcha() { this.visible = true; },
            destroy() { this.destroyed = true; },
            onSuccess(success) { this.success = success; },
            onError(error) { this.error = error; },
            getValidate() {
                this.validationReads++;
                return {lot_number: 'lot', captcha_output: 'proof', pass_token: 'token',
                    gen_time: 42, captcha_key: 'private', markup: '<img onerror=alert(1)>'};
            },
        };
    }
    const responses = [
        {required: false}, {required: true, driver: 'image', challenge: {image}},
        {required: true, driver: 'image', challenge: {image}},
        {required: true, driver: 'image', challenge: {image}},
        {required: true, driver: 'geetest', challenge: {script_url: url, product: 'bind', captcha_id: 'public-id'}},
        {required: true, driver: 'geetest', challenge: {script_url: 'https://static.geetest.com.evil.test/v4/gt4.js'}},
    ];
    const sandbox = {
        crypto: webcrypto, Uint8Array, URLSearchParams,
        location: {protocol: 'http:', href: 'http://site.test/login'},
        MutationObserver: class { observe() {} },
        document: {
            readyState: 'complete', createElement: element, addEventListener() {},
            querySelectorAll: () => [first.root, second.root],
            head: {appendChild(script) { scripts.push(script.src); script.onload(); }},
        },
        fetch: async url => {
            requests.push(new URL(url, 'http://site.test').searchParams);
            const data = responses.shift();
            return {ok: true, json: async () => ({status: 200, data})};
        },
        initGeetest4(options, callback) {
            const instance = widget(options);
            initializations.push({options, callback, widget: instance});
            widgets.push(instance);
            if (initMode === 'throw') throw new Error('Synthetic SDK initialization failure');
            if (initMode !== 'deferred') callback(instance);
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
    assert.equal(widgets[0].options.protocol, 'https://', 'SDK requests use HTTPS even on an HTTP page');
    assert.equal(typeof widgets[0].options.offlineCb, 'function', 'SDK fallback must use the retry flow');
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

    function assertRetryState(message) {
        assert.equal(first.elements.payload.value, '', message + ': stale proof is cleared');
        assert.equal(first.elements.payload.disabled, true, message + ': invalid proof is excluded from form submission');
        assert.equal(Object.keys(captcha.values(purpose, first.scope)).length, 0, message + ': no proof can be sent by AJAX');
        assert.equal(first.elements.show.hidden, true, message + ': verify button is hidden');
        assert.equal(first.elements.retry.hidden, false, message + ': retry is visible');
    }

    responses.push(geetestChallenge());
    await captcha.after(purpose, first.scope, {require_captcha: true});
    const failedWidget = widgets.at(-1);
    failedWidget.success();
    assert.ok(first.elements.payload.value);
    failedWidget.error();
    assertRetryState('widget error');
    failedWidget.success?.();
    assertRetryState('late success after widget error');

    responses.push(geetestChallenge());
    await captcha.after(purpose, first.scope, {require_captcha: true});
    const offlineWidget = widgets.at(-1);
    offlineWidget.success();
    assert.ok(first.elements.payload.value);
    offlineWidget.options.offlineCb();
    assertRetryState('offline after initialization');
    offlineWidget.success?.();
    assertRetryState('late success after offline');
    assert.equal(offlineWidget.validationReads, 1, 'offline cannot read another verification proof');

    initMode = 'deferred';
    for (const errorCallback of ['offlineCb', 'onError']) {
        responses.push(geetestChallenge());
        await captcha.after(purpose, first.scope, {require_captcha: true});
        const failed = initializations.at(-1);
        assert.equal(typeof failed.options[errorCallback], 'function');
        failed.options[errorCallback]();
        assertRetryState(errorCallback + ' before initialization');
        failed.callback(failed.widget);
        assert.equal(failed.widget.destroyed, true, 'a fallback widget returned after failure is discarded');
        failed.widget.success?.();
        assertRetryState('late fallback initialization');
        assert.equal(failed.widget.validationReads, 0, 'fallback never yields a verification proof');
    }

    initMode = 'throw';
    responses.push(geetestChallenge());
    await captcha.after(purpose, first.scope, {require_captcha: true});
    assertRetryState('initialization exception');

    initMode = 'deferred';
    responses.push(geetestChallenge());
    await captcha.after(purpose, first.scope, {require_captcha: true});
    const stale = initializations.at(-1);
    responses.push(geetestChallenge());
    await captcha.after(purpose, first.scope, {require_captcha: true});
    const current = initializations.at(-1);
    current.callback(current.widget);
    current.widget.success();
    const currentProof = first.elements.payload.value;
    assert.ok(currentProof);
    stale.options.offlineCb();
    stale.callback(stale.widget);
    assert.equal(stale.widget.destroyed, true, 'superseded initialization destroys its own widget');
    assert.equal(current.widget.destroyed, false, 'stale failures cannot destroy the replacement');
    assert.equal(first.elements.payload.value, currentProof, 'stale failures cannot clear the replacement proof');
    assert.equal(first.elements.show.hidden, false);
    assert.equal(first.elements.retry.hidden, true);
    console.log('Captcha checks passed for isolation, image refresh, threshold, Geetest payload and trusted SDK URL');
    console.log('Geetest HTTPS, offline/init failures, late fallback and stale callback checks passed');
}

run().catch(error => { console.error(error); process.exitCode = 1; });
