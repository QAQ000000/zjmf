const assert = require('node:assert/strict');
const {readSource} = require('../tools/source-files.cjs');
const path = require('node:path');
const {test} = require('node:test');
const vm = require('node:vm');
const asyncToGenerator = require('@babel/runtime/helpers/asyncToGenerator');
const regeneratorRuntime = require('regenerator-runtime');
const {parseComponent} = require('vue-template-compiler');

test('each linkage level registers and submits only its current ordered IDs', async () => {
    const selectors = [0, 1, 2, 3, 4].map(index => '#group_center' + index);
    const targets = new Map(selectors.map(selector => [selector, {selector}]));
    const queries = [];
    const timers = [];
    const handlers = new Map();
    const requests = [];
    let completeSave;
    const pendingSave = new Promise(resolve => { completeSave = resolve; });
    const services = {
        '1da1': {a: asyncToGenerator},
        '2877': {a: options => ({exports: options})},
        aa47: {a: {create(target, options) {
            assert.equal(options.handle, '.el-icon-sort');
            assert.equal(options.animation, 500);
            handlers.set(target.selector, options.onEnd);
        }}},
        '33e2': {r(payload) {
            requests.push(JSON.parse(JSON.stringify(payload)));
            return pendingSave;
        }},
    };
    const readModule = id => services[id] ?? {};
    readModule.r = () => {};
    const component = readSource(path.join(__dirname, '../src/views/EditConfigurableOption1.vue'));
    const {script} = parseComponent(component);
    const module = {exports: {}};
    const factory = vm.runInNewContext('(' + script.content.replace('export default ', '') + ')', {
        document: {querySelector(selector) {
            queries.push(selector);
            return targets.get(selector) ?? null;
        }},
        setTimeout(callback, delay) {
            assert.equal(delay, 500);
            timers.push(callback);
        },
        regeneratorRuntime,
        window: {zjmf_cw_lang: {}},
    });
    factory(module, module.exports, readModule);

    const page = {group_list: []};
    const moduleDrag = module.exports.default.methods.moduleDrag.bind(page);
    assert.equal(moduleDrag(), undefined);
    assert.deepEqual(queries, selectors);
    assert.equal(handlers.size, 0);
    assert.equal(timers.length, 5);
    timers.splice(0).forEach(callback => callback());
    assert.deepEqual([...handlers.keys()], selectors);

    // Registration precedes the replacement of the linkage data.
    const expected = selectors.map((_, index) => [index, index + 'addNull', index + 10]);
    const arrays = expected.map(ids => ids.map(id => ({id})));
    page.group_list = arrays.map(sub_son => ({sub_son}));
    for (const [index, selector] of selectors.entries()) {
        const newIndex = index === 4 ? 0 : 2;
        assert.equal(await handlers.get(selector)({oldIndex: 0, newIndex}), undefined);
        if (newIndex === 2) expected[index].push(expected[index].shift());
        assert.equal(page.group_list[index].sub_son, arrays[index]);
        assert.deepEqual(page.group_list.map(group => group.sub_son.map(item => item.id)), expected);
        assert.equal(requests.length, index + 1);
        assert.deepEqual(requests[index], {sub_ids: expected[index]});
    }
    completeSave();

    targets.delete(selectors[1]);
    handlers.clear();
    moduleDrag();
    assert.equal(timers.length, 4);
    timers.splice(0).forEach(callback => callback());
    assert.deepEqual([...handlers.keys()], selectors.filter(selector => targets.has(selector)));
});
