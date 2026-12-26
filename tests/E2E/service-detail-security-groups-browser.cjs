// No server required. Intercept every request and exercise the shipped QRuser scripts.
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const { chromium } = require('../../resources/admin/node_modules/playwright');
const assets = path.resolve(__dirname, '../../public/themes/clientarea/QRuser/assets');
const markup = fs.readFileSync(path.resolve(__dirname,
    '../../resources/views/themes/clientarea/QRuser/partials/servicedetail/security-groups.blade.php'), 'utf8').split('@include')[0];

(async () => {
    const browser = await chromium.launch();
    try {
        const page = await browser.newPage({ viewport: { width: 360, height: 780 } });
        page.setDefaultTimeout(6000);
        const errors = [], writes = [];
        const data = { can_manage: true, groups: [], current: null, context: 'first', blocked: false };
        let reads = 0;
        page.on('pageerror', error => errors.push(error.message));
        await page.route('**/*', async route => {
            const request = route.request();
            const url = new URL(request.url());
            if (url.href === 'https://panel.invalid/') {
                return route.fulfill({ contentType: 'text/html', body: `<meta charset="utf-8"><meta name="csrf-token" content="test-csrf">
                    <body class="qr-theme"><div class="card"><div class="card-body"><ul class="nav"><li><a data-toggle="tab" href="#local-security-groups">安全组</a></li></ul>
                    <div class="tab-content p-3">${markup}</div></div></div>
                    <div class="modal" id="confirmModal"><div class="modal-dialog"><div class="modal-content">
                    <div id="confirmBody"></div><button id="confirmSureBtn">确定</button></div></div></div>` });
            }
            const base = '/hosts/71/security-groups';
            if (url.origin === 'https://panel.invalid' && url.pathname === base && request.method() === 'GET') {
                reads++;
                return route.fulfill({ json: { status: 200, data } });
            }
            if (url.origin !== 'https://panel.invalid' || !url.pathname.startsWith(base + '/') || request.method() !== 'POST') {
                errors.push('unexpected request ' + url.href);
                return route.abort();
            }
            if (request.headers()['x-csrf-token'] !== 'test-csrf') errors.push('missing csrf');
            const action = url.pathname.split('/').pop();
            const body = request.postDataJSON();
            writes.push(action);
            const group = data.groups[0];
            if (action !== 'create' && (body.group_id !== group.id || body.revision !== group.revision)) errors.push('stale group');
            if (body.context !== data.context) errors.push('stale context');
            if (action === 'create') {
                data.groups.push({ id: 5, revision: 1, name: body.name, description: body.description, rules: body.rules });
            } else if (action === 'apply') {
                if (body.step < group.rules.length + 2) return route.fulfill({ json: { status: 202 } });
                data.current = { group_id: 5, revision: group.revision, rules: group.rules };
                data.context = 'second';
            } else if (action === 'save') {
                if (body.rules.some(rule => rule.port === '65539')) {
                    return route.fulfill({ json: { status: 400, msg: '<b>请检查端口</b>' } });
                }
                Object.assign(group, { revision: group.revision + 1, name: body.name, description: body.description, rules: body.rules });
            } else if (action === 'unlink') {
                data.current = null;
            } else errors.push('unexpected write ' + action);
            return route.fulfill({ json: { status: 200, data: { id: 5 } } });
        });
        await page.goto('https://panel.invalid/');
        for (const file of ['css/bootstrap.min.css', 'css/app.min.css', '../assets_custom/css/theme-tokens.css',
            '../assets_custom/css/theme-components.css', '../assets_custom/css/theme-layout.css']) {
            const content = fs.readFileSync(path.join(assets, file), 'utf8').replace(/@import[^;]+;|@font-face\s*\{[^}]+\}/g, '');
            await page.addStyleTag({ content });
        }
        await page.addStyleTag({ content: '@media(max-width:1367px){.form-control{width:46%}}' });
        for (const file of ['libs/jquery/jquery.min.js', 'libs/bootstrap/js/bootstrap.bundle.min.js', 'js/modal.js']) {
            await page.addScriptTag({ path: path.join(assets, file) });
        }
        await page.addScriptTag({ path: path.resolve(__dirname, '../../public/browser-csrf.js') });
        await page.evaluate(() => { window.qrServiceDetail = { hostId: '71' }; });
        await page.addScriptTag({ path: path.join(assets, 'js/service-detail-security-groups.js') });
        const part = key => page.locator(`[data-sg="${key}"]`);
        const idle = () => page.waitForFunction(() => !document.querySelector('[aria-busy=true]') && $.active === 0);
        const field = name => part('editor').locator(`[name="${name}"]`);
        const submit = async () => {
            await part('editor').locator('[type=submit]').click();
            await idle();
        };
        const confirm = async () => { await page.locator('#confirmSureBtn').click(); await idle(); };
        const rowAction = name => part('table').getByRole('button', { name, exact: true }).first();
        const checkLayout = async name => {
            assert.equal(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth &&
                [...document.querySelectorAll('#local-security-groups, #sg-dialog .modal-body')].every(el => el.scrollWidth <= el.clientWidth)), true, name);
            if (process.env.SG_PREVIEW) await page.screenshot({ path: path.join(process.env.SG_PREVIEW, name + '.png'), fullPage: true });
        };
        assert.equal(reads, 0);
        await page.locator('a[data-toggle=tab]').click();
        await idle();
        assert.equal(await part('editor').isVisible(), false);
        assert.equal(await part('empty-text').textContent(), '暂无安全组');
        assert.equal(await part('association').isVisible(), false);
        await checkLayout('empty');
        await part('new').click();
        assert.equal(await field('ip').isVisible(), false);
        assert.equal(await field('name').evaluate(el => el.offsetWidth === el.parentElement.clientWidth), true);
        await checkLayout('create');
        await part('editor').getByText('取消').click();
        assert.deepEqual(writes, []);
        await part('new').click();
        await field('name').fill('网站服务器');
        await field('description').fill('生产环境');
        await submit();
        assert.deepEqual(writes, ['create']);
        const group = data.groups[0];
        assert.deepEqual(group.rules, []);
        assert.equal(await part('empty-text').textContent(), '暂无入站规则');
        assert.equal(await part('apply').isVisible(), false);
        await part('add').click();
        assert.equal(await field('ip').inputValue(), '');
        await field('protocol').selectOption('icmp');
        assert.equal(await field('port').inputValue(), '1-65535');
        await field('protocol').selectOption('tcp');
        await field('port').fill('65539');
        await field('ip').fill('192.0.2.0/24');
        await submit();
        assert.equal(await part('error').textContent(), '<b>请检查端口</b>');
        assert.equal(await part('error').locator('b').count(), 0);
        assert.equal(await field('ip').inputValue(), '192.0.2.0/24');
        await field('port').fill('443');
        await field('description').fill('HTTPS');
        await submit();
        assert.equal(group.rules[0].port, '443');
        await part('out').click();
        await part('add').click();
        assert.equal(await field('direction').inputValue(), 'out');
        await field('protocol').selectOption('udp');
        await field('port').fill('53');
        await field('ip').fill('192.0.2.2');
        await submit();
        await part('in').click();
        await part('batch').click();
        assert.equal(await part('presets').locator(':checked').count(), 0);
        await part('presets').getByText('HTTP 80').click();
        await field('ip').fill('192.0.2.0/24');
        await checkLayout('batch');
        await submit();
        assert.deepEqual(group.rules.map(rule => rule.port), ['443', '53', '80']);
        await part('out').click();
        await rowAction('编辑').click();
        await field('ip').fill('192.0.2.3');
        await submit();
        assert.deepEqual(group.rules.map(rule => rule.ip), ['192.0.2.0/24', '192.0.2.3', '192.0.2.0/24']);
        await part('in').click();
        await checkLayout('rules');
        await part('add').click();
        assert.equal(await field('port').inputValue(), '');
        await checkLayout('add-rule');
        await page.keyboard.press('Escape');
        assert.equal(await part('editor').isVisible(), false);
        await part('back').click();
        await checkLayout('library');
        await page.setViewportSize({ width: 1100, height: 720 });
        await checkLayout('desktop');
        await page.setViewportSize({ width: 360, height: 780 });
        await part('search').fill('不存在');
        assert.equal(await part('empty-text').textContent(), '未找到匹配的安全组');
        await part('search').fill('生产');
        await rowAction('编辑').click();
        await field('name').fill('<b>客户 A</b>');
        await submit();
        assert.equal(await part('table').locator('b').count(), 0);
        assert.equal(group.rules.length, 3);
        await rowAction('查看规则').click();
        assert.equal(await part('in').getAttribute('aria-pressed'), 'true');
        await part('apply').click();
        assert.equal(writes.includes('apply'), false);
        await confirm();
        assert.equal(writes.filter(action => action === 'apply').length, 5);
        assert.match(await part('current').textContent(), /客户 A/);
        assert.equal(await part('apply').isDisabled(), true);
        await part('out').click();
        await rowAction('删除').click();
        await confirm();
        assert.deepEqual(group.rules.map(rule => rule.port), ['443', '80']);
        assert.equal(await part('snapshot').locator('li').count(), 3);
        assert.match(await part('current').textContent(), /待应用/);
        assert.equal(await part('apply').isEnabled(), true);
        await part('back').click();
        assert.equal(await part('search').inputValue(), '生产');
        assert.equal(await rowAction('删除').isDisabled(), true);
        data.blocked = true;
        await part('refresh').click();
        await idle();
        assert.equal(await rowAction('应用到本机').isDisabled(), true);
        assert.equal(await part('unlink').isVisible(), false);
        data.blocked = false;
        await part('refresh').click();
        await idle();
        await part('unlink').click();
        await confirm();
        assert.equal(writes.at(-1), 'unlink');
        data.groups.push(...Array.from({ length: 10 }, (_, i) => ({ ...group, id: 10 + i, name: 'A'.repeat(60), description: 'B'.repeat(250) })));
        await part('search').fill('');
        await part('refresh').click();
        await idle();
        await part('next').click();
        assert.equal(await part('page').textContent(), '2 / 2');
        await page.setViewportSize({ width: 320, height: 640 });
        await checkLayout('long-mobile');
        await page.setViewportSize({ width: 1200, height: 800 });
        await page.evaluate(() => document.body.dataset.theme = 'dark');
        await checkLayout('long-desktop');
        data.groups = [group];
        data.can_manage = false;
        await part('refresh').click();
        await idle();
        assert.equal(await part('new').isVisible(), false);
        assert.equal(await part('table').getByRole('button').count(), 1);
        await rowAction('查看规则').click();
        assert.equal(await part('table').getByRole('button').count(), 0);
        assert.equal(await part('add').isVisible(), false);
        assert.equal(await part('apply').isVisible(), false);
        assert.deepEqual(errors, []);
        console.log('QRuser security group panel passed');
    } finally {
        await browser.close();
    }
})().catch(error => { console.error(error); process.exitCode = 1; });
