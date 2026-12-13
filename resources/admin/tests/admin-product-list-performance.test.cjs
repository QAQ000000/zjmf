const assert = require('node:assert/strict');
const {readSource} = require('../tools/source-files.cjs');
const {join} = require('node:path');
const vm = require('node:vm');
const {test} = require('node:test');
const {compileToFunctions} = require('vue-template-compiler');
const Vue = require('vue');

const customerProduct = 'views/CustomerProduct.vue';
const supplierProducts = [
    'components/productList~31ecd969/81e2.vue',
    'components/ConfigureEdit~f71cff67/81e2.vue',
];
const source = path => readSource(join(__dirname, '../src', path));
const success = data => ({data: {status: 200, data}});
const clone = value => JSON.parse(JSON.stringify(value));
const deferred = () => Promise.withResolvers();
const tick = () => new Promise(resolve => setImmediate(resolve));

function load(path, services = {}) {
    const script = source(path).match(/<script>([\s\S]*?)<\/script>/)[1];
    const factory = vm.runInNewContext('(' + script.replace('export default ', '') + ')', {
        __adminRender0() {}, __adminStaticRenderFns0: [],
        window: {zjmf_cw_lang: {}, location: {protocol: 'http:', host: 'example.test'}, document: {body: {clientWidth: 1440}}},
        location: {href: 'http://example.test/admin/'},
        localStorage: {getItem: () => null},
    });
    const requireModule = id => services[id] || (id === '2877' ? {a: component => ({exports: component})} : {});
    requireModule.r = () => {};
    requireModule.n = () => ({});
    const exports = {};
    factory({}, exports, requireModule);
    return exports.default || exports.a;
}

function mount(component, query = {}) {
    const page = {
        $route: {query}, $router: {push: async ({query}) => { page.$route.query = query; }},
        $lang: {}, $moment: () => ({startOf: () => ({format: () => '1000000'}), add: () => ({format: () => '2000000'})}),
        $store: {state: {searchObj: {}}, commit() {}}, $message: {error: assert.fail},
        $qs: {stringify: JSON.stringify}, $urlUpdate() {},
    };
    Object.assign(page, component.data.call(page));
    for (const [key, method] of Object.entries(component.methods)) page[key] = method.bind(page);
    return page;
}

function findNode(nodes, matches) {
    for (const node of nodes) {
        if (matches(node)) return node;
        const descendant = findNode(node.children || [], matches);
        if (descendant) return descendant;
    }
}

test('customer product popovers keep their links and mount bodies only for their open row', () => {
    const component = load(customerProduct);
    const rendered = compileToFunctions(source(customerProduct).match(/<template>([\s\S]*?)<\/template>\s*<script>/)[1]);
    const data = component.data.call(mount(component));
    const page = new Vue({...rendered, data, methods: component.methods});
    Object.assign(page, {$lang: {}, $timeDiff: () => '', $moment: () => ({format: () => '2026-12-02 12:00'})});
    const cells = [
        ['username', 'activeCustomerHost', 'div', 'router-link'],
        ['dedicatedip', 'activeIpHost', 'table', 'div'],
        ['nextduedate', 'activeExpiryHost', 'el-row', 'span'],
    ];
    for (const [property, activeHost, bodyTag, referenceTag] of cells) {
        const column = findNode([page._render()], node => node.tag === 'el-table-column' && node.data.attrs.prop === property);
        const slot = column.data.scopedSlots.default;
        const popover = row => findNode(slot({row: {dedicatedip: '192.0.2.1', assignedips: ['192.0.2.2'], ...row}}),
            node => node.tag === 'el-popover');
        const row = {id: 7, uid: 1};
        const other = {id: 8, uid: 2};
        const hasBody = vnode => vnode.children.some(child => child.tag === bodyTag && child.data?.slot !== 'reference');
        assert.equal(hasBody(popover(row)), false, property);
        assert.ok(popover(row).children.some(child => child.tag === referenceTag && child.data?.slot === 'reference'), property);
        page[activeHost] = row.id;
        assert.equal(hasBody(popover(row)), true, property);
        assert.equal(hasBody(popover(other)), false, property);
        page[activeHost] = null;
        assert.equal(hasBody(popover(row)), false, property);
    }
});

const productPage = (id, base = {}) => success({list: [{id}], pagination: {count: 100}, total: '10.00', page_total: '2.00', base});

