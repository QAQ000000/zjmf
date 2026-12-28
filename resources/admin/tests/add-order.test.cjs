'use strict';

const assert = require('node:assert/strict');
const {readSource} = require('../tools/source-files.cjs');
const path = require('node:path');
const vm = require('node:vm');
const {test} = require('node:test');

const vue = readSource(path.join(__dirname, '../src/views/AddOrder.vue'));
const factory = vue.match(/<script>([\s\S]*?)<\/script>/)[1].replace('export default function', '(function') + ')';
const config = (name, fields = {}) => ({data: {status: 200, product: {name}, option: [], custom_fields: [], ...fields}});
const periods = (...values) => ({data: {data: {product: {cycle: values.map(value => ({label: value, value}))}}}});
const priced = (total, count = 1) => ({data: {
    status: 200, total, subtotal: total, discount: '0.00', currency: {prefix: '¥', suffix: ''},
    products: Array.from({length: count}, () => ({child: []})),
}});
const failed = msg => ({data: {status: 400, msg}});
const plain = value => JSON.parse(JSON.stringify(value));
const settled = () => new Promise(resolve => setImmediate(resolve));

function deferred() {
    let resolve, reject;
    const promise = new Promise((success, failure) => { resolve = success; reject = failure; });
    return {promise, resolve, reject};
}

function mount(services = {}, context = {}) {
    const quotes = [];
    const submissions = [];
    const messages = [];
    const visits = [];
    const exports = {};
    const requireModule = id => ({
        '6a8e': context.orderLists,
        f235: context.promoTools,
        '2877': {a: component => ({exports: component})},
        '6e81': {a: context.linkage},
        af9c: {
            o: async ({pid}) => config('Product ' + pid),
            q: async () => periods('monthly'),
            c: async payload => { submissions.push(plain(payload)); return failed('Fixture submit response'); },
            ...services,
            l: payload => {
                const params = JSON.parse(payload);
                quotes.push(params);
                return services.l ? services.l(params) : priced('12.00', params.pid.length);
            },
        },
    }[id] ?? {});
    requireModule.r = () => {};
    vm.runInNewContext(factory, {
        __adminRender0() {},
        __adminStaticRenderFns0: [],
        window: {document: {body: {clientWidth: 1440}}, zjmf_cw_lang: {}, cancel() {}},
    })({}, exports, requireModule);
    const component = exports.default;
    const instance = {
        $lang: {request_failed: 'Request failed', select_product_message: 'Select a product'},
        $message: {
            error: text => messages.push(text), warning: text => messages.push(text), success: text => messages.push(text),
        },
        $route: {query: context.query || {}},
        $store: {state: {addOrderInfo: context.savedClient || {}}, commit() {}},
        $router: {go: step => visits.push(step), push: target => visits.push(target)},
        $refs: {elForm: {validate: callback => callback(true), validateField() {}}},
        $set(target, key, value) { target[key] = value; },
        $valIsNull: value => value == null || value === '',
        $qs: {stringify: JSON.stringify},
    };
    Object.assign(instance, component.data.call(instance));
    instance.formData.uid = 27;
    for (const [name, method] of Object.entries(component.methods)) instance[name] = method.bind(instance);
    for (const [name, get] of Object.entries(component.computed)) Object.defineProperty(instance, name, {get});
    return {
        instance, quotes, submissions, messages, visits,
        initialize() {
            instance.getGetways = instance.getPromoList = instance.getProductList = () => {};
            return component.created.call(instance);
        },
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
    instance.quoteResult = {payload: instance.quotePayload, data: {total: '8.00'}};
    const first = app.select(41);
    assertCleared(row, instance);
    assert.equal(configRequests.length, 0);
    periodRequests[0].task.resolve(periods('monthly'));
    await settled();
    assert.equal(configRequests[0].pid, 41);

    const second = app.select(42);
    const latest = app.select(42);
    assertCleared(row, instance);
    periodRequests[2].task.resolve(periods('fourly'));
    await settled();
    configRequests[1].task.resolve(config('Latest product', {custom_fields: [{id: 31, fieldvalue: 'ok'}]}));
    await latest;
    await settled();

    configRequests[0].task.resolve(config('First product'));
    periodRequests[1].task.resolve(periods('monthly'));
    await Promise.all([first, second]);
    assert.equal(row.name, 'Latest product');
    assert.equal(row.cycle, 'fourly');
    assert.equal(row.customFieldsArr[0].id, 31);
    assert.equal(periodRequests.length, 3);
    assert.equal(configRequests.length, 2);
    assert.deepEqual(quotes.map(quote => [quote.pid, quote.billingcycle]), [[[42], ['fourly']]]);
});

