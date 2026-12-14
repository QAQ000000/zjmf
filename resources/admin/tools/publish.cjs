const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const {execFileSync} = require('node:child_process');
const {randomUUID} = require('node:crypto');
const {parseArgs} = require('node:util');
const {inspectBaseline, selectBaseline} = require('./baseline.cjs');
const {sha256} = require('./webpack-inventory.cjs');
const {assetPath, bundlePaths, expectedFiles, pathsInRoot, snapshot} = require('./release-assets.cjs');

const repositoryPublic = path.resolve(__dirname, '../../../public');
const defaultTarget = path.join(repositoryPublic, 'admin');
const entryFile = 'index.html';
const buildFile = 'admin-build.json';
const oldPermissionHelper = 'js/permissions-tree-compat.js';

function directory(name) {
    if (!name) throw new Error('Specify a directory');
    const canonical = fs.realpathSync(name);
    if (!fs.statSync(canonical).isDirectory()) throw new Error('Expected a directory at ' + canonical);
    return canonical;
}

function proposedDirectory(name) {
    if (fs.existsSync(name)) return directory(name);
    return path.join(proposedDirectory(path.dirname(name)), path.basename(name));
}

function overlaps(left, right) {
    const contains = (parent, child) => {
        const relative = path.relative(parent, child);
        return relative === '' || !path.isAbsolute(relative) && relative.split(path.sep)[0] !== '..';
    };
    return contains(left, right) || contains(right, left);
}

function releaseDirectory(name, target, create = false) {
    if (!name) throw new Error('Specify --release outside the served document root');
    const release = proposedDirectory(path.resolve(name));
    const targetParent = path.dirname(target);
    const documentRoot = path.basename(targetParent) === 'public' ? targetParent : target;
    if (overlaps(release, documentRoot) || overlaps(release, directory(repositoryPublic))) {
        throw new Error('Release snapshots must be outside the served document root');
    }
    if (create && fs.existsSync(release) && fs.readdirSync(release).length) {
        throw new Error('Use an empty --release directory');
    }
    return release;
}

function managed(filename) {
    return /^hugerte\/\d+\.\d+\.\d+\/(?:[a-z0-9_-]+\/)*[a-z0-9_.-]+$/i.test(filename)
        || /^(?:js\/[^/]+\.[0-9a-f]{8}\.js|css\/[^/]+\.[0-9a-f]{8}\.css|(?:fonts|img|media)\/[^/]+\.[0-9a-f]{8}\.[a-z0-9]+)$/i.test(filename);
}

function destination(target, file) {
    const filename = assetPath(target, file);
    if (!managed(file) && ![entryFile, buildFile, oldPermissionHelper].includes(file)) {
        throw new Error('Path is outside the generated asset set: ' + file);
    }
    const parent = path.dirname(filename);
    if (proposedDirectory(parent) !== parent) throw new Error('Asset directory is a symbolic link: ' + file);
    const entry = fs.lstatSync(filename, {throwIfNoEntry: false});
    if (entry && !entry.isFile()) throw new Error('Expected a regular generated file: ' + file);
    return filename;
}

function digestIfPresent(filename) {
    if (!fs.existsSync(filename)) return null;
    return sha256(fs.readFileSync(filename));
}

function ordered(values) {
    return Object.fromEntries(Object.keys(values).sort().map(key => [key, values[key]]));
}

function checkDigests(root, expected) {
    for (const [file, digest] of Object.entries(expected)) {
        if (digestIfPresent(assetPath(root, file)) !== digest) {
            throw new Error('Asset SHA256 mismatch: ' + file);
        }
    }
}

