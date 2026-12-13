'use strict';

const assert = require('node:assert/strict');
const path = require('node:path');
const {test} = require('node:test');
const vm = require('node:vm');
const {readSource} = require('../tools/source-files.cjs');

const response = fields => ({data: {status: 200, ...fields}});
const plain = value => JSON.parse(JSON.stringify(value));
const flush = () => new Promise(resolve => setImmediate(resolve));

function mount(file, api, globals = {}) {
    const source = readSource(path.join(__dirname, '../src/views', file));
    const script = source.match(/<script>([\s\S]*?)<\/script>/)[1];
    const factory = vm.runInNewContext(`(${script.replace('export default ', '')})`, {
        __adminRender0() {}, __adminStaticRenderFns0: [],
        __adminRender1() {}, __adminStaticRenderFns1: [],
        ...globals,
    }, {filename: file});
    const modules = {
        f6b0: api,
        '2877': {a: options => ({exports: options})},
        ade3: {a: (target, key, value) => Object.assign(target, {[key]: value})},
        a78e: {set: globals.setCookie},
    };
    const imports = id => {
        assert.ok(id !== '96cf' && id !== '1da1', `Unexpected async runtime import ${id}`);
        return modules[id] ?? {};
    };
    imports.r = () => {};
    imports.n = module => ({a: module});
    const exports = {};
    factory({}, exports, imports);
    return {...exports.default.methods, id: '07', $route: {query: {id: '07'}}};
}

for (const file of ['Abstract.vue', 'AbstractOld.vue']) {
    const legacy = file === 'AbstractOld.vue';

    test(`${file} waits for confirmation and preserves close/delete results`, async () => {
        const calls = [];
        let confirm;
        let request;
        const page = mount(file, {
            i(id, payload) {
                assert.equal(this, undefined);
                calls.push(['account', id, payload.type]);
                return request.promise;
            },
            h(id) { calls.push(['account', id]); return request.promise; },
            m(id) { calls.push(['delete', id]); return request.promise; },
        });
        Object.assign(page, {
            statusSwitch: false,
            $lang: {open_account: 'open', close_account: 'close', delete_account: 'delete',
                hint: 'hint', confirm: 'yes', cancel: 'no', open_success: 'opened',
                close_success: 'closed', delete_success: 'deleted', cancel_operation: 'cancelled'},
            $confirm(...args) { calls.push(plain(args)); return confirm.promise; },
            $message({type, message}) { calls.push([type, message, this.statusSwitch]); },
            $router: {push(route) { calls.push(plain(route)); return new Promise(() => {}); }},
        });
        const prompt = action => [action, 'hint', {confirmButtonText: 'yes', cancelButtonText: 'no', type: 'warning'}];
        const account = legacy ? ['account', '07'] : ['account', 7, 'open'];
        const prepare = () => {
            confirm = Promise.withResolvers();
            request = Promise.withResolvers();
        };

        prepare();
        assert.equal(page.closeCustomer(true), undefined);
        assert.deepEqual(calls.splice(0), [prompt(legacy ? 'close' : 'open')]);
        confirm.resolve();
        await flush();
        assert.deepEqual(calls.splice(0), [account]);
        request.resolve(response());
        await flush();
        assert.deepEqual(calls.splice(0), [['success', legacy ? 'closed' : 'opened', false]]);
        assert.equal(page.statusSwitch, !legacy);

        prepare();
        assert.equal(page.closeCustomer(1), undefined);
        confirm.resolve();
        await flush();
        request.resolve(response({status: '200'}));
        await flush();
        assert.deepEqual(calls.splice(0), [prompt('close'), legacy ? account : ['account', 7, 'close']]);
        assert.equal(page.statusSwitch, !legacy);

        prepare();
        assert.equal(page.deleteCustomer(), undefined);
        confirm.reject(new Error('dismissed'));
        await flush();
        assert.deepEqual(calls.splice(0), [prompt('delete'), ['info', 'cancelled', !legacy]]);

        for (const rejected of [true, false]) {
            prepare();
            assert.equal(page.deleteCustomer(), undefined);
            confirm.resolve();
            await flush();
            if (rejected) request.reject(new Error('transport failure'));
            else request.resolve(response());
            await flush();
            assert.deepEqual(calls.splice(0), [prompt('delete'), ['delete', '07'], ...(rejected
                ? [['info', 'cancelled', !legacy]]
                : [['success', 'deleted', !legacy], {name: 'customerList'}])]);
        }
    });

    test(`${file} summarizes invoices and hosts and redirects only on numeric 404`, async () => {
        const calls = [];
        const data = {summary: {id: '07'}, invoices: {draft: 1, overdue: 2, collections: 3, unpaid: 4},
            host_server: {server: {active: 1, total: 'all:2'}, ticket: {}, cloud: {active: 2, total: 'all:8'}},
            other_info: {status: 'normal'}, hosts: [1, 2]};
        let result = response(data);
        const failure = new Error('transport failure');
        const page = mount(file, {t(id) {
            assert.equal(this, undefined);
            assert.equal(id, '07');
            if (result === failure) throw failure;
            return result;
        }});
        Object.assign(page, {
            invoices: {}, productUseNum: 0, productTotalNum: 0, $lang: {normal: 'normal'},
            $store: {dispatch(...args) { calls.push(args); return new Promise(() => {}); }},
            $message: {error(msg) { calls.push(msg); }},
            $router: {push(route) { calls.push(route); return new Promise(() => {}); }},
        });
        assert.equal(await page.getData(), undefined);
        assert.deepEqual(page.invoices, {unpaid: 4});
        assert.equal(page.hosts, data.hosts);
        assert.deepEqual(page.hosts, [2, 1]);
        assert.deepEqual(calls.splice(0), [['addcustomerInfo', data.summary]]);
        if (!legacy) {
            assert.equal(page.personInfo, result.data);
            assert.equal(page.statusSwitch, true);
            assert.equal(page.host_server.server.ratio, '50%');
            assert.equal(page.host_server.cloud.ratio, '30%');
            assert.deepEqual(page.host_server.ticket, {});
        }
        result = response({status: '404'});
        assert.equal(await page.getData(), false);
        assert.deepEqual(calls, []);
        result = response({status: 404, msg: 'missing'});
        assert.equal(await page.getData(), false);
        assert.deepEqual(calls.splice(0), ['missing', '/customer-list']);
        result = failure;
        await assert.rejects(page.getData(), error => error === failure);
    });
}

