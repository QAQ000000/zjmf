'use strict';

const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const {test} = require('node:test');
const vm = require('node:vm');

const customerDependencies = ['99af', 'a9e3', 'ac1f', '841c', '1276', '78e3', '59f4', '2877'];
const upgradeDependencies = ['b680', '51bf', 'e6c7', '2877'];
const reply = (status, data, msg) => ({data: {status, data, msg}});
const flush = () => new Promise(resolve => setImmediate(resolve));
const pending = () => new Promise(() => {});

function deferred() {
    let resolve;
    const promise = new Promise(done => { resolve = done; });
    return {promise, resolve};
}

function mount(view, dependencies, api, globals = {}) {
    const source = fs.readFileSync(path.join(__dirname, '../src/views', `${view}.vue`), 'utf8');
    const script = source.match(/<script>([\s\S]*?)<\/script>/)[1];
    assert.doesNotMatch(script, /regeneratorRuntime|96cf|1da1/);
    const events = [];
    const lang = new Proxy({}, {get: (_, key) => key});
    const location = {href: 'https://admin.example.test/current'};
    const factory = vm.runInNewContext(`(${script.replace('export default ', '')})`, {
        __adminRender0() {}, __adminStaticRenderFns0: [],
        window: {zjmf_cw_lang: lang}, location,
        localStorage: {getItem: () => '25'},
        open: url => events.push(['open', url]),
        history: {go: delta => events.push(['history', delta])},
        Math: Object.assign(Object.create(Math), {random: () => 0.5}),
        ...globals,
    });
    const seen = [];
    const imports = id => {
        seen.push(id);
        if (id === '2877') return {a: component => ({exports: component})};
        if (id === '78e3' || id === '51bf') return api;
        return {};
    };
    imports.r = () => {};
    const exports = {};
    factory({}, exports, imports);
    assert.deepEqual(seen, dependencies);
    const component = exports.default;
    const page = {
        $lang: lang,
        $route: {params: {}, query: {filter: 'pending'}},
        $router: {push: target => events.push(['route', target])},
        $message: {
            error: message => events.push(['error', message]),
            success: message => events.push(['success', message]),
        },
        $urlUpdate(search, href, query) {
            assert.equal(this, page);
            assert.equal(search, page.search);
            assert.equal(href, location.href);
            assert.equal(query, page.$route.query);
            events.push(['url', {...search}]);
        },
    };
    Object.assign(page, component.data.call(page), component.methods);
    return {component, page, events};
}

test('certification list sets loading in request order and keeps failed requests rejected', async () => {
    const request = deferred();
    let load = () => request.promise;
    const {page, events} = mount('CustomerAuthentication', customerDependencies, {
        d(search) {
            assert.equal(this, undefined);
            assert.equal(search, page.search);
            assert.equal(page.tableLoading, true);
            events.push(['request']);
            return load();
        },
    });
    page.btnLoading = true;
    const result = page.getData();
    assert.deepEqual(events.splice(0), [
        ['url', {page: 1, limit: 25, status: undefined, keywords: ''}], ['request'],
    ]);
    const list = [{uid: 42}];
    request.resolve(reply(200, {list, total: 43}));
    assert.equal(await result, undefined);
    assert.equal(page.tableData, list);
    assert.equal(page.total, 43);
    assert.equal(page.tableLoading, false);
    assert.equal(page.btnLoading, false);

    const offline = new Error('offline');
    load = () => Promise.reject(offline);
    page.btnLoading = true;
    await assert.rejects(page.getData(), error => error === offline);
    assert.equal(page.tableLoading, true);
    assert.equal(page.btnLoading, true);

    page.getData = function () {
        assert.equal(this, page);
        events.push(['refresh', page.search.page, page.search.limit]);
        return pending();
    };
    events.length = 0;
    assert.equal(await page.handleCurrentChange(4), undefined);
    assert.equal(await page.handleSizeChange(100), undefined);
    assert.deepEqual(events, [['refresh', 4, 25], ['refresh', 1, 100]]);
});

