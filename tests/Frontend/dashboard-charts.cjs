/* Run with: node tests/Frontend/dashboard-charts.cjs. No HTTP or database access. */
const assert = require('node:assert/strict');
const vm = require('node:vm');
const {chunkFile, entryFile, readScript} = require('./support/admin-assets.cjs');

const modules = Object.create(null), cache = Object.create(null);
const timers = [];
const elements = new Map();
const browser = {webpackJsonp: {push(chunk) { Object.assign(modules, chunk[1]); }}};
const document = {getElementById: id => elements.get(id) || null};
const sandbox = vm.createContext({
    window: browser, document, Promise, console,
    localStorage: {getItem: () => '{}', removeItem() {}},
    setTimeout(callback) { timers.push(callback); },
    clearTimeout() {},
});
for (const file of [
    entryFile('vendors~app~b9cf3951'),
    entryFile('vendors~app~253ae210'),
    chunkFile('homePage~31ecd969'),
]) vm.runInContext(readScript(file), sandbox, {filename: file});

const nativePolyfills = new Set([
    'a623', '4de4', '7db0', '4160', 'caad', 'd81d', 'a434', 'b0c0',
    'a9e3', 'dca8', 'ac1f', '2532', '1276', '159b', 'd3b7', 'e6cf', 'f59b',
]);
let currentFixture;
function requireModule(id) {
    if (id === 'a27e') return {a(request) {
        currentFixture.requests.push(request);
        if (currentFixture.failure?.url === request.url) {
            return Promise.reject(currentFixture.failure.error);
        }
        return Promise.resolve({data: request.url === 'report/base_info'
            ? currentFixture.response
            : {status: 200, data: currentFixture.allowedModules}});
    }};
    if (id === 'aa47') return {a: {create() {}}};
    if (id === '2877') return {a: (options, render) => ({exports: Object.assign(options, {render})})};
    if (nativePolyfills.has(id)) return {};
    if (cache[id]) return cache[id].exports;
    if (!modules[id]) throw new Error('Missing actual dashboard dependency: ' + id);
    const module = cache[id] = {exports: {}};
    modules[id](module, module.exports, requireModule);
    return module.exports;
}
requireModule.d = (target, key, getter) => Object.defineProperty(target, key, {enumerable: true, get: getter});
requireModule.r = target => Object.defineProperty(target, '__esModule', {value: true});
requireModule.n = module => {
    const getter = module && module.__esModule ? () => module.default : () => module;
    requireModule.d(getter, 'a', getter);
    return getter;
};
requireModule('96cf');
const component = requireModule('0537').default;
const plain = value => JSON.parse(JSON.stringify(value));
const flushTimers = () => { while (timers.length) timers.shift()(); };

function fixture(moduleData, allowedModules = [{id: 1, name: 'income', sort: 1, enable: 1}]) {
    elements.clear();
    for (const [id, elementId] of [[4, 'tradeChartBox'], [7, 'monthRankChartBox'], [10, 'monthStaffRankChartBox']]) {
        if (allowedModules.some(module => module.id === id && module.enable)) elements.set(elementId, {id: elementId});
    }
    const charts = [];
    const income = {today: '17.50'}, order = {today: 3};
    const data = {install_version: '3.5.8', last_version: '3.5.8', marker: 'retained'};
    if (moduleData !== undefined) data.modules = moduleData;
    if (moduleData && !Array.isArray(moduleData)) Object.assign(moduleData, {income, order});
    const page = {
        $lang: new Proxy({}, {get: (_, key) => String(key)}),
        $axios: {isCancel: error => Boolean(error?.__CANCEL__)},
        $message: {success() {}, error() {}},
        $echarts: {init(element) {
            if (!element) throw new Error('No visible chart element');
            const chart = {id: element.id, options: [], resized: 0, disposed: false,
                setOption(option) { this.options.push(option); },
                resize() { this.resized++; }, dispose() { this.disposed = true; }};
            charts.push(chart);
            return chart;
        }},
    };
    Object.assign(page, component.data.call(page));
    for (const [name, method] of Object.entries(component.methods)) page[name] = method.bind(page);
    currentFixture = {page, charts, income, order, requests: [], allowedModules,
        response: {status: 200, msg: 'Synthetic dashboard', data}};
    return currentFixture;
}

const tests = [];
const test = (name, run) => tests.push({name, run});

test('dashboard initialization handles route cancellation and preserves genuine errors', async () => {
    const cancelled = Object.assign(new Error('Route changed'), {__CANCEL__: true});
    const modules = fixture({});
    modules.failure = {url: 'report/get_base_module', error: cancelled};
    await component.created.call(modules.page);
    assert.deepEqual(modules.requests.map(request => request.url), ['report/get_base_module']);

    const info = fixture({});
    info.failure = {url: 'report/base_info', error: cancelled};
    await component.created.call(info.page);
    assert.deepEqual(info.requests.map(request => request.url), ['report/get_base_module', 'report/base_info']);
    flushTimers();

    const network = fixture({});
    const failure = new Error('Network unavailable');
    network.failure = {url: 'report/get_base_module', error: failure};
    await assert.rejects(component.created.call(network.page), error => error === failure);
});