test('profile edits close the selected input before saving and preserve request arguments', async () => {
    const calls = [];
    const save = Promise.withResolvers();
    const page = mount('Abstract.vue', {n(payload) {
        assert.equal(this, undefined);
        assert.equal(page.personInfoInput.gitterTime.input, false);
        calls.push(plain(payload));
        return save.promise;
    }});
    Object.assign(page, {
        personInfoInput: {gitterTime: {input: true}},
        summary: {qq: '1', companyname: 'company', phonenumber: '012', email: 'user@example.test'},
        statusSwitch: true, certificationInfo: {name: 'name'}, customerForm: {groupid: '2', sale_id: 3},
        $message: {error(msg) { calls.push(msg); }},
        $router: {push(route) { calls.push(route); return new Promise(() => {}); }},
    });
    const pending = page.editUserData('register_time');
    assert.deepEqual(calls.splice(0), [{qq: '1', companyname: 'company', status: 1, username: 'name',
        client_id: 7, phonenumber: '012', email: 'user@example.test', groupid: '2', sale_id: 3}]);
    save.resolve(response({status: 404, msg: 'missing'}));
    assert.equal(await pending, false);
    assert.deepEqual(calls, ['missing', '/customer-list']);
});

test('client login opens a popup before the request and saves both copies before navigating', async () => {
    const calls = [];
    const request = Promise.withResolvers();
    const page = mount('Abstract.vue', {w(id) { calls.push(['request', id]); return request.promise; }}, {
        window: {open(...args) {
            calls.push(['open', ...args]);
            return {set location(value) { calls.push(['navigate', value]); }};
        }},
        setCookie(key, token, options) { calls.push(['cookie', key, token, options.path]); },
        localStorage: {setItem(...args) { calls.push(['storage', ...args]); }},
    });
    const event = {button: 2};
    const pending = page.getJwt(event);
    assert.deepEqual(calls.splice(0), [['open', '', '_blank'], ['request', '07']]);
    event.button = 0;
    request.resolve(response({jwt: 'token'}));
    assert.equal(await pending, undefined);
    assert.deepEqual(calls, [['cookie', 'OrfLcI2IqQItv0vS', 'token', '/'],
        ['storage', 'OrfLcI2IqQItv0vS', 'token'], ['navigate', '/clientarea']]);
});
