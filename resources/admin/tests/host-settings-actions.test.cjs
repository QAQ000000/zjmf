'use strict';

const assert = require('node:assert/strict');
const path = require('node:path');
const {test} = require('node:test');
const vm = require('node:vm');
const {readSource} = require('../tools/source-files.cjs');

function loadMethods(file, services) {
    const source = readSource(path.join(__dirname, '../src', file));
    const script = file.endsWith('.vue') ? source.match(/<script>([\s\S]*?)<\/script>/)[1] : source;
    const factory = vm.runInNewContext(`(${script.replace('export default ', '')})`, {
        __adminRender0() {}, __adminStaticRenderFns0: [],
    });
    const exports = {};
    const requireModule = id => {
        assert.ok(!['96cf', '1da1'].includes(id) || !file.endsWith('.vue'), id);
        return services[id] ?? {
            ade3: {a: (object, key, value) => { object[key] = value; return object; }},
            dc57: {b: action => action},
            '2877': {a: component => ({exports: component})},
        }[id] ?? {};
    };
    requireModule.n = () => {};
    factory({}, exports, requireModule);
    return exports.a.methods;
}

const loadHost = services => loadMethods('views/CustomerProductInnerpage.script.js', services);
const reply = (status, fields = {}) => ({data: {status, ...fields}});

test('host data skips inactive and stale requests and preserves error state', async () => {
    const response = Promise.withResolvers();
    const failure = new Error('offline');
    const requests = [];
    let next = response.promise;
    const {getData} = loadHost({'6e81': {e(...args) {
        assert.equal(this, undefined);
        requests.push(args);
        return next;
    }}});
    const host = {
        $route: {query: {id: '12'}}, hid: 3, active: false, hasProduct: true,
        hostTaskActive(id) { return this.active && id === this.hid; },
    };
    assert.equal(await getData.call(host), undefined);
    assert.deepEqual(requests, []);
    host.active = true;
    const pending = getData.call(host);
    assert.deepEqual(requests, [['12', 3]]);
    assert.equal(host.dataLoading, true);
    host.hid = 4;
    response.resolve(reply(404, {msg: 'stale'}));
    assert.equal(await pending, undefined);
    assert.equal(host.hasProduct, true);
    assert.equal(host.dataLoading, true);

    next = reply(404, {msg: 'missing'});
    assert.equal(await getData.call(host), undefined);
    assert.equal(host.hasProduct, false);
    assert.equal(host.noProductMsg, 'missing');
    assert.equal(host.dataLoading, false);
    next = Promise.reject(failure);
    await assert.rejects(getData.call(host), error => error === failure);
    assert.equal(host.dataLoading, true);
});

test('host data applies configuration and starts DCIM follow-up in order', async () => {
    const events = [];
    const data = {
        hostid: 8, module_power_status: true, credit: 0, product: {api_type: 'manual'},
        host_data: {
            product_type: 'dcim', dcimid: 5, upper_reaches_control_mode: 'dcim_client',
            billingcycle: 'free', initiative_renew: true, assignedips: ['ip1', 'ip2'],
            regdate: 4, nextduedate: 7, os_url: 'CentOS',
        },
        host_list: [{id: 8, name: 'host', dedicatedip: 'ip1', domainstatus: {name: 'Active'}}],
        config_array: [
            {id: 1, option_type: 5, sub: {Linux: {child: [{id: 10, show_pricing: 'CentOS'}]}}},
            {id: 2, option_type: 20, son: [{id: 3}]},
        ],
        host_option_config: [{configid: 1, optionid: 10}, {configid: '2', optionid: 20}, {configid: 3, optionid: 30}],
    };
    const methods = loadHost({'6e81': {e: async () => reply(200, {data})}});
    const host = {
        hid: 4, $route: {query: {id: 12}}, search: {}, formData: {}, osReinstallFrom: {},
        hostTaskActive: () => true, getCustomData: methods.getCustomData,
        getStatus() { events.push(['status', this.hid]); },
        getPowerStatus() { events.push(['power', this.hid]); },
        initPageProgress() { events.push(['init', this.hid]); },
        getDcimProgress() { events.push(['progress', this.hid]); assert.equal(this.pageData, data); },
        loopStatus() { events.push(['loop', this.hid]); assert.equal(this.dataLoading, true); },
    };
    assert.equal(await methods.getData.call(host), undefined);
    assert.deepEqual(events, [['status', 4], ['power', 4], ['init', 4], ['progress', 8], ['loop', 8]]);
    assert.deepEqual(Array.from(host.osReinstallFrom.osSelected), ['Linux', 10]);
    assert.deepEqual(Array.from(host.configArray[0].option_value), ['Linux', 10]);
    assert.deepEqual([host.configArray[1].option_value, host.configArray[1].son[0].option_value], [20, 30]);
    assert.deepEqual([host.formData.assignedips, host.formData.regdate, host.formData.nextduedate], ['ip1,ip2', 4000, 7000]);
    assert.deepEqual([host.proColor, host.osSvg, host.renewShow, host.formData.initiative_renew, host.dataLoading],
        ['Active', 2, false, false, false]);
    assert.equal(data.host_list[0].name, 'host(ip1)');
});

