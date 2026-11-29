/* Execute the actual published statistics components without HTTP or business data. */
const assert = require('node:assert/strict');
const crypto = require('node:crypto');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');

const root = path.resolve(__dirname, '../..');
const admin = process.env.ZJMF_ADMIN_FRONTEND_DIR || path.join(root, 'public/admin');
const js = path.join(admin, 'js');
const index = fs.readFileSync(path.join(admin, 'index.html'), 'utf8');
const runtimeFile = index.match(/\bjs\/(app~5a11b65b\.[0-9a-f]{8}\.js)/)?.[1];
assert.ok(runtimeFile, 'the HTML loads the application runtime');
const runtime = fs.readFileSync(path.join(js, runtimeFile), 'utf8');
const chunkNames = ['RevenueRanking~f71cff67', 'AnnualStatistics~31ecd969'];
const hashes = Object.fromEntries(chunkNames.map(name => [name,
    [...runtime.matchAll(new RegExp('"' + name + '":"([a-f0-9]{8})"', 'g'))].map(match => match[1])]));
const originals = ['RevenueRanking~f71cff67.c6c67255.js', 'AnnualStatistics~31ecd969.43761d4b.js'];
const chunks = process.env.STATISTICS_TEST_ORIGINAL ? originals : chunkNames.map(name => `${name}.${hashes[name][0]}.js`);
const modules = Object.create(null), cache = Object.create(null);
let current;
const browser = {zjmf_cw_lang: {}, addEventListener() {}, removeEventListener() {},
    webpackJsonp: {push(chunk) { Object.assign(modules, chunk[1]); }}};
const sandbox = vm.createContext({window: browser,
    document: {getElementById: () => current.chartNode}, Promise, console});
for (const file of ['vendors~app~b9cf3951.daac1ffc.js', 'vendors~app~253ae210.731e5409.js', ...chunks]) {
    vm.runInContext(fs.readFileSync(path.join(js, file), 'utf8'), sandbox, {filename: file});
}
function requireModule(id) {
    if (id === 'a27e') return {a(request) {
        current.requests.push(request);
        return current.send(request);
    }};
    if (id === '2877') return {a: (options, render, staticRenderFns) => ({
        exports: Object.assign(options, {render, staticRenderFns}),
    })};
    if (['99af', 'b0c0', 'bece', 'a9e3', 'ac1f', '1276', 'd3b7', 'e6cf', 'f59b'].includes(id)) return {};
    if (cache[id]) return cache[id].exports;
    if (!modules[id]) throw new Error('Missing actual statistics dependency: ' + id);
    const module = cache[id] = {exports: {}};
    modules[id](module, module.exports, requireModule);
    return module.exports;
}
requireModule.d = (target, key, getter) => Object.defineProperty(target, key, {enumerable: true, get: getter});
requireModule.r = target => Object.defineProperty(target, '__esModule', {value: true});
requireModule.n = module => {
    const getter = module && module.__esModule ? () => module.default : () => module;
    requireModule.d(getter, 'a', getter); return getter;
};
requireModule('96cf');
const components = {ranking: requireModule('4c2b').default, annual: requireModule('4ce9').default};
const plain = value => JSON.parse(JSON.stringify(value));
const currencies = [{code: 'CNY', prefix: '¥', suffix: '元'}, {code: 'USD', prefix: '$', suffix: 'USD'}];
const ranking = (code = 'CNY', rows = []) => ({status: 200, data: rows, currencies, currency_code: code});
const annualTable = rows => ({status: 200, data: {year_count: rows, year_count_num: rows.length}});
const annualChart = (values = []) => ({status: 200, data: {
    all: {income: 125, expenses: 25, last: 100, currency_prefix: '¥', currency_code: 'CNY'},
    chart: {years: values.length ? ['2025年'] : [], list: values.length
        ? [{year: '2025', prefix: '¥', data: values}] : []},
}});

