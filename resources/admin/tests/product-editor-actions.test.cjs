'use strict';

const assert = require('node:assert/strict');
const {readFileSync} = require('node:fs');
const path = require('node:path');
const {test} = require('node:test');
const {runInNewContext} = require('node:vm');

const directory = path.join(__dirname, '../src/components/EditProduct~ca2dc83e/product-editor');
const fragments = ['save-product', 'supplier-and-module-settings', 'product-details']
    .map(name => readFileSync(path.join(directory, `${name}.js`), 'utf8'));
const response = (status, fields = {}) => ({data: {status, ...fields}});
const tick = () => new Promise(resolve => setImmediate(resolve));

function fixture(api = {}) {
    const events = [];
    const storage = new Map([['priceTableData', 'draft']]);
    const pending = new Promise(() => {});
    let validate;
    const methods = runInNewContext(`"use strict"; ({${fragments.join('\n')}})`, {
        saveProductDetails: api.q, fetchProductDetails: api.t,
        fetchUpstreamProducts: api.z, syncSupplierProduct: api.C,
        fetchUpstreamPricing: api.y, fetchModuleOptions: api.u,
        mergeObjects: Object.assign, toArray: Array.from,
        localStorage: {
            setItem: (key, value) => storage.set(key, value),
            removeItem: key => storage.delete(key),
        },
    });
    const page = {
        ...methods,
        productId: 12,
        editProductFormData: {
            pay_type: 'recurring', pay_ontrial_status: 0, api_type: 'manual', server_group: '7',
            upstream_pid: 23, upstream_price_type: 'percent', upstream_price_value: 5,
            type: 'cloud', addfieldname: 'draft', addshowdetail: 1,
        },
        tableData: [{id: 1, currency: {monthly: '9.00', msetupfee: '2.00', ontrial: '3.00', ontrialfee: '4.00'}}],
        currencyCode: ['monthly', 'msetupfee', 'ontrial', 'ontrialfee'],
        customfields: [{id: 2, fieldname: 'Hostname'}],
        modulesList: [{default: 'automatic'}],
        server_groupOptions: [{id: 7, type: 'whmcs'}],
        pricePlan: 'year', saveLoading: false, pullingFlag: false, syncLoading: false,
        UpstreamProductsOptions: [], upstreamProdcutInfo: {currency: 'USD', upstream_currency: 'EUR', rate: '0.9'},
        product_type: {cloud: 'Cloud', server: 'Server'},
        $refs: {editProductFormRef: {validate(callback) { validate = callback; }}},
        $qs: {stringify: payload => payload},
        $lang: {please_enable_least_one_payment_method: 'enable payment', financial_api_etting_confirm: 'change supplier'},
        $message: Object.assign(
            ({type, message}) => events.push([type, message]),
            Object.fromEntries(['success', 'error', 'warning'].map(type => [type, msg => events.push([type, msg])])),
        ),
        $createElement: (tag, children) => ({tag, children}),
        getData() { events.push(['details']); return pending; },
    };
    return {page, methods, events, storage, pending, validate: valid => validate(valid)};
}

