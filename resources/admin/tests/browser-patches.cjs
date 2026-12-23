const assert = require('node:assert/strict');

const ok = data => ({status: 200, data});
const currencies = [
    {code: 'CNY', prefix: '¥', suffix: '元'},
    {code: 'USD', prefix: '$', suffix: 'USD'},
];
const customer = {id: 71, username: 'Fixture DCIM customer', companyname: 'Fixture company', activation: 0};
const host = {id: 83, name: 'Fixture server', domainstatus: {name: 'Active', color: ''}};
const hostToken = 'fixture a+b/?#&%中';
const consoleConnection = {password: 'fixture-console-password', url: 'wss://console.invalid/', host_token: hostToken};
const generalConfig = {
    seo_title: 'Cloud hosting', seo_desc: 'Cloud & hosting', seo_keywords: 'cloud,hosting',
    company_name: 'Fixture brand', domain: 'https://billing.invalid', system_url: 'https://website.invalid',
    language: 'chinese', allow_user_language: '1', per_page_limit: '50', credit_limit: '1',
    allow_custom_clients_id: '0', custom_clients_id_start: '1000', cancellation_time: 60,
    home_ip_check: '0', admin_ip_check: '0', main_tenance_mode: '0',
    main_tenance_mode_message: 'Fixture maintenance', main_tenance_mode_url: 'https://status.invalid',
};

const fixtures = {
    'GET report/get_base_module': () => ok([
        {id: 4, name: 'trade', sort: 1, enable: 1},
        {id: 7, name: 'sales_ranking', sort: 2, enable: 1},
        {id: 10, name: 'staff_sales_ranking', sort: 3, enable: 0},
    ]),
    'GET report/base_info': () => ok({
        install_version: '3.5.8', last_version: '3.5.8', diff_run_time: 0,
        modules: {sales_ranking: [{total_amount: '12.50', name: 'Fixture sale'}]},
    }),
    'POST aff/affiwithdraw_record': () => ({
        status: 200, total: 151,
        data: [{id: 7, username: 'Fixture affiliate', user_nickname: 'Fixture operator', num: '23.50', status: 2}],
    }),
    'GET forward_client': ({query}) => {
        const currency = currencies.find(entry => entry.code === query.currency) ?? currencies[0];
        return {
            status: 200, currencies, currency_code: currency.code,
            data: [{id: 17, username: 'Fixture ranking ' + currency.code, income_sum: 125,
                expense_sum: 25, last: 100, prefix: currency.prefix, suffix: currency.suffix}],
        };
    },
    'GET get_user': () => ok(customer),
    'GET clients_services': () => ok({
        info_msg: '', product: {api_type: 'normal', config_option1: ''},
        host_data: {domainstatus: 'Active', billingcycle: 'free', productid: 1, dcimid: 34,
            product_type: 'dcim', os_url: 'none', domain: 'fixture-server.invalid',
            assignedips: [], dedicatedip: '192.0.2.83', nextduedate: 0, regdate: 1700000000},
        hostid: host.id, host_list: [host], billing_cycle: [], domain_status_list: [],
        custom_field: [], custom_field_value: {}, config_array: [], server_list: [], module_button: [], credit: 0,
        dcim: {auth: {vnc: 'on'}},
    }),
    'GET common/get_product_list': () => ({status: 200, client_groups: []}),
    'GET common/get_promo_code': () => ({status: 200, promo_code: {}}),
    'GET common/get_getways': () => ({status: 200, gateway: []}),
    'GET common/host_list': () => ({status: 200, host_list: [host]}),
    'POST dcim/refresh_power_status': () => ok({power: 'on'}),
    'GET dcim/resintall_status': () => ok({}),
    'POST dcim/novnc': () => ok(consoleConnection),
    'GET dcim/novnc': ({query}) => ok(query),
    'POST config_general/getConfigOption': () => ok({
        language: {lang_file_config: [{display_name: '简体中文', display_lang: 'chinese', display_flag: 'CN'}]},
        second_verify_home: {home_type: [], home_action: [], home_action_user: []},
        second_verify_admin: {admin_action: [{name: 'second_verify_set', name_zh: 'Fixture settings verification'}]},
    }),
    'POST config_general/getConfig': ({body}) => {
        if (Array.isArray(body.param) && body.param.every(key => Object.hasOwn(generalConfig, key))) {
            return ok(Object.fromEntries(body.param.map(key => [key, generalConfig[key]])));
        }
        return ok({
            second_verify_home: '0', second_verify_action_home_type: '', second_verify_action_home: '',
            second_verify_admin: '1', second_verify_action_admin: 'second_verify_set',
        });
    },
    'POST config_general/newGeneral': () => ({status: 200, msg: 'Fixture settings saved'}),
    'POST second_verify_send': () => ({status: 200, msg: 'Fixture code sent'}),
};

