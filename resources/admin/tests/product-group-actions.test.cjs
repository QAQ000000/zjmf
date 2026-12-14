const assert = require('node:assert/strict');
const path = require('node:path');
const vm = require('node:vm');
const {test} = require('node:test');
const {parseComponent} = require('vue-template-compiler');
const {readSource} = require('../tools/source-files.cjs');

const response = (status, fields = {}) => ({data: {status, ...fields}});
const tick = () => new Promise(resolve => setImmediate(resolve));

function mount(view, modules, query = {}, globals = {}) {
    const source = readSource(path.join(__dirname, '../src/views', view + '.vue'));
    const script = parseComponent(source).script.content.replace('export default ', '');
    const factory = vm.runInNewContext('(' + script + ')', {
        AbortController, __adminRender0() {}, __adminStaticRenderFns0: [], window: {zjmf_cw_lang: {}},
        localStorage: {getItem: () => null}, sessionStorage: {getItem: () => null},
        location: {href: 'http://fixture.test'}, ...globals,
    });
    const imports = id => ({
        '2877': {a: component => ({exports: component})}, '5530': {a: Object.assign},
        '2118': {a: () => 'guid'}, ...modules,
    }[id] ?? {});
    imports.r = () => {};
    const exports = {};
    factory({}, exports, imports);

    const events = [];
    let validate;
    const form = {validate: callback => { validate = callback; }};
    const page = {
        $route: {query}, $lang: {}, $refs: {addGroupFormRef: form, addProductRef: form},
        $qs: {stringify: value => value},
        $message: {error: msg => events.push(['error', msg]), success: msg => events.push(['success', msg])},
        $router: {push: route => events.push(['route', route])},
    };
    Object.assign(page, exports.default.data.call(page), exports.default.methods);
    return {page, component: exports.default, events, validate: valid => validate(valid)};
}

test('group page validates before saving and preserves routing and request rejection', async () => {
    const saved = [];
    const offline = new Error('offline');
    const {page, events, validate} = mount('AddProductGroup', {f421: {
        w: async id => response(200, {data: {
            productgroup: {id, tpl_type: 'default', order_frm_tpl: '', publication: {publish_mode: 'off'}},
            activeGatewayArr: {bank: 'Bank'}, allgateways: ['bank'], default_page: 'cart', firstGroups: [],
        }}),
        p: form => { saved.push({...form}); return response(200, {msg: 'saved'}); },
        B: () => { throw offline; },
    }}, {prePage: 'dcim', id: 7});
    page.getId();
    assert.equal(await page.getData(), undefined);
    assert.equal(page.addGroupForm.publication.publish_mode, 'off');
    assert.equal(page.addGroupForm.order_frm_tpl, 'cart');
    assert.equal(page.activeGatewayOption[0].key, 'bank');
    assert.equal(page.saveSubmit(), undefined);
    assert.equal(await validate(false), false);
    assert.equal(saved.length, 0);

    const saving = validate(true);
    assert.equal(page.btnLoading, true);
    assert.equal(saved[0].id, 7);
    assert.equal(saved[0].type, 2);
    assert.equal(saved[0].order_frm_tpl, 'default');
    assert.equal(await saving, undefined);
    assert.deepEqual(events, [['success', 'saved'], ['route', '/dcim-product']]);
    assert.equal(page.btnLoading, false);

    page.createType = '2';
    page.saveSubmit();
    await assert.rejects(validate(true), error => error === offline);
    assert.equal(page.btnLoading, true);
});

test('catalog group deletion waits for confirmation and handles cancellation and failures', async () => {
    const requests = [];
    const {page, events} = mount('ProductServer', {f421: {
        i: ({id}) => { requests.push(['first', id]); return response(200, {msg: 'deleted'}); },
        l: id => {
            requests.push(['product', id]);
            if (id === 4) return Promise.reject(new Error('offline'));
            return response(400, {msg: 'blocked'});
        },
    }});
    page.getData = () => { events.push(['refresh']); return new Promise(() => {}); };
    let confirm;
    page.$confirm = () => new Promise(resolve => { confirm = resolve; });
    assert.equal(page.deleteGroup({id: 1, groups: []}), undefined);
    assert.deepEqual(requests, []);
    confirm();
    await tick();
    assert.deepEqual(events, [['success', 'deleted'], ['refresh']]);

    page.$confirm = () => Promise.reject('cancel');
    page.deleteGroup({id: 2});
    await tick();
    page.$confirm = () => Promise.resolve();
    page.deleteGroup({id: 3});
    page.deleteGroup({id: 4});
    await tick();
    assert.deepEqual(requests, [['first', 1], ['product', 3], ['product', 4]]);
    assert.deepEqual(events.slice(2), [['error', 'blocked']]);
});

