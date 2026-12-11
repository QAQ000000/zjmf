const assert = require('node:assert/strict');
const {readFileSync} = require('node:fs');
const {join} = require('node:path');
const {test} = require('node:test');
const {runInNewContext} = require('node:vm');

test('supplier import submits the entered price percentage and resets to 100 on close', async () => {
    const source = readFileSync(join(__dirname, '../src/factories/supplier-product-import.js'), 'utf8');
    const factory = runInNewContext('(' + source.replace('export default ', '') + ')', {FormData});
    const submitted = [];
    const module = {exports: {}};
    factory(module, module.exports, id => {
        assert.equal(id, '0085');
        return {
            async b(payload) {
                submitted.push(payload);
                return {data: {status: 200}};
            },
            g: () => assert.fail('Import submission must use the selected groups'),
            k: () => assert.fail('Import submission must use the selected products'),
        };
    });

    const options = module.exports;
    const page = {
        $route: {query: {}},
        $lang: {},
        $refs: {importForm: {clearValidate() {}}},
        $message: {success() {}, error: assert.fail},
        $eventBus: {$emit() {}},
    };
    Object.assign(page, options.data.call(page));
    for (const [name, method] of Object.entries(options.methods)) page[name] = method.bind(page);
    assert.equal(page.formData.percentage, 100);

    page.commodityList = [{products: [{id: 81, name: 'Imported product'}, {id: 82, name: 'Other product'}]}];
    Object.assign(page.formData, {grouping: 7, upperReaches: 3, commodity: [81], classification: 4});
    await page.submitForm();
    page.formData.percentage = 125;
    await page.submitForm('1.25');

    const expected = {
        gid: '7',
        ptype: '4',
        zjmf_finance_api_id: '3',
        upstream_price_type: 'percent',
        'productnames[81]': 'Imported product',
    };
    assert.deepEqual(submitted.map(payload => Object.fromEntries(payload)), [
        {...expected, upstream_price_value: '100'},
        {...expected, upstream_price_value: '125', rate: '1.25'},
    ]);
    assert.equal(page.btnLoading, false);
    page.close();
    assert.equal(page.formData.percentage, 100);
});
