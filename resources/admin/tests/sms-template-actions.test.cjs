const assert = require('node:assert/strict');
const path = require('node:path');
const vm = require('node:vm');
const {test} = require('node:test');
const {parseComponent} = require('vue-template-compiler');
const {readSource} = require('../tools/source-files.cjs');

const source = readSource(path.join(__dirname, '../src/views/SmsTemplateIndex.vue'));
const script = parseComponent(source).script.content.replace('export default ', '');
const response = (status, fields = {}) => ({data: {status, ...fields}});
const tick = () => new Promise(resolve => setImmediate(resolve));
const offline = new Error('offline');

function mount(api, href = '/sms-template-index') {
    const events = [];
    const factory = vm.runInNewContext(`(${script})`, {
        __adminRender0() {}, __adminStaticRenderFns0: [], location: {href},
        localStorage: {getItem: () => null},
        window: {zjmf_cw_lang: {}, document: {body: {clientWidth: 1000}}, cancel: () => events.push(['cancel'])},
    });
    const imports = id => {
        assert.ok(!['96cf', '1da1'].includes(id), `obsolete async import ${id}`);
        return {6770: api, 2877: {a: component => ({exports: component})}}[id];
    };
    imports.r = () => {};
    const exports = {};
    factory({}, exports, imports);

    let validate;
    const form = {validate: callback => { validate = callback; }};
    const message = ({type, message}) => events.push([type, message]);
    for (const type of ['success', 'warning', 'error']) {
        message[type] = text => events.push([type, text]);
    }
    const page = {
        $lang: new Proxy({}, {get: (_, name) => name}), $message: message,
        $refs: {elForm: form, phoneForm: form}, $route: {query: {}},
        $urlUpdate: params => events.push(['url', params.page]), $valIsNull: value => value === '',
        $notify: options => events.push(['notify', options.message]),
        $createElement: (tag, attrs, children) => [tag, attrs.style.whiteSpace, children[0]],
        $emit: (...args) => events.push(args),
    };
    Object.assign(page, exports.default.data.call(page), exports.default.methods);
    return {page, events, created: exports.default.created, validate: valid => validate.call({}, valid)};
}

test('created starts the list and default-provider requests concurrently', async () => {
    const requests = [];
    const pending = new Promise(() => {});
    const {page, created} = mount({
        o: params => { requests.push(['list', params.page, params.sms_operator]); return pending; },
        k: () => { requests.push(['default']); return response(200, {msg_config: {sms_operator: 'smsbao'}}); },
    }, '/sms-template-index?searchObj{"page":4}');
    page.$arrangeUrl = decodeURI;
    const creation = created.call(page);
    assert.deepEqual(requests, [['list', 4, undefined], ['default']]);
    await creation;
    assert.deepEqual(requests[2], ['list', 4, 'smsbao']);
    assert.equal(page.typeSelect, 'smsbao');
    page.typeSelect = 'other';
    await page.changeSupplier();
    assert.deepEqual(requests[3], ['list', 4, 'other']);
});

test('list handles provider branches and preserves the two-stage refresh', async () => {
    let finishStatus;
    const requests = [];
    const first = {id: 1};
    const updated = {id: 2};
    const {page, events} = mount({
        o: params => { requests.push(['list', params.sms_operator]); return results.shift(); },
        r: ({sms_operator}) => {
            requests.push(['status', sms_operator]);
            return new Promise(resolve => { finishStatus = resolve; });
        },
    });
    const results = [response(200, {data: [{label: 'other'}], templates: [first], total: 8}),
        response(500, {templates: [updated], total: 99})];
    page.initParams.sms_operator = 'other';
    const loading = page.templateInit();
    assert.equal(page.tableLoading, true);
    await tick();
    assert.equal(page.tableLoading, false);
    assert.equal(first.loading, true);
    assert.equal(page.tableData[0], first);
    assert.deepEqual(requests, [['list', 'other'], ['status', 'other']]);
    page.initParams.sms_operator = 'changed';
    finishStatus(response(500));
    await loading;
    assert.deepEqual(requests[2], ['list', 'changed']);
    assert.deepEqual(updated, {id: 2, loading: false, btnloading: false});
    assert.equal(page.tableData[0], updated);
    assert.equal(page.total, 8);

    for (const [data, skip] of [[null, undefined], [[{label: 'smsbao'}], undefined], [[{label: 'other'}], 'e']]) {
        const row = {loading: true, btnloading: true};
        page.typeSelect = '';
        results.push(response(200, {data, templates: [row]}));
        await page.templateInit(skip);
        assert.deepEqual(row, {loading: false, btnloading: false});
        assert.equal(page.typeSelect, data?.[0].label ?? '');
    }
    results.push(response(500));
    await page.templateInit();
    assert.deepEqual(events.at(-1), ['error', 'there_an_error']);
    assert.equal(page.tableLoading, false);
    results.push(Promise.reject(offline));
    await assert.rejects(page.templateInit(), error => error === offline);
    assert.equal(page.tableLoading, true);
    assert.equal(requests.filter(([action]) => action === 'status').length, 1);
});

