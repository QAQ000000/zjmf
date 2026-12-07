const assert = require('node:assert/strict');

function assertSuccess(response, label, business = [200], http = [200]) {
    assert.ok(http.includes(response.status), `${label}: HTTP ${response.status}`);
    assert.ok(response.json && typeof response.json === 'object', `${label}: missing JSON response`);
    assert.ok(business.includes(Number(response.json.status)),
        `${label}: business ${response.json.status}: ${response.json.msg || ''}`);
    return response.json;
}

function assertFields(row, expected, label) {
    assert.ok(row && typeof row === 'object', `${label}: missing row`);
    for (const [field, value] of Object.entries(expected)) {
        assert.equal(typeof value === 'number' ? Number(row[field]) : row[field], value, `${label}: ${field}`);
    }
}

async function roundTrip(call, resource, record) {
    const run = async (step, request, business, http) => {
        const response = await call(request);
        record.steps[step] = response;
        return assertSuccess(response, `${resource.name} ${step}`, business, http);
    };
    await resource.before?.(call);
    const initial = await run('beforeList', resource.list);
    const idKey = resource.idKey || 'id';
    const rowsOf = json => {
        const rows = resource.rows(json);
        assert.ok(Array.isArray(rows), `${resource.name}: list rows must be an array`);
        return rows;
    };
    const markerKey = resource.markerKey;
    const marker = resource.created[markerKey];
    assert.equal(rowsOf(initial).filter(row => row[markerKey] === marker).length, 0, 'marker must be unique before create');
    await run('create', resource.create, resource.createBusiness || [200], resource.createHttp || [200]);
    const createdList = await run('createdList', resource.list);
    const matches = rowsOf(createdList).filter(row => row[markerKey] === marker);
    assert.equal(matches.length, 1, `${resource.name}: created marker must identify exactly one row`);
    const id = Number(matches[0][idKey]);
    assert.ok(Number.isSafeInteger(id) && id > 0, `${resource.name}: invalid created id`);
    record.id = id;
    assertFields(matches[0], resource.created, `${resource.name} created list`);
    const verifyRead = async (step, expected) => {
        const json = await run(step, resource.read(id));
        const row = resource.readRow(json, id);
        assertFields(row, {id, ...expected}, `${resource.name} ${step}`);
        await resource.verifyRead?.(json, step, id);
    };
    await verifyRead('read', resource.created);
    await run('update', resource.update(id), resource.updateBusiness || [200]);
    await verifyRead('afterUpdate', resource.updated);
    const updatedList = await run('updatedList', resource.list);
    const updatedRows = rowsOf(updatedList).filter(row => Number(row[idKey]) === id);
    assert.equal(updatedRows.length, 1, `${resource.name}: updated row must retain its identity`);
    assertFields(updatedRows[0], resource.updated, `${resource.name} updated list`);
    await resource.afterUpdate?.(call, id, record);
    await run('remove', resource.remove(id));
    const removedList = await run('removedList', resource.list);
    assert.equal(rowsOf(removedList).filter(row => Number(row[idKey]) === id
        || row[markerKey] === marker || row[markerKey] === resource.updated[markerKey]).length, 0,
    `${resource.name}: deleted row must disappear`);
    await resource.afterDelete?.(call, id);
}

module.exports = {assertSuccess, assertFields, roundTrip};
