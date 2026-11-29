const assert = require('node:assert/strict');
const vm = require('node:vm');
const {readFactory} = require('../tools/baseline.cjs');

function loadPage(directory, inventory, id, window, stubs) {
    const context = vm.createContext({window, Promise});
    const cache = new Map();

    function requireModule(moduleId) {
        if (Object.hasOwn(stubs, moduleId)) return stubs[moduleId];
        if (cache.has(moduleId)) return cache.get(moduleId).exports;
        if (![id, '1da1', '96cf', 'ade3'].includes(moduleId)) return {};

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

module.exports = {verifyTwiceConfirm, verifyVncConsole};