function fixture(kind) {
    const component = components[kind], errors = [], requests = [], charts = [];
    const page = {$lang: new Proxy({year: '年'}, {get: (object, key) => object[key] || String(key)}),
        $message: {error: message => errors.push(message)},
        $once() {}, $router: {push() {}},
        $echarts: {init(element) {
            if (!element) throw new Error('Synthetic missing chart element');
            const chart = {options: [], resized: 0,
                setOption(option, replace) { this.options.push({option, replace}); },
                resize() { this.resized++; }};
            charts.push(chart); return chart;
        }},
    };
    Object.assign(page, component.data.call(page));
    for (const [name, method] of Object.entries(component.methods)) page[name] = method.bind(page);
    page._self = page;
    page.$createElement = page._c = (tag, data, children) => {
        if (Array.isArray(data)) [children, data] = [data, {}];
        return {tag, data: data || {}, children: children || []};
    };
    page._v = text => ({text}); page._s = String; page._e = () => null;
    page._u = slots => Object.fromEntries(slots.map(slot => [slot.key, slot.fn]));
    page._l = (rows, render) => rows.map(render);
    page._m = index => component.staticRenderFns[index].call(page);
    const f = current = {page, component, errors, requests, charts, chartNode: {id: 'yearsChart'},
        responses: {forward_client: ranking(), year_reports: annualTable([]), year_reports_chart: annualChart()},
        render: () => component.render.call(page),
    };
    f.defaultSend = request => Promise.resolve({data: f.responses[request.url]});
    f.send = f.defaultSend;
    return f;
}
function find(node, predicate) {
    if (!node || typeof node !== 'object') return null;
    if (predicate(node)) return node;
    for (const child of (node.children || []).flat(Infinity)) { const found = find(child, predicate); if (found) return found; }
    return null;
}
function text(node) {
    return !node ? '' : node.text !== undefined ? node.text : (node.children || []).flat(Infinity).map(text).join('');
}
function emptyText(f) {
    const table = find(f.render(), node => node.tag === 'el-table');
    assert.ok(table);
    const slot = table.children.find(node => node && node.data && node.data.slot === 'empty');
    assert.ok(slot); return text(slot);
}
const tests = [], test = (name, run) => tests.push({name, run});

test('ranking accepts the backend default, retains rows and renders every available currency', async () => {
    const f = fixture('ranking'), row = {id: 17, username: 'Synthetic customer', income_sum: 125, expense_sum: 25, last: 100, prefix: '¥', suffix: '元'};
    f.responses.forward_client = ranking('CNY', [row]);
    const pending = f.page.getForwardt();
    assert.equal(f.page.tableLoading, true); await pending;
    assert.equal(f.page.tableLoading, false); assert.equal(f.page.tableError, '');
    assert.deepEqual(plain(f.requests[0]), {url: 'forward_client'});
    assert.equal(f.page.currencyCode, 'CNY'); assert.strictEqual(f.page.tableData[0], row);
    assert.deepEqual(plain(f.page.currencies), currencies);
    const select = find(f.render(), node => node.tag === 'el-select');
    assert.equal(select.data.attrs.value, 'CNY');
    assert.deepEqual(plain(select.children.map(node => node.data.attrs.value)), ['CNY', 'USD']);
    assert.strictEqual(find(f.render(), node => node.tag === 'el-table').data.attrs.data, f.page.tableData);
});

test('the rendered currency selector sends the selected currency and clears preceding rows', async () => {
    const f = fixture('ranking'); await f.page.getForwardt();
    f.page.tableData = [{id: 11, last: 999, prefix: '¥'}];
    const usd = {id: 12, last: 10, prefix: '$'};
    f.responses.forward_client = ranking('USD', [usd]);
    const select = find(f.render(), node => node.tag === 'el-select');
    const pending = select.data.on.change('USD');
    assert.deepEqual(plain(f.page.tableData), []);
    assert.equal(find(f.render(), node => node.tag === 'el-select').data.attrs.disabled, true);
    await pending;
    assert.deepEqual(plain(f.requests[1]), {url: 'forward_client', params: {currency: 'USD'}});
    assert.equal(f.page.currencyCode, 'USD'); assert.strictEqual(f.page.tableData[0], usd);
    assert.equal(find(f.render(), node => node.tag === 'el-select').data.attrs.disabled, false);
});

