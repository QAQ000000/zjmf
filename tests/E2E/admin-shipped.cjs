// Shipped admin bundle must match the maintained source.
//
// The acceptance runners build resources/admin/src into a scratch directory, so a
// forgotten rebuild of public/admin never fails a gate: the tested bytes are not the
// deployed bytes. This script builds src into a temporary directory and compares the
// result with public/admin asset by asset.
const assert = require('node:assert/strict');
const fs = require('node:fs');
const os = require('node:os');
const path = require('node:path');
const {parseArgs} = require('node:util');
const {invoke, repo} = require('./support/application.cjs');

const LIVE = path.join(repo, 'public/admin');
const MANIFEST = 'admin-build.json';

function digest(file) {
    return require('node:crypto').createHash('sha256').update(fs.readFileSync(file)).digest('hex');
}

async function main() {
    const {values} = parseArgs({options: {output: {type: 'string'}}});
    const output = path.resolve(values.output || 'output/playwright/admin-shipped-' + Date.now());
    fs.mkdirSync(output, {recursive: true});
    assert.equal(fs.readdirSync(output).length, 0, 'Use an empty artifact directory');
    const scratch = fs.mkdtempSync(path.join(os.tmpdir(), 'zjmf-shipped-'));
    const candidate = path.join(scratch, 'admin');
    try {
        await invoke(process.execPath, ['resources/admin/tools/build.cjs', '--output', candidate], {
            env: {...process.env}, log: path.join(output, 'build.log'),
        });
        const built = JSON.parse(fs.readFileSync(path.join(candidate, MANIFEST), 'utf8'));
        const live = JSON.parse(fs.readFileSync(path.join(LIVE, MANIFEST), 'utf8'));
        const builtAssets = built.assets ?? {};
        const liveAssets = live.assets ?? {};

        const onlyBuilt = Object.keys(builtAssets).filter(file => !(file in liveAssets)).sort();
        const onlyLive = Object.keys(liveAssets).filter(file => !(file in builtAssets)).sort();
        const differing = Object.keys(builtAssets).filter(file => file in liveAssets)
            .filter(file => {
                const a = path.join(candidate, file);
                const b = path.join(LIVE, file);
                return !fs.existsSync(b) || !fs.existsSync(a) || digest(a) !== digest(b);
            }).sort();

        const report = {entry_built: built.entrySha256, entry_live: live.entrySha256,
            assets_built: Object.keys(builtAssets).length, assets_live: Object.keys(liveAssets).length,
            only_in_build: onlyBuilt, only_in_shipped: onlyLive, differing, status: 'Pass'};
        if (onlyBuilt.length || onlyLive.length || differing.length || built.entrySha256 !== live.entrySha256) {
            report.status = 'Fail';
        }
        fs.writeFileSync(path.join(output, 'shipped.json'), JSON.stringify(report, null, 2));
        console.log(`shipped admin: ${report.assets_built} built / ${report.assets_live} shipped, `
            + `${onlyBuilt.length} missing, ${onlyLive.length} stale, ${differing.length} different`);
        for (const file of differing.slice(0, 20)) console.log('  differs: ' + file);
        for (const file of onlyBuilt.slice(0, 20)) console.log('  not shipped: ' + file);
        for (const file of onlyLive.slice(0, 20)) console.log('  no longer built: ' + file);
        assert.equal(report.status, 'Pass',
            'public/admin is out of date: rebuild resources/admin and publish the candidate');
    } finally {
        fs.rmSync(scratch, {recursive: true, force: true});
    }
}
if (require.main === module) main().catch(error => {console.error(error); process.exitCode = 1;});
