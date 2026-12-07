// Real HTTP OpenAPI acceptance against an owned application and isolated MySQL 5.7.
// Successful operations and intentionally refused requests are counted separately.
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const {parseArgs} = require('node:util');
const {randomBytes} = require('node:crypto');
const {createApplication, invoke} = require('./support/application.cjs');
const {createContract, validateResponse, runRouteCases, summarize} = require('./support/openapi-contract.cjs');

async function main() {
    const {values} = parseArgs({options: {candidate: {type: 'string'}, output: {type: 'string'}}});
    const output = path.resolve(values.output || 'output/playwright/openapi-' + Date.now());
    fs.mkdirSync(output, {recursive: true});
    assert.equal(fs.readdirSync(output).length, 0, 'Use an empty artifact directory');
    const app = await createApplication({candidate: values.candidate, output, frontend: true});
    const save = (name, data) => fs.writeFileSync(path.join(output, name + '.json'), JSON.stringify(data, null, 2));
    let results = [];
    try {
        const seed = await app.scenario('home', {step: 'seed', password: app.password});
        const password = 'Aa!' + randomBytes(6).toString('hex');
        const api = {...await app.scenario('home', {step: 'prepare-openapi', api_password: password}), password};
        save('seed', {...seed, ...Object.fromEntries(Object.entries(api).filter(([key]) => key !== 'password'))});
        const loginResponse = await fetch(app.url + '/openapi/login_api', {
            method: 'POST', headers: {Accept: 'application/json', 'Content-Type': 'application/json'},
            body: JSON.stringify({account: api.account, password}), signal: AbortSignal.timeout(30000), redirect: 'manual',
        });
        const loginText = await loginResponse.text();
        let login = null;
        try { login = JSON.parse(loginText); } catch {}
        const loginEntry = {method: 'POST', uri: 'openapi/login_api', guarded: false};
        const loginProblems = validateResponse(loginEntry, createContract(loginEntry, seed, api),
            {status: loginResponse.status, json: login, text: loginText, contentType: loginResponse.headers.get('content-type') || ''});
        save('login', {transport: 'real HTTP POST /openapi/login_api', http: loginResponse.status,
            business: login?.status ?? null, message: login?.msg ?? null, token_received: Boolean(login?.jwt), problems: loginProblems});
        assert.deepEqual(loginProblems, [], 'The real HTTP API login must succeed');
        const token = login.jwt;
        const routeOutput = await invoke(app.env.APP_PHP, ['-d', 'opcache.enable_cli=0', 'artisan', 'route:list', '--except-vendor', '--json'], {cwd: app.root, env: app.env});
        const routes = JSON.parse(routeOutput.slice(routeOutput.indexOf('['))).filter(row => row.uri.startsWith('openapi'))
            .map(row => ({method: row.method, uri: row.uri, action: row.action,
                guarded: (row.middleware || []).some(middleware => String(middleware).includes('zjmf.check'))}));
        assert.equal(routes.length, 133, 'Review the contracts when the OpenAPI route inventory changes');
        save('routes', routes);
        const URL_PARAMS = {position: '1', hostid: String(seed.host_id), invoiceid: String(seed.invoice_id),
            pid: String(seed.product_id), fgid: '901', gid: String(seed.product_group_id),
            tid: String(seed.ticket_thread_id), page: '1', alias: 'sweep', dirName: 'sweep'};
        const call = async (entry, contract, anonymous) => {
            const method = entry.method.split('|')[0];
            const uri = entry.uri.replace(/\{([a-zA-Z_]+)\??\}/g, (_, name) => name === 'id' ? String(contract.id) : URL_PARAMS[name] ?? '1');
            const url = new URL('/' + uri, app.url);
            const headers = {Accept: 'application/json'};
            if (entry.guarded && !anonymous) headers.Authorization = 'JWT ' + token;
            let body;
            if (method === 'GET') {
                for (const [key, value] of Object.entries(contract.params || {})) url.searchParams.set(key, String(value));
            } else {
                headers['Content-Type'] = 'application/json';
                body = JSON.stringify(contract.params || {});
            }
            const response = await fetch(url, {method, headers, body, redirect: 'manual', signal: AbortSignal.timeout(30000)});
            const text = await response.text();
            let json = null;
            try { json = JSON.parse(text); } catch {}
            return {status: response.status, json, text, contentType: response.headers.get('content-type') || ''};
        };
        results = await runRouteCases(routes, entry => createContract(entry, seed, api), call);
        const readbacks = [];
        const profile = {method: 'GET', uri: 'openapi/user', guarded: true};
        const profileContract = createContract(profile, seed, api);
        profileContract.checks.push({location: 'data.client.qq', expected: '12345678'});
        const profileResponse = await call(profile, profileContract, false);
        readbacks.push({operation: 'profile write followed by HTTP read',
            problems: validateResponse(profile, profileContract, profileResponse), qq: profileResponse.json?.data?.client?.qq});
        const messages = {method: 'GET', uri: 'openapi/message', guarded: true};
        const messageContract = createContract(messages, seed, api);
        const messageResponse = await call(messages, messageContract, false);
        const messageProblems = validateResponse(messages, messageContract, messageResponse);
        if (!Array.isArray(messageResponse.json?.data?.message)
            || messageResponse.json.data.message.some(message => message.id === api.message_id)) {
            messageProblems.push('Deleted message was still returned by its owning customer HTTP list');
        }
        readbacks.push({operation: 'message deletion followed by HTTP list', problems: messageProblems,
            deleted_id: api.message_id, remaining_ids: messageResponse.json?.data?.message?.map(message => message.id)});
        save('readbacks', readbacks);
        const runtimeIssues = app.runtimeIssues();
        const summary = summarize(results, runtimeIssues);
        if (readbacks.some(row => row.problems.length)) summary.status = 'Fail';
        save('sweep', {...summary, runtime_issues: runtimeIssues, results});
        save('result', {...summary, guarded: results.filter(row => row.guarded).length,
            public: results.filter(row => !row.guarded).length,
            real_backend: true, real_mysql: true, login_transport: 'HTTP',
            successful_readbacks: readbacks.filter(row => !row.problems.length).length,
            coverage: 'Explicit success/data assertions and endpoint-specific refusal contracts; external driver execution is not asserted'});
        console.log(`openapi sweep: ${summary.passed}/${summary.routes} contracts, ${summary.success} successful operations, `
            + `${summary.refusal} expected refusals, ${runtimeIssues.length} PHP runtime issues`);
        assert.deepEqual(summary.failed, [], 'OpenAPI success and refusal contracts must match');
        assert.deepEqual(readbacks.flatMap(row => row.problems), [], 'OpenAPI writes must persist through HTTP reads');
        assert.deepEqual(runtimeIssues, [], 'OpenAPI routes must not log PHP warnings or errors');
    } catch (error) {
        save('failure', {error: error.stack, results: results.filter(row => row.problems.length)});
        throw error;
    } finally {
        await app.close();
    }
}

module.exports = {main};
if (require.main === module) main().catch(error => {console.error(error); process.exitCode = 1;});
