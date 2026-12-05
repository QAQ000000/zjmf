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
const {flattenRoutes, sha256} = require('../tools/webpack-inventory.cjs');
const {verifyTwiceConfirm, verifyVncConsole, verifyRetiredAddonMenus} = require('./page-patches.cjs');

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
        const extensions = require('../src/admin-extensions.json').modules;
        assert.throws(() => recoverSources(directory, checkedIn, revision), /empty output directory/);
        recoverSources(directory, regenerated, revision);
        const sourceFiles = snapshot(regenerated, true);
        const addedSources = ['admin-extensions.json', ...extensions.map(extension => extension.source)];
        const retiredSources = ['views/ModulePlugin.vue'];
        assert.deepEqual(Object.keys(snapshot(checkedIn)).sort(),
            [...Object.keys(sourceFiles).filter(file => !retiredSources.includes(file)), ...addedSources].sort(),
            'checked-in sources contain the active frozen restore plus the declared extensions');

        const manifest = JSON.parse(fs.readFileSync(path.join(regenerated, 'restore-manifest.json'), 'utf8'));
        const checkedInManifest = JSON.parse(fs.readFileSync(path.join(checkedIn, 'restore-manifest.json'), 'utf8'));
        manifest.retiredChunks = ['ModulePlugin~f71cff67'];
        manifest.modules = manifest.modules.filter(module => module.id !== '62b6');
        manifest.routes = manifest.routes.filter(route => route.fullPath !== '/module-plugin');
        manifest.coverage.views--;
        assert.deepEqual(manifest, checkedInManifest, 'active source provenance matches a fresh restore');
        const restoredIds = new Set(manifest.modules.map(module => module.id));
        assert.equal(manifest.modules.length, 1677);
        assert.equal(manifest.styles.length, 171);
        assert.equal(manifest.routes.length, 228);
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
        assert.equal(routes.length, 229);
        assert.deepEqual(routes.filter(route => route.fullPath !== '/upstream-expiry-monitor'),
            routeContracts(baseline).filter(route => route.fullPath !== '/module-plugin'));
        assert.equal(compiled.modules['62b6'], undefined);
        assert.equal(compiled.chunks['ModulePlugin~f71cff67'], undefined);
        assert.deepEqual(result.retiredChunks, ['ModulePlugin~f71cff67']);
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
        delete registrations["ModulePlugin~f71cff67"];
        for (const {id, chunk} of extensions) registrations[chunk].at(-1).modules.push(id);
        assert.deepEqual(registrationContracts(compiled), registrations);
        const baselineFactories = moduleContracts(baseline);
        delete baselineFactories["62b6"];
        const candidateFactories = moduleContracts(compiled);
        assert.deepEqual(Object.keys(candidateFactories).sort(),
            [...Object.keys(baselineFactories), ...extensions.map(extension => extension.id)].sort());
        assert.deepEqual(candidateFactories['upstream-expiry-monitor'][0].require, ['a27e']);
        assert.deepEqual(candidateFactories['admin-alert-contact'][0].require, []);
        assert.deepEqual(candidateFactories['admin-order-hosts'][0].require, ['a27e']);
        assert.deepEqual(candidateFactories['admin-order-actions'][0].require, []);
        for (const id of ['343a', '92cc']) {
            for (const factory of baselineFactories[id]) factory.require = [...factory.require, 'admin-alert-contact'].sort();
        }
        for (const id of ['4707', 'fb63']) {
            for (const factory of baselineFactories[id]) {
                factory.require = [...factory.require, 'admin-order-actions', 'admin-order-hosts'].sort();
            }
        }
        // CustomerProduct initializes its popover state with plain objects.
        const customerProduct = baselineFactories['2e50'][0];
        customerProduct.require = customerProduct.require.filter(id => id !== 'ade3');
        // The supported promotion review no longer loads the retired income payout API.
        baselineFactories['4d11'][0].require = baselineFactories['4d11'][0].require.filter(id => id !== '8bd6');
        const router = baselineFactories.a18c[0];
        router.require = [...router.require, 'admin-alert-contact'].sort();
        router.asyncModule = [...router.asyncModule.filter(id => id !== '62b6'), 'upstream-expiry-monitor'].sort();
        router.loadChunk = router.loadChunk.filter(chunk => chunk !== 'ModulePlugin~f71cff67');
        // Module 71bc uses the already-loaded admin client to POST the JNLP download.
        const jnlpModule = baselineFactories['71bc'].find(factory => factory.chunk === 'CustomerProductInnerpage~7d49c497');
        jnlpModule.require = [...jnlpModule.require, 'a27e'].sort();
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
                    const rule = '.log_file[data-v-7d93d0fc]{width:400px;';
                    assert.ok(original.toString().includes(rule));
                    assert.deepEqual(content, Buffer.from(original.toString().replace(rule, rule + 'max-width:100%;')));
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
        assert.deepEqual(references, staticReferences(directory, baseline));
        for (const asset of references) {
            assert.ok(fs.existsSync(path.join(candidate, asset)), 'Referenced static asset exists ' + asset);
        }
        for (const directory of ['img/', 'fonts/', 'media/']) {
            assert.ok(references.some(asset => asset.startsWith(directory)), 'References are checked in ' + directory);
        }
        context.diagnostic(references.length + ' local media and static references verified');

        await verifyVncConsole(candidate, compiled);
        await verifyTwiceConfirm(candidate, compiled);
        verifyRetiredAddonMenus(candidate, compiled);
        context.diagnostic('Admin VNC token forwarding and secondary verification passed');

        const root = path.resolve(__dirname, '../../..');
        for (const script of fs.readdirSync(path.join(root, 'tests/Frontend')).filter(file => file.endsWith('.cjs')).sort()) {
            const env = {...process.env, ZJMF_ADMIN_FRONTEND_DIR: candidate};
            const output = execFileSync(process.execPath, ['tests/Frontend/' + script], {cwd: root, env, encoding: 'utf8'});
            context.diagnostic(output.trim().split('\n').at(-1));
        }
    });
});
