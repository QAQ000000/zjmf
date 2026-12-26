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
        const page = await browser.newPage();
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
                    <ul class="nav"><li><a data-toggle="tab" href="#local-security-groups">安全组</a></li></ul>
                    <div class="tab-content">${markup}</div>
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
            if (action === 'create') data.groups.push({ id: 5, revision: 1, name: body.name, rules: body.rules });
            else if (action === 'apply') {
                if (body.context !== 'first' || body.group_id !== 5 || body.revision !== 1) errors.push('wrong association');
                if (body.step < 3) return route.fulfill({ json: { status: 202 } });
                data.current = { group_id: 5, revision: 1, rules: data.groups[0].rules };
                data.context = 'second';
            } else if (action === 'save') {
                return route.fulfill({ json: { status: 400, msg: '<b>请检查端口</b>' } });
            } else if (action === 'unlink') {
                data.current = null;
            } else errors.push('unexpected write ' + action);
            return route.fulfill({ json: { status: 200, data: { id: 5 } } });
        });
        await page.goto('https://panel.invalid/');
        await page.addStyleTag({ path: path.join(assets, 'css/bootstrap.min.css') });
        for (const file of ['libs/jquery/jquery.min.js', 'libs/bootstrap/js/bootstrap.bundle.min.js', 'js/modal.js']) {
            await page.addScriptTag({ path: path.join(assets, file) });
        }
        await page.addScriptTag({ path: path.resolve(__dirname, '../../public/browser-csrf.js') });
        await page.evaluate(() => { window.qrServiceDetail = { hostId: '71' }; });
        await page.addScriptTag({ path: path.join(assets, 'js/service-detail-security-groups.js') });
        const part = key => page.locator(`[data-sg="${key}"]`);
        const idle = () => page.waitForFunction(() => !document.querySelector('[aria-busy=true]') && $.active === 0);
        assert.equal(reads, 0);
        await page.locator('a[data-toggle=tab]').click();
        const name = page.locator('input[name=name]');
        await name.fill('<b>客户 A</b>');
        await part('add').click();
        await page.locator('[name=protocol]').selectOption('icmp');
        assert.equal(await page.locator('[name=port]').inputValue(), '1-65535');
        await page.locator('[name=protocol]').selectOption('tcp');
        await page.locator('[name=port]').fill('443');
        await page.locator('[name=ip]').fill('192.0.2.0/24');
        await page.getByText('保存', { exact: true }).click();
        await idle();
        assert.deepEqual(writes, ['create']);
        assert.equal(await part('groups').locator('b').count(), 0);
        assert.equal(data.groups[0].rules[0].port, '443');
        await part('apply').click();
        assert.deepEqual(writes, ['create']);
        await page.locator('#confirmSureBtn').click();
        await idle();
        assert.deepEqual(writes, ['create', 'apply', 'apply', 'apply']);
        assert.match(await part('current').textContent(), /客户 A/);
        assert.equal(await part('apply').isDisabled(), true);
        await part('unlink').click();
        await page.locator('#confirmSureBtn').click();
        await idle();
        assert.equal(writes.at(-1), 'unlink');
        await page.locator('[name=port]').fill('65539');
        assert.equal(await part('apply').isDisabled(), true);
        await page.getByText('保存', { exact: true }).click();
        await idle();
        assert.equal(await part('message').textContent(), '<b>请检查端口</b>');
        assert.equal(await part('message').locator('b').count(), 0);
        assert.equal(await part('refresh').isEnabled(), true);
        assert.deepEqual(errors, []);
        console.log('QRuser security group panel passed');
    } finally {
        await browser.close();
    }
})().catch(error => { console.error(error); process.exitCode = 1; });
