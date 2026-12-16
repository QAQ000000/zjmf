const fs = require('node:fs');
const path = require('node:path');
const {parseArgs} = require('node:util');
const {parse} = require('@babel/parser');
const {minify} = require('terser');
const {parseComponent} = require('vue-template-compiler');
const {chartEntryId, compileChartFactory, frozenChartFactories} = require('./chart-vendor.cjs');
const {assertOutputDirectory, inspectBaseline, readFactory, selectBaseline} = require('./baseline.cjs');
const {flattenRoutes, sha256} = require('./webpack-inventory.cjs');
const {editorRoot, expectedFiles, snapshot} = require('./release-assets.cjs');
const {compileTemplate} = require('./vue-restore.cjs');
const {compileStylesheet, parseStyleSource} = require('./styles.cjs');
const {readManifest, readSource} = require('./source-files.cjs');
const {isApplicationFactory} = require('./targets.cjs');
const {replaceRanges, renderPlaceholder, staticPlaceholder} = require('./restore.cjs');

const sourceDirectory = path.resolve(__dirname, '../src');
const preservedAssets = ['config.js', 'lang', 'country', 'themes', 'favicon.ico', 'fonts', 'img', 'media'];

function replaceOnce(source, search, replacement) {
    if (!source.includes(search) || source.indexOf(search) !== source.lastIndexOf(search)) {
        throw new Error('Expected one occurrence of ' + search);
    }
    return source.replace(search, () => replacement);
}

function extensionRoutes(source, extensions) {
    const tree = parse('(' + source + ')', {sourceType: 'script'});
    let routes;
    const visit = node => {
        if (!node || typeof node !== 'object') return;
        if (node.type === 'VariableDeclarator' && node.id?.name === 'routes') routes = node.init;
        for (const [key, value] of Object.entries(node)) {
            if (['loc', 'comments', 'tokens'].includes(key)) continue;
            if (Array.isArray(value)) value.forEach(visit);
            else if (value && typeof value === 'object') visit(value);
        }
    };
    visit(tree);
    const property = (node, key) => node?.properties?.find(item => (item.key.name ?? item.key.value) === key)?.value;
    const layout = routes?.elements?.find(node => property(node, 'path')?.value === '/');
    const children = property(layout, 'children');
    if (!children || children.type !== 'ArrayExpression') throw new Error('Expected the admin layout route');
    const existing = new Set(children.elements.map(node => '/' + property(node, 'path')?.value));
    const additions = extensions.filter(item => item.route && !existing.has(item.route)).map(({route, id, chunk}) =>
        '{path:' + JSON.stringify(route.slice(1)) + ',name:' + JSON.stringify(id) +
        ',component:function(){return requireModule.e(' + JSON.stringify(chunk) + ').then(requireModule.bind(null,' + JSON.stringify(id) + '))}}');
    const offset = children.end - 2;
    return source.slice(0, offset) + (children.elements.length && additions.length ? ',' : '') + additions.join(',') + source.slice(offset);
}

function compileComponent(file, source, component) {
    const descriptor = parseComponent(source, {deindent: false});
    if (!descriptor.script || Boolean(descriptor.template) !== component.views[0].template) {
        throw new Error('Unexpected SFC structure in ' + file);
    }
    let script = descriptor.script.content;
    const nested = descriptor.customBlocks.filter(block => block.type === 'legacy-template');
    for (const view of component.views.filter(view => view.template)) {
        const template = view.index === 0 ? descriptor.template :
            nested.find(block => block.attrs.index === String(view.index));
        if (!template) throw new Error('Missing recovered template ' + view.index + ' in ' + file);
        const options = {assets: view.assets, requireName: view.requireName, functional: view.functional};
        let compiled;
        try {
            compiled = compileTemplate(template.content, {...options, slotHashes: view.slotHashes});
        } catch (error) {
            // Intentional template edits can change the conditional scoped-slot count.
            if (!view.slotHashes || !/Scoped slot hash count differs/.test(error.message)) throw error;
            compiled = compileTemplate(template.content, options);
        }
        script = replaceOnce(script, renderPlaceholder + view.index, compiled.render);
        script = replaceOnce(script, staticPlaceholder + view.index, compiled.staticRenderFns);
    }
    return script;
}