test('customer products start metadata and list together after applying dashboard filters', async () => {
    const metadata = deferred();
    const list = deferred();
    const calls = [];
    const component = load(customerProduct, {a27e: {a: options => {
        calls.push(clone(options));
        return options.url === 'host/list' ? list.promise : metadata.promise;
    }}});
    const page = mount(component, {from: 'home-page', productType: 'cloud', page: '3'});
    const loadPromise = component.created.call(page);
    assert.deepEqual(calls.map(call => call.url), ['host/get_timetype', 'host/list']);
    assert.equal(calls[1].params.product_type, 'cloud');
    assert.equal(calls[1].params.domainstatus, 'Active');
    assert.equal(calls[1].params.nextduedate, 5);
    assert.equal(calls[1].params.page, 3);
    assert.deepEqual(calls[1].params.start_time, [1000, 2000]);
    list.resolve(productPage(7));
    await tick();
    assert.equal(page.productListData[0].id, 7);
    assert.equal(page.tableLoading, false);
    metadata.resolve(success({product_type: {cloud: 'Cloud'}, time_type: [5]}));
    await loadPromise;
    assert.equal(page.productBase.product_type.cloud, 'Cloud');
    assert.deepEqual(page.searchSelOptions, [5]);
});

test('customer products ignore a stale advanced-search response and an old customer hover', async () => {
    const advanced = deferred();
    const list = deferred();
    const details = new Map([[1, deferred()], [2, deferred()]]);
    const component = load(customerProduct, {
        dd77: {a: () => advanced.promise},
        a27e: {a: ({url, data}) => url === 'host/list' ? list.promise : details.get(data.uid).promise},
    });
    const page = mount(component, {type: 'Products', page: 1});
    const older = page.adSearch(2);
    page.OriginalSearch = true;
    const newer = page.getProductList();
    advanced.resolve(productPage(1));
    await older;
    assert.equal(page.tableLoading, true);
    assert.equal(page.$route.query.page, 1);
    assert.equal(page.productListData.length, 0);
    list.resolve(productPage(2));
    await newer;
    assert.equal(page.productListData[0].id, 2);
    assert.equal(page.tableLoading, false);

    const firstCustomer = {id: 20, uid: 1};
    const secondCustomer = {id: 30, uid: 2};
    const firstHover = page.getUserInfo(firstCustomer);
    const secondHover = page.getUserInfo(secondCustomer);
    page.hideUserInfo(firstCustomer);
    details.get(1).resolve(success({username: 'old'}));
    await firstHover;
    assert.equal(page.activeCustomerHost, 30);
    assert.equal(page.userInfoLoading, true);
    details.get(2).resolve(success({username: 'current'}));
    await secondHover;
    assert.equal(page.userFormData.username, 'current');
    page.hideUserInfo(secondCustomer);
    assert.equal(page.activeCustomerHost, null);
});

test('both supplier product tables keep host comparisons scoped to a supplier and ignore old details', async () => {
    for (const path of supplierProducts) {
        const oldManual = deferred();
        const oldUpstream = deferred();
        const common = {amount: '5.00', dedicatedip: '192.0.2.1', port: 22, domainstatus: 'Active',
            initiative_renew: 1, assignedips: '192.0.2.2,192.0.2.3', nextduedate: 86400};
        const hosts = [
            {id: 1, zjmf_api_id: 5, dcimid: '3', ...common},
            {id: 2, zjmf_api_id: 6, dcimid: 3, ...common},
            {id: 3, zjmf_api_id: 6, dcimid: 3, ...common, amount: '90.00'},
            {id: 4, api_type: 'manual', ...common},
        ];
        const upstreamCalls = [];
        const api = {
            h: async ({page}) => success({prefix: '$', total: 4, hosts: page === 1 ? [hosts[0], hosts[3]] : hosts}),
            d: () => page.search.page === 1 ? oldManual.promise : Promise.resolve(success({upper_manual: [{hid: '4', amount: '10'}]})),
            f: body => {
                const {id, hostid} = JSON.parse(body);
                upstreamCalls.push([id, hostid]);
                if (page.search.page === 1) return oldUpstream.promise;
                const upstream = {...common, id: 3, currency: 'ignored'};
                if (id === '6') Object.assign(upstream, {amount: '8.00', dedicatedip: null, port: 23,
                    initiative_renew: 0, assignedips: '', domainstatus: 'Suspended',
                    password_mismatches: {2: true, 3: false}, nextduedate: 86000});
                return Promise.resolve(success({currency: id === '5' ? '$' : '¥', hosts: [upstream]}));
            },
        };
        const page = mount(load(path, {ade3: {a: (obj, key, value) => (obj[key] = value, obj)}, '0085': api}));
        const first = page.getlist();
        await tick();
        page.search.page = 2;
        await page.getlist();
        assert.deepEqual(upstreamCalls, [['5', ['3']], ['5', ['3']], ['6', [3]]], path);
        const [supplierA, supplierB, sameSupplierB, manual] = page.tableList;
        assert.equal(supplierA.hostobj.currency, '$');
        assert.deepEqual(clone(supplierA.hostobj.textArr), []);
        assert.equal(supplierB.hostobj.currency, '¥');
        assert.equal(supplierB.hostobj.dedicatedip, '');
        assert.deepEqual(clone(supplierB.hostobj.textArr), ['供应商的续费金额高于本地续费金额',
            '供应商分配的ip及端口与本地不一致', '供应商产品状态与本地不一致', '供应商余额续费已关闭']);
        assert.deepEqual(clone(supplierB.hostobj.textArr2), ['供应商分配的其他ip与本地不一致',
            '供应商的密码与本地不一致', '供应商产品到期时间比本地早']);
        assert.equal(sameSupplierB.hostobj.textArr.length, 3);
        assert.ok(!sameSupplierB.hostobj.textArr2.includes('供应商的密码与本地不一致'));
        assert.ok(page.tableList.every(host => !Object.hasOwn(host, 'password') && !Object.hasOwn(host.hostobj, 'password')));
        assert.equal(manual.hostobj.amount, '10');
        oldUpstream.resolve(success({hosts: [{id: 3, amount: '999'}]}));
        oldManual.resolve({data: {status: 400, msg: 'obsolete'}});
        await first;
        assert.equal(page.tableList[0].hostobj.amount, '5.00');
        assert.equal(page.tableLoading, false);
    }
});

