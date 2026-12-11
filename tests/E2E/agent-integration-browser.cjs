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

async function choose(page, id, label, multiple = false) {
    const option = page.locator('.el-select-dropdown:visible .el-select-dropdown__item').getByText(label, {exact: true});
    if (!multiple || !await option.isVisible()) await page.getByTestId(id).click();
    await option.click();
}

async function callTool(origin, token, name, args) {
    const headers = {Authorization: `Bearer ${token}`, 'Content-Type': 'application/json',
        Accept: 'application/json, text/event-stream', 'MCP-Protocol-Version': '2025-11-25'};
    return fetch(origin + '/api/agent-mcp/v1', {method: 'POST', headers, body: JSON.stringify({
        jsonrpc: '2.0', id: 1, method: 'tools/call', params: {name, arguments: args},
    })});
}

async function editArticleSeo(page, origin, {section, articleId, editor, seo}) {
    const open = async () => {
        const loaded = page.waitForResponse(response => new URL(response.url()).pathname === '/admin/news/content');
        await page.goto(`${origin}/admin/#/add-${editor}?id=${articleId}`);
        assert.equal((await (await loaded).json()).status, 200);
    };
    const labelInput = label => page.locator('.el-form-item')
        .filter({has: page.getByText(label, {exact: true})}).locator('input, textarea');
    await open();
    for (const [label, value] of seo) await labelInput(label).fill(value);
    const saved = page.waitForResponse(response => response.request().method() === 'POST'
        && new URL(response.url()).pathname === '/admin/news/editcontent');
    await page.getByRole('button', {name: '提交', exact: true}).click();
    const result = await (await saved).json();
    assert.equal(result.status, 200, JSON.stringify(result));
    await page.waitForURL(url => !url.hash.includes('/add-'));
    await open();
    for (const [label, value] of seo) assert.equal(await labelInput(label).inputValue(), value);

    const path = `/${section}content/${articleId}`;
    const html = await fetch(origin + path + '.html');
    assert.equal(html.status, 200);
    const markup = await html.text();
    assert.ok(markup.includes(`<title>${seo[0][1]}`));
    assert.ok(markup.includes(`<meta name="description" content="${seo[1][1]}"`));
    assert.ok(markup.includes(`<meta name="keywords" content="${seo[2][1]}"`));
    const md = await fetch(origin + path + '.md');
    assert.equal(md.status, 200);
    assert.match(md.headers.get('content-type'), /^text\/markdown/);
    assert.equal(md.headers.get('link'), `<${origin}${path}.html>; rel="canonical"`);
    const markdown = await md.text();
    for (const [, value] of seo) assert.ok(markdown.includes(value), `Markdown did not include ${value}`);
    assert.match(markdown, /\*\*公开发布验收\*\*/);
}

