const assert = require('node:assert/strict');
const {readSource} = require('../tools/source-files.cjs');
const path = require('node:path');
const {test} = require('node:test');
const vm = require('node:vm');
const {parseComponent, compile} = require('vue-template-compiler');
const asyncToGenerator = require('@babel/runtime/helpers/asyncToGenerator');
const regeneratorRuntime = require('regenerator-runtime');
const plain = value => JSON.parse(JSON.stringify(value));

function mount(file, services = {}) {
    const source = parseComponent(readSource(path.join(__dirname, '../src', file)));
    const factory = vm.runInNewContext('(' + source.script.content.replace('export default ', '') + ')', {
        __adminRender0() {}, __adminStaticRenderFns0: [], regeneratorRuntime,
        window: {zjmf_cw_lang: {}, document: {body: {clientWidth: 1440}}}, document: {body: {clientWidth: 1440}},
        localStorage: {getItem: () => '50'}, location: {href: '/admin/#/fixture'},
    });
    const imports = id => services[id] ?? {
        '1da1': {a: asyncToGenerator}, '2877': {a: options => ({exports: options})},
        '2909': {a: value => Array.from(value)},
    }[id] ?? {};
    imports.r = () => {};
    const exports = {};
    factory({}, exports, imports);
    const options = exports.default ?? exports.a;
    const page = {$lang: {}, $route: {query: {}}, $message: {error: assert.fail},
        $urlUpdate() {}, $valIsNull: value => value == null || value === '',
        $set: (object, key, value) => {object[key] = value;}};
    Object.assign(page, options.data.call(page));
    for (const [key, method] of Object.entries(options.methods)) page[key] = method.bind(page);
    return {page, template: source.template.content};
}

test('SMS templates without enabled drivers finish loading without synchronizing an empty driver', async () => {
    let syncCalls = 0;
    const {page} = mount('views/SmsTemplateIndex.vue', {'6770': {
        async o() {return {data: {status: 200, data: [], templates: [], total: 0}};},
        async r() {syncCalls++;},
    }});
    await page.templateInit();
    assert.equal(page.tableLoading, false);
    assert.equal(page.typeSelect, '');
    assert.deepEqual(plain(page.smsOptions), []);
    assert.deepEqual(plain(page.tableData), []);
    assert.equal(syncCalls, 0);
});

for (const operator of ['smsbao', 'aliyun']) {
    test(`configured ${operator} templates keep their selection and status-refresh behavior`, async () => {
        let reads = 0, syncCalls = 0;
        const template = {id: 9, title: 'Existing template'};
        const {page} = mount('views/SmsTemplateIndex.vue', {'6770': {
            async o() {reads++;return {data: {status: 200, data: [{label: operator, value: 'Provider'}], templates: [{...template}], total: 1}};},
            async r() {syncCalls++;return {data: {status: 200}};},
        }});
        await page.templateInit();
        assert.equal(page.typeSelect, operator);
        assert.equal(page.total, 1);
        assert.equal(page.tableData[0].id, 9);
        assert.equal(page.tableData[0].loading, false);
        assert.equal(page.tableData[0].btnloading, false);
        assert.equal(page.tableLoading, false);
        assert.equal(reads, operator === 'smsbao' ? 1 : 2);
        assert.equal(syncCalls, operator === 'smsbao' ? 0 : 1);
    });
}

function productResponse(generation) {
    return {data: {status: 200, pgrouplist: [], ptype: 0, data: {
        product: {id: 9001, name: 'Existing product', api_type: 'normal', type: 'other', groupid: 0,
            pay_type: {pay_type: 'recurring'}, ...generation},
        product_group: [], server_group: {normal: [], zjmf_api: []}, type: {}, product_paytype: {},
        currencies: [], pricing: [], pay_ontrial_condition: {}, customfields: [], customfields_type: [],
        config_groups: [], config_links: [], upgrade_product_ids: [], custom_brokerage: {},
        api_type: [{name: 'normal', name_zh: '本地接口'}],
    }}};
}

