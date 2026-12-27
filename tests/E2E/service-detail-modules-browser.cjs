// All traffic is intercepted. Pass a local dcimcloud template directory to also check a 3.8.0 sample.
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const { chromium } = require('../../resources/admin/node_modules/playwright');
const assets = path.resolve(__dirname, '../../public/themes/clientarea/QRuser/assets');
const read = file => fs.readFileSync(file, 'utf8');
const button = (cls, text = '操作') => `<button class="${cls}" data-id="9">${text}</button>`;
const modal = (id, title, fields, action) => `<button data-target="#${id}" data-id="9">${title}</button>
    <div id="${id}" class="modal fade"><div class="modal-dialog"><div class="modal-content">
    <button class="close" data-dismiss="modal" onclick="closeAddModal()">关闭</button><form>${fields}</form>
    <button class="${action}" onclick="checkForm()">确定</button></div></div></div>`;
const disk = '<select name="id"><option value="9">disk</option></select><input name="name">';
const port = '<input name="int_port" type="number" required min="1" max="65535">';
const protocol = '<select name="protocol"><option value="tcp">TCP</option><option value="ssh" data-port="22">SSH</option></select>';
const rules = fields => modal('securityGroupAddModal', '新增策略', `<input type="hidden" name="id">${protocol}${fields}`, 'createSecurityRule');
const panels = {
    nat_acl: modal('natAclAddModal', '创建', `<input name="name" required><input name="ext_port">${port}
        <select name="select-protocol"><option value="3">tcp+udp</option></select>`, 'dcimcloud-nat-confirm-btn') + button('deleteNAT'),
    nat_web: modal('natWebAddModal', '创建', `<input name="domain" required>${port}<select name="ext_port"><option>80</option></select>`,
        'dcimcloud-nat-web-confirm-btn') + button('deleteShared'),
    snapshot: modal('addModal', '创建快照', disk, 'createSnap') + modal('addBackupModal', '创建备份', disk, 'createBackup') +
        '<table id="snap_table"></table>' + ['restore', 'restoreBackup', 'deleteSnapshot', 'deleteBackup'].map(cls => button(cls)).join(''),
    setting: '<select id="iso"><option value="9">iso</option></select><select id="drive"><option value="d">disk</option></select>' +
        '<button id="mountingISOBtn">确定</button><button id="startupItemBtn">确定</button>' + button('iso_item_uniBtn'),
    security_groups: modal('myModal', '新建安全组', '<input name="name">', 'createSecurityGroup') + rules('<input name="ip"><input name="port">') +
        `<table><tr><td>${button('trView')}${button('apply')}${button('deleteGroup')}</td></tr></table>`,
};
if (process.argv[2]) {
    for (const key of Object.keys(panels)) {
        const [body, script] = read(path.join(process.argv[2], key + '.html')).split('<script>');
        panels[key] = body.replace(/<\?php.*?\?>/gs, '').replace(/\{if \$host_type != 'host'\}.*?\{\/if\}|\{if \$host_type == 'lightHost'\}.*?\{else\/\}|\{else \/\}.*?\{\/if\}/gs, '')
            .replaceAll('{$vo.id}', '9').replaceAll('{$vo.name}', 'test').replaceAll('{$vo.value}', 'tcp')
            .replace(/\{[^{}]*\}/g, '') + '<script>' + script;
    }
    panels.security_groups = panels.security_groups.replace('value="tcp" data-port="">test</option>',
        'value="tcp" data-port="">test</option><option value="ssh" data-port="22">SSH</option>');
}
const nokvm = {};
for (const key of ['nat_acl', 'nat_web', 'snapshot', 'backups', 'cd_rom', 'security_group']) {
    nokvm[key] = read(path.join(__dirname, `../../public/plugins/servers/nokvm/templates/${key}.blade.php`))
        .replaceAll("{{ $vo['id'] ?? null }}", '9').replace(/\{\{.*?\}\}|@(?:if|foreach|endif|endforeach)\(.*\)/g, '');
}

