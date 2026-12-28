const assert = require('node:assert/strict');
const {client, ok, oneCall} = require('./browser-operation-fixtures.cjs');

const productId = 41;
const productName = 'Fixture monthly product';
const department = {id: 5, name: 'Fixture support department'};
const pricing = {
    currency: 1, onetime: '-1.00', osetupfee: '0.00', hour: '-1.00', hsetupfee: '0.00',
    day: '-1.00', dsetupfee: '0.00', ontrial: '-1.00', ontrialfee: '0.00', monthly: '12.50', msetupfee: '0.00',
    quarterly: '-1.00', qsetupfee: '0.00', semiannually: '-1.00', ssetupfee: '0.00', annually: '-1.00', asetupfee: '0.00',
    biennially: '-1.00', bsetupfee: '0.00', triennially: '-1.00', tsetupfee: '0.00', fourly: '-1.00', foursetupfee: '0.00',
    fively: '-1.00', fivesetupfee: '0.00', sixly: '-1.00', sixsetupfee: '0.00', sevenly: '-1.00', sevensetupfee: '0.00',
    eightly: '-1.00', eightsetupfee: '0.00', ninely: '-1.00', ninesetupfee: '0.00', tenly: '-1.00', tensetupfee: '0.00',
};
const nameAfterEdit = 'Fixture edited product';
const productMessage = 'Fixture product validation';
const orderMessage = 'Fixture order validation';
const ticketMessage = 'Fixture ticket validation';
const ticketTitle = 'Fixture support title';
const ticketBody = 'Fixture editor message';
const sortLinkageEndpoint = 'POST options/saveLinkAgeOrder';

function linkageLevel(id, name, ids) {
    return {
        id, option_name: name,
        sub_son: ids.map((rowId, index) => ({id: rowId, option_name: name + ' ' + (index + 1)})),
    };
}

const region = linkageLevel(31, 'Fixture region', [101, 102, 103]);
const zone = linkageLevel(32, 'Fixture zone', [201, 202, 203]);

function productInfo() {
    return {
        ...ok({
            product: {
                id: productId, name: productName, type: 'other', gid: 9, description: 'Fixture description',
                api_type: 'normal', server_group: 0, groupid: 3, affiliate_pay_type: 'none', affiliate_pay_amount: 0,
                product_shopping_url: 'cart?action=configureproduct&pid=41', product_group_url: 'cart?gid=9',
                pay_type: {
                    pay_type: 'recurring', pay_hour_cycle: 720, pay_day_cycle: 30,
                    pay_ontrial_status: 0, pay_ontrial_condition: [], pay_ontrial_cycle: 0, pay_ontrial_num: 1,
                },
                pay_method: 'prepayment', stock_control: 0, allow_qty: 1, qty: 10, hidden: 0, clientscount: 0, cancel_control: 1,
                is_bind_phone: 0, is_truename: 0, welcome_email: 0, config_options_upgrade: 0, upgrade_email: 0,
            },
            product_group: [{id: 9, name: 'Fixture group'}],
            type: {other: 'Fixture product type'},
            server_group: {normal: [], zjmf_api: []},
            currencies: [{id: 1, code: 'CNY'}],
            pricing: [{...pricing}],
            product_paytype: {free: 'Free', onetime: 'One time', recurring: 'Recurring'},
            api_type: [{name: 'normal', name_zh: '本地接口'}],
            customfields: [], customfields_type: [], config_groups: [], config_links: [], upgrade_product_ids: [],
            autoterminateemail: [], hierarchy_cats: [], pay_ontrial_condition: [],
            custom_brokerage: [], upstream_pay_ontrial_condition: [],
        }),
        ptype: 3,
        pgrouplist: [{id: 3, name: 'Fixture navigation'}],
    };
}

function orderTotal({body}) {
    const qty = Number(body['qty[0]'] || 1);
    const amount = (12.5 * qty).toFixed(2);
    return {
        status: 200, currency: {prefix: '¥', suffix: ''}, subtotal: amount, discount: '0.00', total: amount, credit: 0,
        products: Object.keys(body).filter(key => /^pid\[\d+\]$/.test(key)).map(() => ({
            name: productName, qty, product_price: amount, billingcycle: 'monthly', billingcycle_zh: 'Fixture monthly',
            product_setup_fee: 0, product_price_total_recurring: amount, child: [],
        })),
    };
}