async function loadProduct(generation, requests = []) {
    const {page} = mount('components/EditProduct~ca2dc83e/de58.vue', {f421: {
        async t() {return productResponse(generation);},
        async z(params) {
            requests.push(plain(params));
            return {data: {status: 200, data: [{id: 91, name: 'Upstream product'}], currency: 1}};
        },
    }});
    // Other sections load through their own endpoints; exercise the complete getData mapping here.
    for (const method of ['priceData', 'getUpstreamPrice', 'groupSelectChange', 'getModule', 'apiTypeChange', 'optTypeChange']) {
        page[method] = () => [];
    }
    await page.getData();
    return page.editProductFormData;
}

for (const [name, generation] of [
    ['empty JSON objects', {host: {}, password: {}}],
    ['missing fields', {}],
    ['missing nested rules', {host: {show: '1'}, password: {show: '1'}}],
]) {
    test(`product editing accepts ${name} and retains usable generation defaults`, async () => {
        const form = await loadProduct(generation);
        assert.equal(form.name, 'Existing product');
        assert.equal(form.host_prefix, 'ser');
        assert.equal(form.host_rule_num, 1);
        assert.equal(form.host_rule_len_num, 10);
        assert.equal(form.host_rule_upper, 0);
        assert.equal(form.password_rule_len_num, 12);
        assert.equal(form.password_rule_upper, 0);
        assert.equal(form.password_rule_special, 0);
        if (generation.host?.show) assert.equal(form.host_show, '1');
    });
}

test('product generation settings preserve configured flags, zero values and password numeric conversion', async () => {
    const form = await loadProduct({
        host: {show: '1', prefix: '', rule: {upper: '1', lower: '0', num: '0', len_num: '16'}},
        password: {show: '1', rule: {upper: '1', lower: '1', num: '0', special: '1', len_num: '18'}},
    });
    assert.equal(form.host_show, '1');
    assert.equal(form.host_prefix, '');
    assert.equal(form.host_rule_upper, '1');
    assert.equal(form.host_rule_num, '0');
    assert.equal(form.host_rule_len_num, '16');
    assert.equal(form.password_rule_num, 0);
    assert.equal(form.password_rule_upper, 1);
    assert.equal(form.password_rule_special, 1);
    assert.equal(form.password_rule_len_num, 18);
});

for (const api_type of ['normal', 'manual', '']) {
    test(`${api_type || 'default'} product initialization never requests remote product options`, async () => {
        const requests = [];
        await loadProduct({api_type, server_group: 11}, requests);
        assert.deepEqual(requests, []);
    });
}

for (const api_type of ['zjmf_api', 'whmcs']) {
    test(`${api_type} product initialization retains the selected supplier product request`, async () => {
        const requests = [];
        await loadProduct({api_type, server_group: 11}, requests);
        assert.deepEqual(requests, [{id: 11}]);
    });
}

test('missing supplier selection clears remote product options and loading without a request', async () => {
    const requests = [];
    const {page} = mount('components/EditProduct~ca2dc83e/de58.vue', {f421: {
        async z(params) {requests.push(params); throw new Error('No remote request is allowed');},
    }});
    for (const id of [undefined, null, '', 0, '0']) {
        page.editProductFormData.server_group = id;
        page.UpstreamProductsOptions = [{id: 91}];
        page.pullingFlag = true;
        await page.getUpstreamProducts();
        assert.equal(page.pullingFlag, false);
        assert.deepEqual(plain(page.UpstreamProductsOptions), []);
    }
    assert.deepEqual(requests, []);
});

test('selected supplier options still load and finish their loading state', async () => {
    const requests = [];
    const {page} = mount('components/EditProduct~ca2dc83e/de58.vue', {f421: {
        async z(params) {
            requests.push(plain(params));
            return {data: {status: 200, data: [{id: 91, name: 'Upstream product'}], currency: 1, rate: '7.01', upstream_currency: 2}};
        },
    }});
    page.editProductFormData.server_group = '11';
    await page.getUpstreamProducts();
    assert.deepEqual(requests, [{id: '11'}]);
    assert.deepEqual(plain(page.UpstreamProductsOptions), [{id: 91, name: 'Upstream product'}]);
    assert.equal(page.upstreamProdcutInfo.rate, '7.01');
    assert.equal(page.upstreamProdcutInfo.upstream_currency, 2);
    assert.equal(page.pullingFlag, false);
});

test('the SMS template page still compiles', () => {
    const {template} = mount('views/SmsTemplateIndex.vue');
    assert.deepEqual(compile(template).errors, []);
});
