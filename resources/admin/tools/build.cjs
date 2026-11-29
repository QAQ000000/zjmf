const fs = require('node:fs');
const path = require('node:path');
const {parseArgs} = require('node:util');
const {parse} = require('@babel/parser');
const generate = require('@babel/generator').default;
const {minify} = require('terser');
const {parseComponent} = require('vue-template-compiler');
const {assertOutputDirectory, inspectBaseline, readFactory, selectBaseline} = require('./baseline.cjs');
const {sha256} = require('./webpack-inventory.cjs');
const {compileTemplate} = require('./vue-restore.cjs');
const {compileStyles} = require('./styles.cjs');
const {replaceRanges, renderPlaceholder, staticPlaceholder} = require('./restore.cjs');

const sourceDirectory = path.resolve(__dirname, '../src');
const preservedAssets = ['config.js', 'lang', 'country', 'themes', 'tinymce', 'favicon.ico', 'fonts', 'img', 'media'];

function replaceOnce(source, search, replacement) {
    if (!source.includes(search) || source.indexOf(search) !== source.lastIndexOf(search)) {
        throw new Error('Expected one occurrence of ' + search);
    }
    return source.replace(search, () => replacement);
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
        const compiled = compileTemplate(template.content, {assets: view.assets, requireName: 'requireModule'});
        script = replaceOnce(script, renderPlaceholder + view.index, compiled.render);
        script = replaceOnce(script, staticPlaceholder + view.index, compiled.staticRenderFns);
    }
    const css = descriptor.styles.length ? compileStyles(descriptor.styles, component.scope, file) : null;
    if (Boolean(component.css) !== (css !== null)) throw new Error('Unexpected CSS ownership for ' + file);
    return {script, css};
}

async function compileFactory(source, file) {
    const ast = parse(source, {sourceType: 'module'});
    const statements = ast.program.body.filter(node => node.type !== 'EmptyStatement');
    const declaration = statements[0]?.declaration;
    if (statements.length !== 1 || statements[0]?.type !== 'ExportDefaultDeclaration' ||
        !['FunctionDeclaration', 'FunctionExpression'].includes(declaration?.type)) {
        throw new Error('Expected an exported module factory in ' + file);
    }
    const code = generate(declaration).code;
    const result = await minify('const factory = ' + code, {compress: false, mangle: false});
    const output = parse(result.code).program.body[0].declarations[0].init;
    return result.code.slice(output.start, output.end);
}

function withContentHash(file, content) {
    return file.replace(/\.[0-9a-f]{8}\.(js|css)$/, '.' + sha256(content).slice(0, 8) + '.$1');
}

function writeAsset(output, file, content) {
    const destination = path.join(output, file);
    fs.mkdirSync(path.dirname(destination), {recursive: true});
    fs.writeFileSync(destination, content);
}

function remapRuntime(source, inventory, replacements) {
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
    return source;
}

function emitEntry(template, initialAssets, replacements) {
    const css = [];
    const js = [];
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
    const sourceManifest = JSON.parse(fs.readFileSync(path.join(sources, 'restore-manifest.json'), 'utf8'));
    const index = inspectBaseline(directory, revision);
    if (index.missing.length || index.missingRequires.length ||
        (revision !== null && revision !== sourceManifest.baseline) ||
        sha256(fs.readFileSync(path.join(directory, 'index.html'))) !== sourceManifest.entrySha256) {
        throw new Error('Baseline has changed since the checked-in sources were recovered');
    }
    const replacements = new Map();
    const factoryChanges = new Map();
    for (const module of sourceManifest.modules) {
        const definition = index.modules[module.id]?.find(item =>
            item.file === module.original && item.factorySha256 === module.factorySha256
        );
        if (!definition) throw new Error('Baseline factory changed for ' + module.id);
        readFactory(directory, definition);
        const file = path.join(sources, module.source);
        const source = fs.readFileSync(file, 'utf8');
        const compiled = module.component ? compileComponent(file, source, module.component) : {script: source, css: null};
        if (compiled.css !== null) {
            const style = module.component.css;
            if (sha256(fs.readFileSync(path.join(directory, style))) !== module.component.cssSha256) {
                throw new Error('Baseline stylesheet changed for ' + module.id);
            }
            replacements.set(style, {file: withContentHash(style, compiled.css), content: compiled.css});
        }
        const changes = factoryChanges.get(definition.file) ?? [];
        changes.push({
            start: definition.range.start[2],
            end: definition.range.end[2],
            text: await compileFactory(compiled.script, file),
        });
        factoryChanges.set(definition.file, changes);
    }
    const runtime = index.runtimeFiles.app.file;
    for (const [file, changes] of factoryChanges) {
        if (file === runtime) continue;
        const content = replaceRanges(fs.readFileSync(path.join(directory, file), 'utf8'), changes);
        replacements.set(file, {file: withContentHash(file, content), content});
    }
    const initialRuntime = fs.readFileSync(path.join(directory, runtime), 'utf8');
    const runtimeContent = remapRuntime(replaceRanges(initialRuntime, factoryChanges.get(runtime) ?? []), index, replacements);
    replacements.set(runtime, {file: withContentHash(runtime, runtimeContent), content: runtimeContent});

    fs.mkdirSync(target, {recursive: true});
    for (const asset of preservedAssets) {
        const original = path.join(directory, asset);
        if (fs.existsSync(original)) fs.cpSync(original, path.join(target, asset), {recursive: true});
    }
    const assets = new Set([
        ...index.initialAssets.map(asset => asset.file),
        ...Object.values(index.chunks).flatMap(chunk => [chunk.file, chunk.css].filter(Boolean)),
    ]);
    for (const file of assets) {
        const replacement = replacements.get(file);
        writeAsset(target, replacement?.file ?? file, replacement?.content ?? fs.readFileSync(path.join(directory, file)));
    }
    const html = emitEntry(fs.readFileSync(path.join(sources, 'index.html'), 'utf8'), index.initialAssets, replacements);
    writeAsset(target, 'index.html', html);
    const candidate = inspectBaseline(target);
    if (candidate.missing.length || candidate.missingRequires.length ||
        candidate.count.routeRecords !== index.count.routeRecords ||
        candidate.count.factories !== index.count.factories) {
        throw new Error('Candidate changed or lost required routes, modules or assets');
    }
    const manifest = {
        baseline: sourceManifest.baseline,
        stats: candidate.count,
        rebuilt: Object.fromEntries([...replacements].map(([old, value]) => [old, value.file])),
        restoredModules: sourceManifest.modules.map(module => module.id),
    };
    writeAsset(target, 'admin-build.json', JSON.stringify(manifest, null, 2) + '\n');
    return manifest;
}

if (require.main === module) {
    const {values} = parseArgs({
        options: {tag: {type: 'string'}, source: {type: 'string'}, output: {type: 'string'}},
    });
    selectBaseline(values, async (directory, revision) => {
        if (!values.output) throw new Error('Specify a temporary --output directory');
        const output = path.resolve(values.output);
        const manifest = await buildAdmin(directory, output, revision);
        process.stdout.write('Compiled ' + manifest.restoredModules.length + ' modules into ' + output + '\n');
    }).catch(error => { process.stderr.write(error.stack + '\n'); process.exitCode = 1; });
}

module.exports = {buildAdmin};
