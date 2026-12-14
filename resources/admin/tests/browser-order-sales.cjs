const assert = require('node:assert/strict');
const {client, ok, oneCall} = require('./browser-operation-fixtures.cjs');

async function verifySalesLabels(site, pageFor) {
    const customer = {
        text: 'Customer <mark>text</mark>(Company & "Partners")',
        to: {path: '/customer-view/abstract', query: {id: 27}},
    };
    const host = {
        text: 'Product & "Options"(Host <mark>text</mark>)',
        to: {path: '/customer-view/product-innerpage', query: {hid: 19, id: 27}},
    };
    const page = await pageFor('sales-labels', true, {fixtures: {
        'GET sale/sale_users': () => ({status: 200, is_sale: 1, all_sale: 0, list: []}),
        'GET sale/sale_statistics': () => ({status: 200, today: {}, week: {}, month: {}, last_month: {}, array: {Today: {total: 20, ordercount: 1}}}),
        'GET sale/get_timetype': () => ok({time_type: []}),
        'POST sale/sale_records': () => ({
            status: 200,
            record: [{
                username: customer, name: host, invoice_id: 35, amount: 20, refound: '', batesamount: 0,
                child: [{type: host, amount: 12.50, batesamount: 0, suffix: '元'},
                    {type: {text: '续费', to: null}, amount: 7.50, batesamount: 0, suffix: '元'}],
            }],
            total: 1, type: [], this_month_commission_total: 0, this_month_sale_total: 20,
            last: {turnover: 0, bates: 0}, now_ladder: {bates: 0, turnover: 0, suffix: '元'},
        }),
    }});
    await page.goto(site.url + '#/sales-statistics');

    const customerLink = page.getByRole('link', {name: customer.text, exact: true});
    await customerLink.waitFor();
    assert.equal(await customerLink.getAttribute('href'), '#/customer-view/abstract?id=27');
    assert.equal(await customerLink.locator('mark').count(), 0);

    const hostLink = page.locator('.sales .name-wrapper').getByRole('link', {name: host.text, exact: true});
    await hostLink.hover();
    assert.equal(await hostLink.getAttribute('href'), '#/customer-view/product-innerpage?hid=19&id=27');
    assert.equal(await hostLink.locator('mark').count(), 0);

    const popover = page.locator('.el-popover').filter({hasText: host.text});
    await popover.waitFor();
    assert.equal(await popover.getByRole('link', {name: host.text, exact: true}).getAttribute('href'),
        '#/customer-view/product-innerpage?hid=19&id=27');
    assert.equal(await popover.getByText('续费', {exact: true}).count(), 1);
    assert.equal(await popover.locator('mark').count(), 0);
}

async function verifyOrderActions(site, pageFor) {
    const orders = [71, 72].map(id => ({
        id, uid: client.id, username: 'Fixture order ' + id, companyname: '', hosts: [],
        amount: '¥12.50元', am: '12.50', prefix: '¥', suffix: '元',
        pay_status: {name: 'Pending payment', color: '#333'}, order_status: {name: 'Pending', color: '#333'},
    }));
    const actions = [
        {label: '核验通过', prompt: '确定核验?', endpoint: 'POST order/check', status: 200},
        {label: '取消订单', prompt: '确定取消?', endpoint: 'POST order/cancel', status: 400},
        {label: '删除订单', prompt: /该删除按钮只会删除产品记录/, endpoint: 'DELETE orders/delete', status: '200'},
    ];
    for (const [route, endpoint, commission] of [
        ['order-list', 'GET order/search', 'order/order_commission'],
        ['supplier-order-list', 'GET zjmf_finance_api/order', 'zjmf_finance_api/order_commission'],
    ]) {
        const flow = 'actions-' + route;
        const page = await pageFor(flow, true, {fixtures: {
            [endpoint]: () => ({status: 200, list: orders, count: orders.length, price_total_page: 25, price_total: 25}),
            ['POST ' + commission]: () => ({status: 200, list: []}),
            'GET order/search_page': () => ({status: 200, list: [], user: [], pay_status: {}, type: {}, gateway: []}),
            ...Object.fromEntries(actions.map(action => [
                action.endpoint, () => ({status: action.status, msg: 'Fixture action ' + action.label}),
            ])),
        }});
        await page.goto(site.url + '#/' + route);
        const rows = page.locator('.productOrder .el-table__body-wrapper .el-table__row');
        await rows.nth(1).waitFor();
        const selected = rows.first().locator('label.el-checkbox');
        const dialog = page.locator('.el-message-box');
        const actionCalls = () => site.calls.filter(call => call.flow === flow &&
            actions.some(action => action.endpoint === call.endpoint));
        for (const [index, action] of actions.entries()) {
            const button = page.getByRole('button', {name: action.label, exact: true});
            await button.click();
            await page.getByText('请选择要操作的数据', {exact: true}).last().waitFor();
            assert.equal(await dialog.isVisible(), false);
            assert.equal(actionCalls().length, index);

            await selected.click();
            await button.click();
            await dialog.getByText(action.prompt).waitFor();
            await dialog.getByRole('button', {name: '取消', exact: true}).click();
            await dialog.waitFor({state: 'hidden'});
            assert.equal(actionCalls().length, index);

            const start = site.calls.length;
            await button.click();
            await dialog.getByRole('button', {name: '确定', exact: true}).click();
            const message = page.getByText('Fixture action ' + action.label, {exact: true});
            await message.waitFor();
            const resultClass = action.status === 200 ? 'success' : 'warning';
            assert.equal(await page.locator('.el-message--' + resultClass).getByText('Fixture action ' + action.label, {exact: true}).count(), 1);
            const call = oneCall(site, action.endpoint, start);
            if (action.endpoint.startsWith('POST')) {
                assert.deepEqual(call.body, {ids: [71]});
            } else {
                assert.equal(call.query['ids[]'], '71');
                assert.equal(call.body, '');
            }
            if (action.status === 200) {
                await rows.nth(1).waitFor();
                oneCall(site, endpoint, start);
            } else {
                assert.equal(site.calls.slice(start).filter(call => call.endpoint === endpoint).length, 0);
                await selected.click();
            }
            assert.equal(await button.evaluate(element => element.classList.contains('is-loading')), false);
        }
    }
}

