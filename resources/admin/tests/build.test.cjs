const assert = require('node:assert/strict');
const {execFileSync} = require('node:child_process');
const fs = require('node:fs');
const os = require('node:os');
const path = require('node:path');
const test = require('node:test');
const {inspectBaseline, selectBaseline} = require('../tools/baseline.cjs');
const {buildAdmin} = require('../tools/build.cjs');
const {recoverSources} = require('../tools/restore.cjs');
const {flattenRoutes, sha256} = require('../tools/webpack-inventory.cjs');

function snapshot(directory) {
    const entries = {};
    for (const file of fs.readdirSync(directory, {recursive: true}).sort()) {
        const target = path.join(directory, file);
        if (fs.statSync(target).isFile()) entries[file] = sha256(fs.readFileSync(target));
    }
    return entries;
}

function routeContracts(inventory) {
    return flattenRoutes(inventory.routes).map(({fullPath, name, redirect, meta, moduleId, loadChunk}) =>
        ({fullPath, name, redirect, meta, moduleId, loadChunk})
    );
}

test('tag rebuild emits the restored factories with the original runtime and behavior contracts', async context => {
    const scratch = fs.mkdtempSync(path.join(os.tmpdir(), 'zjmf-f1-test-'));
    context.after(() => fs.rmSync(scratch, {recursive: true, force: true}));
    await selectBaseline({}, async (directory, revision) => {
        const regenerated = path.join(scratch, 'regenerated');
        const checkedIn = path.join(__dirname, '../src');
        assert.throws(() => recoverSources(directory, checkedIn, revision), /empty output directory/);
        recoverSources(directory, regenerated, revision);
        assert.deepEqual(snapshot(regenerated), snapshot(checkedIn), 'checked-in source matches a fresh restore');

        const candidate = path.join(scratch, 'candidate');
        const result = await buildAdmin(directory, candidate, revision);
        assert.equal(result.restoredModules.length, 14);

        const baseline = inspectBaseline(directory);
        const compiled = inspectBaseline(candidate);
        assert.deepEqual(routeContracts(compiled), routeContracts(baseline));
        assert.deepEqual(compiled.initialAssets.map(asset => asset.file), baseline.initialAssets.map(asset =>
            result.rebuilt[asset.file] ?? asset.file
        ));
        assert.deepEqual(compiled.modules['zjmf-permissions-tree'][0].registrationChunkIds, []);
        assert.equal(compiled.modules['zjmf-permissions-tree'][0].registrationIndex, 0);
        assert.equal(compiled.modules['7db2'][0].registrationIndex, 1);

        for (const [before, after] of Object.entries(result.rebuilt)) {
            assert.notEqual(after, before);
            const actual = sha256(fs.readFileSync(path.join(candidate, after))).slice(0, 8);
            assert.ok(after.includes('.' + actual + '.'), after);
            if (after.endsWith('.css')) {
                assert.deepEqual(fs.readFileSync(path.join(candidate, after)), fs.readFileSync(path.join(directory, before)));
            }
        }
        const filesBefore = snapshot(directory);
        const filesAfter = snapshot(candidate);
        for (const [file, digest] of Object.entries(filesBefore)) {
            if (file === 'index.html' || file.startsWith('js/') || file.startsWith('css/')) continue;
            assert.equal(filesAfter[file], digest, file);
        }

        const root = path.resolve(__dirname, '../../..');
        for (const script of ['statistics-pages.cjs', 'permissions-tree.cjs']) {
            const env = {...process.env, ZJMF_ADMIN_FRONTEND_DIR: candidate};
            const output = execFileSync(process.execPath, ['tests/Frontend/' + script], {cwd: root, env, encoding: 'utf8'});
            context.diagnostic(output.trim().split('\n').at(-1));
        }
    });
});
