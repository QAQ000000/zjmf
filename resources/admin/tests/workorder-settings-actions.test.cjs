const assert = require('node:assert/strict');
const {readFileSync} = require('node:fs');
const path = require('node:path');
const {test} = require('node:test');
const vm = require('node:vm');

const response = (status, msg, data = []) => ({data: {status, msg, data}});

function load(name, api) {
    const source = readFileSync(path.join(__dirname, `../src/views/${name}.vue`), 'utf8');
    assert.doesNotMatch(source, /regeneratorRuntime|96cf|1da1/);
    const script = source.split('<script>')[1].split('</script>')[0].replace('export default ', '');
    const ids = [...source.matchAll(/(?:a|n|r)\("([a-z0-9]+)"\)/g)].map(match => match[1]);
    const modules = Object.fromEntries(ids.map(id => [id, api]));
    modules['2877'] = {a: component => ({exports: component})};
    const factory = vm.runInNewContext(`(${script})`, {
        __adminRender0() {}, __adminStaticRenderFns0: [],
        window: {zjmf_cw_lang: {}}, sessionStorage: {getItem: () => null, setItem() {}},
    });
    const exports = {};
    factory({}, exports, Object.assign(id => modules[id], {r() {}}));
    const events = [];
    const page = {
        $lang: {hint: 'hint', confirm: 'confirm', cancel: 'cancel', will_delete_file: 'delete', action_remove_rule: 'remove', field_are_filled: 'invalid'},
        $refs: {elForm: {validate: callback => callback(true), resetFields() {}}},
        $message: Object.assign(msg => events.push(['message', msg]), {success: msg => events.push(['success', msg]), error: msg => events.push(['error', msg])}),
        $confirm: () => Promise.resolve('confirm'), $router: {push: route => events.push(['push', route])},
    };
    Object.assign(page, exports.default.data ? exports.default.data.call(page) : {}, exports.default.methods);
    return {page, events};
}

test('work-order list actions preserve loading, refresh, and error branches', async () => {
    const calls = [];
    const api = {l: async () => { calls.push('list'); return response(200, '', [{id: 1}]); }, d: async payload => { calls.push(['delete', payload]); return response(200, 'deleted'); }, n: async () => response(500, 'failed'), m: async () => response(200, 'moved')};
    const {page, events} = load('WorkOrderDept', api);
    page.getData = page.getData.bind(page);
    await page.getData();
    assert.deepEqual(page.workOrderDeptTableData, [{id: 1}]);
    await page.deleteHandleClick(1);
    await new Promise(resolve => setImmediate(resolve));
    assert.equal(JSON.stringify(calls), JSON.stringify(['list', ['delete', {id: 1}], 'list']));
    await page.moveUpHandleClick(2);
    assert.deepEqual(events.at(-1), ['error', 'failed']);
});

test('work-order status save and delete preserve API branches', async () => {
    const calls = [];
    const api = {c: async payload => { calls.push(['save', payload]); return response(200, 'saved'); }, b: async payload => { calls.push(['delete', payload]); return response(500, 'blocked'); }, e: async () => response(200, '', [{id: 2}]), d: async () => response(200, '', {show_active: 1, show_await: 0, auto_close: 1})};
    const {page, events} = load('WorkOrderStatus', api);
    page.statusId = 4;
    page.formData = {id: 4};
    await new Promise(resolve => { page.$refs.elForm.validate = callback => resolve(callback(true)); page.submitForm(); });
    assert.deepEqual(calls[0], ['save', {id: 4}]);
    assert.equal(JSON.stringify(events[0]), JSON.stringify(['message', {message: 'saved', type: 'success'}]));
    await page.deleteHandleClick(4);
    await new Promise(resolve => setImmediate(resolve));
    assert.deepEqual(events.at(-1), ['error', 'blocked']);
});

test('all work-order settings views use native async methods within file limits', () => {
    for (const name of ['NewWorkOrderDept', 'WorkOrderDept', 'WorkOrderRules', 'WorkOrderStatus']) {
        const source = readFileSync(path.join(__dirname, `../src/views/${name}.vue`), 'utf8');
        assert.ok(source.split(/\r?\n/).length <= 600);
        assert.doesNotMatch(source, /regeneratorRuntime|96cf|1da1/);
    }
});
