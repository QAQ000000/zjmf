/* Exercise the actual client modal script without HTTP, a browser or business data. */
const assert = require('node:assert/strict');
const crypto = require('node:crypto');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');

const root = path.resolve(__dirname, '../..');
const script = path.join(root, 'public/themes/clientarea/QRuser/assets/js/modal.js');
const source = fs.readFileSync(script, 'utf8');
const deleteTemplate = fs.readFileSync(path.join(root, 'resources/views/themes/clientarea/QRuser/includes/deleteConfirm.blade.php'), 'utf8');
const deleteSource = deleteTemplate.match(/<script[^>]*>([\s\S]*?)<\/script>/)[1]
    .replace(/\{!![\s\S]*?!!\}/g, '提示');
const tests = [], test = (name, run) => tests.push({name, run});

function fixture() {
    const nodes = new Map(), events = [], requests = [], errors = [], successes = [], timers = [];
    const document = {getElementById: () => ({classList: {add() {}, remove() {}}})};
    const node = selector => {
        if (!nodes.has(selector)) nodes.set(selector, {
            selector, html: selector === '#customSureBtn' ? '确定' : '<form></form>',
            data: {}, props: {disabled: false},
        });
        return nodes.get(selector);
    };
    const eventParts = event => {
        const [type, ...namespaces] = event.split('.');
        return {type, namespaces};
    };
    function $(selector) {
        if (typeof selector === 'function') { selector(); return; }
        const target = selector === document ? document : typeof selector === 'string' ? node(selector) : selector;
        return {
            length: 1,
            on(event, selector, handler) {
                if (typeof selector === 'function') [handler, selector] = [selector, undefined];
                events.push({target, ...eventParts(event), selector, handler});
                return this;
            },
            off(event, selector) {
                const wanted = eventParts(event || '');
                for (let i = events.length - 1; i >= 0; i--) {
                    const current = events[i];
                    if (current.target === target && (!wanted.type || current.type === wanted.type)
                        && wanted.namespaces.every(namespace => current.namespaces.includes(namespace))
                        && (selector === undefined || current.selector === selector)) events.splice(i, 1);
                }
                return this;
            },
            html(value) { if (value === undefined) return target.html; target.html = value; return this; },
            text() { return target.html.replace(/<[^>]*>/g, ''); },
            prepend(value) { target.html = value + target.html; return this; },
            data(key, value) {
                if (value === undefined) return target.data[key];
                target.data[key] = value; return this;
            },
            removeData(key) { delete target.data[key]; return this; },
            prop(key, value) {
                if (value === undefined) return target.props[key];
                target.props[key] = value; return this;
            },
            find(selector) {
                if (selector === '.bx-loader') return {length: target.html.includes('bx-loader') ? 1 : 0};
                assert.equal(selector, 'form');
                return {eq: () => ({serialize: () => f.formData})};
            },
            modal() { return this; },
        };
    }
    $.ajax = options => { requests.push(options); };
    const location = {href: 'current', reload() { f.reloads++; }};
    const sandbox = vm.createContext({
        $, document, location, console, setting_web_url: '',
        toastr: {error: message => errors.push(message), success: message => successes.push(message)},
        setTimeout(callback, delay) { timers.push({callback, delay}); },
    });
    const f = {sandbox, requests, errors, successes, timers, reloads: 0, formData: 'type=1&num=10',
        button: node('#customSureBtn'),
        open(action = 'withdraw', callback, data) { sandbox.getModal(action, '测试', undefined, data, callback); },
        click(selector = '#customSureBtn') {
            // Dispatch delegated events even while disabled to verify the separate in-flight guard.
            for (const entry of [...events]) {
                if (entry.target === document && entry.type === 'click' && entry.selector === selector)
                    entry.handler.call(node(selector), {type: 'click'});
            }
        },
        on(event, selector, callback) { $(document).on(event, selector, callback); },
        reply(payload, request = requests.at(-1)) {
            request.success(payload);
            if (request.complete) request.complete();
        },
        fail(xhr = {}, status = 'error', request = requests.at(-1)) {
            request.error(xhr, status);
            if (request.complete) request.complete();
        },
        runTimers() { while (timers.length) timers.shift().callback(); },
    };
    vm.runInContext(source, sandbox, {filename: script});
    vm.runInContext(deleteSource, sandbox, {filename: 'includes/deleteConfirm.blade.php'});
    return f;
}