test('ranking retains empty results, alternative currencies and a response with no currencies', async () => {
    const f = fixture('ranking'); await f.page.getForwardt();
    assert.equal(emptyText(f), 'no_data'); assert.deepEqual(plain(f.page.currencies), currencies);
    f.responses.forward_client = {status: 200, data: [], currencies: [], currency_code: ''};
    await f.page.getForwardt(); assert.equal(f.page.currencyCode, '');
    assert.equal(find(f.render(), node => node.tag === 'el-select'), null);
    assert.equal(emptyText(f), 'no_data'); assert.equal(f.page.tableLoading, false);
});

const failures = [
    ['business error', {status: 400, msg: 'Synthetic business failure'}],
    ['missing JSON', undefined],
    ['malformed success', {status: 200, data: null}],
    ['network rejection', 'reject'],
    ['synchronous API failure', 'throw'],
];
for (const kind of ['ranking', 'annual']) {
    for (const [name, response] of failures) {
        test(`${kind} table: ${name} is visible, ends loading and permits retry`, async () => {
            const f = fixture(kind), method = kind === 'ranking' ? 'getForwardt' : 'getYearData';
            const endpoint = kind === 'ranking' ? 'forward_client' : 'year_reports';
            f.page.tableData = [{id: 99}];
            f.responses[endpoint] = response;
            if (response === 'reject' || response === 'throw') f.send = () => {
                const error = new Error('Synthetic request failure');
                if (response === 'throw') throw error;
                return Promise.reject(error);
            };
            await f.page[method]();
            assert.equal(f.page.tableLoading, false); assert.ok(f.page.tableError);
            assert.deepEqual(plain(f.page.tableData), []); assert.equal(f.errors.length, 1);
            assert.equal(emptyText(f), f.page.tableError);
            if (kind === 'annual') assert.equal(f.page.total, 0);
            if (response && response.msg) assert.equal(f.page.tableError, response.msg);
            f.responses[endpoint] = kind === 'ranking' ? ranking() : annualTable([]); f.send = f.defaultSend;
            const pending = f.page[method]();
            assert.equal(f.page.tableError, ''); assert.equal(f.page.tableLoading, true);
            await pending; assert.equal(f.page.tableLoading, false); assert.equal(emptyText(f), 'no_data');
        });
    }
}

test('ranking preserves currency choices after a failed currency request', async () => {
    const f = fixture('ranking'); await f.page.getForwardt();
    f.responses.forward_client = {status: 400, msg: 'Synthetic unknown currency', data: []};
    await f.page.changeCurrency('USD');
    assert.deepEqual(plain(f.page.currencies), currencies); assert.equal(f.page.currencyCode, 'USD');
    assert.equal(f.page.tableError, 'Synthetic unknown currency');
    f.responses.forward_client = ranking('CNY'); await f.page.changeCurrency('CNY');
    assert.equal(f.page.tableError, ''); assert.equal(f.page.currencyCode, 'CNY');
});

test('annual success retains table, totals, month labels and unchanged bar data', async () => {
    const f = fixture('annual'), rows = [{date: '2025年1月', income: 125, expenses: 25, last: 100}];
    const values = [100, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0];
    f.responses.year_reports = annualTable(rows); f.responses.year_reports_chart = annualChart(values);
    await f.page.getYearData(); await f.page.getYearDataChart();
    assert.equal(f.page.tableLoading, false); assert.equal(f.page.loading, false);
    assert.equal(f.page.tableError, ''); assert.equal(f.page.chartError, '');
    assert.strictEqual(f.page.tableData, rows); assert.equal(f.page.total, 1);
    assert.deepEqual(plain(f.requests), [{url: 'year_reports', params: {limit: 50}}, {url: 'year_reports_chart'}]);
    const chart = f.charts[0].options[0];
    assert.equal(chart.replace, true); assert.equal(chart.option.series[0].type, 'bar');
    assert.strictEqual(chart.option.series[0].data, values); assert.equal(chart.option.series[0].name, '2025年');
    assert.deepEqual(plain(chart.option.legend.data), ['2025年']);
    assert.deepEqual(plain(chart.option.xAxis.data), plain(f.page.monthList));
    assert.ok(text(f.render()).includes('125'));
});