test('catalog group editor saves the matching payload and leaves the refresh independent', async () => {
    const requests = [];
    const {page, events, validate} = mount('ProductServer', {f421: {
        o: ({id}) => response(200, {data: {productfirstgroup: {name: `group ${id}`, is_upstream: 1}}}),
        p: data => { requests.push(['product', data]); return response(200, {msg: 'saved'}); },
        B: data => { requests.push(['first', data]); return response(400, {msg: 'blocked'}); },
    }});
    page.addGroupForm = {id: 5, tpl_type: 'default'};
    page.createType = '2';
    page.addGroupVis = true;
    assert.equal(await page.getGroupDialogData(), undefined);
    assert.equal(page.addGroupForm.name, 'group 5');
    assert.equal(page.customfields.length, 0);
    assert.equal(page.editGroupSubmit(), undefined);
    assert.equal(await validate(false), false);
    assert.equal(requests.length, 0);
    assert.equal(await validate(true), undefined);
    assert.equal(page.addGroupVis, true);
    assert.equal(page.btnLoading, false);

    page.createType = 1;
    page.customfields = [{id: 9}];
    page.getData = () => { events.push(['refresh']); return new Promise(() => {}); };
    await validate(true);
    assert.equal(requests[0][0], 'first');
    assert.equal(requests[0][1].is_upstream, 1);
    assert.equal(requests[1][0], 'product');
    assert.equal(requests[1][1].order_frm_tpl, 'default');
    assert.equal(requests[1][1].customfields, page.customfields);
    assert.deepEqual(events, [['error', 'blocked'], ['refresh'], ['success', 'saved']]);
    assert.equal(page.addGroupVis, false);
});

for (const [view, addedMessage] of [
    ['ProductServer', 'added'], ['ProductManagement', 'added'], ['ZjmfcloudProduct', 'added!'],
]) {
    test(`${view} resets the correct form and submits only after validation`, async () => {
        const requests = [];
        const {page, events, validate} = mount(view, {f421: {
            c: payload => { requests.push(payload); return response(200, {id: 41}); },
            h: payload => { requests.push(payload); return response(200, {pid: 42, msg: 'copied'}); },
        }});
        page.$lang.successfully_added = 'added';
        page.$router.push = ({path, query: {id}}) => events.push(['route', {path, query: {id}}]);
        page.$message = Object.assign(({type, message}) => events.push([type, message]), page.$message);
        page.$refs.addProductRef.resetFields = () => events.push(['reset add']);
        page.$refs.copyProductFormRef = {
            validate: page.$refs.addProductRef.validate,
            resetFields: () => events.push(['reset copy']),
        };

        page.addProductDialog = true;
        page.copyProductDialog = true;
        page.cancelAdd();
        assert.equal(page.addProductDialog, false);
        assert.equal(page.copyProductDialog, true);
        page.cancelCopy();
        assert.equal(page.copyProductDialog, false);
        assert.deepEqual(events.splice(0), [['reset add'], ['reset copy']]);
        assert.deepEqual(requests, []);

        for (const [action, visibility, payload, reset, id, message] of [
            ['submitForm', 'addProductDialog', page.formData, 'reset add', 41, addedMessage],
            ['copyProduct', 'copyProductDialog', page.copyProductFormData, 'reset copy', 42, 'copied'],
        ]) {
            page[visibility] = true;
            const before = requests.length;
            assert.equal(page[action](), undefined);
            assert.equal(await validate(false), false);
            assert.equal(requests.length, before);
            assert.equal(page.btnLoading, false);
            assert.equal(page[visibility], true);
            assert.deepEqual(events, []);

            await validate(true);
            assert.equal(requests[before], payload);
            assert.equal(page[visibility], false);
            assert.equal(page.btnLoading, false);
            assert.deepEqual(events.splice(0), [['success', message], [reset], ['route', {path: '/edit-product', query: {id}}]]);
        }
    });
}