test('certification download validates image availability and resolves undefined', async () => {
    const {page, events} = mount('CustomerAuthentication', customerDependencies, {});
    assert.equal(await page.downloadImg({type: 1, pic: []}, 2), undefined);
    assert.equal(await page.downloadImg({type: 2, pic: []}, 2), undefined);
    assert.equal(await page.downloadImg({id: 71, type: 2, pic: ['photo']}, 2), undefined);
    assert.deepEqual(events, [
        ['error', 'personal_certification_not_picture'],
        ['error', 'user_not_upload_image'],
        ['open', 'certifi_download?id=71&type=2'],
    ]);
});

test('certification decisions resolve before the dialog, submit the original payload and refresh on success', async () => {
    const confirmation = deferred();
    const request = deferred();
    let save = () => request.promise;
    const {page, events} = mount('CustomerAuthentication', customerDependencies, {
        e(params) {
            assert.equal(this, undefined);
            events.push(['submit', {...params}]);
            return save();
        },
    });
    page.getData = function () {
        assert.equal(this, page);
        events.push(['refresh']);
        return pending();
    };
    page.$confirm = function (message, title, options) {
        assert.equal(this, page);
        events.push(['confirm', message, title, {...options}]);
        return confirmation.promise;
    };
    const row = {uid: 42, type: 2};
    assert.equal(await page.operating(row, 1), undefined);
    assert.deepEqual(events.splice(0), [['confirm', 'passcontinue_realname_authentication', 'hint', {
        confirmButtonText: 'confirm', cancelButtonText: 'cancel', type: 'warning',
    }]]);
    confirmation.resolve();
    await flush();
    assert.deepEqual(events.splice(0), [['submit', {
        uid: 42, type: 2, status: 1, error: 'backstage_manual_rejection',
    }]]);
    request.resolve(reply(200));
    await flush();
    assert.deepEqual(events.splice(0), [['success', 'passrealname_authentication_request'], ['refresh']]);

    page.$confirm = () => Promise.reject('cancel');
    assert.equal(await page.operating(row, 2), undefined);
    await flush();
    assert.deepEqual(events, []);

    let reason = 'Needs a new image';
    page.$prompt = function (message, title, options) {
        assert.equal(this, page);
        assert.equal(message, 'enter_reject');
        assert.equal(title, 'hint');
        assert.equal(options.confirmButtonText, 'confirm');
        assert.equal(options.cancelButtonText, 'cancel');
        assert.equal(options.inputErrorMessage, 'fill_reject_reason');
        assert.equal(options.inputPattern.test('   '), false);
        assert.equal(options.inputPattern.test(' a '), true);
        return Promise.resolve({value: reason});
    };
    save = () => Promise.resolve(reply(400, null, 'invalid'));
    assert.equal(await page.turndown(row, 2), undefined);
    await flush();
    assert.deepEqual(events.splice(0), [
        ['submit', {uid: 42, type: 2, status: 2, error: reason}], ['error', 'invalid'],
    ]);
    reason = '';
    save = () => Promise.resolve(reply(200));
    assert.equal(await page.turndown(row, 2), undefined);
    await flush();
    assert.deepEqual(events, [
        ['submit', {uid: 42, type: 2, status: 2, error: 'backstage_manual_rejection'}],
        ['success', 'realname_authentication_reject'], ['refresh'],
    ]);
});

test('upgrade creation redirects before requesting notes and preserves status and rejection handling', async () => {
    const notes = deferred();
    let load = () => notes.promise;
    const {component, page, events} = mount('SystemUpdata', upgradeDependencies, {
        p() {
            assert.equal(this, undefined);
            assert.equal(page.updateHtmlLoading, true);
            events.push(['notes']);
            return load();
        },
    });
    const created = component.created.call(page);
    assert.deepEqual(events.splice(0), [['route', 'home-page'], ['notes']]);
    page.$route.params.lastVersion = '3.5.8';
    notes.resolve(reply(200, 'release notes'));
    assert.equal(await created, undefined);
    assert.equal(page.updateHtmlLoading, false);
    assert.equal(page.updataContent, 'release notes');
    assert.equal(page.lastVersion, '3.5.8');

    load = () => Promise.resolve(reply('200', 'other notes', 'invalid'));
    assert.equal(await component.created.call(page), undefined);
    assert.equal(page.updataContent, 'release notes');
    assert.deepEqual(events.splice(0), [['notes'], ['error', 'invalid']]);

    const offline = new Error('offline');
    load = () => Promise.reject(offline);
    await assert.rejects(component.created.call(page), error => error === offline);
    assert.equal(page.updateHtmlLoading, true);
});

