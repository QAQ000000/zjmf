const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const {chromium} = require('../../resources/admin/node_modules/playwright');
const {createApplication} = require('./support/application.cjs');
const {observe} = require('./support/browser-guard.cjs');

const api = '/admin/system/agent-integration';
const route = '/agent-integration';

function menuTrail(rows) {
    for (const row of rows || []) {
        if (row.url === route) return [row.title];
        const trail = menuTrail(row.list);
        if (trail) return [row.title, ...trail];
    }
}

async function openSettings(page) {
    const menu = await page.evaluate(() => JSON.parse(localStorage.getItem('menuList')));
    const trail = menuTrail(menu);
    assert.deepEqual(trail?.slice(-2), ['系统相关', 'Agent 接入']);
    const top = page.locator('.top_navs > ul > li').filter({hasText: trail[0]});
    if (await top.locator('.el-submenu__title').count()) {
        await top.locator('.el-submenu__title').hover();
        await page.locator('.el-menu--horizontal:visible a.firstlevel').filter({hasText: trail[1]}).click();
    } else {
        await top.locator('a.firstlevel').click();
    }
    const sidebar = page.locator('.aside:visible');
    const link = sidebar.locator('a[href="#' + route + '"]');
    if (!await link.isVisible()) await sidebar.getByText('系统相关', {exact: true}).click();
    await link.click();
    await page.waitForURL(url => url.hash === '#' + route);
}

async function choose(page, id, label) {
    await page.getByTestId(id).click();
    await page.locator('.el-select-dropdown:visible .el-select-dropdown__item').getByText(label, {exact: true}).click();
}

async function listClients(origin, token) {
    const headers = {Authorization: `Bearer ${token}`, 'Content-Type': 'application/json',
        Accept: 'application/json, text/event-stream', 'MCP-Protocol-Version': '2025-11-25'};
    return fetch(origin + '/api/agent-mcp/v1', {method: 'POST', headers, body: JSON.stringify({
        jsonrpc: '2.0', id: 1, method: 'tools/call', params: {name: 'list_clients', arguments: {per_page: 1}},
    })});
}

