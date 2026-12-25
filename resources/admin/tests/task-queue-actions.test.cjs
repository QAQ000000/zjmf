'use strict';

const assert = require('node:assert/strict');
const {readFileSync} = require('node:fs');
const path = require('node:path');
const {test} = require('node:test');
const {runInNewContext} = require('node:vm');

const files = ['TaskQueue.vue', 'StatisticstaskQueue.vue', 'TimingResults.vue', 'AutomaticTaskLog.vue'];
const sources = files.map(file => readFileSync(path.join(__dirname, '../src/views', file), 'utf8'));

const queueSource = readFileSync(path.join(__dirname, '../src/factories/renewal-task-queue.js'), 'utf8');

test('task queue views use native async methods without retired runtime helpers', () => {
    for (const source of [...sources, queueSource]) {
        assert.doesNotMatch(source, /regeneratorRuntime|a\(["']96cf["']\)|a\(["']1da1["']\)/);
        if (source === sources[1]) assert.match(source, /a\("renewal-task-queue"\)\(s\)/);
        else assert.match(source, /async (?:handleClick|getData|autoTasksInit|getList|getListTwo)/);
    }
});

test('upstream retries update independently, ignore stale polls and stop on completion or unmount', async () => {
    const calls = [], requests = [], messages = [];
    let timer, updates = 0;
    const module = {};
    runInNewContext('(' + queueSource.replace('export default ', '') + ')', {
        location: {href: '/admin/'}, setTimeout(fn, delay) { assert.equal(delay, 3000); return timer = fn; },
        clearTimeout(fn) { if (fn === timer) timer = undefined; },
    })(module);
    const mixin = module.exports({
        t: ({rm_id}) => new Promise(resolve => calls.push({id: rm_id, resolve})),
        u: params => new Promise(resolve => requests.push({params, resolve})),
    });
    const page = {...mixin.methods, tableList: [], search: {page: 2, limit: 20}, searchInput: 'host',
        $message: Object.assign(message => messages.push(message.type), {error: assert.fail}),
        $urlUpdate() { updates++; }, $route: {query: {}}, formType: value => value, activeType: value => value};
    mixin.created.call(page);
    const rows = (...list) => ({data: {status: 200, data: {count: 2, list}}});
    const first = {id: 1, status: 0}, second = {id: 2, status: 0};
    const accepted = {data: {status: 202, msg: '已加入队列', data: {retry_state: 'queued'}}};
    const initial = page.getData();
    requests[0].resolve(rows(first, second));
    await initial;
    const submit = page.handleClick(page.tableList[0]);
    await page.handleClick(page.tableList[0]);
    assert.equal(page.tableList[0].loading, true);
    calls[0].resolve(accepted);
    await submit;
    assert.equal(page.tableList[0].status, 0);
    assert.equal(page.tableList[0].retry_state, 'queued');
    await page.handleClick(page.tableList[0]);
    const stale = timer();
    const another = page.handleClick(page.tableList[1]);
    calls[1].resolve(accepted);
    await another;
    requests[1].resolve(rows(first, second));
    await stale;
    assert.deepEqual(calls.map(call => call.id), [1, 2]);
    assert.deepEqual(messages, ['info', 'info']);
    assert.equal(page.tableList[1].retry_state, 'queued');
    const running = timer();
    requests[2].resolve(rows({...first, retry_state: 'running'}, {...second, retry_state: 'queued'}));
    await running;
    assert.equal(page.tableList[0].retry_state, 'running');
    const finish = timer();
    requests[3].resolve(rows({...first, status: 1}, {...second, description: '余额不足'}));
    await finish;
    assert.equal(timer, undefined);
    assert.equal(page.tableList[0].status, 1);
    assert.equal(page.tableList[1].description, '余额不足');
    assert.equal(page.tableList[1].retry_state, null);
    assert.equal(updates, 1);
    assert.deepEqual({...requests[3].params}, {page: 2, limit: 20, keywords: 'host'});
    const again = page.handleClick(page.tableList[1]);
    calls[2].resolve(accepted);
    await again;
    assert.equal(typeof timer, 'function');
    mixin.beforeDestroy.call(page);
    assert.equal(timer, undefined);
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
