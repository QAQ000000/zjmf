const assert = require('node:assert/strict');
const {readFileSync} = require('node:fs');
const {join} = require('node:path');
const {test} = require('node:test');
const vm = require('node:vm');
const {parseComponent, compile, compileToFunctions} = require('vue-template-compiler');
const Vue = require('vue');

const descriptor = parseComponent(readFileSync(join(__dirname, '../src/views/MainLayout.vue'), 'utf8'));
const clone = value => JSON.parse(JSON.stringify(value));
const response = groups => ({data: {status: 200, data: [groups]}});
const categories = ['Client', 'Products', 'Tickets', 'Invoice', 'Customfields'];
const group = (category, page = 1, count = 20, more = true) => ({
    name: category, page, page_size: 20, has_more: more,
    prev_page: page > 1 ? page - 1 : null, next_page: more ? page + 1 : null,
    list: Array.from({length: count}, (_, index) => ({
        id: (page - 1) * 20 + index + 1, values1: category + ' page ' + page + ' row ' + index,
        url: '#/fixture-' + category.toLowerCase() + '?id=' + ((page - 1) * 20 + index + 1),
    })),
});
const groups = () => Object.fromEntries(categories.map(category => [category, group(category)]));

function fixture(request = async () => response(groups())) {
    const calls = [], messages = [], routes = [], callbacks = [];
    const factory = vm.runInNewContext('(' + descriptor.script.content.replace('export default ', '') + ')', {
        __adminRender0() {}, __adminStaticRenderFns0: [],
        __adminRender1() {}, __adminStaticRenderFns1: [],
        __adminRender2() {}, __adminStaticRenderFns2: [],
        document: {body: {clientWidth: 1440}}, window: {zjmf_cw_lang: {}},
        localStorage: {getItem: () => null},
    });
    const modules = {
        '2877': {a: component => ({exports: component})},
        f6b0: {D: () => assert.fail('Use the existing request client instead of a duplicated f6b0 helper')},
        a27e: {a: input => {calls.push(clone(input)); return request(input);}},
    };
    const requireModule = id => modules[id] || {};
    requireModule.r = () => {};
    requireModule.n = () => ({});
    const exports = {};
    factory({}, exports, requireModule);
    const component = exports.default.components.Top;
    const page = {
        $lang: {request_failed: 'Request failed', no_relevant_data_could_be_found: 'No results'},
        $route: {fullPath: '/fixture'}, $router: {push: route => routes.push(clone(route))},
        $set: (object, key, value) => {object[key] = value;},
        $message: {error: message => messages.push(message), success: message => messages.push(message)},
    };
    Object.assign(page, component.data.call(page));
    for (const [name, method] of Object.entries(component.methods)) page[name] = method.bind(page);
    const search = keyword => {
        page.topSearch = keyword;
        return page.querySearchAsync(keyword, rows => callbacks.push(clone(rows)));
    };
    return {page, component, calls, messages, routes, callbacks, search};
}

test('all three layout templates compile and search page controls stop normal autocomplete selection', () => {
    for (const template of [descriptor.template, ...descriptor.customBlocks.filter(block => block.type === 'legacy-template')]) {
        assert.deepEqual(compile(template.content).errors, []);
    }
    const {page, component} = fixture();
    const template = descriptor.customBlocks.find(block => block.attrs.index === '1').content;
    const vue = new Vue({...compileToFunctions(template), data: () => component.data.call(page), methods: component.methods});
    vue.$lang = {};
    vue.$route = {path: '/fixture'};
    vue.$valIsNull = value => !value || !value.length;
    function find(node, tag) {
        if (node.tag === tag) return node;
        for (const child of node.children || []) {
            const found = find(child, tag);
            if (found) return found;
        }
    }
    const autocomplete = find(vue._render(), 'el-autocomplete');
    const control = autocomplete.data.scopedSlots.default({item: {
        searchControls: 'Products', prev_page: 1, next_page: 3,
    }})[0];
    assert.equal(control.data.attrs['data-search-category'], 'Products');
    let prevented = 0, stopped = 0;
    control.data.on.mousedown({preventDefault: () => prevented++});
    control.data.on.click({stopPropagation: () => stopped++});
    assert.equal(prevented, 1);
    assert.equal(stopped, 1);
    assert.equal(control.children.filter(node => node.tag === 'el-button').length, 2);
});

test('initial search preserves the five groups, row links and bounded 20-row pages', async () => {
    const f = fixture();
    await f.search(' Matched ');
    assert.deepEqual(f.calls, [{url: 'searchlist', method: 'get', params: {value: 'Matched'}}]);
    const rows = f.callbacks.at(-1);
    assert.equal(rows.filter(row => row.url).length, 100);
    assert.deepEqual(rows.filter(row => row.groupname).map(row => row.groupname), categories);
    assert.deepEqual(rows.filter(row => row.searchControls).map(row => row.searchControls), categories);
    assert.equal(rows.find(row => row.url).url, '#/fixture-client?id=1');
});

