'use strict';

const assert = require('node:assert/strict');
const path = require('node:path');
const {test} = require('node:test');
const vm = require('node:vm');
const {parseComponent} = require('vue-template-compiler');
const {readSource} = require('../tools/source-files.cjs');

const response = (status, fields = {}) => ({data: {status, ...fields}});
const pending = () => new Promise(() => {});

function mount(view, modules, query = {}, globals = {}) {
    const source = readSource(path.join(__dirname, '../src/views', view + '.vue'));
    const script = parseComponent(source).script.content.replace('export default ', '');
    const factory = vm.runInNewContext('(' + script + ')', {
        __adminRender0() {}, __adminStaticRenderFns0: [],
        __adminRender1() {}, __adminStaticRenderFns1: [],
        __adminRender2() {}, __adminStaticRenderFns2: [],
        window: {zjmf_cw_lang: {}}, location: {href: 'http://fixture.test'}, ...globals,
    });
    const imports = id => {
        assert.ok(!['96cf', '1da1'].includes(id), `unexpected async runtime import ${id}`);
        return id === '2877' ? {a: component => ({exports: component})} : modules[id] ?? {};
    };
    imports.r = () => {};
    const exports = {};
    factory({}, exports, imports);
    const component = exports.default.components?.overview ?? exports.default;
    const events = [];
    let validate;
    const page = {
        $lang: {}, $route: {query}, $refs: {elForm: {validate: callback => { validate = callback; }}},
        $message: {
            error: msg => { events.push(['error', msg]); return 'error notification'; },
            success: msg => events.push(['success', msg]),
        },
        $router: {
            push: route => { events.push(['push', structuredClone(route)]); return Promise.resolve(); },
            replace: route => { events.push(['replace', structuredClone(route)]); return pending(); },
        },
        $qs: {stringify: structuredClone},
        $valIsNull: value => value == null,
        $set: (object, key, value) => { object[key] = value; },
    };
    Object.assign(page, component.data.call(page), component.methods);
    return {page, events, validate: valid => validate.call({}, valid)};
}

test('option list updates the URL before loading and preserves copy validation and dialog behavior', async () => {
    const offline = new Error('offline');
    const list = [{id: 1}];
    const {page, events, validate} = mount('ConfigurableOption', {'33e2': {
        s: () => response(200, {type: {normal: 1, dcim: 2, dcimcloud: 3}}),
        m(search) {
            assert.equal(this, undefined);
            assert.equal(search, page.search);
            assert.equal(page.tableLoading, true);
            events.push(['list', ...search.type]);
            return response(200, {list, total: 1});
        },
        g: () => response(400, {msg: 'unavailable'}),
        h: form => { assert.equal(form, page.formData); return response(200, {msg: 'copied'}); },
    }}, {type: 'normal'});
    page.$urlUpdate = (search, url, query) => {
        assert.equal(search, page.search);
        assert.equal(query, page.$route.query);
        assert.equal(page.tableLoading, false);
        events.push(['url', url]);
    };
    assert.equal(await page.getSearchDate(), undefined);
    assert.equal(page.groupTableData, list);
    assert.equal(page.total, 1);
    assert.deepEqual(events.splice(0), [['url', 'http://fixture.test'], ['list', 'normal']]);
    assert.equal(await page.duplicateGroupHandleClick(), undefined);
    assert.equal(page.dialogFormVisible, true);
    assert.equal(page.submitForm(), undefined);
    assert.equal(await validate(false), false);
    page.getData = () => { events.push(['refresh', page.dialogFormVisible]); return pending(); };
    assert.equal(await validate(true), undefined);
    assert.equal(page.dialogFormVisible, false);
    assert.deepEqual(events, [['error', 'unavailable'], ['success', 'copied'], ['refresh', true]]);

    const failed = mount('ConfigurableOption', {'33e2': {m: () => Promise.reject(offline)}}).page;
    failed.$urlUpdate = () => {};
    await assert.rejects(failed.getData(), error => error === offline);
    assert.equal(failed.tableLoading, true);
});

test('overview keeps the error return, loose status comparison and chart order', async () => {
    let result = response(403, {msg: 'blocked'});
    const {page, events} = mount('ConfigureEdit', {'0085': {a: payload => {
        assert.deepEqual({...payload}, {id: 9});
        assert.equal(page.tableLoading, true);
        return result;
    }}});
    page.overview_query = {id: 9, type: 'zjmf_api'};
    assert.equal(await page.getList(), 'error notification');
    assert.equal(page.tableLoading, false);
    const data = {client: {id: 9}, free_products: [], form_api: [5]};
    result = response('200', {data});
    page.chartFunc = series => {
        assert.equal(series, data.form_api);
        assert.equal(page.client, data.client);
        assert.equal(page.tableData, data.free_products);
        assert.equal(page.tableLoading, false);
        events.push(['chart']);
    };
    assert.equal(await page.getList(), undefined);
    assert.deepEqual(events, [['error', 'blocked'], ['chart']]);
});

