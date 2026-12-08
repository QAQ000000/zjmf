const assert = require('node:assert/strict');
const {mkdir} = require('node:fs/promises');
const path = require('node:path');

const endpoint = 'POST batch_edit_product';
const fieldKeys = ['allow_qty', 'hidden', 'is_truename', 'is_bind_phone', 'clientscount', 'clientscount_rule', 'cancel_control', 'catalog_publication'];
const product = (id, gid, name) => ({
    id, gid, name, type: 'other', type_zh: 'Fixture product type', pay_type: '周期付费',
    auto_setup: 'payment', hidden: 0, stock_control: 0, qty: 5, count: 0, count_active: 0, zjmf_api_id: 0,
});
const products = [product(11, 11, 'Alpha fixture product'), product(12, 11, 'Beta fixture product'),
    product(13, 12, 'Gamma fixture product'), product(21, 21, 'Delta fixture product')];

function productTree(keywords = '') {
    const firstGroups = [
        {id: 1, name: 'Fixture primary one', groups: [
            {id: 11, gid: 1, name: 'Fixture group one'}, {id: 12, gid: 1, name: 'Fixture group two'},
        ]},
        {id: 2, name: 'Fixture primary two', groups: [
            {id: 21, gid: 2, name: 'Fixture group three'}, {id: 22, gid: 2, name: 'Fixture empty group'},
        ]},
    ];
    return firstGroups.map(first => ({...first, groups: first.groups.map(group => ({
        ...group, products: products.filter(row => row.gid === group.id && row.name.includes(keywords)),
    })).filter(group => !keywords || group.products.length)})).filter(first => !keywords || first.groups.length);
}

const control = (page, action) => page.locator('[data-action="batch-' + action + '"]');
const checkbox = (page, row) => page.locator('[data-batch-row="' + row + '"]');
const field = (page, key) => page.locator('.product-batch-dialog [data-batch-field="' + key + '"]');

async function selectedIds(page) {
    return page.locator('[data-batch-row^="product-"] input[type="checkbox"]:checked').evaluateAll(inputs =>
        inputs.map(input => Number(input.closest('[data-batch-row]').dataset.batchRow.slice(8))).sort((a, b) => a - b));
}

async function assertSelection(page, ids) {
    const sorted = [...ids].sort((a, b) => a - b);
    await page.waitForFunction(expected => {
        const selected = [...document.querySelectorAll('[data-batch-row^="product-"] input:checked')]
            .map(input => Number(input.closest('[data-batch-row]').dataset.batchRow.slice(8))).sort((a, b) => a - b);
        return JSON.stringify(selected) === JSON.stringify(expected);
    }, sorted);
    assert.deepEqual(await selectedIds(page), sorted);
}

async function selectValue(page, key, value) {
    await page.locator('.el-select-dropdown:visible').waitFor({state: 'hidden'});
    await field(page, key).locator('.product-batch-value input').click();
    await page.locator('.el-select-dropdown [data-batch-value="' + value + '"]:visible').click();
    await page.locator('.el-select-dropdown:visible').waitFor({state: 'hidden'});
}

