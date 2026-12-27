const { execFileSync } = require('node:child_process');
const assert = require('node:assert/strict');
const path = require('node:path');
const { chromium } = require('../../resources/admin/node_modules/playwright');
const assets = path.resolve(__dirname, '../../public/themes/clientarea/QRuser/assets');
const views = JSON.parse(execFileSync(process.env.APP_PHP, ['-d', 'disable_functions=',
    path.resolve(__dirname, '../Fixtures/renewal_promotion_views.php')], { encoding: 'utf8' }));

(async () => {
    const browser = await chromium.launch();
    try {
        for (const [view, html] of Object.entries(views)) {
            const single = view === 'includes.renew';
            const fromInvoice = view === 'renew_invoice';
            const page = await browser.newPage({ viewport: { width: 360, height: 780 } });
            page.setDefaultTimeout(4000);
            const errors = [];
            const renewUrl = 'https://renew.invalid/servicedetail?id=51&action=renew';
            page.on('pageerror', error => errors.push(error.message));
            const wait = Promise.withResolvers();
            await page.route('**/*', async route => {
                const request = route.request();
                if (request.url() === 'https://renew.invalid/') return route.fulfill({ contentType: 'text/html',
                    body: '<meta charset="utf-8"><meta name="csrf-token" content="test"><body class="qr-theme"><div id="renewDiv"></div>' });
                if (single && request.url() === renewUrl && request.method() === 'GET') {
                    return route.fulfill({ contentType: 'text/html', body: html });
                }
                if (request.url() !== 'https://renew.invalid/host/batchrenewpage' || request.method() !== 'POST') return route.abort();
                assert.equal(request.headers()['x-csrf-token'], 'test');
                const params = new URLSearchParams(request.postData());
                assert.equal(params.get('host_ids[]'), '51');
                const code = params.get('renew_promo');
                assert.equal(params.get('renew_invoice'), fromInvoice && code ? '71' : null);
                if (code === 'INVALID') return route.fulfill({ json: { status: 400, msg: '<b>已过期</b>' } });
                if (code) await wait.promise;
                const monthly = params.get('cycles[51]') === 'monthly';
                const price = monthly ? '10.00' : '28.00';
                const total = code ? (monthly ? '9.00' : '25.20') : price;
                const discount = code ? (monthly ? '1.00' : '2.80') : '0.00';
                return route.fulfill({ json: { status: 200, data: { total, original_total: price, promo_discount: discount,
                    renew_quote: 'quote-' + total, hosts: [{ id: 51, nextduedate_renew: 1800000000, payable: total, promo_discount: discount }] } } });
            });
            await page.goto('https://renew.invalid/');
            await page.addStyleTag({ path: path.join(assets, 'css/bootstrap.min.css') });
            for (const file of ['libs/jquery/jquery.min.js', 'libs/bootstrap/js/bootstrap.bundle.min.js', 'legacy-default/libs/moment/moment.js', '../../../../browser-csrf.js']) {
                await page.addScriptTag({ path: path.join(assets, file) });
            }
            const script = path.join(assets, 'js/qruser-renew-promo.js');
            if (single) {
                await page.addScriptTag({ path: script });
                await page.addScriptTag({ path: path.join(assets, 'legacy-default/js/servicedetail.js') });
                await page.evaluate(() => {
                    window.setting_web_url = location.origin;
                    $('<button type="button">续费</button>').on('click', function () { renew($(this), '51'); }).appendTo('body');
                });
                await page.getByRole('button', { name: '续费', exact: true }).click();
                const form = page.locator('#modalRenew.show form[data-renew-form]');
                await form.waitFor();
                assert.equal(await form.evaluate(node => node.action), renewUrl);
                assert.equal(await form.getAttribute('method'), 'post');
                assert.equal(await form.getAttribute('data-host'), '51');
                assert.equal(await form.locator('[name=billingcycles]:checked').inputValue(), 'monthly');
                await form.locator('.btn-radio-bill').nth(1).click();
                assert.equal(await form.locator('#cycle-amount').textContent(), '28.00');
                assert.equal(await form.locator('[data-renew-end-display]').textContent(), '2027-03-10 15:00');
                await form.locator('.btn-radio-bill').first().click();
                assert.equal(await form.locator('#cycle-amount').textContent(), '10.00');
                assert.equal(await form.locator('[data-renew-end-display]').textContent(), '2027-01-10 15:00');
            } else {
                await page.evaluate(html => $('#renewDiv').html(html.replace(/<script src=[^>]+><\/script>/g, '')), html);
                await page.addScriptTag({ path: script });
            }
            const submit = page.locator('[type=submit]');
            const amount = page.locator(single ? '#cycle-amount' : '.renewAmount');
            const input = page.locator('[data-promo-input]');
            if (!fromInvoice) await page.locator('[data-open-promo]').click();
            else assert(await submit.isDisabled());
            await input.fill('INVALID');
            await page.locator('[data-apply-promo]').click();
            await page.locator('[data-promo-error]').waitFor();
            assert.equal(await page.locator('[data-promo-error]').textContent(), '<b>已过期</b>');
            assert(await submit.isDisabled());
            await input.fill('');
            await amount.filter({ hasText: '10.00' }).waitFor();
            assert.equal(await submit.isEnabled(), !fromInvoice);
            await input.fill('AGAIN');
            await input.press('Enter');
            await page.getByText('正在计算续费金额…').waitFor();
            assert(await submit.isDisabled());
            wait.resolve();
            await amount.getByText('9.00', { exact: true }).or(amount.filter({ hasText: '9.00' })).first().waitFor();
            if (single) await page.locator('.btn-radio-bill').nth(1).click();
            else await page.selectOption('.cycles', 'quarterly');
            await amount.filter({ hasText: '25.20' }).waitFor();
            assert.equal(await page.locator('[name=renew_quote]').inputValue(), 'quote-25.20');
            if (single) assert.equal(await page.locator('[data-renew-end-display]').textContent(), '2027-03-10 15:00');
            const payload = await page.locator('[data-renew-form]').evaluate(form => Object.fromEntries(new FormData(form)));
            assert.equal(payload.renew_promo, 'AGAIN');
            assert.equal(payload.renew_invoice, fromInvoice ? '71' : undefined);
            assert.equal(payload[single ? 'billingcycles' : 'cycles[51]'], 'quarterly');
            assert(await submit.isEnabled());
            await page.locator('[data-remove-promo]').click();
            await amount.filter({ hasText: '28.00' }).waitFor();
            assert.equal(await page.locator('[name=renew_promo]').inputValue(), '');
            assert.equal(await page.locator('[name=renew_quote]').inputValue(), '');
            assert.equal(await submit.isEnabled(), !fromInvoice);
            assert.deepEqual(errors, []);
            await page.close();
            console.log(view + ' passed');
        }
    } finally { await browser.close(); }
})().catch(error => { console.error(error); process.exitCode = 1; });
