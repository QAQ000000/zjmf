const assert = require('node:assert/strict');
const vm = require('node:vm');
const {readFactory} = require('../tools/baseline.cjs');
const plain = value => JSON.parse(JSON.stringify(value));

function loadPage(directory, inventory, id, window, stubs, globals = {}) {
    const context = vm.createContext({window, Promise, ...globals});
    const cache = new Map();

    function requireModule(moduleId) {
        if (Object.hasOwn(stubs, moduleId)) return stubs[moduleId];
        if (cache.has(moduleId)) return cache.get(moduleId).exports;
        if (![id, '1da1', '96cf', 'ade3', 'admin-layout-top', 'admin-layout-aside', 'admin-menu'].includes(moduleId)) return {};

        const definition = inventory.modules[moduleId][0];
        const source = readFactory(directory, definition);
        const factory = vm.runInContext('(' + source + ')', context, {filename: definition.file, timeout: 1000});
        const module = {exports: {}};
        cache.set(moduleId, module);
        factory(module, module.exports, requireModule);
        return module.exports;
    }

    requireModule.d = (target, key, getter) => Object.defineProperty(target, key, {enumerable: true, get: getter});
    requireModule.r = target => Object.defineProperty(target, '__esModule', {value: true});
    requireModule.n = module => () => module;
    return requireModule(id);
}

async function verifyVncConsole(directory, inventory) {
    const opened = [];
    const requests = [];
    const window = {
        screen: {availWidth: 1920, availHeight: 1080},
        open(url, target) { opened.push({url: new URL(url, 'https://fixture.invalid/admin/'), target}); },
    };
    const token = 'a b+/?#&%中';
    const connection = {password: 'temporary', url: 'wss://console.invalid/', host_token: token};
    let response = {data: {status: 200, data: connection}};
    const config = loadPage(directory, inventory, '71bc', window, {
        be12: {n(parameters) {
            requests.push(parameters.id);
            return Promise.resolve(response);
        }},
    }).a;
    const errors = [];
    const page = {hid: 71, $message: {error: message => errors.push(message)}};

    await config.methods.vncHandleClick.call(page);
    assert.deepEqual(requests, [71]);
    assert.equal(opened[0].target, 'QRcodeWin71');
    assert.equal(opened[0].url.pathname, '/admin/dcim/novnc');
    assert.equal(opened[0].url.searchParams.get('password'), connection.password);
    assert.equal(opened[0].url.searchParams.get('url'), connection.url);
    assert.equal(opened[0].url.searchParams.get('host_token'), token);

    response = {data: {status: 403, msg: 'Fixture denied'}};
    await config.methods.vncHandleClick.call(page);
    assert.equal(opened.length, 1);
    assert.deepEqual(errors, ['Fixture denied']);
}

async function verifyTwiceConfirm(directory, inventory) {
    const saves = [];
    let settingsLoads = 0;
    const window = {zjmf_cw_lang: {secondary_validation: 'Secondary check'}};
    const config = loadPage(directory, inventory, '2b45', window, {
        '7ded': {b() {
            settingsLoads++;
            return Promise.resolve({data: {
                status: 200,
                data: {second_verify_admin: '1', second_verify_action_admin: ['second_verify_set']},
            }});
        }},
        ce3c: {f(payload) {
            saves.push(payload);
            return Promise.resolve({data: {status: 200, msg: 'Saved'}});
        }},
        '2877': {a(options) { return {exports: options}; }},
    }).default;

    const page = {...config.data(), $message() {}};
    for (const [name, method] of Object.entries(config.methods)) page[name] = method.bind(page);
    page.getOptions = page.getData = () => {};
    const settle = () => new Promise(resolve => setImmediate(resolve));

    config.mounted.call(page);
    await settle();
    assert.equal(settingsLoads, 1);
    assert.equal(page.second_verify_admin, 1);
    page.forwardForm.second_verify_home = '1';
    page.submitForm();
    assert.equal(page.secondVerifyVis, true);
    assert.deepEqual(saves, []);

    page.secondeVerifySuccess('123456');
    await settle();
    assert.equal(saves[0].code, '123456');
    assert.equal(saves[0].second_verify_home, '1');
    assert.equal(saves[0].second_verify_admin, undefined);
    assert.equal(page.btnLoading, false);
    assert.equal(settingsLoads, 2);

    page.activeName = '2';
    page.backForm.second_verify_admin = '0';
    page.secondeVerifySuccess('654321');
    await settle();
    assert.equal(saves[1].code, '654321');
    assert.equal(saves[1].second_verify_admin, '0');
    assert.equal(saves[1].second_verify_home, undefined);
    assert.equal(settingsLoads, 3);
}

