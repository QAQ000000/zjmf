const assert = require('node:assert/strict');
const {readFileSync} = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');
const {test} = require('node:test');
const asyncToGenerator = require('@babel/runtime/helpers/asyncToGenerator');
const regeneratorRuntime = require('regenerator-runtime');

const vue = readFileSync(path.join(__dirname, '../src/views/AddOrder.vue'), 'utf8');
const factory = vue.match(/<script>([\s\S]*?)<\/script>/)[1].replace('export default function', '(function') + ')';
const config = (name, fields = {}) => ({data: {status: 200, product: {name}, option: [], custom_fields: [], ...fields}});
const periods = value => ({data: {data: {product: {cycle: value ? [{label: value, value}] : []}}}});
const failed = msg => ({data: {status: 400, msg}});
const plain = value => JSON.parse(JSON.stringify(value));
const settled = () => new Promise(resolve => setImmediate(resolve));

function deferred() {
    let resolve, reject;
    const promise = new Promise((success, failure) => { resolve = success; reject = failure; });
    return {promise, resolve, reject};
}

function mount(services = {}) {
    const quotes = [];
    const submissions = [];
    const messages = [];
    const visits = [];
    const exports = {};
    const requireModule = id => ({
        '1da1': {a: asyncToGenerator},
        '2877': {a: component => ({exports: component})},
        af9c: {
            o: async ({pid}) => config('Product ' + pid),
            q: async () => periods('monthly'),
            l: async payload => { quotes.push(plain(payload)); return {data: {status: 200, total: '12.00'}}; },
            c: async payload => { submissions.push(plain(payload)); return failed('Fixture submit response'); },
            ...services,
        },
    }[id] ?? {});
    requireModule.r = () => {};
    vm.runInNewContext(factory, {
        __adminRender0() {},
        __adminStaticRenderFns0: [],
        regeneratorRuntime,
        window: {document: {body: {clientWidth: 1440}}, zjmf_cw_lang: {}, cancel() {}},
    })({}, exports, requireModule);
    const component = exports.default;
    const instance = {
        $lang: {request_failed: 'Request failed', select_product_message: 'Select a product'},
        $message: {
            error: text => messages.push(text), warning: text => messages.push(text), success: text => messages.push(text),
        },
        $route: {query: {}},
        $router: {go: step => visits.push(step), push: target => visits.push(target)},
        $refs: {elForm: {validate: callback => callback(true), validateField() {}}},
        $set(target, key, value) { target[key] = value; },
        $valIsNull: value => value == null || value === '',
        $qs: {stringify: input => input},
    };
    Object.assign(instance, component.data.call(instance));
    instance.formData.uid = 27;
    for (const [name, method] of Object.entries(component.methods)) instance[name] = method.bind(instance);
    return {
        instance, quotes, submissions, messages, visits,
        select(pid, index = 0) {
            instance.productArr[index].id = pid;
            return instance.productSelectChange(pid, index);
        },
    };
}

function assertCleared(row, instance) {
    assert.equal(row.name, '');
    assert.ok(!row.cycle);
    for (const field of ['cycleListOptions', 'optionArr', 'customFieldsArr', 'dcimOsOptions', 'dcimOsVersionOptions']) {
        assert.equal(row[field].length, 0, field);
    }
    assert.ok(!row.dcimOsId);
    assert.ok(!row.dcimOsVersionId);
    assert.equal(instance.asyncOrderData, undefined);
}

