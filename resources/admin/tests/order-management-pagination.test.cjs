const assert = require('node:assert/strict');
const { test } = require('node:test');
const vm = require('node:vm');
const path = require('node:path');
const compiler = require('vue-template-compiler');
const { readSource } = require('../tools/source-files.cjs');

const filename = path.join(__dirname, '../src/views/OrderManagementList.vue');
const source = compiler.parseComponent(readSource(filename));

function loadOrderTabs(requests) {
    const context = {AbortController};
    for (const index of [0, 1, 2]) {
        context[`__adminRender${index}`] = () => {};
        context[`__adminStaticRenderFns${index}`] = [];
    }
    const factory = vm.runInNewContext(`(${source.script.content.replace('export default ', '')})`, context);
    const exports = {};
    const emptyList = () => ({ data: { status: 200, data: { rows: [], count: 300 } } });
    const stub = id => id === '2877' ? { a: component => ({ exports: component }) } : id === 'db75' ? {
        e(query) { requests.push({ route: 'orders', ...query }); return emptyList(); },
        q(query) { requests.push({ route: 'renewals', ...query }); return emptyList(); },
    } : {};
    stub.r = () => {};
    factory({}, exports, stub);
    return exports.default.components;
}

for (const [name, route, queryKey, resetPage, disabled, index] of [
    ['OrderDetail', 'orders', 'search', 1, false, 1],
    ['RenewOrder', 'renewals', 'formData', 4, true, 2],
]) {
    test(`${route} share pagination markup and keep their page-size behavior`, async () => {
        const requests = [];
        const component = loadOrderTabs(requests)[name];
        const [pagination] = component.mixins;
        const pending = [];
        const list = {
            [queryKey]: { page: 3, limit: 50, supplier: 12 },
            tableLoading: true,
            searchOptions: [],
            getData(...args) { pending.push(component.methods.getData.apply(this, args)); },
        };
        assert.equal(pagination.computed.paginationQuery.call(list), list[queryKey]);
        assert.equal(pagination.computed.paginationDisabled.call(list), disabled);

        pagination.methods.syncPaginationPage.call(list, 4);
        assert.equal(list[queryKey].page, disabled ? 3 : 4);
        pagination.methods.syncPaginationSize.call(list, 100);
        assert.equal(list[queryKey].limit, disabled ? 50 : 100);
        pagination.methods.syncPaginationSize.call(list, 50);
        assert.deepEqual(requests, []);
        pagination.methods.changePaginationPage.call(list, 4);
        await pending.shift();
        pagination.methods.changePaginationSize.call(list, 25);
        await pending.shift();
        assert.deepEqual(requests, [
            { route, page: 4, limit: 50, supplier: 12 },
            { route, page: resetPage, limit: 25, supplier: 12 },
        ]);
        assert.deepEqual(list.searchOptions, []);

        const template = source.customBlocks.find(block => Number(block.attrs.index) === index).content;
        const output = compiler.compile(template);
        assert.deepEqual(output.errors, []);
        assert.match(output.render, /"size-change":changePaginationSize/);
        assert.match(output.render, /"current-change":changePaginationPage/);
    });
}
