// Deliberately incomplete requests and unavailable fixture capabilities are refusals,
// never successful business acceptance. Every declaration pins a method, route, code and message.
const REFUSALS = {
    "GET openapi/affiliates": [400, "Promotion plan not opened"],
    "PUT openapi/affiliates": [400, "Promotion plan not opened"],
    "GET openapi/affiliates/record": [400, "Promotion plan not opened"],
    "GET openapi/affiliates/user": [400, "Promotion plan not opened"],
    "POST openapi/affiliates/withdraw": [400, "Promotion plan not opened"],
    "GET openapi/affiliates/withdraw_record": [400, "Promotion plan not opened"],
    "GET openapi/captcha": [400, "Verification code is not turned on"],
    "POST openapi/cart/checkout": [400, "Cart cannot be empty"],
    "POST openapi/cart/goods": [400, "产品id不能为空"],
    "GET openapi/cart/goods/{position}": [400, "Product does not exist"],
    "PUT openapi/cart/goods/{position}": [400, "产品周期不能为空"],
    "PUT openapi/cart/goods/{position}/qty": [400, "Product quantity must be an integer between 1 and 1000"],
    "POST openapi/cart/products": [400, "Product ID is require"],
    "GET openapi/cart/products/{position}": [400, "Product does not exist"],
    "PUT openapi/cart/products/{position}": [400, "产品周期不能为空"],
    "PUT openapi/cart/products/{position}/qty": [400, "Product quantity must be an integer between 1 and 1000"],
    "POST openapi/cart/promo": [400, "Promo code is require"],
    "POST openapi/code": [400, "Captcha supported methods are required"],
    "GET openapi/downloads/{id}": [400, "Download file not found"],
    "PUT openapi/email_bind": [400, "The code field is required."],
    "POST openapi/funds": [400, "The payment field is required."],
    "POST openapi/hosts/renew/batch": [400, "未找到该产品"],
    "GET openapi/hosts/renew/batch": [400, "请选择产品"],
    "POST openapi/hosts/{id}/actions/upgrade": [400, "Please select an item"],
    "POST openapi/hosts/{id}/actions/upgrade/checkout": [400, "Please select a new product"],
    "PUT openapi/hosts/{id}/actions/upgrade/promo": [400, "未检测到优惠码"],
    "DELETE openapi/hosts/{id}/actions/upgrade/promo": [400, "Please select a new product"],
    "GET openapi/hosts/{id}/actions/upgradeconfig": [400, "产品未开启配置项升级"],
    "POST openapi/hosts/{id}/actions/upgradeconfig": [400, "产品未开启配置项升级"],
    "POST openapi/hosts/{id}/actions/upgradeconfig/checkout": [400, "产品未开启配置项升级"],
    "PUT openapi/hosts/{id}/actions/upgradeconfig/promo": [400, "Invalid offer code"],
    "DELETE openapi/hosts/{id}/actions/upgradeconfig/promo": [400, "产品未开启配置项升级"],
    "POST openapi/hosts/{id}/cancel": [400, "Type error"],
    "GET openapi/hosts/{id}/downloads/{download}": [400, "Download file not found"],
    "PUT openapi/hosts/{id}/module/bmc": [400, "ID错误"],
    "GET openapi/hosts/{id}/module/charts": [400, "type error"],
    "POST openapi/hosts/{id}/module/flow_packet_buy": [400, "未找到要订购的流量包产品"],
    "PUT openapi/hosts/{id}/module/hard_off": [406, "不支持的方法"],
    "PUT openapi/hosts/{id}/module/hard_reboot": [406, "不支持的方法"],
    "PUT openapi/hosts/{id}/module/ikvm": [400, "ID错误"],
    "PUT openapi/hosts/{id}/module/kvm": [400, "ID错误"],
    "PUT openapi/hosts/{id}/module/off": [406, "不支持的方法"],
    "PUT openapi/hosts/{id}/module/on": [406, "不支持的方法"],
    "PUT openapi/hosts/{id}/module/reboot": [406, "不支持的方法"],
    "PUT openapi/hosts/{id}/module/reinstall": [400, "Parameter error"],
    "POST openapi/hosts/{id}/module/reinstall_buy": [400, "illegal parameter"],
    "PUT openapi/hosts/{id}/module/repassword": [406, "不支持的方法"],
    "PUT openapi/hosts/{id}/module/rescue": [400, "Parameter error"],
    "GET openapi/hosts/{id}/module/status": [400, "Parameter error"],
    "PUT openapi/hosts/{id}/module/vnc": [406, "不支持的方法"],
    "PUT openapi/hosts/{id}/renew": [400, "请求错误"],
    "POST openapi/hosts/{id}/renew": [400, "周期错误"],
    "POST openapi/invoices/{id}/credit": [400, "The system does not support credit payment"],
    "POST openapi/login": [400, "illegal parameter"],
    "PUT openapi/login_notice": [400, "Incorrect verification code"],
    "PUT openapi/password": [400, "请求错误"],
    "POST openapi/pay": [400, "Payment item not found"],
    "PUT openapi/phone_bind": [400, "The phone code field is required."],
    "POST openapi/products/renew/batch": [400, "未找到该产品"],
    "GET openapi/products/renew/batch": [400, "请选择产品"],
    "GET openapi/products/{id}/actions/upgradeconfig": [400, "产品未开启配置项升级"],
    "POST openapi/products/{id}/actions/upgradeconfig": [400, "产品未开启配置项升级"],
    "POST openapi/products/{id}/actions/upgradeconfig/checkout": [400, "产品未开启配置项升级"],
    "PUT openapi/products/{id}/actions/upgradeconfig/promo": [400, "Invalid offer code"],
    "DELETE openapi/products/{id}/actions/upgradeconfig/promo": [400, "产品未开启配置项升级"],
    "PUT openapi/products/{id}/renew": [400, "请求错误"],
    "POST openapi/products/{id}/renew": [400, "周期错误"],
    "POST openapi/pwreset": [400, "illegal parameter"],
    "POST openapi/real_name_auth/company": [400, "实名认证已关闭"],
    "POST openapi/real_name_auth/person": [400, "实名认证已关闭"],
    "GET openapi/real_name_auth/status": [400, "FAIL MESSAGE"],
    "POST openapi/register": [400, "illegal parameter"],
    "POST openapi/second_verify": [400, "verification code must be filled"],
    "POST openapi/tickets": [400, "请选择工单部门"],
    "POST openapi/tickets/{id}/reply": [400, "请输入回复内容"],
};
const assert = require('node:assert/strict');
const keyOf = entry => entry.method.split('|')[0] + ' ' + entry.uri;
const get = (value, location) => location.split('.').reduce((current, key) => current?.[key], value);

