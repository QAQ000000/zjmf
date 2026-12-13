'use strict';

const assert = require('node:assert/strict');
const path = require('node:path');
const {test} = require('node:test');
const vm = require('node:vm');
const {parseComponent} = require('vue-template-compiler');
const {readSource} = require('../tools/source-files.cjs');

const response = (status, fields) => ({data: {status, ...fields}});
const offline = new Error('offline');
const nextTurn = () => new Promise(resolve => setImmediate(resolve));

function deferred() {
    let resolve;
    const promise = new Promise(done => { resolve = done; });
    return {promise, resolve};
}

function mount(view, api, globals = {}) {
    const source = readSource(path.join(__dirname, '../src/views', view + '.vue'));
    const script = parseComponent(source).script.content.replace('export default ', '');
    const factory = vm.runInNewContext(`(${script})`, {
        __adminRender0() {}, __adminStaticRenderFns0: [], Blob,
        window: {zjmf_cw_lang: {}, document: {body: {clientWidth: 1200}}}, ...globals,
    });
    const imports = id => {
        assert.ok(!['96cf', '1da1'].includes(id), `obsolete async import ${id}`);
        return {
            '51bf': api, '0fe6': api, '5530': {a: Object.assign},
            '2877': {a: definition => ({exports: definition})},
        }[id];
    };
    imports.r = () => {};
    const exports = {};
    factory({}, exports, imports);
    const definition = exports.default;
    const events = [];
    const message = ({type, message}) => events.push([type, message]);
    for (const type of ['error', 'success', 'info']) message[type] = text => events.push([type, text]);
    const page = {
        $baseUrl: '/admin', $message: message,
        $lang: new Proxy({upgrade_confirm_msg: ' first <br /> second '}, {get: (lang, key) => lang[key] ?? key}),
        $router: {push: ({name}) => { events.push(['push', name]); return deferred().promise; }},
        $store: {commit: (...args) => events.push(args)},
        $createElement: (_, children) => children, $valIsNull: value => value === '',
    };
    Object.assign(page, definition.data.call(page), definition.methods);
    return {page, events, created: () => definition.created.call(page)};
}

test('database reports overlap and optimization starts a detached refresh', async () => {
    const reports = [];
    let optimization = response(409);
    const {page, events, created} = mount('DatabaseMessage', {
        f: () => { const report = deferred(); reports.push(report); return report.promise; },
        i: () => optimization,
    });
    assert.equal(created(), undefined);
    const second = page.getData();
    assert.equal(reports.length, 2);
    reports[1].resolve(response(403));
    assert.equal(await second, false);
    assert.equal(page.tableLoading, true);
    const rows = [{name: 'table'}];
    reports[0].resolve(response(200, {data: {report_array: rows, total_count: 1, total_rows: 3, total_size: '1 MB'}}));
    await nextTurn();
    assert.equal(page.tableData, rows);
    assert.deepEqual([page.total_count, page.total_rows, page.total_size, page.tableLoading], [1, 3, '1 MB', false]);
    assert.equal(await page.optimize(), false);
    assert.equal(page.optLoading, true);
    optimization = response(200);
    assert.equal(await page.optimize(), undefined);
    assert.deepEqual(events, [['success', '优化成功!']]);
    assert.equal(reports.length, 3);
    assert.equal(page.tableLoading, true);
    assert.equal(page.optLoading, false);
});

test('database download uses response headers and preserves rejected-request loading', async () => {
    const events = [];
    const link = {click() { events.push(['click', this.href, this.download]); }};
    const binary = new Blob(['dump'], {type: 'text/plain'});
    let fetch = () => ({data: binary, headers: {file_name: 'dump.sql'}});
    const {page} = mount('DatabaseMessage', {d: () => fetch()}, {
        document: {
            createElement: tag => { assert.equal(tag, 'a'); return link; },
            body: {appendChild: node => events.push(['append', node]), removeChild: node => events.push(['remove', node])},
        },
        window: {zjmf_cw_lang: {}, URL: {createObjectURL: blob => {
            assert.equal(blob.type, 'text/plain;charset=utf-8');
            assert.equal(blob.size, binary.size);
            return 'blob:dump';
        }}},
    });
    assert.equal(await page.download(), undefined);
    assert.deepEqual(events, [['append', link], ['click', 'blob:dump', 'dump.sql'], ['remove', link]]);
    assert.equal(page.downloading, false);
    fetch = () => Promise.reject(offline);
    await assert.rejects(page.download(), error => error === offline);
    assert.equal(page.downloading, true);
    await assert.rejects(page.downloadBinary(null, {}), {name: 'TypeError'});
});

