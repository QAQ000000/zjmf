const assert = require('node:assert/strict');
const {readFileSync} = require('node:fs');
const {join} = require('node:path');
const {test} = require('node:test');
const vm = require('node:vm');

const response = (status, data, msg) => ({data: {status, data, msg}});
const never = new Promise(() => {});

function load(name, dependencies, components, page = {}, globals = {}) {
  const source = readFileSync(join(__dirname, '..', 'src', 'views', `${name}.vue`), 'utf8');
  assert.ok(source.trimEnd().split('\n').length <= 600);
  const script = source.split('<script>')[1].split('</script>')[0];
  assert.doesNotMatch(script, /regeneratorRuntime|["'](?:96cf|1da1)["']/);
  const factory = vm.runInNewContext(`(${script.replace('export default ', '')})`, {
    __adminRender0() {},
    __adminStaticRenderFns0: [],
    __adminRender1() {},
    __adminStaticRenderFns1: [],
    window: {zjmf_cw_lang: {}, document: {body: {clientWidth: 1024}}},
    localStorage: {getItem: () => null},
    ...globals,
  });
  const loaded = [];
  const imports = id => {
    loaded.push(id);
    if (id === '2877') return {a: component => ({exports: component})};
    return components[id] || {};
  };
  imports.r = () => {};
  const exports = {};
  factory({}, exports, imports);
  assert.deepEqual(loaded, dependencies);
  return Object.assign(page, exports.default.data.call(page), exports.default.methods);
}

test('Class loads, removes, saves and sorts categories with the existing payloads', async () => {
  const categories = [{id: 1}, {id: 2, fa_icon: 'custom'}, {id: 3}];
  const events = [];
  const offline = new Error('offline');
  let loadResult = response(200, categories);
  let saveResult = response(200, null, 'saved');
  let onEnd;
  const dragBox = {};
  const page = load('Class', ['4de4', '4160', 'a434', '159b', 'a494', '9ad9', '2877', 'aa47', '076d'], {
    a494: {
      A() {
        assert.equal(page.classArr.length, 0);
        return Promise.resolve(loadResult);
      },
      B(payload) {
        events.push(payload);
        return saveResult === offline ? Promise.reject(offline) : Promise.resolve(saveResult);
      },
      q(payload) {
        events.push({...payload});
        return Promise.resolve(response(200, null, 'sorted'));
      },
    },
    aa47: {a: {create(node, options) {
      assert.equal(node, dragBox);
      assert.equal(options.animation, 500);
      assert.equal(options.handle, '.el-icon-rank');
      onEnd = options.onEnd;
    }}},
  }, {$message: {success: msg => events.push(msg), error: msg => events.push(msg)}}, {
    document: {querySelector(selector) {
      assert.equal(selector, '.dragBox');
      return dragBox;
    }},
    setTimeout(callback, delay) {
      assert.equal(delay, 500);
      callback();
    },
  });
  assert.equal(await page.getData(), undefined);
  assert.equal(page.classArr, categories);
  assert.ok(categories.every(item => item.hover === false));
  loadResult = response('200', categories);
  assert.equal(await page.getData(), false);
  assert.equal(page.classArr.length, 0);
  page.classArr = [...categories];
  page.addHandleClick();
  assert.equal(await page.removeHandleClick(0, 3), undefined);
  assert.deepEqual(page.classArr, categories);
  const removal = page.removeHandleClick(2, 1);
  assert.equal(page.dialogVisible, true);
  assert.equal(await removal, undefined);
  assert.deepEqual(page.modalClassArr, [categories[0], categories[2]]);
  page.getData = () => {
    events.push(['refresh', page.dialogVisible, page.btnLoading]);
    return never;
  };
  assert.equal(await page.deleteConfirm(), undefined);
  assert.deepEqual({...events.shift()}, {id: 2, type: 1, toid: 1});
  assert.deepEqual(events.splice(0), ['saved', ['refresh', true, false]]);
  assert.equal(page.dialogVisible, false);
  const save = page.submitForm();
  assert.equal(page.btnLoading, true);
  assert.equal(await save, undefined);
  assert.equal(events.shift(), page.formData);
  assert.deepEqual(categories.map(item => item.fa_icon), ['el-icon-menu', 'custom', 'el-icon-menu']);
  assert.deepEqual(events.splice(0), ['saved', ['refresh', false, true]]);
  assert.equal(page.btnLoading, false);
  saveResult = offline;
  await assert.rejects(page.submitForm(), offline);
  assert.equal(page.btnLoading, true);
  events.length = 0;
  assert.equal(page.rowDrag(), undefined);
  assert.equal(await onEnd({oldIndex: 1, newIndex: 1}), false);
  assert.deepEqual(events, []);
  assert.equal(await onEnd({oldIndex: 0, newIndex: 2}), undefined);
  assert.equal(await onEnd({oldIndex: 2, newIndex: 0}), undefined);
  assert.deepEqual(events, [
    {id: 1, suf_id: 0}, 'sorted', ['refresh', false, true],
    {id: 3, suf_id: 1}, 'sorted', ['refresh', false, true],
  ]);
});

test('Friendlylink preserves loading, validation, confirmation and message returns', async () => {
  const requests = [];
  const events = [];
  const list = [{id: 4}];
  const offline = new Error('offline');
  let result = response(200, {list, count: 1});
  let confirm = 'cancel';
  let validate;
  const page = load('Friendlylink', ['b0c0', 'a9e3', 'a27e', '33f6', '2877'], {
    a27e: {a(request) {
      requests.push({...request});
      return result === offline ? Promise.reject(offline) : Promise.resolve(result);
    }},
  }, {
    $lang: {action_will_delete_link: 'delete?', hint: 'hint', confirm: 'yes', cancel: 'no',
      canceled: 'cancelled', link_modified_successful: 'modified', successfully_delete: 'deleted'},
    $refs: {linkForm: {validate: callback => { validate = callback; }}},
    $confirm(message, title, options) {
      assert.deepEqual([message, title, {...options}], ['delete?', 'hint', {
        confirmButtonText: 'yes', cancelButtonText: 'no', type: 'warning',
      }]);
      return confirm === 'cancel' ? Promise.reject(confirm) : Promise.resolve(confirm);
    },
    $message: Object.assign(message => events.push({...message}), {
      error: message => `error: ${message}`,
      info: message => `info: ${message}`,
    }),
  });
  assert.equal(await page.getData(), undefined);
  const [listRequest] = requests.splice(0);
  assert.deepEqual(listRequest, {url: 'menus/allLinks', method: 'GET', params: page.formData});
  assert.equal(page.tableData, list);
  assert.equal(page.total, 1);
  assert.equal(page.tableLoading, false);
  result = response('200', null, 'failed');
  assert.equal(await page.getData(), 'error: failed');
  assert.equal(page.tableLoading, true);
  assert.equal(requests.shift().url, 'menus/allLinks');
  page.getData = () => { events.push(['refresh', page.dialogVisible]); return never; };
  page.linkForm.id = 4;
  page.dialogVisible = true;
  assert.equal(page.handleEditLink('linkForm'), undefined);
  assert.equal(await validate(false), false);
  assert.deepEqual(requests, []);
  assert.equal(await validate(true), 'error: failed');
  assert.equal(page.dialogVisible, true);
  result = response(200);
  assert.equal(await validate(true), undefined);
  for (const request of requests.splice(0)) {
    assert.deepEqual(request, {url: 'menus/saveLinks', method: 'POST', data: page.linkForm});
  }
  assert.deepEqual(events.splice(0), [['refresh', true], {message: 'modified', type: 'success'}]);
  assert.equal(page.dialogVisible, false);
  assert.equal(await page.handleDeleteLink(4), 'info: cancelled');
  assert.deepEqual(requests, []);
  confirm = 'confirm';
  assert.equal(await page.handleDeleteLink(4), undefined);
  assert.deepEqual(requests.splice(0), [{url: 'menus/deleteLinks?id=4', method: 'POST'}]);
  assert.deepEqual(events, [{message: 'deleted', type: 'success'}, ['refresh', false]]);
  result = offline;
  await assert.rejects(page.handleDeleteLink(4), offline);
});

test('MenuManage preserves pagination, cached types and refresh order', async () => {
  const list = [{id: 7}];
  const menuTypes = [{id: 1, menuid: 7}, {id: 2, menuid: 0}];
  const events = [];
  const offline = new Error('offline');
  let listResult = response(200, {list, count: 1});
  const page = load('MenuManage', ['d81d', 'b0c0', 'c5a1', '019f3', '9e5b', '2877'], {
    c5a1: {
      l(payload) {
        assert.equal(page.tableLoading, true);
        assert.deepEqual({...payload}, {limit: 50, page: 2});
        return listResult === offline ? Promise.reject(offline) : Promise.resolve(listResult);
      },
      m: () => Promise.resolve(response(200, menuTypes)),
      g({data}) {
        assert.deepEqual(Array.from(data, item => ({...item})), [{id: 1, val: 7}, {id: 2, val: ''}]);
        return Promise.resolve(response(200, null, 'saved'));
      },
    },
  }, {$lang: {}, $message: {
    success: msg => events.push(msg),
    error: msg => events.push([msg, page.tableLoading]),
  }}, {sessionStorage: {setItem(key, value) { events.push([key, value]); }}});
  page.currentPage = 2;
  assert.equal(await page.getTableList(), undefined);
  assert.equal(page.tableData, list);
  assert.equal(page.total, 1);
  assert.equal(page.tableLoading, false);
  listResult = response(400, null, 'failed');
  assert.equal(await page.getTableList(), undefined);
  assert.deepEqual(events.splice(0), [['failed', true]]);
  assert.equal(page.tableLoading, false);
  listResult = offline;
  await assert.rejects(page.getTableList(), offline);
  assert.equal(page.tableLoading, true);
  assert.equal(await page.getMenuTypeData(), undefined);
  assert.equal(page.menuTypes, menuTypes);
  assert.deepEqual(events.splice(0), [['menuTypes', JSON.stringify(menuTypes)]]);
  page.getMenuTypeData = () => { events.push('types'); return never; };
  page.getTableList = () => { events.push('table'); return never; };
  assert.equal(await page.saveChange(), undefined);
  assert.deepEqual(events, ['saved', 'types', 'table']);
});

test('OfficialSetting preserves storage, validation and dispatch before refresh completes', async () => {
  const config = {per_page_limit: 25, main_tenance_mode: '', main_tenance_mode_message: 'message', main_tenance_mode_url: '/notice'};
  const events = [];
  const offline = new Error('offline');
  let result = response(200, {config_value: config});
  let saveResult = response(200, null, 'saved');
  let validate;
  const page = load('OfficialSetting', ['a494', '7f37', '2877'], {
    a494: {
      f: () => Promise.resolve(result),
      r(payload) {
        assert.equal(page.btnLoading, true);
        assert.equal(payload, config);
        assert.deepEqual(config, {per_page_limit: 25, main_tenance_mode: '0',
          main_tenance_mode_message: undefined, main_tenance_mode_url: undefined});
        events.push('save');
        return saveResult === offline ? Promise.reject(offline) : Promise.resolve(saveResult);
      },
    },
  }, {
    $lang: {},
    $refs: {generalForm: {validate: callback => { validate = callback; }}},
    $message: message => events.push({...message}),
    $store: {dispatch(action, payload) {
      assert.equal(payload, config);
      events.push([action, page.btnLoading]);
      return never;
    }},
  }, {localStorage: {setItem(key, value) { events.push([key, value]); }}});
  assert.equal(await page.getData(), undefined);
  assert.equal(page.generalFormData, config);
  assert.deepEqual(events.splice(0), [['common', JSON.stringify(config)], ['limit', 25]]);
  result = response('200');
  assert.equal(await page.getData(), false);
  assert.equal(page.generalFormData, config);
  page.getData = () => { events.push('refresh'); return never; };
  assert.equal(page.submitForm(), undefined);
  assert.equal(await validate(false), false);
  assert.deepEqual(events, []);
  assert.equal(await validate(true), undefined);
  assert.deepEqual(events.splice(0), ['save', {message: 'saved', type: 'success'}, 'refresh', ['addCommon', true]]);
  assert.equal(page.btnLoading, false);
  saveResult = response(400, null, 'failed');
  assert.equal(await validate(true), undefined);
  assert.deepEqual(events.splice(0), ['save', {message: 'failed', type: 'error'}]);
  assert.equal(page.btnLoading, false);
  saveResult = offline;
  await assert.rejects(validate(true), offline);
  assert.equal(page.btnLoading, true);
});
