const assert = require('node:assert/strict');
const path = require('node:path');
const {readSource} = require('../tools/source-files.cjs');
const {test} = require('node:test');
const vm = require('node:vm');
const asyncToGenerator = require('@babel/runtime/helpers/asyncToGenerator');
const regeneratorRuntime = require('regenerator-runtime');
const {compile, parseComponent} = require('vue-template-compiler');
const ElementForm = require('element-ui/lib/form').default;
const LabelWrap = require('element-ui/lib/form-item').default.components.LabelWrap;

function fixture(name, services = {}, width = 1440) {
    const source = readSource(path.join(__dirname, '../src/views', name + '.vue'));
    const component = parseComponent(source);
    const factory = vm.runInNewContext('(' + component.script.content.replace('export default ', '') + ')', {
        __adminRender0() {}, __adminStaticRenderFns0: [], regeneratorRuntime,
        window: {zjmf_cw_lang: {}, document: {body: {clientWidth: width}}},
        localStorage: {getItem: () => '50'},
    });
    const requireModule = id => services[id] ?? {
        '1da1': {a: asyncToGenerator}, '2877': {a: options => ({exports: options})},
    }[id] ?? {};
    requireModule.r = () => {};
    const module = {exports: {}};
    factory(module, module.exports, requireModule);
    const options = module.exports.default;
    const messages = [];
    const page = {$lang: {request_failed: 'Request failed'}, $message: {error: message => messages.push(message)}};
    Object.assign(page, options.data.call(page));
    for (const [name, method] of Object.entries(options.methods)) page[name] = method.bind(page);
    return {page, messages, options, template: component.template.content};
}

const plain = value => JSON.parse(JSON.stringify(value));
const settled = () => new Promise(resolve => setImmediate(resolve));

test('the cancellation page initializes its list and reasons through the existing APIs', async () => {
    const calls = [];
    const {page, options, messages} = fixture('CancelRequest', {c2b8: {
        async e() { calls.push('list'); return {data: {status: 200, data: [{id: 12, reason: 'Too expensive'}]}}; },
        async a() { calls.push('reasons'); return {data: {status: 200, data: [{id: 1, reason: 'Too expensive'}]}}; },
    }});
    options.created.call(page);
    await settled();
    assert.deepEqual(calls, ['list', 'reasons']);
    assert.equal(page.tableData[0].id, 12);
    assert.deepEqual(plain(page.cancelReasonOptions), [{id: 1, reason: 'Too expensive'}]);
    assert.deepEqual(messages, []);
});

test('cancellation reason business failures remain visible without an uncaught initialization error', async () => {
    const {page, messages} = fixture('CancelRequest', {c2b8: {
        async a() { return {data: {status: 403, msg: 'Not permitted'}}; },
    }});
    await page.cancelReason();
    assert.deepEqual(plain(page.cancelReasonOptions), []);
    assert.deepEqual(messages, ['Not permitted']);
});

test('cancellation reason request failures are handled', async () => {
    const {page, messages} = fixture('CancelRequest', {c2b8: {
        async a() { throw new Error('Synthetic unavailable service'); },
    }});
    await page.cancelReason();
    assert.deepEqual(messages, ['Request failed']);
});

test('resource-pool logs keep the mask only while a successful request is pending', async () => {
    let resolve;
    let received;
    const {page, messages} = fixture('JournalManagement', {db75: {
        m(params) { received = plain(params); return new Promise(done => { resolve = done; }); },
    }});
    page.formData.desc = 'Fixture description';
    const request = page.getData();
    assert.equal(page.tableLoading, true);
    assert.equal(received.desc, 'Fixture description');
    resolve({data: {status: 200, data: {logs: [{id: 37, desc: 'Fixture log'}], count: 51}}});
    await request;
    assert.equal(page.tableLoading, false);
    assert.equal(page.tableData[0].id, 37);
    assert.equal(page.total, 51);
    assert.deepEqual(messages, []);
});

test('resource-pool configuration errors end loading and clear stale log results', async () => {
    const {page, messages} = fixture('JournalManagement', {db75: {
        async m() { return {data: {status: 400, msg: 'Configure a resource-pool account first'}}; },
    }});
    page.tableData = [{id: 3}];
    page.total = 23;
    await page.getData();
    assert.equal(page.tableLoading, false);
    assert.equal(page.total, 0);
    assert.deepEqual(plain(page.tableData), []);
    assert.deepEqual(messages, ['Configure a resource-pool account first']);
});

test('resource-pool transport failures end loading without an unhandled rejection', async () => {
    const {page, messages} = fixture('JournalManagement', {db75: {
        async m() { throw new Error('Synthetic network failure'); },
    }});
    page.tableData = [{id: 3}];
    page.total = 23;
    await page.getData();
    assert.equal(page.tableLoading, false);
    assert.equal(page.total, 0);
    assert.deepEqual(plain(page.tableData), []);
    assert.deepEqual(messages, ['Request failed']);
});

test('the hidden sales settings form uses its responsive width instead of Element auto-label registration', () => {
    const unmountHiddenLabel = width => {
        const form = {potentialLabelWidthArr: []};
        for (const [name, method] of Object.entries(ElementForm.methods)) form[name] = method.bind(form);
        const label = {
            isAutoWidth: width === 'auto', computedWidth: 0,
            $slots: {default: [{}]}, $el: {firstElementChild: {}}, elForm: form,
        };
        for (const [name, method] of Object.entries(LabelWrap.methods)) label[name] = method.bind(label);
        LabelWrap.beforeDestroy.call(label);
    };
    // Element 2.13 never registers the zero width of a hidden settings tab.
    assert.throws(() => unmountHiddenLabel('auto'), /\[ElementForm\]unpected width/);
    for (const [width, expected] of [[1440, '130px'], [390, null]]) {
        const {page, template} = fixture('SalesManagement', {}, width);
        const result = compile(template);
        assert.deepEqual(result.errors, []);
        assert.equal(page.labelWidth, expected);
        assert.match(result.render, /ref:"settingsForm"[\s\S]*?"label-width":labelWidth/);
        assert.doesNotMatch(template, /label-width="auto"/);
        assert.doesNotThrow(() => unmountHiddenLabel(page.labelWidth));
    }
});
