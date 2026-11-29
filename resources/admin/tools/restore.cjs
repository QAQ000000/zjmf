const fs = require('node:fs');
const path = require('node:path');
const {parseArgs} = require('node:util');
const {parse} = require('@babel/parser');
const generate = require('@babel/generator').default;
const traverse = require('@babel/traverse').default;
const {assertOutputDirectory, inspectBaseline, readFactory, selectBaseline} = require('./baseline.cjs');
const {sha256} = require('./webpack-inventory.cjs');
const {recoverStyles} = require('./styles.cjs');
const {targets} = require('./targets.cjs');
const {findRenderPairs, restoreTemplate} = require('./vue-restore.cjs');

const renderPlaceholder = '__adminRender';
const staticPlaceholder = '__adminStaticRenderFns';

function replaceRanges(source, changes) {
    let previous = source.length;
    const descending = changes.slice().sort((left, right) => right.start - left.start);
    for (const {start, end, text} of descending) {
        if (start < 0 || end > previous || start > end) throw new Error('Overlapping or invalid source replacements');
        source = source.slice(0, start) + text + source.slice(end);
        previous = start;
    }
    return source;
}

function formatFactory(source, names = {}) {
    const ast = parse('(' + source + ')');
    const expression = ast.program.body[0].expression;
    traverse(ast, {
        FunctionExpression(factory) {
            if (factory.node !== expression) return;
            const parameters = ['module', 'exports', 'requireModule'];
            for (const [index, parameter] of factory.node.params.entries()) {
                if (parameter.name !== parameters[index]) factory.scope.rename(parameter.name, parameters[index]);
            }
            for (const [original, readable] of Object.entries(names)) {
                factory.scope.rename(original, readable);
            }
            factory.stop();
        },
    });
    return 'export default ' + generate(expression, {comments: true}).code + '\n';
}

function assetModules(inventory, directory) {
    const assets = {};
    for (const [id, definitions] of Object.entries(inventory.modules)) {
        const sources = definitions.map(definition => readFactory(directory, definition));
        const values = sources.map(source =>
            source.match(/^function\([^)]*\)\{[\w$]+\.exports=[\w$]+\.p\+"((?:img|fonts|media)\/[^"]+)"\}$/)?.[1]
        );
        if (values[0] && values.every(value => value === values[0])) assets[id] = values[0];
    }
    return assets;
}

function generateIndex(directory) {
    const original = fs.readFileSync(path.join(directory, 'index.html'), 'utf8');
    const css = /(?:<link href=css\/[^>]+>)+/;
    const scripts = /(?:<script src=js\/[^>]+><\/script>)+/;
    if (!css.test(original) || !scripts.test(original)) throw new Error('Baseline HTML entry groups differ');
    return original
        .replace(css, '\n<!-- ADMIN_STYLES -->\n')
        .replace(scripts, '\n<!-- ADMIN_SCRIPTS -->\n') + '\n';
}

function sourceNotes(definition) {
    return '// Baseline module ' + definition.id + ' in ' + definition.file + ':' +
        definition.range.start.slice(0, 2).join(':') + '\n';
}

