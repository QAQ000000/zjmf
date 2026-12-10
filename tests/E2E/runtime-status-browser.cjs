const assert = require('node:assert/strict');
const fs = require('node:fs');
const os = require('node:os');
const path = require('node:path');
const {spawn} = require('node:child_process');
const {once} = require('node:events');
const {setTimeout: delay} = require('node:timers/promises');
const {chromium} = require('../../resources/admin/node_modules/playwright');
const {createApplication} = require('./support/application.cjs');
const {observe} = require('./support/browser-guard.cjs');

function menuTrail(rows, url) {
    for (const row of rows || []) {
        if (row.url === url) return [row.title];
        const child = menuTrail(row.list, url);
        if (child) return [row.title, ...child];
    }
}

async function run() {
    const output = path.resolve('output/playwright/runtime-status-' + Date.now());
    fs.mkdirSync(output, {recursive: true});
    const redisDir = fs.mkdtempSync(path.join(os.tmpdir(), 'zjmf-status-redis-'));
    const socket = path.join(redisDir, 'redis.sock');
    const redis = spawn(process.env.ZJMF_TEST_REDIS_SERVER || 'redis-server',
        ['--port', '0', '--unixsocket', socket, '--unixsocketperm', '700', '--dir', redisDir, '--save', '', '--appendonly', 'no'],
        {stdio: 'ignore'});
    const redisClosed = once(redis, 'close').catch(() => {});
    let browser;
    let app;
    try {
        for (let attempt = 0; attempt < 100 && !fs.existsSync(socket); attempt++) await delay(50);
        assert.ok(fs.existsSync(socket), 'Disposable Redis socket did not start');
        app = await createApplication({candidate: process.env.ZJMF_RUNTIME_CANDIDATE, output,
            frontend: true, cacheRedisSocket: socket});
        browser = await chromium.launch();
        const context = await browser.newContext({viewport: {width: 1440, height: 1000}});
        const guard = observe(context, app.url);
        await guard.install();
        await context.addInitScript(() => {
            if (/^https?:$/.test(location.protocol)) {
                localStorage.setItem('zjmf_lang_type', 'CN');
                localStorage.setItem('zjmf_lang_file_name', 'zh');
            }
        });
        const page = await context.newPage();
        await page.goto(app.url + '/admin/#/login');
        await page.locator('input').first().fill('codex-e2e-admin');
        await page.locator('input[type=password]').first().fill(app.password);
        await page.getByRole('button', {name: '登录', exact: true}).click();
        await page.waitForURL(url => !url.hash.includes('/login'));
        await page.waitForLoadState('networkidle');
        const menu = await page.evaluate(() => JSON.parse(localStorage.getItem('menuList')));
        const trail = menuTrail(menu, '/runtime-status');
        assert.deepEqual(trail?.slice(-2), ['系统相关', '缓存与运行状态']);

        const top = page.locator('.top_navs > ul > li').filter({hasText: trail[0]});
        if (await top.locator('.el-submenu__title').count()) {
            await top.locator('.el-submenu__title').hover();
            await page.locator('.el-menu--horizontal:visible a.firstlevel').filter({hasText: trail[1]}).click();
        } else {
            await top.locator('a.firstlevel').click();
        }
        const sidebar = page.locator('.aside:visible');
        const link = sidebar.locator('a[href="#/runtime-status"]');
        if (!await link.isVisible()) await sidebar.getByText('系统相关', {exact: true}).click();
        await link.click();
        await page.waitForURL(url => url.hash === '#/runtime-status');
        await page.getByText('已连接', {exact: true}).waitFor();
        await page.getByText('OPcache（当前节点）', {exact: true}).waitFor();

        const refresh = page.getByRole('button', {name: '刷新站点缓存', exact: true});
        await refresh.click();
        const dialog = page.getByRole('dialog');
        await dialog.getByRole('button', {name: '取消', exact: true}).click();
        await refresh.click();
        const [submitted, reloaded] = await Promise.all([
            page.waitForResponse(response => new URL(response.url()).pathname === '/admin/system/refresh-site-cache'),
            page.waitForResponse(response => new URL(response.url()).pathname === '/admin/system/runtime-status'),
            dialog.getByRole('button', {name: '确定', exact: true}).click(),
        ]);
        assert.equal((await submitted.json()).status, 200);
        assert.equal((await reloaded.json()).data.redis.status, 'connected');
        await page.getByText('站点缓存已刷新', {exact: true}).waitFor();
        await page.getByRole('region', {name: '缓存与运行状态'}).locator('.el-loading-mask').waitFor({state: 'hidden'});
        await guard.checkpoint(page);
        await guard.assertClean();
        app.assertRuntimeClean();
        await page.screenshot({path: path.join(output, 'runtime-status.png')});
        console.log('Pass: real login, settings menu, Redis status, confirmation and refresh');
    } finally {
        await browser?.close();
        await app?.close();
        redis.kill();
        await redisClosed;
        fs.rmSync(redisDir, {recursive: true, force: true});
    }
}

run().catch(error => {
    console.error(error);
    process.exitCode = 1;
});
