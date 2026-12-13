const assert = require('node:assert/strict');
const path = require('node:path');
const {test} = require('node:test');
const vm = require('node:vm');
const {parseComponent} = require('vue-template-compiler');
const {readSource} = require('../tools/source-files.cjs');

const src = path.join(__dirname, '../src');
const response = (status, fields = {}) => ({data: {status, ...fields}});
const tick = () => new Promise(resolve => setImmediate(resolve));
const offline = new Error('offline');
function deferred() {
    let resolve, reject;
    const promise = new Promise((yes, no) => { resolve = yes; reject = no; });
    return {promise, resolve, reject};
}

function mount(api = {}, statusApi = {}) {
    const context = {
        __adminRender0() {}, __adminStaticRenderFns0: [], __adminRender1() {}, __adminStaticRenderFns1: [],
        window: {zjmf_cw_lang: {}}, localStorage: {getItem: () => null},
    };
    const source = readSource(path.join(src, 'views/SupportTicketDetail.vue'));
    const script = parseComponent(source).script.content.replace('export default ', '');
    assert.doesNotMatch(script, /regeneratorRuntime/);
    const factories = readSource(path.join(src, 'factories/SupportTicketDetail/modules-af9c-fb6a.js'));
    const iterator = {};
    const loadHelper = () => ({});
    loadHelper.d = (exports, key, get) => Object.defineProperty(exports, key, {get});
    vm.runInNewContext(`({${factories}})`, context)['0:b85c']({}, iterator, loadHelper);
    const imports = key => {
        assert.ok(!['96cf', '1da1'].includes(key), `obsolete import ${key}`);
        return {2877: {a: component => ({exports: component})}, b85c: iterator, a200: api, 5394: statusApi}[key];
    };
    imports.r = () => {};
    const exports = {};
    vm.runInNewContext(`(${script})`, context)({}, exports, imports);
    const component = exports.default;
    const events = [];
    let validate;
    const instance = {
        $route: {query: {id: '7', tid: 'T7'}}, $lang: new Proxy({}, {get: (_, key) => key}),
        $safeEditorHtml: html => `safe:${html}`, $qs: {stringify: JSON.stringify},
        $refs: {
            transferForm: {validate: callback => { validate = callback; return true; }},
            attachment: {uploadFiles: [], clearFiles: () => events.push('clear')},
        },
        $message: Object.fromEntries(['error', 'warning', 'success'].map(level => [level, msg => {
            events.push([level, msg]);
            return 'message result';
        }])),
        $router: {go: offset => events.push(offset)},
    };
    const table = component.components.ticketTable;
    return {
        page: Object.assign(instance, component.data.call(instance), component.methods),
        table: Object.assign({}, table.data(), table.methods), created: component.created,
        events, validate: valid => validate(valid),
    };
}

test('detail and status start together and the two product searches keep their own flags', async () => {
    const status = deferred();
    const detail = deferred();
    const calls = [];
    const {page, table, created} = mount({
        m: id => { calls.push(id); return detail.promise; },
        o: search => { calls.push(search.search_all); return response(200, {hosts: [], total: 2}); },
    }, {e: () => { calls.push('status'); return status.promise; }});
    assert.equal(created.call(page), undefined);
    assert.deepEqual(calls, ['status', '7']);
    const fields = [1, 2, 3];
    const ticket = {uid: 4, hostid: 5, host: []};
    const list = [{}];
    detail.resolve(response(200, {data: {ticket, list, customfields: fields, user: {signature: '<p>'}}}));
    status.resolve(response(403));
    await tick();
    assert.equal(page.noPower, true);
    assert.equal(page.formData, ticket);
    assert.equal(list[0].showInfo, true);
    assert.deepEqual([...page.customfields], [[1, 2], [3]]);
    assert.deepEqual(fields, []);
    assert.equal(page.replyContent, 'safe:<p>');
    await page.getTicketHosts(true);
    await page.getTicketHosts();
    await table.getTicketHosts(true);
    await table.getTicketHosts();
    assert.deepEqual(calls.slice(2), [1, 1, 1, 0]);
    assert.equal(table.total, 2);
});

