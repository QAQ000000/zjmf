const assert = require('node:assert/strict');
const vm = require('node:vm');
const {readFactory} = require('../tools/baseline.cjs');
const plain = value => JSON.parse(JSON.stringify(value));
const {navigation} = require('./menu-fixture.cjs');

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
    const options = [], requests = [];
    let menuResponse;
    const cache = {activeNav: JSON.stringify([{name: 'appStoreNew', url: '/app-store'}])};
    loadPage(directory, inventory, '7abe', {zjmf_cw_lang: {}}, {
        '2877': {a(component) { options.push(component); return {exports: component}; }},
        '7ded': {d(params) { requests.push(params); return menuResponse(); }},
    }, {localStorage: {getItem: key => cache[key] ?? null, setItem: (key, value) => {cache[key] = value;}, removeItem: key => {delete cache[key];}}});
    const header = options.find(component => component.methods?.activeMenus);
    const aside = options.find(component => component.computed?.menuList);
    assert.ok(header && aside, 'Compiled layout uses the shared menu contract');
    assert.deepEqual(plain(header.methods.activeMenus([{id: 1895, name: 'appStore', url: '/app-store'}])), [],
        'Unversioned legacy menus without navigation metadata cannot be rendered');
    assert.deepEqual(plain(aside.computed.menuList.call({$store: {state: {subMenu: []}}})), [],
        'An empty authorized store never revives a cached sidebar');
    const resources = navigation([{id: 'remapped-resource-root', name: 'resources', title: '资源与商店', url: '/zjmf-api',
        navigation: {presentation: 'dropdown'}, list: [
            {id: 'remapped-upstream', name: 'UpperReaches', title: '上下游', url: '/zjmf-api', list: [
                {id: 7001, name: 'downstream', url: '/downstream'},
                {id: 7002, name: 'manual', url: '/munual-resource'},
                {id: 7003, name: 'upstream', url: '/zjmf-api'},
            ]},
        ]}]);
    const custom = navigation([{id: '1903', name: 'appStore', url: '/app-store', list: [
        {id: 1895, name: 'plugins', url: 'https://market.idcsmart.com/custom', navigation: {target: 'external'}},
    ]}]);
    assert.deepEqual(plain(header.methods.activeMenus(custom)), custom,
        'The frontend follows authoritative data without a feature name, URL, or numeric ID catalog');
    const cloned = header.methods.activeMenus(resources);
    cloned[0].list[0].url = '/changed';assert.equal(resources[0].list[0].url, '/zjmf-api');
    const dispatches = [];
    const page = {$route: {path: '/zjmf-api'}, $set: (object, key, value) => {object[key] = value;}, zjmf_lang_type: 'CN',
        menuList: navigation([{id: 10, url: '/home-page'}]),
        $store: {dispatch(action, value) {dispatches.push([action, plain(value)]);}}};
    for (const [name, method] of Object.entries(header.methods)) page[name] = method.bind(page);
    cache.menuList = JSON.stringify(page.menuList);cache.activeNav = '[]';
    const before = {...cache};
    menuResponse = () => Promise.reject(new Error('Fixture unavailable'));
    await page.refreshResourcesMenu();
    assert.deepEqual(cache, before, 'A failed refresh preserves the current validated cache');assert.deepEqual(dispatches, []);
    menuResponse = () => Promise.resolve({data: {status: 403, data: resources}});
    await page.refreshResourcesMenu();assert.deepEqual(cache, before);
    menuResponse = () => Promise.resolve({data: {status: 200, data: resources}});
    await page.refreshResourcesMenu();
    assert.deepEqual(plain(requests.at(-1)), {languagesys: 'CN'});
    assert.equal(page.menuList[0].id, 'remapped-resource-root');
    assert.deepEqual(JSON.parse(cache.activeNav).map(item => item.id), [7001, 7002, 7003]);
    assert.deepEqual(dispatches, [['addsubMenu', JSON.parse(cache.activeNav)], ['addshowAside', true]]);
    assert.equal(resources[0].url, '/zjmf-api', 'Activation never aggregates descendant URLs into the root');
    const completed = requests.length;await page.refreshResourcesMenu();assert.equal(requests.length, completed + 1);
    page.$route.path = '/unlisted-page';dispatches.length = 0;
    await page.refreshResourcesMenu();
    assert.deepEqual(JSON.parse(cache.activeNav), []);assert.equal(cache.showAside, 'false');
    assert.deepEqual(dispatches, [['addsubMenu', []], ['addshowAside', false]]);
    menuResponse = () => Promise.resolve({data: {status: 200, data: []}});
    await page.refreshResourcesMenu();assert.deepEqual(JSON.parse(cache.menuList), []);
    assert.deepEqual(JSON.parse(cache.activeNav), []);
    let invoked = 0;
    header.created.call({zjmf_lang_type: '', screenWidth: 1920, $route: {name: 'homePage'},
        cacheMenus: value => value, setActiveNav() {}, $valIsNull: value => value == null, refreshResourcesMenu() {invoked++;}});
    assert.equal(invoked, 1, 'Every authenticated layout retries authoritative recovery');
}

module.exports = {verifyTwiceConfirm, verifyVncConsole, verifyRetiredAddonMenus};
