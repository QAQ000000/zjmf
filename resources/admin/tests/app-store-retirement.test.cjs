const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const test = require('node:test');
const vm = require('node:vm');
const {parseComponent} = require('vue-template-compiler');
const sourceRoot = path.join(__dirname, '../src');
const plain = value => JSON.parse(JSON.stringify(value));

function apiFactory(filename, id) {
    const factoryMap = vm.runInNewContext('(' + fs.readFileSync(path.join(sourceRoot, 'factories', filename), 'utf8')
        .replace('export default ', '') + ')');
    const calls = [], exports = {};
    const imports = dependency => {
        assert.equal(dependency, 'a27e');
        return {a(request) { calls.push(plain(request)); return request; }};
    };
    imports.d = (target, key, getter) => Object.defineProperty(target, key, {enumerable: true, get: getter});
    factoryMap['0:' + id]({}, exports, imports);
    return {api: exports, calls};
}

test('the resource pool keeps its original token request without a market API', () => {
    const {api, calls} = apiFactory('resourcePoolShop~f71cff67.js', '0b91');
    assert.deepEqual(Object.keys(api), ['d']);
    api.d();
    assert.deepEqual(calls, [{url: 'agent/token', method: 'post'}]);
    const resourcePage = fs.readFileSync(path.join(sourceRoot, 'views/ResourcePoolShop.vue'), 'utf8');
    assert.match(resourcePage, /Object\(c\["d"\]\)\(\)/);
    assert.match(resourcePage, /https:\/\/www\.doopcloud\.com/);
});

test('local driver APIs preserve their install, configure, sort, toggle and uninstall contracts', () => {
    for (const filename of ['Email~31ecd969.js', 'SmsTemplateI~31ecd969.js', 'ThirdLogin~31ecd969.js']) {
        const {api, calls} = apiFactory(filename, '8180');
        assert.equal('k' in api, false);
        const input = {id: 7, name: 'FixtureDriver', moduleName: 'sms', enabled: 0};
        for (const [key, expected] of Object.entries({
            b: {url: 'pl_index/' + input + '/'},
            e: {url: 'pl_install', method: 'post', data: input},
            f: {url: 'pl_setting_post', method: 'post', data: input},
            i: {url: 'pl_toggle', method: 'post', data: input},
            j: {url: 'pl_uninstall', method: 'post', data: input},
            d: {url: 'pl_copy', method: 'post', data: input},
            h: {url: 'pl_sort/sms/', method: 'post', data: input},
        })) {
            api[key](input);
            assert.deepEqual(calls.at(-1), expected, filename + ':' + key);
        }
    }
});

test('retiring market purchasing and updates leaves local driver management and theme selection visible', () => {
    for (const filename of ['PaymentInterface', 'Sms', 'Email', 'ThirdLogin', 'AuthenticationSetting', 'AddInterface', 'ThemeTemplate']) {
        const page = parseComponent(fs.readFileSync(path.join(sourceRoot, 'views', filename + '.vue'), 'utf8'));
        assert.doesNotMatch(page.template.content + page.script.content, /market\.idcsmart|handleUpdate|app_version|moreInterface/);
        if (filename === 'ThemeTemplate') {
            assert.match(page.template.content, /themes_templates/);
            assert.match(page.script.content, /submitOfficial/);
        } else if (['PaymentInterface', 'Sms', 'Email'].includes(filename)) {
            const templates = page.template.content + page.customBlocks.filter(block => block.type === 'legacy-template')
                .map(block => block.content).join('');
            assert.match(templates, /plToggleHandleClick/);
            assert.match(templates, /plSettingHandleClick/);
            assert.match(templates, /plUnInstallHandleClick/);
        }
    }
});
