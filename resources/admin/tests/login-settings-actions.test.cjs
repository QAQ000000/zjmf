'use strict';

const assert = require('node:assert/strict');
const {readFileSync} = require('node:fs');
const path = require('node:path');
const {test} = require('node:test');
const vm = require('node:vm');

const reply = (status, data, msg = 'saved') => ({data: {status, data, msg}});
const pending = () => new Promise(() => {});
const plain = value => JSON.parse(JSON.stringify(value));
const dependencies = {
    Login: '4160 d81d a9e3 ac1f 1276 159b 7ded 51bf 4aaa c975 13d5 ace4 b0c0 d3b7 5cc6 9a8c a975 735e c1ac d139 3a7b d5d6 82f8 e91f 60bd 5f96 3280 3fcc ca91 25a1 cd26 3c5d 2954 649e 219c 170b b39a 72f7 2ef0 alternative-auth bd1f 2877 183c',
    LoginSetting: '4de4 caad b0c0 2532 4e11 2877 e1b8 a494 7ded 4ef5',
    ThirdLogin: '4de4 caad b0c0 2532 e1b8 8180 7ded 5a70 2877',
};

function mount(view, modules) {
    const source = readFileSync(path.join(__dirname, '../src/views', `${view}.vue`), 'utf8');
    const script = source.match(/<script>([\s\S]*?)<\/script>/)[1];
    assert.doesNotMatch(script, /regeneratorRuntime|["'](?:96cf|1da1)["']/);
    const factory = vm.runInNewContext(`(${script.replace('export default ', '')})`, {
        __adminRender0() {}, __adminStaticRenderFns0: [],
        __adminRender1() {}, __adminStaticRenderFns1: [],
        window: {zjmf_cw_lang: {}, document: {body: {clientWidth: 1440}}},
    });
    const seen = [];
    const importModule = id => {
        seen.push(id);
        return id === '2877' ? {a: component => ({exports: component})} : modules[id] ?? {};
    };
    importModule.r = () => {};
    const exports = {};
    factory({}, exports, importModule);
    assert.deepEqual(seen, dependencies[view].split(' '));

    const events = [];
    const message = ({type, message}) => { events.push([type, message]); return 'message return'; };
    for (const type of ['error', 'success', 'warning']) {
        message[type] = text => message({type, message: text});
    }
    const page = {
        $lang: {free_version_this_feature_is_not_available: 'unavailable'},
        $message: message,
        $refs: {},
        $qs: {stringify: JSON.stringify},
        $set(object, key, value) { assert.equal(this, page); object[key] = value; },
    };
    const component = exports.default;
    Object.assign(page, component.data.call(page), component.methods);
    return {page, events};
}

test('Login compares legacy version numbers and clears loading only after a response', async () => {
    const offline = new Error('offline');
    let respond;
    let request = () => new Promise(resolve => { respond = resolve; });
    const {page, events} = mount('Login', {'51bf': {
        h() { assert.equal(this, undefined); return request(); },
    }});
    page.$store = {commit(name, value) { events.push([name, value, page.dataLoading]); }};
    page.dataLoading = true;
    const checking = page.getLastVersion('1.2.9');
    assert.equal(page.dataLoading, true);
    respond(reply(200, {last_version: '1.2.10'}));
    assert.equal(await checking, undefined);
    request = () => reply(200, {last_version: '1.3.0'});
    assert.equal(await page.getLastVersion('1.3.0'), undefined);
    request = () => reply(400, null, 'invalid');
    assert.equal(await page.getLastVersion(null), undefined);
    assert.deepEqual(events, [['setIsFirstVersion', false, false], ['setIsFirstVersion', true, false], ['error', 'invalid']]);
    page.dataLoading = true;
    request = () => { throw offline; };
    await assert.rejects(page.getLastVersion('1.2.9'), error => error === offline);
    assert.equal(page.dataLoading, true);
});

test('LoginSetting loads registration options and submits through the validator', async () => {
    const config = {
        register_email_allowlist_enabled: 1,
        register_email_allowlist: 'example.test',
        clients_profoptional_list: Object.assign(Object.create({legacy: 'Legacy'}), {phone: 'Phone', email: 'Email'}),
        clients_profoptional_checked: ['phone', 'legacy'],
        login_register_custom_require: [{name: 'phone', require: 0}, {name: 'phone', require: 1}, {name: 'legacy', require: 0}],
    };
    const offline = new Error('offline');
    let load = () => reply(400);
    let save = () => reply(200);
    const {page, events} = mount('LoginSetting', {a494: {
        i() { assert.equal(this, undefined); assert.equal(page.settingsLoaded, false); return load(); },
        u(payload) {
            assert.equal(this, undefined);
            assert.equal(page.btnLoading, true);
            const form = JSON.parse(payload);
            assert.equal(form.register_email_allowlist, 'example.test');
            assert.deepEqual(form.clients_profoptional, ['phone', 'legacy']);
            assert.deepEqual(form.login_register_custom_require, [{name: 'phone', require: 1}, {name: 'legacy', require: 0}]);
            events.push(['save']);
            return save();
        },
    }});
    let validate;
    page.$refs.loginSettingForm = {validate(callback) { validate = callback; return 'validator return'; }};
    assert.equal(page.submitForm(), undefined);
    assert.equal(validate, undefined);
    assert.equal(await page.getData(), false);
    assert.equal(page.settingsLoaded, false);
    load = () => reply(200, config);
    assert.equal(await page.getData(), undefined);
    assert.equal(page.settingsLoaded, true);
    assert.equal(page.clients_profoptionalOptions, config.clients_profoptional_list);
    assert.deepEqual(plain(page.regOptions), [
        {value: 'phone', label: 'Phone', check: true, require: 1},
        {value: 'email', label: 'Email', check: false},
        {value: 'legacy', label: 'Legacy', check: true, require: 0},
    ]);
    assert.equal(page.submitForm(), undefined);
    assert.equal(await validate.call({}, false), false);
    assert.deepEqual(events, []);
    load = () => { events.push(['refresh', page.btnLoading]); return pending(); };
    assert.equal(await validate.call({}, true), undefined);
    assert.deepEqual(events.splice(0), [['save'], ['success', 'saved'], ['refresh', true]]);
    assert.equal(page.settingsLoaded, false);
    assert.equal(page.btnLoading, false);
    save = () => reply(400, null, 'invalid');
    assert.equal(await validate(true), undefined);
    assert.deepEqual(events.splice(0), [['save'], ['error', 'invalid']]);
    assert.equal(page.btnLoading, false);
    save = () => Promise.reject(offline);
    await assert.rejects(validate(true), error => error === offline);
    assert.equal(page.btnLoading, true);
});

for (const view of ['LoginSetting', 'ThirdLogin']) {
    test(`${view} preserves OAuth requests, status handling and refresh order`, async () => {
        const settings = view === 'LoginSetting';
        const rows = [1, 0, '1', 2].map(status => ({status}));
        const plugin = {dirName: 'provider', config: Object.assign(Object.create({legacy: {name: 'scope', value: 'basic'}}), {
            id: {name: 'client_id', value: '123'},
        }), admin_supported: true, admin_login_enabled: 0};
        const offline = new Error('offline');
        let read = () => reply(200, [plugin]);
        let list = () => reply(200, rows);
        let write = () => reply(200);
        const {page, events} = mount(view, {e1b8: {
            a() { assert.equal(this, undefined); return read(); },
            b() { assert.equal(this, undefined); return list(); },
            c(payload) { assert.equal(this, undefined); events.push(['install', plain(payload), page.setItemLoading]); return write(); },
            d(payload) { assert.equal(this, undefined); events.push(['save', payload]); return write(); },
            e(payload) { assert.equal(this, undefined); events.push(['suspend', plain(payload)]); return write(); },
        }, '7ded': {b() { assert.equal(this, undefined); return reply(400, null, 'common failed'); }}});

        const configList = settings ? 'activeList' : 'oauthConfigList';
        const oauthList = settings ? 'allOauthList' : 'tableData';
        assert.equal(await page.getCommon(), undefined);
        assert.equal(await page.getOauth(), undefined);
        assert.equal(await page.getOauthConfig(), undefined);
        assert.equal(page[oauthList], rows);
        assert.equal(page[configList][0], plugin);
        assert.deepEqual(rows.map(row => row.check), settings ? [true, true, false, false] : Array(4).fill(undefined));
        read = list = () => reply(400, null, 'load failed');
        assert.equal(await page.getOauth(), undefined);
        assert.equal(await page.getOauthConfig(), undefined);
        assert.equal(page[oauthList], rows);
        assert.equal(page[configList][0], plugin);
        assert.deepEqual(events.splice(0), [['error', 'common failed'], ['error', 'load failed'], ['error', 'load failed']]);

        page.getOauth = () => { events.push(['list', page.setItemLoading, page.dialogVisible]); return pending(); };
        page.getOauthConfig = () => { events.push(['config', page.setItemLoading, page.dialogVisible]); return pending(); };
        page.professionalFunc = [];
        for (const action of ['setItem', 'submit', 'suspend']) assert.equal(await page[action](plugin), undefined);
        assert.deepEqual(events.splice(0), Array(3).fill(['warning', 'unavailable']));
        page.professionalFunc = ['Oauth'];
        const refresh = (type, dialog) => [type, settings ? false : undefined, dialog];
        const params = {dirName: 'provider'};
        const install = ['install', params, settings ? true : undefined];
        assert.equal(await page.setItem(settings ? plugin.dirName : plugin), undefined);
        assert.deepEqual(events.splice(0), [install, ['success', 'saved'], refresh('list', page.dialogVisible), refresh('config', page.dialogVisible)]);
        write = () => reply(400, null, 'invalid');
        assert.equal(await page.setItem(settings ? plugin.dirName : plugin), undefined);
        assert.deepEqual(events.splice(0), [install, ['error', 'invalid']]);
        if (settings) assert.equal(page.setItemLoading, false);

        if (!settings) Object.assign(page, {row: plugin, configs: plugin.config, adminSupported: true, adminEnabled: 0, dialogVisible: true});
        const save = ['save', JSON.stringify({dirName: 'provider', admin_login_enabled: 0, app: {client_id: '123', scope: 'basic'}})];
        assert.equal(await page.submit(plugin), undefined);
        assert.deepEqual(events.splice(0), [save, ['error', 'invalid']]);
        const dialogBeforeSave = settings ? undefined : true;
        assert.equal(page.dialogVisible, dialogBeforeSave);
        write = () => reply(200);
        assert.equal(await page.submit(plugin), undefined);
        assert.deepEqual(events.splice(0), [save, ['success', 'saved'], refresh('list', dialogBeforeSave), refresh('config', dialogBeforeSave)]);
        assert.equal(page.dialogVisible, settings ? undefined : false);

        assert.equal(await page.suspend(plugin), undefined);
        const suspendEvents = [['suspend', params], ['success', 'saved'], refresh('list', page.dialogVisible)];
        if (settings) suspendEvents.push(refresh('config', page.dialogVisible));
        assert.deepEqual(events.splice(0), suspendEvents);
        write = () => Promise.reject(offline);
        await assert.rejects(page.setItem(settings ? plugin.dirName : plugin), error => error === offline);
        assert.deepEqual(events, [install]);
        if (settings) assert.equal(page.setItemLoading, true);
    });
}
