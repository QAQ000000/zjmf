const fixedSources = {
    '1': 'entry.js',
    '56d7': 'main.js',
    '3dfd': 'App.vue',
    a18c: 'router.js',
    '4360': 'store.js',
    a27e: 'request.js',
    dee4: 'api-base.js',
    '0': 'polyfill-entry.js',
    db4d: 'polyfill.js',
    '9ed6': 'views/Login.vue',
    '7abe': 'views/MainLayout.vue',
    '4ce9': 'views/AnnualStatistics.vue',
    '7db2': 'views/PermissionsEdit.vue',
    'zjmf-permissions-tree': 'permissions-tree.js',
    '0537': 'views/HomePage.vue',
    '4d11': 'views/WithdrawalAudit.vue',
    '4c2b': 'views/RevenueRanking.vue',
    '71bc': 'views/CustomerProductInnerpage.script.js',
    dda3: 'views/CustomerProductInnerpage.entry.js',
    '538f': 'views/CustomerProductInnerpage.vue',
    '2b45': 'views/TwiceConfirm.vue',
    bd89: 'components/TinymceEditor.vue',
};

const namedBindings = {
    '56d7': {i: 'VueModule', u: 'AppModule', s: 'ElementUI', v: 'routerModule', A: 'storeModule', w: 'vueMetaModule', y: 'apiBaseModule'},
    a18c: {c: 'VueModule', o: 'VueRouterModule', d: 'storeModule', Cc: 'routes', Sc: 'router'},
    '4360': {c: 'VueModule', o: 'VuexModule', d: 'observableState', a: 'observableActions'},
    a27e: {l: 'client', p: 'pendingRequests', d: 'apiBaseModule', a: 'routerModule', i: 'ElementUI', u: 'storeModule'},
};

const splitViews = {
    // dda3 normalizes the exports of the render factory in the paired route chunk.
    '538f': {renderExport: 'a', staticExport: 'b', scopeId: 'fb095eb0'},
};

const factoryNames = {
    'TaskQueue~31ecd969': 'TaskQueue-admin~31ecd969',
};

function isApplicationFactory(definition) {
    return !definition.chunk.startsWith('vendors~') || definition.id === 'db4d';
}

function namingToken(value) {
    return value.replace(/[^a-z0-9._~-]+/gi, '-');
}

function viewName(definition, routes) {
    const chunkLabel = definition.chunk.replace(/~[a-f0-9]{8}$/, '');
    const route = routes.find(item => item.name?.toLowerCase() === chunkLabel.toLowerCase()) ?? routes[0];
    const label = route?.name ?? chunkLabel;
    return namingToken(label.charAt(0).toUpperCase() + label.slice(1));
}

function targetSource(definition, routes, pairs, claimed) {
    const {id, chunk, registrationIndex} = definition;
    const fixed = Object.hasOwn(fixedSources, id) ? fixedSources[id] : null;
    let filename = fixed;
    if (!filename && routes.length) {
        filename = 'views/' + viewName(definition, routes) + (pairs.length ? '.vue' : '.js');
    }
    if (!filename && pairs.length) {
        filename = 'components/' + namingToken(chunk) + '/' + namingToken(id) + '.vue';
    }
    if (!filename) {
        return {
            filename: 'factories/' + namingToken(factoryNames[chunk] ?? chunk) + '.js',
            exportKey: registrationIndex + ':' + id,
        };
    }
    if (claimed.has(filename.toLowerCase())) {
        const ext = filename.slice(filename.lastIndexOf('.'));
        filename = filename.slice(0, -ext.length) + '-' + namingToken(chunk) + '-' + id + ext;
    }
    if (claimed.has(filename.toLowerCase())) throw new Error('Duplicate recovered source ' + filename);
    claimed.add(filename.toLowerCase());
    return {filename, names: namedBindings[id], renameParameters: Boolean(fixed)};
}

module.exports = {isApplicationFactory, splitViews, targetSource};
