"use strict";

const assert = require('node:assert/strict');
const {readFileSync} = require('node:fs');
const path = require('node:path');
const {test} = require('node:test');
const vm = require('node:vm');

function loadComponent(page, services) {
    const source = readFileSync(path.join(__dirname, '../src/views', `${page}.vue`), 'utf8');
    const script = source.match(/<script>([\s\S]*?)<\/script>/)[1];
    const exports = {};
    const requireModule = id => services[id] ?? {
        '2877': {a: component => ({exports: component})},
        '5530': {a: Object.assign},
    }[id] ?? {};
    requireModule.r = () => {};
    const factory = vm.runInNewContext(`(${script.replace('export default ', '')})`, {
        __adminRender0() {}, __adminStaticRenderFns0: [],
        __adminRender1() {}, __adminStaticRenderFns1: [],
        __adminRender2() {}, __adminStaticRenderFns2: [],
        window: {zjmf_cw_lang: {}},
    });
    factory({}, exports, requireModule);
    return exports.default;
}

function validationCallback(method, instance, ref) {
    let callback;
    const form = {validate(handler) {
        assert.equal(this, form);
        callback = handler;
        return 'return value from validate';
    }};
    instance.$refs = {[ref]: form};
    assert.equal(method.call(instance), undefined);
    assert.equal(typeof callback, 'function');
    return valid => callback.call(form, valid);
}

test('invoice settings form preserves payload, validation returns, and refresh timing', async () => {
    const events = [];
    const config = {in_pdf: '1'};
    const failure = new Error('save rejected');
    const refresh = Promise.withResolvers();
    let loadStatus = '200';
    let saveStatus = 400;
    const {methods} = loadComponent('Invoice', {a494: {
        g(...args) {
            assert.equal(this, undefined);
            assert.deepEqual(args, []);
            return {data: {status: loadStatus, data: {config_value: config}}};
        },
        s(payload) {
            assert.equal(this, undefined);
            assert.equal(payload, config);
            events.push('save');
            if (saveStatus === failure) throw failure;
            return {data: {status: saveStatus, msg: 'save result'}};
        },
    }});
    const instance = {
        $message({type, message}) {
            assert.equal(this, instance);
            events.push([type, message]);
        },
        getData() {
            assert.equal(this, instance);
            events.push('refresh');
            return refresh.promise;
        },
    };
    assert.equal(await methods.getData.call(instance), false);
    assert.equal(instance.generalInvoiceFormData, undefined);
    loadStatus = 200;
    assert.equal(await methods.getData.call(instance), undefined);
    assert.equal(instance.generalInvoiceFormData, config);

    const validate = validationCallback(methods.submitForm, instance, 'generalInvoiceForm');
    assert.equal(await validate(false), false);
    assert.deepEqual(events, []);
    assert.equal(await validate(true), false);
    assert.deepEqual(events.splice(0), ['save', ['error', 'save result']]);
    saveStatus = 200;
    assert.equal(await validate(true), undefined);
    assert.deepEqual(events.splice(0), ['save', ['success', 'save result'], 'refresh']);
    refresh.resolve();
    saveStatus = failure;
    await assert.rejects(validate(true), error => error === failure);
    assert.deepEqual(events, ['save']);
});

test('invoice audit keeps loading and dialog state in the original order', async () => {
    const events = [];
    const rows = [{id: 4}];
    const detail = {voucher: rows[0], invoices: []};
    const failure = new Error('audit rejected');
    let reject = false;
    const instance = {
        search: {page: 2}, formData: {status: 1}, tableData: ['stale'], checkDialogVis: true,
        $message: {success(message) { events.push([message, instance.btnLoading, instance.checkDialogVis]); }},
        getData() { events.push(['refresh', this.checkDialogVis]); },
    };
    const {methods} = loadComponent('InvoiceAudit', {'06c70': {
        h(params) {
            assert.equal(this, undefined);
            assert.equal(params, instance.search);
            assert.equal(instance.tableData.length, 0);
            assert.equal(instance.tableLoading, true);
            return {data: {status: 200, data: {voucher: rows, total: 7}}};
        },
        g({id}) {
            assert.equal(id, 4);
            assert.equal(instance.formData.id, id);
            assert.equal(instance.invoiceDetailDialog, true);
            assert.equal(instance.tableLoading, true);
            return {data: {status: 200, data: detail}};
        },
        i(payload) {
            assert.equal(payload, instance.formData);
            assert.equal(instance.btnLoading, true);
            if (reject) return Promise.reject(failure);
            return {data: {status: 200, msg: 'audited'}};
        },
    }});
    assert.equal(await methods.getData.call(instance), undefined);
    assert.equal(instance.tableData, rows);
    assert.equal(instance.total, 7);
    assert.equal(instance.tableLoading, false);
    assert.equal(await methods.getInvoiceDetail.call(instance, 4), undefined);
    assert.equal(instance.invoiceDetail, detail);
    assert.equal(instance.tableLoading, false);

    const validate = validationCallback(methods.submitForm, instance, 'elForm');
    assert.equal(await validate(false), false);
    assert.equal(await validate(true), undefined);
    assert.deepEqual(events, [['audited', false, true], ['refresh', true]]);
    assert.equal(instance.checkDialogVis, false);
    reject = true;
    await assert.rejects(validate(true), error => error === failure);
    assert.equal(instance.btnLoading, true);
});

