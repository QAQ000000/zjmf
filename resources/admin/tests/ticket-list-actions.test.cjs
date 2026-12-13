'use strict';

const assert = require('node:assert/strict');
const {readFileSync} = require('node:fs');
const path = require('node:path');
const {test} = require('node:test');
const vm = require('node:vm');

function load(file, modules) {
    const source = readFileSync(path.join(__dirname, '../src/views', file), 'utf8');
    const script = file.endsWith('.vue') ? source.split('<script>')[1].split('</script>')[0] : source;
    assert.doesNotMatch(script, /regeneratorRuntime|[arn]\("(?:96cf|1da1)"\)/);
    const factory = vm.runInNewContext(`${script.replace('export default function', '(function')})`, {
        __adminRender0: null, __adminStaticRenderFns0: null,
        window: {zjmf_cw_lang: {}}, localStorage: {getItem: () => '25'}, location: {href: '/admin/'},
    });
    const requireModule = id => id === '2877' ? {a: component => ({exports: component})} : modules[id];
    requireModule.r = () => {};
    requireModule.n = () => () => Object.assign;
    const exports = {};
    factory({}, exports, requireModule);
    return exports.default;
}

function deferred() {
    let resolve;
    const promise = new Promise(done => { resolve = done; });
    return {promise, resolve};
}

const nextTurn = () => new Promise(resolve => setImmediate(resolve));

test('ticket list keeps advanced query parameters and normal list status handling', async () => {
    const requests = [];
    const errors = [];
    const rows = [{admin_unread: 1, status: 4}, {admin_unread: 1, status: 2}];
    let normal = {status: 200, data: {sum: 2, list: rows, ticket_status: []}};
    const {methods} = load('SupportTicket/ticket-list.js', {
        dd77: {a: async query => {
            requests.push({...query});
            return {data: {data: rows, sum: 2, ticket_status: []}};
        }},
        a200: {n: async () => ({data: normal})},
    });
    let pushed;
    let music = 0;
    const view = {
        ...methods, search: {}, $route: {query: {type: 'ticket', request_time: 3}},
        $store: {state: {}}, $urlUpdate() {}, $lang: {free_position: 'none'},
        $router: {push(route) { pushed = {...route.query}; }},
        $message: {error: message => errors.push(message)}, playMusic() { music++; },
    };
    assert.equal(await view.getData(), undefined);
    assert.deepEqual(requests[0], {table: 'ticket', limit: 25, request_time: 3});
    assert.equal(view.search.page, 1);
    assert.equal(view.statusOptions[0].id, 0);
    assert.equal(await view.adSearch(2), undefined);
    assert.deepEqual(requests[1], {type: 'ticket', table: 'ticket', page: 2, limit: 25, request_time: 3});
    assert.deepEqual(pushed, {type: 'ticket', page: 2});

    view.OriginalSearch = true;
    assert.equal(await view.getData(), undefined);
    assert.equal(view.tableLoading, false);
    assert.equal(view.haveNew, true);
    assert.equal(music, 1);
    normal = {status: 500, msg: 'failed', data: {sum: 7}};
    assert.equal(await view.getData(), false);
    assert.equal(view.total, 7);
    assert.equal(view.tableLoading, true);
    assert.deepEqual(errors, ['failed']);
});

