/* Run with: node tests/Frontend/permissions-tree.cjs. No HTTP or database access. */
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');

const root = path.resolve(__dirname, '../..');
const admin = process.env.ZJMF_ADMIN_FRONTEND_DIR || path.join(root, 'public/admin');
const groupPrefix = 'zjmf-permission-group:';
const tests = [];
const test = (name, run) => tests.push({name, run});
const modules = Object.create(null);
const pendingTimers = new Map();
let timerId = 0;
const browser = {
    webpackJsonp: {push(chunk) { Object.assign(modules, chunk[1]); }},
    document: {body: {clientWidth: 1280}},
    zjmf_cw_lang: {},
};
const sandbox = {
    window: browser,
    console,
    setTimeout(callback, delay) {
        const id = ++timerId;
        pendingTimers.set(id, {callback, delay});
        return id;
    },
    clearTimeout(id) { pendingTimers.delete(id); },
    // Actual TreeStore only needs these helpers from the surrounding bundle.
    St: () => Object.assign,
    b: {arrayFindIndex: (array, predicate) => array.findIndex(predicate)},
};
vm.createContext(sandbox);
const vendor = fs.readFileSync(path.join(admin, 'js/vendors~app~6ed3fd28.806b34ec.js'), 'utf8');
const storeStart = vendor.indexOf('var ic="$treeNodeId"');
const storeEnd = vendor.indexOf(',gc=vc,bc=function', storeStart);
assert.ok(storeStart >= 0 && storeEnd > storeStart, 'locate the actual bundled ElementUI Node/TreeStore');
vm.runInContext(vendor.slice(storeStart, storeEnd) + ';globalThis.TreeStore=vc;', sandbox);
let bundle = 'js/permissions-tree-compat.js';
if (process.env.ZJMF_ADMIN_FRONTEND_DIR) {
    const {rebuilt} = JSON.parse(fs.readFileSync(path.join(admin, 'admin-build.json'), 'utf8'));
    bundle = rebuilt['js/PermissionsEdit~31ecd969.b2153a36.js'];
    assert.ok(bundle, 'the production build emitted the recovered permission chunk');
}
vm.runInContext(fs.readFileSync(path.join(admin, bundle), 'utf8'), sandbox);
assert.equal(typeof modules['zjmf-permissions-tree'], 'function', 'the helper registers its webpack module');
const helperModule = {exports: {}};
modules['zjmf-permissions-tree'](helperModule, helperModule.exports, () => { throw new Error('unexpected helper dependency'); });
const patchComponent = helperModule.exports;
assert.equal(typeof patchComponent, 'function');
assert.equal(typeof patchComponent.prepareTree, 'function');

function plain(value) {
    return JSON.parse(JSON.stringify(value));
}

function walk(nodes, visit) {
    for (const node of nodes) {
        visit(node);
        walk(node.sublevel || [], visit);
    }
}

function realIds(nodes) {
    const ids = [];
    walk(nodes, node => {
        if (!String(node.id).startsWith(groupPrefix)) ids.push(node.id);
    });
    return ids.sort((a, b) => a - b);
}

function groupingNodes(nodes) {
    const groups = [];
    walk(nodes, node => {
        if (String(node.id).startsWith(groupPrefix)) groups.push(node);
    });
    return groups;
}

function createStore(nodes, checked = []) {
    // Parse inside the VM: ElementUI uses instanceof Array in its root node.
    sandbox.storeInput = JSON.stringify({nodes, checked});
    return vm.runInContext(`(() => {
        const input = JSON.parse(globalThis.storeInput);
        return new TreeStore({key:'id', props:{children:'sublevel', label:'title'},
            data:input.nodes, defaultCheckedKeys:input.checked});
    })()`, sandbox);
}

