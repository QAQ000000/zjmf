const assert = require('node:assert/strict');
const {readFileSync} = require('node:fs');
const path = require('node:path');
const {setImmediate: flush} = require('node:timers/promises');
const {test} = require('node:test');
const vm = require('node:vm');

function component(name, modules) {
    const source = readFileSync(path.join(__dirname, '../src/views', `${name}.vue`), 'utf8');
    const script = source.match(/<script>([\s\S]*?)<\/script>/)[1];
    assert.doesNotMatch(script, /regeneratorRuntime|"96cf"|"1da1"/);
    const factory = vm.runInNewContext(`(${script.replace('export default ', '')})`, {
        __adminRender0() {}, __adminStaticRenderFns0: [],
        window: {zjmf_cw_lang: {}}, location: {href: '/admin/#/support-statistics'},
    });
    const requireModule = id => id === '2877' ? {a: options => ({exports: options})} : modules[id];
    requireModule.r = () => {};
    const exports = {};
    factory({exports}, exports, requireModule);
    return exports.default;
}

test('preset reply form gates requests and passes through callback rejection', async () => {
    let validate;
    const events = [];
    const failure = new Error('save failed');
    const {methods} = component('AddeditPreReply', {6336: {
        a: form => { events.push(['create', form.cid]); return {data: {status: 200}}; },
        e: form => { events.push(['edit', form.id]); throw failure; },
    }});
    const page = {
        addPreReplyFormData: {cid: 3, content: ''},
        $refs: {addPreReplyForm: {validate(callback) { validate = callback; return true; }}},
        $message: message => events.push(message.type),
        $router: {push: route => events.push(route.path)},
    };
    assert.equal(methods.preReplySubmit.call(page), undefined);
    await validate(true);
    page.addPreReplyFormData.content = 'reply';
    methods.preReplySubmit.call(page);
    await validate(false);
    assert.deepEqual(events, []);
    assert.equal(await validate(true), undefined);
    page.id = 7;
    await assert.rejects(validate(true), error => error === failure);
    assert.deepEqual(events, [['create', 3], 'success', '/preset-reply', ['edit', 7]]);
});

test('preset reply deletion waits for confirmation and refreshes the tab active at completion', async () => {
    const confirmation = Promise.withResolvers();
    const deletion = Promise.withResolvers();
    const events = [];
    const {methods} = component('PresetReply', {6336: {
        c: id => { events.push(id); return deletion.promise; },
        d: () => { throw new Error('request failed'); },
    }});
    const page = {
        activeName: 'addType', $lang: {}, $confirm: () => confirmation.promise,
        $message: message => events.push(message.type),
        getData: () => assert.fail('wrong tab'),
        searchHanleClick: () => events.push('search'),
    };
    assert.equal(methods.deleteHandleClick.call(page, 8), undefined);
    assert.deepEqual(events, []);
    confirmation.resolve();
    await flush();
    assert.deepEqual(events, [8]);
    page.activeName = 'search';
    deletion.resolve({data: {status: 200}});
    await flush();
    page.$confirm = () => Promise.reject(new Error('cancelled'));
    methods.deleteHandleClick.call(page, 9);
    page.$confirm = () => Promise.resolve();
    assert.equal(methods.deleteTypeHandleClick.call(page, 10), undefined);
    await flush();
    assert.deepEqual(events, [8, 'success', 'search']);
});

test('special replies retain keyword API receiver and clear only rows on list failure', async () => {
    const rows = [{id: 5}];
    const calls = [];
    const keywordApi = {
        getKeyWordsListReq(info) {
            assert.equal(this, keywordApi);
            calls.push(info);
            return {data: {status: 200, data: {list: rows, total: 12}, per_page_limit: '30'}};
        },
        delKeyWordsReq({id}) {
            assert.equal(this, keywordApi);
            calls.push(id);
            return {data: {status: 500, msg: 'delete failed'}};
        },
    };
    const {methods} = component('SpecialReply', {26476: {c: keywordApi}});
    const page = {pageInfo: {}, $lang: {}, $confirm: () => Promise.resolve(), $message: {error: msg => calls.push(msg)}};
    await methods.getTableData.call(page);
    assert.equal(page.tableData, rows);
    assert.deepEqual(page.pageInfo, {total: 12, limit: 30});
    assert.equal(methods.delBtn.call(page, rows[0]), undefined);
    await flush();
    assert.deepEqual(calls, [page.pageInfo, 5, 'delete failed']);
    keywordApi.getKeyWordsListReq = () => ({data: {status: 500}});
    await methods.getTableData.call(page);
    assert.equal(page.tableData.length, 0);
    assert.deepEqual(page.pageInfo, {total: 12, limit: 30});
});

