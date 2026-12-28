'use strict';

const assert = require('node:assert/strict');

module.exports = async function verifyPromotions({site, pageFor, fixtures, chooseCustomer, productName}) {
    const flow = 'add-order-promotions';
    const codes = ['SAVE', 'HALF'];
    const pending = Promise.withResolvers();
    let rejectNext = true;
    const page = await pageFor(flow, true, {fixtures: {
        ...fixtures,
        'GET common/get_promo_code': () => ({status: 200, promo_code: {
            discounts: codes.map((code, id) => ({id: id + 1, code, promo_desc: code})),
        }}),
        'POST get_total': async args => {
            const {body} = args;
            if (body.code === 'SAVE') await pending.promise;
            if (body.code === 'HALF' && rejectNext) {
                rejectNext = false;
                return {status: 400, msg: 'Fixture quote unavailable'};
            }
            const quote = fixtures['POST get_total'](args);
            if (body['price_override[0]'] === '0') {
                quote.total = quote.subtotal = quote.products[0].product_price = '0.00';
            } else if (body.code) {
                quote.discount = body.code === 'SAVE' ? '2.50' : '6.25';
                quote.total = body.code === 'SAVE' ? '10.00' : '6.25';
            }
            return quote;
        },
    }});
    await page.goto(site.url + '#/add-order');
    await chooseCustomer(page);
    await page.getByPlaceholder('请选择产品/服务', {exact: true}).click();
    await page.locator('.el-select-dropdown__item:visible').getByText(productName, {exact: true}).click();
    const submit = page.getByRole('button', {name: '提交订单', exact: true});
    const total = text => page.locator('h3.total').filter({hasText: text}).waitFor();
    const select = page.locator('.el-select').filter({has: page.getByPlaceholder('请选择优惠码', {exact: true})});
    const choose = async code => {
        await select.click();
        await page.locator('.el-select-dropdown__item:visible').getByText(code, {exact: true}).click();
    };
    const calls = endpoint => site.calls.filter(call => call.flow === flow && call.endpoint === endpoint);
    await total('¥12.50');
    assert.deepEqual(await page.locator('.order-info .el-checkbox__label').allInnerTexts(), ['生成账单']);
    try {
        await choose('SAVE');
        await total('—');
        assert.ok(await submit.isDisabled());
        assert.equal(await page.getByRole('button', {name: '重新报价'}).count(), 0);
    } finally {
        pending.resolve();
    }
    await total('¥10.00');
    await choose('HALF');
    await page.getByText('Fixture quote unavailable', {exact: true}).waitFor();
    await total('—');
    assert.ok(await submit.isDisabled());
    assert.equal(calls('POST order/create').length, 0);
    await page.getByRole('button', {name: '重新报价'}).click();
    await total('¥6.25');
    await select.hover();
    await select.locator('.el-icon-circle-close').click();
    await total('¥12.50');
    await choose('SAVE');
    await total('¥10.00');
    const override = page.getByPlaceholder('请输入内部价格', {exact: true}).first();
    await override.fill('0');
    await override.press('Tab');
    await total('¥0.00');
    await page.getByText('已设置首付价，优惠码不适用于此产品。', {exact: true}).waitFor();
    const saved = page.waitForResponse(response => new URL(response.url()).pathname === '/admin/order/create');
    await submit.click();
    await saved;
    assert.deepEqual(calls('POST get_total').map(call => call.body.code),
        [undefined, 'SAVE', 'HALF', 'HALF', '', 'SAVE', 'SAVE']);
    const orders = calls('POST order/create');
    assert.equal(orders.length, 1);
    const [{body}] = orders;
    assert.equal(body.promo_code, 'SAVE');
    assert.equal(body.ops[0].interior_price, 0);
    assert.equal(body.admingenerateinvoice, 1);
    for (const field of ['adminorderconf', 'adminsendinvoice']) assert.ok(!Object.hasOwn(body, field));
};