test('message writer starts all initial requests and preserves response handling', async () => {
    const clients = deferred();
    const recipients = [{id: 2}];
    const calls = [];
    let templates = response(200, {templates: ['template']});
    const {page, created} = mount('MessageWrite', {
        d: query => { calls.push(['clients', {...query}]); return clients.promise; },
        c: type => { calls.push(['templates', type]); return templates; },
        a: type => { calls.push(['args', type]); return response(403); },
        b: () => { calls.push(['methods']); return response(500, {data: {send_method: ['system']}}); },
    }, {localStorage: {getItem: () => '{"send_type":"clients"}'}});
    assert.equal(created(), undefined);
    assert.deepEqual(calls, [['clients', {send_type: 'clients'}], ['templates', 'clients'], ['args', 'clients'], ['methods']]);
    await nextTurn();
    assert.deepEqual(page.messageTemplate, ['template']);
    assert.deepEqual(page.sendTypeOptions, ['system']);
    assert.equal(page.userNum, 0);
    clients.resolve(response(403, {client_count: 1, data: recipients}));
    await nextTurn();
    assert.equal(page.userList, recipients);
    assert.equal(page.userNum, 1);
    assert.equal(await page.getBaseArg(), false);
    templates = response(403);
    assert.equal(await page.getData(), false);
    templates = {then: (_, reject) => reject(offline)};
    await assert.rejects(page.getData(), error => error === offline);
});

test('message submit validates titles and detaches confirmation and sending', async () => {
    const confirmed = deferred();
    const sent = deferred();
    const requests = [];
    let rejectedSend;
    const {page, events} = mount('MessageWrite', {e: payload => {
        assert.equal(page.sendLoading, true);
        requests.push(payload.clients);
        if (requests.length === 1) return sent.promise;
        if (requests.length === 2) return Promise.resolve(response(409, {msg: 'blocked'}));
        return {then: callback => {
            rejectedSend = Promise.reject(offline).then(callback);
            rejectedSend.catch(() => {});
            return rejectedSend;
        }};
    }});
    Object.assign(page.formData, {send_mothod: [], is_market: '0'});
    assert.equal(await page.submit(), undefined);
    page.formData.send_mothod = ['system', 'email'];
    await page.submit();
    page.formData.is_market = 1;
    await page.submit();
    page.formData.system_subject = 'System';
    await page.submit();
    assert.deepEqual(events.splice(0), ['please_select_push_mode', 'please_select_message_type', 'title_cannot_be_empty',
        'title_cannot_be_empty_mail'].map(text => ['error', text]));
    page.formData.email_subject = 'Email';
    page.$confirm = () => confirmed.promise;
    assert.equal(await page.submit(), undefined);
    assert.deepEqual(requests, []);
    page.query.send_type = 'clients_and_host';
    page.userList = [{id: 2, host_id: 5}, {id: 3, host_id: 6}];
    confirmed.resolve();
    await nextTurn();
    assert.deepEqual(requests, ['2:5,3:6,']);
    assert.equal(page.formData.clients, page.userList);
    assert.equal(page.sendLoading, true);
    sent.resolve(response(200, {msg: 'sent'}));
    await nextTurn();
    assert.equal(page.sendLoading, false);
    page.query.send_type = 'clients';
    await page.submit();
    await nextTurn();
    assert.deepEqual(requests, ['2:5,3:6,', '2,3,']);
    assert.deepEqual(events, [['success', 'sent'], ['push', 'MarketingPush'], ['error', 'blocked']]);
    assert.equal(page.sendLoading, false);

    assert.equal(await page.submit(), undefined);
    await assert.rejects(rejectedSend, error => error === offline);
    assert.equal(page.sendLoading, true);
    let cancelHandler;
    page.$confirm = () => ({then: () => ({catch: handler => { cancelHandler = handler; }})});
    assert.equal(await page.submit(), undefined);
    assert.throws(() => cancelHandler('cancel'), {name: 'ReferenceError', message: 'data is not defined'});
    assert.equal(requests.length, 3);
});