function view(root, {candidate = false} = {}) {
    const build = destination(root, buildFile);
    const manifestSha256 = digestIfPresent(build);
    const manifest = manifestSha256 ? JSON.parse(fs.readFileSync(build, 'utf8')) : null;
    const entrySha256 = digestIfPresent(destination(root, entryFile));
    if (candidate && !manifest) throw new Error('Build candidate is missing ' + buildFile);
    if (manifest) {
        if (manifest.entrySha256 !== entrySha256) throw new Error('Entry SHA256 mismatch');
        for (const file of Object.keys(manifest.assets ?? {})) {
            if (!managed(file)) throw new Error('Invalid managed asset in manifest: ' + file);
            destination(root, file);
        }
        checkDigests(root, manifest.assets ?? {});
    }
    const inventory = inspectBaseline(root);
    if (inventory.missing.length || inventory.missingRequires.length || inventory.targetMismatch.length) {
        throw new Error('Incomplete admin runtime inventory');
    }
    const files = expectedFiles(root, inventory);
    const requiredPaths = [...new Set([...bundlePaths(inventory), ...files.editor, ...files.referenced.filter(managed)])];
    if (requiredPaths.some(file => !managed(file))) throw new Error('Unmanaged runtime bundle name');
    const assets = manifest ? manifest.assets : snapshot(root, requiredPaths);
    if (!assets || requiredPaths.some(file => !Object.hasOwn(assets, file))) {
        throw new Error('Build manifest omits runtime assets');
    }
    if (manifest && !Object.hasOwn(manifest, 'references')) {
        throw new Error('Build manifest omits resource references');
    }
    if (manifest && manifest.stats.routeRecords !== inventory.count.routeRecords) {
        throw new Error('Build manifest route count differs from runtime');
    }
    if (candidate) {
        assert.deepEqual(ordered(assets), snapshot(root, files.managed), 'Candidate asset inventory differs');
        assert.deepEqual(manifest.protectedAssets, snapshot(root, files.protected), 'Candidate static SHA256 differs');
        assert.deepEqual(manifest.references, files.referenced, 'Candidate resource references differ');
    }
    for (const file of files.referenced) {
        if (!fs.statSync(assetPath(root, file)).isFile()) throw new Error('Missing runtime file: ' + file);
    }
    return {entrySha256, manifestSha256, assets, references: files.referenced, protected: files.protected};
}

function protectedFiles(target, excluded) {
    const files = fs.readdirSync(target).flatMap(root => pathsInRoot(target, root));
    return Object.fromEntries(files.filter(file => !excluded.has(file)).sort().map(file => {
        const filename = assetPath(target, file);
        const info = fs.lstatSync(filename);
        if (info.isSymbolicLink()) {
            const link = fs.readlinkSync(filename);
            const content = fs.statSync(filename, {throwIfNoEntry: false})?.isFile() ? digestIfPresent(filename) : null;
            return [file, {link, content}];
        }
        return [file, digestIfPresent(filename)];
    }));
}

function verifyReadable(root, files, user) {
    const filenames = [...new Set(files)].map(file => assetPath(root, file));
    const code = "const fs = require('node:fs'); for (const file of JSON.parse(fs.readFileSync(0, 'utf8'))) fs.accessSync(file, fs.constants.R_OK);";
    const options = {input: JSON.stringify(filenames), encoding: 'utf8', stdio: ['pipe', 'pipe', 'pipe']};
    try {
        const uid = Number(execFileSync('id', ['-u', user], {encoding: 'utf8'}).trim());
        if (uid === process.getuid()) execFileSync(process.execPath, ['-e', code], options);
        else execFileSync('runuser', ['-u', user, '--', process.execPath, '-e', code], options);
    } catch (error) {
        throw new Error('Assets must be readable by ' + user + ': ' + (error.stderr?.trim() || error.message), {cause: error});
    }
}

