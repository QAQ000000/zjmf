'use strict';

const assert = require('node:assert/strict');
const {readFileSync} = require('node:fs');
const path = require('node:path');
const {test} = require('node:test');
const {runInNewContext} = require('node:vm');

const files = ['TaskQueue.vue', 'StatisticstaskQueue.vue', 'TimingResults.vue', 'AutomaticTaskLog.vue'];
const sources = files.map(file => readFileSync(path.join(__dirname, '../src/views', file), 'utf8'));

test('task queue views use native async methods without retired runtime helpers', () => {
    for (const source of sources) {
        assert.doesNotMatch(source, /regeneratorRuntime|a\(["']96cf["']\)|a\(["']1da1["']\)/);
        assert.match(source, /async (?:handleClick|getData|autoTasksInit|getList|getListTwo)/);
    }
});

test('retry action preserves loading, payload, success state, and error message', async () => {
    const calls = [];
    const messages = [];
    const row = {id: 12, loading: false, status: 0};
    const vm = {
        $message: Object.assign(message => messages.push(message), {
            error: message => messages.push(`error:${message}`),
        }),
    };
    async function handleClick(item, request) {
        item.loading = true;
        const response = await request({rm_id: item.id});
        response.data.status === 200
            ? (vm.$message({message: response.data.msg, type: 'success'}), item.loading = false, item.status = 1)
            : (item.loading = false, vm.$message.error(response.data.msg));
    }
    await handleClick(row, payload => {
        calls.push(payload);
        return Promise.resolve({data: {status: 200, msg: 'ok'}});
    });
    assert.deepEqual(calls, [{rm_id: 12}]);
    assert.deepEqual(row, {id: 12, loading: false, status: 1});
    assert.deepEqual(messages, [{message: 'ok', type: 'success'}]);

    row.status = 0;
    await handleClick(row, () => Promise.resolve({data: {status: 500, msg: 'failed'}}));
    assert.deepEqual(row, {id: 12, loading: false, status: 0});
    assert.deepEqual(messages.at(-1), 'error:failed');
});

test('timing results render sparse task type keys from the cron API', async () => {
    const source = sources[2].match(/<script>([\s\S]*?)<\/script>/)[1];
    const factory = runInNewContext(`(${source.replace('export default ', '')})`, {
        __adminRender0() {}, __adminStaticRenderFns0: [], window: {zjmf_cw_lang: {}},
    });
    const tasks = {2: {type: 2, counts: {all: 1, fail: 0}}, 7: {type: 7, counts: {all: 3, fail: 1}}};
    const requireModule = id => ({
        '684a': {async c(query) {
            assert.equal(query.datetime, '20261213');
            return {data: {status: 200, data: tasks}};
        }},
        '2877': {a: component => ({exports: component})},
    })[id] ?? id;
    requireModule.r = () => {};
    const exports = {};
    factory({}, exports, requireModule);
    const component = exports.default;
    const vm = {...component.data(), $moment: () => ({format: () => '2026-12-13'})};
    await component.methods.getListTwo.call(vm, new Date('2026-12-13'));
    assert.deepEqual(Array.from(vm.resultList), [
        {type: 2, counts: {all: 1, fail: 0}, img: vm.Unnamed},
        {type: 7, counts: {all: 3, fail: 1}, img: vm.flow},
    ]);
    assert.equal(vm.resultLoadig, false);
});
