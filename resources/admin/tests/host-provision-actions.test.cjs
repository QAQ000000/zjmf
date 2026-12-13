'use strict';

const assert = require('node:assert/strict');
const {readFileSync} = require('node:fs');
const path = require('node:path');
const {test} = require('node:test');
const {runInNewContext} = require('node:vm');

const directory = path.join(__dirname, '../src/views/customer-product-details');
const source = name => readFileSync(path.join(directory, `${name}.js`), 'utf8');

function loadMethods(services, globals = {}) {
    return runInNewContext(`"use strict";
        let r;
        (r = {
            ${source('provisioning-and-recovery')}
            ${source('transfer-and-delete')}
            ${source('task-cancellation-and-allocation')}
            ${source('driver-operations')}});
        r;
    `, {n: {a: (methods, name, method) => { methods[name] = method; }}, ...services, ...globals});
}

const response = (status, msg) => ({data: {status, msg}});
const tick = () => new Promise(resolve => setImmediate(resolve));

test('reinstall snapshots the payload before validation and waits for the disk-check retry', async () => {
    const first = Promise.withResolvers();
    const retry = Promise.withResolvers();
    const requests = [];
    const events = [];
    let validate;
    const methods = loadMethods({l: {s(payload) {
        assert.equal(this, undefined);
        requests.push({...payload});
        return requests.length === 1 ? first.promise : retry.promise;
    }}});
    const vm = {
        hid: 42, progress: 100, isReloadSystem: true, submitLoading: false,
        versionsArray: [{id: 'debian', name: 'Debian'}],
        reloadSystemData: {versionsVal: 'debian', rootPass: 'fixture', port: 22, subareaType: '0', disk: 1},
        $lang: {reinstall_the_system: 'Reinstall'},
        $refs: {reloadSystemDataRef: {validate(callback) { validate = callback; }}},
        $message: {success: msg => events.push(msg)},
        timerSet() {
            assert.equal(this, vm);
            assert.equal(this.isReloadSystem, false);
            assert.equal(this.submitLoading, true);
            events.push('timer');
        },
    };
    assert.equal(await methods.saveReloadSystem.call(vm), undefined);
    assert.equal(vm.progress, 0);
    assert.equal(vm.reinstallOsName, 'Debian');
    assert.equal(await validate(false), false);
    assert.deepEqual(requests, []);
    vm.reloadSystemData.port = 3389;
    const submitted = validate.call({}, true);
    assert.equal(vm.submitLoading, true);
    assert.deepEqual(requests, [{id: 42, os: 'debian', password: 'fixture', action: 0, port: 22,
        part_type: '0', disk: 1, check_disk_size: 1}]);

    first.resolve({data: {status: 409, confirm: true}});
    await tick();
    assert.deepEqual(requests[1], {...requests[0], check_disk_size: 0});
    assert.deepEqual(events, []);
    retry.resolve({data: {status: 500}, innerdata: {status: 200, msg: 'accepted'}});
    assert.equal(await submitted, undefined);
    assert.deepEqual(events, ['accepted', 'timer']);
    assert.equal(vm.submitLoading, false);
});

test('rescue transport failure rejects and preserves pending UI state', async () => {
    const error = new Error('rescue request failed');
    const form = {id: 42};
    const methods = loadMethods({l: {t(payload) {
        assert.equal(payload, form);
        return Promise.reject(error);
    }}});
    const vm = {rescueForm: form, rescueDialogFormVisible: true, $lang: {rescue_system: 'Rescue'}};
    await assert.rejects(methods.rescueSubmit.call(vm), error);
    assert.equal(vm.operationName, 'Rescue');
    assert.equal(vm.progress, 0);
    assert.equal(vm.submitLoading, true);
    assert.equal(vm.rescueDialogFormVisible, true);
});