async function exercise(browser, fragments, check) {
    const page = await browser.newPage();
    page.setDefaultTimeout(5000);
    const errors = [];
    const posts = [];
    const gets = {};
    const mock = { body: { status: 400, msg: '业务失败 <b>fixture</b>' }, status: 200 };
    page.on('pageerror', e => errors.push(e.message));
    await page.route('**/*', async route => {
        const request = route.request();
        const url = new URL(request.url());
        if (url.origin === 'https://panel.invalid' && url.pathname === '/') {
            const tabs = Object.keys(fragments).map(key => `<div data-service-detail-module="${key}"></div>`).join('');
            return route.fulfill({ contentType: 'text/html', body: `<meta name="csrf-token" content="fixture-token">${tabs}
                <div id="myModal" hidden></div><div class="modal" id="confirmModal"><div class="modal-dialog"><div class="modal-content">
                <div id="confirmBody"></div><button id="cancel" data-dismiss="modal">取消</button><button id="confirmSureBtn">确定</button></div></div></div>` });
        }
        if (url.origin === 'https://panel.invalid' && url.pathname === '/provision/custom/content' && request.method() === 'GET') {
            const key = url.searchParams.get('key');
            gets[key] = (gets[key] || 0) + 1;
            if (url.searchParams.get('id') !== '71') errors.push('wrong host');
            const body = fragments[key];
            return route.fulfill({ contentType: 'text/html', body: body && !['other', 'broken'].includes(key)
                ? body + '<script>throw Error("legacy script executed")</script><div id="loading-circle"></div>' : body });
        }
        if (url.href !== 'https://panel.invalid/provision/custom/71' || request.method() !== 'POST') {
            errors.push('unexpected request ' + url.href);
            return route.abort();
        }
        if (request.headers()['x-csrf-token'] !== 'fixture-token') errors.push('CSRF header missing');
        posts.push(Object.fromEntries(new URLSearchParams(request.postData())));
        if (mock.delay) await new Promise(resolve => setTimeout(resolve, mock.delay));
        return route.fulfill({ status: mock.status, contentType: 'application/json',
            body: typeof mock.body === 'string' ? mock.body : JSON.stringify(mock.body) });
    });
    await page.goto('https://panel.invalid/');
    await page.addStyleTag({ path: path.join(assets, 'css/bootstrap.min.css') });
    for (const file of ['libs/jquery/jquery.min.js', 'libs/bootstrap/js/bootstrap.bundle.min.js', 'libs/toastr/build/toastr.min.js', 'js/modal.js']) {
        await page.addScriptTag({ path: path.join(assets, file) });
    }
    await page.addScriptTag({ path: path.join(__dirname, '../../public/browser-csrf.js') });
    await page.evaluate(() => {
        window.qrServiceDetail = { hostId: '71', id: '71' };
        $.ajaxPrefilter(options => { if (window.shortTimeout && options.type === 'POST' && options.timeout === 45000) options.timeout = 40; });
        $(document).ajaxError((_, xhr) => { if (xhr.statusText === 'timeout') window.sawTimeout = true; });
        const schedule = window.setTimeout;
        window.setTimeout = (fn, delay, ...args) => {
            if (delay === 60000) { window.pollSnapshot = fn; return; }
            return schedule(fn, delay === 3000 ? 20 : delay, ...args);
        };
    });
    await page.addScriptTag({ path: path.join(assets, 'js/service-detail-module-tabs.js') });
    const tab = key => page.locator(`[data-service-detail-module="${key}"]`);
    const idle = () => page.waitForFunction(() => $.active === 0 && !document.querySelector('[aria-busy=true]'));
    const submit = async (locator, func) => {
        const count = posts.length;
        await locator.click();
        await idle();
        assert.equal(posts.length, count + 1, func);
        assert.equal(posts.at(-1).func, func);
        return posts.at(-1);
    };
    async function confirmActions(actions) {
        for (const [selector, func] of Object.entries(actions)) {
            const count = posts.length;
            await page.locator(selector).click();
            await page.click('#cancel');
            assert.equal(posts.length, count, func + ' cancel');
            await page.locator(selector).click();
            const payload = await submit(page.locator('#confirmSureBtn'), func);
            if (!['CreateSnap', 'CreateBackup'].includes(func)) assert.equal(payload.id, func === 'setBootOrder' ? 'd' : '9');
            if (func === 'delSecurityRule') assert.equal(payload.group, '9');
        }
    }
    try {
        await tab('nat_acl').locator('form').waitFor({ state: 'attached' });
        await idle();
        assert.equal(await page.locator('#loading-circle, [onclick], .filter-text').count(), 0);
        await check({ page, tab, posts, gets, mock, submit, idle, confirmActions });
        await idle();
        assert.deepEqual(errors, []);
        console.log(`Passed ${Object.keys(fragments).join(', ')} (${posts.length} intercepted POSTs)`);
    } catch (error) {
        console.error({ errors, posts: posts.slice(-2), gets });
        throw error;
    } finally {
        await page.close();
    }
}