const fixtures = {
    ['GET edit_product_page/' + productId]: productInfo,
    'GET product_selectcates': () => ok({select: [], selectno: [{id: 12, parentid: 0, name: 'Fixture download catalog', child: []}]}),
    'GET product/get_upstream_price': () => ok({product_pricing: [], flag: 0}),
    'GET get_upstream_products': () => ({...ok([]), product_type: {}, rate: '1'}),
    'GET common/get_email_tem': () => ({status: 200, email: []}),
    'GET common/get_product_list': () => ({status: 200, client_groups: [
        {id: 9, name: 'Fixture group', product: [{id: productId, name: productName}]},
    ]}),
    'POST edit_product': () => ({status: 400, msg: productMessage}),
    'GET order/create_page': ({query}) => query.flag === '1'
        ? ok({product: {cycle: [{label: 'Fixture monthly', value: 'monthly'}]}})
        : ok({users: [client], default: []}),
    'GET order/getclients': () => ok([client]),
    'GET common/get_getways': () => ({status: 200, gateway: [{name: 'fixture-bank', title: 'Fixture bank'}]}),
    'GET common/get_promo_code': () => ({status: 200, promo_code: {}}),
    'GET orders/set_config': () => ({status: 200, product: {name: productName}, option: [], custom_fields: [], os: []}),
    'POST get_total': orderTotal,
    'POST order/create': () => ({status: 400, msg: orderMessage}),
    'GET add_ticket_page': () => ok({client: [client], department: [department], user: {signature: ''}}),
    'POST upload_file': () => ok({savename: 'fixture-upload.txt'}),
    'POST add_ticket': () => ({status: 400, msg: ticketMessage}),
    'GET options/edit_config/31': () => ({
        status: 200, currencies: [], suboptions: [], pay_type: 'free', pay_ontrial_status: 0,
        option: {id: 31, option_name: region.option_name, option_type: 20},
        type: [{id: 20, name_zh: 'Fixture linkage'}], link_age_list: [region],
    }),
    'GET options/getNextLinkAgeList': ({query}) => {
        assert.equal(query.id, '102');
        return ok(zone);
    },
    [sortLinkageEndpoint]: () => ({status: 200, msg: 'success'}),
};

async function expectValue(locator, value) {
    await locator.waitFor();
    await locator.evaluate((element, expected) => {
        if (element.value !== expected) throw new Error('Unexpected input ' + element.value + ', expected ' + expected);
    }, value);
}

async function chooseCustomer(page) {
    await page.getByPlaceholder('请输入用户', {exact: true}).fill(client.username);
    await page.locator('.el-autocomplete-suggestion li').filter({hasText: client.email}).click();
    await expectValue(page.getByPlaceholder('请输入用户', {exact: true}), client.username);
}

async function editProduct(site, pageFor, stylesheet) {
    const firstCall = site.calls.length;
    const page = await pageFor('product-edit', true);
    await page.goto(site.url + '#/edit-product?id=' + productId);
    const name = page.getByPlaceholder('请输入商品名称', {exact: true});
    await page.waitForFunction(value => document.querySelector('input[placeholder="请输入商品名称"]')?.value === value, productName);
    const initialStyle = await stylesheet(page.locator('.editproduct .topform_wrap'), ['display', 'paddingBottom']);
    await name.fill(nameAfterEdit);
    await page.locator('#tab-pricing').click();
    const priceTable = page.locator('.recurring_table .el-table__body-wrapper');
    await priceTable.getByText('CNY', {exact: true}).waitFor();
    const monthly = priceTable.locator('input[type="number"][oninput]');
    await expectValue(monthly, '12.50');
    await monthly.fill('18.75');
    await monthly.press('Tab');
    await page.getByRole('button', {name: '保存更改', exact: true}).click();
    await page.getByText(productMessage, {exact: true}).waitFor();
    const {body, query, endpoint} = oneCall(site, 'POST edit_product', firstCall);
    assert.equal(String(body.id), String(productId));
    assert.equal(body.name, nameAfterEdit);
    assert.equal(body['currency[1][monthly]'], '18.75');
    assert.equal(body.pay_type, 'recurring');
    assert.equal(query.languagesys, 'CN');
    await page.locator('#tab-serviceSupport').click();
    await page.getByText('Fixture download catalog', {exact: true}).waitFor();
    const download = oneCall(site, 'GET product_selectcates', firstCall);
    assert.equal(download.query.productid, String(productId));
    return {method: endpoint, body, style: initialStyle, downloads: download.query};
}

