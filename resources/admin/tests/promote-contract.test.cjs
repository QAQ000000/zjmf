const assert = require('node:assert/strict');
const {readFileSync} = require('node:fs');
const path = require('node:path');
const {test} = require('node:test');
const vm = require('node:vm');
const {compile, parseComponent} = require('vue-template-compiler');

test('the legacy promotion page loads, edits, and posts current setting names and department IDs', async () => {
    const {script, template} = parseComponent(readFileSync(path.join(__dirname, '../src/views/Promote.vue'), 'utf8'));
    assert.deepEqual(compile(template.content).errors, []);
    for (const field of ['affiliate_bates', 'affiliate_withdraw', 'affiliate_url', 'affiliate_department']) {
        assert.ok(template.content.includes('v-model="generalPromoteFormData.' + field + '"'));
    }
    const factory = vm.runInNewContext('(' + script.content.replace('export default ', '') + ')', {
        __adminRender0() {}, __adminStaticRenderFns0: [],
    });
    const config = {
        affiliate_enabled: 1, affiliate_bates: '6.25', affiliate_withdraw: '20',
        affiliate_url: '/initial', affiliate_department: '7', affiliate_cookie: '30', affiliate_renew: '8',
    };
    let submitted;
    const api = {
        async k() {
            return {data: {status: 200, data: {
                config_value: config,
                department_list: [{id: '7', name: 'Support'}, {id: '8', name: 'Promotion'}],
            }}};
        },
        async w(data) {
            submitted = {...data};
            return {data: {status: 200, msg: 'Saved'}};
        },
    };
    const load = id => ({a494: api, 2877: {a: options => ({exports: options})}}[id] || {});
    load.r = () => {};
    const exports = {};
    factory({}, exports, load);
    const options = exports.default;
    let validation;
    const page = {
        ...options.data(), ...options.methods,
        $refs: {generalPromoteForm: {validate: callback => { validation = callback(true); }}},
        $message: {success() {}, error: message => assert.fail(message)},
    };
    await page.getData();
    assert.equal(page.formReady, true);
    assert.equal(page.generalPromoteFormData.affiliate_bates, 6.25);
    assert.equal(page.generalPromoteFormData.affiliate_withdraw, 20);
    assert.equal(page.generalPromoteFormData.affiliate_department, 7);
    assert.equal(page.affiliate_departmentOptions[1].id, 8);
    Object.assign(page.generalPromoteFormData, {affiliate_withdraw: 25, affiliate_department: 8, affiliate_url: '/changed'});
    page.submitForm();
    await validation;
    assert.equal(submitted.affiliate_withdraw, 25);
    assert.equal(submitted.affiliate_department, 8);
    assert.equal(submitted.affiliate_url, '/changed');
    assert.equal(submitted.affiliate_cookie, '30');
    assert.equal(submitted.affiliate_renew, '8');
    assert.equal(submitted.affiliate_percent, undefined);
});
