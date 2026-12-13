'use strict';

const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const test = require('node:test');
const vm = require('node:vm');
const {parseComponent} = require('vue-template-compiler');

const root = path.join(__dirname, '../src/views');
const nextTurn = () => new Promise(resolve => setImmediate(resolve));

function load(view, modules) {
    const source = fs.readFileSync(path.join(root, `${view}.vue`), 'utf8');
    assert.doesNotMatch(source, /regeneratorRuntime|\("(?:96cf|1da1)"\)/);
    const script = parseComponent(source).script.content.replace('export default ', '');
    const factory = vm.runInNewContext(`(${script})`, {
        __adminRender0() {}, __adminStaticRenderFns0: [],
        window: {zjmf_cw_lang: {}, document: {body: {clientWidth: 1200}}},
        localStorage: {getItem: () => '25'},
        location: {href: 'https://example.test/admin'},
    });
    const imports = id => {
        assert.ok(!['96cf', '1da1'].includes(id), `obsolete async import ${id}`);
        if (id === '2877') return {a: definition => ({exports: definition})};
        return modules[id] || {};
    };
    imports.r = () => {};
    const exports = {};
    factory({}, exports, imports);
    return exports.default;
}

function page(component, overrides = {}) {
    const events = [];
    const context = {
        $message: {error: message => events.push(['error', message])},
        $lang: new Proxy({}, {get: (_, key) => key}),
        $route: {query: {}},
        $urlUpdate() {},
        $moment: value => ({format: format => format === 'X' ? String(value / 1000) : String(value)}),
        ...overrides,
    };
    Object.assign(context, component.data.call(context), component.methods);
    return {context, events};
}

test('notification views keep native async request and response behavior', async () => {
    const informCalls = [];
    const inform = load('InformLog', { '90ba': {i: search => {
        informCalls.push(search);
        return Promise.resolve({data: {status: 200, count: 2, data: [{id: 1}]}});
    }}});
    const informPage = page(inform);
    await informPage.context.getData();
    assert.deepEqual(informCalls, [informPage.context.search]);
    assert.deepEqual([informPage.context.totalCount, informPage.context.tableData], [2, [{id: 1}]]);

    const stationCalls = [];
    const station = load('StationLetterLog', {'f4bb': {a: search => {
        stationCalls.push({...search, search_time: search.search_time.slice()});
        return Promise.resolve({data: {status: 200, data: {count: 1, list: [{id: 3}]}}});
    }}});
    const stationPage = page(station, {$route: {query: {}}, $urlUpdate: () => {}});
    stationPage.context.search.search_timeShow = [10, 20];
    await stationPage.context.getSystemlog('loading');
    assert.deepEqual(Array.from(stationCalls[0].search_time), [10, 20]);
    assert.deepEqual([stationPage.context.totalCount, JSON.stringify(stationPage.context.tableData), stationPage.context.tableLoading, stationPage.context.btnLoading], [1, JSON.stringify([{id: 3}]), false, false]);

    const customerCalls = [];
    const customer = load('CustomerStationLetterList', {'f4bb': {a: search => {
        customerCalls.push({...search, search_time: search.search_time.slice()});
        return Promise.resolve({data: {status: 200, data: {count: 1, list: [{id: 4}]}}});
    }}});
    const customerPage = page(customer);
    customerPage.context.search.search_timeShow = [1000, 2000];
    await customerPage.context.getSystemlog('loading');
    assert.deepEqual(Array.from(customerCalls[0].search_time), [1, 2]);
    assert.deepEqual([customerPage.context.totalCount, JSON.stringify(customerPage.context.tableData), customerPage.context.tableLoading, customerPage.context.btnLoading], [1, JSON.stringify([{id: 4}]), false, false]);
});

test('notification list preserves reset behavior on failed requests', async () => {
    let rejectRequest;
    const notify = load('NotifyList', {'26476': {c: {getUserListReq: () => new Promise((_, reject) => { rejectRequest = reject; })}}});
    const notifyPage = page(notify);
    const pending = notifyPage.context.getTableData();
    rejectRequest(new Error('offline'));
    await pending;
    assert.equal(notifyPage.context.tableData.length, 0);

    const failed = load('InformLog', {'90ba': {i: () => Promise.resolve({data: {status: 500, msg: 'failed'}})}});
    const failedPage = page(failed);
    await failedPage.context.getData();
    assert.deepEqual(failedPage.events, [['error', 'failed']]);
    await nextTurn();
});
