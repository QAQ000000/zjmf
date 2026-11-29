const assert = require('node:assert/strict');
const {readFile, stat} = require('node:fs/promises');
const http = require('node:http');
const path = require('node:path');
const {parseArgs} = require('node:util');
const {chromium} = require('playwright');

const languages = [
    {display_flag: 'CN', display_name: '简体中文', file_name: 'zh', country_imgUrl: 'country/CN.png'},
    {display_flag: 'US', display_name: 'English', file_name: 'en', country_imgUrl: 'country/CN.png'},
];
const user = {id: 1, user_login: 'Fixture administrator', user_nickname: 'Fixture administrator'};
const menu = [{id: 10, url: '/fixture', title: 'Fixture menu', list: [
    {id: 101, url: '/annual-statistics', title: 'Fixture annual reports'},
    {id: 102, url: '/permissions-edit', title: 'Fixture permissions'},
]}];
const common = {
    company_name: 'Fixture company', admin: user.user_login, config: {}, rule: [],
    sale: [], seniorConfig: true, second_verify_admin: 0, second_verify_action_admin: [],
};
const namedRule = {id: 4, pid: 0, title: 'Fixture named rule', name: 'fixture.rule'};
const permissionRules = [namedRule, ...Array.from({length: 121}, (_, index) => ({
    id: 1000 + index, pid: 0, title: '', name: 'FixtureController::operation' + index,
}))];
const monthFigures = [100, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0];
const contentTypes = {
    '.html': 'text/html', '.js': 'application/javascript', '.css': 'text/css',
    '.svg': 'image/svg+xml', '.png': 'image/png', '.jpg': 'image/jpeg', '.woff': 'font/woff',
    '.woff2': 'font/woff2', '.ttf': 'font/ttf', '.mp3': 'audio/mpeg',
};
const pixel = Buffer.from('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+jS2gAAAAASUVORK5CYII=', 'base64');
const ok = data => ({status: 200, data});