async function cloud({ page, tab, posts, gets, mock, submit, idle, confirmActions }) {
    const nat = tab('nat_acl');
    const web = tab('nat_web');
    const open = (panel, name) => panel.getByRole('button', { name, exact: true }).click();
    const create = nat.locator('.dcimcloud-nat-confirm-btn');
    await web.locator('[name=domain]').evaluate(input => { input.value = 'fixture.invalid'; });
    await open(nat, '创建');
    await create.click();
    assert.equal(posts.length, 0);
    await nat.locator('[name=name]').fill('测试 & SSH');
    await nat.locator('[name=int_port]').fill('22');
    await nat.locator('select').selectOption('3');
    mock.delay = 80;
    await create.evaluate(button => { button.click(); button.click(); });
    await idle();
    assert.deepEqual(posts, [{ func: 'addNatAcl', name: '测试 & SSH', ext_port: '', int_port: '22', 'select-protocol': '3' }]);
    assert.equal(await page.locator('.toast-error b').count(), 0);
    assert.match(await page.locator('.toast-error').first().textContent(), /业务失败 <b>/);
    assert.equal(await nat.locator('[name=int_port]').inputValue(), '22');
    await nat.locator('.close').click();
    assert.equal(await web.locator('[name=domain]').inputValue(), 'fixture.invalid');
    mock.delay = 0;
    await open(web, '创建');
    await web.locator('[name=int_port]').fill('8080');
    assert.equal((await submit(web.locator('.dcimcloud-nat-web-confirm-btn'), 'addNatWeb')).ext_port, '80');
    await web.locator('.close').click();
    for (const [title, func] of [['创建快照', 'createSnap'], ['创建备份', 'createBackup']]) {
        await open(tab('snapshot'), title);
        assert.equal((await submit(page.locator('.' + func), func)).id, '9');
        await page.click('.modal.show .close');
    }
    const group = tab('security_groups');
    await open(group, '新建安全组');
    await group.locator('[name=name]').fill('fixture');
    await submit(group.locator('.createSecurityGroup'), 'createSecurityGroup');
    await page.click('.modal.show .close');
    await open(group, '新增策略');
    const before = posts.length;
    for (const [range, ip] of [['443-80', '192.0.2.1'], ['22', '192.0.2.1/33'], ['22', '300.1.1.1']]) {
        await group.locator('[name=port]').fill(range);
        await group.locator('[name=ip]').fill(ip);
        await group.locator('.createSecurityRule').click();
    }
    assert.equal(posts.length, before);
    await group.locator('[name=port]').fill('80-443');
    await group.locator('[name=ip]').fill('192.0.2.0/24');
    assert.equal((await submit(group.locator('.createSecurityRule'), 'createSecurityRule')).id, '9');
    await group.locator('[name=protocol]').selectOption('ssh');
    assert.equal((await submit(group.locator('.createSecurityRule'), 'createSecurityRule')).port, '22');
    await page.click('.modal.show .close');
    mock.body = { status: 200, list: [{ id: 9, description: '<b>rule</b>', ip: '192.0.2.0/24', port: '80' }] };
    await submit(group.locator('.trView'), 'showSecurityRules');
    assert.equal(await group.locator('.module-rules b').count(), 0);
    mock.status = 419;
    await confirmActions({ '.deleteStrategy': 'delSecurityRule', '.apply': 'linkSecurityGroup', '.deleteGroup': 'delSecurityGroup',
        '.deleteNAT': 'delNatAcl', '.deleteShared': 'delNatWeb', '.restore': 'restoreSnap', '.restoreBackup': 'restoreBackup',
        '.deleteSnapshot': 'deleteSnap', '.deleteBackup': 'deleteBackup', '#mountingISOBtn': 'mountIso', '#startupItemBtn': 'setBootOrder', '.iso_item_uniBtn': 'unmountIso' });
    mock.status = 200;
    for (const body of ['', '<html>gateway</html>', { status: 400, uncertain: true }, 'timeout', { status: 200 }]) {
        mock.body = body;
        mock.delay = body === 'timeout' ? 150 : 0;
        await page.evaluate(value => { window.shortTimeout = value; }, body === 'timeout');
        await open(nat, '创建');
        await nat.locator('[name=name]').fill('test');
        await nat.locator('[name=int_port]').fill('8080');
        const previous = gets.nat_acl;
        await submit(create, 'addNatAcl');
        assert.equal(gets.nat_acl, previous + 1);
        assert.equal(gets.nat_web, 1);
        assert.equal(await page.locator('.modal-backdrop').count(), 0);
        assert.ok(await page.locator(body.status === 200 ? '.toast-success' : '.toast-warning').count());
    }
    assert.equal(await page.evaluate(() => window.sawTimeout), true);
    assert.equal(await page.locator('#other-script').textContent(), 'loaded');
    for (const body of ['<!DOCTYPE html><html><body>Login</body></html>', '<html>Gateway</html>', '{"status":405}']) {
        panels.broken = body;
        await tab('broken').getByText('重新加载').click();
        await idle();
        assert.match(await tab('broken').textContent(), /面板加载失败/);
    }
    panels.broken = '<div>recovered</div>';
    await tab('broken').locator('button').click();
    await idle();
    assert.equal(await tab('broken').textContent(), 'recovered');
}

