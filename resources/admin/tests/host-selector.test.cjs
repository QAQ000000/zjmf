const assert = require('node:assert/strict');
const {readSource} = require('../tools/source-files.cjs');
const path = require('node:path');
const vm = require('node:vm');
const {test} = require('node:test');
const {parseComponent, compile} = require('vue-template-compiler');
const asyncToGenerator = require('@babel/runtime/helpers/asyncToGenerator');
const regeneratorRuntime = require('regenerator-runtime');
const plain = value => JSON.parse(JSON.stringify(value));
const tick = () => new Promise(resolve => setImmediate(resolve));
function factory(file, dependencies = {}, globals = {}) {
    const input = readSource(path.join(__dirname, '../src', file));
    const script = file.endsWith('.vue') ? parseComponent(input).script.content : input;
    const f = vm.runInNewContext('(' + script.replace('export default ', '') + ')', {
        __adminRender0() {}, __adminStaticRenderFns0: [], __adminRender1() {}, __adminStaticRenderFns1: [], regeneratorRuntime, Set,
        localStorage: {getItem:()=>null}, sessionStorage: {getItem:()=>null},
        window: {zjmf_cw_lang: {}, document: {body: {clientWidth: 1440}}},
        ...globals,
    });
    const modules = {'1da1': {a: asyncToGenerator}, ade3: {a: (object, key, value) => Object.assign(object, {[key]: value})},
        '2877': {a: options => ({exports: options})}, ...dependencies};
    const requireModule = id => modules[id] || {};
    requireModule.r = () => {};
    requireModule.d = () => {};
    requireModule.n = value => () => value;
    const exports = {};
    f({}, exports, requireModule);
    return exports;
}
const host = id => ({id, name: 'Plan ' + id, type: 'Cloud', domainstatus: {name: 'Active', color: '#00f'}});
const answer = (ids, more = true) => ({data: {status: 200, host_list: ids.map(host), selected_host: host(1), has_more: more, next_before_id: ids.at(-1)}});
function selector(request) {
    const calls = [], messages = [], emitted = [];
    const source = factory('components/AdminHostSelector.vue', {a27e: {a: params => {calls.push(plain(params)); return request(params);}}});
    const component = source.default;
    const page = {$lang: {request_failed: 'Failed'}, $message: {error: m => messages.push(m)}, uid: 7, value: 1,
        $emit: (...args) => emitted.push(args), ...component.data()};
    Object.assign(page, Object.fromEntries(Object.entries(component.methods).map(([key, value]) => [key, value.bind(page)])));
    return {page, component, calls, messages, emitted, source, options: () => plain(component.computed.options.call(page))};
}

test('bounded selector and parent templates compile', () => {
    for (const file of ['components/AdminHostSelector.vue', 'views/CustomerProductInnerpage.vue']) {
        const sfc = parseComponent(readSource(path.join(__dirname, '../src', file)));
        assert.deepEqual(compile(sfc.template.content).errors, []);
    }
});

test('initial/current options are bounded, pages replace rather than append and choose emits once', async () => {
    const f = selector(async ({params}) => params.before_id ? answer([60,59,58], false) : answer(Array.from({length: 50}, (_,i)=>111-i)));
    await f.component.created.call(f.page);
    assert.equal(f.options().length, 51);
    assert.equal(f.options()[0].id, 1);
    assert.deepEqual(f.calls[0].params, {selector: 1, uid: 7, hid: 1, keywords: ''});
    await f.page.more();
    assert.deepEqual(f.options().map(h=>h.id), [1,60,59,58]);
    assert.equal(f.calls[1].params.before_id, 62);
    await f.page.previous();
    assert.equal(f.options().length, 51);
    f.page.choose(1);assert.deepEqual(f.emitted, []);
    f.page.choose(100);assert.deepEqual(f.emitted, [['input',100],['change',100]]);
});

test('late searches and responses after destroy cannot overwrite current rows', async () => {
    const pending = [];
    const f = selector(() => new Promise(resolve => pending.push(resolve)));
    const old = f.page.search(' old '), current = f.page.search('new');
    pending[1](answer([3], false));await current;
    pending[0](answer([2], false));await old;
    assert.deepEqual(f.options().map(h=>h.id), [1,3]);
    const last = f.page.search('gone');
    f.component.beforeDestroy.call(f.page);
    pending[2](answer([4], false));await last;
    assert.deepEqual(f.options().map(h=>h.id), [1]);
});

test('page failures keep the current cursor and double clicks cannot send duplicate page requests', async () => {
    let release;
    const f = selector(async ({params}) => params.before_id ? new Promise(resolve=>{release=resolve;}) : answer([100,99]));
    await f.component.created.call(f.page);
    const loading = f.page.more();f.page.more();assert.equal(f.calls.length, 2);
    release({data: {status:400,msg:'Page failed'}});await loading;
    assert.deepEqual(f.options().map(h=>h.id),[1,100,99]);
    assert.equal(f.page.cursors.length,1);assert.equal(f.page.loading,false);
    assert.deepEqual(f.messages,['Page failed']);
});

