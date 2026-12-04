const assert = require('node:assert/strict');
const {readFileSync} = require('node:fs');
const path = require('node:path');
const {test} = require('node:test');
const vm = require('node:vm');
const {types} = require('node:util');
const asyncToGenerator = require('@babel/runtime/helpers/asyncToGenerator');
const regeneratorRuntime = require('regenerator-runtime');
const {parseComponent} = require('vue-template-compiler');

function fixture(send) {
    const source = readFileSync(path.join(__dirname, '../src/views/SalesStatistics.vue'), 'utf8');
    const {script} = parseComponent(source);
    const timers = new Map();
    const cleared = [];
    let nextTimer = 1;
    const factory = vm.runInNewContext('(' + script.content.replace('export default ', '') + ')', {
        __adminRender0() {},
        __adminStaticRenderFns0: [],
        regeneratorRuntime,
        Promise,
        window: {zjmf_cw_lang: {}},
        setTimeout(callback, delay) {
            assert.equal(delay, 200);
            const id = nextTimer++;
            timers.set(id, callback);
            return id;
        },
        clearTimeout(id) {
            cleared.push(id);
            assert.ok(timers.delete(id));
        },
    });
    const modules = {
        '1da1': {a: asyncToGenerator},
        '2877': {a: options => ({exports: options})},
        a27e: {a: send},
    };
    const requireModule = id => modules[id] ?? {};
    requireModule.r = () => {};
    const module = {exports: {}};
    factory(module, module.exports, requireModule);

    return {options: module.exports.default, timers, cleared, runTimer(id) {
        const callback = timers.get(id);
        assert.ok(timers.delete(id));
        return callback();
    }};
}

function filters(overrides = {}) {
    return {
        id: 7, currentPage: 2, limit: 25, type: 4, searchType: 'name',
        search: {input: '', timer: null}, obj: {}, loading: 'hidden',
        start_time: ['first day', 'last day'], timetype: 4,
        ...overrides,
    };
}

test('pagination reads the user ID on the original side of each synchronous state update', async () => {
    const {options} = fixture(() => assert.fail('pagination should delegate to getTableData'));
    const events = [];
    const request = Promise.withResolvers();
    const page = {
        get id() { events.push('read id'); return 17; },
        set limit(value) { events.push(['limit', value]); },
        set currentPage(value) { events.push(['page', value]); },
        getTableData(id) {
            events.push(['load', id]);
            return request.promise;
        },
    };

    const size = options.methods.handleSizeChange.call(page, 50);
    const current = options.methods.currentChange.call(page, 4);
    assert.deepEqual(events, [
        ['limit', 50], 'read id', ['load', 17],
        'read id', ['page', 4], ['load', 17],
    ]);
    assert.ok(types.isPromise(size));
    assert.ok(types.isPromise(current));
    assert.equal(await size, undefined);
    assert.equal(await current, undefined);
    request.resolve();
});

test('pagination reports synchronous exceptions as rejected promises', async () => {
    const {options} = fixture(() => {});
    const error = new Error('synchronous fixture error');
    await assert.rejects(options.methods.handleSizeChange.call({
        set limit(value) { throw error; },
        getTableData() { assert.fail('should stop after failed assignment'); },
    }, 50), same => same === error);
    await assert.rejects(options.methods.currentChange.call({
        id: 17,
        getTableData() { throw error; },
    }, 4), same => same === error);
});

test('type search posts the new object synchronously and applies successful results in order', async () => {
    const request = Promise.withResolvers();
    const events = [];
    const page = filters({
        obj: {name: 'prior input'},
        $message: {error() { assert.fail('unexpected error message'); }},
    });
    for (const key of ['tableData', 'total', 'typeOptions', 'loading']) {
        Object.defineProperty(page, key, {
            configurable: true,
            set(value) { events.push([key, value]); },
        });
    }
    const {options} = fixture(({url, method, data}) => {
        assert.equal(url, 'sale/sale_records');
        assert.equal(method, 'post');
        assert.equal(data, page.obj);
        assert.deepEqual({...data}, {id: 7, page: 2, limit: 25, type: 4});
        assert.deepEqual(events, [['loading', 'visible']]);
        return request.promise;
    });

    const change = options.methods.changeSearch.call(page);
    assert.deepEqual(events, [['loading', 'visible']]);
    const record = [{id: 131}];
    const types = [{value: 4}];
    request.resolve({data: {status: 200, record, total: 13, type: types}});
    assert.equal(await change, undefined);
    assert.deepEqual(events, [
        ['loading', 'visible'], ['tableData', record], ['total', 13],
        ['typeOptions', types], ['loading', 'hidden'],
    ]);
});