function readFactories(file, module) {
    const source = readSource(file);
    const script = module.component ? compileComponent(file, source, module.component) : source;
    const ast = parse(script, {sourceType: 'module'});
    const statements = ast.program.body.filter(node => node.type !== 'EmptyStatement');
    if (statements.length !== 1 || statements[0]?.type !== 'ExportDefaultDeclaration') {
        throw new Error('Expected exported module factories in ' + file);
    }
    const {declaration} = statements[0];
    const slice = node => script.slice(node.start, node.end);
    if (declaration.type === 'ObjectExpression') {
        return new Map(declaration.properties.map(property => [property.key.value, slice(property.value)]));
    }
    if (!['FunctionDeclaration', 'FunctionExpression'].includes(declaration.type)) {
        throw new Error('Expected a module factory in ' + file);
    }
    return new Map([[null, slice(declaration)]]);
}

function retiredFactoryRanges(source, definitions) {
    const pending = new Set(definitions.map(item => item.range.start[2]));
    const ranges = [];
    const visit = node => {
        if (!node || typeof node !== 'object') return;
        if (node.type === 'ObjectExpression') {
            const properties = node.properties;
            for (let start = 0; start < properties.length; start++) {
                if (!pending.delete(properties[start].value?.start)) continue;
                let end = start;
                while (end + 1 < properties.length && pending.delete(properties[end + 1].value?.start)) end++;
                const previous = properties[start - 1];
                const next = properties[end + 1];
                ranges.push(next ? {start: properties[start].start, end: next.start, text: ''}
                    : {start: previous?.end ?? properties[start].start, end: properties[end].end, text: ''});
                start = end;
            }
        }
        for (const [key, value] of Object.entries(node)) {
            if (['loc', 'comments', 'tokens'].includes(key)) continue;
            if (Array.isArray(value)) value.forEach(visit);
            else if (value && typeof value === 'object') visit(value);
        }
    };
    visit(parse(source, {sourceType: 'script'}));
    if (pending.size) throw new Error('Missing retired factory properties at ' + [...pending].join(', '));
    return ranges;
}

async function compileFactory(source) {
    const result = await minify('const factory = ' + source, {compress: false, mangle: false});
    const output = parse(result.code).program.body[0].declarations[0].init;
    return result.code.slice(output.start, output.end);
}