test('transfer returns before confirmation and delete uses the host ID at confirmation', async () => {
    const transferPrompt = Promise.withResolvers();
    const deletePrompt = Promise.withResolvers();
    const deletion = Promise.withResolvers();
    const calls = [];
    let validate;
    const methods = loadMethods({m: {
        i() { calls.push('transfer'); },
        c(id) { calls.push(id); return deletion.promise; },
    }}, {sessionStorage: {setItem: (...args) => calls.push(args)}});
    const vm = {
        id: 3, diaVisible: true, diaformData: {username: 'alice', transfer_uid: 5},
        $lang: {transferr_product_del_product: 'Transfer', only_delete_product_record: 'Delete'},
        $route: {query: {hid: 42}},
        $refs: {diaForm: {validate(callback) { validate = callback; }}},
        $confirm(message) {
            if (message === 'Transfer') {
                assert.equal(this.diaVisible, false);
                return transferPrompt.promise;
            }
            assert.equal(message, 'Delete');
            return deletePrompt.promise;
        },
        $message: {success: msg => calls.push(msg)},
        $router: {push(route) { calls.push([route.path, route.query.id]); }},
    };
    assert.equal(methods.transferTop.call(vm), undefined);
    assert.equal(await validate(false), false);
    assert.equal(vm.diaVisible, true);
    assert.equal(await validate(true), undefined);
    assert.equal(vm.diaVisible, false);
    transferPrompt.reject('cancel');

    assert.equal(await methods.del.call(vm), undefined);
    assert.deepEqual(calls, []);
    vm.$route.query.hid = 43;
    deletePrompt.resolve();
    await tick();
    assert.deepEqual(calls, [43]);
    assert.equal(vm.delLoading, true);
    deletion.resolve(response(200, 'deleted'));
    await tick();
    assert.equal(vm.delLoading, false);
    assert.deepEqual(calls, [43, 'deleted', ['product-list', 3], ['navIndex', 'productList']]);
});

test('upstream cancellation announces the request before the response refreshes the page', async () => {
    const confirmation = Promise.withResolvers();
    const request = Promise.withResolvers();
    const events = [];
    const methods = loadMethods({c: {z({id}) { events.push(id); return request.promise; }}});
    const vm = {
        $confirm: () => confirmation.promise, $lang: {wait_cancell_request: 'Waiting'},
        $message: {success: msg => events.push(msg)},
        pageData: {host_data: {upper_reaches_res: 51}}, reinstallProgress: true,
        getData() { assert.equal(this.reinstallProgress, false); events.push('refresh'); },
    };
    assert.equal(await methods.productCancelTask.call(vm), undefined);
    assert.deepEqual(events, []);
    confirmation.resolve();
    await tick();
    assert.deepEqual(events, ['Waiting', 51]);
    request.resolve(response(200, 'cancelled'));
    await tick();
    assert.deepEqual(events, ['Waiting', 51, 'cancelled', 'refresh']);
});

test('allocation refreshes linked data after the host refresh resolves', async () => {
    const refresh = Promise.withResolvers();
    const events = [];
    const methods = loadMethods({});
    const dialog = {value: 1, $options: {data: () => ({value: 0})}};
    const vm = {
        distributionVis: true, $refs: {distributionDia: dialog},
        getData() {
            assert.equal(this, vm);
            assert.equal(dialog.value, 0);
            assert.equal(this.distributionVis, false);
            return refresh.promise;
        },
        getProductsList: () => events.push('products'), getPromo: () => events.push('promo'),
        getGetways: () => events.push('gateways'),
    };
    const pending = methods.distributionSuccess.call(vm, true);
    assert.deepEqual(events, []);
    refresh.resolve();
    assert.equal(await pending, undefined);
    assert.deepEqual(events, ['products', 'promo', 'gateways']);
});

test('driver reinstall closes on a business error and leaves UI pending on rejection', async () => {
    let validate;
    let result = response(409, 'refused');
    const error = new Error('driver request failed');
    const messages = [];
    const methods = loadMethods({l: {async i(payload) {
        assert.equal(this, undefined);
        assert.deepEqual({...payload}, {id: 42, func: 'reinstall', os: 'linux', port: 22});
        if (result === error) throw error;
        return result;
    }}});
    const vm = {
        hid: 42, reinstallDialog: true, submitLoading: false,
        osReinstallFrom: {osSelected: ['Linux', 'linux'], port: 22},
        $refs: {osReinstall: {validate(callback) { validate = callback; }}},
        $message: {error: msg => messages.push(msg)},
    };
    assert.equal(methods.saveReinstall.call(vm), undefined);
    assert.equal(await validate(false), false);
    assert.equal(await validate.call({}, true), undefined);
    assert.deepEqual(messages, ['refused']);
    assert.equal(vm.reinstallDialog, false);
    assert.equal(vm.submitLoading, false);

    result = error;
    vm.reinstallDialog = true;
    await assert.rejects(validate(true), error);
    assert.equal(vm.reinstallDialog, true);
    assert.equal(vm.submitLoading, true);
});