test('search debounce uses the state at execution and preserves the old object for other types', async () => {
    const requests = [];
    const page = filters({$message: {error() { assert.fail('unexpected error message'); }}});
    const {options, timers, cleared, runTimer} = fixture(config => {
        assert.equal(config.url, 'sale/sale_records');
        assert.equal(config.method, 'post');
        assert.equal(page.loading, 'visible');
        requests.push(config.data);
        return Promise.resolve({data: {status: 200, record: [], total: 0, type: []}});
    });
    const watcher = options.watch['search.input'];
    assert.equal(watcher.deep, true);

    page.search.timer = 0;
    page.search.input = 'first';
    assert.equal(watcher.handler.call(page), undefined);
    const previous = page.search.timer;
    page.search.input = 'second';
    assert.equal(watcher.handler.call(page), undefined);
    const current = page.search.timer;
    assert.deepEqual(cleared, [previous]);
    assert.deepEqual([...timers.keys()], [current]);
    assert.equal(requests.length, 0);
    assert.equal(page.loading, 'hidden');
    page.id = 21;
    page.currentPage = 3;
    page.limit = 15;
    page.search.input = '';
    assert.equal(await runTimer(current), undefined);
    assert.equal(page.search.timer, current);
    assert.deepEqual({...requests[0]}, {id: 21, page: 3, limit: 15, name: ''});
    assert.equal(page.loading, 'hidden');

    for (const [type, input, expected] of [
        ['', 'ignored', {id: 21, page: 3, limit: 15}],
        ['pname', 'Product 17', {id: 21, page: 3, limit: 15, pname: 'Product 17'}],
    ]) {
        page.search.timer = null;
        watcher.handler.call(page);
        page.searchType = type;
        page.search.input = input;
        await runTimer(page.search.timer);
        assert.equal(requests.at(-1), page.obj);
        assert.deepEqual({...requests.at(-1)}, expected);
    }
    const oldObject = page.obj;
    page.search.timer = null;
    page.id = 35;
    page.searchType = 'type';
    watcher.handler.call(page);
    await runTimer(page.search.timer);
    assert.equal(requests.at(-1), oldObject);
    assert.equal(page.obj, oldObject);
    assert.equal(page.loading, 'hidden');
});

test('type and text searches keep the visible loading state after business and request failures', async () => {
    for (const mode of ['select', 'watcher']) {
        const messages = [];
        const oldRows = [{id: 42}];
        const page = filters({tableData: oldRows, $message: {error: message => messages.push(message)}});
        let reply = () => Promise.resolve({data: {status: '200', msg: 'strict status required'}});
        const {options, runTimer} = fixture(() => reply());
        const run = mode === 'select' ? () => options.methods.changeSearch.call(page) : () => {
            page.search.timer = null;
            options.watch['search.input'].handler.call(page);
            return runTimer(page.search.timer);
        };
        assert.equal(await run(), undefined);
        assert.deepEqual(messages, ['strict status required']);
        assert.equal(page.loading, 'visible');
        assert.equal(page.tableData, oldRows);

        reply = () => Promise.resolve({data: {status: 400, msg: 'invalid search'}});
        assert.equal(await run(), undefined);
        assert.deepEqual(messages, ['strict status required', 'invalid search']);
        assert.equal(page.loading, 'visible');

        const error = new Error('fixture request failure');
        reply = () => Promise.reject(error);
        await assert.rejects(run(), same => same === error);
        reply = () => { throw error; };
        await assert.rejects(run(), same => same === error);
        assert.deepEqual(messages, ['strict status required', 'invalid search']);
        assert.equal(page.loading, 'visible');
        assert.equal(page.tableData, oldRows);
    }
});

test('whole-table requests still include the selected date range and update commission totals', async () => {
    const request = Promise.withResolvers();
    const page = filters({
        obj: {name: 'operator', pname: 'fixture item', type: 4},
        ladder: {},
        $moment: date => ({format: unit => {
            assert.equal(unit, 'X');
            return date === 'first day' ? '1743465600' : '1746057600';
        }}),
        changeText() { this.didChangeText = true; },
    });
    const {options} = fixture(({url, method, data}) => {
        assert.equal(url, 'sale/sale_records');
        assert.equal(method, 'post');
        assert.deepEqual({...data, start_time: [...data.start_time]}, {
            id: 7, page: 2, limit: 25, name: 'operator', pname: 'fixture item', type: 4,
            start_time: [1743465600, 1746057600], time: 4,
        });
        return request.promise;
    });

    const result = options.methods.getTableData.call(page, 7);
    assert.equal(page.tableDataReady, false);
    assert.equal(page.tableLoading, true);
    assert.deepEqual(page.start_time, ['first day', 'last day']);
    request.resolve({data: {
        status: 200, this_month_commission_total: '2.50', this_month_sale_total: '14.00',
        last: {total: 5}, now_ladder: {turnover: 13}, record: [], total: 0, type: [],
    }});
    await result;
    assert.equal(page.tableLoading, false);
    assert.equal(page.tableDataReady, true);
    assert.equal(page.month_commission_total, '2.50');
    assert.equal(page.month_sale_total, '14.00');
    assert.ok(page.didChangeText);
});
