'use strict';

const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const {test} = require('node:test');
const vm = require('node:vm');

const reply = (status, data, msg = 'saved') => ({data: {status, data, msg}});
const pending = () => new Promise(() => {});
const plain = value => JSON.parse(JSON.stringify(value));

function mount(view, modules, dependencyOrder) {
    const source = fs.readFileSync(path.join(__dirname, '../src/views', `${view}.vue`), 'utf8');
    const script = source.match(/<script>([\s\S]*?)<\/script>/)[1];
    assert.doesNotMatch(script, /regeneratorRuntime/);
    const events = [];
    const factory = vm.runInNewContext(`(${script.replace('export default ', '')})`, {
        __adminRender0() {}, __adminStaticRenderFns0: [],
        __adminRender1() {}, __adminStaticRenderFns1: [],
        window: {zjmf_cw_lang: {}, document: {body: {clientWidth: 1440}}},
        localStorage: {setItem: (key, value) => events.push(['storage', key, String(value)])},
    });
    const importsSeen = [];
    const imports = id => {
        importsSeen.push(id);
        return id === '2877' ? {a: component => ({exports: component})} : modules[id] ?? {};
    };
    imports.r = () => {};
    const exports = {};
    factory({}, exports, imports);
    assert.deepEqual(importsSeen, dependencyOrder);
    const message = ({type, message}) => events.push([type, message]);
    message.error = text => events.push(['error', text]);
    message.success = text => events.push(['success', text]);
    function createPage(component) {
        const page = {
            $route: {query: {id: '42'}}, $refs: {}, $message: message,
            $lang: {causal_configuration_item_tips_text: 'same option'},
            $set: (object, key, value) => { object[key] = value; },
            $qs: {stringify: JSON.stringify},
            $forceUpdate: () => events.push(['force update']),
        };
        return Object.assign(page, component.data.call(page), component.methods);
    }
    const component = exports.default;
    return {page: createPage(component), events, createPage, component};
}

function captureValidation(page, name, submit = 'submitForm') {
    let validate;
    page.$refs[name] = {validate: callback => { validate = callback; return 'validator return'; }};
    assert.equal(page[submit](), undefined);
    return valid => validate.call({}, valid);
}

const baseDependencies = ['a494', '4de4', 'ce3c', 'e914', '2877', '38b6'];
const seniorDependencies = ['4de4', '4160', 'caad', '45fc', 'a434', 'a9e3', '2532', '9911', '159b', 'f421', '019f3', '7ce4', '2877'];

test('BaseInfo official loads storage and saves in validation, refresh and dispatch order', async () => {
    const config = {per_page_limit: 50, main_tenance_mode_message: 'old', main_tenance_mode_url: '/old'};
    const offline = new Error('offline');
    let load = reply(200, {config_value: config});
    let save = () => reply(200);
    const {page, events} = mount('BaseInfo', {a494: {
        f() { assert.equal(this, undefined); return load; },
        r(form) {
            assert.equal(this, undefined);
            assert.equal(form, config);
            assert.equal(page.btnLoading, true);
            assert.deepEqual(form, {per_page_limit: 50, main_tenance_mode: '0',
                main_tenance_mode_message: undefined, main_tenance_mode_url: undefined});
            events.push(['save']);
            return save();
        },
    }}, baseDependencies);
    assert.equal(await page.getData(), undefined);
    assert.equal(page.generalFormData, config);
    assert.deepEqual(events.splice(0), [['storage', 'common', JSON.stringify(config)], ['storage', 'limit', '50']]);
    load = reply(400);
    assert.equal(await page.getData(), false);
    assert.equal(page.generalFormData, config);
    const validate = captureValidation(page, 'generalForm', 'submitOfficial');
    assert.equal(await validate(false), false);
    assert.deepEqual(events, []);
    page.getData = () => { events.push(['refresh', page.btnLoading]); return pending(); };
    page.$store = {dispatch(action, form) { events.push([action, form, page.btnLoading]); return pending(); }};
    assert.equal(await validate(true), undefined);
    assert.deepEqual(events.splice(0), [['save'], ['success', 'saved'], ['refresh', true], ['addCommon', config, true]]);
    assert.equal(page.btnLoading, false);
    save = () => reply(400, undefined, 'invalid');
    assert.equal(await validate(true), undefined);
    assert.deepEqual(events.splice(0), [['save'], ['error', 'invalid']]);
    save = () => Promise.reject(offline);
    await assert.rejects(validate(true), error => error === offline);
    assert.equal(page.btnLoading, true);
});

