// OpenAPI write probe: call every guarded OpenAPI POST/PUT/DELETE with an empty
// JSON body and assert nothing answers HTTP 500. Business 400/406/422 refusals
// are legitimate; only an unhandled PHP error is a failure.
//
// openapi-sweep.cjs already pins the exact refusal for a well-formed contract.
// This probe covers the other axis: a caller that omits every field.
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const {parseArgs} = require('node:util');
const {randomBytes} = require('node:crypto');
const {createApplication, invoke} = require('./support/application.cjs');

// Login and other session entry points need their own credentials; they are
// covered by openapi-sweep's real login contract.
const SKIP = new Set(['openapi/login', 'openapi/login_api']);

async function main() {
    const {values} = parseArgs({options: {candidate: {type: 'string'}, output: {type: 'string'}}});
    const output = path.resolve(values.output || 'output/playwright/openapi-write-probe-' + Date.now());
    fs.mkdirSync(output, {recursive: true});
    assert.equal(fs.readdirSync(output).length, 0, 'Use an empty artifact directory');
    const app = await createApplication({candidate: values.candidate, output});
    const save = (name, data) => fs.writeFileSync(path.join(output, name + '.json'), JSON.stringify(data, null, 2));
    try {
        await app.scenario('home', {step: 'seed', password: app.password});
        const password = 'Aa!' + randomBytes(6).toString('hex');
        const api = await app.scenario('home', {step: 'prepare-openapi', api_password: password});
        const login = await fetch(app.url + '/openapi/login_api', {
            method: 'POST', headers: {Accept: 'application/json', 'Content-Type': 'application/json'},
            body: JSON.stringify({account: api.account, password}), redirect: 'manual', signal: AbortSignal.timeout(30000),
        });
        const loginJson = await login.json().catch(() => null);
        assert.ok(loginJson && loginJson.jwt, 'The probe needs a real OpenAPI login');
        const token = loginJson.jwt;

        const routeOutput = await invoke(app.env.APP_PHP, ['-d', 'opcache.enable_cli=0', 'artisan', 'route:list', '--except-vendor', '--json'], {cwd: app.root, env: app.env});
        const routes = JSON.parse(routeOutput.slice(routeOutput.indexOf('[')))
            .filter(row => row.uri.startsWith('openapi') && /POST|PUT|DELETE|PATCH/.test(row.method))
            .map(row => {
                const method = row.method.split('|').find(verb => ['POST', 'PUT', 'DELETE', 'PATCH'].includes(verb));
                return {method, uri: '/' + row.uri.replace(/\{[^}]+\}/g, '1'), action: row.action,
                    guarded: (row.middleware || []).some(item => String(item).includes('zjmf.check'))};
            })
            .filter(row => !SKIP.has(row.uri.slice(1)));

        const results = [];
        for (const route of routes) {
            const headers = {Accept: 'application/json', 'Content-Type': 'application/json'};
            if (route.guarded) headers.Authorization = 'JWT ' + token;
            let status = -1, json = null, text = '';
            try {
                const response = await fetch(new URL(route.uri, app.url), {
                    method: route.method, headers, body: '{}', redirect: 'manual', signal: AbortSignal.timeout(30000),
                });
                status = response.status;
                text = await response.text();
                try { json = JSON.parse(text); } catch {}
            } catch (error) {
                text = String(error).slice(0, 200);
            }
            results.push({method: route.method, uri: route.uri, action: route.action, guarded: route.guarded,
                status, business: json?.status ?? null, message: json?.msg ?? null,
                text: status === 500 ? text.slice(0, 300) : null});
        }

        // A CustomException is an intentional business refusal that the handler logs;
        // only an unexpected PHP warning/error means the endpoint crashed.
        const runtimeIssues = app.runtimeIssues().filter(line => !/CustomException/.test(line));
        const serverErrors = results.filter(row => row.status === 500);
        save('probe', {routes: results.length, server_errors: serverErrors.length, runtime_issues: runtimeIssues, results});
        console.log(`openapi write probe: ${results.length} routes, ${serverErrors.length} HTTP 500, ${runtimeIssues.length} PHP runtime issues`);
        assert.deepEqual(serverErrors.map(row => `${row.method} ${row.uri}`), [], 'OpenAPI write routes must not answer HTTP 500');
        assert.deepEqual(runtimeIssues, [], 'OpenAPI write routes must not log PHP warnings');
    } finally {
        await app.close();
    }
}

if (require.main === module) main().catch(error => {console.error(error); process.exitCode = 1;});
