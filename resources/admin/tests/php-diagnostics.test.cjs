const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const test = require('node:test');
const vm = require('node:vm');
const {compile, parseComponent} = require('vue-template-compiler');

const source = fs.readFileSync(path.join(__dirname, '../src/views/PhpMessage.vue'), 'utf8');

function diagnosticsFixture() {
    const script = parseComponent(source).script.content.replace('export default ', '');
    const factory = vm.runInNewContext('(' + script + ')', {
        window: {zjmf_cw_lang: {}}, __adminRender0() {}, __adminStaticRenderFns0: [],
    });
    let response;
    const modules = {
        '51bf': {j: () => response instanceof Error ? Promise.reject(response) : Promise.resolve(response)},
        '2877': {a: options => ({exports: options})},
    };
    const requireModule = id => modules[id] ?? {};
    requireModule.r = () => {};
    const module = {exports: {}};
    factory(module, module.exports, requireModule);
    const component = module.exports.default;
    const page = component.data();
    return {
        page,
        load(value) {
            response = value;
            return component.methods.getList.call(page);
        },
    };
}

const summaryResponse = {status: 200, data: {status: 200, data: {
    php_version: '8.4.21', extensions: {pdo_mysql: true, redis: false}, unexpected: 'must not enter page state',
}}};

test('PHP diagnostics projects the version and extension summary from the JSON envelope', async () => {
    const fixture = diagnosticsFixture();
    await fixture.load(summaryResponse);
    assert.deepEqual(JSON.parse(JSON.stringify(fixture.page.phpSummary)), {
        php_version: '8.4.21', extensions: [{name: 'pdo_mysql', enabled: true}, {name: 'redis', enabled: false}],
    });
});

test('PHP diagnostics clears previously loaded information after a rejected or failed request', async () => {
    const fixture = diagnosticsFixture();
    for (const response of [
        {status: 403, data: {status: 403}},
        {status: 200, data: {status: 403}},
        new Error('Synthetic transport failure'),
    ]) {
        await fixture.load(summaryResponse);
        assert.ok(fixture.page.phpSummary);
        assert.equal(await fixture.load(response), false);
        assert.equal(fixture.page.phpSummary, null);
    }
});

test('PHP diagnostics renders text fields and localized extension states without HTML insertion', () => {
    const {render, errors} = compile(parseComponent(source).template.content);
    assert.deepEqual(errors, []);
    assert.match(render, /phpSummary\.php_version/);
    assert.match(render, /phpSummary\.extensions/);
    assert.match(render, /\$lang\.yes/);
    assert.match(render, /\$lang\.no/);
    assert.doesNotMatch(render, /innerHTML/);
});
