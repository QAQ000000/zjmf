const fs = require('node:fs');
const path = require('node:path');
const {parseArgs} = require('node:util');
const {invoke, repo} = require('../tests/E2E/support/application.cjs');

const classes = ['BotBindingWorkflowTest', 'BotChannelHttpTest', 'BotPollingTransportTest',
    'BotTemplateAndDeliveryTest', 'BotTemplateHttpTest', 'BotBusinessNotificationsTest',
    'BotAudienceTest', 'BotRemindersTest', 'BotAccountNotificationsTest', 'BotCommerceParityTest',
    'BotNotificationPreferencesTest', 'BotTicketNotificationParityTest', 'BusinessDatabaseUpgradeTest', 'CatalogPublicationUpgradeTest',
    'EmailLegacyTemplateRenderingTest', 'EmailOptionalContextRenderingTest', 'LegacyNotificationQueueContractTest'];

async function main() {
    const {values} = parseArgs({options: {output: {type: 'string'}}});
    const output = path.resolve(values.output || 'output/playwright/bots-acceptance-' + Date.now());
    fs.mkdirSync(output, {recursive: true});
    if (fs.readdirSync(output).length) throw new Error('Use a new empty acceptance directory');
    const candidate = path.join(output, 'admin-candidate');
    const ledger = {status: 'Running', database: 'isolated MySQL 5.7', phases: [],
        not_run: ['all-project PHP suite', 'live Telegram delivery', 'production upgrade or deployment']};
    const save = () => fs.writeFileSync(path.join(output, 'ledger.json'), JSON.stringify(ledger, null, 2));
    const stage = async (name, command, args, cwd = repo, verify = () => {}) => {
        const record = {name, status: 'Running', started_at: new Date().toISOString()};
        ledger.phases.push(record);save();
        try {
            await invoke(command, args, {cwd, env: {...process.env, APP_PHP: process.env.APP_PHP || '/www/server/php/84/bin/php'},
                log: path.join(output, name + '.log')});
            verify();
            record.status = 'Pass';
        } catch (error) {
            record.status = 'Fail';record.error = error.message;throw error;
        } finally {
            record.finished_at = new Date().toISOString();save();
        }
    };
    try {
        await stage('source-regressions', process.execPath, ['scripts/check-source-regressions.cjs']);
        await stage('frontend', 'npm', ['test'], path.join(repo, 'resources/admin'), () => {
            const log = fs.readFileSync(path.join(output, 'frontend.log'), 'utf8');
            const count = field => Number(log.match(new RegExp('(?:ℹ|#)\\s+' + field + '\\s+(\\d+)'))?.[1] ?? -1);
            if (count('tests') <= 0 || count('pass') !== count('tests') || count('fail') !== 0
                || count('skipped') !== 0 || count('cancelled') !== 0) throw new Error('Incomplete frontend test results');
        });
        await stage('build', process.execPath, ['resources/admin/tools/build.cjs', '--output', candidate]);
        const xml = path.join(output, 'mysql.xml');
        // Explicit paths prevent unrelated legacy fixture declarations at discovery time.
        const verifyClasses = (file, names) => {
            const junit = fs.readFileSync(file, 'utf8');
            for (const name of names) {
                const suite = [...junit.matchAll(/<testsuite\b[^>]*>/g)].map(match => match[0])
                    .find(tag => tag.includes('name="Tests\\Feature\\' + name + '"'));
                if (!suite || Number(suite.match(/tests="(\d+)"/)?.[1] || 0) === 0) {
                    throw new Error('Expected MySQL test class did not run: ' + name);
                }
            }
        };
        await stage('mysql', 'bash', ['scripts/test-mysql57.sh', ...classes.map(name => 'tests/Feature/' + name + '.php'),
            '--fail-on-warning', '--fail-on-deprecation', '--fail-on-phpunit-deprecation', '--fail-on-skipped', '--fail-on-risky',
            '--log-junit', xml], repo, () => verifyClasses(xml, classes));
        const business = ['PaidInvoiceFulfillmentTest', 'RenewalUseCaseCompatibilityTest', 'AdminTicketUseCasesCompatibilityTest',
            'HostUpstreamDispatchTest', 'ZjmfHostCreateWorkflowTest', 'CartCheckoutOsCompatibilityTest', 'SupplierTicketBindingWorkflowTest'];
        const businessXml = path.join(output, 'business-regression.xml');
        await stage('business-regression', 'bash', ['scripts/test-mysql57.sh',
            ...business.map(name => 'tests/Feature/' + name + '.php'),
            '--fail-on-warning', '--fail-on-deprecation', '--fail-on-phpunit-deprecation', '--fail-on-skipped', '--fail-on-risky',
            '--log-junit', businessXml], repo, () => verifyClasses(businessXml, business));
        await stage('app-size', process.env.APP_PHP || '/www/server/php/84/bin/php',
            ['-d', 'opcache.enable_cli=0', '-d', 'opcache.jit=0', 'scripts/check-app-file-size.php']);
        await stage('browser', process.execPath, ['tests/E2E/bots-browser.cjs', '--candidate', candidate,
            '--output', path.join(output, 'browser')]);
        await stage('login-browser', process.execPath, ['tests/E2E/bot-login-browser.cjs', '--candidate', candidate,
            '--output', path.join(output, 'login-browser')]);
        ledger.status = 'Pass';
    } catch (error) {
        ledger.status = 'Fail';ledger.error = error.message;throw error;
    } finally {save();}
    console.log('PASS robot notification acceptance: ' + output);
}
main().catch(error => {console.error(error.message);process.exitCode = 1;});