async function homePage(page, site, stylesheet) {
    await page.goto(site.url + '#/home-page');
    const ranking = page.locator('#monthRankChartBox');
    await ranking.locator('canvas').waitFor();
    const cards = page.locator('.content-module-trade');
    await cards.first().locator('img').waitFor();
    assert.equal(await cards.count(), 2, 'the disabled staff card is absent');
    assert.equal(await page.locator('#monthStaffRankChartBox').count(), 0);
    const initialWidth = await ranking.locator('canvas').evaluate(canvas => canvas.width);
    await page.setViewportSize({width: 1350, height: 900});
    await page.waitForFunction(width => document.querySelector('#monthRankChartBox canvas').width !== width, initialWidth);
    return {cards: await cards.count(), style: await stylesheet(ranking, ['height', 'display', 'position'])};
}

async function generalSettings(page, site, stylesheet, frozen) {
    const previousCalls = site.calls.length;
    await page.goto(site.url + '#/general-settings/general');
    const brand = page.locator('#pane-1 input').first();
    await page.waitForFunction(() => document.querySelector('#pane-1 input')?.value === 'Fixture brand');
    const labels = ['基础信息', '本地化', '显示设置', '基础安全', '维护模式'];
    if (!frozen) {
        assert.equal(await page.getByRole('tab', {name: 'Debug调试', exact: true}).count(), 0);
        assert.equal(await page.locator('#pane-6').count(), 0);
    }
    const seo = {seo_title: '自定义首页标题', seo_desc: '云服务 & 托管', seo_keywords: ''};
    if (!frozen) {
        const fields = page.locator('#pane-1 input, #pane-1 textarea');
        for (const [index, key] of Object.keys(seo).entries()) {
            const field = fields.nth(index + 1);
            assert.equal(await field.inputValue(), generalConfig[key]);
            await field.fill(seo[key]);
        }
    }
    await brand.fill('Fixture changed brand');
    await page.getByRole('button', {name: '保存更改', exact: true}).click();
    await page.getByText('Fixture settings saved', {exact: true}).waitFor();
    for (const label of labels) {
        await page.getByRole('tab', {name: label, exact: true}).click();
    }
    const calls = site.calls.slice(previousCalls);
    const saves = calls.filter(call => call.endpoint === 'POST config_general/newGeneral').map(call => call.body);
    const basic = {company_name: 'Fixture changed brand', domain: generalConfig.domain, system_url: generalConfig.system_url};
    assert.deepEqual(saves, [frozen ? basic : {...basic, ...seo}]);
    assert.equal(calls.filter(call => call.endpoint.endsWith(' config_general/debugmodel')).length, 0);
    const shared = saves.map(({company_name, domain, system_url}) => ({company_name, domain, system_url}));
    return {saves: shared, labels, style: await stylesheet(page.locator('.general .el-tabs__content'), ['paddingBottom'])};
}

