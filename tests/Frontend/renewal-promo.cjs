const assert = require('node:assert/strict');
const vm = require('node:vm');
const {chunkFile, readScript} = require('./support/admin-assets.cjs');

// Exercise the actual compiled form with local request stubs.
const modules = {};
const window = {document: {body: {clientWidth: 1280}}, zjmf_cw_lang: {},
    webpackJsonp: {push(chunk) { Object.assign(modules, chunk[1]); }}};
vm.runInNewContext(readScript(chunkFile('PromoCodeAdd~31ecd969')), {window});
let saved, error, existing;
const save = data => {
    saved = data.promotion_scope;
    return {data: {status: 200}};
};
function dependency(id) {
    if (id === '2877') return {a: options => ({exports: options})};
    if (id === 'f235') return {b: save, e: save, d: () => ({data: {status: 200, promo_code: existing}})};
    return {};
}
dependency.r = () => {};
const result = {};
modules['5486']({}, result, dependency);
const component = result.default;
const form = {...component.data.call({$lang: {}}), ...component.methods,
    $refs: {elForm: {validate: callback => callback(true)}}, $route: {query: {}}, $router: {push() {}},
    $message: {error(message) {error = message;}, success() {}}};
(async () => {
    form.formData.type = 'fixed';
    form.submitForm();
    assert.equal(saved, 1);
    assert.equal(form.formData.is_discount, 1);
    form.scenes = [2];
    form.changeScenes(form.scenes);
    assert.equal(form.formData.is_discount, 0);
    form.formData.type = 'free';
    form.submitForm();
    assert.match(error, /续费/);
    assert.equal(saved, 1);
    form.formData.type = 'percent';
    form.submitForm();
    assert.equal(saved, 2);
    form.$route.query.id = 1;
    for (const [scope, expected] of [[undefined, [1, 4]], [2, [2]], ['7', [1, 2, 4]]]) {
        existing = {type: 'fixed', promotion_scope: scope, cycles: ''};
        await form.editInitData();
        assert.deepEqual([...form.scenes], expected);
        form.submitForm();
        assert.equal(saved, Number(scope ?? 5));
    }
    console.log('PASS compiled promotion form creates and edits purchase, renewal and upgrade scopes');
})().catch(err => { console.error(err); process.exitCode = 1; });