for (const [label, input] of [['missing modules', undefined], ['null modules', null], ['empty modules', []], ['no charts', {}]]) {
    test(`${label}: initialization ends loading and resize tolerates hidden charts`, async () => {
        const f = fixture(input);
        f.page.resize();
        await component.created.call(f.page);
        flushTimers();
        f.page.resize();
        assert.equal(f.page.dataLoading, false);
        assert.equal(f.page.salesRankingEmpty, true);
        assert.equal(f.page.staffSalesRankingEmpty, true);
        assert.equal(f.page.tradeEmpty, true);
        assert.deepEqual(plain(f.page.checkTools), [1]);
        assert.deepEqual(plain(f.page.showModules).map(module => module.id), [1]);
        assert.equal(f.page.pageData.marker, 'retained');
        assert.equal(f.charts.length, 0, 'hidden modules do not create charts');
        assert.deepEqual(f.requests.map(request => request.url), ['report/get_base_module', 'report/base_info']);
        if (input && !Array.isArray(input)) {
            assert.strictEqual(f.page.pageData.modules.income, f.income);
            assert.strictEqual(f.page.pageData.modules.order, f.order);
        }
    });
}

test('a visible ranking retains its values while omitted charts stay empty', async () => {
    const ranking = [{total_amount: '12.50', name: 'Synthetic sale'}];
    const f = fixture({sales_ranking: ranking}, [
        {id: 1, name: 'income', sort: 1, enable: 1},
        {id: 7, name: 'sales_ranking', sort: 2, enable: 1},
    ]);
    await component.created.call(f.page);
    flushTimers();
    f.page.resize();
    assert.equal(f.page.dataLoading, false);
    assert.equal(f.page.salesRankingEmpty, false);
    assert.equal(f.page.staffSalesRankingEmpty, true);
    assert.equal(f.page.tradeEmpty, true);
    assert.strictEqual(f.page.pageData.modules.sales_ranking, ranking);
    assert.strictEqual(f.page.pageData.modules.income, f.income);
    assert.equal(f.charts.length, 1);
    assert.equal(f.charts[0].resized, 1);
    assert.deepEqual(plain(f.charts[0].options.at(-1).series[0].data), [{value: 12.5, name: 'Synthetic sale'}]);
    assert.deepEqual(plain(f.page.showModules).map(module => module.id), [1, 7]);
});

test('each chart refresh can omit its data without changing other modules', async () => {
    const f = fixture({});
    await f.page.getBaseInfo('init');
    for (const name of ['trade', 'sales_ranking', 'staff_sales_ranking']) {
        f.response = {status: 200, msg: 'Synthetic refresh', data: {install_version: '3.5.8', last_version: '3.5.8'}};
        const pending = f.page.getBaseInfo(name);
        assert.equal(f.page.dataLoading, true);
        await pending;
        f.page.chartChange();
        flushTimers();
        f.page.resize();
        assert.equal(f.page.dataLoading, false);
        assert.deepEqual(plain(f.page.pageData.modules[name]), []);
        assert.strictEqual(f.page.pageData.modules.income, f.income);
        assert.strictEqual(f.page.pageData.modules.order, f.order);
    }
});

test('all chart values and non-chart data survive normal initialization and refresh', async () => {
    const trade = {tomonth: [{date: '2026-11-01', amount_total: '25.50', count: '2'}], pre_month: [{count: '1'}]};
    const sales = [{total_amount: '12.50', name: 'Synthetic sale'}];
    const staff = [{total_amount: '13.00', sale_username: 'Synthetic staff'}];
    const f = fixture({trade, sales_ranking: sales, staff_sales_ranking: staff}, [
        {id: 4, name: 'trade', sort: 1, enable: 1},
        {id: 7, name: 'sales_ranking', sort: 2, enable: 1},
        {id: 10, name: 'staff_sales_ranking', sort: 3, enable: 1},
    ]);
    await component.created.call(f.page);
    flushTimers();
    assert.strictEqual(f.page.pageData.modules.trade, trade);
    assert.strictEqual(f.page.pageData.modules.sales_ranking, sales);
    assert.strictEqual(f.page.pageData.modules.staff_sales_ranking, staff);
    assert.strictEqual(f.page.pageData.modules.income, f.income);
    assert.strictEqual(f.page.pageData.modules.order, f.order);
    assert.deepEqual(plain(f.charts.find(chart => chart.id === 'tradeChartBox').options.at(-1).series), [{data: [25.5]}, {data: [2]}, {data: [1]}]);
    assert.deepEqual(plain(f.charts.find(chart => chart.id === 'monthStaffRankChartBox').options.at(-1).series[0].data), [{value: 13, name: 'Synthetic staff'}]);
    for (const name of ['trade', 'sales_ranking', 'staff_sales_ranking']) await f.page.getBaseInfo(name);
    f.page.resize();
    assert.equal(f.page.dataLoading, false);
    assert.equal(f.page.salesRankingEmpty, false);
    assert.equal(f.page.staffSalesRankingEmpty, false);
    assert.ok(f.charts.every(chart => chart.resized === 1));
});

(async () => {
    for (const {name, run} of tests) {
        await run();
        console.log('PASS ' + name);
    }
    console.log(`${tests.length}/${tests.length} actual compiled dashboard tests passed`);
})().catch(error => { console.error(error.stack); process.exitCode = 1; });
