const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const {parseArgs} = require('node:util');
const {chromium} = require('../../resources/admin/node_modules/playwright');
const {createApplication} = require('./support/application.cjs');
const {observe} = require('./support/browser-guard.cjs');
const {observeRequests} = require('./support/admin-sweep-contract.cjs');

async function main() {
    const {values} = parseArgs({options: {candidate: {type: 'string'}, output: {type: 'string'}}});
    const output = path.resolve(values.output || 'output/playwright/catalog-' + Date.now());
    fs.mkdirSync(output, {recursive: true});assert.equal(fs.readdirSync(output).length, 0);
    const save = (name, value) => fs.writeFileSync(path.join(output, name + '.json'), JSON.stringify(value, null, 2));
    const app = await createApplication({candidate: values.candidate, output});
    let browser, admin, guest, page, visitor, guard, guestGuard;
    const phases = [], expected404Console = [];
    try {
        const fixture = await app.scenario('catalog', {step: 'seed', domain: app.url});
        save('fixture', fixture);
        browser = await chromium.launch({executablePath: process.env.PLAYWRIGHT_CHROMIUM_EXECUTABLE});
        admin = await browser.newContext({viewport: {width: 1440, height: 1100}});
        guest = await browser.newContext({javaScriptEnabled: false, viewport: {width: 1440, height: 1100}});
        guard = observe(admin, app.url);await guard.install();
        // Public HTML is also checked with scripting disabled and without administrator cookies.
        guestGuard = observe(guest, app.url);await guestGuard.install();
        await admin.addInitScript(() => {
            if (!/^https?:$/.test(location.protocol)) return;
            localStorage.setItem('zjmf_lang_type', 'CN');localStorage.setItem('zjmf_lang_file_name', 'zh');
        });
        page = await admin.newPage();page.setDefaultTimeout(20000);
        visitor = await guest.newPage();visitor.setDefaultTimeout(20000);
        const groupPath = `/catalog/groups/${fixture.product_group_id}`;
        const productPath = `/catalog/products/${fixture.product_id}`;
        const mark = name => {phases.push(name);guard.step(name);guestGuard.step(name);};
        const checkResponse = async response => {
            assert.equal(response.status(), 200);
            const body = await response.json();assert.equal(body.status, 200, JSON.stringify(body));return body;
        };
        const field = (scope, label) => scope.locator('.el-form-item').filter({has: page.locator('.el-form-item__label')
            .filter({hasText: new RegExp('^' + label + '$')})});
        const fill = async (scope, label, value) => {
            const input = field(scope, label).locator('input,textarea').first();
            await input.fill(value);await input.blur();assert.equal(await input.inputValue(), value);
        };
        const mode = async (scope, label) => scope.locator('.el-radio').filter({hasText: new RegExp('^' + label + '$')}).click();
        const refused = async urlPath => {
            guestGuard.expect({method: 'GET', path: urlPath, http: 404});
            const start = guestGuard.violations.length, mirrors = [];
            const onConsole = message => {
                if (message.type() === 'error' && message.location().url === app.url + urlPath
                    && message.text() === 'Failed to load resource: the server responded with a status of 404 (Not Found)') mirrors.push(message.text());
            };
            visitor.on('console', onConsole);
            let response;
            try {response = await visitor.goto(app.url + urlPath);}
            finally {visitor.off('console', onConsole);}
            assert.equal(response.status(), 404, urlPath);
            // Chromium mirrors a deliberately requested 404 document in the console.
            // Match that document's exact URL and response before consuming the mirror.
            assert.ok(mirrors.length <= 1, 'A single expected document refusal may have at most one console mirror');
            for (const message of mirrors) {
                const index = guestGuard.violations.findIndex((entry, index) => index >= start && entry.kind === 'console.error' && entry.message === message);
                assert.ok(index >= start);
                expected404Console.push({path: urlPath, http: response.status(), ...guestGuard.violations.splice(index, 1)[0]});
            }
        };
        const document = async (urlPath, label) => {
            const response = await guest.request.get(app.url + urlPath + '.md');
            assert.equal(response.status(), 200);
            assert.match(response.headers()['content-type'], /text\/markdown/);
            assert.equal(response.headers()['x-robots-tag'], 'noindex, follow');
            assert.equal(response.headers().link, `<${app.url + urlPath}>; rel="canonical"`);
            const text = await response.text();fs.writeFileSync(path.join(output, label + '.md'), text);return text;
        };
        const publicPage = async (urlPath, label, expected) => {
            const response = await visitor.goto(app.url + urlPath);
            assert.equal(response.status(), 200);
            assert.ok(response.headers()['cache-control'].split(/,\s*/).includes('no-store'));
            assert.doesNotMatch(response.headers()['cache-control'], /(?:s-maxage|max-age)=/);
            assert.equal(await visitor.title(), expected.title);
            assert.equal(await visitor.locator('meta[name=description]').getAttribute('content'), expected.description);
            assert.equal(await visitor.locator('link[rel=canonical]').getAttribute('href'), app.url + urlPath);
            const text = await visitor.locator('article').innerText();
            for (const value of expected.text || []) assert.ok(text.includes(value), `${label}: missing ${value}`);
            const structured = JSON.parse(await visitor.locator('script[type="application/ld+json"]').textContent());
            if (expected.price) {
                const product = structured['@graph'].find(item => item['@type'] === 'Product');
                assert.equal(product.offers.length, 1, 'The monthly fixture must not acquire another sale cycle');
                assert.equal(product.offers[0].price, expected.price);
                assert.equal(product.offers[0].priceCurrency, 'CNY');
                assert.equal(product.sku, String(fixture.product_id));
            }
            fs.writeFileSync(path.join(output, label + '.html'), await response.text());
            save(label, {title: await visitor.title(), structured, text});
            return text;
        };
        const openGroup = async () => {
            const requests = observeRequests(page);
            try {
                await page.goto(app.url + '/admin/#/product-server');
                const row = page.locator('.el-table__row').filter({has: page.locator(`[data-batch-row="group-${fixture.product_group_id}"]`)});
                await row.waitFor();await requests.settle();
                const ready = page.waitForResponse(response => new URL(response.url()).pathname === '/admin/edit_product_group_page');
                await row.getByRole('button', {name: '编辑', exact: true}).click();await checkResponse(await ready);
                const dialog = page.locator('.el-dialog__wrapper:visible');
                await dialog.locator('.catalog-publication-settings').waitFor();await requests.settle();
                return dialog;
            } finally {requests.close();}
        };
        const saveGroup = async dialog => {
            const response = page.waitForResponse(response => new URL(response.url()).pathname === '/admin/save_product_group' && response.request().method() === 'POST');
            await dialog.getByRole('button', {name: '确定', exact: true}).click();await checkResponse(await response);
            await dialog.waitFor({state: 'hidden'});
        };
        const openProduct = async () => {
            const requests = observeRequests(page);
            try {
                const ready = page.waitForResponse(response => new URL(response.url()).pathname === `/admin/edit_product_page/${fixture.product_id}`);
                const url = app.url + `/admin/#/edit-product?id=${fixture.product_id}&prePage=other`;
                if (page.url() === url) await page.reload();
                else await page.goto(url);
                await checkResponse(await ready);
                await page.getByRole('tab', {name: '公开介绍', exact: true}).click();await requests.settle();
                return page.locator('.catalog-publication-settings:visible');
            } finally {requests.close();}
        };
        const saveProduct = async () => {
            const requests = observeRequests(page);
            try {
                const response = page.waitForResponse(response => new URL(response.url()).pathname === '/admin/edit_product' && response.request().method() === 'POST');
                await page.getByRole('button', {name: '保存更改', exact: true}).click();await checkResponse(await response);await requests.settle();
            } finally {requests.close();}
        };

        mark('new groups and inherited products are private by default');
        for (const urlPath of [groupPath, productPath]) await refused(urlPath);
        mark('real administrator login');
        await page.goto(app.url + '/admin/#/login');
        await page.locator('input').first().fill('codex-e2e-admin');await page.locator('input[type=password]').fill(app.password);
        await page.getByRole('button', {name: '登录', exact: true}).click();
        await page.waitForURL(url => !url.hash.includes('/login'));
        mark('publish a group through the real product list dialog');
        let dialog = await openGroup();let settings = dialog.locator('.catalog-publication-settings');
        await mode(settings, '开启');
        await fill(settings, '分组搜索标题', 'Catalog Group SEO Title');
        await fill(settings, '分组搜索描述', 'Catalog group shared description');
        await fill(settings, '公共关键词', 'cloud, catalog');
        await fill(settings, '商品标题模板', '{product_name} - {group_name} | {site_name}');
        await fill(settings, '商品描述模板', '{product_name}：{group_description}');
        await fill(settings, '补充介绍', '### Group FAQ\nCatalog E2E group supplement.');
        await saveGroup(dialog);
        let snapshot = await app.scenario('catalog', {step: 'snapshot'});save('group-published', snapshot);
        const originalPricing = snapshot.pricing;
        assert.equal(snapshot.publications.find(row => row.subject_type === 'group').publish_mode, 'on');
        assert.equal(snapshot.group.name, fixture.group_name);
        dialog = await openGroup();settings = dialog.locator('.catalog-publication-settings');
        assert.equal(await field(settings, '分组搜索标题').locator('input').inputValue(), 'Catalog Group SEO Title');
        await dialog.getByRole('button', {name: '取消', exact: true}).click();
        const inherited = {title: `${fixture.product_name} - ${fixture.group_name} | ${fixture.site_name}`,
            description: `${fixture.product_name}：Catalog group shared description`};
        const groupExpected = {title: 'Catalog Group SEO Title', description: 'Catalog group shared description',
            text: [fixture.product_name, '12.34 CNY', 'Catalog E2E group supplement.']};
        mark('JavaScript disabled guests receive HTML body, prices, templates and JSON-LD');
        await publicPage(groupPath, 'group-inherited', groupExpected);
        await publicPage(productPath, 'product-inherited', {...inherited, price: '12.34',
            text: ['Catalog E2E original business description.', '12.34 CNY', 'Catalog E2E group supplement.']});
        assert.match(await document(groupPath, 'group-inherited'), /12\.34 CNY/);
        assert.match(await document(productPath, 'product-inherited'), /Catalog E2E original business description\./);

        mark('product overrides are saved through the real compiled form');
        settings = await openProduct();
        await fill(settings, '商品搜索标题', 'Catalog Product Override');
        await fill(settings, '商品搜索描述', 'Catalog product override description');
        await fill(settings, '追加关键词', 'catalog, dedicated');
        await fill(settings, '补充介绍', '### Product FAQ\nCatalog E2E product supplement.');
        await saveProduct();
        snapshot = await app.scenario('catalog', {step: 'snapshot'});save('product-overridden', snapshot);
        assert.equal(snapshot.publications.find(row => row.subject_type === 'product').seo_title, 'Catalog Product Override');
        assert.equal(snapshot.product.name, fixture.product_name);assert.equal(snapshot.monthly_price, '12.34');
        assert.deepEqual(snapshot.pricing, originalPricing, 'Editing publication must preserve business prices and sale cycles');
        await publicPage(productPath, 'product-overridden-public', {title: 'Catalog Product Override',
            description: 'Catalog product override description', price: '12.34', text: ['Catalog E2E product supplement.']});
        assert.equal(await visitor.locator('meta[name=keywords]').getAttribute('content'), 'cloud, catalog, dedicated');
        assert.match(await document(productPath, 'product-overridden'), /Catalog E2E product supplement\./);
        mark('the next public request reflects a business price change without rebuilding content');
        await app.scenario('catalog', {step: 'set-price'});
        await publicPage(productPath, 'product-price-updated', {title: 'Catalog Product Override',
            description: 'Catalog product override description', price: '23.45', text: ['23.45 CNY']});
        assert.match(await document(productPath, 'product-price-updated'), /23\.45 CNY/);
        await publicPage(groupPath, 'group-price-updated', {...groupExpected, text: ['23.45 CNY']});

        mark('clearing product overrides restores inherited titles and descriptions');
        settings = await openProduct();await mode(settings, '跟随商品分组');
        await fill(settings, '商品搜索标题', '');await fill(settings, '商品搜索描述', '');await saveProduct();
        await publicPage(productPath, 'product-restored', {...inherited, price: '23.45'});
        mark('a product may opt out while its group remains published');
        settings = await openProduct();await mode(settings, '关闭此商品');await saveProduct();
        await refused(productPath);await refused(productPath + '.md');
        const groupBody = await publicPage(groupPath, 'group-product-disabled', {title: groupExpected.title, description: groupExpected.description});
        assert.ok(!groupBody.includes(fixture.product_name));
        settings = await openProduct();await mode(settings, '跟随商品分组');await saveProduct();
        await publicPage(productPath, 'product-reenabled', {...inherited, price: '23.45'});
        mark('closing a group also closes its inherited products');
        dialog = await openGroup();await mode(dialog.locator('.catalog-publication-settings'), '关闭');await saveGroup(dialog);
        for (const urlPath of [groupPath, productPath]) await refused(urlPath);
        dialog = await openGroup();await mode(dialog.locator('.catalog-publication-settings'), '开启');await saveGroup(dialog);
        await publicPage(productPath, 'product-group-reenabled', {...inherited, price: '23.45'});
        mark('business visibility changes remove HTML and Markdown on the next request');
        await app.scenario('catalog', {step: 'hide-product'});await refused(productPath);await refused(productPath + '.md');
        await app.scenario('catalog', {step: 'show-product'});await app.scenario('catalog', {step: 'hide-group'});
        for (const urlPath of [groupPath, groupPath + '.md', productPath, productPath + '.md']) await refused(urlPath);
        save('final-snapshot', await app.scenario('catalog', {step: 'snapshot'}));
        await guard.checkpoint(page);await guard.assertClean();await guestGuard.assertClean();app.assertRuntimeClean();
        await page.screenshot({path: path.join(output, 'admin-final.png'), fullPage: true});
        save('browser', {admin: {responses: guard.responses, violations: guard.violations}, guest: {responses: guestGuard.responses, violations: guestGuard.violations, expected404Console}});
        save('result', {status: 'Pass', fixture, phases, real_login: true, real_backend: true, real_mysql: true,
            guest_javascript: false, business_stubs: false, browser_auth_injected: false,
            admin_edits: 'real DOM and compiled Vue form', price_visibility_changes: 'CLI in owned isolated database'});
        console.log('PASS catalog: real admin publication edits → JavaScript-disabled HTML/Markdown/JSON-LD → automatic price and visibility updates');
    } catch (error) {
        if (page) save('form-diagnostics', await page.evaluate(() => {
            const component = document.querySelector('#app')?.__vue__?.$router?.currentRoute?.matched?.at(-1)?.instances?.default;
            return {path: location.hash, fields: component?.$refs?.editProductFormRef?.fields?.map(field => ({
                prop: field.prop, state: field.validateState, message: field.validateMessage})),
                publication: component?.editProductFormData?.publication};
        }).catch(() => null));
        save('failure', {error: error.stack, phases, adminResponses: guard?.responses, adminViolations: guard?.violations,
            guestResponses: guestGuard?.responses, guestViolations: guestGuard?.violations, text: await page?.locator('body').innerText().catch(() => '')});
        if (page) {await page.screenshot({path: path.join(output, 'failure.png'), fullPage: true});fs.writeFileSync(path.join(output, 'failure.html'), await page.content());}
        throw error;
    } finally {try {await admin?.close();await guest?.close();await browser?.close();} finally {await app.close();}}
}
if (require.main === module) main().catch(error => {console.error(error);process.exitCode = 1;});
