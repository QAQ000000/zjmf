const assert = require('node:assert/strict');
const {test} = require('node:test');
const {loadLayout} = require('./layout-fixture.cjs');
const {navigation} = require('./menu-fixture.cjs');
const plain = value => JSON.parse(JSON.stringify(value));
const fresh = () => navigation([{id: 'remapped-system', navigation: {presentation: 'dropdown'}, name: 'system', title: '系统', url: '/general-settings/general', list: [
    {id: 1909, name: 'settings', title: '设置', url: '/general-settings/general', list: [
        {id: 1913, name: 'notification', title: '通知渠道设置', url: '/sms', list: [
            {id: 3001, name: 'BotChannels', title: '机器人渠道', url: '/bot-channels'},
            {id: 3002, name: 'BotDeliveries', title: '机器人日志', url: '/bot-deliveries'},
        ]},
    ]},
]}]);
function fixture(request) {
    const cached = [{id: 6, name: 'system', title: '系统', url: '/general-settings/general', list: [
        {id: 1909, name: 'settings', title: '设置', url: '/general-settings/general', list: [
            {id: 1913, name: 'notification', title: '短信邮件设置', url: '/sms', list: [{id: 333, name: 'SMS', url: '/sms'}]},
        ]},
    ]}];
    const cache = {menuList: JSON.stringify(cached), activeNav: JSON.stringify([{id: 123, url: '/stale-menu'}]),
        resourcesMenuVersion: '20261205-resources-1', zjmf_lang_type: 'CN'};
    const calls = [], dispatches = [], timers = [];
    const localStorage = {getItem: key => cache[key] ?? null, setItem: (key, value) => {cache[key] = String(value);}, removeItem: key => {delete cache[key];}};
    const component = loadLayout({'7ded': {d: params => {calls.push(plain(params));return request();}}}, {
        localStorage, window: {zjmf_cw_lang: {}, addEventListener() {}, removeEventListener() {}},
        setTimeout: callback => {timers.push(callback);return timers.length;},
    }).components.Top;
    const store = {state: {subMenu: [{id: 123, url: '/stale-menu'}]}, dispatch(action, value) {
        dispatches.push([action, plain(value)]);
        if (action === 'addsubMenu') this.state.subMenu = value;
    }};
    const page = {$store: store, $route: {name: 'bot-channels', path: '/bot-channels', fullPath: '/bot-channels'},
        $set: (object, key, value) => {object[key] = value;}, $valIsNull: value => value == null || value.length === 0};
    Object.assign(page, component.data.call(page));
    for (const [name, method] of Object.entries(component.methods)) page[name] = method.bind(page);
    page.menuList = page.activeMenus(cached);page.zjmf_lang_type = 'CN';
    return {page, component, cache, calls, dispatches, timers};
}

test('current legacy version cannot suppress refresh and fresh permissions replace both sidebar caches', async () => {
    const f = fixture(async () => ({data: {status: 200, data: fresh()}}));
    await f.page.refreshResourcesMenu();
    assert.equal(f.calls.length, 1);assert.deepEqual(f.calls[0], {languagesys: 'CN'});
    assert.equal(JSON.parse(f.cache.menuList)[0].list[0].list[0].title, '通知渠道设置');
    const sidebar = JSON.parse(f.cache.activeNav);
    assert.equal(sidebar[0].list[0].url, '/bot-channels');
    assert.deepEqual(plain(f.page.$store.state.subMenu), sidebar);assert.equal(f.cache.navIndex, '/bot-channels');
    assert.equal(f.cache.showAside, 'true');assert.equal(f.page.menuList[0].active, true);
    await f.page.refreshResourcesMenu();assert.equal(f.calls.length, 2, 'A later layout can refresh again');
});

test('layout creation requests once and mounting never schedules an old cache overwrite', async () => {
    let resolve;
    const f = fixture(() => new Promise(done => {resolve = done;}));
    f.component.created.call(f.page);assert.equal(f.calls.length, 1);
    resolve({data: {status: 200, data: fresh()}});await new Promise(setImmediate);
    const updated = plain(f.page.menuList);
    f.component.mounted.call(f.page);
    assert.equal(f.timers.length, 0);assert.deepEqual(plain(f.page.menuList), updated);
    assert.equal(f.calls.length, 1);
});

test('generic route activation switches robot leaf selection without fetching or retaining another sidebar', async () => {
    const f = fixture(async () => ({data: {status: 200, data: fresh()}}));
    await f.page.refreshResourcesMenu();
    f.page.$route = {path: '/bot-deliveries', fullPath: '/bot-deliveries', name: 'bot-deliveries'};
    f.component.watch.$route.call(f.page, f.page.$route);
    assert.equal(f.cache.navIndex, '/bot-deliveries');assert.equal(f.calls.length, 1);
    assert.equal(JSON.parse(f.cache.activeNav)[0].title, '通知渠道设置');
    assert.equal(f.page.menuList[0].list[0].active, true);
});