test('delete confirmation detaches from the action and swallows cancellation and request errors', async () => {
    const requests = [];
    let confirm, result;
    const {page, events} = mount({n: (ids, operator) => { requests.push([Array.isArray(ids) ? [...ids] : ids, operator]); return result(); }});
    page.radioDefault = () => { events.push(['refresh']); return new Promise(() => {}); };
    assert.equal(await page.delTemp(), false);
    page.handleSelectionChange([{id: 1}]);
    page.$confirm = () => new Promise(resolve => { confirm = resolve; });
    assert.equal(await page.delTemp(), undefined);
    assert.deepEqual(requests, []);
    page.handleSelectionChange([{id: 2}]);
    page.initParams.sms_operator = 'other';
    result = () => response(200);
    confirm();
    await tick();
    assert.deepEqual(requests, [[[2], 'other']]);
    assert.deepEqual(events, [['warning', 'no_choiceoptional_module'], ['success', 'delete_success'], ['refresh']]);
    assert.equal(page.delLoading, false);

    page.$confirm = () => Promise.reject('cancel');
    await page.delRowTemp(3, 'row');
    await tick();
    assert.equal(requests.length, 1);
    page.$confirm = () => Promise.resolve();
    result = () => response(200);
    await page.delRowTemp(4, 'row');
    await tick();
    assert.deepEqual(requests[1], [4, 'row']);
    assert.deepEqual(events.slice(-2), [['success', 'delete_success'], ['refresh']]);
    result = () => Promise.reject(offline);
    await page.delTemp();
    await tick();
    assert.equal(page.delLoading, true);
    assert.equal(events.length, 5);
});

test('bulk audit, row audit and manual status refresh keep distinct error paths', async () => {
    const requests = [];
    const {page, events} = mount({
        b: (ids, operator) => { requests.push([Array.isArray(ids) ? [...ids] : ids, operator]); return response(409, {msg: 'blocked', checkmsg: 'a<br />b'}); },
        r: ({sms_operator}) => { requests.push(['status', sms_operator]); return response(200, {msg: 'updated'}); },
    });
    page.templateInit = (...args) => { events.push(['refresh', ...args]); return new Promise(() => {}); };
    page.initParams.sms_operator = 'bulk';
    assert.equal(await page.shTemp(), false);
    page.multipleSelection = [{id: 1, status: 1}, {id: 2, status: 2}];
    assert.equal(await page.shTemp(), false);
    assert.deepEqual(events.splice(0), [['warning', 'no_choiceoptional_module'], ['warning', 'no_submit_hint'], ['refresh']]);
    const row = {id: 3, status: 0, sms_operator: 'row'};
    page.multipleSelection.push(row);
    await page.shTemp();
    await page.shRowTemp(row);
    assert.deepEqual(events.splice(0), [['error', 'blocked'], ['notify', ['span', 'pre-line', 'a\nb']], ['refresh'], ['error', 'blocked']]);
    assert.equal(page.shLoading, false);
    assert.equal(row.btnloading, false);
    page.tableData = [row];
    await page.updateCheckStatus();
    assert.deepEqual(requests, [[[3], 'bulk'], [3, 'row'], ['status', 'bulk']]);
    assert.deepEqual(events, [['success', 'updated'], ['refresh', 'e']]);
    assert.equal(page.updateLoading, false);
    assert.equal(row.loading, true);
});

test('form validation keeps request payloads, dialog behavior and rejected-request loading', async () => {
    const requests = [];
    const row = {id: 7, sms_operator: 'other'};
    let areaResult = response(400, {msg: 'area error'});
    const {page, events, validate} = mount({
        a: ({sms_operator}) => { requests.push(sms_operator); return areaResult; },
        q: payload => { requests.push({...payload}); return response(200, {msg: 'sent'}); },
        s: payload => { requests.push(payload); return Promise.reject(offline); },
    });
    await page.testTemplate(null, row);
    assert.equal(page.phoneVis, false);
    areaResult = response(200, {sms: ['+86']});
    await page.testTemplate(null, row);
    assert.equal(page.phoneVis, true);
    assert.equal(page.tempRow, row);
    page.dialogVisible = true;
    page.phoneFormData.phoneVal = '12345';
    assert.equal(page.phoneHandelConfirm(), undefined);
    await validate(false);
    assert.deepEqual(requests, ['other', 'other']);
    const sending = validate(true);
    assert.equal(page.btnLoading, true);
    await sending;
    assert.equal(page.btnLoading, false);
    assert.equal(page.dialogVisible, false);
    assert.equal(page.phoneVis, true);
    assert.equal(page.handelConfirm(), undefined);
    await validate(false);
    await assert.rejects(validate(true), error => error === offline);
    assert.equal(page.btnLoading, true);
    assert.deepEqual(requests[2], {phone: '+8612345', id: 7});
    assert.equal(requests[3], page.formData);
    assert.deepEqual(events, [['error', 'area error'], ['warning', 'enter_correct_phone'], ['success', 'sent'],
        ['update:visible', false], ['error', 'please_complete_relevant_information']]);
});
