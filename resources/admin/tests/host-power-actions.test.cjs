'use strict';

const assert = require('node:assert/strict');
const path = require('node:path');
const {test} = require('node:test');
const vm = require('node:vm');
const {readSource} = require('../tools/source-files.cjs');

const pageFile = path.join(__dirname, '../src/views/CustomerProductInnerpage.script.js');
const factory = new vm.Script(`(${readSource(pageFile).replace('export default ', '')})`, {filename: pageFile});
const reply = (status, fields) => ({data: {status, ...fields}});
const plain = value => JSON.parse(JSON.stringify(value));
const flush = () => new Promise(resolve => setImmediate(resolve));

function fixture({power = {}, host = {}, window = {}} = {}) {
    const modules = {
        ade3: {a: (target, key, value) => Object.assign(target, {[key]: value})},
        be12: power,
        '6e81': host,
    };
    const load = id => modules[id] ?? {};
    load.n = () => () => {};
    const exports = {};
    factory.runInNewContext({window})({}, exports, load);
    const events = [];
    const instance = {
        ...exports.a.methods,
        hid: 42,
        pageData: {hostid: 73, host_data: {}, module_power_status: true},
        $lang: {operate_success: 'Done'},
        $message: {
            success: message => events.push(['success', message]),
            error: message => events.push(['error', message]),
        },
        getData() {
            assert.equal(this, instance);
            events.push('refresh');
        },
    };
    return {instance, events};
}

test('cloud rescue returns after registering validation and preserves the callback outcome', async () => {
    const response = Promise.withResolvers();
    const calls = [];
    const {instance, events} = fixture({host: {b(form) {
        assert.equal(this, undefined);
        calls.push(plain(form));
        return response.promise;
    }}});
    let validate;
    instance.$refs = {rescueCloudRef: {validate: callback => { validate = callback; }}};
    instance.rescueCloudForm = {system: 1, agree: 'yes'};
    instance.getDcimProgress = () => events.push('progress');
    instance.loopStatus = () => events.push('poll');

    assert.equal(await instance.rescueCloudSubmit(), undefined);
    assert.equal(await validate(false), undefined);
    assert.deepEqual(calls, []);
    const pending = validate(true);
    assert.equal(instance.submitLoading, true);
    assert.deepEqual(calls, [{system: 1, agree: 'yes', id: 73}]);
    assert.deepEqual(instance.rescueCloudForm, {system: 1, agree: 'yes'});
    response.resolve(reply(200, {msg: 'Rescue'}));
    assert.equal(await pending, undefined);
    assert.equal(instance.submitLoading, false);
    assert.deepEqual(events, [['success', 'Rescue'], 'refresh', 'progress', 'poll']);
});

test('confirmed module actions detach the request and schedule polling only after a successful non-terminate action', async () => {
    let response;
    const {instance, events} = fixture({power: {i(params) {
        assert.equal(this, undefined);
        events.push(plain(params));
        return response.promise;
    }}});
    let confirm;
    let poll;
    instance.$confirm = () => confirm.promise;
    instance.getPowerStatusCycle = () => events.push('poll');
    instance.scheduleHostAction = (callback, delay) => { poll = callback; events.push(delay); };

    for (const func of ['reboot', 'terminate', 'cancelled', 'rejected']) {
        confirm = Promise.withResolvers();
        response = Promise.withResolvers();
        const button = {type: 'default', func, loading: false};
        instance.$forceUpdate = () => events.push(button.loading);
        assert.equal(await instance.moduleButtonClick(button), undefined);
        assert.deepEqual(events, []);

        if (func === 'cancelled') {
            confirm.reject('cancel');
            await flush();
            assert.deepEqual(events, []);
            continue;
        }

        confirm.resolve();
        await flush();
        assert.deepEqual(events.splice(0), [true, {id: 42, func}]);
        if (func === 'rejected') {
            response.reject(new Error('offline'));
            await flush();
            assert.deepEqual(events, []);
            assert.equal(button.loading, true);
            continue;
        }

        response.resolve(reply(200));
        await flush();
        assert.deepEqual(events.splice(0), [['success', 'Done'], 'refresh', ...(func === 'reboot' ? [2000] : []), false]);
        if (func === 'reboot') {
            poll();
            assert.deepEqual(events.splice(0), ['poll']);
        }
    }
});

test('direct module console action waits for its response and opens after refresh', async () => {
    const response = Promise.withResolvers();
    const button = {type: 'default', func: 'panel'};
    const {instance, events} = fixture({
        power: {i(params) {
            events.push(plain(params));
            return response.promise;
        }},
        window: {open: url => events.push(url)},
    });
    instance.$forceUpdate = () => events.push(button.loading);
    const pending = instance.moduleButtonClick(button);
    assert.deepEqual(events, [true, {id: 42, func: 'panel'}]);
    response.resolve(reply(200, {data: {url: '/panel'}}));
    assert.equal(await pending, undefined);
    assert.deepEqual(events.slice(2), [['success', 'Done'], 'refresh', '/panel', false]);
});