test('save waits for validation and serializes pricing, module defaults and the supplier type', async () => {
    const request = Promise.withResolvers();
    const payloads = [];
    const {page, events, validate, storage} = fixture({q(payload) {
        assert.equal(this, undefined);
        payloads.push(payload);
        return request.promise;
    }});

    assert.equal(page.saveApi(), undefined);
    assert.equal(await validate(false), false);
    assert.equal(await validate(true), undefined);
    page.editProductFormData.pay_type = 'onetime';
    assert.equal(await validate(true), undefined);
    assert.deepEqual(events, [['warning', 'enable payment'], ['warning', 'enable payment']]);
    assert.equal(payloads.length, 0);

    page.editProductFormData.pay_type = 'recurring';
    page.tableData[0].checkedMonth = true;
    page.saveApi();
    const saving = validate(true);
    const [payload] = payloads;
    assert.equal(page.saveLoading, true);
    assert.equal(payload.id, 12);
    assert.equal(payload.groupid, '');
    assert.equal(payload.api_type, 'whmcs');
    assert.equal(page.editProductFormData.api_type, 'manual');
    const {monthly, msetupfee, ontrial, ontrialfee} = payload.currency[1];
    assert.deepEqual({monthly, msetupfee, ontrial, ontrialfee}, {monthly: '9.00', msetupfee: '2.00', ontrial: -1, ontrialfee: 0});
    assert.equal(payload.customfieldname[2], 'Hostname');
    assert.equal(payload.packageconfigoption[1], 'automatic');
    assert.equal(page.editProductFormData.addfieldname, 'draft');

    request.resolve(response(200, {msg: 'saved'}));
    assert.equal(await saving, undefined);
    assert.deepEqual(events.slice(2), [['success', 'saved'], ['details']]);
    assert.equal(page.saveLoading, false);
    assert.equal(page.editProductFormData.addfieldname, undefined);
    assert.equal(page.editProductFormData.addshowdetail, 0);
    assert.equal(page.pricePlan, 'close');
    assert.equal(JSON.parse(storage.get('localProRatio')).annually, 10);
    assert.equal(storage.has('priceTableData'), false);
});

test('save distinguishes a business error from request rejection and preserves the draft', async () => {
    const offline = new Error('offline');
    const {page, events, validate, storage} = fixture({q(payload) {
        assert.equal(payload.pay_ontrial_status, 0);
        if (events.length) return Promise.reject(offline);
        return response(400, {msg: 'blocked'});
    }});
    Object.assign(page.editProductFormData, {pay_type: 'free', pay_ontrial_status: 1});
    page.saveApi();
    assert.equal(await validate(true), undefined);
    assert.equal(page.saveLoading, false);
    assert.deepEqual(events, [['error', 'blocked']]);
    assert.equal(page.editProductFormData.addfieldname, 'draft');
    assert.equal(page.pricePlan, 'year');
    assert.equal(storage.get('priceTableData'), 'draft');
    await assert.rejects(validate(true), offline);
    assert.equal(page.saveLoading, true);
});

test('changing to supplier automation saves only after confirmation', async () => {
    const {page} = fixture();
    let prompt = Promise.withResolvers();
    let saves = 0;
    page.savedApiType = 'normal';
    page.zjmfApitypeShow = 'zjmf_api';
    page.$confirm = message => {
        assert.equal(message, 'change supplier');
        return prompt.promise;
    };
    page.saveApi = () => { saves++; };
    assert.equal(await page.editProduct(), undefined);
    assert.equal(saves, 0);
    prompt.reject('cancel');
    await tick();
    assert.equal(saves, 0);

    prompt = Promise.withResolvers();
    assert.equal(await page.editProduct(), undefined);
    prompt.resolve();
    await tick();
    assert.equal(saves, 1);

    page.savedApiType = 'zjmf_api';
    const saving = page.editProduct();
    assert.equal(saves, 2);
    assert.equal(await saving, undefined);
});

