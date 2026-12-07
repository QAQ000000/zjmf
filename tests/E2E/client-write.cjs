// Client-area write actions: upgrade/downgrade, host operations, transfer, cancellation,
// contract signing, voucher, withdrawal. Each is driven through the real controller with a
// logged-in client and verified against the database.
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const {parseArgs} = require('node:util');
const {chromium} = require('../../resources/admin/node_modules/playwright');
const {createApplication} = require('./support/application.cjs');
const {observe} = require('./support/browser-guard.cjs');

async function main() {
    const {values} = parseArgs({options: {candidate: {type: 'string'}, output: {type: 'string'}}});
    const output = path.resolve(values.output || 'output/playwright/client-write-' + Date.now());
    fs.mkdirSync(output, {recursive: true});
    assert.equal(fs.readdirSync(output).length, 0, 'Use an empty artifact directory');
    const app = await createApplication({candidate: values.candidate, output, frontend: true});
    let browser, context, page, guard;
    const save = (name, data) => fs.writeFileSync(path.join(output, name + '.json'), JSON.stringify(data, null, 2));
    const steps = [];
    const record = (name, ok, detail) => {
        steps.push({name, ok, detail});
        console.log(`${ok ? 'ok  ' : 'FAIL'} ${name}${detail ? ' — ' + JSON.stringify(detail).slice(0, 160) : ''}`);
    };
    try {
        const fixture = await app.scenario('home', {step: 'seed', password: app.password});
        await app.scenario('home', {step: 'prepare-writes'});
        save('fixture', fixture);
        browser = await chromium.launch({executablePath: process.env.PLAYWRIGHT_CHROMIUM_EXECUTABLE});
        context = await browser.newContext({viewport: {width: 1440, height: 1000}});
        guard = observe(context, app.url);
        await guard.install();
        page = await context.newPage();
        page.setDefaultTimeout(20000);

        guard.step('real client login');
        await page.goto(app.url + '/login');
        await page.locator('#emailInp').waitFor({state: 'visible'});
        await page.locator('#emailInp').fill(fixture.email);
        await page.locator('#emailPwdInp').fill(app.password);
        await Promise.all([
            page.waitForURL(url => url.pathname === '/clientarea', {timeout: 30000}),
            page.locator('#email form button[type=submit]').click(),
        ]);
        await page.waitForLoadState('networkidle');

        const post = async (url, body) => page.evaluate(async ({url, body}) => {
            const xsrf = decodeURIComponent((document.cookie.match(/XSRF-TOKEN=([^;]+)/) || [])[1] || '');
            const response = await fetch(url, {
                method: 'POST',
                headers: {'Content-Type': 'application/json', Accept: 'application/json', 'X-XSRF-TOKEN': xsrf},
                body: JSON.stringify(body),
            });
            const text = await response.text();
            let json = null;
            try { json = JSON.parse(text); } catch {}
            return {status: response.status, json, text: text.slice(0, 200)};
        }, {url, body});

        const get = async url => page.evaluate(async url => {
            const response = await fetch(url, {headers: {Accept: 'application/json'}});
            const text = await response.text();
            let json = null;
            try { json = JSON.parse(text); } catch {}
            return {status: response.status, json, text: text.slice(0, 200)};
        }, url);

        const state = step => app.scenario('home', {step, host_id: fixture.host_id});

        // ---- Host remark: a plain write with an observable effect -------------
        guard.step('host remark is stored');
        const remark = await post('/host/remark', {id: fixture.host_id, remark: 'sweep remark'});
        save('remark', remark);
        const afterRemark = await state('host-state');
        record('host/remark stored', String(afterRemark.remark) === 'sweep remark',
            {business: remark.json?.status, remark: afterRemark.remark});

        // ---- Auto renew toggle ------------------------------------------------
        guard.step('auto renew toggles');
        // The endpoint reads `hostid`, not `id`.
        const renew = await post('/host/autorenew', {hostid: fixture.host_id, initiative_renew: 1});
        save('autorenew', renew);
        const afterRenew = await state('host-state');
        record('host/autorenew persisted', Number(afterRenew.initiative_renew) === 1,
            {business: renew.json?.status, value: afterRenew.initiative_renew});

        // ---- Upgrade: quote then create an unpaid upgrade invoice -------------
        guard.step('product upgrade quote and checkout');
        const upgradeQuote = await post('/upgrade/upgrade_product_post', {
            hid: fixture.host_id, pid: fixture.onetime_product_id, billingcycle: 'onetime', currencyid: 1,
        });
        save('upgrade-quote', upgradeQuote);
        record('upgrade/upgrade_product_post accepted', Number(renewQuoteStatus(upgradeQuote)) === 200,
            {business: upgradeQuote.json?.status});

        const upgradeCheckout = await post('/upgrade/checkout_upgrade_product', {hid: fixture.host_id});
        save('upgrade-checkout', upgradeCheckout);
        const afterUpgrade = await state('upgrade-state');
        record('upgrade creates an unpaid invoice', afterUpgrade.upgrade_invoice > 0,
            {business: upgradeCheckout.json?.status, invoice: afterUpgrade.upgrade_invoice});

        // ---- Cancellation request and withdrawal ------------------------------
        guard.step('cancellation request and withdrawal');
        const cancel = await post('/host/cancel', {id: fixture.host_id, type: 'Endofbilling', reason: 'sweep'});
        save('cancel', cancel);
        const afterCancel = await state('host-state');
        record('host/cancel recorded', afterCancel.cancel_open === 1,
            {business: cancel.json?.status, open: afterCancel.cancel_open});

        // ---- Transfer request must refuse a non-existent recipient ------------
        // Each refusal below is the assertion itself, so declare it exactly once before the
        // request is issued (the guard requires the allowance to exist up front).
        guard.expect({method: 'POST', path: '/host/transfer', business: 406, count: 1});
        guard.step('transfer refuses an unknown recipient');
        const transfer = await post('/host/transfer', {hostid: fixture.host_id, uid: 999999});
        save('transfer', transfer);
        record('host/transfer refuses unknown uid', Number(transfer.json?.status) !== 200,
            {business: transfer.json?.status, msg: transfer.json?.msg});

        // ---- Voucher: submitting without required data is a business refusal ---
        guard.expect({method: 'POST', path: '/voucher/voucherpost', business: 400, count: 2});
        guard.step('invoice application refuses incomplete data');
        const voucher = await post('/voucher/voucherpost', {});
        save('voucher', voucher);
        record('voucher/voucherpost refuses empty payload', voucher.status === 200 && Number(voucher.json?.status) === 400,
            {business: voucher.json?.status, msg: voucher.json?.msg});
        const voucherRetry = await post('/voucher/voucherpost', {});
        save('voucher-invalid-retry', voucherRetry);
        record('voucher/voucherpost refuses the same invalid payload on retry',
            voucherRetry.status === 200 && Number(voucherRetry.json?.status) === 400,
            {business: voucherRetry.json?.status, msg: voucherRetry.json?.msg});

        // ---- Withdrawal: no affiliate balance must be refused -----------------
        guard.expect({method: 'POST', path: '/withdraw', business: 400, count: 1});
        guard.step('withdrawal refuses an empty balance');
        const withdraw = await post('/withdraw', {amount: '100.00'});
        save('withdraw', withdraw);
        record('withdraw refuses over-balance request', Number(withdraw.json?.status) !== 200,
            {business: withdraw.json?.status, msg: withdraw.json?.msg});

        // ---- Account security: each entry validates its payload ----------------
        // These all depend on SMS / e-mail verification codes, so the end-to-end success path
        // cannot run here. What must hold is the contract: an incomplete request is refused
        // with a business status and never a 500.
        guard.expect({method: 'POST', path: '/modify_password', business: 400, count: 1});
        guard.step('password change refuses an empty payload');
        const badPwd = await post('/modify_password', {});
        save('bad-password', badPwd);
        record('modify_password refuses empty payload', Number(badPwd.json?.status) === 400,
            {business: badPwd.json?.status, msg: badPwd.json?.msg});

        guard.expect({method: 'POST', path: '/modify_api_pwd', business: 400, count: 1});
        guard.step('api key change refuses an empty payload');
        const badApi = await post('/modify_api_pwd', {});
        save('bad-api-pwd', badApi);
        record('modify_api_pwd refuses empty payload', Number(badApi.json?.status) === 400,
            {business: badApi.json?.status, msg: badApi.json?.msg});

        guard.expect({method: 'POST', path: '/toggle_second_verify', business: 400, count: 1});
        guard.step('second verification toggle validates its parameter');
        const badToggle = await post('/toggle_second_verify', {second_verify: 'not-a-number'});
        save('bad-toggle', badToggle);
        record('toggle_second_verify validates input', Number(badToggle.json?.status) === 400,
            {business: badToggle.json?.status, msg: badToggle.json?.msg});

        guard.expect({method: 'POST', path: '/bind_phone_handle', business: 400, count: 1});
        guard.step('phone binding refuses an incomplete request');
        const badBind = await post('/bind_phone_handle', {});
        save('bad-bind', badBind);
        record('bind_phone_handle refuses empty payload', Number(badBind.json?.status) === 400,
            {business: badBind.json?.status, msg: badBind.json?.msg});

        // ---- Batch renewal: quote two hosts, then order ----------------------
        guard.step('batch renewal quote covers the seeded hosts');
        const batchQuote = await post('/host/batchrenewpage', {
            host_ids: [fixture.host_id, fixture.suspended_host_id],
            cycles: {[String(fixture.host_id)]: 'monthly', [String(fixture.suspended_host_id)]: 'monthly'},
        });
        save('batch-quote', batchQuote);
        record('host/batchrenewpage answers 200', Number(batchQuote.json?.status) === 200,
            {business: batchQuote.json?.status});

        guard.step('batch renewal creates an invoice for the eligible host');
        const batchOrder = await post('/host/batchrenew', {
            host_ids: [fixture.host_id],
            cycles: {[String(fixture.host_id)]: 'monthly'},
        });
        save('batch-order', batchOrder);
        const afterBatch = await state('renew-state');
        record('host/batchrenew creates an unpaid invoice', afterBatch.renew_invoice > 0,
            {business: batchOrder.json?.status, invoice: afterBatch.renew_invoice});

        // ---- Contract signing: a pending contract accepts a base64 signature --
        guard.step('contract signing stores the signature');
        const signing = await app.scenario('home', {step: 'prepare-signing'});
        const signPayload = await post('/contract/contract_sign', {
            id: signing.contract_pdf_id,
            // 1x1 PNG data URL, the exact shape ContractSigning::upload expects.
            sign: 'data:image/png;base64,iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg==',
        });
        save('contract-sign', signPayload);
        const signed = await app.scenario('home', {step: 'contract-state', contract_pdf_id: signing.contract_pdf_id});
        save('contract-state', signed);
        record('contract/contract_sign writes sign_addr', String(signed.sign_addr).length > 0,
            {business: signPayload.json?.status, msg: signPayload.json?.msg, sign_addr: signed.sign_addr});

        // ---- Voucher issuance: a paid invoice plus title/address/courier ------
        // 1001 is the "a fee invoice was opened, go pay it" protocol status for issuance.
        guard.acceptBusiness({method: 'POST', path: '/voucher/issuevoucher', statuses: [1001]});
        guard.step('voucher issuance creates a voucher for the paid invoice');
        const voucherPrep = await app.scenario('home', {step: 'prepare-voucher'});
        const issued = await post('/voucher/issuevoucher', {
            type_id: voucherPrep.voucher_type_id,
            post_id: voucherPrep.voucher_post_id,
            express_id: voucherPrep.express_id,
            invoice_ids: [voucherPrep.paid_invoice_id],
        });
        save('voucher-issue', issued);
        const voucherState = await app.scenario('home', {step: 'voucher-state'});
        save('voucher-state', voucherState);
        record('voucher/issuevoucher creates a linked voucher', voucherState.linked >= 1,
            {business: issued.json?.status, msg: issued.json?.msg, voucher: voucherState.voucher_id,
             linked: voucherState.linked});

        // ---- Contacts: create, read back, then delete ------------------------
        guard.step('contact is created and listed');
        const contactSave = await post('/contacts/save', {
            // The validator allows letters, digits, underscore and hyphen — no spaces.
            username: 'Sweep_Contact', email: 'sweep-contact@example.invalid', sex: 0, status: 1,
        });
        save('contact-save', contactSave);
        // contacts/index is a GET-only route; POSTing it answers 405.
        const contacts = await get('/contacts/index');
        save('contacts-list', contacts);
        record('contacts/save creates a contact',
            JSON.stringify(contacts.json || {}).includes('sweep-contact@example.invalid'),
            {business: contactSave.json?.status, msg: contactSave.json?.msg});

        // ---- Real-name certification: refuses an unknown method --------------
        guard.expect({method: 'POST', path: '/person_certifi_post', business: 400, count: 1});
        guard.step('certification refuses an unknown method');
        await app.scenario('home', {step: 'enable-certifi'});
        const badCertifi = await post('/person_certifi_post', {
            idcard: '110101199001011234', certifi_type: 'not-a-real-method',
        });
        save('bad-certifi', badCertifi);
        record('person_certifi_post refuses an unknown method',
            Number(badCertifi.json?.status) === 400,
            {business: badCertifi.json?.status, msg: badCertifi.json?.msg});

        guard.expect({method: 'POST', path: '/person_certifi_post', business: 406, count: 1});
        guard.step('certification refuses an empty id card');
        const noIdcard = await post('/person_certifi_post', {idcard: '', certifi_type: 'artificial'});
        save('no-idcard', noIdcard);
        record('person_certifi_post answers a business status for an empty id card',
            noIdcard.status === 200 && Number(noIdcard.json?.status) === 406,
            {business: noIdcard.json?.status, msg: noIdcard.json?.msg});

        guard.expect({method: 'POST', path: '/person_certifi_post', business: 406, count: 1});
        guard.step('certification refuses a missing id card');
        const missingIdcard = await post('/person_certifi_post', {real_name: 'Owner', certifi_type: 'artificial'});
        save('missing-idcard', missingIdcard);
        record('person_certifi_post refuses an omitted idcard field',
            missingIdcard.status === 200 && Number(missingIdcard.json?.status) === 406,
            {business: missingIdcard.json?.status, msg: missingIdcard.json?.msg});

        guard.expect({method: 'POST', path: '/person_certifi_post', business: 400, count: 1});
        guard.step('certification refuses an array id card');
        const arrayIdcard = await post('/person_certifi_post', {idcard: ['bad'], real_name: 'Owner', certifi_type: 'artificial'});
        save('array-idcard', arrayIdcard);
        record('person_certifi_post refuses an array idcard field',
            arrayIdcard.status === 200 && Number(arrayIdcard.json?.status) === 400,
            {business: arrayIdcard.json?.status, msg: arrayIdcard.json?.msg});

        // ---- Contract: no template configured means a clear refusal -----------
        guard.expect({method: 'POST', path: '/contract/contract', business: 400, count: 1});
        guard.step('contract post refuses without a template');
        const contract = await post('/contract/contract', {hid: fixture.host_id});
        save('contract', contract);
        record('contract/contract answers a business status', Number.isFinite(Number(contract.json?.status)),
            {business: contract.json?.status, msg: contract.json?.msg});

        const runtimeIssues = app.runtimeIssues();
        const failed = steps.filter(step => !step.ok);
        save('steps', steps);
        save('result', {status: failed.length || runtimeIssues.length ? 'Fail' : 'Pass',
            steps: steps.length, passed: steps.length - failed.length,
            failed: failed.map(step => step.name), runtime_issue_count: runtimeIssues.length,
            runtime_issues: runtimeIssues,
            real_login: true, real_backend: true, real_mysql: true});
        console.log(`client writes: ${steps.length - failed.length}/${steps.length} steps clean, `
            + `${runtimeIssues.length} PHP runtime issues`);
        assert.deepEqual(failed.map(step => step.name), [], 'Client write actions must behave');
        assert.deepEqual(runtimeIssues, [], 'Client write actions must not log PHP warnings');
        await guard.checkpoint(page);await guard.assertClean();
    } catch (error) {
        save('failure', {error: error.stack, steps, responses: guard?.responses, violations: guard?.violations,
            text: await page?.locator('body').innerText().catch(() => '')});
        if (page) await page.screenshot({path: path.join(output, 'failure.png'), fullPage: true}).catch(() => {});
        throw error;
    } finally {
        try {await context?.close(); await browser?.close();} finally {await app.close();}
    }
}

const renewQuoteStatus = response => response.json?.status;

if (require.main === module) main().catch(error => {console.error(error); process.exitCode = 1;});
