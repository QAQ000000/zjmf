const assert = require('node:assert/strict');
const {readFileSync} = require('node:fs');
const path = require('node:path');
const {test} = require('node:test');
const vm = require('node:vm');
const asyncToGenerator = require('@babel/runtime/helpers/asyncToGenerator');
const regeneratorRuntime = require('regenerator-runtime');
const {parseComponent} = require('vue-template-compiler');

const dates = [1764547200000, 1764633600000];

for (const [name, restoredDates] of [['default dates', []], ['saved dates', dates]]) {
    test(`support statistics loads once on creation with ${name}`, async () => {
        const source = readFileSync(path.join(__dirname, '../src/views/SupportStatistics.vue'), 'utf8');
        const {script} = parseComponent(source);
        const query = restoredDates.length ? `?searchObj=${JSON.stringify({dateSelect: restoredDates})}` : '';
        const factory = vm.runInNewContext('(' + script.content.replace('export default ', '') + ')', {
            __adminRender0() {}, __adminStaticRenderFns0: [], regeneratorRuntime,
            window: {zjmf_cw_lang: {}},
            location: {href: '/admin/#/support-statistics' + query},
            localStorage: {getItem() { return null; }},
        });
        const calls = [];
        const list = [{user_login: 'Fixture agent'}];
        const modules = {
            '1da1': {a: asyncToGenerator},
            '2877': {a: options => ({exports: options})},
            '2909': {a: values => [...values]},
            a27e: {a: ({url, params}) => {
                calls.push({url, params: {...params}});
                return Promise.resolve({data: {status: 200, data: {list}}});
            }},
        };
        const requireModule = id => modules[id] ?? {};
        requireModule.r = () => {};
        const exports = {};
        factory({exports}, exports, requireModule);
        const {created, data, methods} = exports.default;
        const requests = [];
        const page = {
            ...data(), ...methods,
            $arrangeUrl: value => decodeURI(value).slice(1),
            $urlUpdate() {},
            $route: {query: {}},
            getTicketStatistics() { requests.push(methods.getTicketStatistics.call(this)); },
        };

        created.call(page);
        assert.deepEqual(calls, [{url: 'ticket_statistics', params: {
            page: 1, limit: 50, order: 'id', sort: 'desc',
            start: (restoredDates[0] ?? 0) / 1000, end: (restoredDates[1] ?? 0) / 1000,
        }}]);
        await Promise.all(requests);
        assert.equal(page.tableData, list);
        assert.equal(page.tableLoading, false);
    });
}
