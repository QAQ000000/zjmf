const assert = require('node:assert/strict');
const {readFileSync} = require('node:fs');
const {join} = require('node:path');
const {test} = require('node:test');
const vm = require('node:vm');

const response = (status, data, msg) => ({data: {status, data, msg}});

function load(name, dependencies, api, page) {
  const source = readFileSync(join(__dirname, '..', 'src', 'views', `${name}.vue`), 'utf8');
  assert.ok(source.trimEnd().split('\n').length <= 600);
  const script = source.split('<script>')[1].split('</script>')[0];
  assert.doesNotMatch(script, /regeneratorRuntime|["'](?:96cf|1da1)["']/);
  const factory = vm.runInNewContext(`(${script.replace('export default ', '')})`, {
    __adminRender0() {},
    __adminStaticRenderFns0: [],
    window: {document: {body: {clientWidth: 1024}}},
    localStorage: {getItem: () => null},
  });
  const loaded = [];
  const imports = id => {
    loaded.push(id);
    if (id === 'db75') return api;
    if (id === '2877') return {a: component => ({exports: component})};
    return {};
  };
  imports.r = () => {};
  const exports = {};
  factory({}, exports, imports);
  assert.deepEqual(loaded, dependencies);
  return Object.assign(page, exports.default.data.call(page), exports.default.methods);
}

test('AftersaleDetail sends the ID and preserves error return and rejection', async () => {
  const detail = {after_sale: {id: 7}, consultList: [{id: 8}]};
  const error = new Error('offline');
  let result = response(200, detail);
  const messages = [];
  const page = load('AftersaleDetail', ['db75', '2fb9', '2877'], {
    a(id) {
      assert.equal(id, 7);
      if (result === error) throw error;
      return Promise.resolve(result);
    },
  }, {$message: {error: msg => messages.push(msg)}});
  page.id = 7;
  assert.equal(await page.getData(), undefined);
  assert.equal(page.afterSaleInfo, detail.after_sale);
  assert.equal(page.afterSaleRecord, detail.consultList);
  result = response('200', null, 'failed');
  assert.equal(await page.getData(), 1);
  assert.deepEqual(messages, ['failed']);
  assert.equal(page.afterSaleInfo, detail.after_sale);
  result = error;
  await assert.rejects(page.getData(), error);
});

test('AssistDetail sends the route ID and updates fields only on numeric success', async () => {
  const detail = {inspection: {}, client: {}, agent: {}, order: [], login: []};
  let result = response('200', null);
  const page = load('AssistDetail', ['db75', '6fb1', '2877'], {
    l(payload) {
      assert.deepEqual({...payload}, {id: 9});
      return Promise.resolve(result);
    },
  }, {$route: {query: {id: 9}}});
  assert.equal(await page.getData(), undefined);
  assert.notEqual(page.inspection, detail.inspection);
  result = response(200, detail);
  assert.equal(await page.getData(), undefined);
  for (const key of Object.keys(detail)) assert.equal(page[key], detail[key]);
});

test('SsistantAudit keeps loading and error handling in their original order', async () => {
  const error = new Error('offline');
  let resolveRequest;
  let rejectRequest;
  const page = load('SsistantAudit', ['a9e3', 'ac1f', '841c', 'db75', '2877'], {
    d(search) {
      assert.equal(search, page.search);
      assert.equal(page.tableLoading, true);
      return new Promise((resolve, reject) => {
        resolveRequest = resolve;
        rejectRequest = reject;
      });
    },
  }, {$message: {error(msg) {
    assert.equal(page.tableLoading, false);
    return msg;
  }}});
  const lists = [{id: 1}];
  let pending = page.getData();
  assert.equal(page.tableLoading, true);
  resolveRequest(response('200', {lists, count: 1}));
  assert.equal(await pending, undefined);
  assert.equal(page.tableLoading, false);
  assert.equal(page.tableList, lists);
  assert.equal(page.total, 1);
  pending = page.getData();
  resolveRequest(response(400, null, 'failed'));
  assert.equal(await pending, 'failed');
  pending = page.getData();
  rejectRequest(error);
  await assert.rejects(pending, error);
  assert.equal(page.tableLoading, true);
});

test('AssistApply resets before lookup and processes orders after an API error', async () => {
  const orders = [{id: 2, selection: true}];
  let lookup;
  let result = response(400, {orders}, 'lookup failed');
  const messages = [];
  const page = load('AssistApply', ['d81d', 'db75', 'e782', '2877'], {
    c(payload) {
      lookup = {...payload};
      assert.equal(page.formData.orderid, '');
      assert.equal(page.alertText, true);
      assert.equal(page.alertShow, false);
      return Promise.resolve(result);
    },
  }, {$message: {error: msg => messages.push(msg)}});
  page.formData.orderid = 3;
  await page.inputBlur();
  assert.equal(lookup, undefined);
  assert.equal(page.formData.orderid, '');
  page.formData.ip = '192.0.2.1';
  const pending = page.inputBlur();
  assert.equal(page.DialogVisiable, false);
  assert.equal(await pending, undefined);
  assert.deepEqual(lookup, {ip: '192.0.2.1'});
  assert.deepEqual(messages, ['lookup failed']);
  assert.equal(page.tableList[0], orders[0]);
  assert.equal(orders[0].selection, false);
  assert.equal(page.DialogVisiable, true);
  result = response(200, {orders: []});
  await page.inputBlur();
  assert.equal(page.alert, false);
  assert.equal(page.alertShow, true);
});

test('AssistApply submit keeps its synchronous return and waits for validation and response', async () => {
  const events = [];
  let validate;
  let resolveRequest;
  let rejectRequest;
  const page = load('AssistApply', ['d81d', 'db75', 'e782', '2877'], {
    z(formData) {
      assert.equal(formData, page.formData);
      assert.equal(page.btnLoading, true);
      return new Promise((resolve, reject) => {
        resolveRequest = resolve;
        rejectRequest = reject;
      });
    },
  }, {
    $refs: {dataForm: {validate(callback) { validate = callback; }}},
    $message: {
      error: msg => events.push(['error', msg]),
      success(msg) {
        assert.equal(page.btnLoading, false);
        events.push(['success', msg]);
      },
    },
    $router: {go: delta => events.push(['go', delta])},
  });
  assert.equal(page.submit(), 1);
  page.formData.police_card = 'card';
  assert.equal(page.submit(), 2);
  page.formData.law = 'law';
  page.alert = false;
  assert.equal(page.submit(), undefined);
  assert.equal(validate, undefined);
  page.alert = true;
  assert.equal(page.submit(), undefined);
  assert.equal(page.btnLoading, true);
  assert.equal(resolveRequest, undefined);
  assert.equal(await validate(false), undefined);
  assert.equal(page.btnLoading, false);
  assert.equal(resolveRequest, undefined);
  page.submit();
  let pending = validate.call({}, true);
  assert.equal(page.btnLoading, true);
  resolveRequest(response('200', null, 'saved'));
  assert.equal(await pending, undefined);
  page.submit();
  pending = validate(true);
  resolveRequest(response(400, null, 'save failed'));
  assert.equal(await pending, undefined);
  assert.equal(page.btnLoading, false);
  assert.deepEqual(events, [
    ['error', '请上传警官证'], ['error', '请上传法律文书'],
    ['success', 'saved'], ['go', -1], ['error', 'save failed'],
  ]);
  page.submit();
  pending = validate(true);
  const error = new Error('offline');
  rejectRequest(error);
  await assert.rejects(pending, error);
  assert.equal(page.btnLoading, true);
});