test('invoice management initializes rate, common settings, then license', async () => {
    const events = [];
    const rate = Promise.withResolvers();
    const common = Promise.withResolvers();
    const failure = new Error('rate rejected');
    let rejectRate = false;
    const form = {voucher_manager: '1'};
    const component = loadComponent('InvoiceSetting', {
        '06c70': {e() {
            events.push('rate');
            return rejectRate ? Promise.reject(failure) : rate.promise;
        }},
        '7ded': {b() {
            events.push('common');
            assert.equal(instance.invoiceFormData, form);
            return common.promise;
        }},
        '51bf': {c() {
            events.push('license');
            return {data: {data: {license_type: '0'}}};
        }},
    });
    const instance = {...component.methods};
    const pending = component.created.call(instance);
    assert.deepEqual(events, ['rate']);
    rate.resolve({data: {status: 200, data: form}});
    await new Promise(setImmediate);
    assert.deepEqual(events, ['rate', 'common']);
    common.resolve({data: {status: 200}});
    assert.equal(await pending, undefined);
    assert.deepEqual(events.splice(0), ['rate', 'common', 'license']);
    assert.equal(instance.license_type, '0');
    assert.equal(form.voucher_manager, 0);
    rejectRate = true;
    await assert.rejects(component.created.call(instance), error => error === failure);
    assert.deepEqual(events, ['rate']);
});

test('express deletion waits for confirmation and handles request rejection', async () => {
    const events = [];
    const row = {id: 7};
    const failure = new Error('delete rejected');
    let confirmation;
    let deletion;
    const {methods} = loadComponent('InvoiceSetting', {'06c70': {a(payload) {
        events.push(['delete', payload.id]);
        return deletion.promise;
    }}});
    const instance = {
        professionalFunc: ['InvoiceContract'],
        $lang: {sure_del: 'delete?', hint: 'hint', confirm: 'yes', cancel: 'no'},
        $confirm(message, title, {confirmButtonText, cancelButtonText, type}) {
            assert.equal(this, instance);
            assert.deepEqual([message, title, confirmButtonText, cancelButtonText, type], ['delete?', 'hint', 'yes', 'no', 'warning']);
            return confirmation.promise;
        },
        $message: {success: message => events.push(message)},
        getData() { events.push('refresh'); },
    };
    for (const outcome of ['cancel', 'reject', 'success']) {
        confirmation = Promise.withResolvers();
        deletion = Promise.withResolvers();
        assert.equal(methods.deleteHandleClick.call(instance, row), undefined);
        assert.deepEqual(events, []);
        if (outcome === 'cancel') {
            confirmation.reject(failure);
        } else {
            confirmation.resolve();
            await new Promise(setImmediate);
            assert.deepEqual(events.splice(0), [['delete', 7]]);
            if (outcome === 'reject') deletion.reject(failure);
            else deletion.resolve({data: {status: 200, msg: 'deleted'}});
        }
        await new Promise(setImmediate);
        assert.deepEqual(events.splice(0), outcome === 'success' ? ['deleted', 'refresh'] : []);
    }
});

