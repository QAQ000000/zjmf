const fs = require('node:fs');
const os = require('node:os');
const path = require('node:path');
const net = require('node:net');
const {spawn} = require('node:child_process');
const {randomBytes} = require('node:crypto');
const repo = path.resolve(__dirname, '../../..');
const wait = ms => new Promise(resolve => setTimeout(resolve, ms));
function invoke(command, args, {env, cwd = repo, input, log} = {}) {
    return new Promise((resolve, reject) => {
        const child = spawn(command, args, {cwd, env, stdio: ['pipe', 'pipe', 'pipe']});
        let stdout = '', stderr = '';
        child.stdout.on('data', chunk => {stdout += chunk; if (log) fs.appendFileSync(log, chunk);});
        child.stderr.on('data', chunk => {stderr += chunk; if (log) fs.appendFileSync(log, chunk);});
        child.on('error', reject);
        child.on('exit', code => code === 0 ? resolve(stdout) : reject(new Error(`${command} exited ${code}: ${stderr || stdout}`)));
        child.stdin.end(input);
    });
}
async function freePort() {
    const socket = net.createServer();
    await new Promise(resolve => socket.listen(0, '127.0.0.1', resolve));
    const port = socket.address().port;
    await new Promise(resolve => socket.close(resolve));
    return port;
}
// Remove leftovers from runs that were killed before they could clean up. Only
// databases named by an owner marker whose pid is gone are touched, so PHPUnit's
// zjmf_test_* databases and live runs are never candidates.
async function sweepOrphans(output) {
    let root;
    try {
        root = fs.mkdtempSync(path.join(os.tmpdir(), 'zjmf-e2e-sweep-'));
        fs.chmodSync(root, 0o755);
        const env = {...process.env, ZJMF_E2E_ROOT: root,
            // A placeholder name satisfies the harness guard; the sweeper only reads markers.
            DB_DATABASE: 'zjmf_test_' + '0'.repeat(24), DB_HOST: '127.0.0.1', DB_PORT: '15357',
            DB_USERNAME: process.env.ZJMF_TEST_MYSQL_USER || 'zjmf_tests',
            DB_PASSWORD: process.env.ZJMF_TEST_MYSQL_PASSWORD || 'zjmf-isolated-tests',
            APP_PHP: process.env.APP_PHP || '/www/server/php/84/bin/php'};
        const result = JSON.parse(await invoke(env.APP_PHP, [path.join(__dirname, 'database.php')], {
            env, cwd: root, input: JSON.stringify({action: 'sweep'}),
        }));
        if (output && fs.existsSync(output)) {
            fs.writeFileSync(path.join(output, 'orphan-sweep.json'), JSON.stringify(result, null, 2));
        }
        return result;
    } catch (error) {
        // Sweeping is best effort: a failure must never block the acceptance run.
        if (output && fs.existsSync(output)) {
            fs.writeFileSync(path.join(output, 'orphan-sweep.json'), JSON.stringify({error: error.message}, null, 2));
        }
        return {error: error.message};
    } finally {
        if (root) fs.rmSync(root, {recursive: true, force: true});
    }
}