test('transport errors, business errors, and empty periods keep the page and prevent stale submission', async () => {
    const app = mount({
        o: async ({pid}) => {
            if (pid === 42) throw new Error('HTTP 500');
            return pid === 43 ? failed('Configuration unavailable') : config('Product ' + pid);
        },
        q: async ({pid}) => pid === 44 ? failed('Period unavailable') : pid === 45 ? periods() : periods('monthly'),
    });
    for (const pid of [42, 43, 44, 45]) {
        await app.select(41);
        await settled();
        assert.equal(app.instance.productArr[0].cycle, 'monthly');
        const before = app.quotes.length;
        await app.select(pid);
        const row = app.instance.productArr[0];
        assertCleared(row, app.instance);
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
    quote.resolve(priced('99.00'));
    await first;
    await settled();
    assertCleared(app.instance.productArr[0], app.instance);
});

test('switching and clearing promotions invalidates the quote until the latest request succeeds', async () => {
    const first = deferred();
    const second = deferred();
    const app = mount({l: ({code}) => code === 'FIRST' ? first.promise : code === 'SECOND' ? second.promise : priced('100.00')});
    const {instance, submissions, quotes} = app;
    await app.select(41);
    assert.equal(instance.asyncOrderData.total, '100.00');
    const change = code => {
        instance.formData.promo_code = code;
        return instance.orderGetTotal();
    };
    const slow = change('FIRST');
    const latest = change('SECOND');
    assert.equal(instance.asyncOrderData, undefined);
    assert.equal(instance.quoteLoading, true);
    await instance.submitOrder();
    assert.equal(submissions.length, 0);
    second.resolve(priced('80.00'));
    await latest;
    first.resolve(priced('90.00'));
    await slow;
    assert.equal(instance.asyncOrderData.total, '80.00');
    await instance.submitOrder();
    assert.equal(submissions[0].promo_code, 'SECOND');
    assert.equal(submissions[0].admingenerateinvoice, 1);
    assert.equal(submissions[0].status, 'Pending');
    assert.doesNotMatch(vue, /adminorderconf|adminsendinvoice/);
    for (const field of ['adminorderconf', 'adminsendinvoice']) assert.ok(!Object.hasOwn(submissions[0], field));
    await change('');
    assert.equal(instance.asyncOrderData.total, '100.00');
    instance.formData.admingenerateinvoice = 0;
    await instance.submitOrder();
    assert.equal(submissions[1].admingenerateinvoice, 0);
    assert.equal(submissions[1].promo_code, '');
    assert.deepEqual(quotes.map(quote => quote.code), [undefined, 'FIRST', 'SECOND', '']);
});

test('a late quote for the same code cannot restore a price after the latest quote failed', async () => {
    const stale = deferred();
    const latest = deferred();
    const responses = [stale.promise, latest.promise];
    const app = mount({l: ({code}) => code ? responses.shift() : priced('100.00')});
    const {instance, submissions} = app;
    await app.select(41);
    instance.formData.promo_code = 'SAVE';
    const slow = instance.orderGetTotal();
    instance.formData.promo_code = '';
    await instance.orderGetTotal();
    instance.formData.promo_code = 'SAVE';
    const retry = instance.orderGetTotal();
    latest.resolve(failed('Unavailable'));
    await retry;
    stale.resolve(priced('80.00'));
    await slow;
    assert.equal(instance.asyncOrderData, undefined);
    await instance.submitOrder();
    assert.equal(submissions.length, 0);
});

test('failed, cancelled and incomplete quotes block submission until a valid retry, including zero totals', async () => {
    let result = priced('100.00');
    const app = mount({l: () => result});
    const {instance, submissions} = app;
    await app.select(41);
    for (const failure of [
        () => failed('Invalid promotion'), () => Promise.reject(new Error('offline')),
        () => Promise.reject({__CANCEL__: true}), () => priced(''), () => priced('NaN'), () => priced('0.00', 0),
        () => ({data: {status: 200, total: '0.00'}}),
    ]) {
        result = failure();
        await instance.orderGetTotal();
        assert.equal(instance.quoteLoading, false);
        assert.equal(instance.asyncOrderData, undefined);
        await instance.submitOrder();
        assert.equal(submissions.length, 0);
    }
    result = priced('0.00');
    await instance.orderGetTotal();
    await instance.submitOrder();
    assert.equal(submissions.length, 1);
});

test('a changed form or a replacement quote during validation cannot submit unseen prices', async () => {
    const app = mount();
    const {instance, submissions} = app;
    await app.select(41);
    instance.formData.promo_code = 'NEW';
    await instance.submitOrder();
    assert.equal(submissions.length, 0);
    await instance.orderGetTotal();
    let finish;
    instance.$refs.elForm.validate = callback => { finish = callback; };
    const submit = instance.submitOrder();
    instance.productArr[0].qty = 2;
    assert.equal(instance.asyncOrderData, undefined);
    await instance.orderGetTotal();
    finish(true);
    await submit;
    assert.equal(instance.submitLoading, false);
    assert.equal(submissions.length, 0);
});

test('only products with an effective initial override warn about an unapplied promotion', async () => {
    const app = mount();
    const {instance} = app;
    await app.select(41);
    instance.addOtherProduct();
    await app.select(42, 1);
    const [first, second] = instance.productArr;
    first.interior_price = 0;
    second.interior_price_renew = 1;
    assert.equal(instance.promotionOverridden(first), false);
    instance.formData.promo_code = 'SAVE';
    assert.equal(instance.promotionOverridden(first), true);
    assert.equal(instance.promotionOverridden(second), false);
    first.interior_price = 45;
    assert.equal(instance.promotionOverridden(first), true);
    first.cycle = 'free';
    assert.equal(instance.promotionOverridden(first), false);
    for (const price of [-1, '', undefined, null]) {
        second.interior_price = price;
        assert.equal(instance.promotionOverridden(second), false);
    }
});

test('changing clients refreshes each row and preserves only choices in the new configuration', async () => {
    const reads = [];
    const app = mount({
        q: async args => {
            reads.push(['periods', plain(args)]);
            return args.uid === 31 && args.pid === 42 ? periods('yearly') : periods('day', 'monthly');
        },
        o: async args => {
            reads.push(['config', plain(args)]);
            return config('Product ' + args.pid, {
                option: [{id: 1, option_type: 1, child: args.uid === 31 ? [{id: 9}] : [{id: 8}, {id: 9}]}],
                custom_fields: [{id: 3, fieldtype: 'text'}],
            });
        },
    });
    await app.select(41);
    app.instance.addOtherProduct();
    await app.select(42, 1);
    const [first, second] = app.instance.productArr;
    first.cycle = 'monthly';
    await app.instance.productCycleChange(first);
    second.optionArr[0].option_value = '';
    second.customFieldsArr[0].fieldvalue = 'asset-42';
    const offset = reads.length;
    const refresh = app.instance.handleSelect({id: 31, username: 'New client'});
    assert.equal(app.instance.asyncOrderData, undefined);
    assert.equal(first.optionArr.length, 0);
    await app.instance.submitOrder();
    assert.equal(app.submissions.length, 0);
    await refresh;

    assert.deepEqual(reads.slice(offset), [
        ['periods', {uid: 31, pid: 41, flag: 1}],
        ['periods', {uid: 31, pid: 42, flag: 1}],
        ['config', {pid: 41, uid: 31, billingcycle: 'monthly'}],
        ['config', {pid: 42, uid: 31, billingcycle: 'yearly'}],
    ]);
    assert.equal(first.cycle, 'monthly');
    assert.equal(first.optionArr[0].option_value, 9);
    assert.equal(second.cycle, 'yearly');
    assert.equal(second.optionArr[0].option_value, '');
    assert.equal(second.customFieldsArr[0].fieldvalue, 'asset-42');
    assert.equal(app.quotes.at(-1).uid, 31);
    assert.deepEqual(app.quotes.at(-1).billingcycle, ['monthly', 'yearly']);
    const quotesBeforeClear = app.quotes.length;
    await app.instance.clearUid();
    assert.equal(app.instance.formData.uid, '');
    assert.equal(app.quotes.length, quotesBeforeClear);
    assert.equal(app.instance.asyncOrderData, undefined);
    assert.deepEqual(reads.at(-1), ['config', {pid: 42, billingcycle: 'day'}]);
});

test('prefilled route and store clients reach the initial page and active row requests', async () => {
    for (const [context, uid, username] of [
        [{savedClient: {uid: 33, name: 'Saved'}}, 33, 'Saved'],
        [{savedClient: {uid: 33, name: 'Saved'}, query: {uid: '37', username: 'Route'}}, '37', 'Route'],
    ]) {
        const reads = [];
        const app = mount({q: async args => { reads.push(plain(args)); return periods('monthly'); }}, context);
        app.instance.productArr[0].id = 41;
        app.initialize();
        await settled();
        assert.equal(app.instance.formData.username, username);
        assert.deepEqual(reads, [{uid, pid: 41, flag: 1}, {uid}]);
        assert.equal(app.quotes.at(-1).uid, uid);
    }
});

test('a cycle change supersedes previous configuration and linkage responses', async () => {
    const annual = deferred();
    const linkage = deferred();
    const reads = [];
    const linked = [{id: 7, option_type: 20, checkSubId: 1, sub: [{id: 1}]}];
    const app = mount({
        q: async () => periods('monthly', 'annually', 'fourly'),
        o: args => {
            reads.push(plain(args));
            return args.billingcycle === 'annually' ? annual.promise
                : Promise.resolve(config(args.billingcycle, {option: args.billingcycle === 'fourly'
                    ? [{...linked[0], sub: [{id: 2}]}] : linked}));
        },
    }, {
        linkage: args => { reads.push(plain(args)); return linkage.promise; },
    });
    await app.select(41);
    const row = app.instance.productArr[0];
    const linkedChange = app.instance.getLinkAgeList(row, row.optionArr[0]);
    assert.deepEqual(reads.at(-1), {pid: 41, uid: 27, billingcycle: 'monthly', cid: 7, sub_id: 1});
    row.cycle = 'annually';
    const stale = app.instance.productCycleChange(row);
    assert.equal(app.instance.asyncOrderData, undefined);
    assert.equal(row.configLoaded, false);
    row.cycle = 'fourly';
    await app.instance.productCycleChange(row);
    linkage.resolve({data: {status: 200, data: [{son: [{id: 99, checkSubId: 100}]}]}});
    annual.resolve(config('Old config'));
    await Promise.all([stale, linkedChange]);
    assert.deepEqual(reads.slice(-2), [
        {pid: 41, uid: 27, billingcycle: 'annually'},
        {pid: 41, uid: 27, billingcycle: 'fourly'},
    ]);
    assert.equal(row.name, 'fourly');
    assert.equal(row.optionArr[0].son.length, 0);
    assert.equal(row.optionArr[0].option_value, undefined);
    assert.deepEqual(app.quotes.at(-1).billingcycle, ['fourly']);
});

test('client changes discard older currency reads and quotes', async () => {
    const oldQuote = deferred();
    const oldConfig = deferred();
    const app = mount({
        q: async ({uid}) => periods(uid === 29 ? 'annually' : 'monthly'),
        o: async ({uid}) => uid === 28 ? oldConfig.promise : config(String(uid)),
        l: async ({uid}) => uid === 27 ? oldQuote.promise : priced(String(uid)),
    });
    await app.select(41);
    const stale = app.instance.handleSelect({id: 28, username: 'Middle client'});
    await settled();
    await app.instance.handleSelect({id: 29, username: 'Final client'});
    oldQuote.resolve(priced('27.00'));
    oldConfig.resolve(config('Old config'));
    await stale;
    await settled();
    const row = app.instance.productArr[0];
    assert.equal(row.name, '29');
    assert.equal(row.cycle, 'annually');
    assert.equal(app.instance.asyncOrderData.total, '29');
});


test('customer autocomplete preserves arguments, fallback results, and failures', async () => {
    const clients = [{id: 27, username: 'Client'}];
    const rejection = new Error('Search failed');
    const app = mount({
        f(query) {
            assert.equal(this, undefined);
            if (query === 'rejected') throw rejection;
            if (query === 'unavailable') return failed('Search unavailable');
            return {data: {status: 200, data: query === 'Client' ? clients : []}};
        },
    });
    const {instance, messages} = app;
    instance.$lang.no_relevant_data_could_be_found = 'No results';
    const results = [];
    const callback = result => results.push(result);
    assert.equal(await instance.querySearchAsync('Client', callback), undefined);
    assert.equal(await instance.querySearchAsync('', callback), undefined);
    assert.equal(await instance.querySearchAsync('unavailable', callback), undefined);
    await assert.rejects(instance.querySearchAsync('rejected', callback), error => error === rejection);
    assert.equal(results[0], clients);
    assert.deepEqual(plain(results), [clients, [{username: 'No results', type: 'notFound'}]]);
    assert.deepEqual(messages, ['Search unavailable']);
});

test('order selectors preserve default payment, promotion ordering, and product list failure return', async () => {
    let gateways = [{name: 'balance'}, {name: 'alipay'}];
    let rejected = false;
    const groups = [{id: 1}];
    const {instance, messages} = mount({}, {orderLists: {
        d: () => rejected ? failed('Gateways unavailable') : {data: {status: 200, gateway: gateways}},
        g: () => rejected ? failed('Promotions unavailable') : {data: {status: 200, promo_code: {first: [1], second: [2]}}},
        f: () => rejected ? failed('Products unavailable') : {data: {status: 200, client_groups: groups}},
    }});
    assert.equal(await instance.getGetways(), undefined);
    assert.equal(instance.paymentOptions, gateways);
    assert.equal(instance.formData.payment, 'balance');
    gateways = [];
    await instance.getGetways();
    assert.equal(instance.formData.payment, undefined);
    assert.equal(await instance.getPromoList(), undefined);
    assert.deepEqual(plain(instance.promo_codeOptions), [
        {promo_codeGroupName: 'second', child: [2]},
        {promo_codeGroupName: 'first', child: [1]},
    ]);
    assert.equal(await instance.getProductList(), undefined);
    assert.equal(instance.productGroupOptions, groups);

    rejected = true;
    const options = instance.promo_codeOptions;
    assert.equal(await instance.getGetways(), undefined);
    assert.equal(await instance.getPromoList(), undefined);
    assert.equal(await instance.getProductList(), false);
    assert.equal(instance.paymentOptions, gateways);
    assert.equal(instance.promo_codeOptions, options);
    assert.equal(instance.productGroupOptions, groups);
    assert.deepEqual(messages, ['Gateways unavailable', 'Promotions unavailable']);
});

test('promotion editor preserves validation, request failure, and success side effects', async () => {
    let request = deferred();
    let submit;
    const types = ['percent'];
    const calls = [];
    const {instance, messages} = mount({
        r: () => ({data: {status: 200, type: types}}),
        d(payload) {
            assert.equal(this, undefined);
            assert.equal(payload, instance.promo_codeFormData);
            assert.equal(payload.recurring, true);
            assert.equal(instance.promoLoading, true);
            calls.push('save');
            return request.promise;
        },
    }, {promoTools: {g: () => ({data: {rand: 'F42b'}})}});
    instance.$refs.promo_codeForm = {validate(callback) { submit = callback; return 'validation'; }};
    instance.getOrderCreatePageInfo = (...args) => {
        assert.deepEqual(args, []);
        assert.deepEqual(messages, ['Rejected', 'Saved']);
        assert.equal(instance.promo_codeDialogVisiable, true);
        calls.push('refresh');
        return new Promise(() => {});
    };
    instance.orderGetTotal = (...args) => {
        assert.deepEqual(args, []);
        assert.equal(instance.promo_codeDialogVisiable, false);
        assert.equal(instance.formData.promo_code, 'F42b');
        assert.equal(instance.promoLoading, true);
        calls.push('quote');
        return new Promise(() => {});
    };
    assert.equal(await instance.promoCodePage(), undefined);
    assert.equal(instance.typeOptions, types);
    assert.equal(await instance.getPromo(), undefined);
    assert.equal(instance.promo_codeFormData.code, 'F42b');
    instance.promo_codeDialogVisiable = true;
    instance.promo_codeFormData.recurring = 1;
    assert.equal(instance.sureHandleClick(), undefined);
    assert.equal(await submit(false), false);
    assert.equal(instance.promo_codeFormData.recurring, 1);
    assert.equal(instance.promoLoading, false);
    assert.deepEqual(calls, []);

    const failure = submit(true);
    request.resolve(failed('Rejected'));
    assert.equal(await failure, undefined);
    assert.equal(instance.promoLoading, false);
    assert.equal(instance.promo_codeDialogVisiable, true);
    assert.equal(instance.formData.promo_code, undefined);

    request = deferred();
    const success = submit(true);
    request.resolve({data: {status: 200, msg: 'Saved'}});
    assert.equal(await success, undefined);
    assert.equal(instance.promoLoading, false);
    assert.deepEqual(calls, ['save', 'save', 'refresh', 'quote']);

    request = deferred();
    const rejection = new Error('Promotion request failed');
    const rejected = submit(true);
    request.reject(rejection);
    await assert.rejects(rejected, error => error === rejection);
    assert.equal(instance.promoLoading, true);
    assert.deepEqual(messages, ['Rejected', 'Saved']);
});
