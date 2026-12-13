const fs = require('node:fs');
const path = require('node:path');
const {parseArgs} = require('node:util');
const {parse} = require('@babel/parser');
const generate = require('@babel/generator').default;
const traverse = require('@babel/traverse').default;
const {assertOutputDirectory, inspectBaseline, readFactory, selectBaseline} = require('./baseline.cjs');
const {flattenRoutes, sha256} = require('./webpack-inventory.cjs');
const {recoverStylesheet, writeStyleSource} = require('./styles.cjs');
const {writeManifest} = require('./source-files.cjs');
const {isApplicationFactory, splitViews, targetSource} = require('./targets.cjs');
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

function formatFactory(source, target) {
    const ast = parse('(' + source + ')');
    const expression = ast.program.body[0].expression;
    if (target.renameParameters) {
        traverse(ast, {
            FunctionExpression(factory) {
                if (factory.node !== expression) return;
                const parameters = ['module', 'exports', 'requireModule'];
                for (const [index, parameter] of factory.node.params.entries()) {
                    if (parameter.name !== parameters[index]) factory.scope.rename(parameter.name, parameters[index]);
                }
                for (const [original, readable] of Object.entries(target.names ?? {})) {
                    factory.scope.rename(original, readable);
                }
                factory.stop();
            },
        });
    }
    return generate(expression, {comments: true}).code;
}

function assetModules(inventory, factorySource) {
    const assets = {};
    for (const [id, definitions] of Object.entries(inventory.modules)) {
        const values = definitions.map(definition => {
            const source = factorySource(definition);
            return source.match(/^function\([^)]*\)\{[\w$]+\.exports=[\w$]+\.p\+"((?:img|fonts|media)\/[^"]+)"\}$/)?.[1] ??
                source.match(/^function\([^)]*\)\{[\w$]+\.exports="(data:image\/[^"]+)"\}$/)?.[1];
        });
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

function recoverComponent(source, definition, target, pairs, assets) {
    const replacements = [];
    const views = [];
    const blocks = [];
    const fallback = [];
    for (const [index, pair] of pairs.entries()) {
        const {renderRange, staticRange, scopeId, requireName, functional} = pair;
        const result = restoreTemplate({
            render: source.slice(...renderRange),
            staticRenderFns: source.slice(...staticRange),
            requireName,
            assets,
            functional,
        });
        const scope = scopeId && (scopeId.startsWith('data-v-') ? scopeId : 'data-v-' + scopeId);
        const renderOffset = definition.range.start[2] + renderRange[0];
        if (result.template === null) {
            views.push({index, template: false, scope, renderOffset, reason: result.reason});
            fallback.push('// Render ' + index + ' provenance: ' + result.reason.replace(/\s+/g, ' '));
            continue;
        }
        const tag = index === 0 ? 'template' : 'legacy-template';
        const attribute = index === 0 ? '' : ' index="' + index + '"';
        blocks.push('<' + tag + attribute + '>\n' + result.template + '\n</' + tag + '>\n');
        views.push({
            index, template: true, scope, renderOffset, assets: result.assets,
            requireName: target.renameParameters ? 'requireModule' : requireName,
            ...(functional ? {functional: true} : {}),
            ...(result.slotHashes ? {slotHashes: result.slotHashes} : {}),
        });
        replacements.push(
            {start: renderRange[0], end: renderRange[1], text: renderPlaceholder + index},
            {start: staticRange[0], end: staticRange[1], text: staticPlaceholder + index},
        );
    }
    const script = sourceNotes(definition) + (fallback.length ? fallback.join('\n') + '\n' : '') +
        'export default ' + formatFactory(replaceRanges(source, replacements), target) + '\n';
    return {
        source: blocks.join('\n') + (blocks.length ? '\n' : '') + '<script>\n' + script + '</script>\n',
        component: {views},
    };
}

function routeRecords(routes, manifest) {
    return routes.map(({fullPath, name, redirect, moduleId, moduleFiles, loadChunk}) => {
        const definitions = moduleId ? manifest.modules.filter(item =>
            item.id === moduleId && moduleFiles?.includes(item.original)
        ) : [];
        if (moduleId && definitions.length === 0) throw new Error('No recovered source for ' + fullPath);
        const sources = definitions.map(definition => definition.source);
        // The product details route assembles its render and business logic from separate factories.
        if (moduleId === 'dda3') {
            for (const id of ['538f', '71bc']) sources.push(manifest.modules.find(item => item.id === id).source);
        }
        return {fullPath, name, redirect, moduleId, sources, loadChunk: loadChunk ?? []};
    });
}

