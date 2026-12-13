const assert = require('node:assert/strict');
const {readFileSync} = require('node:fs');
const path = require('node:path');
const {test} = require('node:test');
const vm = require('node:vm');

const response = (status, msg = '', data = {}) => ({data: {status, msg, data}});

function load(api) {
    const source = readFileSync(path.join(__dirname, '../src/views/ContractsSetting.vue'), 'utf8');
    assert.doesNotMatch(source, /regeneratorRuntime|\("(?:96cf|1da1)"\)/);
    const script = source.split('<script>')[1].split('</script>')[0].replace('export default ', '');
    const factory = vm.runInNewContext(`(${script})`, {
        __adminRender0() {}, __adminStaticRenderFns0: [], __adminRender1() {}, __adminStaticRenderFns1: [], __adminRender2() {}, __adminStaticRenderFns2: [],
        window: {zjmf_cw_lang: {}, document: {body: {clientWidth: 1024}}},
        location: {href: 'https://example.test/admin'}, localStorage: {getItem: () => '25'},
        sessionStorage: {getItem: () => '1'},
    });
    const modules = {
        '2877': {a: component => ({exports: component})},
        ce3c: api.system, f32a: api.templates, '5530': {a: Object.assign},
        '4a45': {}, fb46: {}, b0c0: {}, ac1f: {}, '1276': {}, a9e3: {},
    };
    const imports = id => {
        assert.ok(Object.hasOwn(modules, id), `unexpected module ${id}`);
        return modules[id];
    };
    imports.r = () => {};
    const exports = {};
    factory({}, exports, imports);
    return exports.default;
}

function page(component, overrides = {}) {
    const events = [];
    const context = {
        $lang: {save_successfully: 'saved', successfully_delete: 'deleted', operation_cancelled: 'cancelled', hint: 'hint', confirm: 'confirm', cancel: 'cancel'},
        $refs: {elFormEdit: {validate: callback => callback(true)}},
        $message: Object.assign((message) => events.push(['message', message]), {success: message => events.push(['success', message]), error: message => events.push(['error', message])}),
        $confirm: () => Promise.resolve('confirm'), $urlUpdate() {}, $route: {query: {}},
        ...overrides,
    };
    Object.assign(context, component.data.call(context), component.methods);
    return {context, events};
}

test('system settings save preserves loading, unchanged logo omission, and errors', async () => {
    const calls = [];
    const component = load({
        system: {e: async () => response(200, '', {currency: {suffix: '元'}, contract_pdf_logo: '', contract_company_logo: ''}), i: async form => { calls.push(form); return response(200); }},
        templates: {d: async () => response(200), b: async () => response(200)},
    }).components.SystemSet;
    const {context, events} = page(component);
    context.formData.contract_pdf_logo = 'same';
    context.contract_pdf_logo = 'same';
    context.formData.contract_company_logo = 'new';
    context.$refs.elFormEdit.validate = callback => callback(true);
    await context.submit();
    assert.equal(context.btnLoading, false);
    assert.equal(calls.length, 1);
    assert.equal(calls[0].contract_pdf_logo, undefined);
    assert.equal(calls[0].contract_company_logo, 'new');
    assert.equal(events.length, 1);
    assert.equal(events[0][0], 'message');
    assert.equal(events[0][1].message, 'saved');
    assert.equal(events[0][1].type, 'success');
    context.$refs.elFormEdit.validate = callback => callback(false);
    await context.submit();
    assert.equal(calls.length, 1);
});

test('template actions await delete confirmation and refresh after success', async () => {
    const calls = [];
    const component = load({
        system: {e: async () => response(200), i: async () => response(200)},
        templates: {d: async form => { calls.push(['list', form]); return response(200, '', {contracts: [{id: 1}], total: 1}); }, b: async id => { calls.push(['delete', id]); return response(200); }},
    }).components.TemplateManage;
    const {context, events} = page(component);
    context.getData = async () => { calls.push(['refresh']); };
    await context.handleDeleteContract(7);
    assert.deepEqual(calls, [['delete', 7], ['refresh']]);
    assert.equal(events.length, 1);
    assert.equal(events[0][0], 'message');
    assert.equal(events[0][1].message, 'deleted');
    assert.equal(events[0][1].type, 'success');
    context.$confirm = () => Promise.resolve('cancel');
    await context.handleDeleteContract(8);
    assert.deepEqual(calls, [['delete', 7], ['refresh']]);
    assert.deepEqual(events.at(-1), ['message', 'cancelled']);
});
