const assert = require('node:assert/strict');
const {execFileSync} = require('node:child_process');
const fs = require('node:fs');
const os = require('node:os');
const path = require('node:path');
const test = require('node:test');
const {runInNewContext} = require('node:vm');
const {tokenizer} = require('acorn');
const postcss = require('postcss');
const {inspectBaseline, readFactory, selectBaseline} = require('../tools/baseline.cjs');
const {frozenChartFactories} = require('../tools/chart-vendor.cjs');
const {buildAdmin} = require('../tools/build.cjs');
const {recoverSources} = require('../tools/restore.cjs');
const {readManifest, readSource} = require('../tools/source-files.cjs');
const {parseStyleSource} = require('../tools/styles.cjs');
const {flattenRoutes, sha256} = require('../tools/webpack-inventory.cjs');
const {applyNativeAsyncModules} = require('./native-async-modules.cjs');
const {verifyTwiceConfirm, verifyVncConsole, verifyRetiredAddonMenus} = require('./page-patches.cjs');
const retiredChunks = [
    "ModulePlugin~f71cff67",
    "appStore~f71cff67",
    "appStoreNew~f71cff67",
    "appDetail~d2563bb7",
    "appDetail~appInner~f71cff67",
    "appInner~f71cff67",
    "appInner~appStoreNew~31ecd969",
    "appLeaderboard~31ecd969",
    "appList~31ecd969",
    "myApp~31ecd969",
    "vendors~appDetail~appInner~c706400c",
    "installProgress~f71cff67",
    "CustomerDeveloper~31ecd969",
    "customerDeveloperList~31ecd969",
    "appCheckList~31ecd969",
    "applicationDetail~f71cff67",
    "commentList~31ecd969",
    "hotApp~31ecd969",
    "highlyRecommended~31ecd969",
    "CreditSetting~f71cff67"
];
const retiredPaths = [
    "/module-plugin",
    "/app-detail",
    "/app-store",
    "/app-store/app-inner",
    "/app-store/app-leaderboard",
    "/app-store/app-list",
    "/app-store/my-app",
    "/install-progress",
    "/customer-view/developer",
    "/customer-developer",
    "/application-list",
    "/application-detail",
    "/appcheck-list",
    "/comment-list",
    "/hot-app",
    "/highly-recommended",
    "/credit-setting"
];
const editorFactories = {
    'vendors~app~8a52df3b': 'e562', 'vendors~app~68d5900d': '7913', 'vendors~app~253ae210': 'ca72',
    'vendors~app~2dd9c52e': '94ce',
    'vendors~app~678f84af': '4ea8 4237 64d8 07d1 84ec f557 9434 2d33 34de e455 cdd9 be7f ef1f 2401 5e4c e8b0 303c 09cf 6b68',
};
const retiredFactories = [{chunk: "WithdrawalAudit~f71cff67", id: "8bd6"},
    ...Object.entries(editorFactories).flatMap(([chunk, ids]) => ids.split(' ').map(id => ({chunk, id})))];
const chunkOf = original => path.basename(original).replace(/\.[a-f0-9]{8}\.(?:js|css)$/, "");
const retiredDefinition = definition => retiredChunks.includes(definition.chunk) || retiredFactories.some(item => item.chunk === definition.chunk && item.id === definition.id);


function snapshot(directory, webReadable = false) {
    const entries = {};
    for (const file of fs.readdirSync(directory, {recursive: true}).sort()) {
        const target = path.join(directory, file);
        const stat = fs.statSync(target);
        if (stat.isDirectory()) {
            if (webReadable) assert.ok(stat.mode & 0o001, 'Web user can traverse ' + target);
        } else if (stat.isFile()) {
            if (webReadable) assert.ok(stat.mode & 0o004, 'Web user can read ' + target);
            entries[file] = sha256(fs.readFileSync(target));
        }
    }
    return entries;
}

function sourceParts(directory, expected) {
    const parts = new Set();
    const include = file => parts.add(path.relative(directory, file));
    const manifest = readManifest(directory, include);
    for (const source of expected.filter(file => /\.(?:js|html|vue)$/.test(file))) {
        readSource(path.join(directory, source), include);
    }
    for (const {source} of manifest.styles) {
        const filename = path.join(directory, source);
        parseStyleSource(fs.readFileSync(filename, 'utf8'), filename, directory, include);
    }
    return parts;
}