function styleSources(directory, inventory, modules, files) {
    const scopedModules = new Map();
    for (const module of modules) {
        for (const view of module.component?.views ?? []) {
            if (!view.scope) continue;
            const owners = scopedModules.get(view.scope) ?? [];
            owners.push({id: module.id, source: module.source, view: view.index, scope: view.scope});
            scopedModules.set(view.scope, owners);
        }
    }
    const styleFiles = new Set([
        ...inventory.initialAssets.filter(asset => asset.tag === 'link').map(asset => asset.file),
        ...Object.values(inventory.chunks).map(chunk => chunk.css).filter(Boolean),
    ]);
    const usage = new Map();
    const styles = [];
    for (const original of [...styleFiles].sort()) {
        const css = fs.readFileSync(path.join(directory, original), 'utf8');
        const scopes = Object.keys(inventory.scopedCss).filter(scope => inventory.scopedCss[scope].includes(original));
        const owners = scopes.flatMap(scope => scopedModules.get(scope) ?? []);
        const uniqueSources = new Set(owners.map(owner => owner.source));
        for (const source of uniqueSources) usage.set(source, (usage.get(source) ?? 0) + 1);
        const blocks = recoverStylesheet(css, original);
        styles.push({original, sha256: sha256(css), scopes, owners, uniqueSources, blocks});
    }
    return styles.map(({original, sha256: digest, scopes, owners, uniqueSources, blocks}) => {
        const [owner] = uniqueSources;
        const attach = uniqueSources.size === 1 && usage.get(owner) === 1 &&
            scopes.every(scope => scopedModules.has(scope));
        const source = attach ? owner : 'styles/' + path.posix.basename(original).replace(/\.[a-f0-9]{8}\.css$/, '.vue');
        files.set(source, (files.has(source) ? files.get(source) + '\n' : '') + writeStyleSource(blocks));
        return {
            original, sha256: digest, source, scopes, owners,
            blocks: blocks.map(({mode, scope, reason}) => ({mode, scope, reason})),
        };
    });
}

function report(manifest) {
    const {coverage} = manifest;
    const lines = [
        '# 后台源码还原覆盖',
        '',
        '输入为冻结标签的有效 HTML、Webpack 运行时与 chunk 注册。',
        '',
        '| 范围 | 数量 |',
        '| --- | ---: |',
        '| 路由记录 | ' + coverage.routes + ' |',
        '| 有源码入口的路由 | ' + coverage.routesWithFactory + ' |',
        '| 复编 factory 定义 | ' + coverage.factories + ' |',
        '| Vue render 对 | ' + coverage.views + ' |',
        '| 往返验证通过的模板 | ' + coverage.templates + ' |',
        '| 保留的 render | ' + coverage.renderFallbacks + ' |',
        '| 样式文件 | ' + coverage.stylesheets + ' |',
        '| 挂到单一组件的样式文件 | ' + coverage.inlineStylesheets + ' |',
        '| 有效 CSS Scope ID | ' + coverage.cssScopes + ' |',
        '| 验证通过的 scoped 样式块 | ' + coverage.scopedStyleBlocks + ' |',
        '| 验证通过的全局样式块 | ' + coverage.globalStyleBlocks + ' |',
        '| 独立保留的编译样式块 | ' + coverage.compiledStyleBlocks + ' |',
        '',
        '## 保留的 render',
        '',
        '| 源码 | 模块 | render 序号 | Scope | 原因 |',
        '| --- | --- | ---: | --- | --- |',
    ];
    for (const module of manifest.modules) {
        for (const view of module.component?.views ?? []) {
            if (!view.template) lines.push('| ' + [
                module.source, module.id, view.index, view.scope ?? '', view.reason.replace(/\|/g, '\\|').replace(/\s+/g, ' '),
            ].join(' | ') + ' |');
        }
    }
    lines.push('', '## 独立保留的编译样式', '',
        '| 样式源 | 产物 | 样式块 | 原因 |', '| --- | --- | ---: | --- |');
    for (const style of manifest.styles) {
        for (const [index, block] of style.blocks.entries()) {
            if (block.mode === 'compiled') lines.push('| ' +
                [style.source, style.original, index, block.reason?.replace(/\|/g, '\\|') ?? ''].join(' | ') + ' |');
        }
    }
    return lines.join('\n') + '\n';
}

function writeSources(output, files) {
    fs.mkdirSync(output, {recursive: true, mode: 0o755});
    fs.chmodSync(output, 0o755);
    for (const [file, content] of files) {
        const filename = path.join(output, file);
        fs.mkdirSync(path.dirname(filename), {recursive: true, mode: 0o755});
        fs.writeFileSync(filename, content, {mode: 0o644});
    }
}

