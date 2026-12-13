'use strict';

const assert = require('node:assert/strict');
const path = require('node:path');
const {test} = require('node:test');
const vm = require('node:vm');
const {parseComponent} = require('vue-template-compiler');
const {readSource} = require('../tools/source-files.cjs');

function mount(name, modules = {}) {
    const source = readSource(path.join(__dirname, '../src/views', name + '.vue'));
    const script = parseComponent(source).script.content.replace('export default ', '');
    const factory = vm.runInNewContext('(' + script + ')', {
        __adminRender0() {}, __adminStaticRenderFns0: [], window: {zjmf_cw_lang: {}, document: {body: {clientWidth: 1024}}},
        document: {querySelector: () => ({})}, setTimeout: callback => callback(),
    });
    const imports = id => {
        assert.ok(!['96cf', '1da1'].includes(id), `unexpected async runtime import ${id}`);
        if (id === '2877') return {a: component => ({exports: component})};
        return modules[id] || {};
    };
    imports.r = () => {};
    const exports = {};
    factory({}, exports, imports);
    const component = exports.default;
    const events = [];
    const page = {
        $lang: new Proxy({}, {get: (_, key) => key}),
        $message: Object.fromEntries(['error', 'success', 'warning'].map(kind => [kind, message => events.push([kind, message])])),
        $confirm: () => Promise.resolve(), $refs: {elForm: {validate: callback => callback(true), resetFields() {}}},
        $qs: {stringify: value => value}, reload() {events.push(['reload']);},
    };
    Object.assign(page, component.data.call(page));
    for (const [key, method] of Object.entries(component.methods)) page[key] = method.bind(page);
    return {page, events};
}

test('currency rate update reports each result then reloads and clears loading', async () => {
    const {page, events} = mount('CurrencySettings', {a27e: {a: request => Promise.resolve({data: {status: 200, data: [{msg: 'one'}, {msg: 'two'}]}})}});
    await page.updateRate();
    assert.equal(page.rateLoading, false);
    assert.deepEqual(events, [['success', 'one'], ['success', 'two'], ['reload']]);
});

test('payment install cancellation is swallowed and confirmed install preserves warning branch', async () => {
    let installs = 0;
    const {page, events} = mount('PaymentInterface', {a27e: {a: request => {
        if (request.url === 'pl_install') {installs++; return Promise.resolve({data: {status: 400, msg: 'rejected'}});}
        return Promise.resolve({data: {status: 200, data: []}});
    }}});
    page.$confirm = () => Promise.reject(new Error('cancel'));
    assert.equal(await page.plInstallHandleClick('driver'), undefined);
    assert.equal(installs, 0);
    page.$confirm = () => Promise.resolve();
    assert.equal(await page.plInstallHandleClick('driver'), undefined);
    assert.equal(installs, 1);
    assert.deepEqual(events, [['warning', 'rejected']]);
});

test('payment uninstall retains payload, response handling, and loading reset', async () => {
    let payload;
    const {page, events} = mount('PaymentInterface', {a27e: {a: value => {
        if (value.url === 'pl_uninstall') payload = value.data;
        return Promise.resolve({data: {status: 200, msg: 'done'}});
    }}});
    page.plid = 12;
    page.plModel.newGatewayId = 15;
    await page.plUnInstallApi();
    assert.deepEqual(JSON.parse(JSON.stringify(payload)), {id: 12, default: 15});
    assert.equal(page.btnLoading, false);
    assert.equal(page.uninstallDialogVisible, false);
    assert.deepEqual(events, [['success', 'done']]);
});