test('supplier products validate group IDs, default the rate and preserve rejection', async () => {
    const request = Promise.withResolvers();
    const offline = new Error('offline');
    const groups = [];
    const {page, events} = fixture({z({id}) {
        groups.push(id);
        if (id === 8) return response(400, {msg: 'unavailable'});
        if (id === 9) throw offline;
        return request.promise;
    }});
    for (const invalid of ['', 'bad', 0, -1, 1.5]) {
        page.editProductFormData.server_group = invalid;
        page.UpstreamProductsOptions = [{id: 'stale'}];
        page.pullingFlag = true;
        assert.equal(await page.getUpstreamProducts(), undefined);
        assert.equal(page.UpstreamProductsOptions.length, 0);
        assert.equal(page.pullingFlag, false);
    }
    assert.deepEqual(groups, []);

    page.editProductFormData.server_group = '7';
    const loading = page.getUpstreamProducts();
    assert.equal(page.pullingFlag, true);
    assert.deepEqual(groups, ['7']);
    const products = [{products: [{id: 23, type: 'cloud'}]}];
    const productType = {cloud: 'Cloud'};
    request.resolve(response(200, {data: products, product_type: productType, currency: 'USD', rate: 0, upstream_currency: 'EUR'}));
    await loading;
    assert.equal(page.UpstreamProductsOptions, products);
    assert.equal(page.product_type, productType);
    assert.deepEqual(page.upstreamProdcutInfo, {currency: 'USD', rate: '1', upstream_currency: 'EUR'});
    assert.equal(page.pullingFlag, false);

    page.editProductFormData.server_group = 8;
    await page.getUpstreamProducts();
    assert.deepEqual(events, [['error', 'unavailable']]);
    assert.equal(page.UpstreamProductsOptions, products);
    assert.equal(page.pullingFlag, false);
    page.editProductFormData.server_group = 9;
    await assert.rejects(page.getUpstreamProducts(), offline);
    assert.equal(page.pullingFlag, true);
});

test('supplier synchronization preserves per-product confirmation and exchange-rate prompts', async () => {
    const {page, pending} = fixture();
    const rates = [];
    const prompts = [];
    const confirmation = Promise.withResolvers();
    const exchangeRate = Promise.withResolvers();
    page.UpstreamProductsOptions = [{products: [{id: 23, type: 'server'}, {id: 24, type: 'cloud'}]}];
    page.$confirm = () => confirmation.promise;
    page.$prompt = (message, title, options) => {
        prompts.push(options.inputValue);
        return exchangeRate.promise;
    };
    page.syncApiDataInterface = rate => { rates.push(rate); return pending; };
    assert.equal(page.syncApiData(), undefined);
    assert.deepEqual(prompts, ['0.9']);
    confirmation.reject('cancel');
    exchangeRate.resolve({value: '0.85'});
    await tick();
    assert.deepEqual(prompts, ['0.9']);
    assert.deepEqual(rates, ['0.85']);

    page.UpstreamProductsOptions[0].products.pop();
    page.isResource = 1;
    page.$confirm = () => Promise.resolve();
    assert.equal(page.syncApiData(), undefined);
    await tick();
    assert.deepEqual(rates, ['0.85', '0.9']);
    page.upstreamProdcutInfo.upstream_currency = 'USD';
    page.syncApiData();
    await tick();
    assert.deepEqual(rates, ['0.85', '0.9', undefined]);
});

test('supplier synchronization sends the rate and starts refreshes in order after success', async () => {
    const request = Promise.withResolvers();
    const offline = new Error('offline');
    const payloads = [];
    const {page, events, pending} = fixture({C(payload) {
        payloads.push({...payload});
        if (payload.rate === 'blocked') return response(400, {msg: 'blocked'});
        if (payload.rate === 'offline') return Promise.reject(offline);
        return request.promise;
    }});
    page.getUpstreamProducts = () => { events.push(['products']); return pending; };
    const sync = page.syncApiDataInterface('0.85');
    assert.equal(page.syncLoading, true);
    assert.deepEqual(payloads, [{pid: 12, upstream_pid: 23, zjmf_finance_api_id: '7', api_type: 'manual',
        rate: '0.85', upstream_price_type: 'percent', upstream_price_value: 5}]);
    request.resolve(response(200, {msg: 'synced'}));
    assert.equal(await sync, undefined);
    assert.deepEqual(events, [['success', 'synced'], ['details'], ['products']]);
    assert.equal(page.syncLoading, false);
    await page.syncApiDataInterface('blocked');
    assert.deepEqual(events.slice(3), [['error', 'blocked']]);
    assert.equal(page.syncLoading, false);
    await assert.rejects(page.syncApiDataInterface('offline'), offline);
    assert.equal(page.syncLoading, true);
});

