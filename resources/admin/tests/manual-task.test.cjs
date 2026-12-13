'use strict';

const assert = require('node:assert/strict');
const {readFileSync} = require('node:fs');
const path = require('node:path');
const {test} = require('node:test');
const {runInNewContext} = require('node:vm');

const directory = path.join(__dirname, '../src/views/manual-resource');
const source = ['recovery-and-status', 'task-progress-and-operations']
    .map(name => readFileSync(path.join(directory, `${name}.js`), 'utf8')).join('\n');

function loadMethods(services = {}) {
    return runInNewContext(`"use strict"; ({${source}})`, {c: services, o: {b: fn => fn}});
}

test('reinstall emits before showing the dialog and rejects when the event fails', async () => {
    const {reinstallDcim} = loadMethods();
    const events = [];
    const vm = {reinstallVis: false, $eventBus: {$emit(...args) {
        assert.equal(vm.reinstallVis, false);
        events.push(args);
    }}};
    const pending = reinstallDcim.call(vm, 17);
    assert.deepEqual(events, [['reinstall', 17]]);
    assert.equal(vm.reinstallVis, true);
    assert.equal(await pending, undefined);

    const error = new Error('event failed');
    vm.reinstallVis = false;
    vm.$eventBus.$emit = () => { throw error; };
    await assert.rejects(reinstallDcim.call(vm, 17), error);
    assert.equal(vm.reinstallVis, false);
});

test('IPMI and DCIM status requests run independently and preserve error handling', async () => {
    const ipmi = Promise.withResolvers();
    const dcim = Promise.withResolvers();
    const requests = [];
    const errors = [];
    const methods = loadMethods({
        A(id) { assert.equal(this, undefined); requests.push(['ipmi', id]); return ipmi.promise; },
        i(id) { assert.equal(this, undefined); requests.push(['dcim', id]); return dcim.promise; },
    });
    const vm = {$message: {error: message => errors.push(message)}};
    const ipmiRow = {id: 1, power_status: 'on'};
    const dcimRow = {id: 2, power_status: 'off'};
    const first = methods.refreshRow.call(vm, ipmiRow);
    const second = methods.dcimRefreshRow.call(vm, dcimRow);
    assert.deepEqual(requests, [['ipmi', 1], ['dcim', 2]]);
    assert.equal(ipmiRow.loading, true);
    assert.equal(dcimRow.loading, true);
    dcim.resolve({data: {status: 503, msg: 'busy', power_status: 'on'}});
    assert.equal(await second, undefined);
    assert.deepEqual(errors, ['busy']);
    assert.equal(dcimRow.power_status, 'on');
    assert.equal(dcimRow.loading, false);
    assert.equal(ipmiRow.loading, true);
    ipmi.resolve({data: {status: 200}});
    assert.equal(await first, undefined);
    assert.equal(ipmiRow.power_status, '');
    assert.equal(ipmiRow.loading, false);

    const error = new Error('offline');
    const failed = loadMethods({A: () => Promise.reject(error)});
    ipmiRow.power_status = 'on';
    await assert.rejects(failed.refreshRow.call(vm, ipmiRow), error);
    assert.equal(ipmiRow.loading, true);
    assert.equal(ipmiRow.power_status, 'on');
    assert.deepEqual(errors, ['busy']);
});

test('progress requests preserve pending, completed and error return values', async () => {
    const incomplete = {progress: 35};
    const completed = [];
    const error = new Error('progress offline');
    const responses = [
        {status: 200, data: incomplete}, {status: 503, msg: 'busy'}, {status: 200, data: completed},
    ];
    const {getProgress} = loadMethods({async q(payload) {
        assert.equal(this, undefined);
        assert.deepEqual({...payload}, {id: 7});
        if (!responses.length) throw error;
        return {data: responses.shift()};
    }});
    const errors = [];
    const vm = {$message: {error: message => errors.push(message)}};
    const row = {id: 7};
    assert.equal(await getProgress.call(vm, row), undefined);
    assert.equal(row.reinstallObj, incomplete);
    assert.equal(await getProgress.call(vm, row), false);
    assert.equal(row.reinstallObj, incomplete);
    assert.equal(await getProgress.call(vm, row), true);
    assert.equal(row.reinstallObj, completed);
    assert.equal(completed.progress, 100);
    await assert.rejects(getProgress.call(vm, row), error);
    assert.equal(row.reinstallObj, completed);
    assert.deepEqual(errors, ['busy']);
});

test('cancellation announces the request immediately and clears the result only on success', async () => {
    const request = Promise.withResolvers();
    const events = [];
    let response = request.promise;
    const {cancelTask} = loadMethods({d(payload) {
        assert.equal(this, undefined);
        assert.deepEqual({...payload}, {id: 9});
        events.push('request');
        return response;
    }});
    const row = {id: 9, result: 'running'};
    const vm = {
        $lang: {cancellation_request_made: 'sent'},
        $message: {success: message => events.push(message), error: message => events.push(message)},
    };
    const pending = cancelTask.call(vm, row);
    assert.deepEqual(events, ['sent', 'request']);
    assert.equal(row.result, 'running');
    request.resolve({data: {status: 500, msg: 'refused'}});
    assert.equal(await pending, undefined);
    assert.equal(row.result, 'running');

    const error = new Error('cancel offline');
    response = Promise.reject(error);
    await assert.rejects(cancelTask.call(vm, row), error);
    assert.equal(row.result, 'running');

    response = Promise.resolve({data: {status: 200, msg: 'cancelled'}});
    assert.equal(await cancelTask.call(vm, row), undefined);
    assert.equal(row.result, null);
    assert.deepEqual(events, ['sent', 'request', 'refused', 'sent', 'request', 'sent', 'request', 'cancelled']);
});
