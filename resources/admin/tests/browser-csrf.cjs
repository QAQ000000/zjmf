const assert = require('node:assert/strict');
const {spawn} = require('node:child_process');
const http = require('node:http');
const path = require('node:path');

function laravel(fixture, input) {
    const php = process.env.ZJMF_FRONTEND_PHP ?? 'php';
    return new Promise((resolve, reject) => {
        const process = spawn(php, [path.join(__dirname, 'laravel-csrf-fixture.php'), fixture], {timeout: 10000});
        let output = '';
        let errors = '';
        process.stdout.setEncoding('utf8').on('data', data => { output += data; });
        process.stderr.setEncoding('utf8').on('data', data => { errors += data; });
        process.on('error', reject);
        process.on('close', code => {
            if (code !== 0) reject(new Error(errors || 'Laravel CSRF fixture failed'));
            else {
                try {
                    resolve(JSON.parse(output));
                } catch (error) {
                    reject(new Error(errors || output, {cause: error}));
                }
            }
        });
        process.stdin.end(JSON.stringify(input));
    });
}

async function serve(request, response, fixture) {
    const pathname = new URL(request.url, 'http://localhost').pathname;
    let body = '';
    for await (const piece of request) body += piece;
    const result = await laravel(fixture, {
        path: pathname, host: request.headers.host, method: request.method, headers: request.headers, body,
    });
    response.writeHead(result.status, {'Content-Type': result.type, 'Set-Cookie': result.cookies});
    response.end(result.body);
}

async function exercise(page, siteUrl) {
    const origin = new URL(siteUrl).origin;
    const route = origin + '/__test__/browser/csrf/form';
    await page.goto(route);
    await page.locator('head meta[name="csrf-token"]').waitFor({state: 'attached'});
    assert.ok((await page.context().cookies()).some(cookie => cookie.name === 'XSRF-TOKEN'));

    const request = page.waitForRequest(origin + '/admin/login');
    const login = page.waitForResponse(origin + '/admin/login');
    await page.getByRole('button', {name: 'Sign in'}).click();
    assert.ok(new URLSearchParams((await request).postData()).has('_token'));
    assert.equal((await (await login).json()).status, 200);

    const write = origin + '/admin/upgrade/checkupdatecopy';
    assert.equal((await page.request.post(write)).status(), 419);
    const otherOrigin = http.createServer((_request, response) => {
        response.writeHead(200, {'Content-Type': 'text/html'}).end(
            '<form method="post" action="' + write + '"><button>Submit</button></form>'
        );
    });
    await new Promise(resolve => otherOrigin.listen(0, '127.0.0.1', resolve));
    try {
        await page.goto('http://127.0.0.1:' + otherOrigin.address().port);
        const rejected = page.waitForResponse(write);
        await page.getByRole('button', {name: 'Submit'}).click();
        assert.equal((await rejected).status(), 419);
    } finally {
        await new Promise(resolve => otherOrigin.close(resolve));
    }

    await page.goto(route);
    const permitted = await page.evaluate(async url => {
        return new Promise((resolve, reject) => {
            const request = new XMLHttpRequest();
            request.open('POST', url);
            request.onload = () => resolve(JSON.parse(request.responseText));
            request.onerror = reject;
            request.send();
        });
    }, write);
    assert.equal(permitted.status, 501);

    assert.equal((await page.request.get(origin + '/admin/logout')).status(), 405);
    const loggedOut = await page.evaluate(async url => {
        return new Promise((resolve, reject) => {
            const request = new XMLHttpRequest();
            request.open('POST', url);
            const token = document.cookie.split('; ').find(cookie => cookie.startsWith('XSRF-TOKEN='));
            request.setRequestHeader('X-XSRF-TOKEN', decodeURIComponent(token.split('=').slice(1).join('=')));
            request.onload = () => resolve(JSON.parse(request.responseText));
            request.onerror = reject;
            request.send();
        });
    }, origin + '/admin/logout');
    assert.equal(loggedOut.status, 200);
}

module.exports = {serve, exercise};