async function withdrawal(page, site, stylesheet, frozen) {
    const previousCalls = site.calls.length;
    await page.goto(site.url + '#/customer-withdrawal?searchObj&page=3&limit=25&order=id&sort=desc');
    const promotion = page.locator('#pane-promotion');
    const row = promotion.getByRole('row').filter({hasText: 'Fixture affiliate'});
    await row.waitFor();
    assert.match(await row.innerText(), /23\.50/);
    const sizeChange = page.waitForResponse(response =>
        new URL(response.url()).pathname === '/admin/aff/affiwithdraw_record'
    );
    await promotion.locator('.el-pagination__sizes input').click();
    await page.getByRole('listitem').filter({hasText: /50.*条.*页/}).filter({visible: true}).click();
    await sizeChange;
    const requests = site.calls.slice(previousCalls).filter(({endpoint}) => endpoint === 'POST aff/affiwithdraw_record');
    assert.equal(requests[0].body.page, 3);
    assert.equal(requests[0].body.limit, 25);
    assert.equal(requests.at(-1).body.page, 1);
    assert.equal(requests.at(-1).body.limit, 50);

    if (!frozen) {
        assert.equal(await page.getByRole('tab', {name: '收益提现'}).count(), 0);
        assert.equal(await page.locator('#pane-profit').count(), 0);
    }
    assert.equal(site.calls.slice(previousCalls).filter(call => call.endpoint.endsWith(' withdraw/withdraw')).length, 0);
    return {
        promotion: requests.filter(({body}) => body.page === 3 || body.limit === 50)
            .map(({body}) => ({page: body.page, limit: body.limit})),
        style: await stylesheet(promotion, ['display']),
    };
}

async function revenue(page, site, stylesheet) {
    const previousCalls = site.calls.length;
    let release;
    const pending = new Promise(resolve => { release = resolve; });
    await page.route(url => url.pathname === '/admin/forward_client' && url.searchParams.get('currency') === 'USD',
        async route => { await pending; await route.fallback(); });
    try {
        await page.goto(site.url + '#/revenue-ranking');
        const original = page.getByRole('row').filter({hasText: 'Fixture ranking CNY'});
        await original.waitFor();
        assert.match(await original.innerText(), /¥125元/);
        await page.locator('.home_main .el-select input').click();
        await page.getByText('USD $ USD', {exact: true}).filter({visible: true}).click();
        await page.locator('.el-table__empty-text .el-icon-loading').waitFor();
        assert.equal(await original.count(), 0, 'old currency rows disappear before the request finishes');
        release();
        const converted = page.getByRole('row').filter({hasText: 'Fixture ranking USD'});
        await converted.waitFor();
        const row = await converted.innerText();
        assert.match(row, /\$125USD/);
        const requests = site.calls.slice(previousCalls).filter(call => call.endpoint === 'GET forward_client');
        assert.deepEqual(requests.map(call => call.query.currency ?? null), [null, 'USD']);
        return {row, currencyRequests: requests.map(call => call.query.currency ?? null),
            style: await stylesheet(converted, ['display', 'color'])};
    } finally {
        release();
    }
}

async function vnc(page, site) {
    const previousCalls = site.calls.length;
    // Exercise the console from an already opened customer record.
    await page.addInitScript(record => {
        sessionStorage.setItem('FLAGINFO', JSON.stringify(record));
        sessionStorage.setItem('USERINNERID', String(record.id));
        sessionStorage.setItem('USERINNER', JSON.stringify({
            customerStr: '#' + record.id + '-' + record.username, currencyId: 1,
            developer: false, showPromanPlan: false,
        }));
    }, customer);
    await page.goto(site.url + '#/customer-view/product-innerpage?id=71&hid=83');
    const button = page.getByRole('button', {name: 'vnc', exact: true});
    await button.waitFor();
    const opened = page.waitForEvent('popup');
    await button.click();
    const popup = await opened;
    try {
        await popup.waitForLoadState('domcontentloaded');
        const url = new URL(popup.url());
        assert.equal(url.pathname, '/admin/dcim/novnc');
        assert.equal(url.searchParams.get('password'), consoleConnection.password);
        assert.equal(url.searchParams.get('url'), consoleConnection.url);
        assert.equal(url.searchParams.get('host_token'), hostToken);
        const requests = site.calls.slice(previousCalls).filter(call => call.endpoint.endsWith(' dcim/novnc'));
        assert.deepEqual(requests.map(call => call.endpoint), ['POST dcim/novnc', 'GET dcim/novnc']);
        assert.equal(requests[0].body.id, host.id);
        assert.equal(requests[1].query.host_token, hostToken);
        const target = await popup.evaluate(() => window.name);
        assert.equal(target, 'QRcodeWin' + host.id);
        return {endpoint: url.pathname, query: Object.fromEntries(url.searchParams),
            requestedHost: requests[0].body.id, target};
    } finally {
        await popup.close();
    }
}