test('system info waits for its request while version and download checks stay detached', async () => {
    const info = deferred();
    const version = deferred();
    const download = deferred();
    const calls = [];
    let versionResult = version.promise;
    const {page, events, created} = mount('SystemMessage', {
        l: () => info.promise,
        h: () => { calls.push('version'); return versionResult; },
        g: () => { calls.push('download'); return download.promise; },
    });
    const creation = created();
    assert.equal(page.dataLoading, true);
    assert.deepEqual(calls, []);
    info.resolve(response(200, {data: {system_version_type: 'stable', install_version: '3.5.8'}}));
    assert.equal(await creation, undefined);
    assert.deepEqual(calls, ['version']);
    assert.equal(page.dataLoading, false);
    assert.equal(page.versionType, 'stable');
    version.resolve(response(200, {data: {last_version: '3.5.9', last_version_check: 'check'}}));
    await nextTurn();
    assert.deepEqual([page.lastVersion, page.lastVersionCheck, page.isLastestVersion], ['3.5.9', 'check', false]);
    assert.deepEqual(calls, ['version', 'download']);
    download.resolve(response(403, {data: {is_download: 1}}));
    await nextTurn();
    assert.equal(page.isDownload, 1);
    versionResult = response(403, {msg: 'unavailable'});
    await page.getLastVersion('3.5.8');
    assert.deepEqual(calls.slice(-2), ['version', 'download']);
    assert.deepEqual(events, [['setIsFirstVersion', false], ['error', 'unavailable']]);
    versionResult = {then: (_, reject) => reject(offline)};
    await assert.rejects(page.getLastVersion('3.5.8'), error => error === offline);
    assert.equal(page.dataLoading, true);
});

test('system polling overlaps, reports errors and clears timers on terminal responses', async () => {
    const polls = [];
    const cleared = [];
    let tick;
    const {page, events} = mount('SystemMessage', {
        b: () => { const poll = deferred(); polls.push(poll); return poll.promise; },
        e: () => { assert.equal(page.dialogVisible, true); return Promise.reject({msg: 'start failed'}); },
        g: () => Promise.reject(offline),
    }, {
        setInterval: (callback, delay) => { assert.equal(delay, 1000); tick = callback; return 2; },
        clearInterval: id => cleared.push(id),
    });
    page.timer = 1;
    assert.equal(await page.updateHandleClick(), undefined);
    assert.deepEqual(cleared, [1]);
    const first = tick();
    const second = tick();
    assert.equal(polls.length, 2);
    polls[0].resolve(response(200, {progress: '10%'}));
    await first;
    assert.deepEqual([page.progress, page.updateDesc], [10, 'being_updated']);
    polls[1].resolve(response(200, {progress: '20%', progress_msg: '45.5% done', msg: 'downloading'}));
    await second;
    assert.deepEqual([page.progress, page.updateDesc], [45.5, 'downloading']);
    for (const progress of ['30%', 'failed']) {
        const polling = tick();
        polls.at(-1).resolve(response(200, {progress}));
        await polling;
    }
    assert.deepEqual([page.progress, page.updateDesc, page.dialogVisible], [100, 'download_completes', false]);
    assert.deepEqual(cleared, [1, 2, 2]);
    assert.deepEqual(events, [['error', 'start failed'], ['error', 'download_failed']]);
    assert.equal(await page.checkIsDownload(), undefined);
    assert.equal(page.isDownload, 0);
});

test('system version switch rolls back and update content caches only success', async () => {
    let switchVersion = () => response(403, {msg: 'switch failed'});
    let content = () => response(403, {msg: 'content failed'});
    let contentRequests = 0;
    const {page, events} = mount('SystemMessage', {
        m: ({type}) => { assert.equal(type, 'beta'); return switchVersion(); },
        p: () => { contentRequests++; return content(); },
    });
    page.getSystemInfo = () => { events.push(['refresh']); return deferred().promise; };
    page.versionType = 'stable';
    for (const outcome of ['cancel', 'status', 'offline', 'success']) {
        page.listArray.system_version_type = 'beta';
        page.$confirm = lines => {
            assert.deepEqual(Array.from(lines, line => [...line]), [['first'], ['second']]);
            return outcome === 'cancel' ? Promise.reject('cancel') : Promise.resolve();
        };
        if (outcome === 'offline') switchVersion = () => Promise.reject(offline);
        if (outcome === 'success') switchVersion = () => response(200, {msg: 'switched'});
        assert.equal(page.toggleVersion(), undefined);
        await nextTurn();
        assert.equal(page.listArray.system_version_type, outcome === 'success' ? 'beta' : 'stable');
    }
    await page.getUpdateContent();
    assert.equal(page.updateContentDialog, true);
    assert.equal(page.updateModalLoading, false);
    content = () => Promise.reject(offline);
    await assert.rejects(page.getUpdateContent(), error => error === offline);
    assert.equal(page.updateModalLoading, true);
    content = () => response(200, {data: 'changes'});
    await page.getUpdateContent();
    await page.getUpdateContent();
    assert.equal(page.updataContent, 'changes');
    assert.equal(page.updateModalLoading, false);
    assert.equal(contentRequests, 3);
    assert.deepEqual(events, [['error', 'switch failed'], ['success', 'switched'], ['refresh'], ['error', 'content failed']]);
});