async function verifyHttp(base, digests) {
    if (!base) return;
    const url = new URL(base);
    if (!['http:', 'https:'].includes(url.protocol) || url.search || url.hash || !url.pathname.endsWith('/')) {
        throw new Error('Use a trailing-slash HTTP(S) --url pointing at the admin entry');
    }
    const files = Object.entries(digests);
    for (let offset = 0; offset < files.length; offset += 16) {
        const checks = await Promise.allSettled(files.slice(offset, offset + 16).map(async ([file, digest]) => {
            const location = file === entryFile ? url : new URL(file.split('/').map(encodeURIComponent).join('/'), url);
            try {
                const response = await fetch(location, {
                    redirect: 'error', cache: 'no-store', headers: {Connection: 'close'},
                    signal: AbortSignal.timeout(10000),
                });
                const body = Buffer.from(await response.arrayBuffer());
                if (!response.ok) throw new Error('status ' + response.status);
                if (sha256(body) !== digest) throw new Error('response SHA256 mismatch');
            } catch (error) {
                throw new Error('HTTP asset verification failed for ' + location + ' (' + error.message + ')', {cause: error});
            }
        }));
        const failure = checks.find(result => result.status === 'rejected');
        if (failure) throw failure.reason;
    }
}

async function verifyVersion(target, value, user, url) {
    assertEntry(target, value);
    const required = [...new Set([...value.references, ...value.protected])];
    verifyReadable(target, [entryFile, ...(value.manifestSha256 ? [buildFile] : []), ...Object.keys(value.assets), ...required], user);
    checkDigests(target, value.assets);
    const httpDigests = {...value.assets, ...snapshot(target, value.references), [entryFile]: value.entrySha256};
    if (value.manifestSha256) httpDigests[buildFile] = value.manifestSha256;
    await verifyHttp(url, httpDigests);
}

function atomicWrite(filename, content, replace = true) {
    fs.mkdirSync(path.dirname(filename), {recursive: true, mode: 0o755});
    const temporary = filename + '.' + randomUUID() + '.tmp';
    try {
        fs.writeFileSync(temporary, content, {mode: 0o644, flag: 'wx'});
        fs.chmodSync(temporary, 0o644);
        if (replace) fs.renameSync(temporary, filename);
        else fs.linkSync(temporary, filename);
    } finally {
        fs.rmSync(temporary, {force: true});
    }
}

function installAssets(source, target, assets) {
    const pending = [];
    for (const [file, digest] of Object.entries(assets)) {
        const filename = destination(target, file);
        const present = digestIfPresent(filename);
        if (present === digest) continue;
        if (present !== null) throw new Error('Immutable asset collision: ' + file);
        pending.push([file, filename, digest]);
    }
    for (const [file, filename, digest] of pending) {
        const content = fs.readFileSync(assetPath(source, file));
        if (sha256(content) !== digest) throw new Error('Asset changed before installation: ' + file);
        atomicWrite(filename, content, false);
    }
    return pending.length;
}

function assertEntry(target, value) {
    checkDigests(target, {[entryFile]: value.entrySha256, [buildFile]: value.manifestSha256});
}

function readEntry(source, value) {
    const html = fs.readFileSync(destination(source, entryFile));
    const manifestPath = destination(source, buildFile);
    const build = fs.existsSync(manifestPath) ? fs.readFileSync(manifestPath) : null;
    if (sha256(html) !== value.entrySha256 || (build && sha256(build)) !== value.manifestSha256) {
        throw new Error('Release entry has changed: ' + source);
    }
    return {html, build};
}

function writeEntryFile(filename, content) {
    if (content === null) fs.rmSync(filename, {force: true});
    else atomicWrite(filename, content);
}

async function switchEntry(source, target, before, after, verify) {
    const previous = readEntry(target, before);
    const next = readEntry(source, after);
    const entryFiles = [
        [buildFile, 'build', before.manifestSha256],
        [entryFile, 'html', before.entrySha256],
    ];
    try {
        for (const [file, key] of entryFiles) {
            writeEntryFile(destination(target, file), next[key]);
        }
        await verify();
    } catch (error) {
        const recoveryErrors = [];
        // Restore the browser entry first and check each file after a partial switch.
        for (const [file, key, digest] of entryFiles.toReversed()) {
            try {
                const filename = destination(target, file);
                if (digestIfPresent(filename) !== digest) {
                    writeEntryFile(filename, previous[key]);
                }
                checkDigests(target, {[file]: digest});
            } catch (recoveryError) {
                recoveryErrors.push(recoveryError);
            }
        }
        if (recoveryErrors.length) {
            throw new AggregateError([error, ...recoveryErrors], 'Failed to switch and recover the admin entry');
        }
        throw error;
    }
}

