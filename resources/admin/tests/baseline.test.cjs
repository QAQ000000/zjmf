const assert = require('node:assert/strict');
const fs = require('node:fs');
const os = require('node:os');
const path = require('node:path');
const test = require('node:test');
const {assertOutputDirectory, inspectBaseline, readFactory, selectBaseline} = require('../tools/baseline.cjs');

test('the tagged inventory retains route dependencies and every registration in the patched permissions chunk', async () => {
    let extractedDirectory;
    await selectBaseline({}, (directory, revision) => {
        extractedDirectory = directory;
        const inventory = inspectBaseline(directory, revision);
        assert.equal(revision, '2012eacff48761c8a702f2ada13a3c1bd76e5d4a');
        assert.equal(inventory.count.selectedJsFiles, 275);
        assert.equal(inventory.count.selectedCssFiles, 171);
        assert.equal(inventory.count.routeRecords, 229);
        assert.equal(inventory.count.factories, 3214);
        assert.equal(inventory.count.uniqueModuleIds, 2379);
        assert.equal(inventory.count.duplicatedFactoryIds, 109);
        assert.equal(inventory.count.uniqueScopeIdsByCss, 193);
        assert.deepEqual(inventory.missing, []);
        assert.deepEqual(inventory.missingRequires, []);
        assert.ok(inventory.orphans.includes('js/AnnualStatistics~31ecd969.43761d4b.js'));
        assert.equal(inventory.modules['4ce9'][0].file, 'js/AnnualStatistics~31ecd969.07ecd9f1.js');
        assert.ok(inventory.modules['0'][0].require.includes('db4d'));
        assert.ok(inventory.modules['1'][0].require.includes('56d7'));
        assert.ok(inventory.modules['a18c'][0].loadChunk.includes('AnnualStatistics~31ecd969'));

        const [permissionAdapter] = inventory.modules['zjmf-permissions-tree'];
        const [permissionPage] = inventory.modules['7db2'];
        assert.equal(permissionAdapter.file, permissionPage.file);
        assert.equal(permissionAdapter.registrationIndex, 0);
        assert.deepEqual(permissionAdapter.registrationChunkIds, []);
        assert.equal(permissionPage.registrationIndex, 1);
        assert.ok(permissionPage.require.includes(permissionAdapter.id));
        assert.match(readFactory(directory, permissionAdapter), /module\.exports/);
        assert.throws(() => readFactory(directory, {...permissionAdapter, factorySha256: 'mismatch'}), /fingerprint/);
    });
    assert.equal(fs.existsSync(extractedDirectory), false);
});

test('scope inventory accepts normal boolean arguments as well as minified flags', async context => {
    const scratch = fs.mkdtempSync(path.join(os.tmpdir(), 'admin-normal-scope-'));
    context.after(() => fs.rmSync(scratch, {recursive: true, force: true}));
    await selectBaseline({}, directory => {
        fs.cpSync(directory, scratch, {recursive: true});
        const original = inspectBaseline(scratch);
        const definition = original.modules['7abe'][0];
        const file = path.join(scratch, definition.file);
        const source = fs.readFileSync(file, 'utf8');
        const factory = readFactory(scratch, definition);
        const updated = factory.replace(/,!1,null,"([a-f0-9]{8})",null/g, ',false,null,"$1",null');
        assert.notEqual(updated, factory);
        fs.writeFileSync(file, source.slice(0, definition.range.start[2]) + updated + source.slice(definition.range.end[2]));
        assert.deepEqual(inspectBaseline(scratch).modules['7abe'][0].scopeIds.slice().sort(), definition.scopeIds.slice().sort());
    });
});

test('temporary output rejects the live tree and input tree even through a symbolic link', t => {
    const scratch = fs.mkdtempSync(path.join(os.tmpdir(), 'admin-output-test-'));
    t.after(() => fs.rmSync(scratch, {recursive: true, force: true}));
    const live = path.resolve(__dirname, '../../../public/admin');
    const source = path.join(scratch, 'source');
    const alias = path.join(scratch, 'live');
    fs.mkdirSync(source);
    fs.symlinkSync(live, alias);
    assert.throws(() => assertOutputDirectory(live, source), /separate/);
    assert.throws(() => assertOutputDirectory(path.join(alias, 'new'), source), /separate/);
    assert.throws(() => assertOutputDirectory(path.join(source, 'new'), source), /separate/);
    assert.equal(assertOutputDirectory(path.join(scratch, 'new'), source), path.join(scratch, 'new'));
});