test('DCIM pagination starts a detached refresh and assignment converts its ID', async () => {
    const response = Promise.withResolvers();
    const assigned = Promise.withResolvers();
    const {instance, events} = fixture({power: {
        h(search) {
            assert.equal(search, instance.search);
            assert.deepEqual(search, {page: 1, id: 42});
            return response.promise;
        },
        f(params) {
            assert.deepEqual(plain(params), {id: 42, dcimid: 19});
            return assigned.promise;
        },
    }});
    instance.search = {page: 3};
    instance.dcimAssignDialog = true;
    assert.equal(await instance.handleSizeChange(50), undefined);
    assert.equal(instance.dcimTableData, undefined);
    const list = [{id: 19}];
    response.resolve(reply(200, {data: {list, count: 1, server_group: ['group']}}));
    await flush();
    assert.equal(instance.dcimTableData, list);
    assert.deepEqual([instance.total, instance.server_groupOptions], [1, ['group']]);

    const pending = instance.assignHandleClick('19');
    assert.equal(instance.dcimAssignDialog, true);
    assigned.resolve(reply(200, {msg: 'Assigned'}));
    assert.equal(await pending, undefined);
    assert.equal(instance.dcimAssignDialog, false);
    assert.deepEqual(events, [['success', 'Assigned'], 'refresh']);
});

test('power status distinguishes a backend error from a rejected request', async () => {
    const failure = new Error('offline');
    let response = Promise.resolve(reply('200', {msg: 'Unavailable'}));
    const {instance, events} = fixture({power: {r: () => response}});
    const previous = {power: 'on'};
    instance.powerInfo = previous;

    const pending = instance.getPowerStatus();
    assert.equal(instance.powerLoading, true);
    assert.equal(await pending, undefined);
    assert.equal(instance.powerStatus, 'unknown');
    assert.equal(instance.powerInfo, previous);
    assert.equal(previous.msg, 'Unavailable');
    assert.equal(instance.powerLoading, false);

    response = Promise.reject(failure);
    await assert.rejects(instance.getPowerStatus(), error => error === failure);
    assert.equal(instance.powerLoading, true);
    assert.deepEqual(events, [['error', 'Unavailable']]);
});

test('power commands set their loading flag before requesting and refresh on success', async () => {
    for (const [action, endpoint] of [['on', 'p'], ['off', 'o'], ['reboot', 'q'], ['bmc', 'b']]) {
        const response = Promise.withResolvers();
        const failure = new Error('offline');
        const loading = `${action}Loading`;
        let rejected = false;
        const {instance, events} = fixture({power: {[endpoint](params) {
            assert.equal(this, undefined);
            assert.equal(instance[loading], true);
            assert.deepEqual(plain(params), {id: 42});
            return rejected ? Promise.reject(failure) : response.promise;
        }}});

        const method = `${action}HandleClick`;
        const pending = instance[method]();
        assert.deepEqual(events, []);
        response.resolve(reply(200, {msg: action}));
        assert.equal(await pending, undefined);
        assert.equal(instance[loading], false);
        assert.deepEqual(events.splice(0), [['success', action], 'refresh']);

        rejected = true;
        await assert.rejects(instance[method](), error => error === failure);
        assert.equal(instance[loading], true);
        assert.deepEqual(events, []);
    }
});

test('KVM refreshes before launching a detached download and VNC preserves its popup URL and geometry', async () => {
    const download = Promise.withResolvers();
    const {instance, events} = fixture({
        power: {
            m: () => reply(200, {name: 'console'}),
            n: () => reply(200, {data: {password: 'a+b', url: 'ws://host:80', host_token: 'a+b&c'}}),
        },
        window: {screen: {availHeight: 1000, availWidth: 1600}, open: (...args) => events.push(args)},
    });
    instance.downloadFiles = function (name) {
        assert.equal(this, instance);
        assert.equal(this.kvmLoading, true);
        events.push(name);
        return download.promise;
    };

    assert.equal(await instance.kvmHandleClick(), undefined);
    assert.equal(instance.kvmLoading, false);
    download.resolve();
    assert.equal(await instance.vncHandleClick(), undefined);
    assert.deepEqual(events, ['refresh', 'console', [
        'dcim/novnc?password=a+b&url=ws://host:80&host_token=a%2Bb%26c',
        'QRcodeWin42',
        'height=550, width=1100, top=210, left=245,toolbar=no, menubar=no,  scrollbars=yes,resizable=yes,location=no, status=no',
    ]]);
});