function syntheticTree(blankRoots = 12620) {
    return [
        {id: 1, pid: 0, title: 'Synthetic branch', name: 'synthetic.branch', sublevel: [
            {id: 2, pid: 1, title: 'Synthetic leaf', name: 'synthetic.leaf'},
            {id: 3, pid: 1, title: '', name: 'app\\admin\\controller\\SyntheticController::nestedAction'},
        ]},
        {id: 10, pid: 0, title: 'Named standalone rule', name: 'synthetic.named'},
        {id: 11, pid: 0, title: '', name: 'synthetic.untitledBranch', sublevel: [
            {id: 12, pid: 11, title: 'Nested standalone rule', name: 'synthetic.nested'},
        ]},
        ...Array.from({length: blankRoots}, (_, index) => ({
            id: 1000 + index, pid: 0, title: '',
            name: 'app\\admin\\controller\\SyntheticController::action' + index,
        })),
    ];
}

test('a large tree retains every real rule and groups only blank root leaves', () => {
    const original = syntheticTree();
    const prepared = patchComponent.prepareTree(original);
    assert.deepEqual(realIds(prepared), realIds(original));
    const allGroups = groupingNodes(prepared);
    const groups = allGroups.filter(group => group.sublevel.every(node => !String(node.id).startsWith(groupPrefix)));
    assert.equal(groups.length, Math.ceil(12620 / 100));
    assert.ok(groups.every(group => group.sublevel.length > 0 && group.sublevel.length <= 100));
    assert.equal(new Set(allGroups.map(group => group.id)).size, allGroups.length);
    const groupedIds = groups.flatMap(group => group.sublevel.map(node => node.id));
    assert.equal(groupedIds.length, 12620);
    assert.ok(groupedIds.every(id => id >= 1000));
    assert.ok(prepared.some(node => node.id === 1));
    assert.ok(prepared.some(node => node.id === 10));
    assert.ok(prepared.some(node => node.id === 11));
    const branch = prepared.find(node => node.id === 1);
    assert.deepEqual(plain(branch.sublevel.map(node => node.id)), [2, 3]);
    assert.ok(branch.sublevel[1].title.includes('::nestedAction'));
    assert.ok(!branch.sublevel[1].title.startsWith('app\\admin\\controller\\'));
    assert.ok(groups[0].sublevel[0].title.includes('::action0'));
    assert.ok(groups[0].title.length > 0);
});

test('real checked and half-checked IDs match the original tree across groups', () => {
    const original = syntheticTree(230);
    const prepared = patchComponent.prepareTree(plain(original));
    const baseline = createStore(original);
    const grouped = createStore(prepared);
    for (const id of [2, 1000, 1125, 1229]) {
        baseline.setChecked(id, true, true);
        grouped.setChecked(id, true, true);
    }
    const withoutGroups = keys => Array.from(keys).filter(id => !String(id).startsWith(groupPrefix)).sort((a, b) => a - b);
    assert.deepEqual(withoutGroups(grouped.getCheckedKeys()), withoutGroups(baseline.getCheckedKeys()));
    assert.deepEqual(withoutGroups(grouped.getHalfCheckedKeys()), withoutGroups(baseline.getHalfCheckedKeys()));
    assert.ok(withoutGroups(grouped.getHalfCheckedKeys()).includes(1));
    assert.ok(Object.values(grouped.nodesMap).every(node => !node.expanded), 'selection does not expand groups');
});

test('selecting all grouped roots and clearing preserves the full real ID contract', () => {
    const prepared = patchComponent.prepareTree(syntheticTree());
    const store = createStore(prepared);
    // checkAll() sets the current root IDs, including synthetic grouping nodes.
    const keys = Array.from(store.root.childNodes, node => node.key);
    store.setDefaultCheckedKey(keys);
    assert.deepEqual(Array.from(store.getCheckedKeys()).filter(id => typeof id === 'number').sort((a, b) => a - b), realIds(prepared));
    store.setCheckedKeys([]);
    assert.equal(store.getCheckedKeys().length, 0);
    assert.equal(store.getHalfCheckedKeys().length, 0);
    assert.ok(store.root.childNodes.length < 150, 'initial rendered root count stays bounded');
});

