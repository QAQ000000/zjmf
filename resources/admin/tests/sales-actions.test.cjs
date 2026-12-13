const assert = require('node:assert/strict');
const {readFileSync} = require('node:fs');
const path = require('node:path');
const {setImmediate: flush} = require('node:timers/promises');
const {test} = require('node:test');
const vm = require('node:vm');

function loadSales(view, send, href = '/admin/') {
    const read = file => readFileSync(path.join(__dirname, '../src/views', file), 'utf8');
    const script = read(`${view}.vue`).match(/<script>([\s\S]*?)<\/script>/)[1]
        .replace(/\/\/ @include \.\/(\S+)/g, (_, file) => read(file));
    assert.doesNotMatch(script, /regeneratorRuntime|"96cf"|"1da1"/);
    const factory = vm.runInNewContext(`(${script.replace('export default ', '')})`, {
        __adminRender0() {}, __adminStaticRenderFns0: [],
        window: {zjmf_cw_lang: {}}, location: {href},
    });
    const requireModule = id => ({
        'a27e': {a: send}, '2877': {a: options => ({exports: options})},
    })[id] ?? {};
    requireModule.r = () => {};
    const exports = {};
    factory({}, exports, requireModule);
    return exports.default;
}

test('management preserves loading on rejection and its two admin pagination error paths', async () => {
    const failure = new Error('network');
    const errors = [];
    const {methods} = loadSales('SalesManagement', ({url, params}) => {
        if (url === 'salegroup') throw failure;
        assert.equal(url, 'sale/adminlist');
        assert.equal(params.limit, 25);
        return {data: {status: '200', msg: 'server error', count: params.page, list: []}};
    });
    const page = {currentPage03: 2, $lang: {something_error: 'page error'}, $message: {error: msg => errors.push(msg)}};
    const pending = methods.getData.call(page);
    assert.equal(page.tableLoading, true);
    await assert.rejects(pending, error => error === failure);
    assert.equal(page.tableLoading, true);
    assert.equal(await methods.handleSizeChange03.call(page, 25), undefined);
    assert.equal(page.total03, 2);
    assert.equal(await methods.currentChange03.call(page, 3), undefined);
    assert.equal(page.currentPage03, 3);
    assert.equal(page.total03, 2);
    assert.deepEqual(errors, ['server error', 'page error']);
});

test('group and ladder confirmation keep their selected mode, return values and refresh order', async () => {
    const events = [];
    const failure = new Error('save failed');
    const refresh = Promise.withResolvers();
    let validate;
    const form = {validate(callback) { validate = callback; return true; }};
    const {methods} = loadSales('SalesManagement', ({url, data}) => {
        events.push([url, {...data}]);
        if (url === 'sale/edit_saleladder') return Promise.reject(failure);
        if (url === 'sale/edit_salegrouppage') return {data: {status: 400, msg: 'unavailable'}};
        return {data: {status: 200, msg: 'saved'}};
    });
    const page = {
        isEdit: true, isAdd: true, isLadderAdd: true, isLadderEdit: true,
        formData: {renew_bates: '9', upgrade_bates: '8'}, ladderFormData: {turnover: 2},
        $refs: {elForm: form, elLadderForm: form, settingsForm: form},
        $message: {success: msg => events.push(msg), error: msg => events.push(msg)},
        getData() { events.push('groups'); return refresh.promise; },
        getLadder() { events.push('ladders'); return refresh.promise; },
        onClose() { events.push('close group'); },
        onLadderClose() { events.push('close ladder'); },
    };
    assert.equal(methods.submitForm.call(page), undefined);
    assert.equal(await validate(false), false);
    assert.equal(methods.handelConfirm.call(page), undefined);
    assert.equal(await validate(false), undefined);
    assert.deepEqual(events, []);
    page.isEdit = false;
    const saved = validate(true);
    assert.equal(page.btnLoading, true);
    assert.equal(await saved, undefined);
    assert.equal(page.btnLoading, false);
    assert.deepEqual(events.splice(0), [
        ['sale/edit_salegroup', {renew_bates: '', upgrade_bates: ''}],
        'groups', 'ladders', 'saved', 'close group',
    ]);
    assert.equal(methods.handelLadderConfirm.call(page), undefined);
    page.isLadderAdd = false;
    await validate(true);
    assert.deepEqual(events.splice(0), [
        ['sale/add_saleladder', {turnover: 2}], 'saved', 'ladders', 'close ladder',
    ]);
    methods.handelLadderConfirm.call(page);
    await assert.rejects(validate(true), error => error === failure);
    assert.equal(page.btnLoading, true);
    assert.equal(await methods.editRow.call(page, {id: 7}), false);
    assert.equal(page.dialogVis, true);
    assert.equal(await methods.addLadder.call(page), undefined);
    assert.equal(page.ladderVis, true);
    refresh.resolve();
});