async function run() {
    const output = path.resolve(process.env.AGENT_E2E_OUTPUT || 'output/playwright/agent-integration-' + Date.now());
    fs.mkdirSync(output, {recursive: true});
    const app = await createApplication({candidate: process.env.AGENT_E2E_CANDIDATE, output, frontend: true, emptyBusiness: true});
    let browser;
    try {
        browser = await chromium.launch({executablePath: process.env.PLAYWRIGHT_CHROMIUM_EXECUTABLE});
        const context = await browser.newContext({viewport: {width: 1440, height: 1000}});
        await context.grantPermissions(['clipboard-read', 'clipboard-write'], {origin: app.url});
        const guard = observe(context, app.url);
        await guard.install();
        await context.addInitScript(origin => {
            if (location.origin !== origin) return;
            localStorage.setItem('zjmf_lang_type', 'CN');
            localStorage.setItem('zjmf_lang_file_name', 'zh');
        }, app.url);
        const page = await context.newPage();
        const waitFor = (method, endpoint) => page.waitForResponse(response =>
            response.request().method() === method && new URL(response.url()).pathname === api + endpoint);
        const button = (name, parent = page) => parent.getByRole('button', {name, exact: true});
        const clipboard = () => page.evaluate(() => navigator.clipboard.readText());
        await page.goto(app.url + '/admin/#/login');
        await page.locator('input').first().fill('codex-e2e-admin');
        await page.locator('input[type=password]').first().fill(app.password);
        await button('登录').click();
        await page.waitForURL(url => !url.hash.includes('/login'));
        await page.waitForLoadState('networkidle');

        const [initial] = await Promise.all([waitFor('GET', ''), openSettings(page)]);
        const {data: settings} = await initial.json();
        assert.equal(settings.enabled, false);
        assert.deepEqual(settings.tokens, []);
        const toggle = page.getByTestId('agent-enabled');
        const [enabled] = await Promise.all([waitFor('PUT', '/enabled'), toggle.click()]);
        assert.equal((await enabled.json()).status, 200);
        await button('创建 Token').click();
        await page.getByTestId('agent-token-name').fill('巡检 Agent');
        await choose(page, 'agent-token-owner', settings.admins[0].name);
        await page.getByTestId('agent-token-ips').fill('127.0.0.1\n::1');
        await choose(page, 'agent-token-tools', settings.tools.find(tool => tool.id === 'list_clients').label);
        await page.getByRole('dialog', {name: '创建 Token'}).getByText('名称', {exact: true}).click();
        const [created, refreshed] = await Promise.all([waitFor('POST', '/tokens'), waitFor('GET', ''), button('保存').click()]);
        assert.equal((await created.json()).status, 200);
        const {data: refreshedSettings} = await refreshed.json();
        const [token] = refreshedSettings.tokens;
        assert.equal(token.name, '巡检 Agent');
        assert.deepEqual(token.ips, ['127.0.0.1', '::1']);
        assert.deepEqual(token.tools, ['list_clients']);
        assert.equal(Object.hasOwn(token, 'token'), false);
        const disclosed = page.getByTestId('agent-issued-token');
        const issued = await disclosed.inputValue();
        assert.ok(issued.length >= 32, 'Token was not disclosed after creation');
        await button('复制 Token').click();
        assert.ok(await clipboard() === issued, 'Clipboard did not receive the issued Token');
        await button('关闭', page.getByRole('dialog', {name: 'Token（仅显示一次）'})).click();
        assert.ok(!(await disclosed.inputValue()), 'Closed dialog retained the secret');

        await button('安装提示词').click();
        const prompt = page.getByTestId('agent-prompt');
        assert.match(await prompt.inputValue(), /ZJMF_AGENT_TOKEN/);
        for (const platform of ['Claude Code', 'DeepSeek Harness', 'Codex']) {
            await choose(page, 'agent-platform', platform);
            assert.match(await prompt.inputValue(), /\/api\/agent-mcp\/v1/);
            assert.ok(!(await prompt.inputValue()).includes(issued), 'Installation prompt contained the credential');
        }
        await button('复制安装提示词').click();
        assert.ok(await clipboard() === await prompt.inputValue(), 'Clipboard did not receive the selected install prompt');
        await page.keyboard.press('Escape');

        await button('编辑').click();
        await page.getByTestId('agent-token-name').fill('生产巡检');
        const [edited] = await Promise.all([waitFor('PUT', '/tokens/' + token.id), button('保存').click()]);
        assert.equal((await edited.json()).status, 200);
        await page.getByText('生产巡检', {exact: true}).waitFor();

        await button('轮换').click();
        const [rotated] = await Promise.all([waitFor('POST', '/tokens/' + token.id + '/rotate'), button('确定').click()]);
        assert.equal((await rotated.json()).status, 200);
        await disclosed.waitFor();
        const replacement = await disclosed.inputValue();
        assert.ok(replacement.length >= 32 && replacement !== issued, 'Token was not replaced after rotation');
        await button('关闭', page.getByRole('dialog', {name: 'Token（仅显示一次）'})).click();

        assert.equal((await listClients(app.url, issued)).status, 401);
        const called = await listClients(app.url, replacement);
        assert.equal(called.status, 200);
        assert.equal((await called.json()).result.isError, false);
        const requestId = called.headers.get('x-request-id');
        assert.ok(requestId);
        const [audit] = await Promise.all([waitFor('GET', '/audit'), page.getByRole('tab', {name: '调用记录'}).click()]);
        const auditEntry = (await audit.json()).data.list.find(row => row.request_id === requestId);
        assert.equal(auditEntry.credential_id, token.id);
        assert.equal(auditEntry.outcome, 'success');
        await page.getByTestId('agent-audit').getByText(requestId, {exact: true}).waitFor();
        await page.getByRole('tab', {name: 'Token', exact: true}).click();
        await button('撤销').click();
        const [revoked] = await Promise.all([waitFor('DELETE', '/tokens/' + token.id), button('确定').click()]);
        assert.equal((await revoked.json()).status, 200);
        await page.getByText('已撤销', {exact: true}).waitFor();
        const [reloaded] = await Promise.all([waitFor('GET', ''), page.reload()]);
        const {data} = await reloaded.json();
        assert.equal(data.enabled, true);
        assert.ok(data.tokens[0].revoked_at);
        assert.equal(Object.hasOwn(data.tokens[0], 'token'), false);

        await guard.checkpoint(page);
        await guard.assertClean();
        app.assertRuntimeClean();
        console.log('PASS real admin menu, enable, create, copy, three installation prompts, edit, rotate, audit, revoke and reload');
    } finally {
        await browser?.close();
        await app.close();
    }
}

run().catch(error => { console.error(error); process.exitCode = 1; });
