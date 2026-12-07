const assert = require('node:assert/strict');
const {test} = require('node:test');
const {roundTrip, assertSuccess} = require('./support/admin-write-contract.cjs');

function fixture(fault) {
    let row;
    const existing = {id: 10, name: 'unrelated'};
    const resource = {name: 'fixture', markerKey: 'name', create: ['POST', '/create'],
        list: ['GET', '/list'], rows: json => json.data, read: id => ['GET', `/read/${id}`],
        readRow: json => json.data, update: id => ['POST', `/update/${id}`], remove: id => ['DELETE', `/delete/${id}`],
        created: {name: 'created'}, updated: {name: 'updated'}};
    const call = async ([, url]) => {
        let json = {status: 200};
        if (url === '/create') {
            if (fault === 'create400' || fault === 'create406') json.status = Number(fault.slice(6));
            else if (fault !== 'createNoop') row = {id: 20, name: 'created'};
        } else if (url === '/list') json.data = [existing, ...(row ? [row] : [])];
        else if (url.startsWith('/read/')) json.data = fault === 'wrongId' ? existing : row;
        else if (url.startsWith('/update/')) {
            if (fault === 'update406') json.status = 406;
            else if (fault !== 'updateNoop') row.name = 'updated';
        } else if (url.startsWith('/delete/')) {
            if (fault === 'delete400') json.status = 400;
            else if (fault !== 'deleteNoop') row = undefined;
        }
        return {status: 200, json};
    };
    return {call, resource};
}

test('full create/read/update/delete succeeds with an unrelated row first', async () => {
    const {call, resource} = fixture();
    const record = {steps: {}};
    await roundTrip(call, resource, record);
    assert.equal(record.id, 20);
    assert.ok(record.steps.removedList);
});

for (const fault of ['create400', 'create406', 'createNoop', 'wrongId', 'update406', 'updateNoop', 'delete400', 'deleteNoop']) {
    test(`${fault} cannot become a green CRUD result`, async () => {
        const {call, resource} = fixture(fault);
        await assert.rejects(roundTrip(call, resource, {steps: {}}));
    });
}

test('business success and HTTP success are both required', () => {
    assert.throws(() => assertSuccess({status: 500, json: {status: 200}}, 'read'));
    assert.throws(() => assertSuccess({status: 200, json: {status: 405}}, 'read'));
    assert.throws(() => assertSuccess({status: 200, json: null}, 'read'));
    assertSuccess({status: 201, json: {status: 201}}, 'create', [201], [201]);
});
