const assert = require('node:assert/strict');
const path = require('node:path');
const {test} = require('node:test');
const vm = require('node:vm');
const {parseComponent} = require('vue-template-compiler');
const {readSource} = require('../tools/source-files.cjs');

const response = (status, data, msg) => ({data: {status, data, msg}});
const offline = new Error('offline');
const tick = () => new Promise(resolve => setImmediate(resolve));

function deferred() {
    let resolve;
    const promise = new Promise(done => { resolve = done; });
    return {promise, resolve};
}

function mount(view, api, query = {}) {
    const source = readSource(path.join(__dirname, '../src/views', `${view}.vue`));
    const script = parseComponent(source).script.content.replace('export default ', '');
    const factory = vm.runInNewContext(`(${script})`, {
        __adminRender0() {}, __adminStaticRenderFns0: [], window: {zjmf_cw_lang: {}},
        localStorage: {getItem: () => '25'},
    });
    const imports = id => {
        assert.ok(!['96cf', '1da1'].includes(id), `obsolete async import ${id}`);
        if (id === '2877') return {a: definition => ({exports: definition})};
        if (id === '94ca2' || id === '6671') return api;
    };
    imports.r = () => {};
    const exports = {};
    factory({}, exports, imports);

    const events = [];
    let validate;
    const page = {
        $route: {query}, $lang: {no_upload_file: 'missing upload'},
        $refs: {elForm: {validate: callback => { validate = callback; return callback; }}},
        $message: Object.fromEntries(['error', 'success', 'warning'].map(type => [type, text => events.push([type, text])])),
        $router: {push: ({name}) => { events.push(['route', name]); return deferred().promise; }},
        $store: {commit: (...args) => events.push(args)},
    };
    Object.assign(page, exports.default.data.call(page), exports.default.methods);
    return {page, events, validate: valid => validate(valid)};
}

for (const [view, type, order] of [['HelpList', 2, 'id'], ['NewsList', 1, 'push_time']]) {
    test(`${view} preserves request parameters, loading, and response handling`, async () => {
        const pending = deferred();
        const calls = [];
        let result = () => pending.promise;
        const {page, events} = mount(view, {i: (...args) => {
            assert.equal(page.tableLoading, true);
            calls.push(args);
            return result();
        }});
        const loading = page.getData();
        assert.deepEqual(calls, [[1, 25, type, order, 'desc']]);
        const list = [{id: 1}];
        pending.resolve(response(200, {list, count: 3}));
        assert.equal(await loading, undefined);
        assert.equal(page.tableData, list);
        assert.equal(page.total, 3);
        assert.equal(page.tableLoading, false);

        result = () => response(403, null, 'blocked');
        assert.equal(page.sortChange({prop: 'title', order: 'ascending'}), undefined);
        await tick();
        assert.deepEqual(calls[1], [1, 25, type, 'title', 'asc']);
        assert.deepEqual(events, [['error', 'blocked']]);
        assert.equal(page.tableData, list);
        assert.equal(page.tableLoading, false);

        result = () => Promise.reject(offline);
        await assert.rejects(page.getData(), error => error === offline);
        assert.equal(page.tableLoading, true);
    });
}

test('article deletion waits for confirmation and refreshes only after success', async () => {
    const confirmed = deferred();
    const deleting = deferred();
    const {page, events} = mount('HelpList', {e: id => { events.push(['delete', id]); return deleting.promise; }});
    page.getData = () => events.push(['refresh']);
    page.$confirm = () => Promise.reject('cancel');
    assert.equal(page.delNews({id: 1}), undefined);
    await tick();
    assert.deepEqual(events, []);

    page.$confirm = () => confirmed.promise;
    assert.equal(page.delNews({id: 2}), undefined);
    assert.deepEqual(events, []);
    confirmed.resolve();
    await tick();
    assert.deepEqual(events, [['delete', 2]]);
    deleting.resolve(response(200, null, 'deleted'));
    await tick();
    assert.deepEqual(events, [['delete', 2], ['success', 'deleted'], ['refresh']]);
});

test('file loading uses the requested ID and reads the edit mode after the response', async () => {
    const pending = deferred();
    const calls = [];
    let result = () => pending.promise;
    const query = {type: 'add'};
    const {page} = mount('File', {i: id => { calls.push(id); return result(); }}, query);
    const loading = page.getData();
    assert.deepEqual(calls, [0]);
    query.type = 'edit';
    const data = {file_info: {id: 7, url: '/file', location: 'saved.zip', locationname: 'file.zip', title: 'File'}};
    pending.resolve(response(200, data));
    assert.equal(await loading, undefined);
    assert.equal(page.pageData, data);
    assert.deepEqual([page.formData.id, page.formData.title, page.formData.uploadfile, page.formData.filenameUrl],
        [7, 'File', 'saved.zip', 'saved.zip']);
    assert.deepEqual({...page.fileList[0]}, {name: 'file.zip', url: '/file'});
    query.wid = 7;
    result = () => Promise.reject(offline);
    await assert.rejects(page.getData(), error => error === offline);
    assert.deepEqual(calls, [0, 7]);
});

test('file submission preserves validation, save payloads and side-effect order', async () => {
    const pending = deferred();
    const requests = [];
    let editResult = () => response(400, 'blocked');
    const {page, events, validate} = mount('File', {
        a: form => { requests.push(['add', {...form}]); return pending.promise; },
        e: form => { requests.push(['edit', {...form}]); return editResult(); },
    }, {type: 'add', id: 9});
    page.isAdd = true;
    assert.equal(page.submitForm(), undefined);
    assert.equal(page.rules.filename[0].required, false);
    assert.equal(page.rules.filenameUrl[0].required, false);
    assert.equal(await validate(false), false);
    assert.equal(await validate(true), false);
    assert.deepEqual(requests, []);
    assert.deepEqual(events.splice(0), [['warning', 'missing upload']]);

    Object.assign(page.formData, {filetype: 'remote', filenameUrl: '/remote/add.zip'});
    const saving = validate(true);
    assert.equal(requests[0][0], 'add');
    assert.equal(requests[0][1].filename, '/remote/add.zip');
    assert.equal(requests[0][1].cateid, 9);
    assert.equal(Object.hasOwn(requests[0][1], 'filenameUrl'), false);
    assert.deepEqual(events, []);
    pending.resolve(response(200, 'saved'));
    assert.equal(await saving, undefined);
    assert.deepEqual(events.splice(0), [['success', 'saved'], ['fileGroupId', 9], ['route', 'ServiceSupport'], ['setFileOp', 'add']]);

    Object.assign(page, {isAdd: false, isEdit: true, opType: 'edit'});
    Object.assign(page.formData, {filetype: 'manual', location: 'existing.zip', filenameUrl: 'unused'});
    assert.equal(await validate(true), undefined);
    assert.equal(requests[1][0], 'edit');
    assert.equal(requests[1][1].filename, 'existing.zip');
    assert.deepEqual(events.splice(0), [['error', 'blocked'], ['setFileOp', 'edit']]);

    page.showUpload = true;
    Object.assign(page.formData, {filetype: 'remote', filenameUrl: '/remote/edit.zip', locationname: 'old.zip'});
    editResult = () => Promise.reject(offline);
    await assert.rejects(validate(true), error => error === offline);
    const [, payload] = requests[2];
    assert.deepEqual([payload.uploadfile, payload.uploadfilename], ['/remote/edit.zip', 'edit.zip']);
    for (const key of ['url', 'location', 'locationname', 'filenameUrl']) assert.equal(Object.hasOwn(payload, key), false);
    assert.deepEqual(events, []);
});