test('group editing filters product links and saves sparse option fields before refreshing', async () => {
    const offline = new Error('offline');
    const group = {id: 7, name: 'Group', description: 'Description', global: 1, upstream_id: 10};
    const options = [{id: 3, order: 8, hidden: 0, upgrade: 1, is_discount: 0}];
    let updateError;
    const {page, events, validate} = mount('EditConfigurableOptionGroup', {
        '6a8e': {f: () => response(200, {client_groups: [{product: [{id: 2}]}]})},
        '33e2': {
            l(id, global) {
                assert.deepEqual([id, global], [7, 1]);
                assert.equal(page.groupList[0].product[0].id, 2);
                return response(200, {group, options, pid: [{pid: 2}, {pid: '2'}, {pid: 3}]});
            },
            c: form => { assert.equal(form, group); return response(200, {groupid: 7, msg: 'created'}); },
            k(payload) {
                assert.equal(page.btnLoading, true);
                events.push(['update', payload]);
                if (updateError) throw updateError;
                return response(200, {msg: 'updated'});
            },
        },
    }, {groupId: 7, prePage: 'normal'});
    assert.equal(await page.getProductList(), undefined);
    assert.equal(page.groupFormData, group);
    assert.deepEqual([...group.p_id], [2]);
    assert.equal(page.optionTableData, options);
    page.getEditGroupsPage = () => { events.push(['refresh', page.btnLoading]); return pending(); };
    assert.equal(page.saveChangesSubmitForm(), undefined);
    assert.equal(await validate(false), undefined);
    assert.equal(await validate(true), undefined);
    const [, payload] = events.shift();
    assert.deepEqual(payload, {
        gid: 7, name: 'Group', description: 'Description', productlinks: [2], global: 1, upstream_id: 10,
        order: [,,,8], hidden: [,,,0], upgrade: [,,,1], is_discount: [,,,0],
    });
    assert.deepEqual(events.splice(0), [['success', 'updated'], ['refresh', true]]);
    assert.equal(page.btnLoading, false);

    page.groupId = undefined;
    assert.equal(await validate(true), undefined);
    assert.equal(page.groupId, 7);
    assert.deepEqual(events.splice(0), [
        ['success', 'created'], ['replace', {path: '/edit-configurable-option-group', query: {groupId: 7, prePage: 'normal'}}],
        ['refresh', true],
    ]);
    updateError = offline;
    await assert.rejects(validate(true), error => error === offline);
    assert.equal(page.btnLoading, true);
});

