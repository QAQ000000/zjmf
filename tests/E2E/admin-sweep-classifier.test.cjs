// The sweep tolerates exactly one uncaught-rejection identity: the RouteCancel Error that
// request.js raises when the route guard cancels in-flight requests. Everything else must
// stay a hard failure, so these classifiers are pinned by tests rather than left implicit.
const assert = require('node:assert/strict');
const {test} = require('node:test');
const {isRouteCancelError, isRouteCancelConsole, isUpstreamMissing} = require('./admin-sweep.cjs');

const routeCancel = () => {
    const error = new Error('RouteCancel: 路由跳转取消请求');
    error.name = 'RouteCancel';
    return error;
};

test('only the exact RouteCancel identity is tolerated as a route-leave cancellation', () => {
    assert.equal(isRouteCancelError(routeCancel()), true);

    // A minified single-letter rejection used to be guessed at; it must not pass any more.
    const minified = new Error('r');
    assert.equal(isRouteCancelError(minified), false);

    // Same message, but the name was lost: still a failure.
    const unnamed = new Error('RouteCancel: 路由跳转取消请求');
    assert.equal(isRouteCancelError(unnamed), false);

    // Right name, wrong message: the tagger changed and we must notice.
    const wrongMessage = new Error('something else');
    wrongMessage.name = 'RouteCancel';
    assert.equal(isRouteCancelError(wrongMessage), false);

    // A page raising its own RouteCancel-looking error must not be excused.
    const impostor = new Error('RouteCancel: 路由跳转取消请求');
    impostor.name = 'TypeError';
    assert.equal(isRouteCancelError(impostor), false);

    assert.equal(isRouteCancelError({}), false);
    assert.equal(isRouteCancelError(null), false);
});

test('the console mirror of an uncaught RouteCancel is tolerated, other console errors are not', () => {
    assert.equal(isRouteCancelConsole('RouteCancel: RouteCancel: 路由跳转取消请求\n    at ...'), true);
    assert.equal(isRouteCancelConsole('Uncaught TypeError: x is undefined'), false);
    assert.equal(isRouteCancelConsole('r'), false);
    assert.equal(isRouteCancelConsole('Failed to load resource: the server responded with a status of 500'), false);
});

test('only endpoints commented as missing in the upstream source are exempt from 404', () => {
    assert.equal(isUpstreamMissing('/admin/dcimauth'), true);
    assert.equal(isUpstreamMissing('/admin/dcimauth/disabled'), true);
    assert.equal(isUpstreamMissing('/admin/interflow/keywordList'), true);
    assert.equal(isUpstreamMissing('/admin/dcifoo'), false);
    assert.equal(isUpstreamMissing('/admin/invoice/search_page'), false);
    assert.equal(isUpstreamMissing('/admin/user_invoice'), false);
});
