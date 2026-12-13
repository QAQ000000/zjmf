const assert = require('node:assert/strict');
const {execFileSync} = require('node:child_process');
const fs = require('node:fs');
const os = require('node:os');
const path = require('node:path');
const test = require('node:test');
const {tokenizer} = require('acorn');
const postcss = require('postcss');
const {inspectBaseline, selectBaseline} = require('../tools/baseline.cjs');
const {buildAdmin} = require('../tools/build.cjs');
const {recoverSources} = require('../tools/restore.cjs');
const {readManifest, readSource} = require('../tools/source-files.cjs');
const {parseStyleSource} = require('../tools/styles.cjs');
const {flattenRoutes, sha256} = require('../tools/webpack-inventory.cjs');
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
    "highlyRecommended~31ecd969"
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
    "/highly-recommended"
];
const retiredFactories = [{chunk: "WithdrawalAudit~f71cff67", id: "8bd6"}];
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
        assert.equal(manifest.modules.length, 1567);
        assert.equal(manifest.styles.length, 156);
        assert.equal(manifest.routes.length, 213);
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
        for (const {chunk, id} of retiredFactories) {
            for (const registration of registrations[chunk]) registration.modules = registration.modules.filter(module => module !== id);
        }
        for (const {id, chunk} of extensions) registrations[chunk].at(-1).modules.push(id);
        assert.deepEqual(registrationContracts(compiled), registrations);
        const baselineFactories = moduleContracts(baseline);
        for (const id of Object.keys(baselineFactories)) {
            baselineFactories[id] = baselineFactories[id].filter(definition => !retiredDefinition({...definition, id}));
            if (!baselineFactories[id].length) delete baselineFactories[id];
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
        // These order components use native async functions.
        for (const id of ['035f', '4707', '6012c', '6c3c', 'a673', 'd2a8', 'e979', 'fb63']) {
            for (const factory of baselineFactories[id]) {
                factory.require = factory.require.filter(dependency => dependency !== '1da1' && dependency !== '96cf');
            }
        }
        // These billing and finance views use native async functions.
        for (const id of ['2e73', '3d9c', '3f5b', '6dec', 'dde9', 'f0e8', 'f769', 'f844']) {
            const [factory] = baselineFactories[id];
            factory.require = factory.require.filter(dependency => dependency !== '1da1' && dependency !== '96cf');
        }
        // These customer and product views use native async functions.
        for (const id of ['114e', '2e50', '41f5', '5a39', '6e88', '7542', '9493', '9897', 'bc20', 'cc92']) {
            const [factory] = baselineFactories[id];
            factory.require = factory.require.filter(dependency => dependency !== '1da1' && dependency !== '96cf');
        }
        // The product detail page and its dialogs use native async functions.
        for (const id of ['0aab', '1fae', '71bc', 'bd52']) {
            const [factory] = baselineFactories[id];
            factory.require = factory.require.filter(dependency => dependency !== '1da1' && dependency !== '96cf');
        }
        // These product, configurable option and supplier editors use native async functions.
        for (const id of ['14c2', '1cb9', '46fe', 'c0e4', 'de58', 'e04a', 'ef86']) {
            const [factory] = baselineFactories[id];
            factory.require = factory.require.filter(dependency => dependency !== '1da1' && dependency !== '96cf');
        }
        // Customer-group, SMS-template and email views use native async functions.
        for (const id of ['50b8', 'dd3a', '123b', '45d6', 'bd23', 'd45d', '61ac']) {
            for (const factory of baselineFactories[id]) {
                factory.require = factory.require.filter(dependency => dependency !== '1da1' && dependency !== '96cf');
            }
        }
        const customerEmailLog = baselineFactories['9965'].find(factory => factory.chunk === 'CustomerEmailLog~31ecd969');
        customerEmailLog.require = customerEmailLog.require.filter(dependency => dependency !== '1da1' && dependency !== '96cf');
        // These notification and SMS factories no longer use the async helpers.
        for (const [id, chunk] of [
            ['8b1d', 'CustomerNoticelog~31ecd969'],
            ['9965', 'CustomerNoticelog~31ecd969'],
            ['a951', 'CustomerNoticelog~31ecd969'],
            ['a951', 'CustomerSmsLog~31ecd969'],
            ['cf86', 'DatabaseMessage~f71cff67'],
            ['0c75', 'MessageWrite~31ecd969'],
            ['342b', 'SmsCreateTemplate~31ecd969'],
            ['063a', 'SmsLog~31ecd969'],
            ['4cc7', 'SmsSendSettings~31ecd969'],
            ['0671', 'SmsTemplateI~31ecd969'],
            ['987c', 'SystemMessage~31ecd969'],
        ]) {
            const factory = baselineFactories[id].find(factory => factory.chunk === chunk);
            factory.require = factory.require.filter(dependency => dependency !== '1da1' && dependency !== '96cf');
        }
        // These support, resource pool and supplier factories no longer use the async helpers.
        for (const [id, chunk] of [
            ['85e3', 'AddSupportTicket~f71cff67'],
            ['57e4', 'AddeditPreReply~f71cff67'],
            ['fd26', 'CustomerTickets~31ecd969'],
            ['d874', 'PresetReply~31ecd969'],
            ['52a8', 'ResourceRool~31ecd969'],
            ['4374', 'ServiceSupport~f71cff67'],
            ['e932', 'Support~f71cff67'],
            ['e859', 'SupportStatistics~31ecd969'],
            ['8a83', 'SupportTicket~31ecd969'],
            ['f1234', 'SupportTicketDetail~31ecd969'],
            ['b002', 'AddOrEditResource~31ecd969'],
            ['3f74', 'CustomerResources~31ecd969'],
            ['9aff', 'ResourceRool~31ecd969'],
            ['5228', 'resourcePoolSet~f71cff67'],
            ['c369', 'resourcePoolShop~f71cff67'],
            ['49b0', 'resourcePoolTaskQueue~31ecd969'],
            ['422c', 'resourcePoolWorkOrder~31ecd969'],
            ['94d8', 'UpStreamEdit~31ecd969'],
            ['1c84', 'ZjmfApi~31ecd969'],
            ['f01c', 'CloudServer~31ecd969'],
            ['916f', 'DCloudProduct~31ecd969'],
        ]) {
            const factory = baselineFactories[id].find(factory => factory.chunk === chunk);
            factory.require = factory.require.filter(dependency => dependency !== '1da1' && dependency !== '96cf');
        }
        const manualResource = baselineFactories['7179'].find(factory => factory.chunk === 'MunualResource~e74b0f58');
        manualResource.require = manualResource.require.filter(dependency => dependency !== '1da1' && dependency !== '96cf');
        // These help, news and file views use native async functions.
        for (const [id, chunk] of [
            ['5112', 'AddHelp~31ecd969'],
            ['7100', 'AddNews~31ecd969'],
            ['3b00', 'HelpCategory~31ecd969'],
            ['52a5', 'NewsCategory~31ecd969'],
            ['5839', 'HelpList~f71cff67'],
            ['e147', 'NewsList~f71cff67'],
            ['e494', 'File~31ecd969'],
        ]) {
            const factory = baselineFactories[id].find(factory => factory.chunk === chunk);
            factory.require = factory.require.filter(dependency => dependency !== '1da1' && dependency !== '96cf');
        }
        // These sales and promotion factories use native async functions.
        for (const [id, chunk] of [
            ['07e9', 'CustomerPromotionplan~31ecd969'],
            ['3f33', 'MarketingPush~31ecd969'],
            ['9902', 'PromotionPlan~f71cff67'],
            ['479b', 'promotionPlan~31ecd969'],
            ['8de4', 'SalesManagement~f71cff67'],
            ['27cf', 'SalesStatistics~31ecd969'],
        ]) {
            const factory = baselineFactories[id].find(factory => factory.chunk === chunk);
            factory.require = factory.require.filter(dependency => dependency !== '1da1' && dependency !== '96cf');
        }
        // These credit, statement and payment factories use native async functions.
        for (const [id, chunk] of [
            ['65e9', 'BalanceDetails1~f71cff67'],
            ['c9e0', 'BusinessStatement~31ecd969'],
            ['f825', 'CreditManagement~31ecd969'],
            ['faa5', 'CurrencySettings~31ecd969'],
            ['6334', 'CustomerCredit~31ecd969'],
            ['ae17', 'PaymentInterface~f71cff67'],
        ]) {
            const factory = baselineFactories[id].find(factory => factory.chunk === chunk);
            factory.require = factory.require.filter(dependency => dependency !== '1da1' && dependency !== '96cf');
        }
        // These DCIM, server and API views no longer use the async helpers.
        for (const [id, chunk] of [
            ['2229', 'DcimServer~31ecd969'],
            ['2370', 'dcim~31ecd969'],
            ['1f7a', 'AddServer~31ecd969'],
            ['fdc9', 'ApiLog~31ecd969'],
            ['fdb8', 'ApiSetUp~f71cff67'],
            ['71f4', 'DcimLog~31ecd969'],
            ['5fbe', 'DcimServerView~f71cff67'],
            ['8e8d', 'DcimTraffic~31ecd969'],
            ['376e', 'ServerSettings~31ecd969'],
            ['e485', 'SourceApi~f71cff67'],
            ['4fa8', 'dcim~31ecd969'],
            ['59d9', 'dcim~31ecd969'],
            ['6aae', 'dcim~31ecd969'],
        ]) {
            const factory = baselineFactories[id].find(factory => factory.chunk === chunk);
            factory.require = factory.require.filter(dependency => dependency !== '1da1' && dependency !== '96cf');
        }
        // These work-order, contract and custom-field views no longer use the async helpers.
        for (const [id, chunk] of [
            ['40ef', 'NewWorkOrderDept~31ecd969'],
            ['e653', 'WorkOrderDept~f71cff67'],
            ['47bf', 'WorkOrderRules~31ecd969'],
            ['5a4e', 'WorkOrderStatus~f71cff67'],
            ['780a', 'taskQueue~31ecd969'],
            ['4cdc', 'taskQueue~31ecd969'],
            ['4e28', 'taskQueue~31ecd969'],
            ['a505', 'CustomerAnnex~31ecd969'],
            ['d0fe', 'AddCustomFields~f71cff67'],
            ['e2e3', 'AddCustomTemplateFields~f71cff67'],
            ['0f2a', 'CustomTemplateFields~f71cff67'],
            ['9094', 'CustomerCustom~f71cff67'],
            // These log and notification views no longer use the async helpers.
            ['f432', 'SystemAdminLog~31ecd969'],
            ['6001', 'SystemLog~31ecd969'],
            ['b8ce', 'CustomerLog~31ecd969'],
            ['b4b7', 'LogCleanup~f71cff67'],
            ['16be', 'InformLog~31ecd969'],
            ['4ca5', 'StationLetterLog~31ecd969'],
            ['099b', 'ResourceRool~31ecd969'],
            ['8b1d', 'CustomerStationLetterList~31ecd969'],
            // These task scheduling views no longer use the async helpers.
            ['c95f', 'TaskQueue~31ecd969'],
            ['0d1f', 'statisticstaskQueue~31ecd969'],
            ['1185', 'TimingResults~31ecd969'],
            ['5b02', 'automaticTaskLog~31ecd969'],
            ['343a', 'AdminEdit~31ecd969'],
            ['b98d', 'AdminManagement~f71cff67'],
            ['7db2', 'PermissionsEdit~31ecd969'],
            ['42e6', 'PermissionsManagment~f71cff67'],
            ['729a', 'PromoCode~31ecd969'],
            ['5486', 'PromoCodeAdd~31ecd969'],
            ['c184', 'CustomerLevel~31ecd969'],
            ['5cdc', 'FollowStatus~31ecd969'],
            ['7ec9', 'ResourceRool~31ecd969'],
            ['9c2b', 'ResourceRool~31ecd969'],
            ['8b5e', 'ResourceRool~31ecd969'],
            ['f3fd', 'ResourceRool~31ecd969'],
            ['0299', 'refundDetail~f71cff67'],
            ['2634', 'assistApply~f71cff67'],
            ['b8b5', 'assistDetail~f71cff67'],
            ['7e95', 'ssistantAudit~31ecd969'],
            ['4b27', 'CancelRequest~f71cff67'],
            ['551f2', 'CustomerCancelReq~31ecd969'],
            ['4d11', 'WithdrawalAudit~f71cff67'],
            ['a0d2', 'blackList~f71cff67'],
            ['1e1f', 'businessManagement~31ecd969'],
            ['29d6', 'commodityManagement~31ecd969'],
            ['0057', 'GroupList~f71cff67'],
            ['e46f', 'ProductRevenue~f71cff67'],
        ]) {
            const factory = baselineFactories[id].find(factory => factory.chunk === chunk);
            factory.require = factory.require.filter(dependency => dependency !== '1da1' && dependency !== '96cf');
        }
        // SupplierRenewalOrder copies search parameters with native object spread.
        const supplierRenewalOrder = baselineFactories['035f'][0];
        supplierRenewalOrder.require = supplierRenewalOrder.require.filter(dependency => dependency !== '5530');
        // ProductServer sends partial product updates through the existing admin client.
        baselineFactories['1cb9'][0].require = [...baselineFactories['1cb9'][0].require, 'a27e'].sort();
        const layoutDependencies = baselineFactories['7abe'][0].require;
        const layoutParts = ['7abe', 'admin-layout-top', 'admin-layout-aside', 'admin-menu'];
        assert.deepEqual([...new Set(layoutParts.flatMap(id => candidateFactories[id][0].require))]
            .filter(id => !layoutParts.includes(id)).sort(),
        [...new Set([...layoutDependencies.filter(id => id !== 'f6b0'), 'a27e'])].sort(),
        'Layout responsibilities preserve external dependencies while removing the unused search helper');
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
        for (const id of ['4328', 'cee4', '2ef0', 'c1df']) {
            baselineFactories[id][0].require = [];
            assert.notEqual(compiled.modules[id][0].factorySha256, baseline.modules[id][0].factorySha256);
        }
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
            if (file.startsWith('themes/') && file.endsWith('.tpl')) {
                assert.ok(!Object.hasOwn(filesAfter, file), 'Retired template excluded from the release: ' + file);
                continue;
            }
            assert.equal(filesAfter[file], digest, file);
        }

        const references = staticReferences(candidate, compiled);
        const retainedReferenceInventory = {...baseline, chunks: Object.fromEntries(Object.entries(baseline.chunks).filter(([chunk]) => !retiredChunks.includes(chunk)))};
        assert.deepEqual(references, staticReferences(directory, retainedReferenceInventory));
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