test('ordinary top-level menus retain nested groups and siblings while dropdown roots show their selected section', async () => {
    const ordinary = navigation([{id: 7, name: 'system', url: '/general-settings/general', list: [
        {id: 449, title: '通知渠道设置', url: '/sms', list: [{id: 3001, url: '/bot-channels'}, {id: 3002, url: '/bot-deliveries'}]},
        {id: 450, title: '常规设置', url: '/general-settings/general'},
    ]}]);
    const f = fixture(async () => ({data: {status: 200, data: ordinary}}));
    await f.page.refreshResourcesMenu();
    assert.deepEqual(JSON.parse(f.cache.activeNav).map(row => row.id), [449, 450]);
    assert.equal(JSON.parse(f.cache.activeNav)[0].title, '通知渠道设置');
    f.page.menuList = fresh();f.page.activateMenu(f.page.menuList);
    assert.deepEqual(JSON.parse(f.cache.activeNav).map(row => row.id), [1913]);
});

test('ordinary customer and finance roots keep their other groups when entering nested settings', async () => {
    for (const [id, path] of [[1, '/customer-group'], [3, '/payment-interface']]) {
        const f = fixture(async () => ({data: {status: 200, data: navigation([{id, name: 'root', url: '/overview', list: [
            {id: 40, title: '总览', url: '/overview'},
            {id: 41, title: '设置', url: path, list: [{id: 42, url: path}]},
        ]}])}}));
        f.page.$route = {path, fullPath: path};await f.page.refreshResourcesMenu();
        assert.deepEqual(JSON.parse(f.cache.activeNav).map(row => row.id), [40, 41]);
    }
});

test('network and permission failures preserve current menus and the next creation can retry', async () => {
    let result = new Error('unavailable');
    const f = fixture(async () => {if (result instanceof Error) throw result;return result;});
    f.page.replaceMenus(fresh());f.dispatches.length = 0;
    const cache = {...f.cache}, menu = plain(f.page.menuList), sidebar = plain(f.page.$store.state.subMenu);
    await f.page.refreshResourcesMenu();assert.deepEqual(f.cache, cache);assert.deepEqual(plain(f.page.menuList), menu);
    assert.deepEqual(plain(f.page.$store.state.subMenu), sidebar);assert.deepEqual(f.dispatches, []);
    result = {data: {status: 403, data: fresh()}};await f.page.refreshResourcesMenu();assert.deepEqual(f.cache, cache);
    result = {data: {status: 200, data: fresh()}};await f.page.refreshResourcesMenu();assert.equal(f.calls.length, 3);
    assert.equal(f.cache.navIndex, '/bot-channels');
});

test('limited server menus remove stale bot nodes and never synthesize an unauthorized entry', async () => {
    const allowed = navigation([{id: 'allowed-root', navigation: {presentation: 'dropdown'}, name: 'system', title: '系统', url: '/general-settings/general', list: [
        {id: 1909, name: 'settings', title: '设置', url: '/general-settings/general', list: [{id: 1234, name: 'General', url: '/general-settings/general'}]},
    ]}]);
    const f = fixture(async () => ({data: {status: 200, data: allowed}}));
    f.cache.menuList = JSON.stringify(fresh());f.cache.activeNav = JSON.stringify(fresh()[0].list);
    f.page.$store.state.subMenu = fresh()[0].list;
    await f.page.refreshResourcesMenu();
    assert.ok(!JSON.stringify(f.page.menuList).includes('/bot-'));assert.deepEqual(JSON.parse(f.cache.activeNav), []);
    assert.deepEqual(plain(f.page.$store.state.subMenu), []);assert.equal(f.cache.showAside, 'false');
});

test('a queued sidebar route callback tolerates a fresh empty authorized menu', () => {
    const callbacks = [], cache = {};
    const component = loadLayout({}, {setTimeout: callback => callbacks.push(callback),
        localStorage: {getItem: key => cache[key] ?? null, setItem: (key, value) => {cache[key] = value;}}}).components.Aside;
    const page = {menuList: [{id: 123, url: '/stale-menu'}], activeNav: '/stale-menu'};
    page.checkMenu = component.methods.checkMenu.bind(page);
    component.watch['$route.path'].handler.call(page, '/bot-channels');
    page.menuList = [];
    assert.doesNotThrow(() => callbacks[0]());assert.equal(page.activeNav, '');
});

test('a fresh sidebar activates the current route even when no route navigation occurs', () => {
    const component = loadLayout().components.Aside;
    const page = {$route: {path: '/bot-channels'}, menuList: fresh()[0].list[0].list, activeNav: '/stale-menu'};
    page.checkMenu = component.methods.checkMenu.bind(page);
    const cache = {};
    const actual = loadLayout({}, {localStorage: {getItem: key => cache[key] ?? null,
        setItem: (key, value) => {cache[key] = value;}}}).components.Aside;
    page.checkMenu = actual.methods.checkMenu.bind(page);
    actual.watch.menuList.call(page);
    assert.equal(page.activeNav, '/bot-channels');assert.equal(cache.navIndex, '/bot-channels');
});


