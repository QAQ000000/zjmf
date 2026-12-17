// Real admin acceptance: billing, plus optional phase 2 orders and host selection.
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const os = require('node:os');
const {parseArgs} = require('node:util');
const {invoke, repo} = require('../tests/E2E/support/application.cjs');
async function main() {
    const {values} = parseArgs({options: {output: {type: 'string'}, phase: {type: 'string', default: '1'}}});
    assert.ok(['1', '2', '3'].includes(values.phase), 'Phase must be 1, 2 or 3');
    const phase2 = Number(values.phase) >= 2;
    const phase3 = values.phase === '3';
    const mysqlSuites = ['AdminManualInvoiceWorkflowTest', 'AdminManualInvoiceMysqlConcurrencyTest',
        'AdminClientInvoiceTypeCompatibilityTest', 'AdminInvoiceSummaryQueryBudgetTest'];
    if (phase2) mysqlSuites.push('AdminHostSelectorTest', 'AdminInvoiceSearchAggregateTest');
    if (phase3) mysqlSuites.push('CheckoutRetryRedirectTest', 'GatewayReceiptAndProductRefundTest',
        'PaidInvoiceFulfillmentTest', 'RenewalAndCreditRepaymentAccountingTest', 'UpgradeOrderWriterTransactionTest',
        'HomeWriteValidationRegressionTest', 'OpenApiInvoiceItemTypeFallbackTest', 'AdminCertificationInfoDefaultsTest',
        'AdminManualUpstreamCreditTest', 'AdminUpstreamProductBoundaryTest');
    const output = path.resolve(values.output || 'output/playwright/billing-acceptance-' + Date.now());
    fs.mkdirSync(output, {recursive: true});
    assert.equal(fs.readdirSync(output).length, 0, 'Use an empty acceptance output directory');
    const scratch = fs.mkdtempSync(path.join(os.tmpdir(), 'zjmf-billing-acceptance-'));
    const candidate = path.join(scratch, 'admin');
    const env = {...process.env, APP_PHP: process.env.APP_PHP || '/www/server/php/84/bin/php'};
    fs.mkdirSync(path.join(scratch, 'cli-ini'));
    fs.writeFileSync(path.join(scratch, 'cli-ini/e2e.ini'), 'opcache.enable_cli=0\nopcache.jit=0\nopcache.jit_buffer_size=0\nmemory_limit=512M\n');
    env.PHP_INI_SCAN_DIR = (process.env.PHP_INI_SCAN_DIR || '') + ':' + path.join(scratch, 'cli-ini');
    const stages = ['source-regressions', 'app-size', 'build', 'frontend', 'mysql-core', 'browser-guard', 'billing-browser'].map(name => ({name, required: true, status: 'Not Run'}));
    if (phase2) stages.push(...['order-payment-browser', 'host-selector-browser'].map(name => ({name, required: true, status: 'Not Run'})));
    // The sweep walks the compiled admin router, including extensions; required from phase 2 because that
    // is the first phase whose fixture base seeds a realistic customer/product/order set.
    if (phase2) stages.push({name: 'admin-sweep', required: true, status: 'Not Run'});
    if (phase3) stages.push(...['checkout-browser', 'lifecycle-browser'].map(name => ({name, required: true, status: 'Not Run'})));
    // The front-end sweep walks every public and client-area page in both session states.
    if (phase3) stages.push({name: 'home-sweep', required: true, status: 'Not Run'});
    // Four front-end interaction loops (cart, host lifecycle, billing, ticket/auth).
    if (phase3) stages.push(...['cart-loop', 'host-lifecycle', 'billing-loop', 'ticket-loop', 'client-write', 'admin-write', 'openapi-sweep',
        'admin-write-probe', 'client-write-probe', 'openapi-write-probe'].map(name => ({name, required: true, status: 'Not Run'})));
    if (!phase3) stages.push({name: 'legacy-checkout-browser', required: false, status: 'Not Run', reason: 'Retired SQLite runner; use --phase 3 for the real MySQL replacement.'});
    stages.push({name: 'all-project-php', required: false, status: 'Not Run', reason: 'Selected MySQL suites only; no SQLite execution.'});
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
        await stage('source-regressions', process.execPath, ['scripts/check-source-regressions.cjs']);
        await stage('app-size', env.APP_PHP, ['-d', 'opcache.enable_cli=0', '-d', 'opcache.jit=0', 'scripts/check-app-file-size.php']);
        await stage('build', process.execPath, ['resources/admin/tools/build.cjs', '--output', candidate]);
        await stage('frontend', 'npm', ['--prefix', 'resources/admin', 'test'], text => {
            const counts = Object.fromEntries([...text.matchAll(/^ℹ (pass|fail|skipped|cancelled|todo) (\d+)$/gm)].map(m => [m[1], Number(m[2])]));
            assert.ok(counts.pass > 0, 'Missing Node test summary');
            assert.equal(counts.fail, 0);assert.equal(counts.skipped, 0);assert.equal(counts.cancelled, 0);assert.equal(counts.todo, 0);
            stages.find(row => row.name === 'frontend').counts = counts;
        });
        await stage('mysql-core', 'bash', ['scripts/test-mysql57.sh', '--filter', mysqlSuites.join('|'),
            '--fail-on-warning', '--fail-on-deprecation', '--fail-on-phpunit-deprecation', '--fail-on-skipped', '--fail-on-risky',
            '--log-junit', path.join(output, 'mysql.xml')], () => {
            const xml = fs.readFileSync(path.join(output, 'mysql.xml'), 'utf8');
            const suite = xml.match(/<testsuite\s[^>]*tests="(\d+)"[^>]*>/)?.[0];
            assert.ok(suite && Number(suite.match(/tests="(\d+)"/)[1]) > 0, 'Missing PHPUnit test count');
            assert.doesNotMatch(xml, /<(?:failure|error|skipped)(?:\s|>)/, 'Mandatory MySQL tests must all execute and pass');
            const executed = new Map([...xml.matchAll(/<testsuite\s([^>]*)>/g)].map(match => [
                match[1].match(/\bname="([^"]+)"/)?.[1], Number(match[1].match(/\btests="(\d+)"/)?.[1] || 0),
            ]));
            for (const name of mysqlSuites) assert.ok(executed.get('Tests\\Feature\\' + name) > 0, 'Required MySQL suite did not execute: ' + name);
            stages.find(row => row.name === 'mysql-core').counts = Object.fromEntries(
                ['tests', 'assertions', 'errors', 'failures', 'skipped'].map(key => [key, Number(suite.match(new RegExp(key + '="(\\d+)"'))[1])]));
            stages.find(row => row.name === 'mysql-core').suites = mysqlSuites;
        });
        await stage('browser-guard', process.execPath, ['--test', 'tests/E2E/browser-guard.test.cjs',
            'tests/E2E/admin-sweep-classifier.test.cjs', 'tests/E2E/admin-sweep-contract.test.cjs',
            'tests/E2E/admin-write-contract.test.cjs', 'tests/E2E/openapi-contract.test.cjs']);
        await stage('billing-browser', process.execPath, ['tests/E2E/billing-browser.cjs', '--candidate', candidate, '--output', path.join(output, 'browser')]);
        if (phase2) {
            await stage('order-payment-browser', process.execPath, ['tests/E2E/order-payment-browser.cjs', '--candidate', candidate, '--output', path.join(output, 'orders')]);
            await stage('host-selector-browser', process.execPath, ['tests/E2E/host-selector-browser.cjs', '--candidate', candidate, '--output', path.join(output, 'hosts')]);
            await stage('admin-sweep', process.execPath, ['tests/E2E/admin-sweep.cjs', '--candidate', candidate, '--output', path.join(output, 'sweep')]);
        }
        if (phase3) {
            await stage('checkout-browser', process.execPath, ['tests/E2E/checkout-browser.cjs', '--candidate', candidate, '--output', path.join(output, 'checkout')]);
            await stage('lifecycle-browser', process.execPath, ['tests/E2E/lifecycle-browser.cjs', '--candidate', candidate, '--output', path.join(output, 'lifecycle')]);
            await stage('home-sweep', process.execPath, ['tests/E2E/home-sweep.cjs', '--candidate', candidate, '--output', path.join(output, 'home')]);
            await stage('cart-loop', process.execPath, ['tests/E2E/cart-loop.cjs', '--candidate', candidate, '--output', path.join(output, 'cart')]);
            await stage('host-lifecycle', process.execPath, ['tests/E2E/host-lifecycle.cjs', '--candidate', candidate, '--output', path.join(output, 'host')]);
            await stage('billing-loop', process.execPath, ['tests/E2E/billing-loop.cjs', '--candidate', candidate, '--output', path.join(output, 'billing')]);
            await stage('ticket-loop', process.execPath, ['tests/E2E/ticket-loop.cjs', '--candidate', candidate, '--output', path.join(output, 'ticket')]);
            await stage('client-write', process.execPath, ['tests/E2E/client-write.cjs', '--candidate', candidate, '--output', path.join(output, 'client-write')]);
            await stage('admin-write', process.execPath, ['tests/E2E/admin-write.cjs', '--candidate', candidate, '--output', path.join(output, 'admin-write')]);
            await stage('openapi-sweep', process.execPath, ['tests/E2E/openapi-sweep.cjs', '--candidate', candidate, '--output', path.join(output, 'openapi')]);
            // Minimal-payload probes: an omitted required field must be a business
            // refusal, never an unhandled PHP error surfaced as a 500.
            await stage('admin-write-probe', process.execPath, ['tests/E2E/admin-write-probe.cjs', '--candidate', candidate, '--output', path.join(output, 'admin-write-probe')]);
            await stage('client-write-probe', process.execPath, ['tests/E2E/client-write-probe.cjs', '--candidate', candidate, '--output', path.join(output, 'client-write-probe')]);
            await stage('openapi-write-probe', process.execPath, ['tests/E2E/openapi-write-probe.cjs', '--candidate', candidate, '--output', path.join(output, 'openapi-write-probe')]);
        }
    } finally {
        fs.rmSync(scratch, {recursive: true, force: true});
        const counts = Object.fromEntries(['Pass', 'Fail', 'Skip', 'Not Run'].map(status => [status, stages.filter(row => row.status === status).length]));
        fs.writeFileSync(path.join(output, 'ledger.json'), JSON.stringify({scope: phase3 ? 'phase-3-checkout-lifecycle' : phase2 ? 'phase-2-orders-hosts' : 'phase-1-admin-billing', counts, stages}, null, 2));
        console.table(stages.map(({name, status, required}) => ({name, status, required})));
        console.log(JSON.stringify(counts));
    }
    assert.ok(stages.filter(row => row.required).every(row => row.status === 'Pass'), 'Mandatory acceptance did not complete');
}
main().catch(error => {console.error(error);process.exitCode = 1;});