function assertRetryable(f) {
    assert.equal(f.button.props.disabled, false);
    assert.equal(f.button.html, '确定');
    const before = f.requests.length;
    f.click();
    assert.equal(f.requests.length, before + 1, 'a failed request allows one retry');
}

test('opening twice then confirming once sends one POST with the actual form', () => {
    const f = fixture();
    f.open(); f.open(); f.click();
    assert.equal(f.requests.length, 1);
    assert.equal(f.requests[0].url, '/withdraw');
    assert.equal(f.requests[0].type, 'POST');
    assert.equal(f.requests[0].data, f.formData);
    assert.equal(f.requests[0].dataType, 'json');
});

test('opening a different action replaces only the old custom modal submission', () => {
    const f = fixture();
    let sameButton = 0, anotherButton = 0, oldCallback = 0, newCallback = 0;
    f.on('click.analytics', '#customSureBtn', () => sameButton++);
    f.on('click.analytics', '#otherBtn', () => anotherButton++);
    f.open('withdraw', () => oldCallback++);
    f.open('closed', () => newCallback++);
    f.click(); f.click('#otherBtn');
    assert.equal(f.requests.length, 1);
    assert.equal(f.requests[0].url, '/closed');
    assert.equal(sameButton, 1); assert.equal(anotherButton, 1);
    f.reply({status: 200, msg: '成功'}); f.runTimers();
    assert.equal(oldCallback, 0); assert.equal(newCallback, 1);
});

test('double clicking and reopening while pending cannot send another request', () => {
    const f = fixture();
    f.open(); f.click();
    assert.equal(f.button.props.disabled, true);
    assert.match(f.button.html, /bx-loader/);
    f.click(); f.open(); f.click();
    assert.equal(f.requests.length, 1);
});

for (const [name, xhr, status, expected] of [
    ['HTTP error with a business message', {status: 405, responseJSON: {msg: '不支持该请求方法'}}, 'error', '不支持该请求方法'],
    ['HTTP error without JSON', {status: 500}, 'error', undefined],
    ['invalid JSON', {}, 'parsererror', undefined],
    ['network failure', {status: 0}, 'error', undefined],
]) {
    test(`${name} is visible, ends loading and permits one retry`, () => {
        const f = fixture(); f.open(); f.click(); f.fail(xhr, status);
        assert.equal(f.errors.length, 1);
        assert.equal(typeof f.errors[0], 'string'); assert.ok(f.errors[0]);
        if (expected) assert.equal(f.errors[0], expected);
        assertRetryable(f);
    });
}

for (const payload of [{status: 400, msg: '可以提现余额不足'}, {status: 400}, null]) {
    test(`${JSON.stringify(payload)} is shown as a failure and permits one retry`, () => {
        const f = fixture(); f.open(); f.click(); f.reply(payload);
        assert.equal(f.errors.length, 1); assert.ok(f.errors[0]);
        if (payload && payload.msg) assert.equal(f.errors[0], payload.msg);
        assert.equal(f.successes.length, 0); assert.equal(f.timers.length, 0);
        assertRetryable(f);
    });
}

test('success protects the callback delay and keeps the callback and retry behaviour', () => {
    const f = fixture(); let called = 0;
    f.open('withdraw', () => called++); f.click(); f.reply({status: '200', msg: '提现成功'});
    assert.deepEqual(f.successes, ['提现成功']); assert.equal(f.errors.length, 0);
    assert.equal(called, 0); assert.equal(f.timers[0].delay, 2000);
    assert.equal(f.button.html, '确定'); assert.equal(f.button.props.disabled, true);
    f.click(); assert.equal(f.requests.length, 1);
    f.runTimers();
    assert.equal(called, 1); assert.equal(f.reloads, 0); assert.equal(f.button.props.disabled, false);
    f.open(); f.click(); assert.equal(f.requests.length, 2);
});

test('success without a callback preserves the delayed reload', () => {
    const f = fixture(); f.open(); f.click(); f.reply({status: 200, msg: '成功'});
    assert.equal(f.reloads, 0); f.runTimers(); assert.equal(f.reloads, 1);
});

test('password success preserves the login redirect instead of invoking the callback', () => {
    const f = fixture(); let called = 0;
    f.open('modify_password', () => called++); f.click(); f.reply({status: 200, msg: '成功'});
    assert.equal(f.sandbox.location.href, 'current'); f.runTimers();
    assert.equal(f.sandbox.location.href, f.sandbox.setting_web_url + 'login');
    assert.equal(called, 0); assert.equal(f.reloads, 0);
});