async function createApplication({candidate, output, frontend = false, emptyBusiness = false, hostname = '127.0.0.1', cacheRedisSocket}) {
    await sweepOrphans(output);
    const root = fs.mkdtempSync(path.join(os.tmpdir(), 'zjmf-e2e-'));
    fs.chmodSync(root, 0o755);
    const port = await freePort();
    const url = `http://${hostname}:${port}`;
    const database = 'zjmf_test_' + randomBytes(12).toString('hex');
    const password = randomBytes(20).toString('hex');
    const env = {...process.env};
    for (const key of Object.keys(env)) if (/^(?:APP_|DB_|SESSION_|CACHE_|QUEUE_|MAIL_|REDIS_|ZJMF_)/.test(key)) delete env[key];
    Object.assign(env, {
        ZJMF_CREDENTIAL_KEY: 'base64:' + randomBytes(32).toString('base64'),
        APP_ENV: 'e2e', APP_DEBUG: 'false', APP_KEY: 'base64:' + randomBytes(32).toString('base64'), APP_URL: url,
        APP_PHP: process.env.APP_PHP || '/www/server/php/84/bin/php',
        PHP_INI_SCAN_DIR: (process.env.PHP_INI_SCAN_DIR || '') + ':' + path.join(root, 'cli-ini'),
        DB_CONNECTION: 'mysql', DB_HOST: '127.0.0.1', DB_PORT: '15357', DB_DATABASE: database,
        DB_USERNAME: process.env.ZJMF_TEST_MYSQL_USER || 'zjmf_tests', DB_PASSWORD: process.env.ZJMF_TEST_MYSQL_PASSWORD || 'zjmf-isolated-tests', DB_PREFIX: 'shd_',
        SESSION_DRIVER: 'file', SESSION_COOKIE: 'e2e_' + randomBytes(6).toString('hex'), SESSION_SECURE_COOKIE: 'false',
        CACHE_STORE: 'file', QUEUE_CONNECTION: 'database', MAIL_MAILER: 'array', ZJMF_E2E_ROOT: root,
        LOG_CHANNEL: 'single', LOG_DEPRECATIONS_CHANNEL: 'single', LOG_LEVEL: 'debug',
    });
    if (cacheRedisSocket) {
        Object.assign(env, {CACHE_STORE: 'redis', REDIS_HOST: cacheRedisSocket, REDIS_PORT: '0',
            CACHE_PREFIX: database + ':'});
    }
    for (const dir of ['bootstrap/cache', 'storage/logs', 'storage/framework/cache/data', 'storage/framework/sessions',
        'storage/framework/views', 'data', 'public', 'public/upload/common', 'public/plugins', 'downloads', 'cli-ini']) fs.mkdirSync(path.join(root, dir), {recursive: true, mode: 0o775});
    fs.writeFileSync(path.join(root, 'cli-ini/e2e.ini'), 'opcache.enable_cli=0\nopcache.jit=0\nopcache.jit_buffer_size=0\nmemory_limit=512M\nerror_reporting=-1\ndisplay_errors=0\nlog_errors=1\n');
    for (const dir of ['app', 'config', 'database', 'resources', 'routes', 'vendor']) fs.symlinkSync(path.join(repo, dir), path.join(root, dir));
    fs.symlinkSync(path.join(repo, 'public/language'), path.join(root, 'public/language'));
    // Install shipped local captcha drivers even when challenges are disabled:
    // the real login page still requests driver metadata.
    fs.symlinkSync(path.join(repo, 'public/plugins/captcha'), path.join(root, 'public/plugins/captcha'));
    fs.cpSync(path.join(repo, 'public/upload/common/country'), path.join(root, 'public/upload/common/country'), {recursive: true});
    const assets = ['vendor', 'browser-csrf.js', 'alternative-auth.js'];
    if (frontend) assets.push('themes', 'static');
    for (const asset of assets) {
        fs.cpSync(path.join(repo, 'public', asset), path.join(root, 'public', asset), {recursive: true});
    }
    for (const file of ['bootstrap/app.php', 'bootstrap/providers.php', 'artisan', 'composer.json']) fs.copyFileSync(path.join(repo, file), path.join(root, file));
    fs.writeFileSync(path.join(root, '.env'), '');
    const php = async (action, params = {}) => invoke(env.APP_PHP, [path.join(__dirname, 'database.php')], {
        env, cwd: root, input: JSON.stringify({action, ...params}),
    }).then(text => {
        try {return JSON.parse(text);} catch {throw new Error(`E2E CLI ${action} returned invalid JSON: ${text}`);}
    });
    let server, fd, installed;
    const run = {
        root, url, env, database, password,
        async scenario(name, params = {}) {return php('scenario', {name, ...params});},
        async consume() {return invoke(env.APP_PHP, [path.join(__dirname, 'worker.php')], {env, cwd: root,
            log: path.join(output, 'worker.log')});},
        async snapshot(invoiceId) {return php('snapshot', {invoice_id: invoiceId});},
        runtimeIssues() {
            const issues = [];
            for (const file of [path.join(root, 'storage/logs/laravel.log'), path.join(output, 'server.log'), path.join(output, 'worker.log')]) {
                if (!fs.existsSync(file)) continue;
                for (const line of fs.readFileSync(file, 'utf8').split('\n')) {
                    if (/\.(?:ERROR|WARNING|CRITICAL|ALERT|EMERGENCY)\b|PHP (?:Warning|Deprecated|Fatal error|Parse error)|deprecated/i.test(line)) {
                        issues.push(line.trim());
                    }
                }
            }
            return issues;
        },
        assertRuntimeClean() {
            const issues = run.runtimeIssues();
            if (issues.length) throw new Error('PHP runtime/log failures: ' + issues.join('\n'));
        },
        async close() {
            if (typeof removeSignalCleanup === 'function') removeSignalCleanup();
            if (server && server.exitCode === null) {
                server.kill('SIGTERM');
                await new Promise(resolve => server.once('exit', resolve));
            }
            if (fd !== undefined) fs.closeSync(fd);
            for (const file of ['install.log', 'storage/logs/laravel.log', 'external-notifications.jsonl']) {
                if (fs.existsSync(path.join(root, file))) fs.copyFileSync(path.join(root, file), path.join(output, path.basename(file)));
            }
            if (fs.existsSync(path.join(root, '.e2e-owned.json'))) {
                await php('drop');
                fs.writeFileSync(path.join(output, 'database-cleanup.json'), JSON.stringify({database, dropped: true}, null, 2));
            }
            fs.rmSync(root, {recursive: true, force: true});
        },
    };

    // A killed run must still drop its database, remove its scratch tree and stop the
    // PHP server. close() is async, so the handler keeps the process alive until the
    // cleanup promise settles and only then re-raises the original signal.
    const installSignalCleanup = () => {
        const signals = ['SIGINT', 'SIGTERM', 'SIGHUP'];
        const handler = signal => {
            for (const name of signals) process.removeListener(name, handler);
            const cleanup = run.close().catch(() => {});
            // Keep the event loop alive on the cleanup promise, then exit as the signal asked.
            cleanup.then(() => process.kill(process.pid, signal));
            cleanup.catch(() => process.exit(1));
        };
        for (const name of signals) process.once(name, handler);
        return () => { for (const name of signals) process.removeListener(name, handler); };
    };
    const removeSignalCleanup = installSignalCleanup();

    try {
        if (candidate) fs.cpSync(path.resolve(candidate), path.join(root, 'public/admin'), {recursive: true});
        else await invoke(process.execPath, ['resources/admin/tools/build.cjs', '--output', path.join(root, 'public/admin')], {
            env, log: path.join(output, 'build.log'),
        });
        installed = await php('create', {password, owner_pid: process.pid, seed_business: !emptyBusiness});
        fs.writeFileSync(path.join(output, 'environment.json'), JSON.stringify({...installed, root, url, app_env: env.APP_ENV}, null, 2));
        fd = fs.openSync(path.join(output, 'server.log'), 'w');
        server = spawn(env.APP_PHP, ['-S', `127.0.0.1:${port}`, '-t', path.join(root, 'public'), path.join(__dirname, 'server.php')], {
            cwd: root, env, stdio: ['ignore', fd, fd],
        });
        for (let attempt = 0; attempt < 100; attempt++) {
            if (server.exitCode !== null) throw new Error('PHP server exited during startup');
            try {const response = await fetch(url + '/up'); if (response.ok) return run;} catch {}
            await wait(100);
        }
        throw new Error('PHP server did not become ready');
    } catch (error) {await run.close(); throw error;}
}
module.exports = {createApplication, invoke, repo};