function createContract(entry, seed, api) {
    const key = keyOf(entry);
    const refusal = REFUSALS[key];
    const contract = refusal
        ? {outcome: 'refusal', status: refusal[0], message: refusal[1], reason: 'Intentionally incomplete request; validates this endpoint rejection only'}
        : {outcome: 'success', status: 200};
    if (refusal && entry.uri.startsWith('openapi/affiliates')) contract.reason = 'Affiliate plan is disabled in this fixture';
    if (refusal && entry.uri === 'openapi/captcha') contract.reason = 'Captcha challenge is disabled in this fixture';
    if (refusal && /\/downloads(?:\/|$)/.test(entry.uri)) contract.reason = 'This fixture has no downloadable file for the requested ID';
    if (refusal && refusal[0] === 406) contract.reason = 'The seeded local host has no server driver for this operation';
    if (refusal && /upgradeconfig/.test(entry.uri)) contract.reason = 'The seeded product does not enable configuration upgrades or provide a promo';
    if (refusal && /real_name_auth/.test(entry.uri)) contract.reason = 'Real-name authentication is disabled and has no submitted record in this fixture';
    contract.params = {};
    const success = (params, checks, status = 200) => Object.assign(contract,
        {outcome: 'success', status, params, checks, message: undefined, reason: undefined});
    const equal = (location, expected) => ({location, expected});
    if (key === 'GET openapi/document') return {...contract, outcome: 'success', kind: 'html'};
    if (key === 'GET openapi/hosts/{id}/module/custom') {
        return {...contract, outcome: 'refusal', kind: 'text', text: 'illegal parameter', reason: 'Missing custom module key'};
    }
    const ids = {
        'openapi/invoices/{id}': seed.invoice_id,
        'openapi/invoices/{id}/fund': seed.invoice_id,
        'openapi/invoices/{id}/credit': seed.invoice_id,
        'openapi/invoices/{id}/status': seed.paid_invoice_id,
        'openapi/tickets/{id}': seed.ticket_thread_id,
        'openapi/tickets/{id}/reply': seed.ticket_thread_id,
        'openapi/news/{id}': seed.news_id,
        'openapi/knowledgebase/{id}': api.openapi_help_id,
        'openapi/message/{id}': api.message_id,
        'openapi/products/cates/{id}': 0,
    };
    contract.id = ids[entry.uri] ?? seed.host_id;
    if (key === 'POST openapi/login_api') success({account: api.account, password: api.password}, [{location: 'jwt', type: 'nonempty-string'}]);
    if (key === 'GET openapi/user') success({}, [equal('data.client.email', seed.email), equal('data.client.username', 'Sweep Client')]);
    if (key === 'POST openapi/user') success({qq: '12345678'}, [], 200);
    if (key === 'GET openapi/hosts') success({}, [{location: 'data.host', contains: {id: seed.host_id}}]);
    if (key === 'GET openapi/hosts/{id}') success({}, [equal('data.host.id', seed.host_id)]);
    if (key === 'GET openapi/products/{id}') success({}, [equal('data.product.host_id', seed.host_id), equal('data.product.pid', seed.product_id)]);
    if (key === 'GET openapi/log/login') success({}, [{location: 'data.log', type: 'array'}], '200');
    if (key === 'GET openapi/invoices/{id}') success({}, [equal('data.invoices.status', 'Unpaid'), equal('data.invoices.total', '12.34'), {location: 'data.invoices.invoice_items', type: 'nonempty-array'}]);
    if (key === 'GET openapi/invoices/{id}/status') success({}, [{location: 'data.hid', type: 'array'}], 1000);
    if (key === 'POST openapi/invoices/{id}/fund') success({use_credit: 0}, [equal('data.invoiceid', seed.invoice_id)]);
    if (key === 'DELETE openapi/invoices/{id}/fund') success({}, [equal('data.invoiceid', seed.invoice_id)]);
    if (key === 'GET openapi/tickets/{id}') success({}, [equal('data.ticket.id', String(seed.ticket_thread_id)), equal('data.ticket.title', 'Sweep ticket')]);
    if (key === 'GET openapi/news/{id}') success({}, [equal('data.id', seed.news_id), equal('data.title', 'Sweep news article')]);
    if (key === 'GET openapi/knowledgebase/{id}') success({}, [equal('data.id', api.openapi_help_id), equal('data.title', 'OpenAPI help article')]);
    if (key === 'PUT openapi/message/{id}' || key === 'DELETE openapi/message/{id}') success({}, []);
    if (key === 'GET openapi/goodsconfig') success({pid: seed.product_id, billingcycle: 'monthly'}, [{location: 'data', type: 'object'}]);
    if (key === 'GET openapi/productsconfig') success({product_id: seed.product_id}, [{location: 'data.first_group', type: 'nonempty-array'}]);
    if (key === 'POST openapi/products/total') success({product_id: seed.onetime_product_id, billingcycle: 'onetime', qty: 1}, [equal('data.total', 88)]);
    if (key === 'POST openapi/goods/total') success({pid: seed.onetime_product_id, billingcycle: 'onetime', qty: 1}, [{location: 'data', type: 'object'}]);
    if (key === 'GET openapi/funds') success({}, [equal('data.credit', '100.00')]);
    if (key === 'GET openapi/news') success({}, [{location: 'data.news', contains: {id: seed.news_id}}]);
    if (key === 'GET openapi/knowledgebase') success({}, [{location: 'data.knowledgebase', contains: {id: api.openapi_help_id}}]);
    if (key === 'GET openapi/tickets') success({}, [{location: 'data.list', contains: {id: String(seed.ticket_thread_id)}}]);
    if (key === 'POST openapi/invoices/combines') Object.assign(contract, {params: {ids: [api.combine_invoice_id]}, checks: [{location: 'data.id', type: 'positive-integer'}]});
    return contract;
}

