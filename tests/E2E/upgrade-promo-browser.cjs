/* Browser regression for fragment replacement; no application, database or network requests. */
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const {chromium} = require('../../resources/admin/node_modules/playwright');

const assets = path.resolve(__dirname, '../../public/themes/clientarea/QRuser/assets');
const readScript = name => fs.readFileSync(path.join(assets, 'js/qruser-upgrade-' + name + '.js'), 'utf8');
const shared = fs.readFileSync(process.env.UPGRADE_PROMO_TEST_SCRIPT
    || path.join(assets, 'js/qruser-upgrade-promo-shared.js'), 'utf8');
const wallet = readScript('wallet');
const variants = [
    {name: 'product', modalId: 'modalUpgradeStepTwo', panelId: 'modalUpgradeStepTwoDiv',
        containerId: 'upgradeProductDiv', action: 'upgrade_use_promo_code', removeAction: 'upgrade_remove_promo_code',
        addUrl: '/upgrade/add_promo_code_product', checkoutUrl: '/upgrade/checkout_upgrade_product'},
    {name: 'config', modalId: 'modalUpgradeConfigStepTwo', panelId: 'modalUpgradeConfigStepTwoDiv',
        containerId: 'upgradeConfigDiv', action: 'upgrade_config_use_promo_code', removeAction: 'upgrade_config_remove_promo_code',
        addUrl: '/upgrade/add_promo_code', checkoutUrl: '/upgrade/checkout_config_upgrade'},
].map(variant => ({...variant, script: readScript(variant.name + '-promo')}));

function fragment(variant, total, applied) {
    const controls = applied
        ? '<span class="applied-code">SAVE20</span><button type="button" class="remove_promo_code">Remove</button>'
        : '<input name="pormo_code" class="get-input-focus"><button type="button" class="use_promo_code">Apply</button>';
    const confirmation = variant.name === 'config' ? `<div class="modal fade" id="modalUpgradeConfigStepSure" tabindex="-1">
        <div class="modal-dialog"><div class="modal-content"><button type="button" class="submit">Confirm</button></div></div></div>` : '';
    const configName = 'qruser-upgrade-' + variant.name + '-promo';
    const config = {id: '23', productType: 'hosting', application: 'Apply', remove: 'Remove'};
    return `<div class="modal fade" id="${variant.modalId}" tabindex="-1"><div class="modal-dialog">
        <div class="modal-content"><form><input type="hidden" name="hid" value="23">
        <div class="change-height"><span class="tips-text">Code</span><span class="error-text"></span>${controls}</div>
        </form><span class="total">${total}</span><button type="button" class="submit">Next</button></div></div></div>
        ${confirmation}<script type="application/json" data-qruser-config="${configName}">${JSON.stringify(config)}</script>
        <script>${wallet}</script><script>${shared}</script><script>${variant.script}</script>`;
}

async function waitForModal(page, variant, total) {
    await page.waitForFunction(({modalId, total}) => {
        const modals = document.querySelectorAll('[id="' + modalId + '"]');
        return modals.length === 1 && modals[0].classList.contains('show')
            && getComputedStyle(modals[0]).display !== 'none'
            && modals[0].querySelector('.total').textContent === String(total);
    }, {modalId: variant.modalId, total}, {timeout: 5000});
    assert.equal(await page.locator('.modal-backdrop').count(), 1, 'one backdrop remains after replacement');
}

async function setup(browser, variant, opening = false) {
    const context = await browser.newContext();
    const page = await context.newPage();
    const errors = [];
    page.on('pageerror', error => errors.push(error.message));
    await context.route('**/*', route => { errors.push('Unexpected network request: ' + route.request().url()); return route.abort(); });
    await page.setContent('<!doctype html><html><head></head><body></body></html>');
    await page.addStyleTag({path: path.join(assets, 'css/bootstrap.min.css')});
    await page.addScriptTag({path: path.join(assets, 'libs/jquery/jquery.min.js')});
    await page.addScriptTag({path: path.join(assets, 'libs/bootstrap/js/bootstrap.bundle.min.js')});
    await page.evaluate(async ({variant, html, opening}) => {
        window.promoRequests = [];
        window.promoToasts = [];
        $.ajax = options => { window.promoRequests.push(options); };
        window.toastr = {success: message => promoToasts.push(message), error: message => promoToasts.push(message)};
        document.body.innerHTML = '<div id="' + variant.containerId + '"></div><div id="' + variant.panelId + '"></div>';
        $('#' + variant.panelId).html(html);
        if (!opening) await new Promise(resolve => $('#' + variant.modalId).one('shown.bs.modal', resolve).modal('show'));
    }, {variant, html: fragment(variant, 100, false), opening});
    if (!opening) await waitForModal(page, variant, 100);
    return {page, context, errors};
}

async function requestCount(page) {
    return page.evaluate(() => promoRequests.length);
}

async function reply(page, index, response) {
    await page.evaluate(({index, response}) => promoRequests[index].success(response), {index, response});
}

async function apply(page, variant, html, errorFirst = false) {
    const start = await requestCount(page);
    await page.locator('#' + variant.modalId + ' .get-input-focus').fill('SAVE20');
    await page.locator('#' + variant.modalId + ' .use_promo_code').click();
    assert.equal(await requestCount(page), start + 2, 'one click sends one preview and one validation request');
    const requests = await page.evaluate(start => promoRequests.slice(start).map(({url, type, data}) => ({url, type, data})), start);
    assert.match(requests[0].url, new RegExp('&action=' + variant.action + '$'));
    assert.equal(requests[0].type, 'POST');
    assert.match(requests[0].data, /pormo_code=SAVE20/);
    assert.equal(requests[1].url, variant.addUrl);
    if (errorFirst) await reply(page, start + 1, {status: 400, msg: '<b>Invalid code</b>'});
    await reply(page, start, html);
    return start;
}