test('option editor preserves the load query, payload and detached refresh on save and sync', async () => {
    let saved;
    const storage = {removeItem: key => events.push(['remove', key])};
    const {page, events, validate} = mount('EditConfigurableOption1', {
        '33e2': {
            a: async payload => {
                assert.deepEqual({...payload}, {gid: '4', pid: 0});
                return response(200, {data: {type: [4]}});
            },
            i: async (id, query) => {
                assert.equal(id, '8');
                assert.deepEqual({...query}, {pid: 0, option_type: undefined, sub_id: 3, get_focus: true});
                return response(200, {option: {option_type: 1}, currencies: [], suboptions: [], link_age_list: []});
            },
            j: payload => { saved = payload; return response(200, {msg: 'updated'}); },
            p: payload => {
                assert.equal(page.btnLoading, true);
                assert.deepEqual({...payload}, {
                    gid: 4, option_name: 'Size', option_type: 4, linkage_pid: 0, is_discount: 0,
                    unit: 'GB', option_id: '8', notes: 'Notes', senior: 1,
                });
                return response('200');
            },
        },
        f421: {g: pid => { assert.equal(pid, 0); return response(200, {msg: 'synced'}); }},
    }, {groupId: '4', optionId: '8'}, {
        localStorage: storage, setTimeout: (callback, delay) => events.push(['timer', delay]),
    });
    Object.assign(page, {
        pid: 0, updateSubId: 3, getFocus: true, pricePlan: 'nopromo', group_list: [],
        optionFormData: {option_name: 'Size', option_type: 4, addoptionname: 'New', qty_maximum: 10, qty_minimum: 1,
            unit: 'GB', notes: 'Notes', senior: 1},
    });
    assert.equal(await page.addConfigPage(), undefined);
    assert.match(page.group_list[0].id, /^\d+addNull$/);
    assert.deepEqual(page.option_typeOptions, [4]);
    const form = page.optionFormData;
    assert.equal(await page.editConfigPage(0), undefined);
    assert.equal(page.optionFormData, form);
    assert.equal(form.addoptionname, 'New');
    assert.equal(page.pageLoading, false);
    assert.deepEqual(events.splice(0), [['timer', 500]]);

    page.moneyTypeList = [{id: 2}];
    page.subOptionList = [{id: 3, option_name: 'Small', hidden: true, sort_order: 1, qty_maximum: 5, qty_minimum: 2,
        child: [{currency: 2, price: [{payTypeCode: 'monthly', price: '5'}], setupPrice: [{payTypeCode: 'msetupfee', price: '1'}]}]}];
    page.editConfigPage = () => { events.push(['refresh', page.btnLoading, page.asyncBtnLoading]); return pending(); };
    page.localConfigRatioSet = () => events.push(['ratio']);
    assert.equal(page.saveEditSubmitForm(), undefined);
    assert.equal(await validate(false), undefined);
    assert.equal(saved, undefined);
    assert.equal(await validate(true), undefined);
    assert.deepEqual([saved.gid, saved.cid, saved.configqtymaximum, saved.configqtyminimum], [4, 8, 10, 1]);
    assert.deepEqual([saved.optionname[3], saved.hidden[3], saved.qtymaximum[3]], ['Small', 1, 5]);
    assert.deepEqual({...saved.price[2][3]}, {monthly: '5', msetupfee: '1'});
    assert.equal(form.addoptionname, '');
    assert.equal(await page.saveConfigOptionInfo(), undefined);
    assert.equal(await page.asyncOsApi(), undefined);
    assert.deepEqual(events, [
        ['success', 'updated'], ['refresh', true, false], ['ratio'], ['remove', 'priceSubOptionList'],
        ['success', '保存成功'], ['refresh', false, false], ['success', 'synced'], ['refresh', false, false],
    ]);
});

test('linkage blur replaces temporary IDs and deletion settles before confirmation and request', async () => {
    let confirm;
    let resolveDelete;
    const deleting = new Promise(resolve => { resolveDelete = resolve; });
    const {page, events} = mount('EditConfigurableOption1', {'33e2': {
        q: payload => {
            assert.equal(page.getFocus, false);
            assert.deepEqual({...payload}, {
                gid: 4, option_name: 'Root', option_type: 1, linkage_pid: 0, is_discount: 0,
                unit: '', option_id: 0, notes: '', senior: 0, option_sub_name: 'Child',
                sub_linkage_pid: 0, hidden: 0, sub_option_id: 0,
            });
            return response('200', {option_id: 8, sub_option_id: 9});
        },
        n: payload => { events.push(['delete', payload.sub_id]); return deleting; },
    }}, {groupId: '4'});
    const item = {id: '2addNull', disabled: true};
    const level = {id: '1addNull', sub_pid: 0, sub_son: [item, {id: '3addNull'}], addShow: false};
    Object.assign(page, {
        pid: 0, group_list: [level], getFocus: true,
        optionFormData: {option_name: 'Root', option_type: 1, unit: '', notes: '', senior: 0},
        $confirm: () => ({then: callback => { confirm = callback; return pending(); }}),
        editConfigPage: () => { events.push(['refresh', page.domUpdate]); return pending(); },
    });
    assert.equal(await page.inputBlur(0, 'Child', level.id, item.id, 0), undefined);
    assert.deepEqual(item, {id: 9, disabled: false, option_name: 'Child'});
    assert.equal(level.id, 8);
    assert.equal(page.optionId, 8);
    assert.equal(page.domUpdate, true);
    assert.deepEqual(events.splice(0), [['push', {path: '/edit-configurable-option1', query: {groupId: '4', optionId: 8, pid: 0}}]]);
    assert.equal(await page.del_list(0, '3addNull'), undefined);
    assert.deepEqual(level.sub_son, [item]);
    assert.equal(confirm, undefined);

    assert.equal(await page.del_list(0, 9), undefined);
    assert.deepEqual(events, []);
    const confirmed = confirm();
    assert.deepEqual(events, [['delete', 9]]);
    assert.equal(level.addShow, false);
    resolveDelete(response(200));
    assert.equal(await confirmed, undefined);
    assert.equal(level.addShow, true);
    assert.deepEqual(events, [['delete', 9], ['refresh', true]]);
});
