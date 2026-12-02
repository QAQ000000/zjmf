const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const test = require('node:test');
const vm = require('node:vm');
const {parseComponent} = require('vue-template-compiler');

function loginFixture(response, driver = 'image') {
    const source = fs.readFileSync(path.join(__dirname, '../src/views/Login.vue'), 'utf8');
    const script = parseComponent(source).script.content.replace('export default ', '');
    const factory = vm.runInNewContext('(' + script + ')', {
        window: {zjmf_cw_lang: {}},
        __adminRender0() {}, __adminRender1() {}, __adminStaticRenderFns0: [], __adminStaticRenderFns1: [],
    });
    const sent = [];
    const modules = {
        '7ded': {i(input) {
            sent.push(JSON.parse(JSON.stringify(input)));
            return response instanceof Error ? Promise.reject(response) : Promise.resolve({data: response});
        }},
        '2877': {a: component => ({exports: component})},
    };
    const requireModule = id => modules[id] ?? {};
    requireModule.r = () => {};
    const module = {exports: {}};
    factory(module, module.exports, requireModule);
    const refreshed = [];
    const messages = [];
    let countdowns = 0;
    const page = {
        formLabelAlign: {username: 'admin', password: 'synthetic-password', captcha: '2468', captcha_payload: 'synthetic-proof'},
        formLabelAlignCaptcha: driver,
        $refs: {formLabelAlignCaptcha: {getVerify: force => refreshed.push(force)}},
        $message: {error: msg => messages.push(['error', msg]), success: msg => messages.push(['success', msg])},
        countDown() { countdowns++; },
    };
    return {
        send: () => module.exports.default.methods.sendCode.call(page),
        sent, refreshed, messages, countdowns: () => countdowns,
    };
}

test('login verification sends both captcha formats and refreshes consumed proof', async () => {
    const fixture = loginFixture({status: 200, msg: 'Sent'});
    await fixture.send();
    assert.deepEqual(fixture.sent, [{
        action: 'login', username: 'admin', password: 'synthetic-password',
        captcha: '2468', captcha_payload: 'synthetic-proof',
    }]);
    assert.deepEqual(fixture.refreshed, [true]);
    assert.equal(fixture.countdowns(), 1);
    assert.deepEqual(fixture.messages, [['success', 'Sent']]);
});

test('failed verification requests reveal a required captcha without starting the send timer', async () => {
    const fixture = loginFixture({status: 400, msg: 'Captcha required', require_captcha: true}, '');
    await fixture.send();
    assert.deepEqual(fixture.refreshed, [true]);
    assert.equal(fixture.countdowns(), 0);
    assert.deepEqual(fixture.messages, [['error', 'Captcha required']]);
});

test('verification transport failure refreshes an active challenge', async () => {
    const fixture = loginFixture(new Error('Synthetic network failure'), 'geetest');
    await fixture.send();
    assert.deepEqual(fixture.refreshed, [true]);
    assert.equal(fixture.countdowns(), 0);
});

test('captcha disabled verification does not mount a challenge after success', async () => {
    const fixture = loginFixture({status: 200, msg: 'Sent'}, '');
    await fixture.send();
    assert.deepEqual(fixture.refreshed, []);
    assert.equal(fixture.countdowns(), 1);
});