async function startSite(root) {
    await stat(path.join(root, 'index.html'));
    const calls = [];
    const unmatched = [];
    const unexpected = [];
    let reportMode = 'error';
    let settleReports;
    const holdReports = new Promise(resolve => { settleReports = resolve; });
    const fixtures = {
        'GET community/configLang': () => ok(languages),
        'GET community/clientConfigLang': () => ok({languageSystem: 'CN'}),
        'GET login_page': () => ok({second_verify_admin: 0, second_verify_action_admin: []}),
        'POST login': () => ({status: 400, msg: 'Fixture login rejected'}),
        'GET common': () => ok(common),
        'GET common/info_notice': () => ok({info: ''}),
        'GET tablelist': () => ({status: 200, name: [], Client: []}),
        'GET system/info': () => ok({license_type: 1}),
        'GET system/commoninfo': () => ok({license_type: 1}),
        'GET system/lastversion': () => ok({}),
        'GET upgrade/version': () => ok({}),
        'GET rbac/2': () => ({status: 200, role: {name: 'Fixture role', remark: '', status: 1},
            auths: permissionRules, auth_select: [4, 1003], user: []}),
        'POST rbac/edit': () => ({status: 400, msg: 'Fixture role save rejected'}),
        'GET year_reports': async () => {
            await holdReports;
            return reportMode === 'error' ? {status: 400, msg: 'Fixture table unavailable'} :
                ok({year_count: [{date: '2025-01', income: 125, expenses: 25, last: 100}], year_count_num: 1});
        },
        'GET year_reports_chart': async () => {
            await holdReports;
            return reportMode === 'error' ? {status: 400, msg: 'Fixture chart unavailable'} :
                ok({all: {income: 125, expenses: 25, last: 100, currency_prefix: '¥', currency_code: 'CNY'},
                    chart: {years: ['2025年'], list: [{year: '2025', prefix: '¥', data: monthFigures}]}});
        },
    };
    const server = http.createServer(async (request, response) => {
        const url = new URL(request.url, 'http://127.0.0.1');
        const relative = decodeURIComponent(url.pathname.replace(/^\/admin\//, ''));
        try {
            if (url.pathname === '/admin/favicon.ico') {
                response.writeHead(404).end();
                return;
            }
            const file = path.resolve(root, relative || 'index.html');
            if (url.pathname.startsWith('/admin/') && file.startsWith(root + path.sep)) {
                const info = await stat(file).catch(() => null);
                if (info?.isFile()) {
                    response.writeHead(200, {'Content-Type': contentTypes[path.extname(file)] || 'application/octet-stream'});
                    response.end(await readFile(file));
                    return;
                }
            }
            const endpoint = request.method + ' ' + relative;
            if (endpoint === 'GET verify') {
                calls.push({endpoint, query: Object.fromEntries(url.searchParams)});
                response.writeHead(200, {'Content-Type': 'image/png'}).end(pixel);
                return;
            }
            if (fixtures[endpoint]) {
                let body = '';
                for await (const piece of request) body += piece;
                const query = Object.fromEntries(url.searchParams);
                if (query.request_time) {
                    assert.ok(/^\d{10,13}$/.test(query.request_time));
                    delete query.request_time;
                }
                if (body) {
                    body = request.headers['content-type']?.includes('application/json')
                        ? JSON.parse(body) : Object.fromEntries(new URLSearchParams(body));
                }
                calls.push({endpoint, query, body});
                response.writeHead(200, {'Content-Type': 'application/json'});
                response.end(JSON.stringify(await fixtures[endpoint]()));
                return;
            }
            unmatched.push(endpoint);
            response.writeHead(404, {'Content-Type': 'application/json'}).end('{}');
        } catch (error) {
            unexpected.push(error.message);
            response.destroy(error);
        }
    });
    await new Promise(resolve => server.listen(0, '127.0.0.1', resolve));
    return {
        url: `http://127.0.0.1:${server.address().port}/admin/`, calls, unmatched, unexpected,
        release() { settleReports(); },
        reportSuccess() { reportMode = 'success'; },
        close() {
            settleReports();
            return new Promise((resolve, reject) => server.close(error => error ? reject(error) : resolve()));
        },
    };
}

function stylesheet(locator, names) {
    return locator.evaluate((element, properties) =>
        Object.fromEntries(properties.map(name => [name, getComputedStyle(element)[name]])), names);
}

function normalizeAsset(url) {
    return new URL(url).pathname.replace(/\.[0-9a-f]{8,64}(?=\.(?:js|css)$)/, '');
}

async function collect(browser, root) {
    const site = await startSite(root);
    const contexts = [];
    const errors = [];
    const responseErrors = [];
    const external = [];
    const network = {};
    const origin = new URL(site.url).origin;
    async function pageFor(label, authenticated) {
        const context = await browser.newContext({viewport: {width: 1440, height: 900}, reducedMotion: 'reduce'});
        contexts.push(context);
        if (authenticated) {
            await context.addInitScript(initial => {
                for (const [key, value] of Object.entries(initial)) {
                    localStorage.setItem(key, value);
                }
            }, {token: 'fixture-token', menuList: JSON.stringify(menu), userInfo: JSON.stringify(user),
                common: JSON.stringify(common), showAside: 'true',
                zjmf_lang_type: 'CN', zjmf_lang_file_name: 'zh'});
        }
        await context.route('**/*', route => {
            if (new URL(route.request().url()).origin === origin) return route.continue();
            external.push(route.request().url());
            return route.abort();
        });
        const page = await context.newPage();
        page.setDefaultTimeout(6000);
        page.on('pageerror', error => errors.push(label + ' ' + error.message));
        const events = [];
        network[label] = events;
        page.on('request', request => events.push({request: normalizeAsset(request.url())}));
        page.on('response', response => {
            const url = new URL(response.url());
            if (response.status() >= 400 && url.pathname !== '/admin/favicon.ico') {
                responseErrors.push(`${label} ${response.status()} ${url.pathname}`);
            }
            if (['script', 'stylesheet'].includes(response.request().resourceType()) && response.ok()) {
                events.push({asset: normalizeAsset(response.url())});
            }
        });
        return page;
    }

    try {
        const login = await pageFor('login', false);
        await login.goto(site.url + '#/annual-statistics');
        await login.locator('.log_form').waitFor();
        assert.equal(new URL(login.url()).hash, '#/login');
        assert.ok(!site.calls.some(call => call.endpoint.startsWith('GET year_reports')));
        await login.waitForFunction(() => localStorage.getItem('zjmf_lang_type') === 'CN');
        const initialScripts = await login.locator('script[src]').evaluateAll(scripts => scripts.map(script => script.src));
        assert.equal(new URL(initialScripts[0]).pathname, '/admin/lang/zh.js');
        assert.ok(initialScripts.every(src => !src.endsWith('/config.js')));
        const loginStyle = await stylesheet(login.locator('.log_form'), ['display', 'width', 'paddingTop']);
        const username = login.locator('.log_form input[type="text"]').first();
        const password = login.locator('.log_form input[type="password"]');
        await username.fill('fixture-admin');
        await password.fill('fake-secret');
        await login.locator('.log_form .captcha input').fill('1234');
        await password.press('Enter');
        await login.getByText('Fixture login rejected', {exact: true}).waitFor();
        const loginAttempts = site.calls.filter(call => call.endpoint === 'POST login');
        assert.equal(loginAttempts.length, 1);
        assert.equal(loginAttempts[0].body.username, 'fixture-admin');
        assert.equal(loginAttempts[0].body.captcha, '1234');
        assert.equal(loginAttempts[0].query.languagesys, 'CN');

        const annual = await pageFor('annual', true);
        await annual.goto(site.url + '#/annual-statistics');
        await annual.locator('.charts_loading').waitFor();
        await annual.locator('.el-table__empty-text .el-icon-loading').waitFor();
        const annualStyle = await stylesheet(annual.locator('.chart-limit'), ['height', 'position', 'overflow']);
        await annual.setViewportSize({width: 1400, height: 900});
        site.release();
        await annual.locator('.chart-limit').getByRole('alert').filter({hasText: 'Fixture chart unavailable'}).waitFor();
        await annual.locator('.el-table__empty-text').getByText('Fixture table unavailable', {exact: true}).waitFor();
        await annual.locator('.charts_loading').waitFor({state: 'detached'});
        await annual.locator('.el-table__empty-text .el-icon-loading').waitFor({state: 'detached'});

        site.reportSuccess();
        await annual.reload();
        await annual.getByRole('row').filter({hasText: '2025-01'}).waitFor();
        await annual.locator('#yearsChart canvas').waitFor();
        const row = await annual.getByRole('row').filter({hasText: '2025-01'}).innerText();
        assert.match(row, /¥125/);
        assert.match(row, /¥100/);
        const chartSize = await stylesheet(annual.locator('#yearsChart'), ['height', 'width']);
        const shell = annual.locator('.home_main');
        const shellStyle = await stylesheet(shell, ['paddingTop', 'paddingLeft', 'overflow']);
        await annual.locator('.home_header .top').waitFor();
        await annual.locator('.home_aside').waitFor();
        await annual.locator('.aside_box img.fold').click();
        await annual.locator('.home_aside').waitFor({state: 'detached'});
        await annual.locator('.aside_box img.unfold').click();
        await annual.locator('.home_aside').waitFor();
        const reportCalls = site.calls.filter(({endpoint}) => endpoint.startsWith('GET year_reports'));
        assert.equal(reportCalls.filter(call => call.endpoint === 'GET year_reports').length, 2);
        assert.equal(reportCalls.filter(call => call.endpoint === 'GET year_reports_chart').length, 2);
        assert.ok(reportCalls.filter(call => call.endpoint === 'GET year_reports').every(call => call.query.limit === '50'));

        const permissions = await pageFor('permissions', true);
        await permissions.goto(site.url + '#/permissions-edit?id=2');
        const tree = permissions.locator('.el-tree').first();
        await tree.getByText('Fixture named rule', {exact: true}).waitFor();
        await tree.locator('.el-checkbox.is-checked').first().waitFor();
        const rootNodes = await tree.locator(':scope > .el-tree-node').count();
        assert.equal(rootNodes, 2, 'the unnamed batch section shares the root with the named permission');
        assert.equal(await tree.locator('.el-tree-node.is-expanded').count(), 0);
        await tree.getByText('其他接口权限', {exact: true}).locator('..').locator('.el-tree-node__expand-icon').click();
        await tree.getByText('接口权限（1–100）', {exact: true}).waitFor();
        await tree.getByText('接口权限（101–121）', {exact: true}).waitFor();
        const permissionStyle = await stylesheet(permissions.locator('.topform_wrap'), ['paddingBottom', 'borderTopWidth', 'display']);
        await permissions.locator('.topform_wrap input').nth(2).fill('operation3');
        await tree.getByText('Fixture named rule', {exact: true}).waitFor({state: 'hidden'});
        await permissions.locator('.topform_wrap input').nth(2).fill('');
        await tree.getByText('Fixture named rule', {exact: true}).waitFor();
        await permissions.locator('.topform_wrap button').first().click();
        await permissions.locator('.bottomOperationAdd button').first().click();
        await permissions.getByText('Fixture role save rejected', {exact: true}).waitFor();
        const saves = site.calls.filter(call => call.endpoint === 'POST rbac/edit');
        assert.equal(saves.length, 1);
        const submitted = saves[0].body.auth.slice().sort((a, b) => a - b);
        assert.deepEqual(submitted, permissionRules.map(rule => rule.id).sort((a, b) => a - b));
        assert.equal(saves[0].body.name, 'Fixture role');
        assert.equal(saves[0].body.id, '2');

        const orderChecks = [
            ['login', '/admin/login_page', ['/admin/lang/zh.js', '/admin/js/Login~', '/admin/css/Login~']],
            ['annual', '/admin/year_reports_chart', ['/admin/js/Home~', '/admin/js/AnnualStatistics~', '/admin/css/AnnualStatistics~']],
            ['permissions', '/admin/rbac/2', ['/admin/js/Home~', '/admin/js/PermissionsEdit~', '/admin/css/PermissionsEdit~']],
        ];
        for (const [label, endpoint, requires] of orderChecks) {
            const events = network[label];
            const endpointIndex = events.findIndex(event => event.request === endpoint);
            assert.ok(endpointIndex >= 0, 'observed ' + endpoint);
            for (const prefix of requires) {
                assert.ok(events.slice(0, endpointIndex).some(event => event.asset?.startsWith(prefix)),
                    prefix + ' loaded before ' + endpoint);
            }
        }
        assert.deepEqual(site.unmatched, [], 'unexpected HTTP requests');
        assert.deepEqual(site.unexpected, [], 'HTTP fixture errors');
        assert.deepEqual(errors, [], 'uncaught browser errors');
        assert.deepEqual(responseErrors, [], 'resource or API request failures');
        return {
            initialScripts: initialScripts.map(normalizeAsset),
            assets: Object.fromEntries(Object.entries(network).map(([label, events]) => [label,
                [...new Set(events.filter(event => event.asset).map(event => event.asset))].sort()])),
            external: [...new Set(external)].sort(),
            login: {username: loginAttempts[0].body.username, method: loginAttempts[0].endpoint, style: loginStyle},
            annual: {row, style: annualStyle, chartSize, shellStyle,
                requests: reportCalls.map(({endpoint, query}) => ({endpoint, query})).sort((a, b) => a.endpoint.localeCompare(b.endpoint))},
            permissions: {rootNodes, submitted, style: permissionStyle},
        };
    } catch (error) {
        throw new Error(root + '\n' + error.message + '\nBrowser errors: ' + errors.join(' | ') +
            '\nHTTP failures: ' + responseErrors.join(' | ') +
            '\nUnmatched requests: ' + site.unmatched.join(' | ') +
            '\nFixture errors: ' + site.unexpected.join(' | ') +
            '\nAPI calls: ' + site.calls.map(call => call.endpoint).join(', '), {cause: error});
    } finally {
        for (const context of contexts) await context.close();
        await site.close();
    }
}

async function main() {
    const {values} = parseArgs({options: {baseline: {type: 'string'}, candidate: {type: 'string'}}});
    assert.ok(values.baseline && values.candidate, 'Supply --baseline <directory> and --candidate <directory>');
    const browser = await chromium.launch({executablePath: process.env.PLAYWRIGHT_CHROMIUM_EXECUTABLE});
    try {
        const baseline = await collect(browser, path.resolve(values.baseline));
        const candidate = await collect(browser, path.resolve(values.candidate));
        assert.deepEqual(candidate, baseline);
        console.log('PASS Playwright login, shell, annual report and permission tree equivalence');
    } finally {
        await browser.close();
    }
}

main().catch(error => { console.error(error); process.exitCode = 1; });