function recoverComponent(source, definition, target, index) {
    const pairs = findRenderPairs(source);
    if (pairs.length === 0) throw new Error('Expected a Vue component in module ' + definition.id);
    const replacements = [];
    const views = [];
    const blocks = [];
    const fallback = [];
    for (const [renderIndex, pair] of pairs.entries()) {
        const {renderRange, staticRange, scopeId, requireName} = pair;
        const result = restoreTemplate({
            render: source.slice(...renderRange),
            staticRenderFns: source.slice(...staticRange),
            requireName,
            assets: index.assets,
        });
        const scope = scopeId && (scopeId.startsWith('data-v-') ? scopeId : 'data-v-' + scopeId);
        if (result.template === null) {
            views.push({index: renderIndex, template: false, scope, reason: result.reason});
            fallback.push('// Render ' + renderIndex + ' provenance: ' + result.reason.replace(/\s+/g, ' '));
            continue;
        }
        const tag = renderIndex === 0 ? 'template' : 'legacy-template';
        const attribute = renderIndex === 0 ? '' : ' index="' + renderIndex + '"';
        blocks.push('<' + tag + attribute + '>\n' + result.template + '\n</' + tag + '>\n');
        views.push({index: renderIndex, template: true, scope, assets: result.assets});
        replacements.push(
            {start: renderRange[0], end: renderRange[1], text: renderPlaceholder + renderIndex},
            {start: staticRange[0], end: staticRange[1], text: staticPlaceholder + renderIndex},
        );
    }
    source = replaceRanges(source, replacements);
    const scope = views[0].scope;
    const css = target.css ? index.inventory.chunks[target.css]?.css : null;
    let styles = '';
    let cssSha256 = null;
    if (target.css) {
        if (!css || !scope) throw new Error('Missing CSS provenance for ' + definition.id);
        const content = fs.readFileSync(path.join(index.directory, css), 'utf8');
        cssSha256 = sha256(content);
        styles = recoverStyles(content, scope, css).map(block =>
            '\n<style' + (block.scoped ? ' scoped' : '') + '>\n' + block.content + '</style>\n').join('');
    }
    return {
        source: blocks.join('\n') + (blocks.length ? '\n' : '') + '<script>\n' + sourceNotes(definition) +
            (fallback.length ? fallback.join('\n') + '\n' : '') +
            formatFactory(source, target.names) + '</script>\n' + styles,
        component: {views, scope, css, cssSha256},
    };
}

function recoverSources(directory, output, revision) {
    output = assertOutputDirectory(output, directory);
    const inventory = inspectBaseline(directory, revision);
    if (inventory.missing.length || inventory.missingRequires.length) {
        throw new Error('Baseline module graph has unresolved files or requires');
    }
    const index = {inventory, directory, assets: assetModules(inventory, directory)};
    const manifest = {baseline: revision, entrySha256: sha256(fs.readFileSync(path.join(directory, 'index.html'))), modules: []};
    fs.mkdirSync(output, {recursive: true});
    fs.writeFileSync(path.join(output, 'index.html'), generateIndex(directory));
    for (const target of targets) {
        const definitions = inventory.modules[target.id];
        if (definitions?.length !== 1) throw new Error('Ambiguous or missing F1 module ' + target.id);
        const definition = definitions[0];
        const raw = readFactory(directory, definition);
        const component = target.path.endsWith('.vue') ? recoverComponent(raw, definition, target, index) : null;
        const filename = path.join(output, target.path);
        fs.mkdirSync(path.dirname(filename), {recursive: true});
        fs.writeFileSync(filename, component?.source ?? sourceNotes(definition) + formatFactory(raw, target.names));
        manifest.modules.push({
            id: target.id, source: target.path, original: definition.file,
            factorySha256: definition.factorySha256,
            ...(component ? {component: component.component} : {}),
        });
    }
    fs.writeFileSync(path.join(output, 'restore-manifest.json'), JSON.stringify(manifest, null, 2) + '\n');
    return manifest;
}

if (require.main === module) {
    const {values} = parseArgs({
        options: {tag: {type: 'string'}, source: {type: 'string'}, output: {type: 'string'}},
    });
    selectBaseline(values, (directory, revision) => {
        if (!values.output) throw new Error('Specify a temporary --output directory');
        const output = path.resolve(values.output);
        const manifest = recoverSources(directory, output, revision);
        process.stdout.write('Recovered ' + manifest.modules.length + ' source modules in ' + output + '\n');
    }).catch(error => { process.stderr.write(error.stack + '\n'); process.exitCode = 1; });
}

module.exports = {replaceRanges, renderPlaceholder, staticPlaceholder, recoverSources};