function routeContracts(inventory) {
    return flattenRoutes(inventory.routes).map(({fullPath, name, redirect, meta, moduleId, loadChunk}) =>
        ({fullPath, name, redirect, meta, moduleId, loadChunk})
    );
}

function registrationContracts(inventory) {
    return Object.fromEntries(Object.entries(inventory.chunks).map(([name, chunk]) => [name,
        chunk.registrations.map(({chunkIds, entry, modules}) => ({chunkIds, entry, modules}))
    ]));
}

function moduleContracts(inventory) {
    return Object.fromEntries(Object.entries(inventory.modules).map(([id, definitions]) => [id,
        definitions.map(({chunk, context, require, asyncModule, loadChunk, contextMap, scopeIds}) => ({
            chunk, context, require: require.slice().sort(), asyncModule: asyncModule.slice().sort(),
            loadChunk: loadChunk.slice().sort(), contextMap, scopeIds: scopeIds?.slice().sort(),
        }))
    ]));
}

function staticReferences(directory, inventory) {
    const files = new Set();
    const scripts = new Set(Object.values(inventory.chunks).map(chunk => chunk.file));
    const styles = new Set([
        ...inventory.initialAssets.filter(asset => asset.tag === 'link').map(asset => asset.file),
        ...Object.values(inventory.chunks).flatMap(chunk => chunk.css ? [chunk.css] : []),
    ]);

    for (const file of scripts) {
        const source = fs.readFileSync(path.join(directory, file), 'utf8');
        for (const token of tokenizer(source, {ecmaVersion: 'latest'})) {
            // Webpack's emitted asset modules expose local resource paths as string literals.
            if (token.type.label === 'string' && /^(?:\.\/)?(?:img|fonts|media|lang|country|tinymce|themes)\//.test(token.value)) {
                files.add(path.posix.normalize(token.value.split(/[?#]/, 1)[0]));
            }
        }
    }

    for (const file of styles) {
        const source = fs.readFileSync(path.join(directory, file), 'utf8');
        postcss.parse(source, {from: file}).walkDecls(declaration => {
            for (const match of declaration.value.matchAll(/url\(\s*(?:"([^"]*)"|'([^']*)'|([^\s)]*))\s*\)/gi)) {
                const url = match[1] ?? match[2] ?? match[3];
                if (!url || /^(?:[a-z]+:|#|\/)/i.test(url)) continue;
                files.add(path.posix.join(path.posix.dirname(file), url.split(/[?#]/, 1)[0]));
            }
        });
    }
    return [...files].sort();
}

test('the full tag restore rebuilds all routes with the original graph, styles and asset contracts', async context => {
    const scratch = fs.mkdtempSync(path.join(os.tmpdir(), 'zjmf-f2-test-'));
    context.after(() => fs.rmSync(scratch, {recursive: true, force: true}));
    fs.chmodSync(scratch, 0o755);

    await selectBaseline({}, async (directory, revision) => {
        const regenerated = path.join(scratch, 'regenerated');
        const checkedIn = path.join(__dirname, '../src');
        const extensionManifest = require('../src/admin-extensions.json');
        const extensions = extensionManifest.modules;
        assert.throws(() => recoverSources(directory, checkedIn, revision), /empty output directory/);
        recoverSources(directory, regenerated, revision);
        const sourceFiles = snapshot(regenerated, true);
        const addedSources = ['admin-extensions.json', ...extensions.map(extension => extension.source), ...(extensionManifest.sources || [])];
        const manifest = readManifest(regenerated);
        const activeSource = entry => !retiredChunks.includes(chunkOf(entry.original)) &&
            !retiredFactories.some(item => item.chunk === chunkOf(entry.original) && item.id === entry.id);
        const activeSources = new Set([...manifest.modules.filter(activeSource), ...manifest.styles.filter(activeSource)].map(entry => entry.source));
        const retiredSources = [...new Set([...manifest.modules, ...manifest.styles].map(entry => entry.source))]
            .filter(file => !activeSources.has(file));
        const restoredFiles = Object.keys(sourceFiles);
        const restoredParts = sourceParts(regenerated, restoredFiles);
        const expected = [...restoredFiles.filter(file => !retiredSources.includes(file) && !restoredParts.has(file)), ...addedSources];
        const checkedInParts = sourceParts(checkedIn, expected);
        assert.deepEqual(Object.keys(snapshot(checkedIn)).sort(),
            [...new Set([...expected, ...checkedInParts])].sort(),
            'checked-in sources contain the active frozen restore, its referenced parts and the declared extensions');

        const checkedInManifest = readManifest(checkedIn);
        manifest.retiredChunks = retiredChunks;
        manifest.retiredFactories = retiredFactories;
        manifest.modules = manifest.modules.filter(activeSource);
        manifest.styles = manifest.styles.filter(activeSource);
        manifest.routes = manifest.routes.filter(route => !retiredPaths.includes(route.fullPath));
        const activeViews = manifest.modules.flatMap(module => module.component?.views ?? []);
        const cssBlocks = manifest.styles.flatMap(style => style.blocks);
        manifest.coverage = {
            routes: manifest.routes.length, routesWithFactory: manifest.routes.filter(route => route.moduleId).length,
            factories: manifest.modules.length, views: activeViews.length,
            templates: activeViews.filter(view => view.template).length,
            renderFallbacks: activeViews.filter(view => !view.template).length,
            stylesheets: manifest.styles.length,
            inlineStylesheets: manifest.styles.filter(style => !style.source.startsWith('styles/')).length,
            cssScopes: new Set(manifest.styles.flatMap(style => style.scopes)).size,
            scopedStyleBlocks: cssBlocks.filter(block => block.mode === 'scoped').length,
            globalStyleBlocks: cssBlocks.filter(block => block.mode === 'global').length,
            compiledStyleBlocks: cssBlocks.filter(block => block.mode === 'compiled').length,
        };
        assert.deepEqual(manifest, checkedInManifest, 'active source provenance matches a fresh restore');
        const restoredIds = new Set(manifest.modules.map(module => module.id));
        assert.equal(manifest.modules.length, 1563);
        assert.equal(manifest.styles.length, 155);
        assert.equal(manifest.routes.length, 212);
        for (const entry of [...manifest.modules, ...manifest.styles]) {
            assert.ok(sourceFiles[entry.source], 'Manifest source exists ' + entry.source);
        }
        for (const route of manifest.routes) {
            if (route.moduleId) assert.ok(route.sources.length, 'Route has source files ' + route.fullPath);
            else assert.ok(route.redirect, 'Route without a factory is a redirect');
            for (const file of route.sources) {
                assert.ok(sourceFiles[file], 'Route source exists ' + route.fullPath + ' ' + file);
            }
        }
        for (const id of ['0537', '4d11', '4c2b', '71bc', 'dda3', '2b45']) {
            assert.ok(restoredIds.has(id), 'Restored patched module ' + id);
        }
        for (const id of ['3dfd', '9ed6', '7abe', '4ce9', '7db2', '0537', '4d11', '4c2b', '538f', '2b45', 'a673', '00bc', 'b98d', '8a83', 'bd89']) {
            const views = manifest.modules.find(module => module.id === id)?.component?.views;
            assert.ok(views?.length && views.every(view => view.template), 'Verified templates for module ' + id);
        }
        const views = manifest.modules.flatMap(module => module.component?.views ?? []);
        const fallbacks = views.filter(view => !view.template);
        assert.equal(manifest.coverage.views, views.length);
        assert.equal(manifest.coverage.renderFallbacks, fallbacks.length);
        assert.ok(fallbacks.every(view => view.reason && Number.isInteger(view.renderOffset)));

        const candidate = path.join(scratch, 'candidate');
        const result = await buildAdmin(directory, candidate, revision);
        assert.deepEqual(result.restoredModules, manifest.modules.map(module => module.id));

        const baseline = inspectBaseline(directory);
        const compiled = inspectBaseline(candidate);
        assert.match(readFactory(directory, baseline.modules['697e7'][0]), /["']4\.3\.1["']/);
        assert.equal(compiled.modules['697e7'], undefined);
        const retiredCharts = frozenChartFactories(baseline);
        const retiredChartIds = new Set(retiredCharts.map(({id}) => id));
        assert.match(readFactory(candidate, compiled.modules['313e'][0]), /["']4\.3\.3["']/);
        assert.deepEqual(compiled.missing, []);
        assert.deepEqual(compiled.missingRequires, []);
        assert.deepEqual(compiled.orphans, []);
        const routes = routeContracts(compiled);
        assert.deepEqual(result.extensions, extensions);
        assert.equal(routes.length, routeContracts(baseline).filter(route => !retiredPaths.includes(route.fullPath)).length + extensions.filter(extension => extension.route).length);
        assert.deepEqual(routes.filter(route => !extensions.some(extension => extension.route === route.fullPath)),
            routeContracts(baseline).filter(route => !retiredPaths.includes(route.fullPath)));
        assert.equal(compiled.modules['62b6'], undefined);
        assert.equal(compiled.chunks['ModulePlugin~f71cff67'], undefined);
        assert.deepEqual(result.retiredChunks, retiredChunks);
        assert.deepEqual(result.retiredFactories, retiredFactories);
        for (const chunk of retiredChunks) assert.equal(compiled.chunks[chunk], undefined);
        assert.equal(compiled.modules['8bd6'], undefined);
        assert.deepEqual(routes.find(route => route.fullPath === '/upstream-expiry-monitor'), {
            fullPath: '/upstream-expiry-monitor', name: 'UpstreamExpiryMonitor', redirect: undefined, meta: undefined,
            moduleId: 'upstream-expiry-monitor', loadChunk: ['ZjmfApi~31ecd969'],
        });
        assert.ok(compiled.routes.some(route => route.children?.some(child => child.fullPath === '/upstream-expiry-monitor')));
        for (const route of routes) {
            if (route.moduleId) assert.ok(restoredIds.has(route.moduleId) || extensions.some(extension =>
                extension.id === route.moduleId && extension.route === route.fullPath), 'Component for ' + route.fullPath);
            for (const chunk of route.loadChunk ?? []) {
                assert.ok(compiled.chunks[chunk]?.file, 'Emitted async chunk ' + chunk + ' for ' + route.fullPath);
                if (compiled.chunks[chunk].css) assert.equal(compiled.chunks[chunk].emittedCss, true);
            }
        }
        assert.deepEqual(compiled.initialAssets.map(asset => asset.file), baseline.initialAssets.map(asset =>
            result.rebuilt[asset.file] ?? asset.file
        ));
        const registrations = registrationContracts(baseline);
        for (const chunk of retiredChunks) delete registrations[chunk];
        for (const {chunk, id} of [...retiredFactories, ...retiredCharts]) {
            for (const registration of registrations[chunk]) registration.modules = registration.modules.filter(module => module !== id);
        }
        for (const {id, chunk} of extensions) registrations[chunk].at(-1).modules.push(id);
        assert.deepEqual(registrationContracts(compiled), registrations);
        const baselineFactories = moduleContracts(baseline);
        for (const id of Object.keys(baselineFactories)) {
            baselineFactories[id] = baselineFactories[id].filter(definition => !retiredDefinition({...definition, id}));
            if (!baselineFactories[id].length || retiredChartIds.has(id)) delete baselineFactories[id];
        }
        const candidateFactories = moduleContracts(compiled);
        assert.deepEqual(Object.keys(candidateFactories).sort(),
            [...Object.keys(baselineFactories), ...extensions.map(extension => extension.id)].sort());
        assert.deepEqual(candidateFactories['upstream-expiry-monitor'][0].require, ['a27e']);
        assert.deepEqual(candidateFactories['admin-alert-contact'][0].require, []);
        assert.deepEqual(candidateFactories['admin-order-hosts'][0].require, ['a27e']);
        assert.deepEqual(candidateFactories['admin-order-actions'][0].require, []);
        assert.deepEqual(candidateFactories['catalog-publication-settings'][0].require, []);
        assert.deepEqual(candidateFactories['bot-api'][0].require, ['a27e']);
        for (const id of ['bot-bindings', 'bot-template-editor', 'bot-channels', 'bot-deliveries']) {
            assert.deepEqual(candidateFactories[id][0].require, ['bot-api']);
        }
        assert.deepEqual(candidateFactories['supplier-product-import'][0].require, ['0085']);
        const supplierList = baselineFactories.d1c8[0];
        supplierList.require = supplierList.require.filter(id => !['a9e3', 'b85c'].includes(id))
            .concat('supplier-product-import').sort();
        for (const id of ['92cc', '9ed6']) {
            baselineFactories[id][0].require = [...baselineFactories[id][0].require, 'alternative-auth'].sort();
        }
        // Login and the request interceptor share the initial-chunk menu contract.
        for (const id of ['9ed6', 'a27e']) {
            for (const factory of baselineFactories[id]) factory.require = [...factory.require, 'admin-menu'].sort();
        }
        assert.deepEqual(candidateFactories['alternative-auth'][0].require, []);
        baselineFactories['92cc'][0].require = [...baselineFactories['92cc'][0].require, 'bot-bindings'].sort();
        baselineFactories['45d6'][0].require = [...baselineFactories['45d6'][0].require, 'bot-template-editor'].sort();
        for (const id of ['1cb9', '9493', 'de58']) {
            for (const factory of baselineFactories[id]) factory.require = [...factory.require, 'catalog-publication-settings'].sort();
        }
        for (const id of ['343a', '92cc']) {
            for (const factory of baselineFactories[id]) factory.require = [...factory.require, 'admin-alert-contact'].sort();
        }
        for (const id of ['4707', 'fb63']) {
            for (const factory of baselineFactories[id]) {
                factory.require = [...factory.require, 'admin-order-actions', 'admin-order-hosts'].sort();
            }
        }
        applyNativeAsyncModules(baselineFactories);
        assert.deepEqual(candidateFactories['renewal-task-queue'][0].require, []);
        for (const [id, chunk] of [['0d1f', 'statisticstaskQueue~31ecd969'], ['1789', 'ConfigureEdit~taskQueue~31ecd969']]) {
            const page = baselineFactories[id].find(factory => factory.chunk === chunk);
            page.require = [...page.require, 'renewal-task-queue'].sort();
        }
        // SupplierRenewalOrder copies search parameters with native object spread.
        const supplierRenewalOrder = baselineFactories['035f'][0];
        supplierRenewalOrder.require = supplierRenewalOrder.require.filter(dependency => dependency !== '5530');
        baselineFactories.cc92[0].require = baselineFactories.cc92[0].require.filter(id => id !== 'c600');
        baselineFactories['6334'][0].require = baselineFactories['6334'][0].require.filter(id => id !== 'fac6');
        // ProductServer sends partial product updates through the existing admin client.
        baselineFactories['1cb9'][0].require = [...baselineFactories['1cb9'][0].require, 'a27e'].sort();
        // The common-info endpoint no longer drives edition state, so consumers drop module 51bf.
        for (const id of ['f0e8']) {
            if (!baselineFactories[id]) continue;
            for (const factory of baselineFactories[id]) factory.require = factory.require.filter(dependency => dependency !== '51bf');
        }
        assert.equal(candidateFactories['admin-menu'][0].chunk, 'app~5a11b65b',
            'Login and response interceptors can load the shared menu contract before the Home chunk');
        const layoutDependencies = baselineFactories['7abe'][0].require;
        assert.deepEqual(candidateFactories['admin-layout-top'][0].require, [
            '019f3', '1276', '159b', '2532', '4160', '466d', '7ded', '99af', 'a27e',
            'ac1f', 'admin-menu', 'b0c0', 'b91d', 'c975', 'caad', 'd81d', 'e02a',
        ]);
        assert.deepEqual(candidateFactories['admin-layout-aside'][0].require, [
            '105c', '386c', '4580', '596f', '59e3', '841c', '952b', 'admin-menu', 'c7cd', 'dd77',
        ]);
        const layoutParts = ['7abe', 'admin-layout-top', 'admin-layout-aside', 'admin-menu'];
        assert.deepEqual([...new Set(layoutParts.flatMap(id => candidateFactories[id][0].require))]
            .filter(id => !layoutParts.includes(id)).sort(),
        [...new Set([...layoutDependencies.filter(id => !['51bf', 'f6b0'].includes(id)), 'a27e'])].sort(),
        'Layout responsibilities preserve external dependencies while removing the unused search and common-info helpers');
        baselineFactories['7abe'][0].require = ['18a3', '2877', '65e4', '6723', '750b', 'admin-layout-aside', 'admin-layout-top', 'b3ad', 'cd9f', 'fcc5'].sort();
        const billDetail = baselineFactories['9e24'][0];
        const billDetailParts = ['bill-detail-actions', 'bill-detail-queries'];
        const billDetailDependencies = billDetail.require.filter(id => !['1da1', '5530', '96cf'].includes(id));
        assert.deepEqual([...new Set(['9e24', ...billDetailParts].flatMap(id => candidateFactories[id][0].require))]
            .filter(id => !billDetailParts.includes(id)).sort(), billDetailDependencies.sort());
        billDetail.require = [...billDetailDependencies.filter(id => !['6a8e', '8879'].includes(id)), ...billDetailParts].sort();
        // Product detail owns a bounded host selector in its existing async chunk.
        baselineFactories['71bc'][0].require = [...baselineFactories['71bc'][0].require, 'admin-host-selector'].sort();
        // CustomerProduct initializes its popover state with plain objects.
        const customerProduct = baselineFactories['2e50'][0];
        customerProduct.require = customerProduct.require.filter(id => id !== 'ade3');
        // The supported promotion review no longer loads the retired income payout API.
        baselineFactories['4d11'][0].require = baselineFactories['4d11'][0].require.filter(id => id !== '8bd6');
        const router = baselineFactories.a18c[0];
        router.require = [...router.require, 'admin-alert-contact'].sort();
        router.asyncModule = [...router.asyncModule.filter(id => !baseline.modules[id]?.every(retiredDefinition)),
            ...extensions.filter(extension => extension.route).map(extension => extension.id)].sort();
        router.loadChunk = [...new Set([...router.loadChunk.filter(chunk => !retiredChunks.includes(chunk)),
            ...extensions.filter(extension => extension.route).map(extension => extension.chunk)])].sort();
        // Module 71bc uses the already-loaded admin client to POST the JNLP download.
        const jnlpModule = baselineFactories['71bc'].find(factory => factory.chunk === 'CustomerProductInnerpage~7d49c497');
        jnlpModule.require = [...jnlpModule.require, 'a27e'].sort();
        for (const id of ['4328', 'cee4', '2ef0', 'c1df', '313e']) {
            baselineFactories[id][0].require = [];
            assert.notEqual(compiled.modules[id][0].factorySha256, baseline.modules[id][0].factorySha256);
        }
        baselineFactories.bd89[0].require = ['2877', 'a27e'];
        for (const [id, contract] of Object.entries(baselineFactories)) {
            assert.deepEqual(candidateFactories[id], contract, 'Factory edges remain equivalent for ' + id);
        }
        assert.deepEqual(compiled.modules['zjmf-permissions-tree'][0].registrationChunkIds, []);
        assert.equal(compiled.modules['zjmf-permissions-tree'][0].registrationIndex, 0);
        assert.equal(compiled.modules['7db2'][0].registrationIndex, 1);

        for (const [before, after] of Object.entries(result.rebuilt)) {
            const content = fs.readFileSync(path.join(candidate, after));
            const actual = sha256(content).slice(0, 8);
            assert.ok(after.includes('.' + actual + '.'), after);
            if (after.endsWith('.css')) {
                const original = fs.readFileSync(path.join(directory, before));
                if (before === 'css/Login~f71cff67.f34aca91.css') {
                    assert.match(content.toString(), /\.log_file\[data-v-7d93d0fc\]\{width:440px;max-width:100%\}/);
                    assert.match(content.toString(), /\.login-shortcuts\[data-v-7d93d0fc\]\{display:flex;flex-wrap:wrap;/);
                } else if (before === 'css/WithdrawalAudit~f71cff67.850108af.css') {
                    const supportedRules = '[data-v-0934b223] .el-form-item{margin-bottom:15px!important}';
                    assert.ok(original.toString().startsWith(supportedRules));
                    assert.deepEqual(content, Buffer.from(supportedRules));
                } else if (before === 'css/General~31ecd969.a0c185ad.css') {
                    const supportedRules = '[data-v-1bfdabd9] .el-tabs__content{padding-bottom:10px}';
                    assert.ok(original.toString().startsWith(supportedRules));
                    assert.deepEqual(content, Buffer.from(supportedRules));
                } else {
                    assert.deepEqual(content, original);
                }
            }
        }
        const filesBefore = snapshot(directory);
        const filesAfter = snapshot(candidate, true);
        assert.ok(fs.statSync(candidate).mode & 0o001, 'Web user can traverse candidate root');
        for (const [file, digest] of Object.entries(filesBefore)) {
            if (file === 'index.html' || file.startsWith('js/') || file.startsWith('css/')) continue;
            if (file.startsWith('tinymce/') || (file.startsWith('themes/') && file.endsWith('.tpl'))) {
                assert.ok(!Object.hasOwn(filesAfter, file), 'Retired template excluded from the release: ' + file);
                continue;
            }
            assert.equal(filesAfter[file], digest, file);
        }

        const pkg = require('../node_modules/hugerte/package.json');
        const editor = `hugerte/${pkg.version}`;
        const runtime = `${editor}/hugerte.min.js`;
        const html = fs.readFileSync(path.join(candidate, 'index.html'), 'utf8');
        assert.ok(html.indexOf(`src="${runtime}"`) >= 0 && html.indexOf(runtime) < html.indexOf(compiled.initialAssets.find(asset => asset.tag === 'script').file));
        assert.equal(result.assets[runtime], sha256(fs.readFileSync(require.resolve('hugerte/hugerte.min.js'))));
        for (const file of ['license.txt', 'langs/license.txt', 'langs/zh_CN.js', 'langs/zh_TW.js', 'skins/ui/oxide/skin.min.css']) {
            assert.equal(result.assets[`${editor}/${file}`], filesAfter[`${editor}/${file}`]);
            assert.ok(result.assets[`${editor}/${file}`], `Editor asset ${file} is release managed`);
        }
        for (const [locale, save] of [['zh_CN', '保存'], ['zh_TW', '儲存']]) {
            const addI18n = (language, words) => {
                assert.equal(language, locale);
                assert.equal(words.Save, save);
                assert.equal(words.Cancel, '取消');
                assert.ok(words['Insert/Edit Image']);
                assert.ok(words['Source Code']);
            };
            runInNewContext(fs.readFileSync(path.join(candidate, editor, `langs/${locale}.js`), 'utf8'), {hugerte: {addI18n}});
        }
        assert.ok(!fs.existsSync(path.join(candidate, 'tinymce')));

        const references = staticReferences(candidate, compiled);
        const retainedReferenceInventory = {...baseline, chunks: Object.fromEntries(Object.entries(baseline.chunks).filter(([chunk]) => !retiredChunks.includes(chunk)))};
        const previousReferences = staticReferences(directory, retainedReferenceInventory);
        // The old editor resolved its bundled theme through this directory placeholder.
        assert.deepEqual(references, previousReferences.filter(file => file !== 'themes/' && !file.startsWith('tinymce/')));
        for (const asset of references) {
            assert.ok(fs.existsSync(path.join(candidate, asset)), 'Referenced static asset exists ' + asset);
        }
        for (const directory of ['img/', 'fonts/', 'media/']) {
            assert.ok(references.some(asset => asset.startsWith(directory)), 'References are checked in ' + directory);
        }
        context.diagnostic(references.length + ' local media and static references verified');

        await verifyVncConsole(candidate, compiled);
        await verifyTwiceConfirm(candidate, compiled);
        await verifyRetiredAddonMenus(candidate, compiled);
        context.diagnostic('Admin VNC token forwarding and secondary verification passed');

        const root = path.resolve(__dirname, '../../..');
        // tests/Frontend contains no-argument assertions. Stateful browser runners
        // with explicit application/database setup belong in tests/E2E.
        for (const script of fs.readdirSync(path.join(root, 'tests/Frontend')).filter(file => file.endsWith('.cjs')).sort()) {
            const env = {...process.env, ZJMF_ADMIN_FRONTEND_DIR: candidate};
            const output = execFileSync(process.execPath, ['tests/Frontend/' + script], {cwd: root, env, encoding: 'utf8'});
            context.diagnostic(output.trim().split('\n').at(-1));
        }
    });
});