function detailFixture(services = {}) {
    const timeouts = new Map(), intervals = new Map();let id = 0;
    const timers = {setTimeout: callback=>{timeouts.set(++id,callback);return id;}, clearTimeout: key=>timeouts.delete(key),
        setInterval: callback=>{intervals.set(++id,callback);return id;}, clearInterval: key=>intervals.delete(key)};
    const lifecycle = factory('components/AdminHostSelector.vue', {}, timers).pageLifecycle;
    const component = factory('views/CustomerProductInnerpage.script.js', {'admin-host-selector':{pageLifecycle:lifecycle}, '7ce2':(original, patch)=>({...original,...patch}), ...services}, timers).a;
    const routes = [], messages = [];
    const page = {$route:{query:{id:'7',hid:'1'}},$lang:{request_failed:'Failed',unknown:'Unknown'},$message:{error:msg=>messages.push(msg)},$router:{push: route=>routes.push(plain(route))}};
    Object.assign(page,component.data.call(page));
    for (const methods of [lifecycle.methods,component.methods]) Object.assign(page,Object.fromEntries(Object.entries(methods).map(([key, fn])=>[key,fn.bind(page)])));
    lifecycle.created.call(page);
    return {page, component, lifecycle, routes, messages, timeouts, intervals};
}

test('host switch delegates initialization to the newly mounted route', () => {
    const f = detailFixture();let data=0,tickets=0;
    f.page.getData = ()=>data++;f.page.getTicketData=()=>tickets++;
    f.page.hid=2;f.page.proSelectChange();
    assert.equal(data,0);assert.equal(tickets,0);
    assert.equal(f.routes.length,1);assert.deepEqual(f.routes[0].query,{id:7,hid:2});
});

test('destroy cancels all intervals and delayed starts, late responses cannot restart polling', async () => {
    let finish, calls=0;
    const f = detailFixture({be12:{i: ()=>{calls++;return new Promise(resolve=>{finish=resolve;});}}});
    f.page.loopStatus();f.page.timerSet();f.page.getPowerStatusCycle();
    assert.equal(f.intervals.size,3);
    f.page.getPowerStatusCycle();assert.equal(f.intervals.size,3);
    const poll = [...f.intervals.values()].at(-1);const pending = poll();await tick();
    f.page.scheduleHostAction(()=>f.page.getPowerStatusCycle(),2000);assert.equal(f.timeouts.size,1);
    f.lifecycle.beforeDestroy.call(f.page);
    assert.equal(f.intervals.size,0);assert.equal(f.timeouts.size,0);
    finish({data:{status:200,data:{status:'process'}}});await pending;
    f.page.getPowerStatusCycle();f.page.timerSet();f.page.loopStatus();
    assert.equal(f.intervals.size,0);assert.equal(calls,1);
    assert.notEqual(f.page.powerStatus,'process');
});

test('detail responses after a host switch or destroy cannot apply data or start timers', async () => {
    for (const destroy of [true, false]) {
        let finish;
        const f = detailFixture({'6e81':{e:()=>new Promise(resolve=>{finish=resolve;})}});
        const pending = f.page.getData();await tick();
        if (destroy) f.lifecycle.beforeDestroy.call(f.page);
        else f.page.hid = 2;
        finish({data:{status:200}});await pending;
        assert.equal(f.intervals.size,0);
    }
});

test('an earlier power poll cannot stop or overwrite a restarted polling cycle', async () => {
    let finish;
    const f = detailFixture({be12:{i:()=>new Promise(resolve=>{finish=resolve;})}});
    f.page.getPowerStatusCycle();
    const old = [...f.intervals.values()][0]();await tick();
    f.page.getPowerStatusCycle();
    finish({data:{status:200,data:{status:'on'}}});await old;
    assert.equal(f.intervals.size,1);
    assert.notEqual(f.page.powerStatus,'on');
});

test('route cancellation clears the actual store array', () => {
    let store;
    const Vue = {use(){},observable:value=>value};
    factory('store.js', {'2b0e':{default:Vue},'2f62':{a:{Store:class{constructor(options){store=options;}}}}});
    let calls=0;const state={cancelTokenArr:[()=>calls++,()=>calls++]};
    store.mutations.clearToken(state);store.mutations.clearToken(state);
    assert.equal(calls,2);assert.equal(state.cancelTokenArr.length,0);
});

test('customer resize listener is removed without overwriting the layout handler', () => {
    const listeners=new Set();const layout=()=>{};
    const window={zjmf_cw_lang:{},onresize:layout,addEventListener:(name,fn)=>listeners.add(fn),removeEventListener:(name,fn)=>listeners.delete(fn)};
    const component=factory('views/CustomerView.vue',{}, {window,document:{body:{clientWidth:1440,clientHeight:900}}}).default;
    const page={getCustomerInfo(){},calcWidth(){}};
    component.mounted.call(page);assert.equal(listeners.size,1);assert.equal(window.onresize,layout);
    component.beforeDestroy.call(page);assert.equal(listeners.size,0);assert.equal(window.onresize,layout);
});