async function twiceConfirm(page, site, _stylesheet, frozen) {
    const previousCalls = site.calls.length;
    await page.route(url => url.pathname === '/admin/common', async route => {
        const response = await route.fetch();
        const payload = await response.json();
        payload.data.second_verify_admin = 1;
        payload.data.second_verify_action_admin = ['second_verify_set'];
        await route.fulfill({response, json: payload});
    });
    await page.goto(site.url + '#/twice-confirm');
    const homeSwitch = page.locator('#pane-1 .el-switch');
    const save = page.locator('.bottomOperationAdd button').first();
    const dialog = page.getByRole('dialog', {name: '二次验证'});
    await homeSwitch.locator('.el-switch__core').waitFor();
    await homeSwitch.click();
    await page.locator('#pane-1 .el-switch.is-checked').waitFor();
    await save.click();
    await dialog.waitFor();
    assert.ok(!site.calls.slice(previousCalls).some(call => call.endpoint === 'POST config_general/newGeneral'));
    await dialog.getByRole('button', {name: '获取验证码'}).click();
    await page.getByText('Fixture code sent', {exact: true}).waitFor();

    async function submit(code) {
        const refreshed = page.waitForResponse(response => new URL(response.url()).pathname === '/admin/common');
        await dialog.getByPlaceholder('请输入验证码').fill(code);
        await dialog.getByRole('button', {name: '确定', exact: true}).click();
        await page.getByText('Fixture settings saved', {exact: true}).last().waitFor();
        await refreshed;
        if (await dialog.isVisible()) await dialog.locator('.el-dialog__headerbtn').click();
        await dialog.waitFor({state: 'hidden'});
    }

    await submit('123456');
    await page.getByRole('tab', {name: '后台二次验证开启'}).click();
    const adminSwitch = page.locator('#pane-2 .el-switch');
    await page.locator('#pane-2 .el-switch.is-checked').waitFor();
    await adminSwitch.click();
    await save.click();
    await dialog.waitFor();
    await submit('654321');

    const calls = site.calls.slice(previousCalls);
    const saves = calls.filter(call => call.endpoint === 'POST config_general/newGeneral').map(call => call.body);
    assert.equal(saves.length, 2);
    assert.deepEqual(saves.map(({code, second_verify_home, second_verify_admin}) => [code, second_verify_home, second_verify_admin]), [
        ['123456', '1', undefined], ['654321', undefined, '0'],
    ]);
    const codes = calls.filter(call => call.endpoint === 'POST second_verify_send').map(call => call.body);
    assert.deepEqual(codes.map(({action}) => action), ['second_verify_set']);
    assert.ok(calls.filter(call => call.endpoint === (frozen ? 'GET common' : 'POST common')).length >= 3, 'the configuration refreshes after each save');
    return {saves, codes};
}

async function exercise({site, pageFor, stylesheet, frozen}) {
    const result = {};
    for (const flow of [homePage, generalSettings, withdrawal, revenue, vnc, twiceConfirm]) {
        const page = await pageFor(flow.name, true);
        try {
            result[flow.name] = await flow(page, site, stylesheet, frozen);
        } finally {
            await page.close();
        }
    }
    return result;
}

module.exports = {fixtures, exercise};
