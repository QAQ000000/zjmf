'use strict';

const assert = require('node:assert/strict');
const {readFileSync} = require('node:fs');
const path = require('node:path');
const {test} = require('node:test');
const vm = require('node:vm');

const components = ['AdminEdit', 'EditPerson', 'PermissionsEdit', 'Second', 'TwiceConfirm'];

function load(name, request) {
    const file = path.join(__dirname, `../src/components/${name}~31ecd969/bbcf.vue`);
    const source = readFileSync(file, 'utf8');
    const script = source.split('<script>\n')[1].split('</script>')[0];
    assert.doesNotMatch(script, /regeneratorRuntime|96cf|1da1/);
    assert.ok(source.trimEnd().split('\n').length <= 600);

    const events = [];
    const timer = {};
    let tick;
    const factory = vm.runInNewContext(`(${script.replace('export default ', '')})`, {
        __adminRender0() {},
        __adminStaticRenderFns0: [],
        setInterval(callback, delay) {
            events.push(['start timer', delay]);
            tick = callback;
            return timer;
        },
        clearInterval(id) {
            assert.equal(id, timer);
            events.push(['stop timer']);
        },
    }, {filename: file});
    const modules = {'7ded': {i: request}, '2877': {a: component => ({exports: component})}};
    const dependencies = [];
    const exports = {};
    factory({}, exports, id => {
        dependencies.push(id);
        return modules[id];
    });
    assert.deepEqual(dependencies, ['7ded', '2877']);

    const component = exports.a;
    const page = {
        $lang: {get_code: 'Get code', try_again: ' to retry', enter_verification_code: 'Enter code'},
        $message: {
            error(message) { assert.equal(this, page.$message); events.push(['error', message]); },
            success(message) { assert.equal(this, page.$message); events.push(['success', message]); },
        },
        $emit(...args) { assert.equal(this, page); events.push(args); },
    };
    Object.assign(page, component.data.call(page), component.methods);
    return {page, events, tick: () => tick()};
}

for (const name of components) {
    test(`${name} starts the countdown before requesting a code and reports the response`, async () => {
        let respond;
        const {page, events, tick} = load(name, function (payload) {
            assert.equal(this, undefined);
            assert.equal(page.changeBtnValue, '60s to retry');
            assert.deepEqual({...payload}, {action: page.secondAction});
            events.push(['request', payload.action]);
            return new Promise(resolve => { respond = resolve; });
        });
        page.secondAction = 'update_admin';
        const pending = page.sendCode();
        assert.deepEqual(events, [['start timer', 1000], ['request', 'update_admin']]);
        respond({data: {status: 200, msg: 'sent'}});
        assert.equal(await pending, undefined);
        assert.deepEqual(events.at(-1), ['success', 'sent']);

        tick();
        assert.equal(page.codeBtnDisabled, true);
        assert.equal(page.changeBtnValue, '60s to retry');
        for (let remaining = 59; remaining > 0; remaining--) tick();
        assert.equal(page.changeBtnValue, '1s to retry');
        tick();
        assert.equal(page.codeBtnDisabled, false);
        assert.equal(page.changeBtnValue, 'Get code');
        assert.deepEqual(events.at(-1), ['stop timer']);

        page.secondAction = 'update_permissions';
        const failed = page.sendCode();
        assert.deepEqual(events.slice(-2), [['start timer', 1000], ['request', 'update_permissions']]);
        respond({data: {status: '200', msg: 'unexpected status'}});
        assert.equal(await failed, undefined);
        assert.deepEqual(events.at(-1), ['error', 'unexpected status']);
    });

    test(`${name} propagates request rejections and synchronous errors`, async () => {
        const failure = new Error('request failed');
        let throwOnRequest = false;
        const {page, events} = load(name, () => {
            if (throwOnRequest) throw failure;
            return Promise.reject(failure);
        });
        await assert.rejects(page.sendCode(), error => error === failure);
        throwOnRequest = true;
        await assert.rejects(page.sendCode(), error => error === failure);
        assert.deepEqual(events, [['start timer', 1000], ['start timer', 1000]]);
    });

    test(`${name} keeps the submit and validation callback contracts`, async () => {
        const {page, events} = load(name, () => assert.fail('unexpected request'));
        let validateCallback;
        const form = {
            validate(callback) {
                assert.equal(this, form);
                events.push(['validate']);
                validateCallback = callback;
                return 'form result';
            },
        };
        page.$refs = {secondVerifyForm: form};
        page.secondVerifyFormData.code = 'old';
        assert.equal(page.secondVerifySubmit(), undefined);
        assert.deepEqual(events, [['validate']]);
        const invalid = validateCallback.call({}, false);
        assert.equal(typeof invalid.then, 'function');
        assert.equal(await invalid, false);
        assert.deepEqual(events, [['validate']]);

        page.secondVerifyFormData.code = '0042';
        const valid = validateCallback.call({}, true);
        assert.deepEqual(events, [['validate'], ['secondeVerifySuccess', '0042']]);
        assert.equal(await valid, undefined);

        const failure = new Error('emit failed');
        page.$emit = () => { throw failure; };
        await assert.rejects(validateCallback(true), error => error === failure);
        form.validate = () => { throw failure; };
        assert.throws(() => page.secondVerifySubmit(), error => error === failure);
    });
}