async function withLock(target, apply) {
    const lock = path.join(path.dirname(target), '.' + path.basename(target) + '.release-lock');
    fs.mkdirSync(lock, {mode: 0o700});
    try {
        return await apply();
    } finally {
        fs.rmdirSync(lock);
    }
}

function pruneList(target, before, after, frozen) {
    const eligible = before.manifestSha256 ? {...before.assets} : {};
    const archive = inspectBaseline(frozen);
    for (const file of [...bundlePaths(archive), ...archive.orphans]) {
        if (managed(file) || file === oldPermissionHelper) {
            eligible[file] ??= digestIfPresent(assetPath(frozen, file));
        }
    }
    return Object.fromEntries(Object.entries(eligible).filter(([file, digest]) =>
        !Object.hasOwn(after.assets, file) && digest && digestIfPresent(destination(target, file)) === digest
    ));
}

function backupRelease(target, release, before, after, prunable, preserved) {
    const previous = path.join(release, 'previous');
    fs.mkdirSync(previous, {recursive: true, mode: 0o700});
    fs.chmodSync(release, 0o700);
    const files = {...before.assets, ...prunable, [entryFile]: before.entrySha256};
    if (before.manifestSha256) files[buildFile] = before.manifestSha256;
    checkDigests(target, files);
    for (const file of Object.keys(files)) {
        const filename = assetPath(previous, file);
        fs.mkdirSync(path.dirname(filename), {recursive: true, mode: 0o700});
        fs.copyFileSync(assetPath(target, file), filename, fs.constants.COPYFILE_EXCL);
    }
    checkDigests(previous, files);
    const state = {version: 1, target, before, after, prunable, protectedAssets: preserved};
    fs.writeFileSync(path.join(release, 'release.json'), JSON.stringify(state, null, 2) + '\n', {flag: 'wx', mode: 0o600});
}

function verifyProtected(target, excluded, before) {
    assert.deepEqual(protectedFiles(target, excluded), before, 'Protected files changed during release');
}

function releaseAssets(state) {
    return new Set([entryFile, buildFile, ...Object.keys(state.before.assets),
        ...Object.keys(state.after.assets), ...Object.keys(state.prunable)]);
}

async function publish({target: output = defaultTarget, candidate: input, release: location, webUser = 'www', url}) {
    const target = directory(output);
    const candidate = directory(input);
    const release = releaseDirectory(location, target, true);
    if (overlaps(candidate, target) || overlaps(candidate, release)) {
        throw new Error('Candidate, target and release snapshot must be separate directories');
    }
    return withLock(target, async () => {
        const after = view(candidate, {candidate: true});
        await verifyVersion(candidate, after, webUser);
        const before = view(target);
        const prunable = await selectBaseline({}, frozen => pruneList(target, before, after, frozen));
        const excluded = releaseAssets({before, after, prunable});
        const preserved = protectedFiles(target, excluded);
        backupRelease(target, release, before, after, prunable, preserved);
        const added = installAssets(candidate, target, after.assets);
        const references = snapshot(target, after.references);
        verifyReadable(target, [...Object.keys(after.assets), ...after.protected, ...after.references], webUser);
        await verifyHttp(url, {...after.assets, ...references});
        verifyProtected(target, excluded, preserved);
        await switchEntry(candidate, target, before, after, async () => {
            await verifyVersion(target, after, webUser, url);
            verifyProtected(target, excluded, preserved);
        });
        return {target, release, entrySha256: after.entrySha256, added,
            protectedFiles: Object.keys(preserved).length, prunable: Object.keys(prunable).length};
    });
}

