// OpenAPI: the public surface third-party integrations use. Every route is exercised with a
// real HTTP call against real PHP and isolated MySQL 5.7.
//
// Two rounds mirror the middleware split: the 31 `user.check` routes as an anonymous caller,
// and the 102 `zjmf.check` routes with a JWT obtained from /openapi/login_api. Each route must
// answer with a jsonrule envelope — never a 5xx, never an HTML error page — and must refuse a
// caller with no token.
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const {parseArgs} = require('node:util');
const {createApplication, invoke} = require('./support/application.cjs');

const repo = path.resolve(__dirname, '../..');

// Endpoints that legitimately do not answer a jsonrule envelope. Everything else must.
const BODY_EXPECTATIONS = {
    'openapi/document': 'html',
    'openapi/hosts/{id}/module/custom': 'text',
};

async function main() {
    const {values} = parseArgs({options: {candidate: {type: 'string'}, output: {type: 'string'}}});
    const output = path.resolve(values.output || 'output/playwright/openapi-' + Date.now());
    fs.mkdirSync(output, {recursive: true});
    assert.equal(fs.readdirSync(output).length, 0, 'Use an empty artifact directory');

    const app = await createApplication({candidate: values.candidate, output, frontend: true});
    const save = (name, data) => fs.writeFileSync(path.join(output, name + '.json'), JSON.stringify(data, null, 2));
    const results = [];

    try {
        const seed = await app.scenario('home', {step: 'seed', password: app.password});
        const api = await app.scenario('home', {step: 'prepare-openapi', api_password: 'SweepApi!2345'});
        save('seed', {...seed, ...api});
        assert.ok(api.token, 'The seeded client must obtain an OpenAPI token: ' + JSON.stringify(api).slice(0, 300));

        const routes = JSON.parse(await invoke(process.execPath, ['-e', `
            const {execFileSync} = require('node:child_process');
            const php = process.env.APP_PHP;
            const out = execFileSync(php, ['-d', 'opcache.enable_cli=0', 'artisan', 'route:list',
                '--except-vendor', '--json'], {cwd: process.cwd(), encoding: 'utf8', maxBuffer: 64 * 1024 * 1024});
            const rows = JSON.parse(out.slice(out.indexOf('['))).filter(r => r.uri.startsWith('openapi'));
            process.stdout.write(JSON.stringify(rows.map(r => ({
                method: r.method, uri: r.uri, action: r.action,
                guarded: (r.middleware || []).some(m => String(m).includes('zjmf.check')),
            }))));
        `], {cwd: repo, env: {...process.env, APP_PHP: process.env.APP_PHP || '/www/server/php/84/bin/php'}}));
        assert.ok(routes.length > 100, 'Expected the full OpenAPI surface, saw ' + routes.length);
        save('routes', routes);

        // Placeholders in the path need a concrete value; the seeded ids cover the records
        // the surface addresses.
        const URL_PARAMS = {
            position: '1', id: String(seed.host_id), hostid: String(seed.host_id),
            invoiceid: String(seed.invoice_id), pid: String(seed.product_id),
            fgid: '901', gid: String(seed.product_group_id), tid: String(seed.ticket_thread_id),
            page: '1', alias: 'sweep', dirName: 'sweep',
        };
        const fill = uri => uri.replace(/\{([a-zA-Z_]+)\??\}/g, (_, name) => URL_PARAMS[name] ?? '1');

        const call = async (entry, {token, anonymous}) => {
            const method = entry.method.includes('GET') ? 'GET' : entry.method.split('|')[0];
            const url = app.url + '/' + fill(entry.uri);
            const headers = {Accept: 'application/json'};
            if (token && !anonymous) headers.Authorization = 'JWT ' + token;
            const body = method === 'GET' ? undefined : JSON.stringify({});
            const response = await fetch(url, {method, headers, body, redirect: 'manual'});
            const text = await response.text();
            let json = null;
            try { json = JSON.parse(text); } catch {}
            return {status: response.status, json, text: text.slice(0, 200), contentType: response.headers.get('content-type') || ''};
        };

        for (const entry of routes) {
            const anonymous = !entry.guarded;
            const record = {route: entry.uri, method: entry.method, guarded: entry.guarded, problems: []};
            const response = await call(entry, {token: api.token, anonymous});
            record.status = response.status;
            record.business = response.json?.status ?? null;
            record.message = response.json?.msg ?? null;

            if (response.status >= 500) record.problems.push('http ' + response.status);
            const kind = BODY_EXPECTATIONS[entry.uri] ?? 'json';
            if (kind === 'html') {
                // The API documentation page renders HTML by design.
                if (!/text\/html/.test(response.contentType)) record.problems.push('expected an HTML document, saw ' + response.contentType);
            } else if (kind === 'text') {
                // Provisioning endpoints answer a plain-text sentinel such as
                // "illegal parameter" when `key` is absent. ThinkPHP labels those bodies
                // text/html, so the content is what matters: it must not be a rendered page.
                if (/<html|<body|<!DOCTYPE/i.test(response.text)) {
                    record.problems.push('plain-text endpoint returned an HTML page: ' + response.text.slice(0, 80));
                }
            } else if (!response.json) {
                record.problems.push('non-JSON body: ' + response.text.replace(/\s+/g, ' ').slice(0, 120));
            } else if (typeof response.json.status === 'undefined') {
                record.problems.push('missing status field');
            }

            // Every guarded route must refuse the same call without a token.
            if (entry.guarded) {
                const refused = await call(entry, {token: null, anonymous: true});
                record.withoutToken = {status: refused.status, business: refused.json?.status ?? null};
                const denied = refused.status === 401
                    || (refused.json && [405, 401, 403].includes(Number(refused.json.status)));
                if (!denied) {
                    record.problems.push('guarded route answered without a token: ' + refused.status + '/' + record.withoutToken.business);
                }
            }
            results.push(record);
        }

        const runtimeIssues = app.runtimeIssues();
        const failed = results.filter(row => row.problems.length > 0);
        save('sweep', {total: results.length, passed: results.length - failed.length,
            failed: failed.length, runtime_issues: runtimeIssues, results});
        save('result', {status: failed.length || runtimeIssues.length ? 'Fail' : 'Pass',
            routes: results.length, passed: results.length - failed.length,
            guarded: results.filter(r => r.guarded).length,
            public: results.filter(r => !r.guarded).length,
            failed: failed.map(row => row.method + ' ' + row.route),
            runtime_issue_count: runtimeIssues.length, real_backend: true, real_mysql: true});
        console.log(`openapi sweep: ${results.length - failed.length}/${results.length} routes clean, `
            + `${runtimeIssues.length} PHP runtime issues`);
        assert.deepEqual(failed.map(row => row.method + ' ' + row.route), [], 'OpenAPI routes must answer a jsonrule envelope');
        assert.deepEqual(runtimeIssues, [], 'OpenAPI routes must not log PHP warnings or errors');
    } catch (error) {
        save('failure', {error: error.stack, results: results.filter(row => row.problems.length)});
        throw error;
    } finally {
        await app.close();
    }
}

if (require.main === module) main().catch(error => {console.error(error); process.exitCode = 1;});
