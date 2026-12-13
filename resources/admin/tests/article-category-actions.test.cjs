const assert = require('node:assert/strict');
const {readFileSync} = require('node:fs');
const path = require('node:path');
const {test} = require('node:test');
const vm = require('node:vm');

const origin = 'https://example.test';
const response = (status, msg, data) => ({data: {status, msg, data}});
const tick = () => new Promise(resolve => setImmediate(resolve));

function deferred() {
    let resolve;
    const promise = new Promise(done => { resolve = done; });
    return {promise, resolve};
}

function mount(name, api) {
    const source = readFileSync(path.join(__dirname, `../src/views/${name}Category.vue`), 'utf8');
    assert.doesNotMatch(source, /regeneratorRuntime|a\("(?:96cf|1da1)"\)/);
    const script = source.split('<script>')[1].split('</script>')[0].replace('export default ', '');
    const factory = vm.runInNewContext(`(${script})`, {
        __adminRender0() {}, __adminStaticRenderFns0: [],
        window: {location: {origin}, zjmf_cw_lang: {}}, localStorage: {getItem: () => '25'},
    });
    const modules = {'94ca2': api, '2877': {a: component => ({exports: component})},
        '4de4': {}, a9e3: {}, ac1f: {}, '841c': {}};
    const imports = id => {
        assert.ok(Object.hasOwn(modules, id), `Unexpected module ${id}`);
        return modules[id];
    };
    imports.r = () => {};
    const exports = {};
    factory({}, exports, imports);

    const events = [];
    let validate;
    const page = {
        $lang: {delete_classify_confirm: 'delete?', hint: 'hint', confirm: 'yes', cancel: 'no'},
        $refs: {elForm: {validate(callback) {
            validate = callback;
            events.push('validate');
            return 'form return';
        }, clearValidate: (...args) => events.push(['clear', ...args])}},
        $message: {success: msg => events.push(['success', msg]), error: msg => events.push(['error', msg])},
        $emit: (...args) => events.push(args),
    };
    const component = exports.default;
    Object.assign(page, component.data.call(page), component.methods);
    return {page, events, validate: valid => validate(valid)};
}