test('host save prepares fields before validation and starts reload before success', async () => {
    const events = [];
    const reload = Promise.withResolvers();
    const host = {
        formData: {}, configArray: [{id: 1, option_type: 5, option_value: ['os', 7]}],
        customList: [{id: 2}], customForm: {2: 'value'}, regdateCus: 1000,
        nextduedateCus: 2000, productType: 'dcim', dcimId: 42,
        $refs: {elForm: {validate(callback) {
            assert.equal(host.formData.configoption[1], 7);
            assert.equal(host.formData.custom[2], 'value');
            host.validate = callback;
            return 'ignored';
        }}},
        $qs: {stringify(form) {
            assert.equal(form, host.formData);
            assert.deepEqual([form.regdate, form.nextduedate, form.dcimid], [1000, 2000, 42]);
            return 'serialized';
        }},
        getData() { assert.equal(this, host); events.push('reload'); return reload.promise; },
        $message: {success: message => events.push(message)},
    };
    const {submitForm} = loadHost({'6e81': {async h(payload) {
        assert.equal(this, undefined);
        assert.equal(payload, 'serialized');
        events.push('save');
        return reply(200, {msg: 'saved'});
    }}});
    assert.equal(submitForm.call(host), undefined);
    assert.equal(await host.validate(false), false);
    assert.deepEqual(events, []);
    assert.equal(await host.validate(true), undefined);
    assert.deepEqual(events, ['save', 'reload', 'saved']);
    reload.resolve();
});

test('template requests start together and actions keep their distinct error returns', async () => {
    const events = [];
    const template = Promise.withResolvers();
    const methods = loadHost({
        6770: {
            g({hid}) { events.push(['sms', hid]); return template.promise; },
            e({hid}) { events.push(['email', hid]); return template.promise; },
        },
        '6a8e': {c(type) { events.push([type]); return template.promise; }},
        be12: {i: async () => reply(400, {msg: 'push'})},
        f6b0: {g: async () => reply('200', {msg: 'tickets'})},
        '6e81': {a: async () => reply('200', {data: [{son: [{checkSubId: '8'}]}]})},
    });
    const host = {
        hid: 4, $route: {query: {id: '12'}}, product: {id: 1},
        configArray: [{option_type: '20'}], sendMsgformData: {}, pushMsgDialogVisible: true,
        $message: {error(message) { assert.equal(this, host.$message); return message; }},
    };
    const loading = [];
    for (const name of ['getMessageTemplate', 'getEmailTemplate', 'getEmail']) {
        host[name] = function () { loading.push(methods[name].call(this)); };
    }
    assert.equal(methods.sendDialogOpen.call(host), undefined);
    assert.deepEqual(events, [['sms', 4], ['email', 4], ['product']]);
    template.resolve(reply(200, {default: {id: 9}}));
    await Promise.all(loading);
    assert.deepEqual(host.sendMsgformData, {msgid: 9, emaid: 9});
    assert.equal(await methods.pushMsg.call(host), 'push');
    assert.equal(host.pushMsgDialogVisible, true);
    assert.equal(await methods.getTicketData.call(host), false);
    for (const name of ['getLinkAgeList', 'getLinkAgeListTwo']) {
        host.configArray[0].son = [];
        assert.equal(await methods[name].call(host, {id: 6, option_value: 7}), undefined);
        assert.equal(host.configArray[0].son[0].option_value, 8);
    }
});

const operations = 'components/ConfigureEdit~CustomerProductInnerpage~MunualResource~31ecd969';
for (const [file, ref, api, event] of [
    ['0aab', 'elForm', 'B', 'reinstall-success'],
    ['bd52', 'formData', 'e', 'crackpass-success'],
]) {
    test(`${file} validates before requesting and preserves notification and close order`, async () => {
        const events = [];
        const failure = new Error('offline');
        let response = reply(400, {msg: 'refused'});
        const {handelConfirm} = loadMethods(`${operations}/${file}.vue`, {'4e25': {[api]: async function (form) {
            assert.equal(this, undefined);
            assert.equal(form, dialog.formData);
            events.push(['request', dialog.loading]);
            if (response === failure) throw failure;
            return response;
        }}});
        const dialog = {
            loading: false, formData: {id: 5},
            $refs: {[ref]: {validate(callback) { dialog.validate = callback; }}},
            $message: {
                error: text => events.push([text, dialog.loading]),
                success: text => events.push([text, dialog.loading]),
            },
            onClose() { assert.equal(this, dialog); events.push(['close']); },
            $emit(...args) { events.push(args); },
        };
        assert.equal(handelConfirm.call(dialog), undefined);
        assert.equal(await dialog.validate(false), undefined);
        assert.deepEqual(events, []);
        await dialog.validate(true);
        response = reply(200, {msg: 'done'});
        await dialog.validate(true);
        assert.deepEqual(events, [['request', true], ['refused', true],
            ['request', true], ['done', false], ['close'], [event, true]]);
        response = failure;
        await assert.rejects(dialog.validate(true), error => error === failure);
        assert.equal(dialog.loading, true);
    });
}

test('distribution dialog starts both lookups and preserves table loading on API error', async () => {
    const requests = [];
    const pending = Promise.withResolvers();
    const methods = loadMethods('components/CustomerProductInnerpage~852bc656/1fae.vue', {'8605': {
        c({type}) { requests.push(type); return pending.promise; },
        d(search) { requests.push(search); return pending.promise; },
    }});
    const calls = [];
    const dialog = {search: {pid: 8}, $message: {error: message => calls.push(message)}};
    for (const name of ['getupperList', 'getupperTable']) {
        dialog[name] = function () { calls.push(methods[name].call(this)); };
    }
    assert.equal(methods.onOpen.call(dialog), undefined);
    assert.deepEqual(requests, ['all', dialog.search]);
    assert.equal(dialog.tableLoading, true);
    pending.resolve(reply(400, {msg: 'refused'}));
    assert.deepEqual(await Promise.all(calls.slice()), [undefined, undefined]);
    assert.deepEqual(calls.slice(2), ['refused', 'refused']);
    assert.equal(dialog.tableLoading, true);
});
