/* Execute the actual login script without HTTP, mail, SMS or business data. */
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');

const script = process.env.LOGIN_SECOND_TEST_SCRIPT || path.resolve(__dirname,
    '../../public/themes/clientarea/QRuser/assets/js/public.js');
const source = fs.readFileSync(script, 'utf8');
// The AES key and IV live in public.js. Read them from there instead of hardcoding a
// copy, so rotating the key does not silently break this check.
const aesKey = (source.match(/Utf8\.parse\("([^"]+)"\)/) || [])[1];
const aesIv = (source.match(/Utf8\.parse\("([^"]+)"\)(?![\s\S]*Utf8\.parse)/) || [])[1];
const aesKeys = [...source.matchAll(/Utf8\.parse\("([^"]+)"\)/g)].map(m => m[1]);
assert.equal(aesKeys.length, 2, 'public.js must declare exactly one AES key and one IV');
const [keyText, ivText] = aesKeys;
const template = fs.readFileSync(path.resolve(__dirname,
    '../../resources/views/themes/clientarea/QRuser/login.blade.php'), 'utf8');
const cryptoSource = fs.readFileSync(path.resolve(__dirname,
    '../../public/themes/clientarea/QRuser/assets/js/crypto-js.min.js'), 'utf8');
const submitHandlers = Object.fromEntries([...template.matchAll(
    /<form\b[^>]*action="\/login\?action=(email|phone)"[^>]*onsubmit="([^"]*)"[^>]*>/g
)].map(([, type, handler]) => [type, handler]));
const tests = [], test = (name, run) => tests.push({name, run});

function fixture(passwords = {}) {
    const nodes = new Map(), requests = [], pages = [], errors = [], successes = [], timers = new Map();
    let nextTimer = 0;
    const node = (attrs = {}) => ({attrs: {}, props: {}, data: {}, value: '', ...attrs});
    const forms = Object.fromEntries(['email', 'phone'].map(type => [type, node({
        inputs: [node({attrs: {name: type}, value: type === 'email' ? 'client@example.invalid' : '13800138000'}),
            node({attrs: {name: 'password', id: type + 'PwdInp'}, value: passwords[type] ?? type + '-password'}),
            node({attrs: {name: 'captcha'}, value: type + '-picture'}),
            node({attrs: {name: 'password_transport'}, value: 'plain'})],
        submissions: [], onsubmit: submitHandlers[type],
    })]));
    forms.phone.inputs.push(node({attrs: {name: 'code'}, props: {disabled: true}, value: 'old-sms-code'}));
    for (const form of Object.values(forms)) {
        form.querySelector = selector => form.inputs.find(input => input.attrs.name === 'password_transport');
        form.appendChild = input => form.inputs.push(input);
        form.inputs.forEach(input => { input.form = form; });
    }
    const named = (form, name) => form.inputs.filter(input => input.attrs.name === name);
    function select(selector) {
        if (typeof selector !== 'string') return selector ? [selector] : [];
        let match = selector.match(/^#(email|phone) form(?::not\(#emailCodeForm\))?$/);
        if (match) return [forms[match[1]]];
        if (['#undefined form', '#undefined form:not(#emailCodeForm)'].includes(selector)) return [];
        match = selector.match(/^#(email|phone) input\[name=['"]([^'"]+)['"]\]$/);
        if (match) return named(forms[match[1]], match[2]);
        match = selector.match(/^input\[name=['"]([^'"]+)['"]\]$/);
        if (match) return Object.values(forms).flatMap(form => named(form, match[1]));
        if (!nodes.has(selector)) nodes.set(selector, node());
        return [nodes.get(selector)];
    }
    function wrap(targets) {
        const selection = {
            targets, length: targets.length,
            val(value) {
                if (value === undefined) return targets[0]?.value;
                targets.forEach(target => { target.value = value; }); return this;
            },
            data(key, value) {
                if (value === undefined) return targets[0]?.data[key];
                targets.forEach(target => { target.data[key] = value; }); return this;
            },
            removeData(key) { targets.forEach(target => { delete target.data[key]; }); return this; },
            prop(key, value) {
                if (value === undefined) return targets[0]?.props[key];
                targets.forEach(target => { target.props[key] = value; }); return this;
            },
            attr(key, value) {
                if (value === undefined) return targets[0]?.attrs[key];
                targets.forEach(target => { target.attrs[key] = value; }); return this;
            },
            removeAttr(key) { targets.forEach(target => { delete target.attrs[key]; }); return this; },
            text(value) { targets.forEach(target => { target.text = value; }); return this; },
            empty() { targets.forEach(target => { target.inputs = []; }); return this; },
            modal(action) { targets.forEach(target => { target.modal = action; }); return this; },
            on(event, handler) { targets.forEach(target => { target[event] = handler; }); return this; },
            find(selector) {
                const name = selector.match(/^input\[name=['"]([^'"]+)['"]\]$/)?.[1];
                assert.ok(name, 'only named input lookups are expected');
                return wrap(targets.flatMap(target => named(target, name)));
            },
            appendTo(parent) {
                parent.targets.forEach(form => { form.inputs.push(...targets); }); return this;
            },
            append(children) {
                targets.forEach(form => { form.inputs.push(...children.targets); }); return this;
            },
            submit() {
                // jQuery .submit() triggers the form's inline submit handler
                // before the native submission serializes enabled fields.
                targets.forEach(form => {
                    sandbox.submittingForm = form;
                    if (form.onsubmit && vm.runInContext(
                        '(function () {' + form.onsubmit + '}).call(submittingForm)', sandbox
                    ) === false) return;
                    form.submissions.push(form.inputs.filter(input =>
                        !input.props.disabled && input.attrs.disabled === undefined)
                        .map(input => [input.attrs.name, input.value]));
                });
                return this;
            },
        };
        return selection;
    }
    function $(selector, attrs) {
        if (typeof selector === 'function') { selector(); return; }
        if (selector === '<input>') return wrap([node({attrs: {...attrs}})]);
        // Preserve the old script's HTML interpolation and append semantics so
        // regression baselines fail on behavior, rather than an unsupported stub.
        if (typeof selector === 'string' && selector.startsWith('<input ')) {
            return wrap([...selector.matchAll(/<input\b([^>]*)>/g)].map(([, markup]) => {
                const attributes = Object.fromEntries([...markup.matchAll(/(\w+)="([^"]*)"/g)]
                    .map(([, key, value]) => [key, value]));
                return node({attrs: attributes, value: attributes.value || ''});
            }));
        }
        return wrap(select(selector));
    }
    $.each = (values, callback) => Object.entries(values).forEach(([key, value]) => callback(key, value));
    $.ajax = options => { requests.push(options); };
    $.get = (url, data, success) => { pages.push({url, data, success}); };
    const sandbox = vm.createContext({
        $, console,
        document: {createElement: () => ({attrs: {}, props: {},
            set name(value) { this.attrs.name = value; }}), getElementById: id => Object.values(forms).flatMap(form => form.inputs)
            .find(input => input.attrs.id === id)},
        toastr: {error: message => errors.push(message), success: message => successes.push(message)},
        setInterval(callback) { const id = ++nextTimer; timers.set(id, callback); return id; },
        clearInterval(id) { timers.delete(id); },
    });
    vm.runInContext(cryptoSource, sandbox, {filename: 'crypto-js.min.js'});
    vm.runInContext(source, sandbox, {filename: script});
    const f = {sandbox, forms, requests, pages, errors, successes, timers,
        button: node(),
        open(type) {
            sandbox.loginBefore(type);
            pages.at(-1).success({status: 200, data: {allow_type: [
                {name: 'email', name_zh: '邮箱', account: '***'},
                {name: 'phone', name_zh: '手机', account: '***'},
            ]}});
        },
        choose(type, code = '123456') { $('#secondVerifyType').val(type); $('#secondVerifyCode').val(code); },
        send() { sandbox.getCode(this.button, 'login/second_verify_send'); },
        confirm() { nodes.get('#secondVerifySubmit').click(); },
        values(type, name) {
            return forms[type].submissions.at(-1).filter(([key]) => key === name).map(([, value]) => value);
        },
    };
    return f;
}

test('both login forms provide their real password encryption submit handlers', () => {
    assert.deepEqual(Object.keys(submitHandlers).sort(), ['email', 'phone']);
});

for (const login of ['email', 'phone']) {
    for (const delivery of ['email', 'phone']) {
        test(`${login} password login sends ${delivery} code using the original credentials and submits the same form`, () => {
            const f = fixture(); f.open(login); f.choose(delivery); f.send();
            const request = f.requests.at(-1);
            assert.equal(request.url, 'login/second_verify_send');
            assert.equal(request.type, 'POST');
            assert.equal(request.data.username, login === 'email' ? 'client@example.invalid' : '13800138000');
            assert.equal(request.data.password, login + '-password');
            assert.equal(request.data.type, delivery);
            assert.equal(request.data.action, 'login');
            f.confirm();
            assert.equal(f.forms[login].submissions.length, 1);
            assert.equal(f.forms[login === 'email' ? 'phone' : 'email'].submissions.length, 0);
            assert.deepEqual(f.values(login, 'code'), ['123456']);
            assert.deepEqual(f.values(login, 'code_type'), [delivery]);
        });
    }
    test(`${login} repeated confirmations replace verification fields without duplicate or disabled values`, () => {
        const f = fixture(); f.open(login); f.choose('email', '111111'); f.confirm();
        f.choose('phone', '222222'); f.confirm();
        assert.deepEqual(f.values(login, 'code'), ['222222']);
        assert.deepEqual(f.values(login, 'code_type'), ['phone']);
        assert.equal(f.forms[login].inputs.filter(input => input.attrs.name === 'code').length, 1);
        assert.equal(f.forms[login].inputs.filter(input => input.attrs.name === 'code_type').length, 1);
    });
}

for (const login of ['email', 'phone']) {
    for (const password of ['abcdef', 'x'.repeat(15), 'x'.repeat(16), 'x'.repeat(32), '密码'.repeat(4)]) {
        test(`${login} encrypts ${Buffer.byteLength(password)} UTF-8 password bytes only when submitting the real form`, () => {
            const f = fixture({[login]: password});
            f.open(login);
            assert.equal(f.pages[0].data.password, password);
            f.choose('email'); f.send();
            assert.equal(f.requests[0].data.password, password);
            f.confirm();
            const encrypted = f.values(login, 'password');
            assert.equal(encrypted.length, 1);
            assert.deepEqual(f.values(login, 'password_transport'), ['aes-cbc-2026']);
            assert.notEqual(encrypted[0], password);
            const bytes = Buffer.byteLength(password);
            const cipherBytes = (Math.floor(bytes / 16) + 1) * 16;
            assert.equal(Buffer.from(encrypted[0], 'base64').length, cipherBytes);
            const crypto = require('node:crypto');
            const decipher = crypto.createDecipheriv('aes-128-cbc',
                Buffer.from(keyText), Buffer.from(ivText));
            assert.equal(Buffer.concat([
                decipher.update(encrypted[0], 'base64'), decipher.final(),
            ]).toString('utf8'), password);
            if (bytes >= 16) assert.ok(encrypted[0].length > 32);
        });
    }
}

test('opening another login form updates the credentials independently of the delivery channel', () => {
    const f = fixture(); f.open('email'); f.open('phone'); f.choose('email'); f.send(); f.confirm();
    assert.equal(f.requests[0].data.username, '13800138000');
    assert.equal(f.requests[0].data.password, 'phone-password');
    assert.equal(f.forms.phone.submissions.length, 1);
    assert.equal(f.forms.email.submissions.length, 0);
});

test('sending and confirming before a successful login check cannot select an arbitrary form', () => {
    const f = fixture(); f.choose('email'); f.send(); f.confirm();
    assert.equal(f.requests.length, 0);
    assert.equal(f.forms.email.submissions.length, 0);
    assert.equal(f.forms.phone.submissions.length, 0);
});

for (const [name, xhr, expected] of [
    ['network failure', {status: 0}, '验证码发送失败，请重试'],
    ['JSON server failure', {status: 500, responseJSON: {msg: '发送失败'}}, '发送失败'],
]) {
    test(`${name} reports the error and permits a retry`, () => {
        const f = fixture(); f.open('email'); f.choose('email'); f.send();
        assert.equal(f.button.data.disabled, true);
        f.requests[0].error(xhr);
        assert.deepEqual(f.errors, [expected]);
        assert.equal(f.button.data.disabled, undefined);
        assert.equal(f.button.attrs.disabled, undefined);
        assert.equal(f.button.text, '获取验证码');
        f.send(); assert.equal(f.requests.length, 2);
    });
}

test('successful delivery preserves the countdown and blocks duplicate sends until it ends', () => {
    const f = fixture(); f.open('phone'); f.choose('phone'); f.send(); f.send();
    assert.equal(f.requests.length, 1);
    f.requests[0].success({status: 200, msg: '发送成功'});
    assert.deepEqual(f.successes, ['发送成功']);
    assert.equal(f.timers.size, 1);
    for (let seconds = 0; seconds <= 60; seconds++) {
        for (const callback of f.timers.values()) callback();
    }
    assert.equal(f.timers.size, 0);
    f.send(); assert.equal(f.requests.length, 2);
});

test('verification input is assigned as a value without interpreting it as HTML', () => {
    const f = fixture(); const code = '\"><input name="other" value="x';
    f.open('email'); f.choose('email', code); f.confirm();
    assert.deepEqual(f.values('email', 'code'), [code]);
    assert.equal(f.forms.email.inputs.some(input => input.attrs.name === 'other'), false);
});

let failed = 0;
for (const {name, run} of tests) {
    try { run(); console.log('PASS ' + name); }
    catch (error) { failed++; console.error('FAIL ' + name + '\n' + error.message); }
}
console.log(`${tests.length - failed}/${tests.length} actual login verification checks passed`);
if (failed) process.exitCode = 1;