test('more and previous replace only the requested class and retain all other groups', async () => {
    const f = fixture(async input => response(input.params.category
        ? {[input.params.category]: group(input.params.category, input.params.page, 20, input.params.page < 2)}
        : groups()));
    await f.search('Matched');
    const client = clone(f.page.searchGroups.Client);
    await f.page.loadSearchPage('Products', 2);
    assert.deepEqual(f.calls.at(-1).params, {value: 'Matched', category: 'Products', page: 2});
    assert.deepEqual(clone(f.page.searchGroups.Client), client);
    assert.equal(f.page.searchGroups.Products.page, 2);
    assert.equal(f.callbacks.at(-1).filter(row => row.url).length, 100);
    assert.equal(f.page.searchGroups.Products.list[0].id, 21);
    assert.equal(f.page.searchGroups.Products.next_page, null);
    await f.page.loadSearchPage('Products', 1);
    assert.equal(f.page.searchGroups.Products.list[0].id, 1);
    assert.equal(f.page.searchGroups.Products.list.length, 20);
});

test('double clicks do not duplicate pagination and a failed page retains results and can retry', async () => {
    let pending;
    let attempts = 0;
    const f = fixture(input => {
        if (!input.params.category) return Promise.resolve(response(groups()));
        if (++attempts === 1) return new Promise(resolve => {pending = resolve;});
        return Promise.resolve(response({Products: group('Products', 2)}));
    });
    await f.search('Matched');
    const before = clone(f.page.searchGroups);
    const first = f.page.loadSearchPage('Products', 2);
    await f.page.loadSearchPage('Products', 2);
    assert.equal(f.calls.length, 2);
    assert.equal(f.page.searchPageLoading.Products, true);
    pending({data: {status: 400, msg: 'Page failed'}});
    await first;
    assert.deepEqual(clone(f.page.searchGroups), before);
    assert.equal(f.page.searchPageLoading.Products, false);
    assert.deepEqual(f.messages, ['Page failed']);
    await f.page.loadSearchPage('Products', 2);
    assert.equal(f.page.searchGroups.Products.page, 2);
});

test('an old keyword response cannot replace newer results or display an old error', async () => {
    const delayed = new Map();
    const f = fixture(input => new Promise(resolve => delayed.set(input.params.value, resolve)));
    const old = f.search('Older');
    const current = f.search('Newer');
    delayed.get('Newer')(response({Client: group('Newer', 1, 1, false)}));
    await current;
    const calls = clone(f.callbacks);
    delayed.get('Older')({data: {status: 400, msg: 'Old error'}});
    await old;
    assert.deepEqual(f.callbacks, calls);
    assert.equal(f.page.searchGroups.Client.name, 'Newer');
    assert.deepEqual(f.messages, []);
});

test('editing before the debounce finishes suppresses an old page and new keywords reset paging', async () => {
    let finish;
    const f = fixture(input => input.params.category
        ? new Promise(resolve => {finish = resolve;}) : Promise.resolve(response(groups())));
    await f.search('Older');
    const old = f.page.loadSearchPage('Products', 2);
    f.page.topSearch = 'Newer';
    const count = f.callbacks.length;
    finish(response({Products: group('Products', 2)}));
    await old;
    assert.equal(f.callbacks.length, count);
    await f.search('Newer');
    assert.equal(f.page.searchGroups.Products.page, 1);
    assert.deepEqual(clone(f.page.searchPageLoading), {});
});

test('independent category requests can finish in either order without replacing each other', async () => {
    const delayed = new Map();
    const f = fixture(input => input.params.category
        ? new Promise(resolve => delayed.set(input.params.category, resolve)) : Promise.resolve(response(groups())));
    await f.search('Matched');
    const products = f.page.loadSearchPage('Products', 2);
    const tickets = f.page.loadSearchPage('Tickets', 2);
    delayed.get('Tickets')(response({Tickets: group('Tickets', 2)}));
    await tickets;
    delayed.get('Products')(response({Products: group('Products', 2)}));
    await products;
    assert.equal(f.page.searchGroups.Tickets.page, 2);
    assert.equal(f.page.searchGroups.Products.page, 2);
    assert.equal(f.page.searchGroups.Client.page, 1);
    assert.equal(f.callbacks.at(-1).filter(row => row.url).length, 100);
});

test('empty input clears suggestions without a request and an empty result retains the no-result entry', async () => {
    const f = fixture(async () => response({}));
    await f.search('   ');
    assert.equal(f.calls.length, 0);
    assert.deepEqual(f.callbacks, [[]]);
    await f.search('No match');
    assert.deepEqual(f.callbacks.at(-1), [{values1: 'No results', type: 'notFound'}]);
    await f.page.loadSearchPage('Products', 2);
    assert.equal(f.calls.length, 1);
});

test('detail selections retain the exact route and pagination rows can be selected with the keyboard', async () => {
    const f = fixture(async input => response(input.params.category
        ? {[input.params.category]: group(input.params.category, input.params.page)} : groups()));
    await f.search('Matched');
    f.page.handleSelect({url: '#/support-ticket-detail?id=25&tid=ABC'});
    assert.deepEqual(f.routes, [{path: '/support-ticket-detail?id=25&tid=ABC'}]);
    f.page.topSearch = undefined; // Element UI writes the selected item's value before emitting select.
    f.page.handleSelect({searchControls: 'Tickets', prev_page: null, next_page: 2});
    await new Promise(resolve => setImmediate(resolve));
    assert.equal(f.page.topSearch, 'Matched');
    assert.equal(f.page.searchGroups.Tickets.page, 2);
    f.page.handleSelect({groupname: 'Tickets'});
    f.page.handleSelect({type: 'notFound'});
    assert.equal(f.routes.length, 1);
});