test('upgrade polls every three seconds, copies at 50%, and finalizes after the two-second delay', async () => {
    const start = deferred();
    const copy = deferred();
    const finish = deferred();
    let progress = '40%';
    let interval;
    let timeout;
    const {component, page, events} = mount('SystemUpdata', upgradeDependencies, {
        n() { assert.equal(this, undefined); events.push(['start']); return start.promise; },
        b() { assert.equal(this, undefined); events.push(['check']); return {data: {status: '200', progress}}; },
        o() { assert.equal(this, undefined); events.push(['copy']); return copy.promise; },
        q() { assert.equal(this, undefined); events.push(['finish']); return finish.promise; },
    }, {
        setInterval(callback, delay) { interval = callback; events.push(['interval', delay]); return 17; },
        setTimeout(callback, delay) { timeout = callback; events.push(['timeout', delay]); },
        clearInterval(id) { events.push(['clear', id]); },
    });
    page.timer = 9;
    const started = page.updateHandleClick();
    assert.deepEqual([page.active, page.bannerNum, page.progress, page.progressMsg], [false, 'banner1', 15, 'decompressing']);
    assert.deepEqual(events.splice(0), [['start']]);
    start.resolve();
    assert.equal(await started, undefined);
    assert.deepEqual(events.splice(0), [['clear', 9], ['interval', 3000]]);
    assert.equal(page.timer, 17);
    assert.equal(interval(), undefined);
    await flush();
    assert.deepEqual([page.bannerNum, page.progress, page.progressMsg], ['banner1', 20, 'decompressing']);
    assert.deepEqual(events.splice(0), [['check']]);

    progress = '50%';
    assert.equal(await page.getCheckUpdateReq(), undefined);
    assert.deepEqual([page.bannerNum, page.progress, page.progressMsg], ['banner2', 35, 'decompressing_successful']);
    assert.deepEqual(events.splice(0), [['check'], ['copy']]);
    copy.resolve();

    progress = '60%';
    await page.getCheckUpdateReq();
    assert.deepEqual([page.bannerNum, page.progress, page.progressMsg], ['banner3', 38.5, 'copy_that_file']);
    page.progress = 78;
    await page.getCheckUpdateReq();
    assert.equal(page.progress, 78);
    assert.deepEqual(events.splice(0), [['check'], ['check']]);

    progress = '100%';
    assert.equal(await page.getCheckUpdateReq(), undefined);
    assert.deepEqual([page.bannerNum, page.progress, page.progressMsg], ['banner4', 90, 'being_updated']);
    assert.deepEqual(events.splice(0), [['check'], ['timeout', 2000]]);
    const completed = timeout();
    assert.equal(page.bannerNum, 'banner5');
    assert.deepEqual(events.splice(0), [['clear', 17], ['finish']]);
    finish.resolve(reply(500, null, 'finished'));
    assert.equal(await completed, undefined);
    component.destroyed.call(page);
    assert.deepEqual(events, [['success', 'finished'], ['clear', 17]]);
});

test('upgrade action errors keep their message and finalization rejects through its timer callback', async () => {
    const offline = {msg: 'offline'};
    const fail = () => Promise.reject(offline);
    let check = fail;
    let timeout;
    const {page, events} = mount('SystemUpdata', upgradeDependencies, {
        n: fail, o: fail, b: () => check(), q: fail,
    }, {
        setTimeout(callback) { timeout = callback; },
        clearInterval(id) { events.push(['clear', id]); },
    });
    assert.equal(await page.updateHandleClick(), undefined);
    assert.equal(await page.upData(), undefined);
    assert.equal(await page.getCheckUpdateReq(), undefined);
    assert.deepEqual(events.splice(0), [['error', 'offline'], ['error', 'offline'], ['error', 'offline']]);

    check = () => reply(500, null, 'request failed');
    assert.equal(await page.getCheckUpdateReq(), undefined);
    assert.deepEqual(events.splice(0), [['error', 'upgrade_failed_tips_text'], ['history', -1]]);

    check = () => ({data: {status: 200, progress: '100%'}});
    await page.getCheckUpdateReq();
    await assert.rejects(timeout(), error => error === offline);
    assert.deepEqual(events, [['clear', null]]);
});