test('closing and deleting preserve confirmation, detached returns and failure handling', async () => {
    const calls = [];
    const close = deferred();
    const {page, events} = mount({
        c: ({status}) => {
            calls.push(status);
            if (status === 4) return close.promise;
            if (status === 3) return Promise.reject(offline);
            return response(409, {msg: 'direct'});
        },
        e: ({id}) => { calls.push(['reply', id]); return Promise.reject(offline); },
        d: ({id}) => { calls.push(['note', id]); return response(409, {msg: 'delete'}); },
    });
    let confirm = deferred();
    page.$confirm = () => confirm.promise;
    assert.equal(await page.closeTicketHandleClick(4, 'confirm'), undefined);
    assert.deepEqual(calls, []);
    confirm.reject('cancel');
    await tick();
    assert.deepEqual(calls, []);
    confirm = deferred();
    await page.closeTicketHandleClick(4, 'confirm');
    confirm.resolve();
    await tick();
    assert.deepEqual(calls, [4]);
    close.resolve(response(409, {msg: 'confirmed'}));
    await tick();
    assert.equal(await page.closeTicketHandleClick(2), undefined);
    await assert.rejects(page.closeTicketHandleClick(3), error => error === offline);
    assert.equal(page.deleteTicketReply(8, 'r'), undefined);
    assert.equal(page.deleteTicketReply(9, 'n'), undefined);
    page.deleteTicketReply(10, 't');
    await tick();
    assert.deepEqual(calls, [4, 2, 3, ['reply', 8], ['note', 9]]);
    assert.deepEqual(events, [['error', 'confirmed'], ['warning', 'direct'], ['warning', 'delete']]);
});

test('reply actions preserve attachment guards, loading and detached close timing', async () => {
    const close = deferred();
    const calls = [];
    let reply = response(200, {msg: 'sent'});
    const {page, events} = mount({
        q: ({id, content, attachment}) => { calls.push([id, content, ...attachment]); return reply; },
        c: ({id}) => { calls.push([...id]); return close.promise; },
    });
    page.getTicketDetail = () => { events.push('refresh'); return deferred().promise; };
    page.$refs.attachment.uploadFiles = (function* () {
        try { yield {status: 'uploading'}; } finally { events.push('iterator closed'); }
    })();
    assert.equal(await page.replyHandleClick(), 'message result');
    assert.equal(page.btnLoading, false);
    page.$refs.attachment.uploadFiles = [{status: 'uploading'}];
    assert.equal(await page.replyAndCloseHandleClick(), 'message result');
    assert.deepEqual(calls, []);
    page.$refs.attachment.uploadFiles = [{status: 'success'}];
    page.replyContent = 'reply';
    page.attachmentfileList = ['file'];
    assert.equal(await page.replyAndCloseHandleClick(), undefined);
    assert.equal(page.racBtnLoding, true);
    close.resolve(response(409, {msg: 'close'}));
    await tick();
    assert.equal(page.racBtnLoding, false);
    assert.equal(await page.replyHandleClick(), undefined);
    assert.deepEqual(calls, [['7', 'reply', 'file'], ['7'], ['7', 'reply', 'file']]);
    assert.deepEqual(events, [
        ['error', 'delete_attachment_submitting'], 'iterator closed', ['error', 'delete_attachment_submitting'],
        ['warning', 'close'], 'refresh', ['success', 'sent'], 'clear', -1,
    ]);
    assert.equal(page.replyContent, '');
    assert.equal(page.attachmentfileList.length, 0);
    const failedReply = deferred();
    reply = failedReply.promise;
    const sending = page.replyHandleClick();
    failedReply.reject(offline);
    await assert.rejects(sending, error => error === offline);
    assert.equal(page.btnLoading, true);
});

test('assignment validation and settings refresh retain their return and loading behavior', async () => {
    const calls = [];
    let transfer = response(409, {msg: 'transfer'});
    const {page, events, validate} = mount({
        s: () => Promise.reject(offline),
        u: form => { calls.push(form); return transfer; },
        a: () => response(409, {msg: 'note'}),
        h: serialized => { calls.push(JSON.parse(serialized).id); return response(200, {msg: 'saved'}); },
    });
    assert.equal(page.handelConfirm(), undefined);
    assert.equal(await validate(false), undefined);
    assert.deepEqual(calls, []);
    assert.equal(await validate(true), undefined);
    assert.equal(calls[0], page.transferFormData);
    assert.equal(page.trDiaLoading, false);
    const failedTransfer = deferred();
    transfer = failedTransfer.promise;
    const assignment = validate(true);
    failedTransfer.reject(offline);
    await assert.rejects(assignment, error => error === offline);
    assert.equal(page.trDiaLoading, true);
    await assert.rejects(page.ticketReceive(), error => error === offline);
    assert.equal(page.receiveLoading, true);
    page.remarkContent = 'keep';
    await page.addTicketNoteHandleClick();
    assert.equal(page.remarkContent, 'keep');
    for (const name of ['getTicketDetail', 'getAddPageInfoList', 'getStatus']) {
        page[name] = () => { calls.push(name); return deferred().promise; };
    }
    assert.equal(await page.submitForm(), undefined);
    assert.equal(page.btnLoading, false);
    assert.deepEqual(calls.slice(2), [7, 'getTicketDetail', 'getAddPageInfoList', 'getStatus']);
    assert.deepEqual(events, [['error', 'transfer'], ['success', 'note'], ['success', 'saved']]);
});