async function remove(page, variant, html) {
    const start = await requestCount(page);
    await page.locator('#' + variant.modalId + ' .remove_promo_code').click();
    assert.equal(await requestCount(page), start + 1, 'replacement keeps a single remove handler');
    const url = await page.evaluate(index => promoRequests[index].url, start);
    assert.match(url, new RegExp('&action=' + variant.removeAction + '$'));
    await reply(page, start, html);
}

async function main() {
    const browser = await chromium.launch({executablePath: process.env.PLAYWRIGHT_CHROMIUM_EXECUTABLE});
    let passed = 0;
    try {
        for (const variant of variants) for (const order of ['before-preview', 'during-replacement', 'after-replacement']) {
            const {page, context, errors} = await setup(browser, variant);
            try {
                const applied = await apply(page, variant, fragment(variant, 80, true), order === 'before-preview');
                if (order === 'during-replacement') await reply(page, applied + 1, {status: 400, msg: '<b>Invalid code</b>'});
                await waitForModal(page, variant, 80);
                if (order === 'after-replacement') await reply(page, applied + 1, {status: 400, msg: '<b>Invalid code</b>'});
                const error = page.locator('#' + variant.modalId + ' .error-text');
                assert.equal(await error.textContent(), '<b>Invalid code</b>', 'late validation targets the current fragment');
                assert.equal(await error.locator('b').count(), 0, 'error text is never interpreted as HTML');
                await remove(page, variant, fragment(variant, 100, false));
                await waitForModal(page, variant, 100);
                const reapplied = await apply(page, variant, fragment(variant, 70, true));
                await reply(page, reapplied + 1, {status: 200});
                await waitForModal(page, variant, 70);
                const count = await requestCount(page);
                await page.locator('#' + variant.modalId + ' .submit').click();
                if (variant.name === 'config') await page.locator('#modalUpgradeConfigStepSure .submit').click();
                assert.equal(await requestCount(page), count + 1, 'replacement keeps checkout interactive once');
                assert.equal(await page.evaluate(() => promoRequests.at(-1).url), variant.checkoutUrl);
                assert.deepEqual(errors, []);
                console.log('PASS ' + variant.name + '/' + order + ': apply, validation, remove, repeated replacement and checkout');
                passed++;
            } finally { await context.close(); }
        }
        for (const variant of variants) {
            const {page, context, errors} = await setup(browser, variant);
            try {
                const previous = await apply(page, variant, fragment(variant, 80, true));
                await waitForModal(page, variant, 80);
                await remove(page, variant, fragment(variant, 100, false));
                await waitForModal(page, variant, 100);
                await reply(page, previous + 1, {status: 400, msg: 'Stale validation'});
                assert.equal(await page.locator('#' + variant.modalId + ' .error-text').textContent(), '',
                    'validation from a removed promo cannot overwrite a newer operation');
                assert.equal(await page.locator('#' + variant.modalId + ' .use_promo_code').isDisabled(), false);
                assert.deepEqual(errors, []);
                console.log('PASS ' + variant.name + '/stale-validation: an older operation cannot change the current fragment');
                passed++;
            } finally { await context.close(); }
        }
        for (const variant of variants) {
            const {page, context, errors} = await setup(browser, variant);
            try {
                const start = await requestCount(page);
                await page.locator('#' + variant.modalId + ' .get-input-focus').fill('SAVE20');
                await page.locator('#' + variant.modalId + ' .use_promo_code').click();
                await page.evaluate(modalId => $('#' + modalId).modal('hide'), variant.modalId);
                await page.waitForFunction(modalId => getComputedStyle(document.getElementById(modalId)).display === 'none'
                    && document.querySelectorAll('.modal-backdrop.fade:not(.show)').length === 1,
                variant.modalId, {polling: 1, timeout: 5000});
                await reply(page, start, fragment(variant, 80, true));
                await reply(page, start + 1, {status: 200});
                await waitForModal(page, variant, 80);
                assert.deepEqual(errors, [], 'replacement waits until Bootstrap finishes closing its backdrop');
                console.log('PASS ' + variant.name + '/closing-backdrop: response during close completes cleanly');
                passed++;
            } finally { await context.close(); }
        }
        for (const variant of variants) {
            const {page, context, errors} = await setup(browser, variant, true);
            try {
                await page.evaluate(({variant, html}) => {
                    $('#' + variant.modalId).one('show.bs.modal.fastResponse', function () {
                        $(this).find('.get-input-focus').val('SAVE20');
                        $(this).find('.use_promo_code').trigger('click');
                        queueMicrotask(() => {
                            promoRequests[0].success(html);
                            promoRequests[1].success({status: 200});
                        });
                    }).modal('show');
                }, {variant, html: fragment(variant, 80, true)});
                await waitForModal(page, variant, 80);
                assert.deepEqual(errors, [], 'a response during opening waits for the modal lifecycle');
                console.log('PASS ' + variant.name + '/opening: an immediate response replaces the opening modal');
                passed++;
            } finally { await context.close(); }
        }
        console.log(passed + '/' + (variants.length * 6) + ' offline upgrade promo browser checks passed');
    } finally { await browser.close(); }
}

if (require.main === module) main().catch(error => { console.error(error); process.exitCode = 1; });