for (const view of ['ProductServer', 'ProductManagement', 'ZjmfcloudProduct']) {
    test(`${view} ignores obsolete list requests and recovers from failures`, async () => {
        const requests = [];
        const canceledTimers = [];
        const {page, component, events} = mount(view, {f421: {
            x: (query, {signal}) => {
                const pending = Promise.withResolvers();
                requests.push({query, signal, ...pending});
                return pending.promise;
            },
        }}, {}, {clearTimeout: timer => canceledTimers.push(timer)});
        page.$urlUpdate = () => {};
        page.tableData = [{id: 1}];
        const list = id => response(200, {data: [{id, groups: [], products: []}], total: 1});

        const old = page.getData();
        const current = page.getData();
        assert.equal(requests[0].signal.aborted, true);
        requests[1].resolve(list(2));
        await current;
        requests[0].resolve(list(3));
        await old;
        assert.equal(page.tableData[0].id, 2);
        assert.equal(page.tableLoading, false);
        assert.deepEqual(events, []);

        const businessError = page.getData();
        requests[2].resolve(response(409, {msg: 'list unavailable'}));
        await businessError;
        assert.equal(page.tableData[0].id, 2);
        assert.equal(page.tableLoading, false);
        const networkError = page.getData();
        requests[3].reject(new Error('offline'));
        await networkError;
        assert.equal(page.tableData[0].id, 2);
        assert.equal(page.tableLoading, false);
        assert.deepEqual(events.splice(0), [['error', 'list unavailable'], ['error', 'offline']]);

        const retry = page.getData();
        requests[4].resolve(list(4));
        await retry;
        assert.equal(page.tableData[0].id, 4);
        const destroyed = page.getData();
        if (view === 'ProductServer') page.search.timer = 19;
        component.beforeDestroy.call(page);
        if (view === 'ProductServer') assert.deepEqual(canceledTimers, [19]);
        assert.equal(requests[5].signal.aborted, true);
        requests[5].resolve(list(5));
        await destroyed;
        assert.equal(page.tableData[0].id, 4);
        assert.deepEqual(events, []);
    });
}

test('DCIM dragging awaits the sort API and refreshes after reporting success', async () => {
    let onEnd, finishSort;
    const payloads = [];
    const {page, events} = mount('ProductManagement', {
        aa47: {a: {create: (_body, options) => { onEnd = options.onEnd; }}},
        f421: {F: payload => { payloads.push({...payload}); return new Promise(resolve => { finishSort = resolve; }); }},
    }, {}, {document: {querySelector: () => ({})}, setTimeout: callback => callback()});
    page.getData = () => events.push(['refresh']);
    page.tableData = [{id: 10, products: []}, {id: 11, gid: 10}, {id: 20, products: []}];
    page.rowDrag();
    assert.equal(await onEnd({oldIndex: 1, newIndex: 1}), false);
    const sorting = onEnd({oldIndex: 1, newIndex: 2});
    assert.deepEqual(payloads, [{pid: 11, gid: 10, pre_pid: undefined, current_gid: 20}]);
    assert.deepEqual(events, []);
    finishSort(response(200, {msg: 'sorted'}));
    assert.equal(await sorting, undefined);
    assert.deepEqual(events, [['success', 'sorted'], ['refresh']]);
});

test('customer renewal issues payment requests without waiting for refresh or credit', async () => {
    const calls = [];
    const pending = () => new Promise(() => {});
    const {page, events} = mount('ProductList', {f6b0: {
        B: payload => { calls.push(['bill', ...payload.host_ids]); return response(200, {data: {invoice_id: 8}, msg: 'billed'}); },
        e: ({invoiceid}) => { calls.push(['credit', invoiceid]); return pending(); },
        x: ({ids}) => { calls.push(['paid', ids]); return pending(); },
    }}, {id: 6});
    page.getData = () => { calls.push(['refresh']); return pending(); };
    page.renewData = {credit: 1, total: 2, hosts: [{id: 4, billingcycle: 'monthly', amount: 2}]};
    page.renewDialogVis = true;
    assert.equal(await page.createBill(), undefined);
    assert.deepEqual(calls, [['bill', 4], ['refresh'], ['credit', 8], ['paid', 8]]);
    assert.deepEqual(events, [['success', 'billed']]);
    assert.equal(page.renewDialogVis, false);
});
