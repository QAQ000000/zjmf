'use strict';

const assert = require('node:assert/strict');
const {readFileSync} = require('node:fs');
const path = require('node:path');
const {test} = require('node:test');
const vm = require('node:vm');

function response(status, data, msg) {
    return {data: {status, data, msg}};
}

function editor(view, id, api, schedule = () => {}) {
    const source = readFileSync(path.join(__dirname, '../src/views', `${view}.vue`), 'utf8');
    const script = source.match(/<script>([\s\S]*?)<\/script>/)[1];
    const factory = vm.runInNewContext(`(${script.replace('export default ', '')})`, {
        window: {zjmf_cw_lang: {}, document: {body: {clientWidth: 1024}}},
        __adminRender0: null,
        __adminStaticRenderFns0: [],
        setTimeout: schedule,
    });

    const modules = {
        '94ca2': api,
        '2877': {a: options => ({exports: options})},
        '5530': {a: (target, source) => ({...target, ...source})},
        a4d3: {}, e01a: {}, '4de4': {}, a9e3: {},
    };
    const load = name => {
        assert.ok(Object.hasOwn(modules, name), `unexpected module ${name}`);
        return modules[name];
    };
    load.r = () => {};
    const exports = {};
    factory({}, exports, load);
    const component = exports.default;

    const events = [];
    let validate;
    const instance = {
        $route: {query: {id}},
        $lang: {},
        $message: {
            success: msg => events.push(['success', msg]),
            error: msg => events.push(['error', msg]),
        },
        $router: {push: route => events.push(['push', route.name])},
        $safeEditorHtml: html => `safe:${html}`,
        $refs: {elForm: {validate(callback) { validate = callback; }}},
    };
    Object.assign(instance, component.data.call(instance), component.methods);
    return {instance, events, created: component.created.bind(instance), validate: valid => validate(valid)};
}

for (const [view, categoryId, listRoute] of [['AddHelp', 2, 'helpList'], ['AddNews', 1, 'newsList']]) {
    test(`${view} starts categories immediately and loads detail after 500 ms while categories are pending`, async () => {
        const calls = [];
        const timers = [];
        const category = {id: categoryId, list: []};
        let resolveCategories;
        const api = {
            g() {
                calls.push('categories');
                return new Promise(resolve => { resolveCategories = resolve; });
            },
            async f(id) {
                calls.push(['detail', id]);
                return response(200, {
                    title: 'Article', parent_id: 7, push_time: 123, content: '<p>Body</p>',
                    hidden: '1', label: 'tag', description: 'Summary', seo_title: 'SEO title',
                    seo_description: null, keywords: 'keywords',
                });
            },
        };
        const {instance, created} = editor(view, '42', api, (callback, delay) => timers.push([callback, delay]));
        const {getCategory, getData} = instance;
        let loadingCategories;
        let loadingDetail;
        instance.getCategory = () => { loadingCategories = getCategory.call(instance); };
        instance.getData = () => { loadingDetail = getData.call(instance); };
        assert.equal(created(), undefined);
        assert.deepEqual(calls, ['categories']);
        assert.equal(timers.length, 1);
        const [[loadDetail, delay]] = timers;
        assert.equal(delay, 500);
        assert.equal(loadDetail(), undefined);
        assert.deepEqual(calls, ['categories', ['detail', 42]]);
        assert.equal(await loadingDetail, undefined);
        assert.deepEqual({...instance.formData}, {
            id: undefined, title: 'Article', parent_id: 7, push_time: 123000, content: 'safe:<p>Body</p>',
            hidden: '1', label: 'tag', description: 'Summary', seo_title: 'SEO title',
            seo_description: '', keywords: 'keywords',
        });
        resolveCategories(response(200, [{id: String(categoryId)}, {id: 0}, category]));
        assert.equal(await loadingCategories, undefined);
        assert.deepEqual([...instance.parent_idOptions], [category]);
    });

    test(`${view} preserves validation, payload identity, and save outcomes`, async () => {
        const failure = new Error('save rejected');
        let payload;
        let finishSave;
        const api = {b(data) {
            payload = data;
            return new Promise((resolve, reject) => { finishSave = {resolve, reject}; });
        }};
        const {instance, events, validate} = editor(view, '42', api);
        assert.equal(instance.submitForm(), undefined);
        assert.equal(await validate(false), false);
        assert.equal(payload, undefined);
        assert.equal(instance.formData.id, undefined);
        assert.equal(instance.btnLoading, false);

        Object.assign(instance.formData, {seo_title: 'Title', seo_description: 'Description', keywords: 'keywords'});
        const saving = validate(true);
        assert.equal(instance.btnLoading, true);
        assert.equal(payload === instance.formData, view === 'AddHelp');
        assert.equal(instance.formData.id, 42);
        assert.deepEqual({...payload}, {...instance.formData});
        assert.deepEqual(events, []);
        finishSave.resolve(response(200, null, 'saved'));
        assert.equal(await saving, undefined);
        assert.deepEqual(events, [['success', 'saved'], ['push', listRoute]]);
        assert.equal(instance.btnLoading, false);

        const fresh = editor(view, undefined, api);
        assert.equal(fresh.instance.submitForm(), undefined);
        const creating = fresh.validate(true);
        assert.equal(payload, fresh.instance.formData);
        assert.equal(payload.id, undefined);
        finishSave.resolve(response('200', null, 'failed'));
        assert.equal(await creating, undefined);
        assert.deepEqual(fresh.events, [['error', 'failed']]);
        assert.equal(fresh.instance.btnLoading, false);

        const rejected = fresh.validate(true);
        finishSave.reject(failure);
        await assert.rejects(rejected, error => error === failure);
        assert.equal(fresh.instance.btnLoading, true);
        assert.deepEqual(fresh.events, [['error', 'failed']]);
    });

    test(`${view} skips detail on create and preserves load errors and rejections`, async () => {
        const api = {g: () => response(500, null, 'categories failed')};
        const fresh = editor(view, undefined, api);
        assert.equal(await fresh.instance.getData(), undefined);
        api.f = () => response(500, null, 'detail failed');
        const {instance, events} = editor(view, '42', api);
        const options = instance.parent_idOptions;
        const form = {...instance.formData};
        assert.equal(await instance.getCategory(), undefined);
        assert.equal(await instance.getData(), undefined);
        assert.equal(instance.parent_idOptions, options);
        assert.deepEqual({...instance.formData}, form);
        assert.deepEqual(events, [['error', 'categories failed'], ['error', 'detail failed']]);

        const failure = new Error('load rejected');
        api.g = api.f = () => Promise.reject(failure);
        await assert.rejects(instance.getCategory(), error => error === failure);
        await assert.rejects(instance.getData(), error => error === failure);
        assert.equal(events.length, 2);
    });
}