test('supplier pricing and module lookups update state after the response', async () => {
    const pricing = {annually: '-1.00', triennially: -1, monthly: '-1.00'};
    const modules = [{default: 'original'}];
    const {page, events} = fixture({
        y({pid}) {
            assert.equal(pid, 12);
            return response(200, {data: {product_pricing: [pricing], flag: 1}});
        },
        u(group) {
            if (group === 8) return response(400);
            return response(200, {data: modules, module_meta: {APIVersion: '1', HelpDoc: 'guide'}});
        },
    });
    page.tempTableData = [{id: 1}];
    page.defaultPlan = () => events.push(['defaultPlan', page.flag]);
    page.product = {config_option1: 'loaded'};
    page.$forceUpdate = () => events.push(['forceUpdate']);
    assert.equal(await page.getUpstreamPrice(), undefined);
    assert.equal(page.tableData, page.tempTableData);
    assert.equal(page.tableData[0].currencyCost, pricing);
    assert.equal(pricing.annually, '0.00');
    assert.equal(pricing.triennially, '0.00');
    assert.equal(pricing.monthly, '-1.00');
    assert.equal(await page.getModule(8), false);
    assert.equal(await page.getModule(7, 'handle'), undefined);
    assert.equal(page.modulesList, modules);
    assert.equal(page.modulesList[0].default, 'original');
    assert.equal(await page.getModule(7), undefined);
    assert.equal(page.modulesList[0].default, 'loaded');
    assert.equal(page.moduleMeta.APIVersion, '1');
    assert.equal(page.moduleMeta.HelpDoc, 'guide');
    assert.deepEqual(events, [['defaultPlan', 1], ['forceUpdate']]);
});

test('product details preserve the resource flag on a business error and populate supplier state on success', async () => {
    let status = 400;
    const groups = {zjmf_api: [{id: 7, type: 'whmcs'}], whmcs: [{id: 7, type: 'whmcs'}]};
    const {page, methods, events, pending} = fixture({t(id) {
        assert.equal(id, 12);
        return response(status, {data: {
            product: {is_resource: 1, name: 'Fixture', type: 'cloud', server_group: 7, groupid: 0, api_type: 'whmcs', pay_type: {}, upstream_pid: 23},
            api_type: [{name: 'normal', name_zh: '本地接口'}], server_group: groups,
            type: {cloud: 'Cloud'}, product_paytype: {hour: 'Hourly', recurring: 'Recurring'},
            pay_ontrial_condition: {wechat: 1, email: 2}, config_links: [3, 3, 4],
        }});
    }});
    page.$set = (object, key, value) => { object[key] = value; };
    page.$valIsNull = value => value == null;
    page.pay_ontrial_conditionOptions = {};
    page.priceData = () => [];
    page.getUpstreamPrice = () => { events.push(['price']); return pending; };
    page.getUpstreamProducts = () => { events.push(['products', page.editProductFormData.server_group]); return pending; };
    page.getModule = id => { events.push(['module', id, page.product.name]); return pending; };
    page.groupSelectChange = ids => events.push(['groups', [...ids]]);
    assert.equal(await methods.getData.call(page), false);
    assert.equal(page.isResource, 1);
    assert.deepEqual(events, []);

    status = 200;
    assert.equal(await methods.getData.call(page), undefined);
    assert.deepEqual(events, [['price'], ['groups', [3, 4]], ['products', 7], ['module', 7, 'Fixture']]);
    assert.equal(page.editProductFormData.groupid, 1);
    assert.equal(page.editProductFormData.api_type, 'zjmf_api');
    assert.equal(page.savedApiType, 'whmcs');
    assert.equal(page.zjmfApitypeShow, 'whmcs');
    assert.deepEqual([...page.pay_typeOptions].map(({value}) => value), ['recurring']);
    assert.deepEqual(page.pay_ontrial_conditionOptions, {email: 2});
});
