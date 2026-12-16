const assert = require('node:assert/strict');
const {mkdir} = require('node:fs/promises');
const path = require('node:path');
const {parseArgs} = require('node:util');
const {chromium} = require('playwright');
const {startSite} = require('./browser.cjs');

const categories = ['Client', 'Products', 'Tickets', 'Invoice', 'Customfields'];
const group = (category, keyword, page = 1) => ({
    name: category, page, page_size: 20, has_more: page < 2,
    prev_page: page > 1 ? page - 1 : null, next_page: page < 2 ? page + 1 : null,
    list: Array.from({length: 20}, (_, index) => ({
        id: (page - 1) * 20 + index + 1,
        values1: category + ' ' + keyword + ' p' + page + ' row' + (index + 1),
        values2: 'Fixture match', values3: 'Synthetic owner', status: 'Active', status_color: '#159570',
        url: '#/annual-statistics?selection=' + category + '-' + ((page - 1) * 20 + index + 1),
    })),
});
const payload = (keyword, category, page) => ({status: 200, data: [category
    ? {[category]: group(category, keyword, page)}
    : Object.fromEntries(categories.map(key => [key, group(key, keyword)]))]});
const nextTick = () => new Promise(resolve => setTimeout(resolve, 10));
async function until(condition, message) {
    const deadline = Date.now() + 8000;
    while (!condition()) {
        assert.ok(Date.now() < deadline, message);
        await nextTick();
    }
}