test('BaseInfo member loads login options, swallows login failures and starts both saves immediately', async () => {
    let login = () => reply(200, {templates: ['default'], allow_new_login_template: ['', 'default', 0, 'alt']});
    let resolveBaseSave;
    const {createPage, component, events} = mount('BaseInfo', {ce3c: {
        d() { assert.equal(this, undefined); return login(); },
        h(form) { events.push(['login', plain(form)]); return pending(); },
        f(form) {
            assert.equal(form, member.baseForm);
            assert.equal(member.btnLoading, true);
            events.push(['base']);
            return new Promise(resolve => { resolveBaseSave = resolve; });
        },
    }}, baseDependencies);
    const member = createPage(component.components.MenberBaseInfo);
    assert.equal(await member.getLoginConfig(), undefined);
    assert.deepEqual(plain(member.templates), ['default']);
    assert.deepEqual(plain(member.baseForm.allow_new_login_template), ['default', 'alt']);
    login = () => Promise.reject(new Error('offline'));
    assert.equal(await member.getLoginConfig(), undefined);
    login = () => reply(500, {templates: ['new']});
    assert.equal(await member.getLoginConfig(), undefined);
    assert.deepEqual(plain(member.templates), ['new']);
    assert.deepEqual(plain(member.baseForm.allow_new_login_template), ['default', 'alt']);
    member.getData = () => events.push(['refresh', member.btnLoading]);
    assert.equal(member.submitForm(), undefined);
    assert.deepEqual(events.splice(0), [['login', {allow_new_login_template: ['default', 'alt']}], ['base']]);
    resolveBaseSave(reply(200));
    await Promise.resolve();
    assert.deepEqual(events, [['success', 'saved'], ['refresh', true]]);
    assert.equal(member.btnLoading, false);
});

for (const fixture of [
    {
        view: 'Local', load: 'h', save: 't', form: 'generalLocalForm', dependencies: ['a9e3', 'a494', '2877'],
        payload: {date_format_option: Object.assign(Object.create({legacy: 'Legacy'}), {iso: 'ISO'}),
            client_date_format_option: {short: 'Short'}, language_option: {en: 'English'},
            default_country_option: [{value: 12}], config_value: {default_country: '12'}},
        expected: {date_formatOptions: [{value: 'iso', label: 'ISO'}, {value: 'legacy', label: 'Legacy'}],
            client_date_formatOptions: [{value: 'short', label: 'Short'}],
            languageOptions: [{value: 'en', label: 'English'}], default_countryOptions: [{value: 12}],
            generalLocalFormData: {default_country: 12}},
        loading: true, failure: undefined,
    },
    {
        view: 'Other', load: 'j', save: 'v', form: 'generalOtherForm', dependencies: ['a494', '2877'],
        payload: {clients_profoptional_list: {phone: 'Phone'}, clients_profuneditable_list: {name: 'Name'},
            config_value: {clients_profoptional_checked: ['phone'], clients_profuneditable_checked: ['name']}},
        expected: {clients_profoptionalOptions: [{value: 'phone', label: 'Phone'}],
            clients_profuneditableOptions: [{value: 'name', label: 'Name'}], generalOtherFormData: {
                clients_profoptional_checked: ['phone'], clients_profuneditable_checked: ['name'],
                clients_profoptional: ['phone'], clients_profuneditable: ['name'],
            }},
        loading: undefined, failure: false,
    },
]) {
    test(`${fixture.view} loads options and preserves validation, save return values and errors`, async () => {
        const offline = new Error('offline');
        let status = 200;
        let save = () => reply(200);
        const {page, events} = mount(fixture.view, {a494: {
            [fixture.load]() { assert.equal(this, undefined); return reply(status, fixture.payload); },
            [fixture.save](form) {
                assert.equal(this, undefined);
                assert.equal(form, fixture.payload.config_value);
                assert.equal(page.btnLoading, fixture.loading);
                events.push(['save']);
                return save();
            },
        }}, fixture.dependencies);
        assert.equal(await page.getData(), undefined);
        for (const [key, expected] of Object.entries(fixture.expected)) assert.deepEqual(plain(page[key]), expected);
        assert.equal(page[fixture.form + 'Data'], fixture.payload.config_value);
        status = 400;
        assert.equal(await page.getData(), false);
        const validate = captureValidation(page, fixture.form);
        assert.equal(await validate(false), false);
        assert.deepEqual(events, []);
        page.getData = () => { events.push(['refresh', page.btnLoading]); return pending(); };
        assert.equal(await validate(true), undefined);
        assert.deepEqual(events.splice(0), [['save'], ['success', 'saved'], ['refresh', fixture.loading]]);
        assert.equal(page.btnLoading, fixture.loading && false);
        save = () => reply(400, undefined, 'invalid');
        assert.equal(await validate(true), fixture.failure);
        assert.deepEqual(events.splice(0), [['save'], ['error', 'invalid']]);
        assert.equal(page.btnLoading, fixture.loading && false);
        save = () => Promise.reject(offline);
        await assert.rejects(validate(true), error => error === offline);
        assert.equal(page.btnLoading, fixture.loading);
    });
}