async function addOrder(site, pageFor, stylesheet, frozen) {
    const firstCall = site.calls.length;
    const page = await pageFor('order-create', true);
    await page.goto(site.url + '#/add-order');
    await chooseCustomer(page);
    await page.getByPlaceholder('请选择产品/服务', {exact: true}).click();
    await page.locator('.el-select-dropdown__item').getByText(productName, {exact: true}).click();
    const total = page.locator('h3.total').filter({hasText: '¥'});
    await total.filter({hasText: /^\s*¥12\.50\s*$/}).waitFor();
    const quantity = page.getByPlaceholder('请输入数量', {exact: true});
    await expectValue(quantity, '1');
    await quantity.fill('2');
    await quantity.press('Tab');
    await total.filter({hasText: /^\s*¥25\.00\s*$/}).waitFor();
    await page.getByRole('button', {name: '提交订单', exact: true}).click();
    await page.getByText(orderMessage, {exact: true}).waitFor();
    const settings = oneCall(site, 'GET orders/set_config', firstCall);
    assert.equal(settings.query.pid, String(productId));
    const quoteCalls = site.calls.slice(firstCall).filter(call => call.endpoint === 'POST get_total');
    assert.deepEqual(quoteCalls.map(call => call.body['qty[0]']), ['1', '2']);
    assert.ok(quoteCalls.every(call => call.body['billingcycle[0]'] === 'monthly' && String(call.body.uid) === String(client.id)));
    const {body, query, endpoint} = oneCall(site, 'POST order/create', firstCall);
    assert.equal(String(body.uid), String(client.id));
    assert.equal(body.payment, 'fixture-bank');
    assert.deepEqual(body.ops.map(({pid, billingcycle, qty}) => ({pid, billingcycle, qty})), [
        {pid: productId, billingcycle: 'monthly', qty: 2},
    ]);
    assert.equal(query.languagesys, 'CN');
    assert.equal(body.admingenerateinvoice, 1);
    const {adminorderconf, adminsendinvoice, ...order} = body;
    assert.deepEqual([adminorderconf, adminsendinvoice], frozen ? [1, 1] : [undefined, undefined]);
    return {method: endpoint, body: order, quotes: quoteCalls.map(call => call.body), total: (await total.innerText()).trim(),
        style: await stylesheet(page.locator('.order-info'), ['paddingLeft', 'paddingRight'])};
}

