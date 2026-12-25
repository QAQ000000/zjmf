const assert = require('node:assert/strict');
const {readSource} = require('../tools/source-files.cjs');
const path = require('node:path');
const vm = require('node:vm');
const {test} = require('node:test');
const {parseComponent, compile, compileToFunctions} = require('vue-template-compiler');
const Vue = require('vue');
const qs = require('qs');
const asyncToGenerator = require('@babel/runtime/helpers/asyncToGenerator');
const regeneratorRuntime = require('regenerator-runtime');
const plain = value => JSON.parse(JSON.stringify(value));
const tick = () => new Promise(resolve => setImmediate(resolve));
const success = data => ({data: {status: 200, data}});
function load(file, services = {}) {
    const descriptor = parseComponent(readSource(path.join(__dirname, '../src', file)));
    const factory = vm.runInNewContext('(' + descriptor.script.content.replace('export default ', '') + ')', {
        __adminRender0() {}, __adminStaticRenderFns0: [], regeneratorRuntime,
        window: {zjmf_cw_lang: {}, document: {body: {clientWidth: 1440}}}, document: {body: {clientWidth: 1440}},
        localStorage: {getItem: () => null, setItem() {}, removeItem() {}}, sessionStorage: {getItem: () => null},
    });
    const imports = id => services[id] ?? {
        '2877': {a: component => ({exports: component})}, '1da1': {a: asyncToGenerator},
        '5530': {a: Object.assign}, '2909': {a: value => Array.from(value)},
    }[id] ?? {};
    imports.r = () => {};
    const exports = {};
    factory({}, exports, imports);
    return {exports, descriptor};
}
const publication = load('components/CatalogPublicationSettings.vue').exports;
function mount(file, services = {}) {
    const {exports, descriptor} = load(file, {'catalog-publication-settings': publication, ...services});
    const options = exports.default ?? exports.a;
    const message = () => {};
    message.error = assert.fail;message.warning = assert.fail;message.success = () => {};
    const page = {$lang: {}, $route: {query: {}}, $router: {push() {}}, $message: message, $qs: qs,
        $valIsNull: value => value == null || value === '',
        $set: (object, key, value) => {object[key] = value;},
        $refs: {addGroupFormRef: {validate: callback => callback(true), resetFields() {}, clearValidate() {}},
            editProductFormRef: {validate: callback => callback(true)}}};
    Object.assign(page, options.data.call(page));
    for (const [key, method] of Object.entries(options.methods)) page[key] = method.bind(page);
    return {page, options, descriptor};
}

test('publication defaults keep old reads closed for groups and inherited for products without mutating them', () => {
    assert.equal(publication.values(undefined).publish_mode, 'off');
    assert.equal(publication.values(null, 'product').publish_mode, 'inherit');
    const input = {seo_title: '', seo_description: '', unrelated: 'leave alone'};
    const values = publication.values(input, 'product');
    assert.equal(values.seo_title, '');
    assert.equal(values.seo_description, '');
    assert.equal(Object.hasOwn(values, 'product_title_template'), false);
    assert.equal(input.unrelated, 'leave alone');
    assert.equal(publication.values().product_title_template, '{product_name} - {group_name} | {site_name}');
    assert.equal(publication.values().product_description_template, '{product_name}：{group_description}');
});

function findNode(nodes, predicate) {
    for (const node of nodes) {
        if (predicate(node)) return node;
        const child = findNode(node.children || [], predicate);
        if (child) return child;
    }
}

test('rendered shared controls emit nested edits, expose only supported modes and keep unknown variables for server validation', () => {
    const {descriptor} = load('components/CatalogPublicationSettings.vue');
    assert.deepEqual(compile(descriptor.template.content).errors, []);
    const rendered = compileToFunctions(descriptor.template.content);
    for (const entity of ['group', 'product']) {
        const input = {seo_title: 'Existing title', seo_description: 'Existing description'};
        const component = new Vue({...publication.default, ...rendered, propsData: {entity, value: input, recordId: 12}});
        const edits = [];
        component.$on('input', value => edits.push(plain(value)));
        const tree = component._render();
        const mode = findNode([tree], node => node.tag === 'el-radio-group');
        const labels = mode.children.filter(node => node.tag === 'el-radio').map(node => node.data.attrs.label);
        assert.deepEqual(labels, entity === 'group' ? ['off', 'on'] : ['inherit', 'off']);
        mode.data.on.input(entity === 'group' ? 'on' : 'off');
        assert.equal(edits[0].publish_mode, entity === 'group' ? 'on' : 'off');
        assert.equal(edits[0].seo_title, 'Existing title');
        const title = findNode([tree], node => node.tag === 'el-input' && node.data.attrs.value === 'Existing title');
        title.data.on.input('');
        assert.equal(edits[1].seo_title, '', 'clearing a title must reach the server as an explicit empty string');
        assert.equal(input.seo_title, 'Existing title');
        assert.equal(component.pageUrl, '/catalog/' + (entity === 'group' ? 'groups' : 'products') + '/12');
        if (entity === 'group') {
            const template = findNode([tree], node => node.tag === 'el-input' && node.data.attrs.value === publication.values().product_title_template);
            template.data.on.input('{unsupported_variable}');
            assert.equal(edits[2].product_title_template, '{unsupported_variable}');
        }
    }
});

