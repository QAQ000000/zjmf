'use strict';

const assert = require('node:assert/strict');
const path = require('node:path');
const {test} = require('node:test');
const vm = require('node:vm');
const {readSource} = require('../tools/source-files.cjs');

const file = path.join(__dirname, '../src/views/manual-resource/power-and-console.js');
const methods = new vm.Script(`({${readSource(file)}})`, {filename: file});

function fixture(c, open) {
    const events = [];
    const confirmations = [];
    const refresh = Promise.withResolvers();
    const instance = {
        ...methods.runInNewContext({c, open: open ?? (url => events.push(['open', url]))}),
        $lang: {
            hint: 'Hint', confirm: 'Confirm', cancel: 'Cancel',
            sure_turn_on: 'Start?', sure_turn_off: 'Stop?',
            sure_want_restart: 'Restart?', sure_want_open_VNC: 'Open VNC?',
        },
        $confirm(prompt, title, options) {
            assert.equal(this, instance);
            assert.equal(title, 'Hint');
            assert.deepEqual({...options}, {confirmButtonText: 'Confirm', cancelButtonText: 'Cancel', type: 'warning'});
            const confirmation = {...Promise.withResolvers(), prompt};
            confirmations.push(confirmation);
            return {
                then(callback) {
                    const result = confirmation.promise.then(callback);
                    confirmation.result = result;
                    return result;
                },
            };
        },
        $message: {
            success: message => events.push(['success', message]),
            error: message => events.push(['error', message]),
        },
        getData() {
            assert.equal(this, instance);
            events.push(['refresh']);
            return refresh.promise;
        },
    };
    return {instance, events, confirmations};
}

test('power commands keep independent confirmations and detached requests and refreshes', {timeout: 1000}, async () => {
    const commands = [
        ['onIpmi', 'w', 'Start?'], ['onDcim', 'g', 'Start?'],
        ['offIpmi', 'v', 'Stop?'], ['offDcim', 'f', 'Stop?'],
        ['rebootIpmi', 'x', 'Restart?'], ['rebootDcim', 'h', 'Restart?'],
    ];
    const calls = [];
    const requests = commands.map(() => Promise.withResolvers());
    const c = Object.fromEntries(commands.map(([, api], index) => [api, function (id) {
        assert.equal(this, undefined);
        calls.push([api, id]);
        return requests[index].promise;
    }]));
    const {instance, events, confirmations} = fixture(c);

    const results = await Promise.all(commands.map(([name], index) => instance[name](index)));
    assert.deepEqual(results, commands.map(() => undefined));
    assert.deepEqual(confirmations.map(({prompt}) => prompt), commands.map(([, , prompt]) => prompt));
    assert.deepEqual(calls, []);

    confirmations.forEach(({resolve}) => resolve());
    await Promise.resolve();
    assert.deepEqual(calls, commands.map(([, api], index) => [api, index]));
    for (const [index, request] of [...requests.entries()].reverse()) {
        const status = index === 1 ? '200' : 200;
        request.resolve({data: {status, msg: index}});
        assert.equal(await confirmations[index].result, undefined);
        assert.deepEqual(events.splice(0), index === 1 ? [['error', index]] : [['success', index], ['refresh']]);
    }
});

test('cancellation and request rejection keep their original errors on the confirmation chain', async () => {
    const failure = new Error('offline');
    const calls = [];
    const {instance, events, confirmations} = fixture({w: id => {
        calls.push(id);
        return Promise.reject(failure);
    }});

    assert.equal(await instance.onIpmi(1), undefined);
    const cancelled = assert.rejects(confirmations[0].result, reason => reason === 'cancel');
    confirmations[0].reject('cancel');
    await cancelled;
    assert.deepEqual(calls, []);

    assert.equal(await instance.onIpmi(2), undefined);
    const rejected = assert.rejects(confirmations[1].result, reason => reason === failure);
    confirmations[1].resolve();
    await rejected;
    assert.deepEqual(calls, [2]);
    assert.deepEqual(events, []);
});

test('VNC opens each successful console URL without refreshing and reports backend errors', async () => {
    const replies = [
        {status: 200, vnc_url: '/ipmi'},
        {status: 200, data: {password: 'a&b', url: '/dcim?x=y'}},
        {status: 403, msg: 'Unavailable'},
    ];
    const {instance, events, confirmations} = fixture({
        y: async id => ({data: replies[id]}),
        j: async id => ({data: replies[id]}),
    });

    for (const [id, name] of ['vncIpmi', 'vncDcim', 'vncDcim'].entries()) {
        assert.equal(await instance[name](id), undefined);
        assert.equal(confirmations[id].prompt, 'Open VNC?');
        confirmations[id].resolve();
        assert.equal(await confirmations[id].result, undefined);
    }
    assert.deepEqual(events, [
        ['open', '/ipmi'],
        ['open', 'upper/dcim_client/vnc?password=a&b&url=/dcim?x=y'],
        ['error', 'Unavailable'],
    ]);
    const params = {password: 'a', url: '/dcim'};
    assert.equal(await instance.vncDcim02(params), undefined);
    assert.deepEqual(events.at(-1), ['open', 'upper/dcim_client/vnc?password=a&url=/dcim']);
    const failure = new Error('open failed');
    const failing = fixture({}, () => { throw failure; }).instance;
    await assert.rejects(failing.vncDcim02(params), reason => reason === failure);
});