function inlineAdminRichContent(source) {
    const marker = '__adminRichContent';
    if (!source.includes(marker)) return source;
    const purify = fs.readFileSync(require.resolve('dompurify'), 'utf8').replace(/^\/\/# sourceMappingURL=.*$/m, '');
    const policy = fs.readFileSync(path.resolve(__dirname, '../runtime/rich-content.cjs'), 'utf8');
    const inlineModule = body => '(function () { const module = {exports: {}};\n' + body + '\nreturn module.exports; })()';
    return replaceOnce(source, marker, inlineModule(policy) + '(' + inlineModule(purify) + ', document)');
}

function withContentHash(file, content) {
    return file.replace(/\.[0-9a-f]{8}\.(js|css)$/, '.' + sha256(content).slice(0, 8) + '.$1');
}

function writeAsset(output, file, content) {
    const destination = path.join(output, file);
    fs.mkdirSync(path.dirname(destination), {recursive: true, mode: 0o755});
    fs.writeFileSync(destination, content, {mode: 0o644});
}

function remapRuntime(source, inventory, replacements, retiredChunks) {
    for (const [id, chunk] of Object.entries(inventory.chunks)) {
        if (!chunk.runtimeMapped) continue;
        for (const file of [chunk.file, chunk.css]) {
            const replacement = replacements.get(file);
            if (!replacement) continue;
            const previousHash = file.split('.').at(-2);
            const nextHash = replacement.file.split('.').at(-2);
            if (previousHash === nextHash) continue;
            source = replaceOnce(source, JSON.stringify(id) + ':"' + previousHash + '"',
                JSON.stringify(id) + ':"' + nextHash + '"');
        }
    }
    const counts = Object.fromEntries(retiredChunks.map(chunk => [chunk, 0]));
    const ranges = [];
    const visit = node => {
        if (!node || typeof node !== 'object') return;
        if (node.type === 'ObjectExpression') {
            const properties = node.properties;
            for (let start = 0; start < properties.length; start++) {
                if (!Object.hasOwn(counts, properties[start].key?.value)) continue;
                let end = start;
                while (end < properties.length && Object.hasOwn(counts, properties[end].key?.value)) {
                    counts[properties[end].key.value]++;
                    end++;
                }
                const previous = properties[start - 1];
                const next = properties[end];
                ranges.push(next ? {start: properties[start].start, end: next.start, text: ''}
                    : {start: previous?.end ?? properties[start].start, end: properties[end - 1].end, text: ''});
                start = end - 1;
            }
        }
        for (const [key, value] of Object.entries(node)) {
            if (['loc', 'comments', 'tokens'].includes(key)) continue;
            if (Array.isArray(value)) value.forEach(visit);
            else if (value && typeof value === 'object') visit(value);
        }
    };
    visit(parse(source, {sourceType: 'script'}));
    for (const chunk of retiredChunks) {
        const expected = indexChunkMappings(inventory.chunks[chunk]);
        if (counts[chunk] !== expected) throw new Error('Expected the JS/CSS name and hash mappings for retired chunk ' + chunk);
    }
    return replaceRanges(source, ranges);
}

function indexChunkMappings(chunk) {
    return chunk.css ? 5 : 4;
}

function copyEditorAssets(target, baseline) {
    const source = path.resolve(__dirname, '../node_modules/hugerte');
    const {version} = JSON.parse(fs.readFileSync(path.join(source, 'package.json'), 'utf8'));
    const editor = `${editorRoot}/${version}`;
    const output = path.join(target, editor);
    fs.mkdirSync(output, {recursive: true, mode: 0o755});
    for (const file of ['hugerte.min.js', 'license.txt', 'icons', 'models', 'plugins', 'skins', 'themes']) {
        fs.cpSync(path.join(source, file), path.join(output, file), {
            recursive: true,
            filter: filename => fs.statSync(filename).isDirectory() || /(?:license\.txt|\.woff2?)$/.test(filename)
                || (/\.(?:js|css)$/.test(filename)
                    && !fs.existsSync(filename.replace(/\.(js|css)$/, '.min.$1'))),
        });
    }
    for (const language of ['zh_CN', 'zh_TW']) {
        const relative = `langs/${language}.js`;
        const original = fs.readFileSync(path.join(baseline, 'tinymce', relative), 'utf8');
        const words = JSON.parse(original.slice(original.indexOf('{'), original.lastIndexOf('}') + 1));
        for (const [key, old] of [['Insert/Edit Image', 'Insert/edit image'], ['Source Code', 'Source code']]) {
            words[key] ??= words[old];
        }
        writeAsset(target, `${editor}/${relative}`, `hugerte.addI18n(${JSON.stringify(language)}, ${JSON.stringify(words)});\n`);
    }
    writeAsset(target, `${editor}/langs/license.txt`, fs.readFileSync(path.join(baseline, 'tinymce/license.txt')));
    return editor;
}

function emitEntry(template, initialAssets, replacements, hasFavicon, editor) {
    const legacyIcon = '<link rel=icon href=favicon.ico>';
    if (!hasFavicon && template.includes(legacyIcon)) {
        template = replaceOnce(template, legacyIcon, '<link rel="icon" href="data:,">');
    }
    const css = [];
    const js = [`<script src="${editor}/hugerte.min.js"></script>`];
    for (const asset of initialAssets) {
        const replacement = replacements.get(asset.file);
        const url = replacement ? replacement.file + (asset.url.includes('?v=') ?
            '?v=' + sha256(replacement.content).slice(0, 8) : '') : asset.url;
        if (asset.tag === 'link') css.push('<link href="' + url + '" rel="stylesheet">');
        else js.push('<script src="' + url + '"></script>');
    }
    template = replaceOnce(template, '<!-- ADMIN_STYLES -->', css.join('\n'));
    return replaceOnce(template, '<!-- ADMIN_SCRIPTS -->', js.join('\n'));
}

async function buildAdmin(directory, output, revision, sources = sourceDirectory) {
    const target = assertOutputDirectory(output, directory);
    const sourceManifest = readManifest(sources);
    const extensionManifest = path.join(sources, 'admin-extensions.json');
    const extensions = fs.existsSync(extensionManifest) ? JSON.parse(fs.readFileSync(extensionManifest, 'utf8')).modules : [];
    const index = inspectBaseline(directory, revision);
    const retiredChunks = sourceManifest.retiredChunks ?? [];
    const retiredDefinitions = sourceManifest.retiredFactories ?? [];
    const retiredFactory = item => retiredChunks.includes(item.chunk)
        || retiredDefinitions.some(definition => definition.chunk === item.chunk && definition.id === item.id);
    const retiredFactories = Object.values(index.modules).flat().filter(retiredFactory);
    const retiredStyles = new Set(retiredChunks.map(chunk => index.chunks[chunk]?.css).filter(Boolean));
    if (retiredChunks.some(chunk => !index.chunks[chunk] || index.chunks[chunk].initialScript)
        || retiredDefinitions.some(({chunk, id}) => retiredChunks.includes(chunk)
            || index.modules[id]?.filter(item => item.chunk === chunk).length !== 1)) {
        throw new Error('Retired assets must identify existing async chunks or individual factories');
    }
    if (index.missing.length || index.missingRequires.length ||
        (revision !== null && revision !== sourceManifest.baseline) ||
        sha256(fs.readFileSync(path.join(directory, 'index.html'))) !== sourceManifest.entrySha256) {
        throw new Error('Baseline has changed since the checked-in sources were recovered');
    }
    const replacements = new Map();
    const factoryChanges = new Map();
    const originalFiles = new Map();
    const compiledSources = new Map();
    const expectedDefinitions = Object.values(index.modules).flat().filter(item =>
        isApplicationFactory(item) && !retiredFactory(item));
    for (const module of sourceManifest.modules) {
        const definition = index.modules[module.id]?.find(item =>
            item.file === module.original && item.registrationIndex === module.registrationIndex &&
            item.factorySha256 === module.factorySha256
        );
        if (!definition || !isApplicationFactory(definition)) throw new Error('Baseline factory changed for ' + module.id);
        readFactory(directory, definition, originalFiles);
        const file = path.join(sources, module.source);
        if (!compiledSources.has(file)) compiledSources.set(file, readFactories(file, module));
        const source = compiledSources.get(file).get(module.exportKey ?? null);
        if (!source) throw new Error('Missing recovered factory ' + module.id + ' in ' + file);
        const changes = factoryChanges.get(definition.file) ?? [];
        changes.push({
            start: definition.range.start[2],
            end: definition.range.end[2],
            text: await compileFactory(module.id === '56d7' ? inlineAdminRichContent(source) :
                module.id === 'a18c' ? extensionRoutes(source, extensions) : source),
        });
        factoryChanges.set(definition.file, changes);
    }
    if (expectedDefinitions.length !== sourceManifest.modules.length) {
        throw new Error('Source manifest does not cover every application factory');
    }
    // These frozen webpack entries use CommonJS exports. Replace the actual browser
    // factories; updating the npm lock alone leaves the original implementations live.
    for (const [id, asset] of Object.entries({
        '4328': 'qs/dist/qs.js', cee4: 'axios/dist/axios.min.js',
        '2ef0': 'lodash/lodash.min.js', c1df: 'moment/min/moment.min.js',
    })) {
        const [entry] = index.modules[id];
        const body = fs.readFileSync(path.join(__dirname, '../node_modules', asset), 'utf8')
            .replace(/^\/\/# sourceMappingURL=.*$/gm, '');
        const changes = factoryChanges.get(entry.file) ?? [];
        changes.push({start: entry.range.start[2], end: entry.range.end[2],
            text: `function(module,exports){\n${body}\n}`});
        factoryChanges.set(entry.file, changes);
    }
    const [chartEntry] = index.modules[chartEntryId];
    const chartChanges = factoryChanges.get(chartEntry.file) ?? [];
    chartChanges.push({start: chartEntry.range.start[2], end: chartEntry.range.end[2], text: await compileChartFactory()});
    factoryChanges.set(chartEntry.file, chartChanges);
    const retiredChartFactories = frozenChartFactories(index);
    for (const [file, definitions] of Object.entries(Object.groupBy(
        [...retiredFactories.filter(item => !retiredChunks.includes(item.chunk)), ...retiredChartFactories], item => item.file,
    ))) {
        const changes = factoryChanges.get(file) ?? [];
        changes.push(...retiredFactoryRanges(fs.readFileSync(path.join(directory, file), 'utf8'), definitions));
        factoryChanges.set(file, changes);
    }
    // Insert at a shared anchor in reverse so each chunk follows the manifest order.
    for (const extension of extensions.toReversed()) {
        const {id, chunk, source} = extension;
        const targetChunk = index.chunks[chunk];
        const registration = targetChunk?.registrations.at(-1);
        const anchor = index.modules[registration?.modules.at(-1)]?.find(definition =>
            definition.chunk === chunk && definition.registrationIndex === targetChunk.registrations.length - 1
        );
        if (!anchor || index.modules[id]) throw new Error('Invalid extension registration for ' + id);
        const component = path.extname(source) === '.vue' ? {views: [{index: 0, template: true}]} : undefined;
        const factory = readFactories(path.join(sources, source), {component}).get(null);
        const changes = factoryChanges.get(anchor.file) ?? [];
        const offset = anchor.range.end[2];
        changes.push({start: offset, end: offset, text: ',' + JSON.stringify(id) + ':' + await compileFactory(factory)});
        factoryChanges.set(anchor.file, changes);
    }

    for (const stylesheet of sourceManifest.styles) {
        const {original, sha256: fingerprint, source} = stylesheet;
        if (sha256(fs.readFileSync(path.join(directory, original))) !== fingerprint) {
            throw new Error('Baseline stylesheet changed for ' + original);
        }
        const file = path.join(sources, source);
        const blocks = parseStyleSource(fs.readFileSync(file, 'utf8'), file, sources);
        const css = compileStylesheet(blocks, original);
        replacements.set(original, {file: withContentHash(original, css), content: css});
    }
    if (replacements.size !== index.count.selectedCssFiles - retiredStyles.size) {
        throw new Error('Source manifest does not cover every effective stylesheet');
    }
    const runtime = index.runtimeFiles.app.file;
    for (const [file, changes] of factoryChanges) {
        if (file === runtime) continue;
        const content = replaceRanges(fs.readFileSync(path.join(directory, file), 'utf8'), changes);
        replacements.set(file, {file: withContentHash(file, content), content});
    }
    const initialRuntime = fs.readFileSync(path.join(directory, runtime), 'utf8');
    const runtimeContent = remapRuntime(replaceRanges(initialRuntime, factoryChanges.get(runtime) ?? []), index, replacements, retiredChunks);
    replacements.set(runtime, {file: withContentHash(runtime, runtimeContent), content: runtimeContent});

    fs.mkdirSync(target, {recursive: true, mode: 0o755});
    fs.chmodSync(target, 0o755);
    for (const asset of preservedAssets) {
        const original = path.join(directory, asset);
        if (fs.existsSync(original)) {
            fs.cpSync(original, path.join(target, asset), {
                recursive: true,
                // The frozen admin themes predate the Blade migration.
                filter: filename => asset !== 'themes' || !filename.endsWith('.tpl'),
            });
        }
    }
    const editor = copyEditorAssets(target, directory);
    const assets = new Set([
        ...index.initialAssets.map(asset => asset.file),
        ...Object.entries(index.chunks).filter(([name]) => !retiredChunks.includes(name))
            .flatMap(([, chunk]) => [chunk.file, chunk.css].filter(Boolean)),
    ]);
    for (const file of assets) {
        const replacement = replacements.get(file);
        writeAsset(target, replacement?.file ?? file, replacement?.content ?? fs.readFileSync(path.join(directory, file)));
    }
    const html = emitEntry(
        fs.readFileSync(path.join(sources, 'index.html'), 'utf8'),
        index.initialAssets,
        replacements,
        fs.existsSync(path.join(target, 'favicon.ico')), editor,
    );
    writeAsset(target, 'index.html', html);
    const candidate = inspectBaseline(target);
    const routes = flattenRoutes(candidate.routes);
    const addedRoutes = extensions.filter(extension => extension.route);
    const retiredRoutes = flattenRoutes(index.routes).filter(route =>
        route.loadChunk?.some(chunk => retiredChunks.includes(chunk)));
    if (candidate.missing.length || candidate.missingRequires.length ||
        candidate.count.routeRecords !== index.count.routeRecords + addedRoutes.length - retiredRoutes.length ||
        candidate.count.factories !== index.count.factories + extensions.length - retiredFactories.length - retiredChartFactories.length ||
        retiredRoutes.some(retired => routes.some(route => route.fullPath === retired.fullPath)) ||
        retiredChunks.some(chunk => candidate.chunks[chunk]) ||
        extensions.some(({id, chunk}) => candidate.modules[id]?.length !== 1 || candidate.modules[id][0].chunk !== chunk) ||
        addedRoutes.some(({id, chunk, route}) => !routes.some(({fullPath, moduleId, loadChunk}) =>
            fullPath === route && moduleId === id && loadChunk.includes(chunk))) ||
        candidate.count.selectedCssFiles !== index.count.selectedCssFiles - retiredStyles.size || candidate.targetMismatch.length) {
        throw new Error('Candidate changed or lost required routes, modules or assets');
    }
    const files = expectedFiles(target, candidate);
    const manifest = {
        baseline: sourceManifest.baseline,
        entrySha256: sha256(html),
        assets: snapshot(target, files.managed),
        protectedAssets: snapshot(target, files.protected),
        references: files.referenced,
        stats: candidate.count,
        coverage: sourceManifest.coverage,
        staticAssets: preservedAssets.filter(asset => fs.existsSync(path.join(target, asset))),
        rebuilt: Object.fromEntries([...replacements].map(([old, value]) => [old, value.file])),
        restoredModules: sourceManifest.modules.map(module => module.id),
        retiredChunks,
        retiredFactories: retiredDefinitions,
        extensions,
    };
    writeAsset(target, 'admin-build.json', JSON.stringify(manifest, null, 2) + '\n');
    return manifest;
}

if (require.main === module) {
    const {values} = parseArgs({
        options: {
            tag: {type: 'string'}, source: {type: 'string'}, output: {type: 'string'},
            'restored-source': {type: 'string'},
        },
    });
    selectBaseline(values, async (directory, revision) => {
        if (!values.output) throw new Error('Specify a temporary --output directory');
        const output = path.resolve(values.output);
        const sources = values['restored-source'] && path.resolve(values['restored-source']);
        const manifest = await buildAdmin(directory, output, revision, sources);
        process.stdout.write('Compiled ' + manifest.restoredModules.length + ' modules into ' + output + '\n');
    }).catch(error => { process.stderr.write(error.stack + '\n'); process.exitCode = 1; });
}

module.exports = {buildAdmin};
