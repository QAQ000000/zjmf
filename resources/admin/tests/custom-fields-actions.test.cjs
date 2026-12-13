'use strict';

const assert = require('node:assert/strict');
const path = require('node:path');
const {test} = require('node:test');
const vm = require('node:vm');
const {parseComponent} = require('vue-template-compiler');
const {readSource} = require('../tools/source-files.cjs');

const root = path.join(__dirname, '../src/views');
const response = (status, data = {}, msg = '') => ({data: {status, data, msg}});
const tick = () => new Promise(resolve => setImmediate(resolve));

function load(view, modules = {}, query = {}) {
  const source = readSource(path.join(root, `${view}.vue`));
  assert.doesNotMatch(source, /regeneratorRuntime|96cf|1da1/);
  const script = parseComponent(source).script.content.replace('export default ', '');
  const factory = vm.runInNewContext(`(${script})`, {
    __adminRender0() {}, __adminStaticRenderFns0: [],
    window: {zjmf_cw_lang: {}, document: {body: {clientWidth: 1024}}},
    localStorage: {getItem: () => '25'},
  });
  const imports = id => {
    if (id === '2877') return {a: definition => ({exports: definition})};
    if (id === '22fc' || id === '113a') return modules.api || {};
    if (id === 'a27e') return modules.http || {};
    return {};
  };
  imports.r = () => {};
  const exports = {};
  factory({}, exports, imports);
  const events = [];
  const page = {
    $route: {query},
    $lang: new Proxy({}, {get: (_, key) => key}),
    $router: {back: () => events.push('back'), go: value => events.push(['go', value]), push: value => events.push(['push', value])},
    $refs: {elForm: {validate: callback => { page.validation = callback; }, resetFields: () => events.push('reset')}},
    $message: Object.assign(message => events.push(message), {success: message => events.push(['success', message]), error: message => events.push(['error', message])}),
    $confirm: () => Promise.resolve(),
    $qs: {stringify: (value, options) => ({value, options})},
  };
  Object.assign(page, exports.default.data.call(page), exports.default.methods);
  return {page, events};
}

test('all custom field views use native async functions', () => {
  for (const view of ['AddCustomFields', 'AddCustomTemplateFields', 'CustomTemplateFields', 'CustomerCustom']) {
    const source = readSource(path.join(root, `${view}.vue`));
    assert.doesNotMatch(source, /regeneratorRuntime|96cf|1da1/);
    assert.match(source, /async/);
  }
});

test('ticket custom field detail and update preserve payload and navigation', async () => {
  const calls = [];
  const {page, events} = load('AddCustomFields', {api: {
    j: payload => { calls.push(['detail', payload]); return Promise.resolve(response(200, {fieldname: 'Name', fieldtype: 'text', description: 'Desc', fieldoptions: '', required: 1})); },
    e: payload => { calls.push(['edit', {...payload}]); return Promise.resolve(response(200, {}, 'saved')); },
    a: payload => { calls.push(['add', {...payload}]); return Promise.resolve(response(200, {}, 'created')); },
    h: () => Promise.resolve(response(200, {text: 'Text'})),
  }}, {fieldId: 4, ticketId: 9});
  await page.getDetail();
  assert.equal(page.addFieldsData.fieldname, 'Name');
  page.addFieldsData = {fieldname: 'Changed', fieldtype: 'text', description: 'D', fieldoptions: '', required: false};
  await page.saveFields();
  assert.deepEqual(calls[1], ['edit', {ticketId: 9, fieldId: 4, fieldname: 'Changed', fieldtype: 'text', description: 'D', fieldoptions: '', required: '0'}]);
  assert.equal(JSON.stringify(events), JSON.stringify([{message: 'saved', type: 'success'}, 'back']));
});

test('template field form keeps validation and create branch', async () => {
  const calls = [];
  const {page, events} = load('AddCustomTemplateFields', {api: {a: data => { calls.push({...data}); return Promise.resolve(response(200, {}, 'created')); }}}, {});
  page.$refs.elForm.validate = callback => { page.validation = callback; };
  page.submitForm();
  assert.equal(await page.validation(false), false);
  page.formData = {fieldname: 'Label', value: 'Value'};
  page.submitForm();
  await page.validation(true);
  assert.deepEqual(calls, [{fieldname: 'Label', value: 'Value'}]);
  assert.deepEqual(events, [['success', 'created'], 'back']);
});

test('template field list waits for delete request and refreshes', async () => {
  const calls = [];
  const {page, events} = load('CustomTemplateFields', {api: {
    c: payload => { calls.push(['list', payload]); return Promise.resolve(response(200, {list: [{id: 3}], count: 1})); },
    b: payload => { calls.push(['delete', payload]); return Promise.resolve(response(200, {}, 'deleted')); },
  }});
  await page.getData();
  assert.deepEqual(page.tableData, [{id: 3}]);
  page.delNews({id: 3});
  await tick();
  assert.equal(JSON.stringify(calls.slice(-2)), JSON.stringify([['delete', {id: 3}], ['list', {page: 1, limit: 25}]]));
  assert.deepEqual(events, [['success', 'deleted']]);
});

test('customer custom fields preserve add, update and delete behavior', async () => {
  const calls = [];
  const {page, events} = load('CustomerCustom', {http: {
    a: payload => { calls.push(typeof payload === 'object' ? JSON.parse(JSON.stringify(payload)) : payload); return Promise.resolve(response(200, {type_list: {text: 'Text'}, customfields: [{id: 2, fieldname: 'Old', fieldtype: 'text'}]})); },
  }});
  await page.getData();
  assert.equal(page.customfields[0].fieldname, 'Old');
  page.form.addfieldname = 'New';
  await page.editCustom();
  assert.equal(calls[1].data.addfieldname, 'New');
  page.form.addfieldname = undefined;
  page.$qs.stringify = value => value;
  await page.editCustom();
  assert.equal(calls[3].data.customfieldname[2], 'Old');
  page.$confirm = () => Promise.resolve();
  page.deleteCustom(2, 'text');
  await tick();
  assert.deepEqual(calls[5].data, {id: 2, type: 'text'});
  assert.equal(JSON.stringify(events.at(-1)), JSON.stringify({type: 'success', message: 'successfully_delete'}));
});