test('file groups overlap list requests and preserve loading on failure', async () => {
    const first = Promise.withResolvers();
    const second = Promise.withResolvers();
    const calls = [];
    const {created, methods} = component('ServiceSupport', {6671: {
        h: id => { calls.push(id); return id === 4 ? first.promise : second.promise; },
        j: () => assert.fail('first group cannot move up'),
    }});
    const page = {
        ...methods, pageData: {level_data: []},
        $lang: {first_one: 'first group'}, $message: {error: msg => calls.push(msg)},
        $store: {state: {fileGroupId: 4}},
    };
    const startup = created.call(page);
    page.groupID = 9;
    const later = page.getDownloadList(9);
    assert.deepEqual(calls, [4, 9]);
    assert.equal(page.tableLoading, true);
    second.resolve({data: {status: 500, msg: 'list failed'}});
    assert.equal(await later, undefined);
    assert.equal(page.tableLoading, true);
    first.resolve({data: {status: 200, data: {level_data: [{id: 6}]}}});
    assert.equal(await startup, undefined);
    assert.equal(page.groupID, 6);
    assert.equal(page.tableLoading, false);
    assert.equal(await page.moveUp(6, 3), undefined);
    assert.deepEqual(calls, [4, 9, 'list failed', 'first group']);
});

test('support settings preserve false returns and start a detached refresh on success', async () => {
    let status = 500;
    let validate;
    const calls = [];
    const {methods} = component('Support', {a494: {
        n: () => ({data: {status}}),
        z: form => { calls.push(form); return {data: {status}}; },
    }});
    const form = {};
    const page = {
        generalSupportFormData: form, $message: message => calls.push(message.type),
        $refs: {generalSupportForm: {validate(callback) { validate = callback; return true; }}},
        getData() { calls.push('refresh'); return new Promise(() => {}); },
    };
    assert.equal(await methods.getData.call(page), false);
    assert.equal(methods.submitForm.call(page), undefined);
    assert.equal(await validate(false), false);
    assert.equal(await validate(true), false);
    status = 200;
    assert.equal(await validate(true), undefined);
    assert.deepEqual(calls, [form, 'error', form, 'success', 'refresh']);
});

test('support statistics clear loading on HTTP response and preserve rejection state', async () => {
    const failure = new Error('network failed');
    const events = [];
    let send = () => ({data: {status: 500, msg: 'query failed'}});
    const {methods} = component('SupportStatistics', {a27e: {a: request => {
        events.push(request.url, request.params);
        return send();
    }}});
    const page = {
        search: {}, dateSelect: [], $route: {query: {}}, resetLoading: true,
        $urlUpdate: () => events.push('url'), $message: {error: msg => events.push(msg)},
    };
    const request = methods.getTicketStatistics.call(page);
    assert.deepEqual(events, ['url', 'ticket_statistics', page.search]);
    assert.equal(page.tableLoading, true);
    assert.equal(page.searchLoading, true);
    assert.equal(await request, undefined);
    assert.equal(events.at(-1), 'query failed');
    assert.deepEqual([page.tableLoading, page.searchLoading, page.resetLoading], [false, false, false]);
    send = () => Promise.reject(failure);
    page.resetLoading = true;
    await assert.rejects(methods.getTicketStatistics.call(page), error => error === failure);
    assert.deepEqual([page.tableLoading, page.searchLoading, page.resetLoading], [true, true, true]);
});
