const assert = require('node:assert/strict');
const fs = require('node:fs');
const os = require('node:os');
const path = require('node:path');
const {parseArgs} = require('node:util');
const {invoke, repo} = require('../tests/E2E/support/application.cjs');

async function main() {
    const {values} = parseArgs({options: {output: {type: 'string'}}});
    const output = path.resolve(values.output || 'output/playwright/catalog-acceptance-' + Date.now());
    fs.mkdirSync(output, {recursive: true});
    assert.equal(fs.readdirSync(output).length, 0, 'Use an empty artifact directory');
    const scratch = fs.mkdtempSync(path.join(os.tmpdir(), 'zjmf-catalog-acceptance-'));
    const candidate = path.join(scratch, 'admin');
    const env = {...process.env, APP_PHP: process.env.APP_PHP || '/www/server/php/84/bin/php'};
    const names = ['source-regressions', 'app-size', 'build', 'frontend', 'mysql', 'browser-guard', 'catalog-browser'];
    const stages = names.map(name => ({name, status: 'Not Run', required: true}));
    const suites = ['CatalogPublicationSettingsTest', 'CatalogPublicationAdminTest', 'CatalogPublicationBatchEditTest', 'CatalogPublicationUpgradeTest',
        'AdminProductBatchEditTest',
        'PublicCatalogPricesTest', 'PublicCatalogPagesTest', 'AdminProductEditWorkflowTest',
        'AdminProductUpstreamEditTest', 'BusinessDatabaseUpgradeTest', 'ProductCatalogueQueryBudgetTest',
        'ProductCatalogueDefaultsCompatibilityTest', 'HomeCartGlobalSearchQueryBudgetTest', 'ProductDisplayCycleTest'];
    async function run(name, executable, args, check = () => {}) {
        const row = stages.find(row => row.name === name);
        const start = Date.now();
        try {
            const text = await invoke(executable, args, {cwd: repo, env, log: path.join(output, name + '.log')});
            check(text, row);row.status = 'Pass';
        } catch (error) {row.status = 'Fail';row.error = error.message;throw error;}
        finally {row.seconds = (Date.now() - start) / 1000;}
        console.log(`${name}: ${row.status} (${row.seconds}s)`);
    }
    const nodeSummary = (text, row) => {
        row.counts = Object.fromEntries([...text.matchAll(/^ℹ (pass|fail|skipped|cancelled|todo) (\d+)$/gm)]
            .map(match => [match[1], Number(match[2])]));
        assert.ok(row.counts.pass > 0);
        for (const key of ['fail', 'skipped', 'cancelled', 'todo']) assert.equal(row.counts[key], 0);
    };
    try {
        await run('source-regressions', process.execPath, ['scripts/check-source-regressions.cjs']);
        await run('app-size', env.APP_PHP, ['-d', 'opcache.enable_cli=0', '-d', 'opcache.jit=0', 'scripts/check-app-file-size.php']);
        await run('build', process.execPath, ['resources/admin/tools/build.cjs', '--output', candidate]);
        await run('frontend', 'npm', ['--prefix', 'resources/admin', 'test'], nodeSummary);
        await run('mysql', 'bash', ['scripts/test-mysql57.sh', '--filter', suites.join('|'), '--fail-on-warning',
            '--fail-on-deprecation', '--fail-on-phpunit-deprecation', '--fail-on-skipped', '--fail-on-risky',
            '--log-junit', path.join(output, 'mysql.xml')], (text, row) => {
            const xml = fs.readFileSync(path.join(output, 'mysql.xml'), 'utf8');
            assert.doesNotMatch(xml, /<(?:failure|error|skipped)(?:\s|>)/);
            const executed = new Map([...xml.matchAll(/<testsuite\s([^>]*)>/g)].map(match => [
                match[1].match(/\bname="([^"]+)"/)?.[1], Number(match[1].match(/\btests="(\d+)"/)?.[1] || 0)]));
            for (const name of suites) assert.ok(executed.get('Tests\\Feature\\' + name) > 0, 'Required suite did not execute: ' + name);
            const summary = xml.match(/<testsuite\s[^>]*tests="\d+"[^>]*>/)?.[0];
            row.counts = Object.fromEntries(['tests', 'assertions', 'errors', 'failures', 'skipped']
                .map(key => [key, Number(summary.match(new RegExp(key + '="(\\d+)"'))[1])]));
            row.suites = suites;
        });
        await run('browser-guard', process.execPath, ['--test', 'tests/E2E/browser-guard.test.cjs'], nodeSummary);
        await run('catalog-browser', process.execPath, ['tests/E2E/catalog-browser.cjs', '--candidate', candidate,
            '--output', path.join(output, 'browser')], () => {
            assert.equal(JSON.parse(fs.readFileSync(path.join(output, 'browser/result.json'))).status, 'Pass');
            assert.equal(JSON.parse(fs.readFileSync(path.join(output, 'browser/database-cleanup.json'))).dropped, true);
        });
    } finally {
        fs.rmSync(scratch, {recursive: true, force: true});
        const counts = Object.fromEntries(['Pass', 'Fail', 'Skip', 'Not Run'].map(status => [status, stages.filter(row => row.status === status).length]));
        fs.writeFileSync(path.join(output, 'ledger.json'), JSON.stringify({scope: 'catalog-seo-geo-fullstack', counts, stages,
            not_run: ['all-project PHP suite', 'external supplier delivery', 'production database upgrade', 'frontend publication']}, null, 2));
        console.table(stages.map(({name, status}) => ({name, status})));
    }
    assert.ok(stages.every(row => row.status === 'Pass'));
}
main().catch(error => {console.error(error);process.exitCode = 1;});