function recoverSources(directory, output, revision) {
    output = assertOutputDirectory(output, directory);
    const inventory = inspectBaseline(directory, revision);
    if (inventory.missing.length || inventory.missingRequires.length || inventory.targetMismatch.length) {
        throw new Error('Baseline graph has unresolved files, modules or routes');
    }
    const routes = flattenRoutes(inventory.routes);
    const manifest = {
        baseline: revision,
        entrySha256: sha256(fs.readFileSync(path.join(directory, 'index.html'))),
        modules: [],
    };
    const files = new Map([['index.html', generateIndex(directory)]]);
    const originalFiles = new Map();
    const factorySource = definition => readFactory(directory, definition, originalFiles);
    const assets = assetModules(inventory, factorySource);
    const claimed = new Set();
    const grouped = new Map();

    const definitions = Object.values(inventory.modules).flat().filter(isApplicationFactory)
        .sort((left, right) => {
            if (left.file === right.file) return left.range.start[2] - right.range.start[2];
            return left.file < right.file ? -1 : 1;
        });
    for (const definition of definitions) {
        const {id, file, registrationIndex, range, factorySha256} = definition;
        const raw = factorySource(definition);
        const pairs = definition.require.includes('2877') || splitViews[id] ? findRenderPairs(raw, splitViews[id]) : [];
        if (definition.require.includes('2877') && !pairs.length && id !== 'dda3') {
            throw new Error('Unresolved component normalizer in ' + file + ' module ' + id);
        }
        const linkedRoutes = routes.filter(route => route.moduleId === id && route.moduleFiles?.includes(file));
        const target = targetSource(definition, linkedRoutes, pairs, claimed);
        const component = pairs.length ? recoverComponent(raw, definition, target, pairs, assets) : null;
        if (component) {
            files.set(target.filename, component.source);
        } else if (target.exportKey) {
            const entries = grouped.get(target.filename) ?? [];
            entries.push('  ' + sourceNotes(definition) + '  ' + JSON.stringify(target.exportKey) + ': ' +
                formatFactory(raw, target) + ',\n');
            grouped.set(target.filename, entries);
        } else {
            files.set(target.filename, sourceNotes(definition) + 'export default ' + formatFactory(raw, target) + '\n');
        }
        manifest.modules.push({
            id, source: target.filename, original: file, registrationIndex, factorySha256,
            position: range.start.slice(0, 2),
            ...(target.exportKey ? {exportKey: target.exportKey} : {}),
            ...(component ? {component: component.component} : {}),
        });
    }
    for (const [file, entries] of grouped) files.set(file, 'export default {\n' + entries.join('') + '}\n');
    manifest.routes = routeRecords(routes, manifest);
    manifest.styles = styleSources(directory, inventory, manifest.modules, files);

    const views = manifest.modules.flatMap(module => module.component?.views ?? []);
    const cssBlocks = manifest.styles.flatMap(style => style.blocks);
    manifest.coverage = {
        routes: manifest.routes.length,
        routesWithFactory: manifest.routes.filter(route => route.moduleId).length,
        factories: manifest.modules.length,
        views: views.length,
        templates: views.filter(view => view.template).length,
        renderFallbacks: views.filter(view => !view.template).length,
        stylesheets: manifest.styles.length,
        inlineStylesheets: manifest.styles.filter(style => !style.source.startsWith('styles/')).length,
        cssScopes: Object.keys(inventory.scopedCss).length,
        scopedStyleBlocks: cssBlocks.filter(block => block.mode === 'scoped').length,
        globalStyleBlocks: cssBlocks.filter(block => block.mode === 'global').length,
        compiledStyleBlocks: cssBlocks.filter(block => block.mode === 'compiled').length,
    };
    writeManifest(files, manifest);
    files.set('coverage.md', report(manifest));
    writeSources(output, files);
    return manifest;
}

if (require.main === module) {
    const {values} = parseArgs({
        options: {tag: {type: 'string'}, source: {type: 'string'}, output: {type: 'string'}},
    });
    selectBaseline(values, (directory, revision) => {
        const manifest = recoverSources(directory, values.output, revision);
        process.stdout.write(JSON.stringify(manifest.coverage, null, 2) + '\n');
    }).catch(error => { process.stderr.write(error.stack + '\n'); process.exitCode = 1; });
}

module.exports = {replaceRanges, renderPlaceholder, staticPlaceholder, recoverSources};
