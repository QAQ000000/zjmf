const assert = require('node:assert/strict');
const {navigation} = require('./menu-fixture.cjs');

async function submitLogin(page, site, username) {
    await page.goto(site.url + '#/login');
    await page.locator('.log_form').waitFor();
    await page.waitForFunction(() => localStorage.getItem('zjmf_lang_type') === 'CN');
    await page.locator('.log_form input[type="text"]').first().fill(username);
    const password = page.locator('.log_form input[type="password"]');
    await password.fill('fixture-password');
    await page.locator('.log_form .captcha input').fill('1234');
    await password.press('Enter');
    await page.locator('#monthRankChartBox canvas').waitFor();
}

async function changeLanguage(page, language, name, file) {
    await page.locator('.country-dropdown').hover();
    const option = page.locator('.el-dropdown-menu').getByText(name, {exact: true});
    const asset = page.waitForResponse(response => new URL(response.url()).pathname === '/admin/lang/' + file + '.js');
    await option.click();
    assert.equal((await asset).status(), 200);
    await page.waitForFunction(flag => window.zjmf_cw_lang?.display_flag === flag, language);
    await page.getByRole('row').filter({hasText: '2025-01'}).waitFor();
}

async function exercise({site, pageFor, frozen}) {
    const config = await pageFor('config', false);
    const configUrl = site.url + '?fixture-config=1#/login';
    if (frozen) {
        await config.goto(configUrl);
    } else {
        const [methods] = await Promise.all([
            config.waitForResponse(response => response.request().method() === 'GET' &&
                new URL(response.url()).pathname === '/admin/fixture-api/auth/methods'),
            config.goto(configUrl),
        ]);
        assert.equal(methods.status(), 200);
        await methods.body();
    }
    await config.locator('.log_form').waitFor();
    assert.equal(await config.evaluate(() => window.global), site.url + 'fixture-api');
    const injected = site.calls.filter(call => call.flow === 'config');
    assert.ok(injected.some(call => call.path === '/admin/fixture-api/login_page'));
    assert.ok(injected.every(call => call.path.startsWith('/admin/fixture-api/')));
    await config.close();

    const operator = await pageFor('operator', false, {enforceSession: true});
    await submitLogin(operator, site, 'fixture-operator');
    await operator.goto(site.url + '#/annual-statistics');
    await operator.getByRole('row').filter({hasText: '2025-01'}).waitFor();
    await operator.reload();
    await operator.getByRole('row').filter({hasText: '2025-01'}).waitFor();
    if (!frozen) {
        assert.equal(await operator.evaluate(() => localStorage.getItem('resourcesMenuVersion')), null);
    }
    const menu = await operator.evaluate(() => JSON.parse(localStorage.getItem('menuList')));
    assert.ok(menu[0].list.some(item => item.url === '/permissions-edit'));
    const languages = [
        ['US', 'English', 'en'],
        ['HK', '繁體中文', 'zh-hk'],
        ['CN', '简体中文', 'zh'],
    ];
    for (const [flag, label, file] of languages) {
        await changeLanguage(operator, flag, label, file);
    }

    await operator.locator('.user-logo').hover();
    await operator.locator('.el-dropdown-menu').getByText('退出登录', {exact: true}).click();
    await operator.locator('.log_form').waitFor();
    assert.equal(new URL(operator.url()).hash, '#/login');
    const postLogout = await operator.request.get(site.url + 'common');
    assert.equal((await postLogout.json()).status, 405);
    const sessionCalls = site.calls.filter(call => call.flow === 'operator');
    assert.deepEqual(sessionCalls.filter(call => call.endpoint === 'GET system/systemAuthRuleLanguage')
        .map(call => call.query.languagesys), frozen ? ['US', 'HK', 'CN'] : ['CN', 'CN', 'US', 'US', 'HK', 'HK', 'CN', 'CN']);
    assert.equal(sessionCalls.filter(call => call.endpoint === (frozen ? 'GET logout' : 'POST logout')).length, 1);
    await operator.close();

    const limited = await pageFor('restricted', false, {enforceSession: true});
    await submitLogin(limited, site, 'fixture-restricted');
    const restrictedMenus = await limited.evaluate(() => JSON.parse(localStorage.getItem('menuList')));
    assert.deepEqual(restrictedMenus[0].list.map(item => item.url), ['/annual-statistics']);
    const [denied] = await Promise.all([
        limited.waitForResponse(response => response.request().method() === 'GET' &&
            new URL(response.url()).pathname === '/admin/rbac/2'),
        limited.goto(site.url + '#/permissions-edit?id=2'),
    ]);
    assert.equal((await denied.json()).status, 401);
    await limited.waitForURL('**/#/forbidden');
    assert.equal(await limited.evaluate(() => localStorage.getItem('noPowerName')), 'Fixture roles');
    assert.equal(site.calls.filter(call => call.flow === 'restricted' && call.endpoint === 'GET rbac/2').length, 1);
    if (!frozen) {
        const commonResponse = await limited.request.get(site.url + 'common');
        assert.equal(commonResponse.status(), 200);
        const body = await commonResponse.json();
        assert.equal(body.status, 200);
        assert.equal(body.data.admin, 'Restricted fixture admin');
        assert.deepEqual(body.data.rule, []);
    }
    await limited.close();

    if (!frozen) {
        const recoveryFlow = 'actions-resource-menu-recovery';
        const resources = navigation([{id: 'remapped-resources', navigation: {presentation: 'dropdown'}, name: 'resources', type: 'resources', title: '资源与商店', url: '/zjmf-api', list: [
            {id: 'remapped-upstream', name: 'UpperReaches', type: 'UpperReaches', title: '上下游', url: '/zjmf-api', list: [
                {id: 2098, name: 'downstream', title: '下游', url: '/downstream'},
                {id: 2100, name: 'manual', title: '手动资源', url: '/munual-resource'},
                {id: 2110, name: 'upstream', title: '上游', url: '/zjmf-api'},
            ]},
        ]}])[0];
        const recovery = await pageFor(recoveryFlow, true, {
            storage: {menuList: JSON.stringify([{id: 1895, name: 'app-store', url: '/app-store'}])},
            fixtures: {'GET system/systemAuthRuleLanguage': () => ({status: 200, data: [...menu, resources]})},
        });
        await recovery.goto(site.url + '#/annual-statistics');
        await recovery.getByRole('row').filter({hasText: '2025-01'}).waitFor();
        await recovery.waitForFunction(() => JSON.parse(localStorage.getItem('menuList')).some(item => item.id === 'remapped-resources'));
        await recovery.locator('.top_navs').getByText('资源与商店', {exact: true}).hover();
        const upstream = recovery.locator('.menu-sub-nav').getByRole('link', {name: '上下游', exact: true});
        await upstream.waitFor();
        assert.match(await upstream.getAttribute('href'), /#\/zjmf-api$/);
        assert.equal(await recovery.getByRole('link', {name: '应用商店', exact: true}).count(), 0);
        assert.equal(await recovery.getByRole('link', {name: '国际资源', exact: true}).count(), 0);
        await recovery.reload();
        await recovery.getByRole('row').filter({hasText: '2025-01'}).waitFor();
        await recovery.locator('.top_navs').getByText('资源与商店', {exact: true}).waitFor();
        assert.equal(site.calls.filter(call => call.flow === recoveryFlow &&
            call.endpoint === 'GET system/systemAuthRuleLanguage').length, 2);
        await recovery.close();
        const sharedMenu = navigation([{id: 'shared-root', name: 'shared', type: 'shared-root', title: 'Shared sections', url: '/annual-statistics',
            navigation: {presentation: 'dropdown'}, list: [
                {id: 'shared-first', name: 'first', type: 'shared-first', title: 'First section', url: '/annual-statistics', list: [
                    {id: 'shared-first-page', title: 'First page', url: '/annual-statistics'},
                ]},
                {id: 'shared-second', name: 'second', type: 'shared-second', title: 'Second section', url: '/annual-statistics', list: [
                    {id: 'shared-second-page', title: 'Second page', url: '/annual-statistics'},
                ]},
            ]}]);
        const shared = await pageFor('shared-menu-identity', true, {
            fixtures: {'GET system/systemAuthRuleLanguage': () => ({status: 200, data: sharedMenu})},
        });
        await shared.goto(site.url + '#/annual-statistics');
        await shared.locator('.home_aside').getByText('First page', {exact: true}).waitFor();
        await shared.locator('.top_navs').getByText('Shared sections', {exact: true}).hover();
        await shared.locator('.menu-sub-nav').getByRole('link', {name: 'Second section', exact: true}).click();
        await shared.locator('.home_aside').getByText('Second page', {exact: true}).waitFor();
        assert.equal(await shared.locator('.home_aside').getByText('First page', {exact: true}).count(), 0);
        await shared.goto(site.url + '#/annual-statistics?section=second');
        await shared.locator('.home_aside').getByText('Second page', {exact: true}).waitFor();
        await shared.reload();
        await shared.locator('.home_aside').getByText('Second page', {exact: true}).waitFor();
        await shared.waitForFunction(() => JSON.parse(localStorage.getItem('activeNav'))[0]?.id === 'shared-second-page');
        await shared.close();
    }

    return {
        roles: {
            operator: menu[0].list.map(item => item.url),
            restricted: restrictedMenus[0].list.map(item => item.url),
        },
        languages: languages.map(([flag]) => flag),
        config: injected.map(call => call.path).sort(),
    };
}

module.exports = {exercise};