async function verifyAddOrderRecovery(site, pageFor) {
    const products = [
        {id: productId, name: productName},
        {id: 42, name: 'Fixture unavailable configuration'},
        {id: 43, name: 'Fixture unavailable period'},
        {id: 44, name: 'Fixture delayed product'},
    ];
    const allowed = {
        ...fixtures,
        'GET common/get_product_list': () => ({
            status: 200, client_groups: [{id: 9, name: 'Fixture group', product: products}],
        }),
        'GET orders/set_config': ({query}) => ({
            status: 200, product: {name: products.find(item => String(item.id) === query.pid).name},
            option: [
                {id: 1, option_type: 1, option_name: 'Empty dropdown', sub: null},
                {id: 2, option_type: 5, option_name: 'Empty OS', child: {}},
                {id: 3, option_type: 12, option_name: 'Empty region', child: []},
            ],
            custom_fields: [],
        }),
        'GET order/create_page': args => args.query.pid === '43'
            ? {status: 400, msg: 'Fixture period rejected'} : fixtures['GET order/create_page'](args),
    };
    const page = await pageFor('add-order-recovery', true, {fixtures: allowed});
    const period = page.getByPlaceholder('请选择付款周期', {exact: true});
    const submit = page.getByRole('button', {name: '提交订单', exact: true});
    const selector = page.getByPlaceholder('请选择产品/服务', {exact: true});
    const choose = async (product, index = 0) => {
        await selector.nth(index).click();
        await page.locator('.el-select-dropdown__item:visible').getByText(product.name, {exact: true}).click();
    };
    const assertInvalidated = async () => {
        await expectValue(period, '');
        assert.ok(await period.isDisabled());
        assert.equal(await page.locator('h3.total').filter({hasText: '¥12.50'}).count(), 0);
        assert.equal(new URL(page.url()).hash, '#/add-order');
    };

    let respondToDelayed;
    let respondToPairConfig;
    let respondToPairPeriods;
    let pairMode = false;
    const delayed = new Promise(resolve => { respondToDelayed = resolve; });
    const pairConfig = new Promise(resolve => { respondToPairConfig = resolve; });
    const pairPeriods = new Promise(resolve => { respondToPairPeriods = resolve; });
    await page.route('**/admin/order/create_page?*', async route => {
        if (pairMode) await pairPeriods;
        await route.continue();
    });
    await page.route('**/admin/orders/set_config?*', async route => {
        const pid = new URL(route.request().url()).searchParams.get('pid');
        if (pid === '42') {
            await route.fulfill({status: 500, json: {msg: 'Fixture configuration rejected'}});
        } else if (pid === '44') {
            await delayed;
            await route.continue();
        } else {
            if (pairMode) await pairConfig;
            await route.continue();
        }
    });
    try {
        await page.goto(site.url + '#/add-order');
        await chooseCustomer(page);
        await choose(products[0]);
        await page.locator('h3.total').filter({hasText: '¥12.50'}).waitFor();
        await expectValue(period.first(), 'Fixture monthly');
        await page.getByText('Empty dropdown', {exact: true}).waitFor();

        const beforeFailure = site.calls.length;
        await choose(products[1]);
        await page.getByText('Fixture configuration rejected', {exact: true}).waitFor();
        await assertInvalidated();
        assert.ok(await submit.isDisabled());
        assert.equal(site.calls.slice(beforeFailure).filter(call =>
            ['POST get_total', 'POST order/create'].includes(call.endpoint)).length, 0);

        await choose(products[2]);
        await page.getByText('Fixture period rejected', {exact: true}).waitFor();
        await assertInvalidated();

        const delayedRequest = page.waitForRequest(request =>
            request.url().includes('/orders/set_config?') && new URL(request.url()).searchParams.get('pid') === '44');
        await choose(products[3]);
        await delayedRequest;
        await choose(products[0]);
        await page.locator('h3.total').filter({hasText: '¥12.50'}).waitFor();
        await expectValue(period.first(), 'Fixture monthly');
        const lateResponse = page.waitForResponse(response =>
            response.url().includes('/orders/set_config?') && new URL(response.url()).searchParams.get('pid') === '44');
        respondToDelayed();
        await lateResponse;
        await page.locator('h3.total').filter({hasText: '¥12.50'}).waitFor();
        assert.equal(await page.getByRole('heading', {name: products[3].name}).count(), 0);
        assert.equal(site.calls.filter(call => call.flow === 'add-order-recovery' && call.endpoint === 'GET order/create_page'
            && call.query.pid === '44').length, 1);

        await submit.click();
        await page.getByText(orderMessage, {exact: true}).waitFor();
        const request = oneCall(site, 'POST order/create', beforeFailure);
        assert.deepEqual(request.body.ops[0].configoptions, {});
        assert.equal(request.body.ops[0].pid, productId);
        assert.equal(request.body.ops[0].billingcycle, 'monthly');

        const addProduct = page.getByRole('button').filter({has: page.locator('.el-icon-circle-plus-outline')});
        await addProduct.click();
        await addProduct.click();
        pairMode = true;
        const waitForBoth = endpoint => {
            let count = 0;
            return page.waitForRequest(request => {
                const url = new URL(request.url());
                return url.pathname.endsWith(endpoint) && url.searchParams.get('pid') === String(productId) && ++count === 2;
            });
        };
        const bothConfigs = waitForBoth('/orders/set_config');
        const bothPeriods = waitForBoth('/order/create_page');
        const pairQuote = page.waitForResponse(response => {
            if (!response.url().includes('/get_total?')) return false;
            const form = new URLSearchParams(response.request().postData());
            return form.get('billingcycle[2]') === 'monthly';
        });
        const interact = async () => {
            await choose(products[0], 1);
            const second = selector.nth(2);
            await second.press('ArrowDown');
            await second.press('Enter');
            await expectValue(second, productName);
        };
        await Promise.all([
            interact(),
            bothPeriods.then(respondToPairPeriods),
            bothConfigs.then(respondToPairConfig),
            pairQuote,
        ]);
        assert.equal((await pairQuote).status(), 200);
        for (let index = 0; index < 3; index++) await expectValue(period.nth(index), 'Fixture monthly');
    } finally {
        respondToDelayed();
        respondToPairConfig();
        respondToPairPeriods();
    }
}

