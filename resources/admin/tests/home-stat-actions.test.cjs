const assert = require('node:assert/strict');
const {readFileSync} = require('node:fs');
const {join} = require('node:path');
const {test} = require('node:test');
const vm = require('node:vm');

const response = (status, data, msg) => ({data: {status, data, msg}});

function load(name, dependencies, stubs = {}, globals = {}) {
  const source = readFileSync(join(__dirname, '..', 'src', 'views', `${name}.vue`), 'utf8');
  assert.ok(source.trimEnd().split('\n').length <= 600);
  const script = source.split('<script>')[1].split('</script>')[0];
  assert.doesNotMatch(script, /regeneratorRuntime|["'](?:96cf|1da1)["']/);
  const factory = vm.runInNewContext(`(${script.replace('export default ', '')})`, {
    __adminRender0() {},
    __adminStaticRenderFns0: [],
    __adminRender2() {},
    __adminStaticRenderFns2: [],
    localStorage: {getItem: () => null},
    ...globals,
  });
  const loaded = [];
  const imports = id => {
    loaded.push(id);
    if (id === '2877') return {a: component => ({exports: component})};
    return stubs[id] || {};
  };
  imports.r = () => {};
  const exports = {};
  factory({}, exports, imports);
  assert.deepEqual(loaded, dependencies);
  return exports.default;
}

function instance(component, page = {}) {
  return Object.assign(page, component.data.call(page), component.methods);
}

function deferred() {
  let resolve;
  let reject;
  const promise = new Promise((resolvePromise, rejectPromise) => {
    resolve = resolvePromise;
    reject = rejectPromise;
  });
  return {promise, resolve, reject};
}

function home(request, sortable, globals) {
  return load('HomePage', [
    'a623', '4de4', '7db0', '4160', 'caad', 'd81d', 'a434', 'b0c0', 'a9e3', 'dca8',
    'ac1f', '2532', '1276', '159b', 'a27e', 'aa47', 'f59b', '2877',
  ], {a27e: {a: request}, aa47: {a: sortable}}, globals);
}

function statistics(api) {
  return load('StatisticalInformation', [
    'd81d', 'a9e3', 'ac1f', '841c', 'db75', 'a478', '2877', '4160', '159b', '8019',
  ], {db75: api}).components;
}

test('HomePage initializes charts, refreshes sections and preserves request errors', async () => {
  let request = deferred();
  const events = [];
  const component = home(options => {
    assert.equal(page.dataLoading, true);
    assert.equal(options.url, 'report/base_info');
    assert.deepEqual({...options.params}, {start_time: 10, end_time: 20});
    return request.promise;
  });
  const page = instance(component, {
    $lang: {},
    $$message: {error(msg) { events.push(['error', msg, page.dataLoading]); }},
    $message: {success(msg) { events.push(['success', msg, page.dataLoading]); }},
  });
  for (const method of ['tradeChartDataSet', 'monthChartDataSet', 'monthStaffChartDataSet']) {
    page[method] = function (data) {
      assert.equal(this, page);
      events.push([method, data.length]);
    };
  }
  Object.assign(page, {start_time: 10, end_time: 20});
  const initial = {install_version: '3.5.8', last_version: '3.58'};
  let pending = page.getBaseInfo('init');
  assert.notEqual(page.pageData, initial);
  request.resolve(response(200, initial));
  assert.equal(await pending, undefined);
  assert.equal(page.pageData, initial);
  assert.equal(page.hideUpdate, true);
  assert.equal(page.dataLoading, false);
  assert.equal(page.tradeEmpty, true);
  assert.equal(page.salesRankingEmpty, true);
  assert.equal(page.staffSalesRankingEmpty, true);
  assert.deepEqual(events.splice(0), [
    ['tradeChartDataSet', 0], ['monthChartDataSet', 0], ['monthStaffChartDataSet', 0],
  ]);

  request = deferred();
  const trade = [{id: 1}];
  pending = page.getBaseInfo('trade');
  request.resolve(response(200, {
    install_version: '3.5.8', last_version: '3.5.9', modules: {trade},
  }, 'refreshed'));
  assert.equal(await pending, undefined);
  assert.equal(page.pageData, initial);
  assert.equal(page.pageData.modules.trade, trade);
  assert.equal(page.tradeEmpty, false);
  assert.equal(page.hideUpdate, true);
  assert.deepEqual(events.splice(0), [['tradeChartDataSet', 1], ['success', 'refreshed', true]]);

  request = deferred();
  pending = page.getBaseInfo('order');
  request.resolve(response('200', null, 'failed'));
  assert.equal(await pending, false);
  assert.equal(page.dataLoading, false);
  assert.deepEqual(events, [['error', 'failed', true]]);

  request = deferred();
  pending = page.getBaseInfo('order');
  const offline = new Error('offline');
  request.reject(offline);
  await assert.rejects(pending, offline);
  assert.equal(page.dataLoading, true);
});

test('HomePage sorts loaded modules and saves or resets without waiting for follow-up work', async () => {
  const events = [];
  const requests = [];
  const page = instance(home(options => {
    const request = deferred();
    requests.push({options, ...request});
    return request.promise;
  }), {
    $lang: {revenue_overview: 'revenue', order_overview: 'order'},
    $message: {
      success: msg => events.push(['success', msg]),
      error: msg => events.push(['error', msg]),
    },
    reload() {
      assert.equal(this, page);
      events.push(['reload']);
      return new Promise(() => {});
    },
  });
  const modules = [{id: 1, sort: 2, enable: 1}, {id: 2, sort: 1, enable: '1'}];
  let pending = page.getBaseModule();
  assert.deepEqual({...requests[0].options}, {url: 'report/get_base_module'});
  requests[0].resolve(response(200, modules));
  assert.equal(await pending, undefined);
  assert.deepEqual(Array.from(page.checkTools), [1]);
  assert.deepEqual(modules.map(entry => entry.id), [2, 1]);
  assert.deepEqual(Array.from(page.modules), [
    {id: 2, sort: 1, enable: '1', desc: 'order', show_more: false},
    {id: 1, sort: 2, enable: 1, desc: 'revenue', show_more: false},
  ]);

  pending = page.updateBaseModule();
  const {data, ...requestOptions} = requests[1].options;
  assert.deepEqual(requestOptions, {url: 'report/update_base_module', method: 'post'});
  assert.deepEqual({...data}, {modules: page.modules});
  assert.equal(data.modules, page.modules);
  assert.deepEqual(Array.from(page.modules, ({sort, enable}) => [sort, enable]), [[0, 0], [1, 1]]);
  requests[1].resolve(response(200, null, 'saved'));
  assert.equal(await pending, undefined);
  assert.equal(requests[2].options.url, 'report/get_base_module');
  requests[2].resolve(response(200, modules));

  pending = page.updateBaseModule();
  requests[3].resolve(response('200', null, 'save failed'));
  assert.equal(await pending, undefined);
  assert.equal(requests.length, 4);

  pending = page.defaultModules();
  assert.equal(requests[4].options.data.modules, page.modules);
  assert.deepEqual(Array.from(page.modules, ({sort, enable}) => [sort, enable]), [[0, 1], [0, 1]]);
  requests[4].resolve(response(200, null, 'reset'));
  assert.equal(await pending, undefined);
  assert.deepEqual(events, [['success', 'saved'], ['error', 'save failed'], ['success', 'reset'], ['reload']]);
});

test('HomePage drag uses the page instance and starts saving only after a move', async () => {
  const content = {};
  let timer;
  let onEnd;
  let saves = 0;
  const page = instance(home(undefined, {
    create(element, options) {
      assert.equal(element, content);
      assert.equal(options.animation, 500);
      assert.equal(options.handle, '.cursor-grabbing');
      onEnd = options.onEnd;
    },
  }, {
    document: {querySelector(selector) { assert.equal(selector, '.content'); return content; }},
    setTimeout(callback, delay) { assert.equal(delay, 500); timer = callback; },
  }), {$lang: {}});
  page.updateBaseModule = function () {
    assert.equal(this, page);
    saves += 1;
    return new Promise(() => {});
  };
  assert.equal(page.moduleDrag(), undefined);
  assert.equal(onEnd, undefined);
  timer();
  assert.equal(await onEnd.call({}, {oldIndex: 0, newIndex: 0}), undefined);
  assert.equal(saves, 0);
  const pending = onEnd.call({}, {oldIndex: 0, newIndex: 2});
  assert.equal(saves, 1);
  assert.deepEqual(Array.from(page.modules.slice(0, 3), module => module.id), [2, 3, 1]);
  assert.equal(await pending, undefined);
});

test('StatisticalInformation list and overview keep loading, response and error contracts', async () => {
  let list = deferred();
  let overview = response('200', {currency: {}, client: {}});
  const {informationOverview} = statistics({
    i(params) {
      assert.equal(page.tableLoading, true);
      assert.deepEqual({...params}, {
        page: 2, limit: 50, order: '', sort: '', start: 10, end: 20, gateway: 'card', type: 'all',
      });
      return list.promise;
    },
    h: () => Promise.resolve(overview),
  });
  const page = instance(informationOverview, {
    $moment: date => ({unix: () => date}),
    $message: {error(msg) { return {msg, loading: page.tableLoading}; }},
  });
  Object.assign(page.search, {page: 2, dateValue: [10, 20], gateway: 'card'});
  const rows = [{id: 1}];
  const gateways = [{name: 'card'}];
  let pending = page.getList('1');
  list.resolve(response('200', {type: {all: 'All'}, gateways, count: 1, rows}));
  assert.equal(await pending, undefined);
  assert.deepEqual(Array.from(page.options, entry => ({...entry})), [{label: 'All', value: 'all'}]);
  assert.equal(page.gatewayOptions, gateways);
  assert.deepEqual({...gateways[0]}, {title: '全部', name: ''});
  assert.equal(page.tableList, rows);
  assert.equal(page.total, 1);
  assert.equal(page.tableLoading, false);

  list = deferred();
  pending = page.getList();
  list.resolve(response(400, null, 'failed'));
  assert.deepEqual(await pending, {msg: 'failed', loading: false});
  assert.equal(page.tableList, rows);
  list = deferred();
  pending = page.getList();
  const offline = new Error('offline');
  list.reject(offline);
  await assert.rejects(pending, offline);
  assert.equal(page.tableLoading, true);

  assert.equal(await page.getData(), undefined);
  assert.equal(page.basicInfo, overview.data.data);
  assert.equal(page.currency, overview.data.data.currency);
  assert.equal(page.client, overview.data.data.client);
  overview = response(400, null, 'overview failed');
  assert.equal((await page.getData()).msg, 'overview failed');
});

test('StatisticalInformation revenue generates week, month and year labels', async () => {
  let request;
  let requestedType;
  const {revenueOverview} = statistics({
    k({type}) {
      assert.equal(page.loading, true);
      requestedType = type;
      return request.promise;
    },
  });
  const page = instance(revenueOverview, {
    $moment: () => ({year: () => 2026, month: () => 0}),
    $message: {error(msg) { assert.equal(page.loading, false); return msg; }},
  });
  let chart;
  page.chartFunc = function (values, labels) {
    assert.equal(this, page);
    assert.equal(this.loading, false);
    chart = [Array.from(values), Array.from(labels)];
  };
  for (const [type, arr, labels] of [
    ['week', {Mon: 8, Tue: 9}, ['Mon', 'Tue']],
    ['month', {0: 8, 9: 9}, ['2026-1-1', '2026-1-10']],
    ['year', {0: 8, 9: 9}, ['2026-1', '2026-10']],
  ]) {
    request = deferred();
    const pending = page.getData(type);
    assert.equal(requestedType, type);
    request.resolve(response('200', {arr}));
    assert.equal(await pending, undefined);
    assert.deepEqual(chart, [[8, 9], labels]);
  }
  request = deferred();
  let pending = page.getData('week');
  request.resolve(response(400, null, 'failed'));
  assert.equal(await pending, 'failed');
  request = deferred();
  pending = page.getData('week');
  const offline = new Error('offline');
  request.reject(offline);
  await assert.rejects(pending, offline);
  assert.equal(page.loading, true);
});

test('InstructionQuery copies pagination, handles ID lookup, resets and swallows errors', async () => {
  const requests = [];
  const api = {
    getInstructionReq(params) {
      assert.equal(this, api);
      const request = deferred();
      requests.push({params, ...request});
      return request.promise;
    },
  };
  const page = instance(load('InstructionQuery', ['5530', '26476', '1955', '2877'], {
    '5530': {a: Object.assign},
    '26476': {c: api},
  }));
  page.pageInfo.keywords = 'command';
  let pending = page.getTableData(7);
  assert.deepEqual({...requests[0].params}, {page: 1, limit: 20, total: 0, id: 7});
  assert.equal(page.pageInfo.keywords, 'command');
  const list = [{id: 7}];
  requests[0].resolve(response(200, {list, per_page_limit: '25', total: 3}));
  assert.equal(await pending, undefined);
  assert.equal(page.tableData, list);
  assert.equal(page.pageInfo.limit, 25);
  assert.equal(page.pageInfo.total, 3);

  pending = page.getTableData();
  assert.deepEqual({...requests[1].params}, {page: 1, limit: 25, total: 3, keywords: 'command'});
  requests[1].reject(new Error('offline'));
  assert.equal(await pending, undefined);
  assert.equal(page.tableData, list);
  assert.equal(page.pageInfo.keywords, 'command');

  pending = page.getTableData();
  requests[2].resolve(response('200', null));
  assert.equal(await pending, undefined);
  assert.equal(page.tableData.length, 0);
  assert.deepEqual({...page.pageInfo}, {page: 1, limit: 20, total: 0});
});

test('PlugExport starts refresh synchronously and preserves pagination promise behavior', async () => {
  const page = instance(load('PlugExport', ['ac1f', '841c', '2877']));
  page.search = {page: 1, limit: 10};
  const calls = [];
  page.getData = function () {
    assert.equal(this, page);
    calls.push({...this.search});
    return new Promise(() => {});
  };
  const pageChange = page.handleCurrentChange(3);
  assert.deepEqual(calls, [{page: 3, limit: 10}]);
  assert.equal(await pageChange, undefined);
  const sizeChange = page.handleSizeChange(20);
  assert.deepEqual(calls[1], {page: 3, limit: 20});
  assert.equal(await sizeChange, undefined);
  const error = new Error('refresh failed');
  page.getData = () => { throw error; };
  await assert.rejects(page.handleSizeChange(30), error);
  assert.equal(page.search.limit, 30);
});
