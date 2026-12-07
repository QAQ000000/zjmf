const assert = require('node:assert/strict');
const {test} = require('node:test');
const {validateResponse, runRouteCases, summarize, createContract} = require('./support/openapi-contract.cjs');
const entry = {method: 'GET|HEAD', uri: 'openapi/hosts', guarded: true};
const response = (status, business, msg = 'Unexpected') => ({status,
    json: business === undefined ? {msg} : {status: business, msg},
    text: '', contentType: 'application/json'});
const success = {outcome: 'success', status: 200};
const refusal = {outcome: 'refusal', status: 400, message: 'Product does not exist'};

test('valid-token HTTP and business authentication refusals fail every protected route', async () => {
    const routes = Array.from({length: 101}, (_, index) => ({...entry, uri: `openapi/fault/${index}`}));
    for (const [http, status] of [[200, 401], [200, 403], [200, 405], [401, 401], [403, 403], [405, 405]]) {
        const results = await runRouteCases(routes, () => success, async (row, contract, anonymous) =>
            anonymous ? response(200, 405) : response(http, status));
        const summary = summarize(results);
        assert.equal(summary.status, 'Fail', `${http}/${status} must fail the runner`);
        assert.equal(summary.passed, 0);
        assert.equal(summary.failed.length, routes.length);
        assert.equal(summary.success, 0);
        assert.equal(summary.refusal, 0);
    }
});

test('JSON envelopes with missing, invalid, or unknown business status fail', () => {
    for (const status of [undefined, null, '200', false, 418, 500, 599]) {
        assert.ok(validateResponse(entry, success, response(200, status)).length, String(status));
    }
    assert.ok(validateResponse(entry, success, {status: 200, json: null, text: '<html>bad</html>'}).length);
});

test('4xx are rejected even if the body matches an endpoint refusal', () => {
    for (const http of [301, 400, 401, 403, 404, 405, 406, 422, 429, 500]) {
        assert.ok(validateResponse(entry, refusal, response(http, 400, refusal.message)).length, String(http));
    }
    assert.deepEqual(validateResponse(entry, refusal, response(200, 400, refusal.message)), []);
});

test('400 and 406 cannot pass as success or as an unknown refusal', () => {
    for (const status of [400, 406]) {
        assert.ok(validateResponse(entry, success, response(200, status)).length);
    }
    assert.ok(validateResponse(entry, refusal, response(200, 400, 'Unknown failure')).length);
    assert.ok(validateResponse(entry, refusal, response(200, 406, refusal.message)).length);
    assert.ok(validateResponse(entry, {...refusal, message: undefined}, response(200, 400)).length);
});

test('only anonymous checks permit expected authentication denials', () => {
    for (const status of [401, 403, 405]) {
        assert.deepEqual(validateResponse(entry, success, response(200, status), {anonymous: true}), []);
    }
    for (const status of [200, 400, 406, undefined]) {
        assert.ok(validateResponse(entry, success, response(200, status), {anonymous: true}).length);
    }
});

test('HTML and plain-text exceptions still reject authenticated failures and unknown bodies', () => {
    const html = {outcome: 'success', kind: 'html'};
    const text = {outcome: 'refusal', kind: 'text', text: 'illegal parameter'};
    assert.ok(validateResponse(entry, html, response(200, 405)).length);
    assert.ok(validateResponse(entry, text, response(200, 405)).length);
    assert.ok(validateResponse(entry, text, {status: 200, text: '', json: null}).length);
    assert.deepEqual(validateResponse(entry, text, {status: 200, text: 'illegal parameter', json: null}), []);
});

test('successful business envelopes must also satisfy record identity and content checks', () => {
    const seed = {email: 'fixture@example.invalid', host_id: 91};
    const contract = createContract({method: 'GET', uri: 'openapi/user'}, seed, {});
    assert.ok(validateResponse(entry, contract, {status: 200, json: {status: 200, data: {client: {}}}}).length);
    assert.deepEqual(validateResponse(entry, contract, {status: 200, json: {status: 200,
        data: {client: {email: seed.email, username: 'Sweep Client'}}}}), []);
});

test('successes and exact expected refusals are reported independently', async () => {
    const routes = [entry, {...entry, uri: 'openapi/missing'}];
    const results = await runRouteCases(routes, row => row.uri === entry.uri ? success : refusal,
        async (row, contract, anonymous) => anonymous ? response(200, 405) : response(200, contract.status, contract.message));
    const summary = summarize(results);
    assert.equal(summary.status, 'Pass');
    assert.equal(summary.success, 1);
    assert.equal(summary.refusal, 1);
    assert.equal(summary.passed, 2);
    assert.equal(summarize(results, ['PHP Warning: injected']).status, 'Fail');
});

test('the historical string 200 success is explicit to login logs and accepts no other coercion', () => {
    const contract = createContract({method: 'GET', uri: 'openapi/log/login'}, {}, {});
    assert.deepEqual(validateResponse(entry, contract, {status: 200,
        json: {status: '200', data: {log: []}}}), []);
    for (const status of ['0200', '200.0', true, '400', '405', undefined]) {
        assert.ok(validateResponse(entry, contract, {status: 200, json: {status, data: {log: []}}}).length);
    }
});
