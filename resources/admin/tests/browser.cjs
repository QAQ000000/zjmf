const assert = require('node:assert/strict');
const {execFile} = require('node:child_process');
const {mkdtemp, readFile, rm, stat} = require('node:fs/promises');
const os = require('node:os');
const http = require('node:http');
const path = require('node:path');
const {parseArgs, promisify} = require('node:util');
const {chromium} = require('playwright');
const patches = require('./browser-patches.cjs');
const operations = require('./browser-operations.cjs');
const orderSales = require('./browser-order-sales.cjs');
const sessions = require('./browser-sessions.cjs');
const {navigation} = require('./menu-fixture.cjs');
const csrf = require('./browser-csrf.cjs');
const htmlBoundaries = require('./browser-html-boundaries.cjs');
const productBatch = require('./browser-product-batch.cjs');
const runPhp = promisify(execFile);

const languages = [
    {display_flag: 'CN', display_name: '简体中文', file_name: 'zh', country_imgUrl: 'country/CN.png'},
    {display_flag: 'US', display_name: 'English', file_name: 'en', country_imgUrl: 'country/CN.png'},
    {display_flag: 'HK', display_name: '繁體中文', file_name: 'zh-hk', country_imgUrl: 'country/CN.png'},
];
const user = {id: 1, user_login: 'Fixture administrator', user_nickname: 'Fixture administrator'};
const menu = navigation([{id: 10, name: 'fixture.reports', url: '/fixture', title: 'Fixture menu', list: [
    {id: 101, url: '/annual-statistics', title: 'Fixture annual reports'},
    {id: 102, url: '/permissions-edit', title: 'Fixture permissions'},
    {id: 103, url: '/revenue-ranking', title: 'Fixture revenue ranking'},
    {id: 104, url: '/customer-withdrawal', title: 'Fixture withdrawals'},
]}]);
const common = {
    company_name: 'Fixture company', admin: user.user_login, domain: 'http://fixture.invalid', config: {}, rule: [],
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
    '.woff2': 'font/woff2', '.ttf': 'font/ttf', '.eot': 'application/vnd.ms-fontobject',
    '.mp3': 'audio/mpeg', '.gif': 'image/gif', '.ico': 'image/x-icon',
};
const pixel = Buffer.from('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+jS2gAAAAASUVORK5CYII=', 'base64');
const ok = data => ({status: 200, data});