test('late supplier product pages cannot replace the current table', async () => {
    for (const path of supplierProducts) {
        const firstList = deferred();
        const latestList = deferred();
        const api = {h: ({page}) => page === 1 ? firstList.promise : latestList.promise};
        const component = load(path, {ade3: {a: (obj, key, value) => (obj[key] = value, obj)}, '0085': api});
        const page = mount(component);
        const first = page.getlist();
        page.search.page = 2;
        const latest = page.getlist();
        firstList.resolve({data: {status: 400, msg: 'obsolete'}});
        await first;
        assert.equal(page.tableLoading, true, path);
        latestList.resolve(success({hosts: [{id: 19}], total: 1}));
        await latest;
        assert.equal(page.tableList[0].id, 19, path);
        assert.equal(page.tableLoading, false, path);
    }
});

test('customer income sends server sort directions while expense remains unsortable', () => {
    assert.match(source('views/CustomerList.vue'), /prop="amount_in"[^>]*sortable="custom"/);
    const {changeSort} = load('views/CustomerList.vue').methods;
    const requests = [];
    const page = {search: {page: 5}, getData() { requests.push({...this.search}); }};
    changeSort.call(page, {column: {property: 'amount_in'}, prop: 'amount_in', order: 'ascending'});
    changeSort.call(page, {column: {property: 'amount_in'}, prop: 'amount_in', order: 'descending'});
    changeSort.call(page, {column: {property: 'amount_out'}, prop: 'amount_out', order: 'descending'});
    changeSort.call(page, {column: {property: 'amount_in'}, prop: 'amount_in', order: null});
    assert.deepEqual(requests, [
        {page: 1, order: 'amount_in', sort: 'ASC'},
        {page: 1, order: 'amount_in', sort: 'DESC'},
        {page: 1, order: 'id', sort: 'DESC'},
    ]);
});

test('renewal order links use the customer and host identifiers returned with the line item', () => {
    const path = 'views/SupplierRenewalOrder.vue';
    assert.match(source(path), /goToView\(t\.row\.uid\)/);
    assert.match(source(path), /name: "productInnerpage",\s+query: \{\s+id: t\.row\.uid,\s+hid: t\.row\.hostid/);
    const {goToView} = load(path).methods;
    let location;
    goToView.call({$router: {push: value => { location = clone(value); }}}, 17);
    assert.deepEqual(location.query, {id: 17});
});

test('renewal order clears both timestamp filters when the date picker emits null', () => {
    const page = mount(load('views/SupplierRenewalOrder.vue'));
    page.dateSelectChange([1764547200000, 1764633600000]);
    assert.equal(page.search.start_time, 1764547200);
    assert.equal(page.search.end_time, 1764633600);

    page.dateSelectChange(null);
    const requests = [];
    page.getData = () => requests.push(clone(page.search));
    page.searchHandeClick();
    assert.equal(page.search.start_time, undefined);
    assert.equal(page.search.end_time, undefined);
    assert.equal(Object.hasOwn(requests[0], 'start_time'), false);
    assert.equal(Object.hasOwn(requests[0], 'end_time'), false);
});

test('renewal order renders the historical amount, cycle and cost returned by the API', () => {
    const path = 'views/SupplierRenewalOrder.vue';
    const component = load(path);
    const rendered = compileToFunctions(source(path).match(/<template>([\s\S]*?)<\/template>\s*<script>/)[1]);
    const data = component.data.call(mount(component));
    const page = new Vue({...rendered, data, methods: component.methods});
    page.$lang = {cost: 'Cost'};
    const row = {amount: '14.37', cycle: 'Quarterly', cost: '0.00'};
    const nodes = [page._render()];
    const amount = findNode(nodes, node => node.tag === 'el-table-column' && node.data.attrs.prop === 'amount');
    const cost = findNode(nodes, node => node.tag === 'el-table-column' && node.data.attrs.label === 'Cost');
    assert.equal(amount.data.scopedSlots.default({row})[0].children[0].text, '14.37 / Quarterly');
    assert.equal(cost.data.scopedSlots.default({row})[0].children[0].text.trim(), '0.00');
});
