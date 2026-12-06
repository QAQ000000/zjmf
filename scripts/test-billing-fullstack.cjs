// Phase 1 acceptance: compiled admin + required MySQL regressions + real billing UI.
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const os = require('node:os');
const {parseArgs} = require('node:util');
const {invoke, repo} = require('../tests/E2E/support/application.cjs');
async function main() {
    const {values} = parseArgs({options: {output: {type: 'string'}}});
    const output = path.resolve(values.output || 'output/playwright/billing-acceptance-' + Date.now());
    fs.mkdirSync(output, {recursive: true});
    assert.equal(fs.readdirSync(output).length, 0, 'Use an empty acceptance output directory');
    const scratch = fs.mkdtempSync(path.join(os.tmpdir(), 'zjmf-billing-acceptance-'));
    const candidate = path.join(scratch, 'admin');
    const env = {...process.env, APP_PHP: process.env.APP_PHP || '/www/server/php/84/bin/php'};
    fs.mkdirSync(path.join(scratch, 'cli-ini'));
    fs.writeFileSync(path.join(scratch, 'cli-ini/e2e.ini'), 'opcache.enable_cli=0\nopcache.jit=0\nopcache.jit_buffer_size=0\nmemory_limit=512M\n');
    env.PHP_INI_SCAN_DIR = (process.env.PHP_INI_SCAN_DIR || '') + ':' + path.join(scratch, 'cli-ini');
    const stages = ['build', 'frontend', 'mysql-core', 'browser-guard', 'billing-browser'].map(name => ({name, required: true, status: 'Not Run'}));
    stages.push({name: 'legacy-checkout-browser', required: false, status: 'Not Run', reason: 'Explicit candidate runner retained in tests/E2E; SQLite + controller doubles; outside phase 1.'},
        {name: 'all-project-php', required: false, status: 'Not Run', reason: 'Phase 1 selects billing MySQL suites; no SQLite execution.'});
    async function stage(name, command, args, check = () => {}) {
        const row = stages.find(row => row.name === name);
        const start = Date.now();
        try {
            const log = await invoke(command, args, {cwd: repo, env, log: path.join(output, name + '.log')});
            check(log);row.status = 'Pass';
        } catch (error) {row.status = 'Fail';row.error = error.message;throw error;}
        finally {row.seconds = (Date.now() - start) / 1000;}
        console.log(`${name}: ${row.status} (${row.seconds}s)`);
    }
    try {
        await stage('build', process.execPath, ['resources/admin/tools/build.cjs', '--output', candidate]);
        await stage('frontend', 'npm', ['--prefix', 'resources/admin', 'test'], text => {
            const counts = Object.fromEntries([...text.matchAll(/^ℹ (pass|fail|skipped|cancelled|todo) (\d+)$/gm)].map(m => [m[1], Number(m[2])]));
            assert.ok(counts.pass > 0, 'Missing Node test summary');
            assert.equal(counts.fail, 0);assert.equal(counts.skipped, 0);assert.equal(counts.cancelled, 0);assert.equal(counts.todo, 0);
            stages.find(row => row.name === 'frontend').counts = counts;
        });
        await stage('mysql-core', 'bash', ['scripts/test-mysql57.sh', '--filter',
            'AdminManualInvoiceWorkflowTest|AdminManualInvoiceMysqlConcurrencyTest|AdminClientInvoiceTypeCompatibilityTest|AdminInvoiceSummaryQueryBudgetTest',
            '--fail-on-warning', '--fail-on-deprecation', '--fail-on-phpunit-deprecation', '--fail-on-skipped', '--fail-on-risky',
            '--log-junit', path.join(output, 'mysql.xml')], () => {
            const xml = fs.readFileSync(path.join(output, 'mysql.xml'), 'utf8');
            const suite = xml.match(/<testsuite\s[^>]*tests="(\d+)"[^>]*>/)?.[0];
            assert.ok(suite && Number(suite.match(/tests="(\d+)"/)[1]) > 0, 'Missing PHPUnit test count');
            assert.doesNotMatch(xml, /<(?:failure|error|skipped)(?:\s|>)/, 'Mandatory MySQL tests must all execute and pass');
            stages.find(row => row.name === 'mysql-core').counts = Object.fromEntries(
                ['tests', 'assertions', 'errors', 'failures', 'skipped'].map(key => [key, Number(suite.match(new RegExp(key + '="(\\d+)"'))[1])]));
        });
        await stage('browser-guard', process.execPath, ['--test', 'tests/E2E/browser-guard.test.cjs']);
        await stage('billing-browser', process.execPath, ['tests/E2E/billing-browser.cjs', '--candidate', candidate, '--output', path.join(output, 'browser')]);
    } finally {
        fs.rmSync(scratch, {recursive: true, force: true});
        const counts = Object.fromEntries(['Pass', 'Fail', 'Skip', 'Not Run'].map(status => [status, stages.filter(row => row.status === status).length]));
        fs.writeFileSync(path.join(output, 'ledger.json'), JSON.stringify({scope: 'phase-1-admin-billing', counts, stages}, null, 2));
        console.table(stages.map(({name, status, required}) => ({name, status, required})));
        console.log(JSON.stringify(counts));
    }
    assert.ok(stages.filter(row => row.required).every(row => row.status === 'Pass'), 'Mandatory acceptance did not complete');
}
main().catch(error => {console.error(error);process.exitCode = 1;});
