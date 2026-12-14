const assert = require('node:assert/strict');
const fs = require('node:fs');
const http = require('node:http');
const os = require('node:os');
const path = require('node:path');
const {execFileSync} = require('node:child_process');
const test = require('node:test');
const {selectBaseline} = require('../tools/baseline.cjs');
const {buildAdmin} = require('../tools/build.cjs');
const {publish, rollback, prune, verify} = require('../tools/publish.cjs');
const {sha256} = require('../tools/webpack-inventory.cjs');

const legacyRuntime = 'js/app~5a11b65b.94a330a1.js';
const legacyOrphan = 'js/homePage~31ecd969.7cf539c0.js';
const permissionHelper = 'js/permissions-tree-compat.js';

function fileHash(root, file) {
    return sha256(fs.readFileSync(path.join(root, file)));
}

async function serve(target, candidate, before, after) {
    const delivered = new Set();
    let rejectNewIndex = false;
    const server = http.createServer((request, response) => {
        const pathname = new URL(request.url, 'http://127.0.0.1').pathname.slice('/admin/'.length);
        const file = decodeURIComponent(pathname) || 'index.html';
        const filename = path.join(target, file);
        if (!fs.existsSync(filename)) {
            response.writeHead(404).end();
            return;
        }
        const entry = fileHash(target, 'index.html');
        if (file === 'index.html' && entry === after && rejectNewIndex) {
            response.writeHead(503).end();
            return;
        }
        if (Object.hasOwn(candidate, file)) delivered.add(entry + ':' + file);
        if (file === 'index.html') delivered.add(entry);
        response.end(fs.readFileSync(filename));
    });
    await new Promise(resolve => server.listen(0, '127.0.0.1', resolve));
    return {
        url: 'http://127.0.0.1:' + server.address().port + '/admin/',
        delivered, before, after,
        set reject(value) { rejectNewIndex = value; },
        close() { return new Promise(resolve => server.close(resolve)); },
    };
}