for (const [name, parentId, route] of [['Help', 2, 'knowledgebase'], ['News', 1, 'news']]) {
    const help = name === 'Help';
    const row = {id: 7, parent_id: parentId, title: 'Category', alias: 'category', hidden: 1};

    test(`${name} category list and alias checks preserve payloads and loading`, async () => {
        const list = deferred();
        const requests = [];
        const api = {
            h: search => { requests.push({...search}); return list.promise; },
            c: params => { requests.push({...params}); return response(200, '', 1); },
        };
        const {page, events} = mount(name, api);
        const getData = page.getData.bind(page);
        const pending = page.getData();
        assert.equal(page.tableLoading, true);
        assert.deepEqual(requests, [{page: 1, limit: 25, parent_id: parentId}]);
        list.resolve(response(200, '', {list: [row, {...row, parent_id: String(parentId)}], meta: {total: 9}}));
        await pending;
        assert.deepEqual([...page.tableData], [row]);
        assert.equal(page.total, 9);
        assert.equal(page.tableLoading, false);

        page.search.page = 3;
        page.getData = () => { events.push(page.search.page); return new Promise(() => {}); };
        assert.equal(await page.handleCurrentChange(9), undefined);
        assert.equal(await page.handleSizeChange(100), undefined);
        assert.deepEqual(events, [3, 1]);

        await page.toAdd();
        assert.equal(page.originUrl, `${origin}/${route}/`);
        await page.bmVerify();
        assert.equal(requests.length, 1);
        page.formData.alias = 'new';
        await page.bmVerify();
        assert.deepEqual(requests.at(-1), {alias: 'new'});
        await page.editCategory(row);
        const checking = page.bmVerify();
        assert.equal(page.bmVerifyLoding, true);
        await checking;
        assert.deepEqual(requests.at(-1), {alias: 'category', id: 7});
        assert.equal(page.isUsed, 1);
        assert.equal(page.bmVerifyLoding, false);

        api.h = () => response(400, 'list failed');
        await getData();
        assert.deepEqual(events.at(-1), ['error', 'list failed']);
        assert.equal(page.tableLoading, false);
        api.c = () => response(400, 'invalid alias');
        await page.bmVerify();
        assert.deepEqual(events.at(-1), ['error', 'invalid alias']);
        assert.equal(page.bmVerifyLoding, false);
        const offline = new Error('offline');
        api.h = api.c = () => Promise.reject(offline);
        const failed = mount(name, api).page;
        failed.formData.alias = 'new';
        await assert.rejects(failed.getData(), error => error === offline);
        await assert.rejects(failed.bmVerify(), error => error === offline);
        assert.equal(failed.tableLoading, true);
        assert.equal(failed.bmVerifyLoding, true);
        page.onClose('elForm');
        assert.deepEqual(events.at(-1), help ? ['clear'] : ['clear', 'title']);
        assert.equal(page.formData.alias, help ? '' : 'category');
        assert.equal(page.isUsed, help ? null : 1);
    });

    test(`${name} category save keeps validation, refresh and dialog timing`, async () => {
        const save = deferred();
        const api = {a: form => {
            assert.equal(form, page.formData);
            events.push('save');
            return save.promise;
        }};
        const {page, events, validate} = mount(name, api);
        page.getData = () => {
            events.push(['refresh', page.isAdd, page.btnLoading, page.dialogVisible]);
            return new Promise(() => {});
        };
        assert.equal(page.handelConfirm(), undefined);
        assert.deepEqual(events, []);
        await page.toAdd();
        assert.equal(page.handelConfirm(), undefined);
        assert.equal(await validate(false), undefined);
        assert.deepEqual(events, ['validate']);
        const saving = validate(true);
        assert.deepEqual(events, ['validate', 'save']);
        assert.equal(page.btnLoading, true);
        save.resolve(response(200, 'saved'));
        assert.equal(await saving, undefined);
        assert.deepEqual(events.slice(2), [
            ['success', 'saved'], ['refresh', true, true, true], ...(help ? [['update:visible', false]] : []),
        ]);
        assert.deepEqual([page.isAdd, page.btnLoading, page.dialogVisible], [false, false, false]);

        await page.editCategory(row);
        api.a = () => response(400, 'denied');
        assert.equal(page.handelConfirm(), undefined);
        await validate(true);
        assert.deepEqual(events.slice(help ? -3 : -2), [
            'validate', ['error', 'denied'], ...(help ? [['update:visible', false]] : []),
        ]);
        assert.deepEqual([page.isEdit, page.btnLoading, page.dialogVisible], [true, false, false]);

        await page.editCategory(row);
        api.a = () => response(200, 'edited');
        page.handelConfirm();
        await validate(true);
        assert.deepEqual([page.isEdit, page.btnLoading, page.dialogVisible], [false, false, false]);

        await page.editCategory(row);
        const offline = new Error('offline');
        api.a = () => Promise.reject(offline);
        page.handelConfirm();
        await assert.rejects(validate(true), error => error === offline);
        assert.equal(events.at(-1), 'validate');
        assert.deepEqual([page.isEdit, page.btnLoading, page.dialogVisible], [true, true, true]);
    });

    test(`${name} category delete waits for confirmation and refreshes after success`, async () => {
        const deletion = deferred();
        const confirmation = deferred();
        const {page, events} = mount(name, {d: id => { events.push(['delete', id]); return deletion.promise; }});
        page.$confirm = (message, title, options) => {
            assert.deepEqual([message, title, {...options}], ['delete?', 'hint', {
                confirmButtonText: 'yes', cancelButtonText: 'no', type: 'warning',
            }]);
            return confirmation.promise;
        };
        page.getData = () => events.push('refresh');
        assert.equal(page.delCategory(row), undefined);
        assert.deepEqual(events, []);
        confirmation.resolve();
        await tick();
        assert.deepEqual(events, [['delete', 7]]);
        deletion.resolve(response(200, 'deleted'));
        await tick();
        assert.deepEqual(events.slice(1), [['success', 'deleted'], 'refresh']);
        page.$confirm = () => Promise.reject('cancel');
        assert.equal(page.delCategory(row), undefined);
        await tick();
        assert.equal(events.length, 3);
    });
}
