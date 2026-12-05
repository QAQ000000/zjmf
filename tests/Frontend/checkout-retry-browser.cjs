const assert = require('node:assert/strict');
const fs = require('node:fs');
const os = require('node:os');
const path = require('node:path');
const {spawn, spawnSync} = require('node:child_process');
const {chromium} = require('../../resources/admin/node_modules/playwright');

// Uses an isolated PHP application, real sessions and native form navigation.
async function main() {
    const root = fs.realpathSync(process.argv[2]);
    assert.ok(root.startsWith('/tmp/zjmf-checkout-'), 'An isolated checkout candidate is required');
    const state = fs.mkdtempSync(path.join(os.tmpdir(), 'zjmf-checkout-browser-'));
    for (const directory of ['sessions', 'cache']) fs.mkdirSync(path.join(state, directory));
    fs.writeFileSync(path.join(state, 'fixture.sqlite'), '');
    assert.equal(spawnSync('chown', ['-R', 'www:www', state]).status, 0);
    fs.chmodSync(state, 0o775);
    const output = path.resolve(__dirname, '../../output/playwright/checkout-retry-20261205');
    fs.mkdirSync(output, {recursive: true});
    const port = Number(process.env.ZJMF_CHECKOUT_BROWSER_PORT || 18765);
    const base = `http://127.0.0.1:${port}`;
    const php = process.env.APP_PHP || '/www/server/php/84/bin/php';
    const log = fs.openSync(path.join(output, 'fixture-server.log'), 'w');
    const server = spawn('runuser', ['-u', 'www', '--', 'env',
        `ZJMF_CHECKOUT_BROWSER_ROOT=${root}`, `ZJMF_CHECKOUT_BROWSER_STATE=${state}`,
        'PHP_INI_SCAN_DIR=:/tmp/zjmf-prelaunch-20261204/cli-ini',
        php, '-S', `127.0.0.1:${port}`, path.resolve(__dirname, '../Fixtures/checkout_retry_browser.php')],
    {cwd: root, stdio: ['ignore', log, log]});
    let browser;
    try {
        for (let attempt = 0; attempt < 50; attempt++) {
            try { await fetch(`${base}/up`); break; }
            catch { await new Promise(resolve => setTimeout(resolve, 100)); }
        }
        browser = await chromium.launch({executablePath: process.env.PLAYWRIGHT_CHROMIUM_EXECUTABLE});
        const context = await browser.newContext({viewport: {width: 1100, height: 760}});
        const page = await context.newPage();
        const errors = [];
        page.on('pageerror', error => errors.push(error.message));
        const results = [];
        const stateNow = async () => (await context.request.get(`${base}/__test__/browser/checkout/state`)).json();
        const submit = async () => {
            await Promise.all([page.waitForNavigation(), page.getByRole('button', {name: '立即支付'}).click()]);
        };

        for (const wallet of [3.25, 30]) {
            const seed = await context.request.get(`${base}/__test__/browser/checkout/setup?wallet=${wallet}&legacy=1`);
            assert.equal(seed.status(), 200, await seed.text());
            await page.goto(`${base}/cart?action=viewcart`);
            await page.locator('input[name="paymt"]').check();
            await page.locator('input[name="terms"]').check();
            await submit();
            assert.match(page.url(), /\/viewbilling\?id=\d+&wakeup=1$/, 'old post fingerprint must not bounce to cart: '+await page.locator('body').innerText());
            const invoiceUrl = page.url();
            let state = await stateNow();
            assert.equal(state.orders, 1);
            assert.equal(state.attempts, 1);
            assert.equal(state.wallet, wallet >= 10 ? wallet - 10 : wallet);
            assert.equal(state.ledger, wallet >= 10 ? 1 : 0);
            assert.equal(state.dispatches, wallet >= 10 ? 1 : 0);
            assert.equal(Number(state.invoices[0].total), wallet >= 10 ? 0 : 6.75);
            await submit();
            assert.equal(page.url(), invoiceUrl);
            assert.deepEqual(await stateNow(), state, 'repeated form must reuse the first invoice without payment side effects');
            await page.goto(`${base}/__test__/browser/checkout/add`);
            await submit();
            assert.match(page.url(), /\/viewbilling\?id=\d+&wakeup=1$/);
            assert.notEqual(page.url(), invoiceUrl, 'new cart with identical form needs its own invoice');
            state = await stateNow();
            assert.equal(state.orders, 2);
            assert.equal(state.attempts, 2);
            assert.equal(state.wallet, wallet >= 10 ? wallet - 20 : wallet);
            await page.screenshot({path: path.join(output, `checkout-wallet-${wallet}.png`), fullPage: true});
            results.push({wallet, state, finalUrl: page.url()});
        }

        const seed = await context.request.get(`${base}/__test__/browser/checkout/setup?wallet=3.25&failures=1`);
        assert.equal(seed.status(), 200);
        await page.goto(`${base}/cart?action=viewcart`);
        await submit();
        assert.match(page.url(), /\/cart\?action=viewcart&statuscart=checkout$/);
        assert.match(await page.locator('[data-error]').innerText(), /Synthetic checkout rejection/);
        await submit();
        assert.match(page.url(), /\/viewbilling\?id=\d+&wakeup=1$/, 'failed checkout permits unchanged retry');
        const afterRetry = await stateNow();
        assert.equal(afterRetry.attempts, 2);
        assert.equal(afterRetry.orders, 1);
        assert.equal(afterRetry.ledger, 0);
        assert.deepEqual(errors, []);
        results.push({retryAfterFailure: afterRetry, finalUrl: page.url()});
        fs.writeFileSync(path.join(output, 'results.json'), JSON.stringify({root, results, errors}, null, 2));
        console.log('Native checkout browser verification passed: legacy fingerprint, partial/full balance, repeat, new cart and failed retry.');
        await context.close();
    } finally {
        await browser?.close();
        server.kill('SIGTERM');
        await new Promise(resolve => server.once('exit', resolve));
        fs.closeSync(log);
    }
}
main().catch(error => { console.error(error); process.exitCode = 1; });
