'use strict';

const assert = require('node:assert/strict');
const {readFileSync} = require('node:fs');
const {join} = require('node:path');
const {test} = require('node:test');
const vm = require('node:vm');
const {readSource} = require('../tools/source-files.cjs');

const views = join(__dirname, '../src/views');
const response = (status, data, msg) => ({data: {status, data, msg}});
const offline = new Error('offline');
const never = new Promise(() => {});

function deferred() {
  let resolve;
  const promise = new Promise(done => { resolve = done; });
  return {promise, resolve};
}

function loadPage(name, fragment, dependencies, modules, page, sessionStorage = {}) {
  const filename = join(views, `${name}.vue`);
  const included = [];
  const source = readSource(filename, file => included.push(file));
  assert.deepEqual(included, [join(views, fragment)]);
  for (const file of [filename, ...included]) {
    assert.ok(readFileSync(file, 'utf8').trimEnd().split('\n').length <= 600, file);
  }
  const script = source.match(/<script>([\s\S]*?)<\/script>/)[1];
  assert.doesNotMatch(script, /regeneratorRuntime|["'](?:96cf|1da1)["']/);
  const factory = vm.runInNewContext(`(${script.replace('export default ', '')})`, {
    __adminRender0() {}, __adminStaticRenderFns0: [],
    __adminRender1() {}, __adminStaticRenderFns1: [],
    __adminRender2() {}, __adminStaticRenderFns2: [],
    window: {zjmf_cw_lang: {}, document: {body: {clientWidth: 1024}}},
    sessionStorage: {getItem: () => null, ...sessionStorage},
  }, {filename});
  const loaded = [];
  const requireModule = id => {
    loaded.push(id);
    if (id === '2877') return {a: component => ({exports: component})};
    return modules[id] ?? {};
  };
  requireModule.r = () => {};
  const exports = {};
  factory({}, exports, requireModule);
  assert.deepEqual(loaded, dependencies);
  const component = exports.default;
  return Object.assign(page, component.data.call(page), component.methods);
}

test('AutomaticTasks loads cron settings and submits through form validation', async () => {
  const creditFields = [
    'cron_credit_limit_suspend_time', 'cron_credit_limit_invoice_unpaid_email',
    'cron_credit_limit_invoice_first_overdue_email', 'cron_credit_limit_invoice_second_overdue_email',
    'cron_credit_limit_invoice_third_overdue_email',
  ];
  const switches = [
    'cron_invoice_first_overdue_email', 'cron_invoice_second_overdue_email',
    'cron_invoice_third_overdue_email', 'cron_ticket_close_time', ...creditFields,
  ];
  const settings = {
    ...Object.fromEntries(switches.map((key, index) => [key, index % 2 ? '0' : '4'])),
    cron_day_start_time: '7', cron_invoice_recharge_delete: '1', cron_client_delete_time: '5',
    cron_last_run_time_over: '123', diff_run_time: '300', cron_invoice_create_tenly: 2,
  };
  const initial = deferred();
  const events = [];
  let read = initial.promise;
  let save;
  let validate;
  const page = loadPage('AutomaticTasks', 'AutomaticTasks/automation-settings.js',
    ['a9e3', 'b85c', '1185', '684a', 'c6c7', '2877'], {
      '684a': {
        b() { events.push('read'); return read; },
        a(payload) {
          assert.equal(page.btnLoading, true);
          assert.equal(payload, settings);
          events.push('save');
          return save;
        },
      },
    }, {
      $lang: {last_mission_end_time: 'last', auto_rw_status_zc: 'healthy', auto_rw_status_yc: 'late', auto_rw_not_zx: 'idle'},
      $moment(timestamp) {
        assert.equal(this, page);
        assert.equal(timestamp, 123000);
        return {format(pattern) { assert.equal(pattern, 'YYYY-MM-DD HH:mm:ss'); return 'formatted'; }};
      },
      $set(target, key, value) { assert.equal(target, this); target[key] = value; },
      $message: {
        success: msg => events.push(['success', msg, page.btnLoading]),
        error: msg => events.push(['error', msg, page.btnLoading]),
      },
      $refs: {elForm: {validate(callback) { validate = callback; return never; }}},
    });
  const init = page.autoTasksInit();
  assert.notEqual(page.formData, settings);
  assert.deepEqual(events.splice(0), ['read']);
  initial.resolve(response(200, settings));
  assert.equal(await init, undefined);
  assert.equal(page.formData, settings);
  assert.equal(settings.cron_day_start_time, 7);
  assert.equal(settings.cron_invoice_recharge_delete1, true);
  assert.equal(settings.cron_client_delete, true);
  assert.equal(settings.advancedSettings, true);
  assert.deepEqual(creditFields.map((_, index) => page[`val${index + 1}`]), ['1', '0', '1', '0', '1']);
  assert.deepEqual(switches.map(key => page[`${key}_switch`]), ['1', '0', '1', '0', '1', '0', '1', '0', '1']);
  assert.deepEqual([page.lastRunTimeOver, page.alertText, page.alertStatus], ['last：formatted', 'healthy', 'success']);
  read = Promise.resolve(response(200, {...settings, diff_run_time: 301}));
  await page.autoTasksInit();
  assert.deepEqual([page.alertText, page.alertStatus], ['late', 'error']);
  read = Promise.resolve(response(200, {...settings, cron_last_run_time_over: 0}));
  await page.autoTasksInit();
  assert.deepEqual([page.alertText, page.alertStatus], ['idle', 'error']);
  read = Promise.reject(offline);
  await assert.rejects(page.autoTasksInit(), offline);
  events.length = 0;

  page.formData = settings;
  assert.equal(page.submitForm(), undefined);
  assert.equal(await validate.call({}, false), false);
  assert.deepEqual(events, []);
  assert.equal(page.btnLoading, false);
  const pending = deferred();
  save = pending.promise;
  read = never;
  const submitted = validate.call({}, true);
  assert.equal(page.btnLoading, true);
  assert.equal(settings.cron_invoice_recharge_delete, 1);
  assert.deepEqual(creditFields.map(key => settings[key]), ['4', 0, '4', 0, '4']);
  assert.deepEqual(events.splice(0), ['save']);
  pending.resolve(response(200, null, 'saved'));
  assert.equal(await submitted, undefined);
  assert.deepEqual(events.splice(0), [['success', 'saved', true], 'read']);
  assert.equal(page.btnLoading, false);

  settings.cron_invoice_recharge_delete1 = false;
  save = Promise.resolve(response('200', null, 'invalid'));
  assert.equal(await validate(true), undefined);
  assert.equal(settings.cron_invoice_recharge_delete, 0);
  assert.deepEqual(events.splice(0), ['save', ['error', 'invalid', true]]);
  assert.equal(page.btnLoading, false);
  save = Promise.reject(offline);
  await assert.rejects(validate(true), offline);
  assert.deepEqual(events, ['save']);
  assert.equal(page.btnLoading, true);
});

const menuViews = [
  {
    name: 'CreateMenu', fragment: 'CreateMenu/menu-editor.js', typeField: 'menuType', saveAction: 'r',
    dependencies: ['4de4', 'c740', '4160', 'caad', 'd81d', 'a434', 'b0c0', 'a9e3', 'd3b7', 'ac1f',
      '25f0', '2532', '1276', '159b', '2909', '53ca', 'c5a1', '7db8', '2877', 'c975', '5530',
      'b452', 'a17f', '019f3', '2133'],
  },
  {
    name: 'CreateMenuWww', fragment: 'CreateMenuWww/website-menu.js', typeField: 'menu_type', saveAction: 's',
    dependencies: ['4de4', 'c740', '4160', 'a434', 'b0c0', '159b', 'c5a1', '019f3', '3591', '2877'],
  },
];

for (const {name, fragment, dependencies, typeField, saveAction} of menuViews) {
  const website = name === 'CreateMenuWww';
  test(`${name} loads, changes type and saves menus with the existing request and refresh order`, async () => {
    const events = [];
    const storage = {};
    const navList = [];
    const typeOptions = {0: 'page'};
    let list = Promise.resolve(response(200, {type: 'main', name: 'Menu', cn_name: 'Main', nav_list: navList}));
    let types = never;
    let options;
    let save;
    const page = loadPage(name, fragment, dependencies, {c5a1: {
      k(payload) { events.push(['list', {...payload}]); return list; },
      n(...args) {
        events.push(['types', ...args.map(payload => ({...payload}))]);
        return types;
      },
      p(payload) { events.push(['products', {...payload}]); return options; },
      q(payload) { events.push(['pages', {...payload}]); return options; },
      [saveAction](payload) {
        events.push(['save', page.confirmLoading, page.btnLoading]);
        assert.deepEqual({...payload}, {del_ids: page.del_ids, menu_id: '9', menu_name: 'Menu', nav_list: navList});
        assert.equal(navList[0].pid, '0');
        return save;
      },
    }}, {
      $route: {query: {menuId: '9'}},
      $lang: {loading: 'loading', no_data: 'empty'},
      $message: {
        success: msg => events.push(['success', msg, page.confirmLoading, page.btnLoading]),
        error: msg => events.push(['error', msg, page.confirmLoading, page.btnLoading]),
      },
      $refs: {addForm: {clearValidate() { events.push('clear'); return never; }}},
    }, {
      setItem(key, value) { events.push(key); storage[key] = JSON.parse(value); },
    });
    page.dialogVisible = true;
    assert.equal(await page.getData(), undefined);
    const typeRequest = website ? ['types', {menu_type: 'main'}] : ['types'];
    assert.deepEqual(events.splice(0), [['list', {menu_id: '9'}], 'formData', 'treeData', ...(website ? [typeRequest] : [])]);
    assert.deepEqual(storage, {formData: {name: 'Menu', type: 'Main'}, treeData: []});
    assert.equal(page[typeField], 'main');
    assert.equal(page.treeData, navList);
    assert.equal(page.emptyText, 'empty');
    assert.equal(page.dialogVisible, false);

    types = Promise.resolve(response(200, typeOptions));
    assert.equal(await page.getType(), undefined);
    assert.equal(page.typeOptions, typeOptions);
    types = Promise.resolve(response('200', null, 'type error'));
    assert.equal(await page.getType(), undefined);
    assert.equal(page.typeOptions, typeOptions);
    assert.deepEqual(events.splice(0), [typeRequest, typeRequest, ['error', 'type error', false, false]]);
    types = Promise.reject(offline);
    await assert.rejects(page.getType(), offline);
    assert.deepEqual(events.splice(0), [typeRequest]);

    list = Promise.resolve(response('200', null, 'list error'));
    assert.equal(await page.getData(), undefined);
    assert.equal(page.treeData, navList);
    assert.deepEqual(events.splice(0), [['list', {menu_id: '9'}], ['error', 'list error', false, false]]);
    list = Promise.reject(offline);
    await assert.rejects(page.getData(), offline);
    assert.deepEqual(events.splice(0), [['list', {menu_id: '9'}]]);

    Object.assign(page.addData, {url: '/old', tag: 'old', name: 'old', custom: 'other', relid: [1], pages: [1]});
    if (website) {
      const changed = page.changeType(2);
      assert.deepEqual(events.splice(0), ['clear']);
      assert.equal(await changed, undefined);
      assert.deepEqual([page.addData.url, page.addData.tag, page.addData.name, page.addData.custom, page.addData.relid.length],
        ['', '', 'old', 'all', 0]);
      page.$refs.addForm.clearValidate = () => { throw offline; };
      await assert.rejects(page.changeType(2), offline);
    } else {
      const pages = [{id: 2}];
      const pending = deferred();
      options = pending.promise;
      const changed = page.changeType(0);
      assert.deepEqual(events.splice(0), [['pages', {menu_type: 'main', nav_type: 0}]]);
      assert.deepEqual([page.addData.url, page.addData.tag, page.addData.name, page.addData.pages.length], ['', '', '', 0]);
      assert.equal(page.pageData.length, 0);
      pending.resolve(response(200, pages));
      assert.equal(await changed, undefined);
      assert.equal(page.pageData, pages);
      assert.deepEqual(events.splice(0), ['clear']);

      options = Promise.resolve(response('200', null, 'page error'));
      assert.equal(await page.changeType(3), undefined);
      assert.deepEqual(events.splice(0), [['pages', {menu_type: 'main', nav_type: 3}], ['error', 'page error', false, false], 'clear']);
      assert.equal(await page.changeType('2'), undefined);
      assert.deepEqual(events.splice(0), ['clear']);

      const templates = {products: 1};
      const productRequest = ['products', {ids: '5,8', m_id: '9'}];
      page.ids = [5, 8];
      options = Promise.resolve(response(200, {list: pages, tplList: templates}));
      assert.equal(await page.changeType(2), undefined);
      assert.equal(page.pageData, pages);
      assert.equal(page.templatePageList, templates);
      assert.deepEqual(events.splice(0), [productRequest, 'clear']);
      options = Promise.reject(offline);
      await assert.rejects(page.changeType(2), offline);
      assert.deepEqual(events.splice(0), [productRequest]);
    }

    navList.push({id: 1, pid: '9'});
    page.del_ids.push(4);
    page.getData = function () {
      assert.equal(this, page);
      events.push(['refresh', this.confirmLoading, this.btnLoading]);
      return never;
    };
    const pending = deferred();
    save = pending.promise;
    const saved = page.saveChange();
    assert.deepEqual(events.splice(0), [['save', true, true]]);
    pending.resolve(response(200, null, 'saved'));
    assert.equal(await saved, undefined);
    assert.deepEqual(events.splice(0), [['success', 'saved', true, true], ['refresh', false, false]]);
    save = Promise.resolve(response('200', null, 'save error'));
    assert.equal(await page.saveChange(), undefined);
    assert.deepEqual(events.splice(0), [['save', true, true], ['error', 'save error', true, true]]);
    assert.deepEqual([page.confirmLoading, page.btnLoading], [false, false]);
    save = Promise.reject(offline);
    await assert.rejects(page.saveChange(), offline);
    assert.deepEqual(events, [['save', true, true]]);
    assert.deepEqual([page.confirmLoading, page.btnLoading], [true, true]);
  });
}