function currentRelease(target, location) {
    const release = releaseDirectory(location, target);
    const state = JSON.parse(fs.readFileSync(path.join(release, 'release.json'), 'utf8'));
    if (state.version !== 1 || state.target !== target) throw new Error('Release snapshot does not match this target');
    return {release, state};
}

async function rollback({target: output = defaultTarget, release: location, webUser = 'www', url}) {
    const target = directory(output);
    return withLock(target, async () => {
        const {release, state} = currentRelease(target, location);
        const current = {};
        // A failed switch can leave one file from each version in this snapshot.
        for (const [file, key] of [[entryFile, 'entrySha256'], [buildFile, 'manifestSha256']]) {
            const digest = digestIfPresent(destination(target, file));
            if (digest !== state.before[key] && digest !== state.after[key]) {
                throw new Error('Asset SHA256 mismatch: ' + file);
            }
            current[key] = digest;
        }
        const previous = directory(path.join(release, 'previous'));
        const excluded = releaseAssets(state);
        const preserved = protectedFiles(target, excluded);
        const previousAssets = {...state.before.assets, ...state.prunable};
        installAssets(previous, target, previousAssets);
        verifyReadable(target, [...Object.keys(previousAssets), ...state.before.protected, ...state.before.references], webUser);
        await verifyHttp(url, {...state.before.assets, ...snapshot(target, state.before.references)});
        await switchEntry(previous, target, current, state.before, async () => {
            await verifyVersion(target, state.before, webUser, url);
            verifyProtected(target, excluded, preserved);
        });
        return {target, release, entrySha256: state.before.entrySha256, protectedFiles: Object.keys(preserved).length};
    });
}

async function prune({target: output = defaultTarget, release: location, webUser = 'www', url}) {
    const target = directory(output);
    return withLock(target, async () => {
        const {release, state} = currentRelease(target, location);
        assertEntry(target, state.after);
        const active = view(target);
        await verifyVersion(target, active, webUser, url);
        const excluded = releaseAssets(state);
        const preserved = protectedFiles(target, excluded);
        const previous = directory(path.join(release, 'previous'));
        checkDigests(previous, state.prunable);
        const paths = [];
        for (const [file, digest] of Object.entries(state.prunable)) {
            if (Object.hasOwn(active.assets, file) || active.references.includes(file)) {
                throw new Error('Refusing to prune a referenced asset: ' + file);
            }
            const filename = destination(target, file);
            const contents = digestIfPresent(filename);
            if (contents === null) continue;
            if (contents !== digest) throw new Error('Old asset has changed since the release snapshot: ' + file);
            paths.push(filename);
        }
        for (const filename of paths) fs.unlinkSync(filename);
        checkDigests(target, active.assets);
        verifyProtected(target, excluded, preserved);
        return {target, release, removed: paths.length, protectedFiles: Object.keys(preserved).length};
    });
}

async function verify({target: output = defaultTarget, webUser = 'www', url}) {
    const target = directory(output);
    const active = view(target);
    await verifyVersion(target, active, webUser, url);
    return {target, entrySha256: active.entrySha256, assets: Object.keys(active.assets).length,
        referencedStaticFiles: active.references.length, protectedFiles: active.protected.length};
}

const operations = {publish, rollback, prune, verify};

if (require.main === module) {
    const [command, ...args] = process.argv.slice(2);
    const {values} = parseArgs({
        args, options: {
            candidate: {type: 'string'}, release: {type: 'string'}, target: {type: 'string'},
            'web-user': {type: 'string'}, url: {type: 'string'},
        },
    });
    if (!Object.hasOwn(operations, command)) throw new Error('Specify publish, rollback, prune or verify');
    operations[command]({...values, webUser: values['web-user']}).then(result => {
        process.stdout.write(JSON.stringify(result, null, 2) + '\n');
    }).catch(error => { process.stderr.write(error.stack + '\n'); process.exitCode = 1; });
}

module.exports = operations;