test('group and ladder deletions keep independent confirmation and request timing', async () => {
    const group = Promise.withResolvers();
    const ladder = Promise.withResolvers();
    const deletion = Promise.withResolvers();
    const events = [];
    const {methods} = loadSales('SalesManagement', ({url, data}) => {
        events.push([url, data.id]);
        return deletion.promise;
    });
    const page = {
        $lang: {group_will_delete: 'group', ladder_will_delete: 'ladder', ladder_delete: 'deleted'},
        $confirm: message => (message === 'group' ? group : ladder).promise,
        $message: {success: msg => events.push(msg)},
        getLadder() { events.push('refresh'); },
    };
    assert.equal(methods.deleteRow.call(page, {id: 8}), undefined);
    assert.equal(methods.deleteRow02.call(page, {id: 9}), undefined);
    assert.deepEqual(events, []);
    ladder.resolve();
    group.reject('cancel');
    await flush();
    assert.deepEqual(events, [['sale/del_saleladder', 9]]);
    deletion.resolve({data: {status: 200}});
    await flush();
    assert.deepEqual(events, [['sale/del_saleladder', 9], 'deleted', 'refresh']);
});

test('statistics restores the URL after users load and starts all remaining queries concurrently', async () => {
    const users = Promise.withResolvers();
    const requests = Promise.withResolvers();
    const calls = [];
    const options = loadSales('SalesStatistics', config => {
        calls.push(config);
        return config.url === 'sale/sale_users' ? users.promise : requests.promise;
    }, '/admin/?searchObj=filters');
    const dates = ['10', '20'];
    const completions = [];
    const page = {
        getUser: options.methods.getUser,
        $arrangeUrl: value => {
            assert.equal(value, '=filters');
            return JSON.stringify({id: 7, timetype: 4, start_time: dates});
        },
        $urlUpdate() {}, $route: {query: {}}, obj: {}, ladder: {},
        $moment: date => ({format: () => date}), $message: {error() {}},
    };
    for (const name of ['getTopData', 'getTableData', 'getCharts', 'getTimetype']) {
        page[name] = (...args) => completions.push(options.methods[name].apply(page, args));
    }
    const started = options.created.call(page);
    assert.deepEqual(calls.map(call => call.url), ['sale/sale_users']);
    users.resolve({data: {is_sale: 0, list: [{id: 2}]}});
    assert.equal(await started, undefined);
    assert.deepEqual(calls.slice(1).map(call => call.url), [
        'sale/sale_statistics', 'sale/sale_records', 'sale/sale_statistics', 'sale/get_timetype',
    ]);
    assert.equal(page.id, 7);
    assert.deepEqual([...calls[1].params.start_time], dates);
    assert.deepEqual([...calls[2].data.start_time], [10, 20]);
    assert.deepEqual([...calls[3].params.start_time], [10, 20]);
    assert.deepEqual([...page.start_time], dates);
    assert.equal(page.tableLoading, true);
    requests.resolve({data: {status: 400}});
    await Promise.all(completions);
    assert.equal(page.tableLoading, false);
    assert.equal(page.tableDataReady, false);
    assert.equal(page.topDataReady, false);
});