test('ticket actions preserve detached refreshes and confirmation failure handling', async () => {
    const refresh = deferred();
    const confirmation = deferred();
    const failure = new Error('request failed');
    let refreshes = 0;
    const deleted = [];
    const warnings = [];
    const {methods} = load('SupportTicket/ticket-list.js', {a200: {
        p: async () => ({data: {status: 200}}),
        c: async () => { throw failure; },
        f: async ({id}) => { deleted.push(id); throw failure; },
    }});
    const view = {
        ...methods, search: {page: 3}, selectedTableData: [{}], selectedTableDataIds: [1],
        $lang: {select_operate_data: 'select'}, $confirm: () => confirmation.promise,
        $message: {success() {}, warning: message => warnings.push(message)},
        getData() { refreshes++; return refresh.promise; },
    };
    assert.equal(await view.handleSizeChange(), undefined);
    assert.equal(view.search.page, 1);
    assert.equal(await view.mergeTicketHandleClick(), undefined);
    assert.equal(view.mergeLoading, false);
    assert.equal(refreshes, 2);
    const showAll = view.showAllHandleClick();
    await nextTurn();
    assert.equal(view.btnLoading, true);
    refresh.resolve(false);
    assert.equal(await showAll, undefined);
    assert.equal(view.btnLoading, false);

    await assert.rejects(view.closeTicketHandleClick(), error => error === failure);
    assert.equal(view.closeLoading, true);
    view.selectedTableData = [];
    assert.equal(await view.deleteTicketHandleClick(), undefined);
    assert.deepEqual(warnings, ['select']);
    view.selectedTableData = [{}];
    view.$confirm = () => Promise.reject('cancel');
    await view.deleteTicketHandleClick();
    view.$confirm = () => { throw failure; };
    await assert.rejects(view.deleteTicketHandleClick(), error => error === failure);
    view.$confirm = () => confirmation.promise;
    assert.equal(await view.deleteTicketHandleClick(), undefined);
    assert.deepEqual(deleted, []);
    view.selectedTableDataIds = [2];
    confirmation.resolve();
    await nextTurn();
    assert.deepEqual(deleted, [[2]]);
    assert.equal(view.deleteLoading, true);
});

test('add ticket keeps validation callback results, attachments and navigation timing', async () => {
    let status = 200;
    let callback;
    const calls = [];
    const failure = new Error('submit failed');
    const {methods} = load('AddSupportTicket.vue', {a200: {b: async form => {
        calls.push(Array.from(form.attachment));
        if (status === 0) throw failure;
        return {data: {status, msg: 'result'}};
    }}});
    const view = {
        ...methods, addSupportTicketFormData: {content: 'body'},
        attachmentfileList: [{response: {data: {savename: 'file'}}}],
        $refs: {addSupportTicketForm: {validate(fn) { callback = fn; return true; }}},
        $route: {query: {uid: '8'}},
        $router: {push(route) { calls.push(route.path, route.query.id); }, go: page => calls.push(page)},
        $message: {success: message => calls.push(message), error: message => calls.push(message)},
    };
    assert.equal(view.openTicketSubmit(), undefined);
    assert.equal(await callback(false), false);
    assert.deepEqual(calls, []);
    assert.equal(await callback(true), false);
    assert.deepEqual(calls, [['file'], 'result', '/customer-view/tickets', '8']);
    assert.equal(view.btnLoading, true);
    delete view.$route.query.uid;
    assert.equal(await callback(true), undefined);
    assert.equal(calls.at(-1), -1);
    assert.equal(view.btnLoading, false);
    status = 500;
    assert.equal(await callback(true), undefined);
    assert.equal(view.btnLoading, false);
    status = 0;
    await assert.rejects(callback(true), error => error === failure);
    assert.equal(view.btnLoading, true);
});

test('customer tickets use cached data before clearing the store and preserve API failures', async () => {
    let requests = 0;
    const errors = [];
    let response = {status: 500, msg: 'failed'};
    const {methods, created} = load('Tickets.vue', {f6b0: {g: async () => {
        requests++;
        return {data: response};
    }}});
    const cached = {ticket_data: [{}], meta: {total: 1}, opened_last_year: 2};
    const view = {
        ...methods, $message: {error: message => errors.push(message)},
        $store: {state: {workList: cached}, commit(name, value) {
            assert.equal(name, 'setWorkOrder');
            this.state.workList = value;
        }},
    };
    created.call(view);
    assert.equal(view.tableData, cached.ticket_data);
    assert.equal(view.opened_last_year, 2);
    assert.equal(requests, 0);
    assert.equal(await view.getTableData(), false);
    assert.equal(view.tableLoading, true);
    assert.deepEqual(errors, ['failed']);
    response = {status: 200, data: {ticket_data: [], meta: {total: 0}}};
    assert.equal(await view.getTableData(), undefined);
    assert.equal(view.tableLoading, false);
    assert.equal(view.total, 0);
});