async function verifyAddOrderBilling(site, pageFor) {
    const foreign = {id: 28, username: 'Fixture international customer', email: 'foreign@example.test'};
    const missing = {id: 29, username: 'Fixture unpriced customer', email: 'missing@example.test'};
    const monthly = {value: 'monthly', label: 'Fixture monthly'};
    const fourly = {value: 'fourly', label: 'Fixture four years'};
    const hour = {value: 'hour', label: 'Fixture six hours'};
    const trial = {value: 'ontrial', label: 'Fixture trial'};
    const rejected = 'Fixture product price unavailable';
    let releaseForeign;
    const foreignRequest = new Promise(resolve => { releaseForeign = resolve; });
    const allowed = {
        ...fixtures,
        'GET order/getclients': () => ok([client, foreign, missing]),
        'GET order/create_page': ({query}) => query.flag !== '1'
            ? ok({users: [client, foreign, missing], default: []})
            : ok({product: {cycle: query.uid === '28' ? [fourly, hour, trial] : [monthly]}}),
        'GET orders/set_config': ({query}) => {
            if (query.uid === '29') return {status: 400, msg: rejected};
            const item = {id: query.uid === '28' ? 202 : 101, option_name: 'Fixture configuration'};
            return {
                status: 200, product: {name: productName}, custom_fields: [],
                option: [{
                    id: 30, option_type: 20, option_name: 'Fixture location',
                    sub: [item, {id: item.id + 1, option_name: 'Fixture alternate location'}],
                    checkSubId: item.id, son: [],
                }],
            };
        },
        'GET adminGetLinkAgeList': ({query}) => ok([{son: [], id: Number(query.cid)}]),
        'POST get_total': args => {
            const total = orderTotal(args);
            if (args.body.uid === '28') total.currency.prefix = '$';
            if (args.body['price_override[0]'] === '0') {
                total.subtotal = total.total = '0.00';
                total.products[0].product_price = '0.00';
            }
            total.products[0].billingcycle = args.body['billingcycle[0]'];
            total.products[0].billingcycle_zh = [monthly, fourly, hour, trial]
                .find(period => period.value === total.products[0].billingcycle).label;
            return total;
        },
    };
    const page = await pageFor('add-order-billing', true, {fixtures: allowed});
    const product = page.getByPlaceholder('请选择产品/服务', {exact: true});
    const customer = page.getByPlaceholder('请输入用户', {exact: true});
    const period = page.getByPlaceholder('请选择付款周期', {exact: true});
    const total = page.locator('h3.total');
    const submit = page.getByRole('button', {name: '提交订单', exact: true});
    const fromFixture = response => new URL(response.url()).pathname.startsWith('/admin/');
    const chooseClient = async user => {
        await customer.fill(user.username);
        await page.locator('.el-autocomplete-suggestion li').filter({hasText: user.email}).click();
        await expectValue(customer, user.username);
    };
    const reflectQuote = async text => total.filter({hasText: text}).waitFor();
    const choosePeriod = async item => {
        await period.click();
        await page.locator('.el-select-dropdown__item:visible').getByText(item.label, {exact: true}).click();
    };
    await page.route('**/admin/orders/set_config?*', async route => {
        const query = new URL(route.request().url()).searchParams;
        if (query.get('uid') === '28' && query.get('billingcycle') === 'fourly') await foreignRequest;
        await route.continue();
    });
    try {
        const start = site.calls.length;
        await page.goto(site.url + '#/add-order');
        await chooseClient(client);
        await product.click();
        await page.locator('.el-select-dropdown__item:visible').getByText(productName, {exact: true}).click();
        await reflectQuote('¥12.50');
        await expectValue(period, monthly.label);

        const heldConfig = page.waitForRequest(request => request.url().includes('/orders/set_config?')
            && new URL(request.url()).searchParams.get('uid') === '28');
        await chooseClient(foreign);
        await heldConfig;
        assert.equal(await total.filter({hasText: '¥12.50'}).count(), 0);
        await chooseClient(missing);
        await page.getByText(rejected, {exact: true}).waitFor();
        const lateResponse = page.waitForResponse(response => fromFixture(response)
            && response.url().includes('/orders/set_config?') && new URL(response.url()).searchParams.get('uid') === '28');
        releaseForeign();
        await lateResponse;
        assert.equal(await total.filter({hasText: '$12.50'}).count(), 0);
        assert.ok(await submit.isDisabled());
        assert.equal(site.calls.slice(start).filter(call => call.endpoint === 'POST order/create').length, 0);

        await chooseClient(foreign);
        await reflectQuote('$12.50');
        await expectValue(period, fourly.label);
        await choosePeriod(hour);
        await page.locator('.pay-cycle').getByText(hour.label, {exact: true}).waitFor();
        await choosePeriod(trial);
        await page.locator('.pay-cycle').getByText(trial.label, {exact: true}).waitFor();
        const linkage = page.locator('.el-form-item').filter({has: page.locator('label', {hasText: 'Fixture location'})});
        await linkage.locator('input').click();
        await page.locator('.el-select-dropdown__item:visible').getByText('Fixture alternate location', {exact: true}).click();
        const interior = page.getByPlaceholder('请输入内部价格', {exact: true}).first();
        await interior.fill('0');
        await interior.press('Tab');
        await reflectQuote('$0.00');
        await submit.click();
        await page.getByText(orderMessage, {exact: true}).waitFor();

        const calls = site.calls.slice(start).filter(call => call.flow === 'add-order-billing');
        const configs = calls.filter(call => call.endpoint === 'GET orders/set_config');
        assert.ok(configs.some(call => call.query.uid === '27' && call.query.billingcycle === 'monthly'));
        for (const item of [fourly, hour, trial]) {
            assert.ok(configs.some(call => call.query.uid === '28' && call.query.billingcycle === item.value), item.value);
        }
        const option = calls.find(call => call.endpoint === 'GET adminGetLinkAgeList');
        assert.deepEqual([option.query.uid, option.query.pid, option.query.billingcycle, option.query.sub_id],
            ['28', String(productId), 'ontrial', '203']);
        const saved = calls.filter(call => call.endpoint === 'POST order/create');
        assert.equal(saved.length, 1);
        assert.equal(saved[0].body.uid, foreign.id);
        assert.equal(saved[0].body.ops[0].billingcycle, 'ontrial');
        assert.equal(saved[0].body.ops[0].interior_price, 0);
        assert.deepEqual(saved[0].body.ops[0].configoptions, {'30': 203});
    } finally {
        releaseForeign();
    }
    await require('./browser-add-order-promotions.cjs')({site, pageFor, fixtures, chooseCustomer, productName});
}