function validateResponse(entry, contract, response, {anonymous = false} = {}) {
    const problems = [];
    const fail = message => problems.push(message);
    if (!Number.isInteger(response.status) || response.status < 200 || response.status >= 300) {
        fail('Unexpected HTTP status ' + response.status);
    }
    if (anonymous) {
        // Legacy authentication returns business 405 at HTTP 200; only this explicit
        // anonymous check accepts authentication refusals.
        if (response.status === 401 || response.status === 403) return [];
        if (response.status === 200 && response.json && [401, 403, 405].includes(response.json.status)) return [];
        return ['Protected endpoint did not reject the anonymous caller'];
    }
    if (response.json && [401, 403, 405].includes(Number(response.json.status))) {
        fail('Authenticated request was rejected by authentication: ' + response.json.status);
    }
    if (contract.kind === 'html') {
        if (!/text\/html/i.test(response.contentType) || !/<html[\s>]|<!doctype\s+html/i.test(response.text)) fail('Expected the API documentation HTML');
    } else if (contract.kind === 'text') {
        if (response.text.trim() !== contract.text) fail('Unexpected plain-text refusal: ' + response.text.slice(0, 100));
    } else {
        if (!response.json || Array.isArray(response.json) || typeof response.json !== 'object') fail('Expected a JSON object');
        else if (!Number.isInteger(response.json.status) && !(typeof contract.status === 'string'
            && /^\d+$/.test(contract.status) && response.json.status === contract.status)) fail('Missing or invalid business status');
        else if (response.json.status !== contract.status) fail(`Expected business ${contract.status}, received ${response.json.status}`);
        if (contract.message !== undefined && response.json?.msg !== contract.message) fail('Unexpected refusal message: ' + JSON.stringify(response.json?.msg));
        if (contract.outcome === 'refusal' && !contract.message) fail('Refusal contracts require an exact message');
        for (const check of contract.checks || []) {
            try {
                const actual = get(response.json, check.location);
                if (Object.hasOwn(check, 'expected')) assert.deepEqual(actual, check.expected);
                if (check.type === 'array') assert.ok(Array.isArray(actual));
                if (check.type === 'nonempty-array') assert.ok(Array.isArray(actual) && actual.length > 0);
                if (check.type === 'object') assert.ok(actual && typeof actual === 'object' && !Array.isArray(actual));
                if (check.type === 'nonempty-string') assert.ok(typeof actual === 'string' && actual.length > 0);
                if (check.type === 'positive-integer') assert.ok(Number.isInteger(actual) && actual > 0);
                if (check.contains) assert.ok(Array.isArray(actual) && actual.some(row => Object.entries(check.contains).every(([key, value]) => row[key] === value)));
            } catch { fail('Response data mismatch at ' + check.location); }
        }
    }
    return problems;
}