test('finance forms keep their distinct returns and refresh before clearing loading', async () => {
    const events = [];
    const form = {amount: '10'};
    const instance = {
        formData: form, generalRechargeFormData: form,
        $message({type, message}) { events.push([type, message, this.btnLoading]); },
        getData() { events.push(['refresh', this.btnLoading]); },
    };
    const failure = new Error('save rejected');
    const {components} = loadComponent('Finance', {a494: {
        l: () => ({data: {status: 400}}),
        x(payload) {
            assert.equal(this, undefined);
            assert.equal(payload, form);
            return {data: {status: 200, msg: 'recharged'}};
        },
        p(payload) {
            assert.equal(this, undefined);
            assert.equal(payload, form);
            return Promise.reject(failure);
        },
    }});
    assert.equal(await components.recharge.methods.getData.call(instance), false);
    const validate = validationCallback(components.recharge.methods.submitForm, instance, 'generalRechargeForm');
    assert.equal(await validate(false), false);
    assert.equal(await validate(true), undefined);
    assert.deepEqual(events, [['success', 'recharged', true], ['refresh', true]]);
    assert.equal(instance.btnLoading, false);
    await assert.rejects(components.finance.methods.submitForm.call(instance), error => error === failure);
    assert.equal(instance.btnLoading, true);
});

test('refund detail returns the error notification and assigns successful results', async () => {
    const payload = {refund: {id: 4}, consultList: [{id: 5}]};
    const notification = {};
    let status = '200';
    const {methods} = loadComponent('RefundDetail', {db75: {p(id) {
        assert.equal(this, undefined);
        assert.equal(id, '4');
        return {data: {status, msg: 'refused', data: payload}};
    }}});
    const instance = {id: '4', $message: {error(message) {
        assert.equal(this, instance.$message);
        assert.equal(message, 'refused');
        return notification;
    }}};
    assert.equal(await methods.getData.call(instance), notification);
    assert.equal(instance.refundInfo, undefined);
    status = 200;
    assert.equal(await methods.getData.call(instance), undefined);
    assert.equal(instance.refundInfo, payload.refund);
    assert.equal(instance.refundRecord, payload.consultList);
});

test('transactions load cached rows before clearing the cache and retain loading on list failure', async () => {
    const rows = [{id: 4}];
    const count = {CNY: {amount_in: '4'}};
    const flowList = {data: rows, page: {total: 6}, count};
    let requested = false;
    const {created, methods} = loadComponent('Transactions', {'19d6': {g(params) {
        assert.equal(this, undefined);
        assert.equal(params, instance.search);
        assert.equal(instance.tableLoading, true);
        requested = true;
        return {data: {status: 400, msg: 'list refused'}};
    }}});
    const instance = {
        ...methods, search: {uid: 1}, tableLoading: false,
        $message: {error: message => assert.equal(message, 'list refused')},
        $store: {state: {flowList}, commit(action, value) {
            assert.equal(action, 'setFlow');
            assert.equal(instance.tableData, rows);
            assert.equal(instance.total, 6);
            assert.equal(instance.totalMoneyArr, count);
            this.state.flowList = value;
        }},
    };
    assert.equal(created.call(instance), undefined);
    assert.equal(requested, false);
    assert.equal(instance.tableLoading, false);
    assert.equal(await instance.getTableData(), false);
    assert.equal(requested, true);
    assert.equal(instance.tableLoading, true);
});

test('transactions use separate create and edit response contracts and refresh before closing', async () => {
    const events = [];
    const row = {id: 4, pay_time: '1700000000', description: 'payment'};
    const instance = {
        formData: {id: undefined}, DialogVisiable: true, editDialogVisiable: false,
        getTableData() { events.push(['refresh', this.DialogVisiable, this.editDialogVisiable]); },
        $message: {success: message => events.push(message), error: message => events.push(['error', message])},
    };
    const {methods} = loadComponent('Transactions', {'19d6': {
        a(payload) {
            assert.equal(this, undefined);
            assert.equal(payload, instance.formData);
            return {status: 400, data: {status: 200, msg: 'created'}};
        },
        c(id) {
            assert.equal(id, row.id);
            assert.equal(instance.isEdit, true);
            assert.equal(instance.editDialogVisiable, true);
            return {status: 200, data: {list: row}};
        },
        d(id, payload) {
            assert.equal(this, undefined);
            assert.equal(id, row.id);
            assert.equal(payload, instance.formData);
            return {status: 200, data: {status: 400, msg: 'edited'}};
        },
    }});
    const validate = validationCallback(methods.submitForm, instance, 'elForm');
    assert.equal(await validate(false), false);
    assert.equal(await validate(true), undefined);
    assert.equal(instance.DialogVisiable, false);
    assert.equal(await methods.editHandleClick.call(instance, row.id), undefined);
    assert.equal(instance.formData.pay_time, 1700000000000);
    assert.equal(instance.formData.description, row.description);
    assert.equal(await validate(true), undefined);
    assert.equal(instance.editDialogVisiable, false);
    assert.deepEqual(events, [['refresh', true, false], 'created', ['refresh', false, true], 'edited']);
});