async function verifySalesFilters(site, pageFor) {
    const endpoint = 'POST sale/sale_records';
    const result = (label, type = [{label: 'Fixture transaction', name: 'fixture'}]) => ({
        status: 200,
        record: [{
            username: {text: label, to: {path: '/customer-view/abstract', query: {id: client.id}}},
            name: {text: 'Fixture sales product', to: {path: '/customer-view/product-innerpage', query: {id: client.id, hid: 19}}},
            invoice_id: 35, amount: 20, refound: '', batesamount: 0, child: [],
        }],
        total: 150, type, this_month_commission_total: 0, this_month_sale_total: 20,
        last: {turnover: 0, bates: 0}, now_ladder: {bates: 0, turnover: 0, suffix: '元'},
    });
    let requestNumber = 0;
    const page = await pageFor('sales-filters', true, {
        storage: {limit: '10'},
        fixtures: {
            'GET sale/sale_users': () => ({status: 200, is_sale: 1, all_sale: 1, list: [
                {id: 7, user_nickname: 'Fixture first salesperson'},
                {id: 8, user_nickname: 'Fixture second salesperson'},
            ]}),
            'GET sale/sale_statistics': () => ({status: 200, today: {}, week: {}, month: {}, last_month: {}, array: {Today: {total: 20, ordercount: 1}}}),
            'GET sale/get_timetype': () => ok({time_type: [{name: 'Fixture recent month', nextduedate: 1}]}),
            [endpoint]: ({body}) => {
                const label = 'Fixture sales result ' + ++requestNumber;
                return body.pname === 'Rejected product'
                    ? {status: '200', msg: 'Fixture sales search rejected'}
                    : result(label);
            },
        },
    });
    await page.goto(site.url + '#/sales-statistics');
    const resultLabel = number => page.getByRole('link', {name: 'Fixture sales result ' + number, exact: true});
    await resultLabel(1).waitFor();
    const sales = page.locator('.sales');
    const field = sales.getByPlaceholder('请选择条件', {exact: true});
    const search = sales.getByPlaceholder('请搜索...', {exact: true});
    async function choose(input, name) {
        await input.click();
        await page.locator('.el-select-dropdown:visible').getByText(name, {exact: true}).click();
    }
    async function check(action, body, failure = false) {
        const start = site.calls.length;
        const next = requestNumber + 1;
        await action();
        if (failure) {
            await page.getByText('Fixture sales search rejected', {exact: true}).waitFor();
            await resultLabel(next - 1).waitFor();
        } else {
            await resultLabel(next).waitFor();
        }
        assert.deepEqual(oneCall(site, endpoint, start).body, body);
    }
    const firstPage = {id: 8, page: 1, limit: 10};
    await check(() => choose(sales.locator('.el-select').first().locator('input'), 'Fixture second salesperson'), {...firstPage, start_time: []});
    await check(() => search.fill('Unscoped search'), firstPage);
    await check(() => choose(field, '姓名'), {...firstPage, name: ''});
    await check(async () => {
        await page.clock.install();
        await page.clock.pauseAt(new Date(Date.now() + 1000));
        const before = requestNumber;
        await search.fill('Fi');
        await page.clock.runFor(150);
        await search.fill('Fixture name');
        await page.clock.runFor(199);
        assert.equal(requestNumber, before);
        await page.clock.runFor(1);
        await page.clock.resume();
    }, {...firstPage, name: 'Fixture name'});
    await check(() => search.fill(''), {...firstPage, name: ''});
    await choose(field, '商品');
    await check(() => search.fill('Rejected product'), {...firstPage, pname: 'Rejected product'}, true);
    await check(() => search.fill('Fixture product'), {...firstPage, pname: 'Fixture product'});
    await check(() => choose(field, '类型'), {...firstPage, pname: 'Fixture product'});
    await sales.getByPlaceholder('请选择类型', {exact: true}).waitFor();
}

module.exports = {verifySalesLabels, verifyOrderActions, verifySalesFilters};
