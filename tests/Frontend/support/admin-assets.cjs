const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');

const admin = process.env.ZJMF_ADMIN_FRONTEND_DIR || path.resolve(__dirname, '../../../public/admin');
const manifestFile = path.join(admin, 'admin-build.json');
const candidate = fs.existsSync(manifestFile) ? JSON.parse(fs.readFileSync(manifestFile, 'utf8')) : null;
const index = fs.readFileSync(path.join(admin, 'index.html'), 'utf8');

function readScript(file) {
    return fs.readFileSync(path.join(admin, 'js', file), 'utf8');
}

function escapePattern(name) {
    return name.replace(/[.*+?^${}()|[\]\\]/g, '\\$&');
}

function entryFile(name) {
    const pattern = new RegExp('\\bjs/(' + escapePattern(name) + '\\.[a-f0-9]{8}\\.js)(?=[\\s"\'?#>])');
    const file = index.match(pattern)?.[1];
    assert.ok(file, 'The HTML does not load ' + name);
    return file;
}

const runtimeFile = entryFile('app~5a11b65b');
const runtime = readScript(runtimeFile);

function chunkHashes(name) {
    const pattern = new RegExp('"' + escapePattern(name) + '":"([a-f0-9]{8})"', 'g');
    const hashes = Array.from(runtime.matchAll(pattern), match => match[1]);
    assert.ok(hashes.length, 'The runtime does not map ' + name);
    return hashes;
}

function chunkFile(name) {
    return name + '.' + chunkHashes(name)[0] + '.js';
}

module.exports = {admin, candidate, index, runtimeFile, runtime, readScript, entryFile, chunkHashes, chunkFile};