async function runRouteCases(routes, contractFor, call) {
    const results = [];
    for (const entry of routes) {
        const contract = contractFor(entry);
        const response = await call(entry, contract, false);
        const record = {route: entry.uri, method: entry.method, guarded: entry.guarded,
            outcome: contract.outcome, status: response.status, business: response.json?.status ?? null,
            message: response.json?.msg ?? null, checks: contract.checks || [],
            problems: validateResponse(entry, contract, response)};
        record.evidence = (contract.checks || []).map(check => ({location: check.location,
            value: check.location === 'jwt' ? Boolean(get(response.json, check.location)) : get(response.json, check.location)}));
        if (contract.reason) record.reason = contract.reason;
        if (entry.guarded) {
            const refused = await call(entry, contract, true);
            record.withoutToken = {status: refused.status, business: refused.json?.status ?? null};
            record.problems.push(...validateResponse(entry, contract, refused, {anonymous: true}));
        }
        results.push(record);
    }
    return results;
}

function summarize(results, runtimeIssues = []) {
    const failed = results.filter(row => row.problems.length);
    return {status: failed.length || runtimeIssues.length ? 'Fail' : 'Pass', routes: results.length,
        passed: results.length - failed.length, failed: failed.map(row => row.method + ' ' + row.route),
        success: results.filter(row => !row.problems.length && row.outcome === 'success').length,
        refusal: results.filter(row => !row.problems.length && row.outcome === 'refusal').length,
        runtime_issue_count: runtimeIssues.length};
}
module.exports = {createContract, validateResponse, runRouteCases, summarize, keyOf};
