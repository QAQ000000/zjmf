'use strict';

const assert = require('node:assert/strict');
const {readFileSync} = require('node:fs');
const path = require('node:path');
const {test} = require('node:test');
const vm = require('node:vm');

function read(relativePath) {
    return readFileSync(path.join(__dirname, '../src', relativePath), 'utf8');
}

function method(source, name, nextName) {
    const start = source.indexOf(`${name}: async function`);
    const end = nextName
        ? source.indexOf(`\n        },\n        ${nextName}:`, start)
        : source.indexOf('\n        }\n      },', start);
    assert.notEqual(start, -1, `${name} is async`);
    assert.notEqual(end, -1, `${name} has a method boundary`);
    return source.slice(start, end + 10).replace(/,$/, '');
}

function evaluate(source, globals) {
    return vm.runInNewContext(`({${source}})`, globals);
}

test('customer notice queries await stubbed APIs and preserve status handling', async () => {
    const files = [
        ['components/CustomerNoticelog~31ecd969/9965.vue', 'getData', 'resetForm', 'g'],
        ['components/CustomerNoticelog~31ecd969/8b1d.vue', 'getSystemlog', 'handleSizeChange', 'a'],
        ['components/CustomerNoticelog~31ecd969/a951.vue', 'getData', 'resetForm', 'j'],
    ];
    for (const [file, name, next, apiName] of files) {
        const source = read(file);
        assert.doesNotMatch(source, /regeneratorRuntime|a\("96cf"\)|a\("1da1"\)/);
        const calls = [];
        const componentMethod = method(source, name, next);
        const api = {[apiName]: async search => {
            calls.push(search);
            return {data: {status: 200, count: 3, data: [], list: [], user_list: []}};
        }};
        const methods = evaluate(componentMethod, {o: api, location: {href: '/admin/'}});
        const instance = {
            search: {search_timeShow: [], search_time: undefined}, uid: 5,
            $route: {query: {}}, $urlUpdate() {}, $moment: () => ({format: () => '1'}),
            $message: {error(message) { calls.push(message); }},
        };
        await methods[name].call(instance, 'loading');
        assert.equal(calls.length, 1);
        assert.equal(instance.tableLoading, false);
        assert.equal(instance.btnLoading, false);
        if (file.includes('/8b1d.')) {
            api[apiName] = async () => ({data: {status: 500, msg: 'failed'}});
            await methods[name].call(instance);
            assert.equal(instance.tableLoading, true);
        }
    }
});

test('notice settings keep caught failures and serialize selected channels', async () => {
    const files = [
        'views/AutoReplySetting/event-notices.js',
        'views/AutoReplySetting/renewal-notices.js',
    ];
    for (const file of files) {
        const source = read(file);
        assert.doesNotMatch(source, /regeneratorRuntime/);
        assert.match(source, /getFormInfo: async function|getNoticeSet: async function/);
        assert.match(source, /changeSwitch: async function/);
    }
    const source = read(files[0]);
    const change = method(source, 'changeSwitch', '');
    const calls = [];
    const methods = evaluate(change, {
        c: {c: {async setSettingReq(payload) { calls.push(payload); return {data: {status: 200, msg: 'saved'}}; }}},
        l: {a: Object.assign},
    });
    const instance = {
        formInfo: {event: {qq: true, wx: false, senior_i_type: []}},
        $message: {success: message => calls.push(message), error: message => calls.push(message)},
        getFormInfo() { calls.push('refresh'); },
    };
    await methods.changeSwitch.call(instance);
    assert.deepEqual(JSON.parse(JSON.stringify(calls[0])), {
        config: {event: {senior_i_type: ['qq']}}, active: 0,
    });
    assert.deepEqual(calls.slice(1), ['saved', 'refresh']);
});
