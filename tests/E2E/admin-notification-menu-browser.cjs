const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const {parseArgs} = require('node:util');
const {chromium} = require('../../resources/admin/node_modules/playwright');
const {createApplication} = require('./support/application.cjs');
const {observe} = require('./support/browser-guard.cjs');

const flatten = rows => (rows || []).flatMap(row => [row, ...flatten(row.list)]);
const botRows = rows => flatten(rows).filter(row => ['/bot-channels', '/bot-deliveries'].includes(row.url));
const menuResponse = response => /\/admin\/system\/systemauthrulelanguage$/i.test(new URL(response.url()).pathname);
function menuTrail(rows, url, prefix = []) {
    for (const row of rows) {
        const next = [...prefix, row];
        if (row.url === url) return next;
        const found = menuTrail(row.list || [], url, next);
        if (found) return found;
    }
    return null;
}

async function main() {
    const {values} = parseArgs({options: {candidate: {type: 'string'}, output: {type: 'string'}}});
    const output = path.resolve(values.output || 'output/playwright/admin-notification-menu-' + Date.now());
    fs.mkdirSync(output, {recursive: true});assert.equal(fs.readdirSync(output).length, 0);
    const save = (name, value) => fs.writeFileSync(path.join(output, name + '.json'), JSON.stringify(value, null, 2));
    const app = await createApplication({candidate: values.candidate, output, frontend: true});
    const phases = [];
    let browser, page, guard;
    try {
        const fixture = await app.scenario('menus', {step: 'seed', password: app.password});
        save('fixture', fixture);
        browser = await chromium.launch({executablePath: process.env.PLAYWRIGHT_CHROMIUM_EXECUTABLE});
        const context = await browser.newContext({viewport: {width: 1440, height: 1100}});
        guard = observe(context, app.url);await guard.install();
        await context.addInitScript(() => {
            if (!/^https?:$/.test(location.protocol)) return;
            localStorage.setItem('zjmf_lang_type', 'CN');localStorage.setItem('zjmf_lang_file_name', 'zh');
        });
        page = await context.newPage();page.setDefaultTimeout(15000);
        const mark = name => {phases.push(name);guard.step(name);};
        const login = async (target, username) => {
            await target.goto(app.url + '/admin/#/login');
            await target.locator('input').first().fill(username);
            await target.locator('input[type=password]').fill(app.password);
            const response = target.waitForResponse(response => new URL(response.url()).pathname === '/admin/login' && response.request().method() === 'POST');
            await target.getByRole('button', {name: '登录', exact: true}).click();
            const body = await (await response).json();assert.equal(body.status, 200);
            await target.waitForURL(url => !url.hash.includes('/login'));
        };
        const latestMenu = async target => {
            const result = await target.evaluate(async () => {
                const response = await fetch('/admin/system/systemAuthRuleLanguage?languagesys=CN', {headers: {Accept: 'application/json'}});
                return {http: response.status, body: await response.json()};
            });
            assert.equal(result.http, 200);assert.equal(result.body.status, 200);
            return result.body.data;
        };
        const stale = async (target, fullMenu) => target.evaluate(rows => {
            const old = rows => rows.filter(row => !['/bot-channels', '/bot-deliveries'].includes(row.url)).map(row => ({...row,
                ...(row.title === '通知渠道设置' ? {title: '短信邮件设置'} : {}), ...(row.list ? {list: old(row.list)} : {})}));
            const outdated = old(rows);
            localStorage.setItem('menuList', JSON.stringify(outdated));
            localStorage.setItem('resourcesMenuVersion', '20261205-resources-1');
            const resources = rows.find(row => Number(row.id) === 1895);
            localStorage.setItem('activeNav', JSON.stringify(resources?.list || [{id: 2110, title: '上游资源', url: '/zjmf-api'}]));
            localStorage.setItem('navIndex', '/zjmf-api');localStorage.setItem('showAside', 'true');
        }, fullMenu);
        const refreshPage = async (target, route, name) => {
            const refreshed = target.waitForResponse(menuResponse, {timeout: 10000});
            await target.goto(app.url + '/admin/?menu-regression=' + name + '#' + route);
            const body = await (await refreshed).json();
            assert.equal(body.status, 200);save(name + '-response', body);
            return body.data;
        };
        const sidebar = target => target.locator('.aside:visible');
        const assertSidebar = async (target, active) => {
            const side = sidebar(target);await side.getByText('通知渠道设置', {exact: true}).waitFor();
            await side.locator('a[href="#/bot-channels"]').waitFor({state: 'attached'});
            await side.locator('a[href="#/bot-deliveries"]').waitFor({state: 'attached'});
            if (active) await side.locator(`a[href="#${active}"] .el-menu-item.is-active`).waitFor();
        };
        const evidence = async name => {
            const state = await page.evaluate(() => Object.fromEntries(['menuList', 'activeNav', 'resourcesMenuVersion', 'navIndex']
                .map(key => [key, localStorage.getItem(key)])));
            save(name, {state, url: page.url(), sidebar: await sidebar(page).innerText().catch(() => '')});
            await page.screenshot({path: path.join(output, name + '.png'), fullPage: true});
        };

        mark('real login and latest server menu contain both robot routes');
        await login(page, fixture.admin);
        const canonical = await latestMenu(page);assert.equal(botRows(canonical).length, 2);save('canonical-menu', canonical);
        mark('obsolete menu and resource-sidebar caches refresh on direct robot navigation');
        await stale(page, canonical);
        const latest = await refreshPage(page, '/bot-channels', 'direct');assert.equal(botRows(latest).length, 2);
        await page.locator('[data-testid=bot-channels]').waitFor();await assertSidebar(page, '/bot-channels');
        await evidence('direct');

        mark('real settings menu click opens notification group and robot pages');
        await page.goto(app.url + '/admin/#/edit-person');await page.locator('[data-testid=bot-bindings]').waitFor();
        const trail = menuTrail(canonical, '/bot-channels');assert.ok(trail?.length >= 3);
        const top = page.locator('.top_navs > ul > li').filter({hasText: trail[0].title});
        const drop = top.locator('.el-submenu__title');
        if (await drop.count()) {
            await drop.hover();
            await page.locator('.el-menu--horizontal:visible a.firstlevel').filter({hasText: trail[1].title}).click();
        } else await top.locator('a.firstlevel').click();
        await sidebar(page).getByText('通知渠道设置', {exact: true}).waitFor();
        const side = sidebar(page);
        if (!await side.locator('a[href="#/bot-channels"]').isVisible()) await side.getByText('通知渠道设置', {exact: true}).click();
        await side.locator('a[href="#/bot-channels"]').click();await page.waitForURL(url => url.hash === '#/bot-channels');
        await assertSidebar(page, '/bot-channels');
        await side.locator('a[href="#/bot-deliveries"]').click();await page.waitForURL(url => url.hash === '#/bot-deliveries');
        await assertSidebar(page, '/bot-deliveries');await evidence('clicked-log');

        mark('refresh and subsequent layout entries use current menu without resurrecting old sidebar');
        await page.reload();await assertSidebar(page, '/bot-deliveries');
        await stale(page, canonical);await refreshPage(page, '/bot-deliveries', 'repeat');
        await assertSidebar(page, '/bot-deliveries');
        const cache = await page.evaluate(() => JSON.parse(localStorage.getItem('menuList')));
        assert.equal(botRows(cache).length, 2);assert.equal(flatten(cache).some(row => row.title === '短信邮件设置'), false);
        await evidence('repeat');

        mark('limited real administrator response excludes robots and replaces stale privileged cache');
        const limitedContext = await browser.newContext({viewport: {width: 1440, height: 1100}});
        const limitedGuard = observe(limitedContext, app.url);await limitedGuard.install();
        await limitedContext.addInitScript(() => {
            if (!/^https?:$/.test(location.protocol)) return;
            localStorage.setItem('zjmf_lang_type', 'CN');localStorage.setItem('zjmf_lang_file_name', 'zh');
        });
        const limited = await limitedContext.newPage();limited.setDefaultTimeout(15000);
        await login(limited, fixture.limited_admin);
        assert.equal(botRows(await latestMenu(limited)).length, 0);
        await stale(limited, canonical);
        // A former privileged menu must not survive a successful current response.
        await limited.evaluate(rows => localStorage.setItem('menuList', JSON.stringify(rows)), canonical);
        assert.equal(botRows(await refreshPage(limited, '/edit-person', 'limited')).length, 0);
        await limited.locator('[data-testid=bot-bindings]').waitFor();
        await limited.waitForFunction(() => {
            const flatten = rows => (rows || []).flatMap(row => [row, ...flatten(row.list)]);
            return !flatten(JSON.parse(localStorage.getItem('menuList') || '[]')).some(row => ['/bot-channels', '/bot-deliveries'].includes(row.url));
        });
        assert.equal(await limited.locator('a[href="#/bot-channels"]').count(), 0);
        assert.equal(await limited.locator('a[href="#/bot-deliveries"]').count(), 0);
        save('limited-cache', await limited.evaluate(() => ({menuList: localStorage.getItem('menuList'), activeNav: localStorage.getItem('activeNav')})));
        await limitedGuard.checkpoint(limited);await limitedGuard.assertClean();
        await guard.checkpoint(page);await guard.assertClean();app.assertRuntimeClean();
        save('browser', {responses: guard.responses, violations: guard.violations, limited: {responses: limitedGuard.responses, violations: limitedGuard.violations}});
        save('result', {status: 'Pass', phases, real_login: true, real_backend: true, real_mysql: true, stubbed_business_routes: false});
        console.log('PASS real administrator menu refresh, navigation, active sidebar and permission-aware cache');
    } catch (error) {
        if (page) {
            await page.screenshot({path: path.join(output, 'failure.png'), fullPage: true}).catch(() => {});
            save('failure-state', await page.evaluate(() => ({url: location.href, menu: localStorage.getItem('menuList'), active: localStorage.getItem('activeNav')})).catch(() => null));
        }
        save('result', {status: 'Fail', phases, message: error.message, stack: error.stack, violations: guard?.violations});
        if (guard) save('browser', {responses: guard.responses, violations: guard.violations});
        throw error;
    } finally {
        if (browser) await browser.close();await app.close();
    }
}
main().catch(error => {console.error(error);process.exitCode = 1;});