const quantities = (qty_minimum, qty_maximum) => ({qty_minimum, qty_maximum});
const quantityOption = (id, min, max) => ({id, option_value: [min, max]});

test('SeniorConfig loads nested selections and preserves local and remote removal order', async () => {
    const result = {id: 8, config_id: 2, sub_id: {9: quantities('0', '0')}};
    const link = {id: 7, config_id: 1, sub_id: {3: quantities('2', '5')}, result: [result]};
    const options = [{id: 1, option_type: 4, sub_options: [{id: 3}]}, {id: 2, option_type: 1}];
    const data = {link: [link], options};
    const offline = new Error('offline');
    let response = () => reply(200, data);
    let removeResult = () => reply(200);
    const {page, events} = mount('SeniorConfig', {f421: {
        e(request) {
            assert.equal(this, undefined);
            assert.deepEqual(plain(request), {pid: '42'});
            assert.equal(page.pageLoading, true);
            return response();
        },
        j(request) {
            assert.deepEqual(plain(request), {id: 7});
            assert.equal(link.btnLoading, true);
            events.push(['remove link']);
            return reply(200);
        },
        n(request) {
            assert.deepEqual(plain(request), {id: 8});
            assert.equal(result.btnLoading, true);
            events.push(['remove result']);
            return removeResult();
        },
    }, '019f3': {a: structuredClone}}, seniorDependencies);
    assert.equal(await page.getData(), undefined);
    assert.equal(page.pageLoading, false);
    assert.equal(page.pageData, data);
    assert.deepEqual(plain(link.selecetedSubIds), [3]);
    assert.deepEqual(plain(result.selecetedSubIds), [9]);
    assert.deepEqual(link.selectedOption.sub_options[0], {id: 3, option_value: [2, 5], minInput: 2, maxInput: 5});
    assert.deepEqual(result.selectedOption, options[1]);
    response = () => reply(400);
    assert.equal(await page.getData(), false);
    assert.equal(page.pageLoading, false);
    response = () => Promise.reject(offline);
    await assert.rejects(page.getData(), error => error === offline);
    assert.equal(page.pageLoading, true);
    page.getData = () => { events.push(['refresh']); return pending(); };
    const add = page.resultAdd(link, 0);
    assert.equal(typeof add.then, 'function');
    assert.equal(link.result.length, 2);
    assert.equal(await add, undefined);
    assert.equal(await page.resultRemove(link, link.result[1], 1), undefined);
    data.link.push({});
    assert.equal(await page.linkRemove(data.link[1], 1), undefined);
    assert.deepEqual(data.link, [link]);
    assert.deepEqual(link.result, [result]);
    assert.deepEqual(events, []);
    assert.equal(await page.linkRemove(link, 0), undefined);
    assert.equal(link.btnLoading, false);
    assert.deepEqual(events.splice(0), [['force update'], ['remove link'], ['success', 'saved'], ['refresh']]);
    assert.equal(await page.resultRemove(link, result, 0), undefined);
    assert.equal(result.btnLoading, false);
    assert.deepEqual(events.splice(0), [['force update'], ['remove result'], ['refresh'], ['success', 'saved']]);
    removeResult = () => reply(400, undefined, 'blocked');
    assert.equal(await page.resultRemove(link, result, 0), undefined);
    assert.equal(result.btnLoading, false);
    assert.deepEqual(events.splice(0), [['force update'], ['remove result'], ['error', 'blocked']]);
});