test('switching or reselecting a product invalidates old configuration, periods, and quotes', async () => {
    const configRequests = [];
    const periodRequests = [];
    const app = mount({
        o: ({pid}) => {
            const task = deferred();
            configRequests.push({pid, task});
            return task.promise;
        },
        q: ({pid}) => {
            const task = deferred();
            periodRequests.push({pid, task});
            return task.promise;
        },
    });
    const {instance, quotes} = app;
    const row = instance.productArr[0];
    Object.assign(row, {
        name: 'Old product', cycle: 'monthly', cycleListOptions: [{value: 'monthly'}],
        optionArr: [{id: 1}], customFieldsArr: [{id: 2}], dcimOsOptions: [{id: 3}],
        dcimOsId: 3, dcimOsVersionOptions: [{id: 4}], dcimOsVersionId: 4,
    });
    instance.asyncOrderData = {total: '8.00'};
    const first = app.select(41);
    assertCleared(row, instance);
    configRequests[0].task.resolve(config('First product'));
    await settled();
    assert.equal(periodRequests[0].pid, 41);

    const second = app.select(42);
    const latest = app.select(42);
    assertCleared(row, instance);
    configRequests[2].task.resolve(config('Latest product', {custom_fields: [{id: 31, fieldvalue: 'ok'}]}));
    await settled();
    periodRequests[1].task.resolve(periods('fourly'));
    await latest;
    await settled();

    configRequests[1].task.resolve(config('Earlier selection'));
    periodRequests[0].task.resolve(periods('monthly'));
    await Promise.all([first, second]);
    assert.equal(row.name, 'Latest product');
    assert.equal(row.cycle, 'fourly');
    assert.equal(row.customFieldsArr[0].id, 31);
    assert.equal(periodRequests.length, 2);
    assert.deepEqual(quotes.map(quote => [quote.pid, quote.billingcycle]), [[[42], ['fourly']]]);
});

test('transport errors, business errors, and empty periods keep the page and prevent stale submission', async () => {
    const app = mount({
        o: async ({pid}) => {
            if (pid === 42) throw new Error('HTTP 500');
            return pid === 43 ? failed('Configuration unavailable') : config('Product ' + pid);
        },
        q: async ({pid}) => pid === 44 ? failed('Period unavailable') : periods(pid === 45 ? null : 'monthly'),
    });
    for (const pid of [42, 43, 44, 45]) {
        await app.select(41);
        await settled();
        assert.equal(app.instance.productArr[0].cycle, 'monthly');
        const before = app.quotes.length;
        await app.select(pid);
        const row = app.instance.productArr[0];
        if (pid === 45) {
            assert.equal(row.name, 'Product 45');
            assert.equal(row.cycleListOptions.length, 0);
            assert.ok(!row.cycle);
            assert.equal(app.instance.asyncOrderData, undefined);
        } else {
            assertCleared(row, app.instance);
        }
        await app.instance.orderGetTotal();
        await app.instance.submitOrder();
        assert.equal(app.quotes.length, before);
        assert.equal(app.submissions.length, 0);
    }
    assert.equal(app.visits.length, 0);
    assert.ok(app.messages.includes('Configuration unavailable'));
    assert.ok(app.messages.includes('Period unavailable'));
    await app.select(41);
    assert.equal(app.instance.productArr[0].cycle, 'monthly');
});

test('missed option defaults and empty cascades serialize safely without dropping quantity zero', async () => {
    const app = mount({
        o: async () => config('Empty choices', {
            option: [
                {id: 10, option_type: 1, sub: null},
                {id: 11, option_type: 2, child: {}},
                {id: 12, option_type: 20, sub_son: [{id: 70}]},
                {id: 13, option_type: 5, child: {}},
                {id: 14, option_type: 12, child: []},
                {id: 15, option_type: 4, qty_minimum: 0, qty_maximum: 10},
            ],
        }),
    });
    await app.select(41);
    const row = app.instance.productArr[0];
    assert.equal(row.cycle, 'monthly');
    row.optionArr.find(option => option.id === 13).option_value = undefined;
    row.optionArr.find(option => option.id === 14).option_value = null;
    await app.instance.orderGetTotal();
    await app.instance.submitOrder();
    await settled();
    const selections = app.submissions[0].ops[0].configoptions;
    for (const id of [10, 11, 13, 14]) assert.ok(!Object.hasOwn(selections, id), String(id));
    assert.equal(selections[15], 0);
    assert.equal(app.instance.submitLoading, false);
    assert.equal(app.quotes.at(-1).billingcycle[0], 'monthly');
});

test('a quote response cannot restore the price after a failed product switch', async () => {
    const quote = deferred();
    const app = mount({
        o: async ({pid}) => pid === 42 ? failed('Configuration unavailable') : config('Product ' + pid),
        l: () => quote.promise,
    });
    const first = app.select(41);
    await settled();
    await app.select(42);
    quote.resolve({data: {status: 200, total: '99.00'}});
    await first;
    await settled();
    assertCleared(app.instance.productArr[0], app.instance);
});