test('old cache contracts are discarded before a failed refresh can expose stale menus', async () => {
    const f = fixture(async () => {throw new Error('offline');});
    f.component.created.call(f.page);
    await new Promise(setImmediate);
    assert.deepEqual(plain(f.page.menuList), []);
    assert.deepEqual(JSON.parse(f.cache.menuList), []);
    assert.deepEqual(JSON.parse(f.cache.activeNav), []);
    assert.deepEqual(plain(f.page.$store.state.subMenu), []);
    assert.equal(f.cache.showAside, 'false');
});

test('a complete metadata contract is required for the whole tree and IDs or URL names never change data', () => {
    const f = fixture(async () => ({data: {status: 200, data: []}}));
    const custom = navigation([{id: '1903', name: 'appStore', url: '/app-store', navigation: {presentation: 'dropdown'}, list: [
        {id: 1895, name: 'plugins', url: 'https://market.idcsmart.com/custom', navigation: {target: 'external'}},
    ]}]);
    assert.deepEqual(plain(f.page.activeMenus(custom)), custom);
    const cloned = f.page.activeMenus(custom);cloned[0].navigation.presentation = 'sidebar';cloned[0].list[0].url = '/changed';
    assert.equal(custom[0].navigation.presentation, 'dropdown');assert.equal(custom[0].list[0].url, 'https://market.idcsmart.com/custom');
    delete custom[0].list[0].navigation;
    assert.deepEqual(plain(f.page.activeMenus(custom)), []);
});

test('authoritative empty or invalid menus clear cached permissions and sidebar selections', async () => {
    for (const data of [[], [{id: 1895, url: '/app-store'}]]) {
        const f = fixture(async () => ({data: {status: 200, data}}));
        f.page.replaceMenus(fresh());
        await f.page.refreshResourcesMenu();
        assert.deepEqual(JSON.parse(f.cache.menuList), []);assert.deepEqual(JSON.parse(f.cache.activeNav), []);
        assert.deepEqual(plain(f.page.$store.state.subMenu), []);assert.equal(f.cache.showAside, 'false');
        assert.equal(f.page.createdActive, '');assert.equal(f.page.subActiveId, '');
    }
});

test('an empty authorized store never falls back to a cached sidebar', () => {
    const component = loadLayout({}, {localStorage: {getItem: () => JSON.stringify(fresh())}}).components.Aside;
    assert.deepEqual(plain(component.computed.menuList.call({$store: {state: {subMenu: []}}})), []);
});


test('existing detail route families select the authorized dropdown subtree after stale caches are cleared', async () => {
    const data = navigation([{id: 'resources-remapped', name: 'resources', url: '/zjmf-api', navigation: {presentation: 'dropdown'}, list: [
        {id: 'upstream-remapped', name: 'upstream', url: '/zjmf-api', list: [{id: 'configure-remapped', name: 'configure', url: '/zjmf-api'}]},
    ]}]);
    const f = fixture(async () => ({data: {status: 200, data}}));
    f.page.$route = {name: 'configure-edit', path: '/configure-edit', fullPath: '/configure-edit?id=17'};
    await f.page.refreshResourcesMenu();
    assert.equal(f.page.createdActive, 'resources-remapped');
    assert.deepEqual(JSON.parse(f.cache.activeNav).map(item => item.id), ['configure-remapped']);
    assert.equal(f.cache.showAside, 'true');
});


test('click identity selects remapped dropdown sections sharing a URL and survives route watchers and refreshed trees', () => {
    for (const ids of [['root-x', 'group-x', 'leaf-x', 'group-y', 'leaf-y'], [88000, 88001, 88002, 88003, 88004]]) {
        const [root, first, firstLeaf, second, secondLeaf] = ids;
        const tree = navigation([{id: root, name: 'root', url: '/shared', navigation: {presentation: 'dropdown'}, list: [
            {id: first, name: 'first', url: '/shared', list: [{id: firstLeaf, url: '/shared'}]},
            {id: second, name: 'second', url: '/shared', list: [{id: secondLeaf, url: '/shared'}]},
        ]}]);
        const f = fixture(async () => ({data: {status: 200, data: tree}}));
        f.page.$route = {path: '/shared', fullPath: '/shared'};f.page.replaceMenus(tree);
        const expectSection = (section, leaf) => {
            assert.equal(f.page.subActiveId, section);
            assert.deepEqual(JSON.parse(f.cache.activeNav).map(item => item.id), [leaf]);
        };
        expectSection(first, firstLeaf);
        f.page.linkClick(f.page.menuList[0].list[1], {type: 'click', button: 0});expectSection(second, secondLeaf);
        f.component.watch.$route.call(f.page, f.page.$route);expectSection(second, secondLeaf);
        f.page.replaceMenus(tree);expectSection(second, secondLeaf);
        f.page.linkClick(f.page.menuList[0].list[0], {type: 'click', button: 0});expectSection(first, firstLeaf);
        f.page.linkClick(f.page.menuList[0].list[1], {type: 'click', button: 0});expectSection(second, secondLeaf);
        f.page.replaceMenus([{...tree[0], list: [tree[0].list[0]]}]);expectSection(first, firstLeaf);
        assert.equal(f.page.menuList[0].url, '/shared');
    }
});