test('named roots and already grouped input do not gain repeated wrapping', () => {
    const prepared = patchComponent.prepareTree(syntheticTree(205));
    const again = patchComponent.prepareTree(prepared);
    assert.deepEqual(realIds(again), realIds(prepared));
    assert.equal(groupingNodes(again).length, groupingNodes(prepared).length);
});

function componentPage(response) {
    const requests = [];
    const messages = [];
    const options = {
        watch: {},
        methods: {
            empty() {
                this.addFromData.name = '';
                this.addFromData.remark = '';
                this.addFromData.auth = [];
                this.addFromData.status = false;
            },
            goBack() { this.navigations++; },
        },
    };
    const request = kind => payload => {
        requests.push({kind, payload: plain(payload)});
        return Promise.resolve({data: {status: 400, msg: 'Synthetic validation failure'}});
    };
    patchComponent(options, {
        d: () => Promise.resolve({data: response}),
        g: () => Promise.resolve({data: response}),
        a: request('create'),
        e: request('edit'),
    });
    const page = {
        $refs: {},
        $message: {error: message => messages.push(message), success: message => messages.push(message)},
        $nextTick(callback) {
            this.nextTicks++;
            return Promise.resolve().then(callback);
        },
        addFromData: {id: '2', name: '', remark: '', status: false, user: []},
        filterText: '',
        btnLoading: false,
        second_verify_admin: 0,
        second_verify_action_admin: [],
        secondVerifyVis: false,
        navigations: 0,
        nextTicks: 0,
        filterCalls: 0,
    };
    Object.entries(options.methods).forEach(([name, method]) => { page[name] = method.bind(page); });
    let auth = [];
    let treeData = [];
    Object.defineProperty(page.addFromData, 'auth', {
        enumerable: true,
        get() { return auth; },
        set(value) {
            auth = value;
            page.$refs.powerTree?.store.setDefaultCheckedKey(value);
        },
    });
    Object.defineProperty(page, 'seleceArray', {
        get() { return treeData; },
        set(value) {
            treeData = value;
            const store = createStore(value, auth);
            store.filterNodeMethod = page.filterNode;
            page.$refs.powerTree = {
                store,
                getNode: key => store.getNode(key),
                setChecked: (key, checked, deep) => store.setChecked(key, checked, deep),
                setCheckedKeys: keys => store.setCheckedKeys(keys),
                getCheckedKeys: () => store.getCheckedKeys(),
                getHalfCheckedKeys: () => store.getHalfCheckedKeys(),
                filter(value) { page.filterCalls++; store.filter(value); },
            };
        },
    });
    return {page, options, requests, messages};
}

function detailResponse(authSelect = []) {
    return {
        status: 200,
        role: {name: 'Synthetic role', remark: '', status: 1},
        auths: syntheticTree(230),
        auth_select: authSelect,
        user: [],
    };
}

test('detail initialization uses nextTick, restores leaf selection, and ignores stale IDs', async () => {
    pendingTimers.clear();
    const {page} = componentPage(detailResponse([1, 2, 1000, 999999]));
    await page.detailPermiss();
    assert.equal(page.nextTicks, 1);
    assert.equal(pendingTimers.size, 0, 'initialization does not rely on a 500ms timeout');
    assert.deepEqual(plain(page.addFromData.auth), [2, 1000]);
    assert.equal(page.$refs.powerTree.getNode(2).checked, true);
    assert.equal(page.$refs.powerTree.getNode(1).indeterminate, true);
    assert.equal(page.$refs.powerTree.getNode(3).checked, false, 'a selected parent does not grant unselected children');
    assert.ok(groupingNodes(page.seleceArray).every(group => !page.$refs.powerTree.getNode(group.id).expanded));
});

test('a response without auth_select initializes an empty selection safely', async () => {
    pendingTimers.clear();
    const response = detailResponse();
    delete response.auth_select;
    const {page} = componentPage(response);
    await page.detailPermiss();
    assert.deepEqual(plain(page.addFromData.auth), []);
    assert.equal(page.$refs.powerTree.getCheckedKeys().length, 0);
    assert.equal(pendingTimers.size, 0);
});

