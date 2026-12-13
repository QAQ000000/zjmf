const assert = require('node:assert/strict');
const {readFileSync} = require('node:fs');
const path = require('node:path');
const {test} = require('node:test');
const {runInNewContext} = require('node:vm');

const settled = () => new Promise(resolve => setImmediate(resolve));
const response = (data, status = 200, msg) => ({data: {status, data, msg}});

function mount(name, dependencies, services) {
  const source = readFileSync(path.join(__dirname, '../src/views', `${name}.vue`), 'utf8');
  const script = source.match(/<script>([\s\S]*?)<\/script>/)[1];
  assert.doesNotMatch(script, /regeneratorRuntime|96cf|1da1/);
  assert.ok(source.trimEnd().split('\n').length <= 600);

  const factory = runInNewContext(`(${script.replace('export default ', '')})`, {
    __adminRender0() {}, __adminStaticRenderFns0: [],
    window: {zjmf_cw_lang: {}, document: {body: {clientWidth: 1440}}},
    localStorage: {getItem: () => '10'},
  });
  const loaded = [];
  const imports = id => {
    loaded.push(id);
    return id === '2877' ? {a: options => ({exports: options})} : services[id];
  };
  imports.r = () => {};
  const exports = {};
  factory({exports}, exports, imports);
  assert.deepEqual(loaded, dependencies);

  const messages = [];
  const page = {
    $lang: {enter_reason_submit: 'Enter a reason'},
    $message: {
      error: msg => messages.push(['error', msg]),
      success: msg => messages.push(['success', msg]),
    },
  };
  Object.assign(page, exports.default.data.call(page), exports.default.methods);
  return {page, messages};
}

test('cancel lists keep their distinct status handling and deletion returns before confirmation', async () => {
  const pending = [{id: 5}];
  const calls = [];
  let confirm;
  let audited = response(undefined, 400, 'Audit list failed');
  const {page, messages} = mount('CancelRequest', ['c2b8', '2877'], {c2b8: {
    e() { calls.push('pending'); return response(pending, 400); },
    d: () => audited,
    b(id) { calls.push(id); return Promise.resolve({...response(undefined, 200, 'Nested'), msg: 'Deleted'}); },
  }});

  assert.equal(await page.getData(), undefined);
  await page.getCancelData();
  assert.equal(page.tableData, pending);
  audited = response([{id: 6}]);
  await page.getCancelData();
  assert.equal(page.tableData, audited.data.data);

  page.$confirm = () => new Promise(resolve => { confirm = resolve; });
  assert.equal(await page.deleteRequest({id: 6}), undefined);
  assert.deepEqual(calls, ['pending']);
  confirm();
  await settled();
  assert.deepEqual(calls, ['pending', 6, 'pending']);
  assert.deepEqual(messages, [['error', 'Audit list failed'], ['success', 'Deleted']]);
});