async function exercise({site, pageFor}) {
    let saveAttempts = 0;
    let releaseSave;
    const pendingSave = new Promise(resolve => { releaseSave = resolve; });
    const flow = 'actions-product-batch';
    const page = await pageFor(flow, true, {fixtures: {
        'GET product_list_page': ({query}) => ({status: 200, data: productTree(query.keywords || '')}),
        [endpoint]: async () => {
            if (++saveAttempts === 1) {
                return {status: 400, msg: 'Fixture batch rejected', data: {invalid_products: [
                    {id: 12, name: 'Beta fixture product', reason: 'Fixture upstream control'},
                ]}};
            }
            await pendingSave;
            return {status: 200, msg: 'Fixture batch saved', data: {selected_count: 2, updated_count: 2}};
        },
        'POST update_productsort': () => ({status: 200, msg: 'Fixture product moved'}),
    }});
    const calls = () => site.calls.filter(call => call.flow === flow);
    const saves = () => calls().filter(call => call.endpoint === endpoint);
    try {
        await page.goto(site.url + '#/product-server');
        await page.getByText('Alpha fixture product', {exact: true}).waitFor();
        assert.ok(await control(page, 'open').isDisabled());
        const columns = await page.locator('.productserver_sTable .el-table__header th').evaluateAll(headers =>
            headers.map(header => header.className));
        assert.match(columns[0], /product-batch-selection/, 'selection precedes the existing drag column');
        assert.ok(await page.locator('.productserver_sTable .el-table__body tr')
            .filter({has: checkbox(page, 'product-11')}).locator('.el-icon-rank').count());

        await checkbox(page, 'first-1').click();
        await assertSelection(page, [11, 12, 13]);
        assert.ok(await page.locator('[data-batch-header] .is-indeterminate').count(),
            'partial header state: ' + await page.locator('.productserver_sTable .el-table__header th').first().innerHTML());
        await checkbox(page, 'product-11').click();
        await assertSelection(page, [12, 13]);
        assert.ok(await checkbox(page, 'group-11').locator('.is-indeterminate').count());
        assert.ok(await checkbox(page, 'first-1').locator('.is-indeterminate').count());

        const groupRow = page.locator('.productserver_sTable .el-table__body tr')
            .filter({has: checkbox(page, 'group-11')});
        await groupRow.locator('.el-table__expand-icon').click();
        await page.getByText('Alpha fixture product', {exact: true}).waitFor({state: 'hidden'});
        await checkbox(page, 'group-11').click();
        await assertSelection(page, [11, 12, 13]);
        await control(page, 'clear').click();
        await assertSelection(page, []);
        await control(page, 'select-all').click();
        await assertSelection(page, [11, 12, 13, 21]);
        assert.ok(await page.locator('[data-batch-header] input').isChecked());
        await page.locator('[data-batch-header]').click();
        await assertSelection(page, []);
        await page.locator('[data-batch-header]').click();
        await assertSelection(page, [11, 12, 13, 21]);
        await control(page, 'invert').click();
        await assertSelection(page, []);
        await control(page, 'invert').click();
        await assertSelection(page, [11, 12, 13, 21]);
        assert.ok(await checkbox(page, 'group-22').locator('input').isDisabled(), 'empty groups have no selectable product');

        const search = page.locator('.productserver_header input').first();
        await search.fill('Alpha');
        assert.ok(await control(page, 'select-all').isDisabled(), 'debounced search immediately disables stale selection');
        await page.getByText('Beta fixture product', {exact: true}).waitFor({state: 'detached'});
        await assertSelection(page, []);
        await control(page, 'select-all').click();
        await assertSelection(page, [11]);
        await search.fill('');
        await page.getByText('Beta fixture product', {exact: true}).waitFor();
        await assertSelection(page, []);
        assert.equal(calls().filter(call => /^POST update_(firstgroup|group|product)sort$/.test(call.endpoint)).length, 0,
            'selection and expansion must never start sorting');

        await checkbox(page, 'group-11').click();
        await assertSelection(page, [11, 12]);
        await control(page, 'open').click();
        const dialog = page.locator('.product-batch-dialog');
        await dialog.waitFor();
        assert.equal(await dialog.locator('[data-batch-field]').count(), fieldKeys.length);
        assert.ok(await control(page, 'submit').isDisabled());
        for (const key of fieldKeys) {
            assert.equal(await field(page, key).locator('.product-batch-enable input').isChecked(), false, key);
            assert.ok(await field(page, key).locator('.product-batch-value input').isDisabled(), key);
        }
        for (const key of ['hidden', 'is_bind_phone', 'clientscount']) {
            await field(page, key).locator('.product-batch-enable').click();
        }
        await selectValue(page, 'hidden', 0);
        await selectValue(page, 'is_bind_phone', 0);
        const maximum = field(page, 'clientscount').locator('.product-batch-value input');
        await maximum.fill('0');
        await maximum.press('Tab');
        assert.equal(await maximum.inputValue(), '0');
        if (process.env.ZJMF_BATCH_SCREENSHOT_DIR) {
            await mkdir(process.env.ZJMF_BATCH_SCREENSHOT_DIR, {recursive: true});
            await page.screenshot({path: path.join(process.env.ZJMF_BATCH_SCREENSHOT_DIR, 'product-batch-dialog.png'), fullPage: true});
        }

        const failed = page.waitForResponse(response => new URL(response.url()).pathname.endsWith('/batch_edit_product'));
        await control(page, 'submit').click();
        await failed;
        await dialog.getByText('Fixture upstream control', {exact: false}).waitFor();
        await assertSelection(page, [11, 12]);
        const changes = {hidden: 0, is_bind_phone: 0, clientscount: 0};
        assert.deepEqual(saves()[0].body, {ids: [11, 12], changes});
        assert.equal(await maximum.inputValue(), '0');
        for (const key of Object.keys(changes)) assert.ok(await field(page, key).locator('.product-batch-enable input').isChecked());

        const pending = page.waitForRequest(request => new URL(request.url()).pathname.endsWith('/batch_edit_product'));
        await control(page, 'submit').click();
        await pending;
        assert.ok(await control(page, 'submit').isDisabled());
        assert.ok(await control(page, 'cancel').isDisabled());
        assert.ok(await search.isDisabled());
        assert.ok(await field(page, 'hidden').locator('.product-batch-enable input').isDisabled());
        await control(page, 'submit').evaluate(button => { button.click(); button.click(); });
        await page.keyboard.press('Escape');
        assert.ok(await dialog.isVisible(), 'the pending request cannot be dismissed');
        assert.equal(saves().length, 2, 'a pending save cannot be submitted twice');
        assert.deepEqual(saves()[1].body, {ids: [11, 12], changes});

        const loadedBefore = calls().filter(call => call.endpoint === 'GET product_list_page').length;
        releaseSave();
        await dialog.waitFor({state: 'hidden'});
        await page.waitForFunction(() => !document.querySelector('.productserver [data-action="batch-open"]:not(:disabled)'));
        await assertSelection(page, []);
        assert.ok(await control(page, 'open').isDisabled());
        assert.equal(calls().filter(call => call.endpoint === 'GET product_list_page').length, loadedBefore + 1);
        assert.ok(await page.getByText('Alpha fixture product', {exact: true}).isVisible());
        await control(page, 'select-all').click();
        await control(page, 'open').click();
        await dialog.waitFor();
        assert.ok(await control(page, 'submit').isDisabled(), 'new batches start with no enabled changes');
        await control(page, 'cancel').click();

        // Drive Sortable with the actual pointer after checking several products.
        // The new checkbox column must not change oldIndex/newIndex or the old sort payload.
        const tableRows = page.locator('.productserver_sTable .el-table__body tr');
        const alpha = tableRows.filter({has: checkbox(page, 'product-11')});
        const beta = tableRows.filter({has: checkbox(page, 'product-12')});
        const handle = alpha.locator('.el-icon-rank');
        await handle.hover();
        const start = await handle.boundingBox();
        const destination = await beta.boundingBox();
        assert.ok(start && destination);
        const sorted = page.waitForResponse(response => new URL(response.url()).pathname.endsWith('/update_productsort'));
        const listsBeforeSort = calls().filter(call => call.endpoint === 'GET product_list_page').length;
        await page.mouse.move(start.x + start.width / 2, start.y + start.height / 2);
        await page.mouse.down();
        await page.mouse.move(start.x + start.width / 2 + 5, start.y + start.height / 2 + 5, {steps: 5});
        await page.mouse.move(start.x + start.width / 2, destination.y + destination.height - 3, {steps: 15});
        await page.mouse.up();
        await sorted;
        const sortCalls = calls().filter(call => call.endpoint === 'POST update_productsort');
        assert.equal(sortCalls.length, 1);
        assert.deepEqual(Object.fromEntries(Object.entries(sortCalls[0].body).map(([key, value]) => [key, Number(value)])),
            {pid: 11, gid: 11, pre_pid: 12, current_gid: 11});
        await assertSelection(page, []);
        assert.equal(calls().filter(call => call.endpoint === 'GET product_list_page').length, listsBeforeSort + 1);
    } finally {
        releaseSave();
        await page.close();
    }
}

module.exports = {exercise};