async function local({ page, tab, mock, submit, confirmActions }) {
    const nat = tab('nat_acl');
    await nat.locator('.create').click();
    await nat.locator('[name=name]').fill('fixture');
    await nat.locator('[name=interior_port]').fill('8080');
    assert.deepEqual(await submit(nat.locator('.confirm-btnnatacl'), 'addNatAcl'), {
        func: 'addNatAcl', name: 'fixture', interior_port: '8080', type: 'tcp',
    });
    await nat.locator('.close').click();
    const web = tab('nat_web');
    await web.locator('.create').click();
    await web.locator('[name=domain]').fill('example.invalid');
    await web.locator('[name=interior_port]').fill('8080');
    await submit(web.locator('.servers-nat-web-confirm-btn'), 'addNatWeb');
    await web.locator('.close').click();
    await page.click('.security_group');
    await page.fill('#outer3 [name=name]', 'fixture');
    await submit(page.locator('#confirm_btn3'), 'CreateSecurityGroup');
    await page.click('#cancel_btn3');
    await page.click('.addsecurity_group');
    for (const [key, value] of Object.entries({ port_start: '-1', port_end: '-1', level: '1000', ip_start: '192.0.2.2', ip_end: '192.0.2.10' })) {
        await page.fill(`#outer [name=${key}]`, value);
    }
    assert.equal((await submit(page.locator('#confirm_btn'), 'CreateSecurityGroupAcl')).id, '9');
    await page.click('#cancel_btn');
    mock.body = { status: 200, list: [{ id: 9, desc: 'fixture' }] };
    await submit(page.locator('.viewsecurity_group'), 'ShowSecurityGroupAcl');
    mock.body = { status: 400, msg: 'failure' };
    await confirmActions({ '.deleteNATnatacl': 'delNatAcl', '.deleteShared': 'delNatWeb', '.create.snapshot': 'CreateSnap',
        '.mountsnapshot': 'RestoreSnap', '.uninstallsnapshot': 'DeleteSnap', '.create.backups': 'CreateBackup',
        '.mountbackups': 'RestoreBackup', '.uninstallbackups': 'DeleteBackup', '.mountcdrom': 'MountCdRom', '.uninstallcdrom': 'UnmountCdRom',
        '.applysecurity_group': 'ApplySecurityGroup', '.delsecurity_group': 'DeleteSecurityGroup', '.del2security_group': 'DeleteSecurityGroupAcl' });
}

async function variants({ page, tab, posts, gets, submit, idle }) {
    const group = tab('security_groups');
    await group.getByText('新增策略').click();
    const set = (field, value) => group.locator(`[name=${field}]`).fill(value);
    const apply = group.locator('.createSecurityRule');
    await set('start_port', '80');
    await set('end_port', '443');
    await set('start_ip', '192.0.2.10');
    await set('end_ip', '192.0.2.2');
    await set('priority', '1');
    await apply.click();
    await set('end_ip', '192.0.2.100');
    await set('priority', '1001');
    await apply.click();
    await set('priority', '1000');
    await set('start_port', '444');
    await apply.click();
    assert.equal(posts.length, 0);
    await set('start_port', '80');
    assert.equal((await submit(apply, 'createSecurityRule')).start_port, '80');
    await page.click('.modal.show .close');
    const snap = tab('snapshot');
    await snap.getByText('创建快照').click();
    await snap.locator('[name=name]').fill('pending');
    await page.evaluate(() => window.pollSnapshot());
    assert.equal(await snap.locator('[name=name]').inputValue(), 'pending');
    assert.equal(gets.snapshot, 1);
    await page.click('.modal.show .close');
    await page.evaluate(() => window.pollSnapshot());
    await idle();
    assert.equal(gets.snapshot, 2);
    assert.equal(posts.length, 1);
}

(async () => {
    const browser = await chromium.launch();
    try {
        panels.other = '<div id="other-script"></div><script>$("#other-script").text("loaded")</script>';
        panels.broken = '';
        await exercise(browser, panels, cloud);
        await exercise(browser, nokvm, local);
        await exercise(browser, {
            nat_acl: panels.nat_acl,
            snapshot: modal('addModal', '创建快照', disk, 'createSnap') + '<table id="snap_table"><tr><td>创建中</td></tr></table>',
            security_groups: rules(['start_port', 'end_port', 'start_ip', 'end_ip', 'priority'].map(name => `<input name="${name}">`).join('')),
        }, variants);
    } finally {
        await browser.close();
    }
})().catch(error => { console.error(error); process.exitCode = 1; });
