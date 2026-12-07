const SUCCESS = [200, '200', 'success', 'ok'];
const POOL_MESSAGE = '请配置有效的 HTTPS 资源池地址并重新保存账号';
// Exact refusal contracts for fixture accounts without an external resource pool.
const POOL_REQUESTS = {
    '/order-management-list': ['GET order', 'GET ordersearchpage'],
    '/refund-detail': ['GET refundDetail'], '/aftersale-detail': ['GET afterSaleDetail'],
    '/business-management': ['GET host'], '/resourcePool-taskQueue': ['GET runmaplists'],
    '/resourcePool-workOrder': ['GET tickets'], '/statistical-information': ['GET baseinfo', 'GET consumption'],
    '/commodity-management': ['GET products'], '/ssistant-audit': ['GET inspectionlists'],
    '/assist-detail': ['GET inspectiondetail'], '/resource-pool-shop': ['POST token'],
    '/resourcePool-logs': ['GET agentLogs'],
};
function expectedRefusals(route) {
    return (POOL_REQUESTS[route] || []).map(request => {
        const [method, action] = request.split(' ');
        return {method, path: '/admin/agent/' + action, http: 200, business: 400, message: POOL_MESSAGE};
    });
}
function refusalsComplete(route, actual) {
    const expected = expectedRefusals(route);
    return actual.length === expected.length && expected.every(contract =>
        actual.filter(record => Object.entries(contract).every(([key, value]) => record[key] === value)).length === 1);
}

// Enumerate what the compiled router actually ships, including extension routes.
function sweepRoutes(routes) {
    const seen = new Set();
    return routes.filter(route => route.fullPath && !seen.has(route.fullPath) && seen.add(route.fullPath));
}
function routeQuery(route, seed) {
    if (route === '/customer-view' || route.startsWith('/customer-view/')) {
        return new URLSearchParams({id: String(seed.client_id),
            ...(route === '/customer-view/product-innerpage' ? {hid: String(seed.host_id)} : {})}).toString();
    }
    const map = {
        '/order-detail': {id: seed.order_id}, '/bill-detail': {id: seed.invoice_id, uid: seed.client_id},
        '/support-ticket-detail': {id: seed.ticket_id}, '/add-support-ticket': {tid: seed.ticket_thread_id},
        '/edit-product': {id: seed.product_id}, '/configure-edit': {id: seed.upstream_id, type: 'manual', name: 'Sweep manual upstream'},
        '/add-product-group': {id: seed.product_group_id},
        '/edit-configurable-option1': {prePage: 'product-server', groupId: seed.product_group_id, pid: seed.product_id},
        '/balance-details1': {id: seed.client_id}, '/assist-detail': {id: seed.order_id},
        '/email-log-detail1': {id: seed.email_log_id}, '/senior-config': {id: seed.product_id},
        '/email-edit': {id: seed.email_template_id, type: 'product'}, '/dcim-view': {id: seed.dcim_server_id},
    };
    return new URLSearchParams(map[route] || {}).toString();
}
function responseProblem(record) {
    if (record.http >= 400) return 'HTTP ' + record.http;
    if (Object.hasOwn(record, 'business') && !SUCCESS.includes(record.business)) return 'business ' + record.business;
    return null;
}
function routeExpectation(entry) {
    if (entry.fullPath === '/system-updata') return {path: '/home-page',
        kind: 'guard-redirect', reason: 'A direct URL has no lastVersion route param; the update view redirects home'};
    if (POOL_REQUESTS[entry.fullPath]) return {path: entry.fullPath,
        kind: 'configured-refusal', reason: 'No external resource-pool account is configured in the isolated fixture'};
    if (entry.fullPath === '/resource-pool') return {path: entry.fullPath,
        kind: 'unsupported-view', reason: 'The source has no resource-party or agent admission-review backend'};
    return {path: entry.redirect ? new URL(entry.redirect, 'http://router' + entry.fullPath).pathname : entry.fullPath,
        kind: entry.redirect ? 'router-redirect' : 'target-view'};
}
function isExpectedRefusal(route, record) {
    return expectedRefusals(route).some(contract => Object.entries(contract).every(([key, value]) => record[key] === value));
}
function renderedTarget(state, expectedPath, allowEmpty = false) {
    return state.path === expectedPath && state.mounted && (state.textLength > 0 || allowEmpty);
}
function observeRequests(page) {
    const active = new Set();
    let lastActivity = Date.now();
    const started = request => {active.add(request); lastActivity = Date.now();};
    const finished = request => {active.delete(request); lastActivity = Date.now();};
    page.on('request', started);
    page.on('requestfinished', finished);
    page.on('requestfailed', finished);
    return {
        async settle() {
            const deadline = Date.now() + 8000;
            while (active.size || Date.now() - lastActivity < 500) {
                if (Date.now() >= deadline) throw new Error('Target requests did not settle within 8 seconds');
                await new Promise(resolve => setTimeout(resolve, 25));
            }
        },
        close() {
            page.off('request', started);
            page.off('requestfinished', finished);
            page.off('requestfailed', finished);
        },
    };
}
async function waitForTargetPage(page, requests, expectedPath, allowEmpty = false) {
    await page.waitForFunction(({expectedPath, allowEmpty}) => {
        const current = document.querySelector('#app')?.__vue__?.$router?.currentRoute;
        const instance = current?.matched?.at(-1)?.instances?.default;
        return current?.path === expectedPath && instance && !instance._isDestroyed
            && instance.$el?.isConnected && (allowEmpty || (instance.$el.textContent || '').trim().length > 0);
    }, {expectedPath, allowEmpty}, {timeout: 10000});
    // created() requests begin as the new view mounts, after an out-in idle interval.
    // Keep response/error listeners installed through their completion as well.
    // Playwright's load-state flag can remain satisfied across hash navigation.
    await requests.settle();
}
module.exports = {sweepRoutes, routeQuery, routeExpectation, responseProblem, expectedRefusals, refusalsComplete, isExpectedRefusal, renderedTarget, observeRequests, waitForTargetPage};