test('saving includes real checked and half-checked IDs, excludes groups, and retries keep switch state', async () => {
    const {page, requests} = componentPage(detailResponse());
    await page.detailPermiss();
    page.$refs.powerTree.setChecked(2, true, true);
    page.$refs.powerTree.setChecked(1000, true, true);
    await page.saveData();
    await page.saveData();
    assert.equal(requests.length, 2);
    for (const request of requests) {
        assert.equal(request.kind, 'edit');
        assert.equal(request.payload.status, 1);
        assert.deepEqual(request.payload.auth.sort((a, b) => a - b), [1, 2, 1000]);
        assert.ok(request.payload.auth.every(id => !String(id).startsWith(groupPrefix)));
    }
    assert.equal(page.addFromData.status, false);
    assert.equal(page.btnLoading, false);
    assert.equal(page.navigations, 0);
    page.addFromData.status = true;
    await page.saveData();
    await page.saveData();
    assert.deepEqual(requests.slice(2).map(request => request.payload.status), [0, 0]);
    assert.equal(page.addFromData.status, true);
});

test('component select-all and clear operate on the full store, while create excludes virtual IDs', async () => {
    const {page, requests} = componentPage(detailResponse());
    page.addFromData.id = '';
    await page.detailPermiss();
    page.checkAll();
    await page.saveData();
    assert.equal(requests[0].kind, 'create');
    assert.deepEqual(requests[0].payload.auth.sort((a, b) => a - b), realIds(page.seleceArray));
    page.cancelAll();
    assert.equal(page.$refs.powerTree.getCheckedKeys().length, 0);
    assert.equal(page.$refs.powerTree.getHalfCheckedKeys().length, 0);
    assert.deepEqual(plain(page.addFromData.auth), []);
    await page.saveData();
    assert.deepEqual(requests[1].payload.auth, []);
});

test('secondary verification does not mutate the switch or submit before confirmation', async () => {
    const {page, requests} = componentPage(detailResponse());
    await page.detailPermiss();
    page.second_verify_admin = 1;
    page.second_verify_action_admin = ['modify_admin_group'];
    await page.saveData();
    await page.saveData();
    assert.equal(requests.length, 0);
    assert.equal(page.secondVerifyVis, true);
    assert.equal(page.secondAction, 'modify_admin_group');
    assert.equal(page.addFromData.status, false);
    page.addFromData.code = 'synthetic-verification';
    await page.editApi();
    assert.equal(requests[0].payload.code, 'synthetic-verification');
    assert.equal(requests[0].payload.status, 1);
    assert.equal(page.addFromData.status, false);
});

test('filtering is debounced and broad matches keep permission batches collapsed', async () => {
    pendingTimers.clear();
    const {page, options} = componentPage(detailResponse());
    await page.detailPermiss();
    options.watch.filterText.call(page, 'act');
    options.watch.filterText.call(page, 'action');
    assert.equal(pendingTimers.size, 1);
    assert.equal(page.filterCalls, 0);
    const timer = [...pendingTimers.values()][0];
    assert.ok(timer.delay >= 100 && timer.delay < 500);
    pendingTimers.clear();
    timer.callback();
    assert.equal(page.filterCalls, 1);
    assert.equal(page.$refs.powerTree.getNode(1000).visible, true);
    const groups = groupingNodes(page.seleceArray);
    const batches = groups.filter(group => group.sublevel.every(node => !String(node.id).startsWith(groupPrefix)));
    assert.ok(batches.every(group => !page.$refs.powerTree.getNode(group.id).expanded));
    assert.equal(page.filterNode('接口权限', {id: groupPrefix + '0', title: '接口权限'}), false,
        'a virtual group title must not make an entire batch match the search');
});

(async () => {
    let failed = 0;
    for (const entry of tests) {
        try {
            await entry.run();
            console.log('PASS ' + entry.name);
        } catch (error) {
            failed++;
            console.error('FAIL ' + entry.name);
            console.error(error.stack);
        }
    }
    console.log(`${tests.length - failed}/${tests.length} permissions tree checks passed`);
    process.exitCode = failed ? 1 : 0;
})();