test('customer cancellation loads reasons, filters empty entries and refreshes after confirmed deletion', async () => {
  const options = [{id: '', reason: ''}];
  const rows = [{id: 7}];
  const calls = [];
  const {page, messages} = mount('CustomerCancelReq',
    ['a434', 'a9e3', 'ac1f', '841c', 'c2b8', 'f6b0', '7618', '2877'], {
      c2b8: {
        a: () => response(options, 400),
        c(params) { calls.push(params); return response(undefined, 200, 'Saved'); },
      },
      f6b0: {
        C(search) { calls.push(search); return response({list: rows, total: 1}); },
        l(id) { calls.push(id); return response(undefined, 200, 'Removed'); },
      },
    });
  page.lodash = {
    isEqual: (left, right) => left.id === right.id && left.reason === right.reason,
    pullAllWith(list, [blank], equal) {
      assert.equal(list, options);
      assert.equal(equal, page.lodash.isEqual);
      const index = list.findIndex(item => equal(item, blank));
      if (index !== -1) list.splice(index, 1);
      return list;
    },
  };

  const reasons = page.cancelReason();
  assert.equal(page.loading, true);
  assert.equal(page.diaVisible, false);
  await reasons;
  assert.equal(page.loading, false);
  assert.equal(page.diaVisible, true);
  assert.equal(page.cancelReasonOptions, options);
  await page.handelConfirm();
  assert.deepEqual(calls, []);
  assert.equal(page.diaVisible, true);

  options.push({id: 2, reason: 'Keep'});
  page.delArr.push(3);
  await page.handelConfirm();
  assert.equal(calls[0].reason, options);
  assert.equal(calls[0].del, page.delArr);
  assert.equal(page.diaVisible, false);

  page.$confirm = () => Promise.reject(new Error('Cancelled'));
  assert.equal(page.deleteHanleClick({id: 7}), undefined);
  await settled();
  assert.equal(calls.length, 1);
  page.$confirm = () => Promise.resolve();
  assert.equal(page.deleteHanleClick({id: 7}), undefined);
  await settled();
  assert.equal(calls[1], 7);
  assert.equal(calls[2], page.search);
  assert.equal(page.tableData, rows);
  assert.equal(page.total, 1);
  assert.equal(page.tableLoading, false);
  assert.deepEqual(messages, [['error', 'Enter a reason'], ['success', 'Saved'], ['success', 'Removed']]);
});

test('withdrawal review validates first and preserves submission status, loading and close order', async () => {
  const gateway = [{title: 'Bank'}];
  const calls = [];
  let validate;
  let finish;
  const {page, messages} = mount('WithdrawalAudit',
    ['b0c0', 'a9e3', 'ac1f', '1276', '2fd6', '8f67', '2877'], {'2fd6': {
      b: () => ({data: {status: 200, gateway}}),
      h(payload) {
        assert.equal(payload, page.withdrawDepositData);
        calls.push(payload.status);
        return new Promise((resolve, reject) => { finish = {resolve, reject}; });
      },
    }});
  page.$refs = {elLadderForm: {
    validate(callback) { validate = callback; },
    resetFields() { calls.push('reset'); },
  }};
  page.getPromotionList = () => {
    assert.equal(page.btnLoading, false);
    assert.equal(page.withdrawDepositVis, true);
    calls.push('refresh');
  };

  await page.getpayType();
  assert.equal(page.paymentOptions, gateway);
  page.promotionOperating({id: 8}, 2);
  assert.equal(page.promotionSubmit(), undefined);
  await validate(false);
  assert.deepEqual(calls, []);
  const rejected = validate(true);
  assert.equal(page.btnLoading, true);
  finish.reject(new Error('Offline'));
  await rejected;
  assert.equal(page.btnLoading, false);
  assert.equal(page.withdrawDepositVis, true);
  assert.deepEqual(messages, []);

  page.promotionOperating({id: 8}, 1);
  page.promotionSubmit();
  const approved = validate(true);
  finish.resolve(response(undefined, 200, 'Approved'));
  await approved;
  assert.deepEqual(calls, [3, 2, 'refresh', 'reset']);
  assert.equal(page.withdrawDepositVis, false);
  assert.deepEqual(messages, [['success', 'Approved']]);
});

test('blacklist loading clears after API responses and keeps transport rejection behavior', async () => {
  const rows = [{id: 9}];
  let request = () => response({list: rows});
  const {page, messages} = mount('BlackList', ['c9da', '2877'], {c9da: {f: () => request()}});
  const loading = page.getData();
  assert.equal(page.tableLoading, true);
  assert.equal(await loading, undefined);
  assert.equal(page.tableData, rows);
  assert.equal(page.tableLoading, false);

  request = () => response(undefined, 400, 'List failed');
  await page.getData();
  assert.equal(page.tableData, rows);
  assert.equal(page.tableLoading, false);
  assert.deepEqual(messages, [['error', 'List failed']]);

  const failure = new Error('Offline');
  request = () => Promise.reject(failure);
  await assert.rejects(page.getData(), error => error === failure);
  assert.equal(page.tableLoading, true);
});