test('annual empty table and chart terminate both loading states', async () => {
    const f = fixture('annual'); await f.page.getYearData(); await f.page.getYearDataChart();
    assert.equal(f.page.loading, false); assert.equal(f.page.tableLoading, false);
    assert.equal(emptyText(f), 'no_data'); assert.deepEqual(plain(f.charts[0].options[0].option.series), []);
});

for (const [name, response] of [...failures, ['chart initialization failure', 'missing-element']]) {
    test(`annual chart: ${name} is visible, ends loading and permits retry`, async () => {
        const f = fixture('annual');
        f.responses.year_reports_chart = response === 'missing-element' ? annualChart([100]) : response;
        if (response === 'missing-element') f.chartNode = null;
        if (response === 'reject' || response === 'throw') f.send = () => {
            const error = new Error('Synthetic chart request failure');
            if (response === 'throw') throw error;
            return Promise.reject(error);
        };
        await f.page.getYearDataChart();
        assert.equal(f.page.loading, false); assert.ok(f.page.chartError); assert.equal(f.errors.length, 1);
        const alert = find(f.render(), node => node.data && node.data.attrs && node.data.attrs.role === 'alert');
        assert.ok(alert); assert.equal(text(alert), f.page.chartError);
        f.chartNode = {id: 'yearsChart'}; f.responses.year_reports_chart = annualChart([100]); f.send = f.defaultSend;
        const pending = f.page.getYearDataChart(); assert.equal(f.page.chartError, ''); assert.equal(f.page.loading, true);
        await pending; assert.equal(f.page.loading, false); assert.equal(f.page.chartError, '');
    });
}

test('annual resize is safe before initialization and still resizes a ready chart', async () => {
    const f = fixture('annual'); assert.doesNotThrow(f.page.resize);
    await f.page.getYearDataChart(); f.page.resize(); assert.equal(f.charts[0].resized, 1);
});

test('published chunk hashes, CSS and the complete runtime cache key agree', () => {
    const candidate = process.env.ZJMF_ADMIN_FRONTEND_DIR && JSON.parse(
        fs.readFileSync(path.join(admin, 'admin-build.json'), 'utf8')
    );
    for (const [position, name] of chunkNames.entries()) {
        assert.equal(hashes[name].length, 2);
        const css = `css/${name}.${position ? 'de69c496' : '31d6cfe0'}.css`;
        const expectedCss = candidate?.rebuilt[css] ?? css;
        assert.equal(`css/${name}.${hashes[name][1]}.css`, expectedCss);
        if (position) assert.ok(fs.existsSync(path.join(admin, expectedCss)));
        if (!candidate) assert.ok(fs.existsSync(path.join(js, originals[position])));
        const source = fs.readFileSync(path.join(js, `${name}.${hashes[name][0]}.js`));
        assert.equal(crypto.createHash('sha256').update(source).digest('hex').slice(0, 8), hashes[name][0]);
    }
    const runtimeHash = crypto.createHash('sha256').update(runtime).digest('hex').slice(0, 8);
    assert.ok(index.includes(`js/${runtimeFile}?v=${runtimeHash}`));
});

(async () => {
    let failed = 0;
    for (const {name, run} of tests) {
        try { await run(); console.log('PASS ' + name); }
        catch (error) { failed++; console.error('FAIL ' + name + '\n' + error.message); }
    }
    console.log(`${tests.length - failed}/${tests.length} actual statistics component checks passed`);
    if (failed) process.exitCode = 1;
})().catch(error => { console.error(error.stack); process.exitCode = 1; });