test('admin release verifies assets, publishes the index last, prunes known files and rolls back after pruning', async context => {
    const scratch = fs.mkdtempSync(path.join(os.tmpdir(), 'zjmf-admin-publish-test-'));
    context.after(() => fs.rmSync(scratch, {recursive: true, force: true}));
    fs.chmodSync(scratch, 0o755);
    const target = path.join(scratch, 'live');
    const candidate = path.join(scratch, 'candidate');
    const webUser = execFileSync('id', ['-un'], {encoding: 'utf8'}).trim();

    await selectBaseline({}, async (frozen, revision) => {
        fs.cpSync(frozen, target, {recursive: true});
        const baselineIcon = path.join(target, 'favicon.ico');
        fs.writeFileSync(baselineIcon, 'site-owned favicon');
        fs.writeFileSync(path.join(target, 'config.js'), 'window.global = "/deployment";\n');
        const custom = 'js/homePage~31ecd969.bada5500.js';
        const other = 'themes/deployment.txt';
        fs.writeFileSync(path.join(target, custom), 'deployment-owned script');
        fs.writeFileSync(path.join(target, other), 'deployment-owned theme');
        const olderEditor = 'hugerte/0.0.1/hugerte.min.js';
        fs.mkdirSync(path.dirname(path.join(target, olderEditor)), {recursive: true});
        fs.writeFileSync(path.join(target, olderEditor), 'cached older editor');
        const localFiles = ['favicon.ico', 'config.js', custom, other, olderEditor, 'tinymce/license.txt'];
        const protectedDigests = localFiles.map(file => fileHash(target, file));

        const manifest = await buildAdmin(frozen, candidate, revision);
        const routeAsset = manifest.rebuilt[legacyRuntime];
        const editor = Object.keys(manifest.assets).find(file => file.endsWith('/hugerte.min.js'));
        assert.ok(editor);
        const site = await serve(target, manifest.assets, fileHash(target, 'index.html'), manifest.entrySha256);
        try {
            const params = {target, candidate, webUser, url: site.url};
            const asset = path.join(candidate, routeAsset);
            const pristine = fs.readFileSync(asset);
            fs.appendFileSync(asset, '/* interrupted build */');
            await assert.rejects(publish({...params, release: path.join(scratch, 'damaged')}), /Asset SHA256 mismatch/);
            assert.equal(fileHash(target, 'index.html'), site.before);
            assert.equal(fs.existsSync(path.join(scratch, 'damaged')), false);
            fs.writeFileSync(asset, pristine);
            await assert.rejects(publish({...params, release: path.join(target, 'snapshot')}), /outside the served/);

            const entry = path.join(target, 'index.html');
            const manifestFile = path.join(target, 'admin-build.json');
            const rename = fs.renameSync;
            const switchFailure = new Error('fixture: could not replace index.html');
            const failEntry = context.mock.method(fs, 'renameSync', (source, destination) => {
                if (destination === entry) throw switchFailure;
                return rename(source, destination);
            });
            try {
                await assert.rejects(publish({...params, release: path.join(scratch, 'failed-entry-rename')}),
                    error => error === switchFailure);
            } finally {
                failEntry.mock.restore();
            }
            assert.equal(fileHash(target, 'index.html'), site.before);
            assert.equal(fs.existsSync(manifestFile), false);

            site.reject = true;
            const failed = path.join(scratch, 'failed-switch');
            await assert.rejects(publish({...params, release: failed}), /HTTP asset verification failed/);
            assert.equal(fileHash(target, 'index.html'), site.before);
            assert.equal(fs.existsSync(path.join(target, 'admin-build.json')), false);
            assert.ok(fs.existsSync(path.join(failed, 'previous', 'index.html')));
            site.reject = false;

            site.reject = true;
            const remove = fs.rmSync;
            const failedManifest = path.join(scratch, 'failed-manifest-restore');
            const manifestRestoreFailure = new Error('fixture: could not remove replaced manifest');
            const failManifestRestore = context.mock.method(fs, 'rmSync', (filename, ...options) => {
                if (filename === manifestFile) throw manifestRestoreFailure;
                return remove(filename, ...options);
            });
            try {
                await assert.rejects(publish({...params, release: failedManifest}),
                    error => error instanceof AggregateError && error.errors.includes(manifestRestoreFailure));
            } finally {
                failManifestRestore.mock.restore();
                site.reject = false;
            }
            assert.equal(fileHash(target, 'index.html'), site.before, 'the browser entry is recovered even on manifest restore failure');
            assert.equal(fs.existsSync(manifestFile), true, 'the failed manifest recovery is visible to the operator');
            const previousManifest = fs.readFileSync(manifestFile);
            fs.appendFileSync(manifestFile, 'unexpected change');
            await assert.rejects(rollback({...params, release: failedManifest}), /Asset SHA256 mismatch: admin-build.json/);
            fs.writeFileSync(manifestFile, previousManifest);
            assert.equal((await rollback({...params, release: failedManifest})).entrySha256, site.before);
            assert.equal(fs.existsSync(manifestFile), false);

            const release = path.join(scratch, 'release');
            const result = await publish({...params, release});
            assert.equal(result.entrySha256, site.after);
            assert.ok(site.delivered.has(site.before + ':' + routeAsset), 'the new resource was served under the old entry');
            assert.ok(site.delivered.has(site.before + ':' + editor), 'the new editor was served before the entry switch');
            assert.equal(fileHash(target, editor), manifest.assets[editor]);
            assert.ok(site.delivered.has(site.after), 'the new index was served after installation');
            assert.ok(fs.existsSync(path.join(target, legacyRuntime)), 'old open pages can still load their assets');
            assert.ok(fs.existsSync(path.join(target, legacyOrphan)));
            assert.deepEqual(localFiles.map(file => fileHash(target, file)), protectedDigests);
            assert.equal((await verify(params)).protectedFiles, 381);

            const oldRuntime = path.join(target, legacyRuntime);
            const oldBytes = fs.readFileSync(oldRuntime);
            fs.appendFileSync(oldRuntime, '/* modified after snapshot */');
            await assert.rejects(prune({...params, release}), /Old asset has changed/);
            assert.ok(fs.existsSync(path.join(target, legacyOrphan)));
            fs.writeFileSync(oldRuntime, oldBytes);

            const pruned = await prune({...params, release});
            assert.equal(pruned.removed, result.prunable);
            assert.equal(fs.existsSync(oldRuntime), false);
            assert.equal(fs.existsSync(path.join(target, legacyOrphan)), false);
            assert.equal(fs.existsSync(path.join(target, permissionHelper)), false);
            assert.deepEqual(localFiles.map(file => fileHash(target, file)), protectedDigests);
            assert.equal((await prune({...params, release})).removed, 0);

            const restored = await rollback({...params, release});
            assert.equal(restored.entrySha256, site.before);
            assert.equal(fileHash(target, legacyRuntime), sha256(oldBytes));
            assert.equal(fileHash(target, legacyOrphan), fileHash(frozen, legacyOrphan));
            assert.equal(fileHash(target, permissionHelper), fileHash(frozen, permissionHelper));
            assert.equal(fs.existsSync(path.join(target, 'admin-build.json')), false);
            assert.ok(fs.existsSync(path.join(target, routeAsset)), 'candidate pages retain cached asset paths');
            assert.equal(fileHash(target, editor), manifest.assets[editor]);
            assert.equal((await verify(params)).entrySha256, site.before);
            assert.deepEqual(localFiles.map(file => fileHash(target, file)), protectedDigests);
        } finally {
            await site.close();
        }
    });
});