test('SeniorConfig preserves add and submit payloads, matching-option guard and save timing', async () => {
    const offline = new Error('offline');
    let save = () => reply(200);
    const {page, events} = mount('SeniorConfig', {f421: {
        b(payload) { assert.equal(this, undefined); assert.equal(page.btnLoading, true); events.push(['add', JSON.parse(payload)]); return save(); },
        d(payload) { assert.equal(this, undefined); assert.equal(page.btnLoading, true); events.push(['submit', JSON.parse(payload)]); return save(); },
    }}, seniorDependencies);
    const input = {
        result_new_cid: 10, result_new_relation: 'seq',
        resultaddselectedOption: {option_type: 4, sub_options: [quantityOption(2, 4, 7), quantityOption(3, 5, 9)]},
    };
    page.formData.new_cid = 11;
    page.formData.new_relation = 'neq';
    page.addselecetedSubIds = [1];
    page.addLinksResult = [input];
    page.getData = () => { events.push(['refresh', page.btnLoading]); return pending(); };
    const clear = page.clearFormData;
    page.clearFormData = function () { events.push(['clear', this.btnLoading]); clear.call(this); };
    assert.equal(await page.addConditon(), undefined);
    assert.deepEqual(events.splice(0), [['add', {config_id: 11, relation: 'neq', sub_id: [null, quantities(0, 0)],
        result: [{config_id: 10, relation: 'seq', sub_id: {3: quantities(5, 9)}}]}],
        ['refresh', false], ['clear', false], ['success', 'saved']]);
    assert.equal(page.formData.new_cid, '');
    page.formData.new_cid = 10;
    page.addLinksResult = [input];
    const existingResult = {id: 8, config_id: 1, relation: 'seq', selectedOption: {}, sub_id: {7: {}}};
    page.pageData.link = [{id: 1, config_id: 1, relation: 'neq',
        selectedOption: {option_type: 4, sub_options: [quantityOption(5, 1, 3)]},
        result: [existingResult, {config_id: 3, relation: 'seq', selectedOption: {}, sub_id: {6: {}}}]}, {}];
    assert.equal(await page.submit(), undefined);
    assert.deepEqual(events.splice(0), [['error', 'same option']]);
    page.formData.new_cid = 11;
    assert.equal(await page.submit(), undefined);
    assert.deepEqual(events.splice(0), [['error', 'same option']]);
    existingResult.config_id = 2;
    assert.equal(await page.submit(), undefined);
    assert.deepEqual(events.splice(0), [['submit', {
        link: [null, {config_id: 1, relation: 'neq', sub_id: {5: quantities(1, 3)},
            result: {8: {config_id: 2, relation: 'seq', sub_id: {7: quantities(0, 0)}}},
            new_result: {0: {config_id: 3, relation: 'seq', sub_id: {6: quantities(0, 0)}}}}],
        new_cid: 11, new_relation: '', new_subid: [],
        result: [{new_cid: 10, new_relation: 'seq', new_subid: {2: quantities(4, 7), 3: quantities(5, 9)}}],
    }], ['refresh', false], ['clear', false], ['success', 'saved']]);
    save = () => reply(400, undefined, 'invalid');
    assert.equal(await page.submit(), undefined);
    assert.deepEqual(events.slice(1), [['error', 'invalid']]);
    assert.equal(page.btnLoading, false);
    save = () => Promise.reject(offline);
    await assert.rejects(page.submit(), error => error === offline);
    assert.equal(page.btnLoading, true);
});