async function loadTicketEditor(page, site, language, frozen) {
    const assetPaths = frozen
        ? [language, 'skins/lightgray/skin.min.css', 'skins/lightgray/content.min.css'].map(file => '/admin/tinymce/' + file)
        : [language, 'hugerte.min.js', 'skins/ui/oxide/skin.min.css', 'skins/ui/oxide/content.min.css']
            .map(file => '/admin/hugerte/1.0.15/' + file);
    const responses = Promise.all(assetPaths.map(file =>
        page.waitForResponse(response => new URL(response.url()).pathname === file)
    ));
    const [loaded] = await Promise.all([responses, page.goto(site.url + '#/add-support-ticket')]);
    const frame = page.frameLocator('iframe[id$="_ifr"]');
    const editor = frame.locator('body[contenteditable="true"]');
    await editor.waitFor();
    const assets = loaded.map(response => [new URL(response.url()).pathname, response.status()]);
    for (const [file, status] of assets) {
        assert.equal(status, 200, file);
    }
    return editor;
}

async function createTicket(site, pageFor, stylesheet, frozen) {
    const firstCall = site.calls.length;
    const page = await pageFor('ticket-editor', true);
    const editor = await loadTicketEditor(page, site, 'langs/zh_CN.js', frozen);
    if (!frozen) {
        const upload = page.waitForRequest(request => new URL(request.url()).pathname === '/admin/upload_file');
        const response = page.waitForResponse(response => new URL(response.url()).pathname === '/admin/upload_file');
        await page.locator('input[type="file"]').first().setInputFiles({
            name: 'csrf-fixture.txt', mimeType: 'text/plain', buffer: Buffer.from('Browser attachment fixture'),
        });
        assert.equal((await upload).headers()['x-xsrf-token'], 'fixture-xsrf');
        assert.equal((await response).status(), 200);
        // Keep the ticket submission payload comparable with the frozen browser.
        await page.reload();
        await page.frameLocator('iframe[id$="_ifr"]').locator('body[contenteditable="true"]').waitFor();
    }
    await chooseCustomer(page);
    await expectValue(page.getByPlaceholder('请选择部门', {exact: true}), department.name);
    await page.getByPlaceholder('请输入工单标题', {exact: true}).fill(ticketTitle);
    await editor.fill(ticketBody);
    await editor.press('End');
    const submit = page.locator('.bottomOperationAdd button').first();
    assert.match((await submit.textContent()).trim(), /开启工单/);
    await submit.click();
    await page.getByText(ticketMessage, {exact: true}).waitFor();
    const {body, query, endpoint} = oneCall(site, 'POST add_ticket', firstCall);
    assert.equal(body.title, ticketTitle);
    assert.equal(String(body.uid), String(client.id));
    assert.equal(String(body.dptid), String(department.id));
    const bodyHtml = frozen ? body.content.match(/<body>\s*([\s\S]*?)\s*<\/body>/i)?.[1] : body.content;
    assert.equal(typeof bodyHtml, 'string');
    const content = bodyHtml.replace(/^<p>(.*)<\/p>$/, '$1');
    assert.equal(content, ticketBody);
    assert.equal(query.languagesys, 'CN');
    const editorBox = page.locator(frozen ? '.mce-tinymce' : '.tox-hugerte').first();
    const style = await stylesheet(editorBox, ['display']);
    const {width, available} = await editorBox.evaluate(el => ({width: el.offsetWidth, available: el.parentElement.clientWidth}));
    assert.ok(width > 0 && Math.abs(width - available) <= 2, `Ticket editor ${width}px in ${available}px`);

    const afterSubmission = site.calls.length;
    const traditional = await pageFor('ticket-editor-hk', true, {
        storage: {zjmf_lang_type: 'HK', zjmf_lang_file_name: 'zh-hk'},
    });
    await loadTicketEditor(traditional, site, 'langs/zh_TW.js', frozen);
    const ticketPage = oneCall(site, 'GET add_ticket_page', afterSubmission);
    assert.equal(ticketPage.query.languagesys, 'HK');
    assert.notEqual(style.display, 'none');
    return {method: endpoint, body: {...body, content}};
}