async function startSite(root, frozen) {
    await stat(path.join(root, 'index.html'));
    const calls = [];
    const unmatched = [];
    const unexpected = [];
    const flows = new Map();
    const laravelFixture = await mkdtemp(path.join(os.tmpdir(), 'zjmf-admin-laravel-fixture-'));
    let reportMode = 'error';
    let settleReports;
    const holdReports = new Promise(resolve => { settleReports = resolve; });
    const fixtures = {
        'GET community/configLang': () => ok(languages),
        'GET community/clientConfigLang': () => ok({languageSystem: 'CN'}),
        'GET login_page': () => ok({second_verify_admin: 0, second_verify_action_admin: []}),
        'GET auth/methods': () => ok({email_code: false, passkey: false}),
        'POST login': ({body, flow}) => {
            if (body.captcha !== '1234' || !['fixture-operator', 'fixture-restricted'].includes(body.username)) {
                return {status: 400, msg: 'Fixture login rejected'};
            }
            flow.restricted = body.username === 'fixture-restricted';
            flow.authenticated = true;
            return {status: 200, msg: 'Fixture signed in', data: {
                user: {id: flow.restricted ? 3 : 2, user_login: body.username, user_nickname: body.username, language: 'CN'},
                rule: menuFor(flow),
            }};
        },
        [(frozen ? 'GET' : 'POST') + ' logout']: ({flow}) => {
            flow.authenticated = false;
            return ok({});
        },
        [(frozen ? 'GET' : 'POST') + ' common']: ({flow}) => ({...ok(flow.common ?? common), per_page_limit: 50}),
        'GET system/systemAuthRuleLanguage': ({flow}) => ok(menuFor(flow)),
        'GET user/edit_self_info_page': () => ok({user: {language: 'CN'}}),
        'GET common/info_notice': () => ok({info: ''}),
        'GET tablelist': () => ({status: 200, name: [], data: {Client: [], Products: [], Tickets: [], Invoice: [], Orders: []}}),
        'GET system/info': async ({flow}) => {
            if (flow.enforceSession) await new Promise(resolve => setTimeout(resolve, 100));
            return ok({install_version: '3.5.8'});
        },
        'GET system/commoninfo': () => ok({install_version: '3.5.8'}),
        'GET system/lastversion': () => ok({last_version: '3.5.8'}),
        'GET upgrade/version': () => ok({last_version: '3.5.8'}),
        'GET rbac/2': ({flow}) => flow.restricted ? {status: 401, name: 'Fixture roles', msg: 'Fixture permission denied'} : ({status: 200, role: {name: 'Fixture role', remark: '', status: 1},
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
    function menuFor(flow) {
        if (!flow.restricted) return menu;
        return [{...menu[0], list: [menu[0].list[0]]}];
    }

    const server = http.createServer(async (request, response) => {
        const url = new URL(request.url, 'http://127.0.0.1');
        const pathname = decodeURIComponent(url.pathname.replace(/^\/admin\//, ''));
        const relative = pathname.replace(/^fixture-api\//, '');
        const flowLabel = request.headers.cookie?.match(/(?:^|; )admin_fixture=([^;]+)/)?.[1];
        const flow = flows.get(flowLabel) ?? {};
        try {
            if (!frozen && flowLabel === 'csrf-live' && [
                '/__test__/browser/csrf/form', '/admin/login', '/admin/logout', '/admin/upgrade/checkupdatecopy',
            ].includes(url.pathname)) {
                await csrf.serve(request, response, laravelFixture);
                return;
            }
            if (['/browser-csrf.js', '/alternative-auth.js', '/vendor/simplewebauthn/browser.min.js'].includes(url.pathname)) {
                response.writeHead(200, {'Content-Type': 'application/javascript'});
                response.end(await readFile(path.join(__dirname, '../../../public', url.pathname)));
                return;
            }
            if (url.pathname === '/favicon.ico' ||
                (url.pathname === '/admin/favicon.ico' && !(await stat(path.join(root, 'favicon.ico')).catch(() => null)))) {
                response.writeHead(200, {'Content-Type': 'image/png'}).end(pixel);
                return;
            }
            const file = path.resolve(root, pathname || 'index.html');
            if (url.pathname.startsWith('/admin/') && file.startsWith(root + path.sep)) {
                const info = await stat(file).catch(() => null);
                if (info?.isFile()) {
                    const headers = {'Content-Type': contentTypes[path.extname(file)] || 'application/octet-stream'};
                    if (!frozen && !pathname) headers['Set-Cookie'] = 'XSRF-TOKEN=fixture-xsrf; Path=/; SameSite=Lax';
                    response.writeHead(200, headers);
                    let content = await readFile(file);
                    if (!pathname && url.searchParams.has('fixture-config')) {
                        content = content.toString().replace('</head>', '<script src="config.js"></script></head>');
                    }
                    if (pathname === 'config.js' && flowLabel === 'config') {
                        const base = 'http://' + request.headers.host + '/admin/fixture-api';
                        content = content.toString().replace(/^window\.global\s*=.*$/m, 'window.global = ' + JSON.stringify(base));
                    }
                    response.end(content);
                    return;
                }
            }
            const endpoint = request.method + ' ' + relative;
            if (endpoint === 'GET verify' && !flow.fixtures?.[endpoint]) {
                calls.push({endpoint, query: Object.fromEntries(url.searchParams)});
                if (url.searchParams.get('format') === 'json') {
                    response.writeHead(200, {'Content-Type': 'application/json'}).end(JSON.stringify({
                        status: 200, data: {required: true, driver: 'image', challenge: {image: 'data:image/png;base64,' + pixel.toString('base64')}},
                    }));
                    return;
                }
                response.writeHead(200, {'Content-Type': 'image/png'}).end(pixel);
                return;
            }
            const actualCommon = !frozen && relative === 'common' && flowLabel === 'restricted';
            if (request.method === 'GET' && actualCommon) {
                const php = process.env.ZJMF_FRONTEND_PHP ?? 'php';
                const {stdout} = await runPhp(php, [
                    path.join(__dirname, 'laravel-plugin-fixture.php'), laravelFixture,
                    url.pathname + url.search, 'restricted', root,
                ], {timeout: 10000});
                const result = JSON.parse(stdout);
                response.writeHead(result.status, {'Content-Type': result.type}).end(result.body);
                return;
            }
            if (flow.enforceSession && flow.authenticated === false && relative === 'common') {
                response.writeHead(200, {'Content-Type': 'application/json'}).end(JSON.stringify({status: 405}));
                return;
            }
            const handler = flow.fixtures?.[endpoint] ?? fixtures[endpoint] ??
                patches.fixtures[endpoint] ?? operations.fixtures[endpoint];
            if (handler) {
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
                if (!frozen && /^(POST login|POST logout)$/.test(endpoint)) {
                    assert.equal(request.headers['x-xsrf-token'], 'fixture-xsrf');
                }
                calls.push({endpoint, query, body, flow: flowLabel, path: url.pathname});
                response.writeHead(200, {'Content-Type': 'application/json'});
                response.end(JSON.stringify(await handler({query, body, request, flow})));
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
        url: `http://127.0.0.1:${server.address().port}/admin/`, calls, unmatched, unexpected, flows,
        release() { settleReports(); },
        reportSuccess() { reportMode = 'success'; },
        async close() {
            settleReports();
            await new Promise((resolve, reject) => server.close(error => error ? reject(error) : resolve()));
            await rm(laravelFixture, {recursive: true, force: true});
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

async function collect(browser, root, frozen = false, htmlOnly = false, addOrderOnly = false, productBatchOnly = false, editorOnly = false, sessionsOnly = false) {
    const site = await startSite(root, frozen);
    const contexts = [];
    const errors = [];
    const responseErrors = [];
    const external = [];
    const network = {};
    const origin = new URL(site.url).origin;
    const consoleErrors = [];
    const rejected = [];
    async function pageFor(label, authenticated, options = {}) {
        const context = await browser.newContext({viewport: {width: 1440, height: 900}, reducedMotion: 'reduce'});
        contexts.push(context);
        site.flows.set(label, {authenticated, common: options.common, fixtures: options.fixtures, enforceSession: options.enforceSession});
        await context.addCookies([{name: 'admin_fixture', value: label, url: origin}]);
        if (authenticated || options.storage) {
            const initial = authenticated ? {
                token: 'fixture-token', menuList: JSON.stringify(menu), userInfo: JSON.stringify(user),
                common: JSON.stringify(common), showAside: 'true', activeNav: JSON.stringify(menu[0].list),
                zjmf_lang_type: 'CN', zjmf_lang_file_name: 'zh', zjmf_lang_country_imgUrl: 'country/CN.png',
            } : {};
            await context.addInitScript(({siteOrigin, values}) => {
                if (location.origin !== siteOrigin) return;
                if (sessionStorage.getItem('__admin_fixture_seeded')) return;
                for (const [key, value] of Object.entries(values)) localStorage.setItem(key, value);
                sessionStorage.setItem('__admin_fixture_seeded', '1');
            }, {siteOrigin: origin, values: {...initial, ...options.storage}});
        }
        await context.exposeFunction('__adminFixtureRejection', reason => rejected.push({label, reason}));
        await context.addInitScript(() => {
            window.addEventListener('unhandledrejection', event => {
                window.__adminFixtureRejection(event.reason?.message ?? String(event.reason));
            });
        });
        await context.route('**/*', route => {
            const url = new URL(route.request().url());
            if (url.origin === origin) return route.continue();
            external.push(url.href);
            return route.abort();
        });
        const events = [];
        network[label] = events;
        context.on('page', page => {
            page.setDefaultTimeout(8000);
            page.on('pageerror', error => errors.push(label + ' ' + error.message));
            page.on('console', message => {
                if (message.type() === 'error') consoleErrors.push({label, text: message.text(), ...message.location()});
            });
            page.on('request', request => events.push({request: normalizeAsset(request.url())}));
            page.on('response', response => {
                const url = new URL(response.url());
                if (response.status() >= 400) responseErrors.push(label + ' ' + response.status() + ' ' + url.pathname);
                if (['script', 'stylesheet'].includes(response.request().resourceType()) && response.ok()) {
                    events.push({asset: normalizeAsset(response.url())});
                }
            });
        });
        return context.newPage();
    }

    try {
        if (sessionsOnly) {
            site.reportSuccess();site.release();
            await sessions.exercise({site, pageFor, stylesheet, frozen});
            assert.deepEqual([...site.unmatched, ...site.unexpected, ...errors, ...consoleErrors, ...rejected, ...responseErrors, ...external], [], 'session browser errors');
            return;
        }
        if (editorOnly) {
            await operations.createTicket(site, pageFor, stylesheet, frozen);
            if (!frozen) await require('./browser-editor.cjs').verifyEmail(site, pageFor);
            assert.deepEqual([...site.unmatched, ...site.unexpected, ...errors, ...consoleErrors, ...rejected, ...responseErrors, ...external], [], 'editor browser errors');
            return;
        }
        if (productBatchOnly) {
            await productBatch.exercise({site, pageFor});
            assert.deepEqual(site.unmatched, [], 'unexpected HTTP requests');
            assert.deepEqual(site.unexpected, [], 'HTTP fixture errors');
            assert.deepEqual([...errors, ...consoleErrors, ...rejected, ...responseErrors, ...external], [], 'browser errors');
            return;
        }
        if (addOrderOnly) {
            await operations.verifyAddOrderRecovery(site, pageFor);
            await operations.verifyAddOrderBilling(site, pageFor);
            assert.deepEqual(rejected, [], 'unhandled browser rejections');
            assert.deepEqual(errors, [], 'uncaught browser errors');
            assert.deepEqual(responseErrors, ['add-order-recovery 500 /admin/orders/set_config']);
            assert.deepEqual(site.unmatched, [], 'unexpected HTTP requests');
            assert.deepEqual(site.unexpected, [], 'HTTP fixture errors');
            return;
        }
        if (htmlOnly) {
            await htmlBoundaries.exercise({site, pageFor});
            assert.deepEqual(site.unmatched, [], 'unexpected HTTP requests');
            assert.deepEqual(site.unexpected, [], 'HTTP fixture errors');
            assert.deepEqual([...errors, ...consoleErrors, ...rejected, ...responseErrors, ...external], [], 'browser errors');
            return;
        }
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
        assert.equal(loginAttempts[0].path, '/admin/login');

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
        const chart = await annual.locator('#yearsChart').evaluate(element => {
            let root = element;
            while (root && !root.__vue__) root = root.parentElement;
            const instance = root.__vue__.$echarts.getInstanceByDom(element);
            return {series: instance.getOption().series.map(item => item.data),
                displayItems: instance.getZr().storage.getDisplayList().length};
        });
        assert.deepEqual(chart.series, [monthFigures]);
        assert.ok(chart.displayItems > 0);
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

        const patchFlows = await patches.exercise({
            site, stylesheet, frozen, pageFor: (label, authenticated, options) =>
                pageFor(label, authenticated, {...options, fixtures: patches.fixtures}),
        });
        const operationFlows = await operations.exercise({
            site, stylesheet, frozen, pageFor: (label, authenticated, options) =>
                pageFor(label, authenticated, {...options, fixtures: operations.fixtures}),
        });

        const sessionFlows = await sessions.exercise({site, pageFor, stylesheet, frozen});
        if (!frozen) {
            await require('./browser-editor.cjs').verifyEmail(site, pageFor);
            await orderSales.verifyOrderActions(site, pageFor);
            await orderSales.verifySalesFilters(site, pageFor);
            await orderSales.verifySalesLabels(site, pageFor);
            await productBatch.exercise({site, pageFor});
            await htmlBoundaries.exercise({site, pageFor});
            const context = await browser.newContext();
            contexts.push(context);
            await context.addCookies([{name: 'admin_fixture', value: 'csrf-live', url: origin}]);
            await csrf.exercise(await context.newPage(), site.url);
        }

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
        if (frozen) {
            // Frozen product edit emits empty debug output and cancels one duplicate GET.
            // On login the version lookup can also be canceled as the authenticated route opens.
            assert.deepEqual(rejected, [
                {label: 'product-edit', reason: '取消重复请求'},
                {label: 'operator', reason: '路由跳转取消请求'},
                {label: 'restricted', reason: '路由跳转取消请求'},
            ]);
            assert.deepEqual(errors, ['product-edit r', 'operator r', 'restricted r']);
            const debug = consoleErrors.filter(error => error.label === 'product-edit');
            assert.equal(debug.length, 2);
            assert.ok(debug.every(error => error.text === '' &&
                new URL(error.url).pathname === '/admin/js/EditProduct~ca2dc83e.8e0820b5.js' &&
                error.lineNumber === 0 && error.columnNumber === 49906));
            const reported = consoleErrors.filter(error => error.label !== 'product-edit');
            assert.ok(reported.every(error => ['operator', 'restricted'].includes(error.label) && error.text === 'r' &&
                new URL(error.url).pathname === '/admin/js/vendors~app~d2305125.9689499b.js' &&
                error.lineNumber === 6 && error.columnNumber === 12040));
        } else {
            assert.deepEqual(rejected, [], 'unhandled browser rejections');
            assert.deepEqual(errors, [], 'uncaught browser errors');
            assert.deepEqual(consoleErrors, [], 'unexpected console errors');
        }
        assert.deepEqual(responseErrors, [], 'resource or API request failures');
        assert.deepEqual(external, [], 'unexpected external requests');
        return {
            initialScripts: initialScripts.map(normalizeAsset),
            assets: Object.fromEntries(Object.entries(network)
                .filter(([label]) => !['sales-labels', 'sales-filters'].includes(label) &&
                    label !== 'email-editor' && !label.startsWith('actions-') && !label.startsWith('html-'))
                .map(([label, events]) => [label, [...new Set(events.filter(event => event.asset).map(event => event.asset))].sort()])),
            external: [...new Set(external)].sort(),
            login: {username: loginAttempts[0].body.username, method: loginAttempts[0].endpoint, style: loginStyle},
            annual: {row, style: annualStyle, chartSize, shellStyle,
                requests: reportCalls.map(({endpoint, query}) => ({endpoint, query})).sort((a, b) => a.endpoint.localeCompare(b.endpoint))},
            permissions: {rootNodes, submitted, style: permissionStyle},
            patchFlows, operationFlows, sessionFlows,
        };
    } catch (error) {
        throw new Error(root + '\n' + error.message + '\nBrowser errors: ' + errors.join(' | ') +
            '\nConsole errors: ' + JSON.stringify(consoleErrors) + '\nHTTP failures: ' + responseErrors.join(' | ') +
            '\nUnmatched requests: ' + site.unmatched.join(' | ') +
            '\nFixture errors: ' + site.unexpected.join(' | ') +
            '\nAPI calls: ' + site.calls.map(call => call.endpoint).join(', '), {cause: error});
    } finally {
        for (const context of contexts) await context.close();
        await site.close();
    }
}

async function main() {
    const {values} = parseArgs({options: {
        baseline: {type: 'string'}, candidate: {type: 'string'}, 'html-only': {type: 'boolean'}, 'add-order-only': {type: 'boolean'},
        'product-batch-only': {type: 'boolean'}, 'editor-only': {type: 'boolean'}, 'sessions-only': {type: 'boolean'},
    }});
    assert.ok(values.candidate && (values.baseline || values['html-only'] || values['add-order-only'] || values['product-batch-only'] || values['editor-only'] || values['sessions-only']),
        'Supply --candidate <directory> and one of --baseline <directory>, --html-only, --add-order-only, --product-batch-only, --editor-only, or --sessions-only');
    const browser = await chromium.launch({executablePath: process.env.PLAYWRIGHT_CHROMIUM_EXECUTABLE});
    try {
        if (values['sessions-only']) {
            await collect(browser, path.resolve(values.candidate), false, false, false, false, false, true);
            console.log('PASS Playwright admin login, menu identity, permissions, languages and resource refresh');
            return;
        }
        if (values['editor-only']) {
            await collect(browser, path.resolve(values.candidate), false, false, false, false, true);
            console.log('PASS Playwright admin ticket and email editors');
            return;
        }
        if (values['product-batch-only']) {
            await collect(browser, path.resolve(values.candidate), false, false, false, true);
            console.log('PASS Playwright admin product batch selection, partial edits, recovery, and submission');
            return;
        }
        if (values['add-order-only']) {
            await collect(browser, path.resolve(values.candidate), false, false, true);
            console.log('PASS Playwright admin add-order configuration, periods, failure recovery, race, and submission');
            return;
        }
        if (values['html-only']) {
            await collect(browser, path.resolve(values.candidate), false, true);
            console.log('PASS Playwright admin HTML boundaries');
            return;
        }
        const baseline = await collect(browser, path.resolve(values.baseline), true);
        const candidate = await collect(browser, path.resolve(values.candidate));
        assert.ok(candidate.assets.login.includes('/alternative-auth.js'));
        assert.equal(candidate.initialScripts.filter(asset => asset === '/alternative-auth.js').length, 1);
        candidate.initialScripts = candidate.initialScripts.filter(asset => asset !== '/alternative-auth.js');
        assert.deepEqual(candidate.sessionFlows.config, [...baseline.sessionFlows.config, '/admin/fixture-api/auth/methods'].sort());
        candidate.sessionFlows.config = candidate.sessionFlows.config.filter(path => path !== '/admin/fixture-api/auth/methods');
        for (const [label, assets] of Object.entries(candidate.assets)) {
            assert.ok(!assets.some(asset => asset.startsWith('/admin/tinymce/')), label);
            candidate.assets[label] = assets.filter(asset => asset !== '/alternative-auth.js' && !asset.startsWith('/admin/hugerte/'));
        }
        assert.deepEqual(candidate.login.style, {display: 'block', width: '368px', paddingTop: '36px'});
        baseline.login.style = candidate.login.style;
        for (const [label, assets] of Object.entries(baseline.assets)) {
            baseline.assets[label] = assets.filter(asset => !asset.startsWith('/admin/tinymce/'));
        }
        candidate.initialScripts = candidate.initialScripts.filter(asset => !asset.startsWith('/admin/hugerte/'));
        assert.deepEqual(candidate, baseline);
        console.log('PASS Playwright frozen and rebuilt admin workflows');
    } finally {
        await browser.close();
    }
}

if (require.main === module) main().catch(error => { console.error(error); process.exitCode = 1; });
module.exports = {startSite};
