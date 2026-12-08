const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');
const {parseComponent} = require('vue-template-compiler');
const sourceRoot = path.join(__dirname, '../src');
const descriptor = parseComponent(fs.readFileSync(path.join(sourceRoot, 'views/MainLayout.vue'), 'utf8'));
function loadLayout(services = {}, globals = {}) {
    const context = vm.createContext({
        __adminRender0() {}, __adminStaticRenderFns0: [], __adminRender1() {}, __adminStaticRenderFns1: [],
        __adminRender2() {}, __adminStaticRenderFns2: [], document: {body: {clientWidth: 1440}},
        window: {zjmf_cw_lang: {}}, localStorage: {getItem: () => null}, ...globals,
    });
    const sources = {'admin-layout-top': 'factories/layout-top.js', 'admin-layout-aside': 'factories/layout-aside.js',
        'admin-menu': 'factories/admin-menu.js'};
    const cache = new Map();
    const requireModule = id => {
        if (Object.hasOwn(services, id)) return services[id];
        if (cache.has(id)) return cache.get(id);
        if (id === '2877') return {a: component => ({exports: component})};
        if (!sources[id]) return {};
        const result = {};cache.set(id, result);
        evaluate(fs.readFileSync(path.join(sourceRoot, sources[id]), 'utf8'), result);
        return result;
    };
    requireModule.r = () => {};
    function evaluate(script, exports) {
        vm.runInContext('(' + script.replace('export default ', '') + ')', context)({}, exports, requireModule);
    }
    const result = {};evaluate(descriptor.script.content, result);
    return result.default;
}
module.exports = {descriptor, loadLayout};
