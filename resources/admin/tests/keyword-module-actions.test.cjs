const assert = require('node:assert/strict');
const {readFileSync} = require('node:fs');
const path = require('node:path');
const {test} = require('node:test');
const vm = require('node:vm');

const response = (status, msg, data = {}) => ({data: {status, msg, data}});
const tick = () => new Promise(resolve => setImmediate(resolve));

function load(name, api, query = {}) {
    const source = readFileSync(path.join(__dirname, `../src/views/${name}.vue`), 'utf8');
    assert.doesNotMatch(source, /regeneratorRuntime|a\("(?:96cf|1da1)"\)/);
    const script = source.split('<script>')[1].split('</script>')[0].replace('export default ', '');
    const factory = vm.runInNewContext(`(${script})`, {
        __adminRender0() {}, __adminStaticRenderFns0: [],
    });
    const modules = {
        '5530': {a: (target, source) => Object.assign(target, source)},
        '26476': api,
        '2877': {a: component => ({exports: component})},
        '8d90': {}, '93aa': {}, '4160': {}, ac1f: {}, '1276': {}, '159b': {},
    };
    const imports = id => {
        assert.ok(Object.hasOwn(modules, id), `unexpected module ${id}`);
        return modules[id];
    };
    imports.r = () => {};
    const exports = {};
    factory({}, exports, imports);
    const events = [];
    let validate;
    const page = {
        $route: {query},
        $refs: {
            addForm: {validate(callback) { validate = callback; }},
            formData: {validate(callback) { validate = callback; }},
        },
        $lang: {hint: 'hint', confirm: 'confirm', cancel: 'cancel', will_delete_data: 'delete'},
        $message: {success: msg => events.push(['success', msg]), error: msg => events.push(['error', msg])},
        $router: {back: () => events.push('back')},
        $confirm: () => Promise.resolve(),
    };
    Object.assign(page, exports.default.data.call(page), exports.default.methods);
    return {page, events, validate};
}

test('keyword pages preserve async request payloads and responses', async () => {
    const calls = [];
    const api = {
        c: {
            setKeyWordsReq: async payload => { calls.push(['save', payload]); return response(200, 'saved'); },
            getKeyWordsListReq: async payload => { calls.push(['list', payload]); return response(200, '', {keyword_type: {general_execute: 'General'}}); },
            getKeyWordsDeatailsReq: async payload => { calls.push(['detail', payload]); return response(200, '', {title: 'edited', keyword: 'run', type: 'general_execute', matching_text: 'x', matching_text_preg: '', matching_reply: ''}); },
        },
    };
    const {page, events} = load('AddKeywords', api, {id: 7, isEdit: true});
    await page.getTableData();
    await page.getEditInfo();
    assert.equal(JSON.stringify(calls), JSON.stringify([['list', undefined], ['detail', {id: 7}]]));
    assert.equal(JSON.stringify(page.typeList), JSON.stringify([{label: 'General', value: 'general_execute'}]));
    page.$refs.addForm.validate = callback => { validate = callback; };
    let validate;
    page.saveKeywords();
    await validate(true);
    assert.equal(JSON.stringify(calls.at(-1)), JSON.stringify(['save', {...page.addForm, id: 7}]));
    assert.deepEqual(events, [['success', 'saved'], 'back']);
});

test('keyword list status and delete preserve confirmation timing', async () => {
    const calls = [];
    const api = {c: {
        changeKeywordsReq: async payload => { calls.push(['status', payload]); return response(200, 'changed'); },
        delKeyWordsReq: async payload => { calls.push(['delete', payload]); return response(200, 'deleted'); },
        getKeyWordsListReq: async payload => { calls.push(['list', payload]); return response(200, '', {list: [{id: 1}], total: 1}); },
    }};
    const {page, events} = load('KeyWords', api);
    page.$confirm = () => Promise.resolve();
    page.changeStatus({id: 2, status: 'off'});
    await tick();
    page.delBtn({id: 3});
    await tick();
    await tick();
    assert.equal(calls[0][0], 'status');
    assert.equal(JSON.stringify(calls[0][1]), JSON.stringify({id: 2, status: 'off'}));
    assert.equal(JSON.stringify(calls[1]), JSON.stringify(['delete', {id: 3}]));
    assert.equal(calls[2][0], 'list');
    assert.deepEqual(events, [['success', 'changed'], ['success', 'deleted']]);
});

test('functional module pages preserve list, detail and save behavior', async () => {
    const calls = [];
    const api = {c: {
        getSelectReq: async payload => { calls.push(['select', payload]); return response(200, '', [{name: 'demo', title: 'Demo'}]); },
        getDetailReq: async payload => { calls.push(['detail', payload]); return response(200, '', {assembly: 'a,b', param: [{keyword: 'p'}], keyword: 'demo', matching_text: 'x::y'}); },
        setDetailReq: async payload => { calls.push(['save', payload]); return response(200, 'saved'); },
        getModListReq: async payload => { calls.push(['modules', payload]); return response(200, '', {list: [{id: 1}], total: 1}); },
    }};
    const added = load('AddFunctionalModule', api);
    await added.page.getSelect();
    added.page.formData.func_name = 'demo';
    await added.page.getDetail();
    let validate;
    added.page.$refs.formData.validate = callback => { validate = callback; };
    added.page.submit();
    await validate(true);
    assert.equal(JSON.stringify(added.page.formData.details.assemblyArr), JSON.stringify(['a', 'b']));
    assert.equal(added.page.formData.details.paramArr.at(-1).type, '执行器');
    assert.equal(JSON.stringify(calls.slice(0, 3)), JSON.stringify([['select', {type: 'system'}], ['detail', {func_name: 'demo'}], ['save', {func_name: 'demo'}]]));
    const modules = load('FunctionalModule', api);
    await modules.page.getSystemTableData();
    modules.page.activeName = 'custom';
    await modules.page.getCustomTableData();
    assert.deepEqual(calls.at(-2)[1].type, 'system');
    assert.deepEqual(calls.at(-1)[1].type, 'developer');
});