async function verifyRetiredAddonMenus(directory, inventory) {
    const options = [];
    const requests = [];
    let menuResponse;
    const cache = {activeNav: JSON.stringify([
        {name: 'appStoreNew', url: '/app-store'},
        {id: '1903', name: 'international', url: 'https://www.doopre.com/'},
        {name: 'servers', url: '/module-management'},
    ])};
    loadPage(directory, inventory, '7abe', {zjmf_cw_lang: {}}, {
        '2877': {a(component) { options.push(component); return {exports: component}; }},
        '7ded': {d(params) { requests.push(params); return menuResponse(); }},
    }, {localStorage: {getItem: key => cache[key] ?? null, setItem: (key, value) => { cache[key] = value; }, removeItem: key => {delete cache[key];}}});
    const header = options.find(component => component.methods?.activeMenus);
    assert.ok(header, 'Compiled admin header contains the menu filter');
    const saved = [
        {name: 'plugins', url: '/admin/plugins'},
        {name: 'appStoreNew', url: '/app-store', list: [{name: 'market-child', url: '/app-store/app-list'}]},
        {name: 'old-market', url: '/admin/app_store'},
        {name: 'appStore', url: '/app-list'},
        {name: 'developer', url: '/customer-view/developer?id=7'},
        {name: 'settings', list: [
            {name: 'old-addon', url: '/module-plugin'},
            {name: 'legacy-addon', url: '/admin/addons?_plugin=old'},
            {name: 'external-market', url: 'https://market.idcsmart.com/shop/#/home-page'},
            {name: 'paymentInterface', url: '/payment-interface'},
        ]},
        {name: 'servers', url: '/module-management'},
    ];
    const filtered = header.methods.activeMenus.call(header.methods, saved);
    assert.deepEqual(JSON.parse(JSON.stringify(filtered)), [
        {name: 'settings', list: [{name: 'paymentInterface', url: '/payment-interface'}]},
        {name: 'servers', url: '/module-management'},
    ]);
    assert.equal(saved[5].list.length, 4, 'Filtering does not mutate the stored menu snapshot');
    const aside = options.find(component => component.computed?.menuList);
    assert.ok(aside, 'Compiled sidebar reads the same active menu filter');
    const sidebar = aside.computed.menuList.call({$store: {state: {subMenu: []}}});
    assert.deepEqual(JSON.parse(JSON.stringify(sidebar)), [{name: 'servers', url: '/module-management'}]);
    assert.equal(JSON.parse(cache.activeNav).length, 3, 'Filtering does not mutate cached sidebar data');

    const mixed = [{id: 1895, name: 'app-store', title: '资源与商店', url: '/app-store/app-list', list: [
        {id: 1898, name: 'appStore', url: '/app-store'},
        {id: 1899, name: 'UpperReaches', url: '/zjmf-api', list: [
            {id: 2098, name: 'downstream', url: '/downstream'},
            {id: 2100, name: 'manual', url: '/munual-resource'},
            {id: 2110, name: 'upstream', url: '/zjmf-api'},
        ]},
        {id: 1903, name: 'international', url: '/international-resources'},
    ]}];
    const resources = header.methods.activeMenus.call(header.methods, mixed);
    assert.equal(resources[0].name, 'resources');
    assert.equal(resources[0].url, '/zjmf-api');
    assert.equal(resources[0].title, '资源与商店');
    assert.deepEqual(resources[0].list.map(item => item.id), [1899]);
    assert.deepEqual(resources[0].list[0].list.map(item => item.id), [2098, 2100, 2110]);
    assert.deepEqual(header.methods.activeMenus.call(header.methods, [{id: '1903', url: 'https://www.doopre.com/'}]), [],
        'Historical string menu IDs cannot restore the retired international resource');
    header.methods.mapMenu.call(header.methods, mixed);
    assert.match(mixed[0].url, /,/);
    assert.equal(header.methods.activeMenus.call(header.methods, mixed)[0].url, '/zjmf-api',
        'A previously aggregated cache URL cannot hide the mixed resource container');
    assert.deepEqual(header.methods.activeMenus.call(header.methods, [{...mixed[0], id: 9999}]), [],
        'A retired store parent is not retained merely because it has children');

    const dispatches = [];
    const page = {$route: {path: '/zjmf-api'}, $set: (object, key, value) => { object[key] = value; }, zjmf_lang_type: 'CN', menuList: [{id: 10, url: '/home-page'}],
        $store: {dispatch(action, value) { dispatches.push([action, value]); }}};
    for (const [name, method] of Object.entries(header.methods)) page[name] = method.bind(page);
    cache.menuList = JSON.stringify(page.menuList);
    cache.activeNav = '[]';
    const before = {...cache};
    menuResponse = () => Promise.reject(new Error('Fixture unavailable'));
    await page.refreshResourcesMenu();
    assert.deepEqual(cache, before, 'A failed refresh retains the current cache and leaves the migration pending');
    assert.deepEqual(page.menuList, [{id: 10, url: '/home-page'}]);
    assert.deepEqual(dispatches, []);
    menuResponse = () => Promise.resolve({data: {status: 403, data: mixed}});
    await page.refreshResourcesMenu();
    assert.deepEqual(cache, before, 'A rejected menu response cannot replace current administrator permissions');
    menuResponse = () => Promise.resolve({data: {status: 200, data: mixed}});
    await page.refreshResourcesMenu();
    assert.deepEqual(plain(requests.at(-1)), {languagesys: 'CN'});
    assert.equal(page.menuList[0].name, 'resources');
    assert.deepEqual(JSON.parse(cache.activeNav).map(item => item.id), [2098, 2100, 2110]);
    assert.deepEqual(plain(dispatches[0]), ['addsubMenu', JSON.parse(cache.activeNav)]);
    assert.deepEqual(plain(dispatches[1]), ['addshowAside', true]);
    const completedRequests = requests.length;
    await page.refreshResourcesMenu();
    assert.equal(requests.length, completedRequests + 1, 'Each layout creation can request the current permitted menu');

    delete cache.resourcesMenuVersion;
    cache.activeNav = JSON.stringify([{id: 10, url: '/existing-sidebar'}]);
    cache.showAside = 'true';
    page.$route.path = '/unlisted-page';
    dispatches.length = 0;
    await page.refreshResourcesMenu();
    assert.deepEqual(JSON.parse(cache.activeNav), [], 'A fresh permitted menu clears stale sidebar nodes when the route is no longer present');
    assert.equal(cache.showAside, 'false');
    assert.deepEqual(plain(dispatches), [['addsubMenu', []], ['addshowAside', false]]);

    let invoked = 0;
    header.created.call({zjmf_lang_type: '', screenWidth: 1920, $route: {name: 'homePage'},
        activeMenus: value => value, setActiveNav() {}, $valIsNull: value => value == null, refreshResourcesMenu() { invoked++; }});
    assert.equal(invoked, 1, 'The existing authenticated layout triggers stale menu recovery at creation');
}

module.exports = {verifyTwiceConfirm, verifyVncConsole, verifyRetiredAddonMenus};
