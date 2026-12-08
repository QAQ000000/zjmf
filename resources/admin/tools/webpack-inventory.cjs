const fs = require('node:fs');
const path = require('node:path');
const {createHash} = require('node:crypto');
const {parse} = require('acorn');
const walk = require('acorn-walk');

const sha256 = bytes => createHash('sha256').update(bytes).digest('hex');
const key = node => node?.name ?? node?.value;
const properties = node => node?.properties?.filter(property => property.type === 'Property') ?? [];
const property = (node, name) => properties(node).find(item => key(item.key) === name)?.value;
const slice = (asset, node) => asset.source.slice(node.start, node.end);
const position = node => ({
    start: [node.loc.start.line, node.loc.start.column + 1, node.start],
    end: [node.loc.end.line, node.loc.end.column + 1, node.end],
});
const pathname = url => url.split(/[?#]/, 1)[0].replace(/^\.\//, '');
const chunkName = file => path.posix.basename(file).replace(/\.[a-f0-9]{8}\.js$/, '');
const objectMap = node => Object.fromEntries(properties(node).map(item => [key(item.key), key(item.value)]));

function loadAsset(directory, file) {
    const bytes = fs.readFileSync(path.join(directory, file));
    const source = bytes.toString('utf8');
    return {file, source, sha256: sha256(bytes), ast: parse(source, {ecmaVersion: 'latest', locations: true})};
}

function readInitialAssets(html) {
    // Match whole script elements so the document.writeln language tags inside them stay inline.
    const tags = html.matchAll(/<script\b([^>]*)>[\s\S]*?<\/script\s*>|<link\b([^>]*)>/gi);
    return Array.from(tags).flatMap(match => {
        const tag = match[1] === undefined ? 'link' : 'script';
        const attribute = tag === 'script' ? 'src' : 'href';
        const expression = new RegExp(`(?:^|\\s)${attribute}\\s*=\\s*(?:"([^"]*)"|'([^']*)'|([^\\s]+))`, 'i');
        const value = (match[1] ?? match[2]).match(expression);
        const url = value && (value[1] ?? value[2] ?? value[3]);
        return url && /^(?:js|css)\//.test(pathname(url)) ? [{tag, url, file: pathname(url)}] : [];
    });
}

function readBootstrap(asset) {
    const bootstrap = asset.ast.body[0]?.expression;
    if (bootstrap?.type !== 'CallExpression' || bootstrap.callee.type !== 'FunctionExpression') {
        throw new Error(`Expected a Webpack bootstrap in ${asset.file}`);
    }
    const entries = [];
    walk.simple(bootstrap.callee.body, {
        CallExpression(call) {
            const argument = call.arguments[0];
            if (call.callee.type !== 'MemberExpression' || key(call.callee.property) !== 'push' ||
                argument?.type !== 'ArrayExpression') return;
            const values = argument.elements.map(key);
            if (typeof values[0] === 'number' && values.slice(1).some(value => String(value).startsWith('vendors~'))) {
                entries.push(values);
            }
        },
    });
    if (entries.length !== 1) throw new Error(`Expected one deferred entry in ${asset.file}`);
    return {bootstrap, entry: entries[0]};
}

function readRuntimeMaps(bootstrap, asset) {
    const body = bootstrap.callee.body.body;
    const jsLoader = body.find(node => node.type === 'FunctionDeclaration' && slice(asset, node).includes('"js/"'));
    const cssLoader = body.find(node => node.type === 'ExpressionStatement' && slice(asset, node).includes('"css/"'));
    const collect = loader => {
        const maps = [];
        if (loader) {
            walk.simple(loader, {
                ObjectExpression(node) {
                    if (node.properties.length && node.properties.every(item => item.type === 'Property' &&
                        /~[a-f0-9]{8}$/.test(key(item.key)) && item.value.type === 'Literal')) {
                        maps.push(objectMap(node));
                    }
                },
            });
        }
        return maps;
    };
    const jsMaps = collect(jsLoader);
    const cssMaps = collect(cssLoader);
    if (jsMaps.length !== 2 || cssMaps.length !== 3) {
        throw new Error(`Unrecognized JS/CSS chunk maps in ${asset.file}`);
    }
    const [jsNames, jsHashes] = jsMaps;
    const [cssAvailable, cssNames, cssHashes] = cssMaps;
    return Object.fromEntries(Object.entries(jsHashes).map(([id, hash]) => [id, {
        file: `js/${jsNames[id]}.${hash}.js`,
        css: cssAvailable[id] ? `css/${cssNames[id]}.${cssHashes[id]}.css` : null,
    }]));
}

function factoryNodes(node) {
    if (node.type === 'ObjectExpression') {
        return properties(node).map(item => [String(key(item.key)), item.value]);
    }
    return node.elements.flatMap((item, index) => item ? [[String(index), item]] : []);
}

function readRegistrations(asset) {
    const registrations = [];
    walk.simple(asset.ast, {
        CallExpression(call) {
            const receiver = call.callee;
            const payload = call.arguments[0]?.elements;
            if (receiver.type !== 'MemberExpression' || key(receiver.property) !== 'push' ||
                payload?.[0]?.type !== 'ArrayExpression' ||
                !['ObjectExpression', 'ArrayExpression'].includes(payload[1]?.type) ||
                !slice(asset, receiver.object).includes('webpackJsonp')) return;
            registrations.push({
                node: call,
                chunkIds: payload[0].elements.map(key),
                factories: factoryNodes(payload[1]),
                entry: payload[2]?.elements.map(item => item.elements.map(key)),
            });
        },
    });
    return registrations.sort((left, right) => left.node.start - right.node.start);
}

function bindingDefines(node, name) {
    switch (node?.type) {
        case 'Identifier': return node.name === name;
        case 'RestElement': return bindingDefines(node.argument, name);
        case 'AssignmentPattern': return bindingDefines(node.left, name);
        case 'ArrayPattern': return node.elements.some(element => bindingDefines(element, name));
        case 'ObjectPattern': return node.properties.some(item => bindingDefines(item.value ?? item.argument, name));
        default: return false;
    }
}

function moduleEdges(asset, node, requireName = node.params?.[2]?.name) {
    const require = new Set();
    const asyncModule = new Set();
    const loadChunk = new Set();
    const computed = new Set();
    const shadowedScopes = new Set();
    const isFunction = scope => ['FunctionDeclaration', 'FunctionExpression', 'ArrowFunctionExpression'].includes(scope.type);
    const isBlock = scope => ['ForStatement', 'ForInStatement', 'ForOfStatement', 'BlockStatement',
        'SwitchStatement', 'CatchClause'].includes(scope.type);
    const bindsRequire = pattern => bindingDefines(pattern, requireName);
    if (requireName) {
        walk.ancestor(node, {
            VariableDeclaration(declaration, ancestors) {
                if (!declaration.declarations.some(item => bindsRequire(item.id))) return;
                const scope = ancestors.slice(0, -1).findLast(item => isFunction(item) ||
                    declaration.kind !== 'var' && isBlock(item));
                if (scope) shadowedScopes.add(scope);
            },
            Function(func, ancestors) {
                if (func !== node && (bindsRequire(func.id) || func.params.some(bindsRequire))) {
                    shadowedScopes.add(func);
                }
                if (func.type === 'FunctionDeclaration' && bindsRequire(func.id)) {
                    const scope = ancestors.slice(0, -1).findLast(isFunction);
                    if (scope) shadowedScopes.add(scope);
                }
            },
            CatchClause(clause) {
                if (bindsRequire(clause.param)) shadowedScopes.add(clause);
            },
        });
        walk.ancestor(node, {
            CallExpression(call, ancestors) {
                if (ancestors.some(scope => shadowedScopes.has(scope))) return;
                const {callee, arguments: args} = call;
                const requireIdentifier = value => value?.type === 'Identifier' && value.name === requireName;
                const member = (value, name) => value?.type === 'MemberExpression' && key(value.property) === name;
                const read = (arg, target) => {
                    if (arg?.type === 'Literal' && ['string', 'number'].includes(typeof arg.value)) target.add(String(arg.value));
                    else computed.add(slice(asset, call).slice(0, 200));
                };
                if (requireIdentifier(callee) || member(callee, 't') && requireIdentifier(callee.object)) read(args[0], require);
                if (member(callee, 'e') && requireIdentifier(callee.object)) read(args[0], loadChunk);
                if (member(callee, 'bind') && (requireIdentifier(callee.object) ||
                    member(callee.object, 't') && requireIdentifier(callee.object.object))) read(args[1], asyncModule);
            },
        });
    }
    return {require: [...require], asyncModule: [...asyncModule], loadChunk: [...loadChunk],
        ...(computed.size ? {computed: [...computed]} : {})};
}

function defineModule(asset, id, node, coordinates) {
    const edges = moduleEdges(asset, node);
    const scopeIds = new Set();
    if (edges.require.includes('2877')) {
        walk.simple(node, {
            CallExpression(call) {
                const [,,,functional,,scope] = call.arguments;
                const boolean = functional?.type === 'UnaryExpression' && functional.operator === '!'
                    || functional?.type === 'Literal' && typeof functional.value === 'boolean';
                if (boolean &&
                    scope?.type === 'Literal' && /^[a-f0-9]{8}$/.test(scope.value)) scopeIds.add(`data-v-${scope.value}`);
            },
        });
    }
    const table = node.body?.body?.[0]?.declarations?.[0]?.init;
    const contextMap = edges.computed?.length && edges.computed.every(call => !call.includes('.e(')) &&
        table?.type === 'ObjectExpression' && properties(table).every(item =>
            String(key(item.key)).startsWith('./') && typeof key(item.value) === 'string') ? objectMap(table) : undefined;
    return {
        id, file: asset.file, ...coordinates, range: position(node),
        factorySha256: sha256(slice(asset, node)), ...edges,
        ...(scopeIds.size ? {scopeIds: [...scopeIds]} : {}),
        ...(contextMap ? {contextMap} : {}),
    };
}

function readRoutes(asset, factory, modules, initialChunks) {
    if (!factory) throw new Error('Could not find router module a18c in the main bootstrap');
    const declarations = Object.fromEntries(factory.body.body.flatMap(node => node.declarations ?? [])
        .map(item => [item.id.name, item.init]));
    const router = Object.values(declarations).find(node => node?.type === 'NewExpression' && property(node.arguments[0], 'routes'));
    const options = property(router?.arguments[0], 'routes');
    const list = options?.type === 'Identifier' ? declarations[options.name] : options;
    if (list?.type !== 'ArrayExpression') throw new Error('Could not read the Vue Router routes array');

    function visit(node, parentPath) {
        const routePath = key(property(node, 'path'));
        const fullPath = routePath.startsWith('/') ? routePath : `${parentPath.replace(/\/$/, '')}/${routePath}`;
        const component = property(node, 'component');
        const componentAlias = key(component);
        const resolved = component?.type === 'Identifier' ? declarations[componentAlias] : component;
        const rawProperty = name => {
            const value = property(node, name);
            return value && slice(asset, value);
        };
        const route = {
            path: routePath, fullPath, range: position(node), name: key(property(node, 'name')),
            redirect: key(property(node, 'redirect')) ?? rawProperty('redirect'),
            component: componentAlias ?? (component && slice(asset, component)), meta: rawProperty('meta'),
        };
        if (resolved) {
            const edges = moduleEdges(asset, resolved, factory.params[2].name);
            route.loadChunk = edges.loadChunk;
            route.moduleId = edges.asyncModule[0] ?? edges.require[0];
            route.moduleFiles = modules[route.moduleId]?.filter(definition =>
                route.loadChunk.includes(definition.chunk) || initialChunks.has(definition.chunk)).map(definition => definition.file);
        }
        const children = property(node, 'children');
        if (children) route.children = children.elements.map(child => visit(child, fullPath));
        return route;
    }
    return list.elements.map(node => visit(node, '/'));
}

function flattenRoutes(routes) {
    return routes.flatMap(route => [route, ...flattenRoutes(route.children ?? [])]);
}

function listFiles(directory, subdirectory, extension) {
    return fs.readdirSync(path.join(directory, subdirectory))
        .filter(file => file.endsWith(extension))
        .sort()
        .map(file => `${subdirectory}/${file}`);
}

function inspectBaseline(directory, revision = null) {
    const html = fs.readFileSync(path.join(directory, 'index.html'), 'utf8');
    const initialAssets = readInitialAssets(html);
    const initialScripts = initialAssets.filter(asset => asset.tag === 'script').map(asset => asset.file);
    const initialChunks = new Set(initialScripts.map(chunkName));
    const mainFile = initialScripts.find(file => chunkName(file) === 'app~5a11b65b');
    const indexFile = initialScripts.find(file => chunkName(file) === 'index~060a2b2f');
    if (!mainFile || !indexFile) throw new Error('Could not locate both frozen admin bootstraps in index.html');
    const main = loadAsset(directory, mainFile);
    const index = loadAsset(directory, indexFile);
    const mainRuntime = readBootstrap(main);
    const indexRuntime = readBootstrap(index);
    const runtimeChunks = readRuntimeMaps(mainRuntime.bootstrap, main);
    const runtimeFiles = {
        app: {file: mainFile, entry: mainRuntime.entry[0], dependsOn: mainRuntime.entry.slice(1)},
        index: {file: indexFile, entry: indexRuntime.entry[0], dependsOn: indexRuntime.entry.slice(1)},
    };
    const jsFiles = listFiles(directory, 'js', '.js');
    const cssFiles = listFiles(directory, 'css', '.css');
    const emittedFiles = new Set([...jsFiles, ...cssFiles]);
    const references = new Set([
        ...initialAssets.map(asset => asset.file),
        ...Object.values(runtimeChunks).flatMap(chunk => [chunk.file, chunk.css]).filter(Boolean),
    ]);
    const missing = [...references].filter(file => !emittedFiles.has(file));
    const orphans = [...emittedFiles].filter(file => !references.has(file));
    const selectedScripts = [...references].filter(file => file.startsWith('js/') && emittedFiles.has(file));
    const chunks = Object.create(null);
    const modules = Object.create(null);
    for (const file of selectedScripts) {
        const chunk = chunkName(file);
        const runtime = file === mainFile ? mainRuntime : file === indexFile ? indexRuntime : undefined;
        const asset = file === mainFile ? main : file === indexFile ? index : loadAsset(directory, file);
        const context = file === mainFile ? 'appRuntime' : file === indexFile ? 'indexPolyfillRuntime' : 'webpackJsonp';
        const registrations = runtime ? [{
            node: runtime.bootstrap, chunkIds: [chunk],
            factories: factoryNodes(runtime.bootstrap.arguments[0]), entry: [runtime.entry],
        }] : readRegistrations(asset);
        const ids = registrations.flatMap(item => item.chunkIds);
        if (!ids.includes(chunk)) throw new Error(`Chunk ID mismatch in ${file}`);
        const css = runtimeChunks[chunk]?.css ?? initialAssets.find(item => item.file.startsWith(`css/${chunk}.`))?.file ?? null;
        const definitions = registrations.flatMap((registration, registrationIndex) => registration.factories.map(([id, node]) =>
            defineModule(asset, id, node, {chunk, context, registrationIndex, registrationChunkIds: registration.chunkIds})));
        chunks[chunk] = {
            file, ids, context, initialScript: initialChunks.has(chunk), runtimeMapped: Boolean(runtimeChunks[chunk]),
            css, emittedCss: css ? emittedFiles.has(css) : null,
            sha256: asset.sha256, modules: definitions.map(item => item.id),
            registrations: registrations.map(item => ({
                range: position(item.node), chunkIds: item.chunkIds, entry: item.entry, modules: item.factories.map(([id]) => id),
            })),
        };
        for (const definition of definitions) (modules[definition.id] ??= []).push(definition);
    }
    const routes = readRoutes(main, property(mainRuntime.bootstrap.arguments[0], 'a18c'), modules, initialChunks);
    const allRoutes = flattenRoutes(routes);
    const missingRequires = [];
    const referencedChunks = new Set(initialChunks);
    const scopedModules = Object.create(null);
    for (const [id, definitions] of Object.entries(modules)) {
        for (const item of definitions) {
            for (const dependency of new Set([...item.require, ...item.asyncModule, ...Object.values(item.contextMap ?? {})])) {
                if (!modules[dependency]) missingRequires.push([id, item.file, dependency]);
            }
            for (const chunk of item.loadChunk) referencedChunks.add(chunk);
            for (const scope of item.scopeIds ?? []) (scopedModules[scope] ??= []).push({id, file: item.file});
        }
    }
    const targetMismatch = allRoutes.filter(route => route.moduleId ? !route.moduleFiles?.length : route.component && !route.redirect);
    const scopedCss = Object.create(null);
    const selectedStyles = cssFiles.filter(file => references.has(file));
    for (const file of selectedStyles) {
        const css = fs.readFileSync(path.join(directory, file), 'utf8');
        for (const scope of new Set(css.match(/data-v-[a-f0-9]{8}\b/g) ?? [])) (scopedCss[scope] ??= []).push(file);
    }
    const duplicateIds = Object.values(modules).filter(definitions => definitions.length > 1);
    const indexModule = item => item.context === 'indexPolyfillRuntime' || item.chunk.startsWith('vendors~index~');
    const overlaps = duplicateIds.filter(items => items.some(indexModule) && items.some(item => !indexModule(item)))
        .map(items => items[0].id);
    const possiblyUnusedRuntimeMappedChunks = Object.keys(runtimeChunks).filter(chunk => !referencedChunks.has(chunk));
    const count = {
        htmlEntryScripts: initialScripts.length, htmlEntryStyles: initialAssets.length - initialScripts.length,
        runtimeJsMappings: Object.keys(runtimeChunks).length,
        runtimeCssMappings: Object.values(runtimeChunks).filter(chunk => chunk.css).length,
        mappedJsFiles: new Set([...initialScripts, ...Object.values(runtimeChunks).map(chunk => chunk.file)]).size,
        selectedJsFiles: selectedScripts.length, selectedCssFiles: selectedStyles.length,
        routeRecords: allRoutes.length, routeRootRecords: routes.length,
        uniqueRouteModules: new Set(allRoutes.map(route => route.moduleId).filter(Boolean)).size,
        uniqueRouteChunks: new Set(allRoutes.flatMap(route => route.loadChunk ?? [])).size,
        factories: Object.values(modules).reduce((sum, definitions) => sum + definitions.length, 0),
        uniqueModuleIds: Object.keys(modules).length, duplicatedFactoryIds: duplicateIds.length,
        nonidenticalDuplicateIds: duplicateIds.filter(definitions => new Set(definitions.map(item => item.factorySha256)).size > 1).length,
        uniqueScopeIdsByCss: Object.keys(scopedCss).length, knownVueNormalizerScopeIds: Object.keys(scopedModules).length,
        indexEntryOverlappingModuleIdCount: overlaps.length,
        directMissingModuleEdges: missingRequires.length, unmatchedRouteModuleTargets: targetMismatch.length,
        emittedJsFiles: jsFiles.length, emittedCssFiles: cssFiles.length,
        unreferencedMappedChunks: possiblyUnusedRuntimeMappedChunks.length,
    };
    return {
        baseline: revision, count, missing, orphans, runtimeFiles, possiblyUnusedRuntimeMappedChunks, missingRequires,
        targetMismatch, indexEntryOverlappingModuleIds: overlaps,
        coordinateSystem: 'One-based line and column, zero-based UTF-16 offset, end exclusive',
        initialAssets, chunks, modules, routes, scopedCss, scopedModules,
    };
}

module.exports = {flattenRoutes, inspectBaseline, sha256};