test('explicit request data is preserved when the modal has no serialized form', () => {
    const f = fixture(); f.formData = '';
    const data = {id: 17}; f.open('closed', undefined, data); f.click();
    assert.equal(f.requests.length, 1); assert.equal(f.requests[0].data, data);
});

test('canceling confirmation A then confirming B invokes only B and preserves other clicks', () => {
    const f = fixture(); let oldCallback = 0, newCallback = 0, analytics = 0, unrelated = 0;
    f.on('click.analytics', '#confirmSureBtn', () => analytics++);
    f.on('click.other', '#otherBtn', () => unrelated++);
    f.sandbox.getModalConfirm('A', () => oldCallback++);
    f.sandbox.getModalConfirm('B', () => newCallback++);
    f.click('#confirmSureBtn'); f.click('#otherBtn');
    assert.equal(oldCallback, 0); assert.equal(newCallback, 1);
    assert.equal(analytics, 1); assert.equal(unrelated, 1);
});

test('confirmation ignores repeated clicks during its delay and permits a retry afterwards', () => {
    const f = fixture(); let called = 0;
    f.sandbox.getModalConfirm('Confirm', () => called++);
    f.click('#confirmSureBtn'); f.click('#confirmSureBtn');
    assert.equal(called, 1);
    f.runTimers(); f.click('#confirmSureBtn');
    assert.equal(called, 2);
});

function openDelete(f, id) {
    f.formData = '';
    f.sandbox.deleteConfirm('invoices', 'Delete bill', 'Confirm deletion', {id, token: 'fixture'});
}

test('canceling deletion A then confirming B deletes only B and preserves other listeners', () => {
    const f = fixture(); let analytics = 0, unrelated = 0;
    f.on('click.analytics', '#customSureBtn', () => analytics++);
    f.on('click.other', '#otherBtn', () => unrelated++);
    openDelete(f, 17); openDelete(f, 23); f.click(); f.click('#otherBtn');
    assert.equal(f.requests.length, 1);
    assert.equal(f.requests[0].url, '/invoices/23');
    assert.equal(f.requests[0].type, 'DELETE');
    assert.equal(f.requests[0].data.id, 23);
    assert.equal(analytics, 1); assert.equal(unrelated, 1);
});

test('deletion remains guarded while pending and reloads once after success', () => {
    const f = fixture(); openDelete(f, 17); f.click(); f.click(); openDelete(f, 23); f.click();
    assert.equal(f.requests.length, 1);
    assert.equal(f.button.props.disabled, true);
    f.reply({status: 200, msg: 'Deleted'}); f.click();
    assert.equal(f.requests.length, 1); assert.equal(f.reloads, 1);
    assert.deepEqual(f.successes, ['Deleted']);
});

for (const [name, fail] of [
    ['business rejection', f => f.reply({status: 400, msg: 'Cannot delete'})],
    ['invalid response', f => f.reply(null)],
    ['HTTP failure', f => f.fail({responseJSON: {msg: 'Delete failed'}})],
    ['network or JSON failure', f => f.fail({}, 'parsererror')],
]) {
    test(`deletion ${name} stays visible and permits exactly one retry`, () => {
        const f = fixture(); openDelete(f, 17); f.click(); fail(f);
        assert.equal(f.errors.length, 1); assert.ok(f.errors[0]);
        assert.equal(f.reloads, 0); assert.equal(f.button.props.disabled, false);
        f.click(); f.click(); assert.equal(f.requests.length, 2);
        assert.equal(f.requests[1].url, '/invoices/17');
    });
}

test('the template cache key matches the actual modal script content', () => {
    const template = fs.readFileSync(path.join(root, 'resources/views/themes/clientarea/QRuser/includes/modal.blade.php'), 'utf8');
    const hash = crypto.createHash('sha256').update(source).digest('hex').slice(0, 12);
    assert.ok(template.includes(`modal.js')?v={{ $Ver ?? '' }}&amp;compat=${hash}`));
});

let failed = 0;
for (const {name, run} of tests) {
    try { run(); console.log('PASS ' + name); }
    catch (error) { failed++; console.error('FAIL ' + name + '\n' + error.message); }
}
console.log(`${tests.length - failed}/${tests.length} actual client modal checks passed`);
if (failed) process.exitCode = 1;