async function reorderLinkageOptions(site, pageFor) {
    const page = await pageFor('linkage-order', true);
    await page.goto(site.url + '#/edit-configurable-option1?groupId=3&optionId=31');

    async function dragLevel(index, level, ids) {
        const selector = '#group_center' + index;
        const list = page.locator(selector);
        const rows = list.locator(':scope > li');
        await rows.nth(2).waitFor();
        await page.waitForFunction(selector => {
            const element = document.querySelector(selector);
            return element && Object.keys(element).some(key => key.startsWith('Sortable'));
        }, selector);
        const start = site.calls.length;
        const saved = page.waitForResponse(response =>
            response.request().method() === 'POST' &&
            new URL(response.url()).pathname === '/admin/options/saveLinkAgeOrder'
        );
        await rows.first().locator('.el-icon-sort').dragTo(rows.last());
        assert.equal((await saved).status(), 200);
        const {body} = oneCall(site, sortLinkageEndpoint, start);
        assert.deepEqual(body.sub_ids, ids);
        const labels = await rows.locator('.disabled_input').allTextContents();
        assert.deepEqual(labels, [2, 3, 1].map(number => level.option_name + ' ' + number));
        return body;
    }

    const rootOrder = await dragLevel(0, region, [102, 103, 101]);
    await page.locator('#group_center0 .disabled_input').getByText('Fixture region 2', {exact: true}).click();
    const childOrder = await dragLevel(1, zone, [202, 203, 201]);
    return {rootOrder, childOrder};
}

async function exercise({site, pageFor, stylesheet, frozen}) {
    return {
        product: await editProduct(site, pageFor, stylesheet),
        order: await addOrder(site, pageFor, stylesheet, frozen),
        ticket: await createTicket(site, pageFor, stylesheet, frozen),
        linkageOrder: await reorderLinkageOptions(site, pageFor),
    };
}

module.exports = {fixtures, createTicket, exercise, verifyAddOrderRecovery, verifyAddOrderBilling};
