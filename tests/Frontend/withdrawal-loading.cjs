/* Execute the real compiled component. No browser, HTTP or business database. */
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');

const root = path.resolve(__dirname, '../..');
const js = path.join(root, 'public/admin/js');
const runtime = fs.readFileSync(path.join(js, 'app~5a11b65b.94a330a1.js'), 'utf8');
const hash = runtime.match(/"WithdrawalAudit~f71cff67":"([a-f0-9]{8})"/)[1];
const chunk = process.env.WITHDRAWAL_TEST_CHUNK || `WithdrawalAudit~f71cff67.${hash}.js`;
const modules = Object.create(null), cache = Object.create(null);
const location = {href: 'http://localhost/admin/#/customer-withdrawal?searchObj&page=1&limit=100&order=id&sort=desc'};
const browser = {
    document: {body: {clientWidth: 1280}}, zjmf_cw_lang: {},
    webpackJsonp: {push(chunk) { Object.assign(modules, chunk[1]); }},
};
const sandbox = vm.createContext({
    window: browser, location, Promise, console,
    localStorage: {getItem: () => '50'},
});
for (const file of ['vendors~app~b9cf3951.daac1ffc.js', 'vendors~app~253ae210.731e5409.js', chunk]) {
    vm.runInContext(fs.readFileSync(path.join(js, file), 'utf8'), sandbox, {filename: file});
}
const nativePolyfills = new Set(['b0c0', 'a9e3', 'ac1f', '1276', 'd3b7', 'e6cf', 'f59b']);
let current;
function requireModule(id) {
    if (id === 'a27e') return {a(request) {
        current.requests.push(request);
        return current.send(request);
    }};
    if (id === '2877') return {a: (options, render) => ({exports: Object.assign(options, {render})})};
    if (nativePolyfills.has(id)) return {};
    if (cache[id]) return cache[id].exports;
    if (!modules[id]) throw new Error('Missing actual withdrawal dependency: ' + id);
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
const component = requireModule('4d11').default;
const tabs = {
    promotion: {method: 'getPromotionList', loading: 'tableLoading', error: 'promotionError',
        rows: 'promotionTableData', total: 'promotionTotal', search: 'promotionSearch', url: 'aff/affiwithdraw_record'},
    profit: {method: 'getProfitList', loading: 'tableLoading02', error: 'profitError',
        rows: 'profitTableData', total: 'profitTotal', search: 'profitSearch', url: 'withdraw/withdraw'},
};
const plain = value => JSON.parse(JSON.stringify(value));

function fixture(tab) {
    const errors = [], requests = [], urlUpdates = [];
    const page = {
        $lang: new Proxy({}, {get: (_, key) => String(key)}), $route: {query: {}},
        $message: {error(message) { errors.push(message); }},
        $urlUpdate(...args) { urlUpdates.push(args); },
        $arrangeUrl: () => JSON.stringify({page: 1, limit: 100, order: 'id', sort: 'desc'}),
    };
    Object.assign(page, component.data.call(page));
    for (const [name, method] of Object.entries(component.methods)) page[name] = method.bind(page);
    page._self = page;
    page.$createElement = page._c = (tag, data, children) => {
        if (Array.isArray(data)) [children, data] = [data, {}];
        return {tag, data: data || {}, children: children || []};
    };
    page._v = text => ({text}); page._s = String; page._e = () => null;
    page._l = (values, render) => Array.isArray(values)
        ? values.map(render) : Object.keys(values || {}).map((key, index) => render(values[key], key, index));
    page._u = slots => Object.fromEntries(slots.map(slot => [slot.key, slot.fn]));
    page._f = name => component.filters[name].bind(page);
    page._b = page._g = data => data;
    const f = current = {tab, ...tabs[tab], page, errors, requests, urlUpdates,
        response: successful(tab), send() { return Promise.resolve({data: this.response}); }};
    return f;
}
function successful(tab, rows = []) {
    return tab === 'promotion' ? {status: 200, data: rows, total: rows.length}
        : {status: 200, data: {logs: rows, count: rows.length,
            withdraw_status: {Pending: '待审核'}, withdraw_method: [{name: 'bank', name_zh: '银行卡收款'}]}};
}
function emptySlotText(f) {
    const render = component.render.call(f.page);
    function findTable(node) {
        if (!node || typeof node !== 'object') return null;
        if (node.tag === 'el-table' && node.data.attrs.data === f.page[f.rows]) return node;
        for (const child of (node.children || []).flat(Infinity)) { const table = findTable(child); if (table) return table; }
        return null;
    }
    function text(node) {
        if (!node) return '';
        if (node.text !== undefined) return node.text;
        return (node.children || []).flat(Infinity).map(text).join('');
    }
    const table = findTable(render);
    assert.ok(table, 'the real render contains the requested table');
    const slot = table.children.find(child => child && child.data && child.data.slot === 'empty');
    assert.ok(slot, 'the actual empty slot is available');
    return text(slot);
}

const tests = [], test = (name, run) => tests.push({name, run});
for (const tab of Object.keys(tabs)) {
    test(`${tab}: success retains rows, totals, API method and filters`, async () => {
        const f = fixture(tab), row = {id: 7, num: '23.50', status: 'Pending'};
        f.response = successful(tab, [row]);
        Object.assign(f.page[f.search], {page: 3, limit: 100, status: 'Pending', order: 'id', sort: 'desc'});
        const pending = f.page[f.method]();
        assert.equal(f.page[f.loading], true);
        await pending;
        assert.equal(f.page[f.loading], false);
        assert.equal(f.page[f.error], '');
        assert.deepEqual(plain(f.page[f.rows]), [row]);
        assert.equal(f.page[f.total], 1);
        assert.equal(f.requests[0].url, f.url);
        assert.equal(f.requests[0].method || 'get', tab === 'promotion' ? 'post' : 'get');
        assert.deepEqual(plain(f.requests[0].data || f.requests[0].params), plain(f.page[f.search]));
        if (tab === 'profit') assert.deepEqual(plain(f.page.typeOptions), f.response.data.withdraw_method);
    });

    test(`${tab}: a successful empty result ends loading and shows no data`, async () => {
        const f = fixture(tab);
        await f.page[f.method]();
        assert.equal(f.page[f.loading], false);
        assert.equal(f.page[f.error], '');
        assert.equal(emptySlotText(f), 'no_data');
    });

    for (const [name, payload] of [
        ['unavailable business response', {status: 501, msg: '当前版本暂不支持收益提现'}],
        ['business failure without a message', {status: 400}],
        ['missing JSON response', undefined],
        ['malformed successful response', {status: 200, data: null}],
    ]) {
        test(`${tab}: ${name} ends loading and renders a persistent error`, async () => {
            const f = fixture(tab);
            f.page[f.rows] = [{id: 99}]; f.page[f.total] = 1;
            f.response = payload;
            await f.page[f.method]();
            assert.equal(f.page[f.loading], false);
            assert.ok(f.page[f.error]);
            assert.deepEqual(plain(f.page[f.rows]), []);
            assert.equal(f.page[f.total], 0);
            assert.equal(f.errors.length, 1);
            assert.equal(emptySlotText(f), f.page[f.error]);
            if (payload && payload.msg) assert.equal(f.page[f.error], payload.msg);
        });
    }

    for (const synchronous of [false, true]) {
        test(`${tab}: ${synchronous ? 'synchronous API throw' : 'network rejection'} ends loading and permits a retry`, async () => {
            const f = fixture(tab);
            f.send = () => {
                const error = new Error('Synthetic request failure');
                if (synchronous) throw error;
                return Promise.reject(error);
            };
            await f.page[f.method]();
            assert.equal(f.page[f.loading], false);
            assert.equal(f.page[f.error], 'Synthetic request failure');
            assert.equal(emptySlotText(f), 'Synthetic request failure');
            f.send = () => Promise.resolve({data: successful(tab)});
            const pending = f.page[f.method]();
            assert.equal(f.page[f.error], '', 'retry clears the previous error immediately');
            assert.equal(f.page[f.loading], true);
            await pending;
            assert.equal(f.page[f.loading], false);
            assert.equal(f.page[f.error], '');
            assert.equal(emptySlotText(f), 'no_data');
        });
    }

    test(`${tab}: changing page size resets page and sends limit`, async () => {
        const f = fixture(tab);
        f.page[f.search].page = 8;
        await f.page[tab === 'promotion' ? 'promotionSizeChange' : 'profitSizeChange'](100);
        assert.equal(f.page[f.search].page, 1);
        assert.equal(f.page[f.search].limit, 100);
        assert.equal(f.page[f.search].size, undefined);
        assert.equal(f.requests.length, 1);
        assert.equal((f.requests[0].data || f.requests[0].params).page, 1);
        assert.equal((f.requests[0].data || f.requests[0].params).limit, 100);
    });
}

test('created restores the supplied URL query and loads promotion without a payout request', async () => {
    const f = fixture('promotion');
    let pending;
    const load = f.page.getPromotionList;
    f.page.getPromotionList = () => (pending = load());
    component.created.call(f.page);
    await pending;
    assert.deepEqual(plain(f.page.promotionSearch), {page: 1, limit: 100, order: 'id', sort: 'desc'});
    assert.equal(f.requests.length, 1);
    assert.equal(f.requests[0].url, 'aff/affiwithdraw_record');
    assert.equal(f.page.tableLoading, false);
    assert.equal(f.urlUpdates.length, 1);
});

(async () => {
    let failed = 0;
    for (const {name, run} of tests) {
        try { await run(); console.log('PASS ' + name); }
        catch (error) { failed++; console.error('FAIL ' + name + '\n' + error.message); }
    }
    console.log(`${tests.length - failed}/${tests.length} actual compiled withdrawal checks passed`);
    if (failed) process.exitCode = 1;
})().catch(error => { console.error(error.stack); process.exitCode = 1; });