async function run() {
    const output = path.resolve(process.env.AGENT_E2E_OUTPUT || 'output/playwright/agent-integration-' + Date.now());
    fs.mkdirSync(output, {recursive: true});
    const app = await createApplication({candidate: process.env.AGENT_E2E_CANDIDATE, output, frontend: true, emptyBusiness: true});
    let browser;
    try {
        const fixture = await app.scenario('catalog', {step: 'seed', domain: app.url, website_theme: 'zjmf'});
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
        const grants = ['list_clients', 'list_products', 'update_product_group', 'update_product', 'update_product_prices',
            'save_content_category', 'create_article', 'update_article'];
        for (const tool of ['get_product_group', 'get_product', 'get_article']) {
            assert.ok(settings.tools.some(entry => entry.id === tool), `Missing tool in Token editor: ${tool}`);
        }
        const toggle = page.getByTestId('agent-enabled');
        const [enabled] = await Promise.all([waitFor('PUT', '/enabled'), toggle.click()]);
        assert.equal((await enabled.json()).status, 200);
        await button('创建 Token').click();
        await page.getByTestId('agent-token-name').fill('巡检 Agent');
        await choose(page, 'agent-token-owner', settings.admins[0].name);
        await page.getByTestId('agent-token-ips').fill('127.0.0.1\n::1');
        for (const tool of grants) {
            await choose(page, 'agent-token-tools', settings.tools.find(entry => entry.id === tool).label, true);
        }
        await page.getByRole('dialog', {name: '创建 Token'}).getByText('名称', {exact: true}).click();
        const [created, refreshed] = await Promise.all([waitFor('POST', '/tokens'), waitFor('GET', ''), button('保存').click()]);
        assert.equal((await created.json()).status, 200);
        const {data: refreshedSettings} = await refreshed.json();
        const [token] = refreshedSettings.tokens;
        assert.equal(token.name, '巡检 Agent');
        assert.deepEqual(token.ips, ['127.0.0.1', '::1']);
        assert.deepEqual(token.tools, grants);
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

        assert.equal((await callTool(app.url, issued, 'list_clients', {per_page: 1})).status, 401);
        const called = await callTool(app.url, replacement, 'list_clients', {per_page: 1});
        assert.equal(called.status, 200);
        assert.equal((await called.json()).result.isError, false);
        const requestId = called.headers.get('x-request-id');
        assert.ok(requestId);
        const runTool = async (name, args) => {
            const response = await callTool(app.url, replacement, name, args);
            assert.equal(response.status, 200);
            const data = await response.json();
            assert.equal(data.result?.isError, false, JSON.stringify(data));
            return data.result.structuredContent;
        };
        const groupId = fixture.product_group_id;
        const productId = fixture.product_id;
        const products = await runTool('list_products', {group_id: groupId, search: fixture.product_name});
        assert.equal(products.items[0].id, productId);
        await runTool('update_product_group', {group_id: groupId, level: 2, idempotency_key: 'group-1',
            changes: {publication: {publish_mode: 'on', product_title_template: '{product_name} | {group_name}'}}});
        await Promise.all([
            runTool('update_product', {product_id: productId, idempotency_key: 'product-1', changes: {name: 'MCP Updated Product'}}),
            runTool('update_product', {product_id: productId, idempotency_key: 'product-2',
                changes: {publication: {content_markdown: 'Agent **product facts**'}}}),
        ]);
        await runTool('update_product_prices', {product_id: productId, idempotency_key: 'price-1',
            prices: [{currency_id: 1, cycle: 'monthly', amount: '23.45'}]});
        const productAdmin = await context.request.get(`${app.url}/admin/edit_product_page/${productId}`, {headers: {Accept: 'application/json'}});
        assert.equal((await productAdmin.json()).data.product.name, 'MCP Updated Product');
        const introduction = await fetch(`${app.url}/catalog/products/${productId}.md`);
        assert.equal(introduction.status, 200);
        const markdown = await introduction.text();
        assert.match(markdown, /Agent \*\*product facts\*\*/);
        assert.match(markdown, /23\.45 CNY/);
        const cart = await fetch(`${app.url}/cart?gid=${groupId}`);
        assert.equal(cart.status, 200);
        const cartHtml = await cart.text();
        assert.match(cartHtml, /MCP Updated Product/);
        assert.match(cartHtml, /23\.45/);
        const {category_id} = await runTool('save_content_category', {section: 'news', title: 'MCP 验收分类', idempotency_key: 'category-1'});
        const {article_id} = await runTool('create_article', {
            section: 'news', category_id, title: 'MCP 验收文章', content: '**公开发布验收**', tags: ['验收'], idempotency_key: 'create-1',
        });
        const articleUrl = `${app.url}/newscontent/${article_id}.html`;
        const readArticle = () => fetch(articleUrl, {redirect: 'manual'});
        const readMarkdown = () => fetch(`${app.url}/newscontent/${article_id}.md`);
        assert.equal((await readArticle()).status, 404);
        assert.equal((await readMarkdown()).status, 404);
        const publish = {section: 'news', article_id, published: true, idempotency_key: 'publish-1'};
        const [first, second] = await Promise.all([runTool('update_article', publish), runTool('update_article', publish)]);
        assert.deepEqual([first.replayed, second.replayed].sort(), [false, true]);
        const publicArticle = await readArticle();
        assert.equal(publicArticle.status, 200);
        assert.ok((await publicArticle.text()).includes('公开发布验收'), 'Published article body is missing');
        await editArticleSeo(page, app.url, {section: 'news', articleId: article_id, editor: 'news',
            seo: [['SEO 标题', '新闻 SEO 验收'], ['SEO 描述', '新闻摘要验收'], ['SEO 关键词', '新闻验收 🚀']]});
        const helpCategory = await runTool('save_content_category', {section: 'help', title: '帮助验收分类', idempotency_key: 'help-category'});
        const helpArticle = await runTool('create_article', {section: 'help', category_id: helpCategory.category_id,
            title: '帮助验收文章', content: '**公开发布验收**', published: true, idempotency_key: 'help-create'});
        await editArticleSeo(page, app.url, {section: 'help', articleId: helpArticle.article_id, editor: 'help',
            seo: [['SEO 标题', '帮助 SEO 验收'], ['SEO 描述', '帮助摘要验收'], ['SEO 关键词', '帮助验收']]});
        await runTool('update_article', {...publish, published: false, idempotency_key: 'unpublish-1'});
        assert.equal((await readArticle()).status, 404);
        assert.equal((await readMarkdown()).status, 404);
        await openSettings(page);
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
        console.log('PASS real Agent tools, catalogue and cart, article SEO editors, Markdown publication and withdrawal, replay and audit');
    } finally {
        await browser?.close();
        await app.close();
    }
}

run().catch(error => { console.error(error); process.exitCode = 1; });
