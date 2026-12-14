const assert = require('node:assert/strict');

const client = {id: 27, username: 'Fixture customer', email: 'customer@example.test', companyname: 'Fixture customer company'};

function ok(data) {
    return {status: 200, data};
}

function oneCall(site, endpoint, start) {
    const calls = site.calls.slice(start).filter(call => call.endpoint === endpoint);
    assert.equal(calls.length, 1, endpoint);
    return calls[0];
}

module.exports = {client, ok, oneCall};
