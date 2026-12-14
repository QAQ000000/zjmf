'use strict';

const assert = require('node:assert/strict');

async function verifyEmail(site, pageFor) {
    const before = '<!DOCTYPE html><html lang="zh"><head><title>Fixture mail</title></head><body style="margin: 0">';
    const after = '</body></html>';
    const document = before + '<p>Existing body</p><img src="{LOGO_URL}" alt="Logo">' + after;
    const pixel = Buffer.from('R0lGODlhAQABAIAAAAAAAP///yH5BAEAAAAALAAAAAABAAEAAAIBRAA7', 'base64');
    const imageUrl = '/admin/fixture-upload.gif';
    const variable = '{CUSTOMER_NAME}';
    const save = 'POST email_template/edit_template_post';
    const page = await pageFor('email-editor', true, {fixtures: {
        'GET email_template/edit_template/1': () => ({status: 200, emailtemplate: {
            id: 1, name: 'Fixture mail', disabled: '0', child: [
                {id: 1, subject: 'Default', message: '<p>First language</p>'},
                {id: 2, language: 'English', subject: 'English', message: document},
            ],
        }, base_args: [{name: 'Name', arg: variable}]}),
        'GET bots/templates/1': () => ({status: 200, data: {}}),
        'GET bots/templates/2': () => ({status: 200, data: {}}),
        'POST upload': () => ({status: 200, data: imageUrl}),
        [save]: () => ({status: 400, msg: 'Fixture email validation'}),
    }});
    await page.route('**' + imageUrl, route => route.fulfill({contentType: 'image/gif', body: pixel}));
    const unresolved = [];
    page.on('request', request => {
        if (decodeURIComponent(request.url()).includes('{LOGO_URL}')) unresolved.push(request.url());
    });
    await page.goto(site.url + '#/email-edit?id=1');
    const editor = index => page.frameLocator('iframe[id$="_ifr"]').nth(index).locator('body[contenteditable="true"]');
    const second = editor(1);
    await second.getByText('Existing body', {exact: true}).click();
    await second.press('End');
    await second.press('Space');
    await second.press('X');
    const insert = page.getByText(variable, {exact: true});
    await insert.click();
    await insert.click();
    assert.equal((await second.innerText()).split(variable).length - 1, 2);
    assert.equal((await editor(0).innerText()).trim(), 'First language');
    assert.match(await second.locator('img[alt="Logo"]').getAttribute('src'), /^data:image\/gif;base64,/);

    for (const [command, title, button] of [
        ['mceImage', '插入/编辑图片', '取消'],
        ['mceCodeEditor', '源代码', '保存'],
    ]) {
        await page.evaluate(command => window.hugerte.activeEditor.execCommand(command), command);
        const dialog = page.getByRole('dialog', {name: title, exact: true});
        await dialog.getByRole('button', {name: button, exact: true}).click();
        await dialog.waitFor({state: 'hidden'});
    }

    const upload = page.waitForRequest(request => new URL(request.url()).pathname === '/admin/upload');
    const uploaded = page.evaluate(async base64 => {
        const editor = window.hugerte.activeEditor;
        const blob = new Blob([Uint8Array.from(atob(base64), c => c.charCodeAt(0))], {type: 'image/gif'});
        const cache = editor.editorUpload.blobCache;
        const image = cache.create('fixture-image', blob, base64, 'fixture-image');
        cache.add(image);
        editor.insertContent(`<img src="${image.blobUri()}" alt="Uploaded fixture">`);
        await editor.uploadImages();
    }, pixel.toString('base64'));
    const request = await upload;
    assert.equal(request.headers()['x-xsrf-token'], 'fixture-xsrf');
    assert.match(request.postData(), /name="image"; filename="fixture-image\.gif"/);
    await uploaded;
    await second.locator(`img[src="${imageUrl}"]`).waitFor();

    await page.locator('.emailedit .tac button').first().click();
    await page.getByText('Fixture email validation', {exact: true}).waitFor();
    const submitted = site.calls.find(call => call.endpoint === save);
    const html = submitted.body['message[2]'];
    assert.ok(html.startsWith(before) && html.endsWith(after), html);
    assert.match(html, /Existing body X/);
    assert.equal(html.split(variable).length - 1, 2);
    assert.match(html, /src="\{LOGO_URL\}"/);
    assert.ok(html.includes(`src="${imageUrl}"`), html);
    assert.equal(submitted.body['message[1]'], '<p>First language</p>');
    assert.deepEqual(unresolved, []);

    await page.evaluate(() => { location.hash = '#/login'; });
    await page.waitForFunction(() => window.hugerte.get().length === 0);
}

module.exports = {verifyEmail};