async function main() {
    const {values} = parseArgs({options: {candidate: {type: 'string'}, screenshot: {type: 'string'}}});
    assert.ok(values.candidate, 'Supply --candidate <isolated admin candidate directory>');
    const site = await startSite(path.resolve(values.candidate), false);
    const browser = await chromium.launch({executablePath: process.env.PLAYWRIGHT_CHROMIUM_EXECUTABLE});
    const errors = [], consoleErrors = [], responseErrors = [], external = [], pending = [];
    let failPage = true;
    let releasePage;
    let releaseOld;
    const flow = 'global-search';
    const calls = () => site.calls.filter(call => call.flow === flow && call.endpoint === 'GET searchlist');
    site.flows.set(flow, {authenticated: true, fixtures: {
        'GET searchlist': ({query}) => {
            const page = Number(query.page || 1);
            assert.ok(categories.includes(query.category) || query.category === undefined);
            if (query.value === 'Older') return new Promise(resolve => {
                releaseOld = () => resolve(payload('Older'));
                pending.push(releaseOld);
            });
            if (query.category === 'Products' && page === 2 && failPage) return new Promise(resolve => {
                releasePage = () => {failPage = false; resolve({status: 400, msg: 'Fixture page failed'});};
                pending.push(releasePage);
            });
            return payload(query.value, query.category, page);
        },
    }});
    site.reportSuccess();
    site.release();
    const context = await browser.newContext({viewport: {width: 1440, height: 900}});
    await context.addCookies([{name: 'admin_fixture', value: flow, url: site.url}]);
    await context.addInitScript(() => {
        if (sessionStorage.getItem('global_search_seeded')) return;
        const user = {id: 1, user_login: 'Fixture administrator', user_nickname: 'Fixture administrator'};
        const navigation = {presentation: 'sidebar', target: 'internal'};
        const menu = [{navigation, id: 10, title: 'Fixture', url: '/annual-statistics', list: [
            {navigation, id: 101, title: 'Fixture annual', url: '/annual-statistics'},
        ]}];
        const common = {company_name: 'Fixture company', admin: user.user_login, config: {}, rule: [], sale: []};
        for (const [key, value] of Object.entries({
            token: 'fixture-token', menuList: JSON.stringify(menu), userInfo: JSON.stringify(user),
            common: JSON.stringify(common), showAside: 'true', activeNav: JSON.stringify(menu[0].list),
            zjmf_lang_type: 'CN', zjmf_lang_file_name: 'zh', zjmf_lang_country_imgUrl: 'country/CN.png',
        })) localStorage.setItem(key, value);
        sessionStorage.setItem('global_search_seeded', '1');
    });
    const origin = new URL(site.url).origin;
    await context.route('**/*', route => {
        if (new URL(route.request().url()).origin === origin) return route.continue();
        external.push(route.request().url());
        return route.abort();
    });
    const page = await context.newPage();
    page.setDefaultTimeout(8000);
    page.on('pageerror', error => errors.push(error.message));
    page.on('console', message => {if (message.type() === 'error') consoleErrors.push(message.text());});
    page.on('response', response => {if (response.status() >= 400) responseErrors.push(response.status() + ' ' + response.url());});
    try {
        await page.goto(site.url + '#/annual-statistics');
        const input = page.locator('.top-search input');
        const rows = page.locator('.el-autocomplete-suggestion:visible .search_inner');
        const controls = category => page.locator('.el-autocomplete-suggestion:visible [data-search-category="' + category + '"]');
        await input.fill('Matched');
        await page.getByText('Products Matched p1 row1', {exact: true}).waitFor();
        assert.equal(await rows.count(), 100);

        const more = controls('Products').locator('[data-search-action="more"]');
        await more.evaluate(button => {button.click(); button.click();});
        await until(() => Boolean(releasePage), 'The page request should reach the fixture');
        assert.equal(calls().filter(call => call.query.category === 'Products').length, 1);
        assert.equal(await more.isDisabled(), true);
        assert.equal(await input.inputValue(), 'Matched');
        releasePage();
        await page.getByText('Fixture page failed', {exact: true}).waitFor();
        await page.waitForFunction(() => !document.querySelector('[data-search-category="Products"] [data-search-action="more"]').disabled);
        await page.getByText('Products Matched p1 row1', {exact: true}).waitFor();
        await page.getByText('Client Matched p1 row1', {exact: true}).waitFor();

        await more.click();
        await page.getByText('Products Matched p2 row1', {exact: true}).waitFor();
        assert.equal(await rows.count(), 100);
        assert.equal(await input.inputValue(), 'Matched');
        assert.equal(await controls('Products').locator('[data-search-action="more"]').count(), 0);
        await page.getByText('Client Matched p1 row1', {exact: true}).waitFor();
        await controls('Products').locator('[data-search-action="previous"]').click();
        await page.getByText('Products Matched p1 row1', {exact: true}).waitFor();

        await input.fill('Older');
        await until(() => Boolean(releaseOld), 'The old search should be pending');
        await input.fill('Newer');
        await page.getByText('Products Newer p1 row1', {exact: true}).waitFor();
        const oldResponse = page.waitForResponse(response => new URL(response.url()).searchParams.get('value') === 'Older');
        releaseOld();
        await oldResponse;
        await page.getByText('Products Newer p1 row1', {exact: true}).waitFor();
        assert.equal(await page.getByText('Products Older p1 row1', {exact: true}).count(), 0);
        assert.equal(await rows.count(), 100);

        await input.press('Escape');
        await input.fill('Final');
        await page.getByText('Products Final p1 row1', {exact: true}).waitFor();
        if (values.screenshot) {
            await mkdir(path.dirname(path.resolve(values.screenshot)), {recursive: true});
            await page.screenshot({path: path.resolve(values.screenshot)});
        }
        await page.getByText('Products Final p1 row1', {exact: true}).click();
        await page.waitForURL('**/#/annual-statistics?selection=Products-1');
        assert.deepEqual(calls().filter(call => call.query.category).map(call => call.query), [
            {value: 'Matched', category: 'Products', page: '2', languagesys: 'CN'},
            {value: 'Matched', category: 'Products', page: '2', languagesys: 'CN'},
            {value: 'Matched', category: 'Products', page: '1', languagesys: 'CN'},
        ]);
        assert.deepEqual(errors, []);
        assert.deepEqual(consoleErrors, []);
        assert.deepEqual(responseErrors, []);
        assert.deepEqual(external, []);
        assert.deepEqual(site.unmatched, []);
        assert.deepEqual(site.unexpected, []);
        console.log('PASS Playwright global search: five bounded groups, page replacement, previous/more, failed-page recovery, double-click suppression, stale searches and detail links');
        console.log(JSON.stringify({requests: calls().map(call => call.query), max_displayed_rows: 100,
            browser_errors: errors, console_errors: consoleErrors, http_errors: responseErrors}));
    } finally {
        for (const release of pending) release();
        await context.close();
        await browser.close();
        await site.close();
    }
}

if (require.main === module) main().catch(error => {console.error(error); process.exitCode = 1;});