const settings = () => ({...publication.values(), publish_mode: 'on', seo_title: 'Search title', content_markdown: '## FAQ\nDetails'});
test('the common group editor reads and submits publication while preserving custom fields and other settings', async () => {
    const saved = [];
    const {page} = mount('views/ProductServer.vue', {f421: {
        async w() {return success({productgroup: {id: 8, name: 'Group', tpl_type: 'default',
            publication: settings(), customfields: [{name: 'legacy', value: 'keep'}]}, firstGroups: [], cart_themes: []});},
        async p(value) {saved.push(plain(value));return success({});},
    }});
    page.addGroupForm.id = 8;page.createType = '1';
    await page.getGroupDialogData();
    assert.equal(page.addGroupForm.publication.publish_mode, 'on');
    page.addGroupForm.publication.publish_mode = 'off';
    page.getData = () => {};
    page.editGroupSubmit();await tick();
    assert.equal(saved[0].publication.publish_mode, 'off');
    assert.equal(saved[0].name, 'Group');
    assert.deepEqual(saved[0].customfields, [{name: 'legacy', value: 'keep'}]);
    page.addGroupClose();assert.equal(page.addGroupForm.publication, undefined);
});

test('legacy group edit reads publication and submits it with its original fields', async () => {
    const saved = [];
    const {page} = mount('views/AddProductGroup.vue', {f421: {
        async w() {return success({productgroup: {name: 'Legacy group', gid: 1, publication: settings(), alias: 'keep-alias',
                tpl_type: 'custom', order_frm_tpl: 'qrccart', customfields: [{name: 'existing', value: 'unchanged'}]},
            firstGroups: [], cart_themes: [], activeGatewayArr: {}, allgateways: []});},
        async p(value) {saved.push(plain(value));return success({});},
    }});
    page.id = 8;await page.getData();
    assert.equal(page.addGroupForm.publication.seo_title, 'Search title');
    page.addGroupForm.publication.seo_title = '';
    page.saveSubmit();await tick();
    assert.equal(saved[0].publication.seo_title, '');
    assert.equal(saved[0].name, 'Legacy group');
    assert.equal(saved[0].tpl_type, 'custom');
    assert.equal(saved[0].order_frm_tpl, 'qrccart');
    assert.equal(saved[0].alias, 'keep-alias');
    assert.deepEqual(saved[0].customfields, [{name: 'existing', value: 'unchanged'}]);
});

test('old group responses preserve omission until publication controls are edited', async () => {
    const saved = [];
    const {page} = mount('views/ProductServer.vue', {f421: {
        async w() {return success({productgroup: {id: 8, name: 'Group', tpl_type: 'default', customfields: []}, firstGroups: [], cart_themes: []});},
        async p(value) {saved.push(plain(value));return success({});},
    }});
    page.createType = '1';page.addGroupForm.id = 8;await page.getGroupDialogData();
    page.getData = () => {};page.editGroupSubmit();await tick();
    assert.equal(Object.hasOwn(saved[0], 'publication'), false);
});

test('product save serializes nested publication including explicit inheritance and cleared fields', async () => {
    const saved = [];
    const {page} = mount('components/EditProduct~ca2dc83e/de58.vue', {f421: {
        async q(value) {saved.push(qs.parse(value));return success({});},
    }});
    page.productId = 81;page.editProductFormData.pay_type = 'free';page.editProductFormData.name = 'Keep product';
    page.editProductFormData.description = '- CPU：**2 核**\n- [指南](/guide?a=1&b=2)';
    page.editProductFormData.publication = {...publication.values(null, 'product'), seo_title: '',
        seo_keywords: 'additional', content_markdown: 'Supplement'};
    page.getData = () => {};page.saveApi();await tick();
    assert.equal(saved[0].publication.publish_mode, 'inherit');
    assert.equal(saved[0].publication.seo_title, '');
    assert.equal(saved[0].publication.seo_keywords, 'additional');
    assert.equal(saved[0].name, 'Keep product');
    assert.equal(saved[0].description, page.editProductFormData.description);
    assert.equal(saved[0].publication.content_markdown, 'Supplement');
    page.editProductFormData.publication.publish_mode = 'off';page.saveApi();await tick();
    assert.equal(saved[1].publication.publish_mode, 'off');
    page.editProductFormData.publication = undefined;page.saveApi();await tick();
    assert.equal(Object.hasOwn(saved[2], 'publication'), false);
});

test('product editor replaces publication from the current read and safely resets it for old responses', async () => {
    let current = {...publication.values(null, 'product'), publish_mode: 'off', seo_title: 'Product title'};
    const {page} = mount('components/EditProduct~ca2dc83e/de58.vue', {f421: {
        async t() {return {data: {status: 200, pgrouplist: [], data: {
            product: {name: 'Product', description: '- **2 核**', pay_type: {}, api_type: 'normal', publication: current},
            type: {}, server_group: {normal: [], zjmf_api: []}, product_paytype: {}, config_links: [],
            api_type: [{name: 'normal', name_zh: '本地接口'}],
        }}};},
    }});
    for (const method of ['priceData', 'getUpstreamPrice', 'groupSelectChange', 'getModule', 'apiTypeChange', 'optTypeChange']) page[method] = () => [];
    await page.getData();
    assert.equal(page.editProductFormData.description, '- **2 核**');
    assert.equal(page.editProductFormData.publication.seo_title, 'Product title');
    assert.equal(page.editProductFormData.publication.publish_mode, 'off');
    current = undefined;
    await page.getData();
    assert.equal(page.editProductFormData.publication, undefined);
});

test('all three editor templates compile and expose the shared publication controls', () => {
    for (const file of ['views/ProductServer.vue', 'views/AddProductGroup.vue', 'views/EditProduct.vue']) {
        const {descriptor} = load(file);
        assert.deepEqual(compile(descriptor.template.content).errors, [], file);
        assert.match(descriptor.template.content, /catalog-publication-settings[^>]+v-model=/);
    }
});
