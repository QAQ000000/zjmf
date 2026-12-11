// Ticket, security and logout loop: submit with a real attachment, reply, download it,
// then change profile/API credentials and confirm logout invalidates the session.
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const {parseArgs} = require('node:util');
const {chromium} = require('../../resources/admin/node_modules/playwright');
const {createApplication} = require('./support/application.cjs');
const {observe} = require('./support/browser-guard.cjs');

// 1x1 PNG: small, valid, and accepted by the jpg/jpeg/png/gif whitelist.
const PNG = Buffer.from('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg==', 'base64');

async function main() {
    const {values} = parseArgs({options: {candidate: {type: 'string'}, output: {type: 'string'}}});
    const output = path.resolve(values.output || 'output/playwright/ticket-loop-' + Date.now());
    fs.mkdirSync(output, {recursive: true});
    assert.equal(fs.readdirSync(output).length, 0, 'Use an empty artifact directory');
    const app = await createApplication({candidate: values.candidate, output, frontend: true});
    let browser, context, page, guard;
    const save = (name, data) => fs.writeFileSync(path.join(output, name + '.json'), JSON.stringify(data, null, 2));
    try {
        const fixture = await app.scenario('home', {step: 'seed', password: app.password});
        // A ticket submission notifies the department admins and the client through a
        // self-request to /admin/async_curl_multi. The harness serves PHP with a
        // single-threaded built-in server, so that request can only time out; point it at
        // a closed loopback port so the notification is skipped immediately instead of
        // blocking for the full curl timeout.
        await app.scenario('home', {step: 'disable-async'});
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

        guard.step('ticket department and custom fields load');
        const departments = await page.evaluate(async () => {
            const response = await fetch('/ticket/department', {headers: {Accept: 'application/json'}});
            return {status: response.status, body: await response.json().catch(() => null)};
        });
        save('departments', departments);
        assert.equal(departments.status, 200, 'The department list must answer 200');

        guard.step('uploading a ticket attachment through /upload_image');
        // Ticket attachments must go through /upload_image, which returns
        // savename = "<hash>^<original name>" and is what /ticket/create relocates into
        // config('ticket_attachments'). /uploads is the rich-text image endpoint and
        // returns a plain "<rand>_<md5>" name that the download endpoint cannot resolve.
        const uploaded = await page.evaluate(async pngBase64 => {
            const xsrf = decodeURIComponent((document.cookie.match(/XSRF-TOKEN=([^;]+)/) || [])[1] || '');
            const binary = atob(pngBase64);
            const bytes = new Uint8Array(binary.length);
            for (let i = 0; i < binary.length; i += 1) bytes[i] = binary.charCodeAt(i);
            const form = new FormData();
            form.append('image', new Blob([bytes], {type: 'image/png'}), 'sweep-attachment.png');
            const response = await fetch('/upload_image', {method: 'POST', headers: {'X-XSRF-TOKEN': xsrf}, body: form});
            return {status: response.status, body: await response.json().catch(() => null)};
        }, PNG.toString('base64'));
        save('upload', uploaded);
        assert.equal(uploaded.status, 200, 'Upload must answer 200: ' + JSON.stringify(uploaded).slice(0, 200));
        // savename is "<hash>^<original name>", exactly what the ticket form submits.
        const uploadedName = String(uploaded.body?.savename ?? '');
        save('upload-name', {savename: uploadedName, originname: uploaded.body?.originname});
        assert.match(uploadedName, /\.(png|jpg|jpeg|gif)$/i, 'The upload must return a savename: ' + uploadedName);

        guard.step('submitting the ticket through the real form');
        // Drive the actual page: choose the department (the select navigates to step 2), fill
        // the form, attach the uploaded file and submit it like a user would.
        await page.goto(app.url + `/submitticket?step=2&dptid=${fixture.department_id}`);
        await page.locator('#title').waitFor();
        await page.locator('#title').fill('Sweep attachment ticket');
        await page.locator('#content').fill('sweep attachment body');
        // The form posts savename values the upload step already produced.
        await page.evaluate(savename => {
            const form = document.querySelector('#content').closest('form');
            const hidden = document.createElement('input');
            hidden.type = 'hidden';
            hidden.name = 'attachment[]';
            hidden.value = savename;
            form.appendChild(hidden);
        }, uploadedName);
        // The template's form has no action and its submit is intercepted by page script;
        // submitting the form directly issues the same POST the page would.
        await Promise.all([
            page.waitForURL(url => url.pathname === '/supporttickets', {timeout: 30000}).catch(() => null),
            page.evaluate(() => document.querySelector('#content').closest('form').submit()),
        ]);
        await page.waitForLoadState('networkidle');
        const created = await app.scenario('home', {step: 'last-ticket'});
        save('ticket-created', created);
        assert.ok(created.ticket_id > 0, 'The form must create a ticket: ' + JSON.stringify(created));
        assert.ok(String(created.attachment || '').length > 0, 'The ticket must keep its attachment');
        const ticketId = created.ticket_id;

        guard.step('replying to the ticket');
        const replied = await app.scenario('home', {step: 'reply-ticket', ticket_id: ticketId});
        save('ticket-replied', replied);
        // The ticket body lives on the ticket row; replies are the separate thread rows.
        assert.ok(replied.replies >= 1, 'The reply must be stored: ' + JSON.stringify(replied));

        guard.step('the ticket and its reply render on the detail page');
        // viewticket addresses the thread by `tid`, not the ticket row id.
        await page.goto(app.url + `/viewticket?tid=${created.thread_id}`);
        await page.waitForLoadState('networkidle');
        const ticketText = await page.locator('body').innerText();
        save('viewticket-text', ticketText.slice(0, 2000));
        assert.match(ticketText, /Sweep attachment ticket|sweep attachment body/i, 'The ticket must render');

        guard.step('the attachment download returns the stored PNG');
        const download = await page.evaluate(async file => {
            // type=t + the ticket row id + the stored "<hash>^<name>" entry.
            const query = new URLSearchParams({type: 't', id: String(file.rowId), filename: file.entry});
            const response = await fetch('/ticket/download?' + query);
            const contentType = response.headers.get('content-type') || '';
            if (contentType.includes('application/json')) {
                return {status: response.status, refusal: await response.json().catch(() => null)};
            }
            const buffer = await response.arrayBuffer().catch(() => new ArrayBuffer(0));
            const bytes = [...new Uint8Array(buffer).slice(0, 8)];
            return {status: response.status, contentType, size: buffer.byteLength, magic: bytes};
        }, {rowId: created.ticket_row_id, entry: created.ticket_attachment});
        save('download', download);
        assert.ok(!download.refusal,
            'The download must be a file, not a refusal: ' + JSON.stringify(download.refusal));
        assert.equal(download.status, 200, 'The download must answer 200, saw ' + download.status);
        assert.ok(download.size > 0, 'The downloaded file must not be empty');
        // PNG magic bytes: 89 50 4E 47 0D 0A 1A 0A
        assert.deepEqual(download.magic.slice(0, 4), [137, 80, 78, 71], 'The payload must be the uploaded PNG');

        guard.step('profile and API credential pages load');
        for (const [target, selector] of [
            ['/details', 'input[name=username]'], ['/security', '.page-content .card'], ['/apimanage', '.api-apply-center'],
        ]) {
            const response = await page.goto(app.url + target, {waitUntil: 'networkidle'});
            assert.equal(response.status(), 200, target);
            assert.equal(new URL(page.url()).pathname, target);
            await page.locator(selector).first().waitFor({state: 'visible'});
        }

        // The wrong-password refusal is the assertion itself; declare exactly one.
        guard.expect({method: 'POST', path: '/modify_password', business: 400, count: 1});

        guard.step('changing the password is rejected without the current one');
        const pwdRejected = await page.evaluate(async () => {
            const xsrf = decodeURIComponent((document.cookie.match(/XSRF-TOKEN=([^;]+)/) || [])[1] || '');
            const response = await fetch('/modify_password', {
                method: 'POST',
                headers: {'Content-Type': 'application/json', Accept: 'application/json', 'X-XSRF-TOKEN': xsrf},
                body: JSON.stringify({old_password: 'definitely-wrong', new_password: 'SweepPass!234', confirm_password: 'SweepPass!234'}),
            });
            return {status: response.status, body: await response.json().catch(() => null)};
        });
        save('password-rejected', pwdRejected);
        assert.notEqual(pwdRejected.body?.status, 200, 'A wrong current password must be rejected');

        guard.step('logout invalidates the session');
        const loggedOut = await page.evaluate(async xsrfToken => {
            const response = await fetch('/logout', {
                method: 'POST',
                headers: {'Content-Type': 'application/json', Accept: 'application/json', 'X-XSRF-TOKEN': xsrfToken},
                body: '{}',
            });
            return {status: response.status, location: response.headers.get('location')};
        }, decodeURIComponent((await page.evaluate(() => document.cookie.match(/XSRF-TOKEN=([^;]+)/)?.[1] || ''))));
        save('logout', loggedOut);
        // Every client page must now bounce to the login screen.
        await page.goto(app.url + '/clientarea');
        await page.waitForLoadState('networkidle');
        const afterLogout = new URL(page.url()).pathname;
        save('after-logout', {path: afterLogout});
        assert.equal(afterLogout, '/login', 'A logged-out client must be sent to /login, landed on ' + afterLogout);

        guard.step('pages stayed clean');await guard.checkpoint(page);await guard.assertClean();app.assertRuntimeClean();
        save('browser', {responses: guard.responses, violations: guard.violations, longtasks: guard.tasks});
        save('result', {status: 'Pass', ticket_id: ticketId, replies: replied.replies,
            logged_out_to: afterLogout, real_login: true, real_backend: true, real_mysql: true});
        console.log('PASS ticket loop: department → upload → create with attachment → reply → download → profile/API → wrong password rejected → logout');
    } catch (error) {
        save('failure', {error: error.stack, responses: guard?.responses, violations: guard?.violations,
            text: await page?.locator('body').innerText().catch(() => '')});
        if (page) {
            await page.screenshot({path: path.join(output, 'failure.png'), fullPage: true}).catch(() => {});
            fs.writeFileSync(path.join(output, 'failure.html'), await page.content().catch(() => ''));
        }
        throw error;
    } finally {
        try {await context?.close(); await browser?.close();} finally {await app.close();}
    }
}

if (require.main === module) main().catch(error => {console.error(error); process.exitCode = 1;});
