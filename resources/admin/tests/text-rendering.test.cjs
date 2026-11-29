const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const test = require('node:test');
const {compile, parseComponent} = require('vue-template-compiler');

test('admin records and labels compile without HTML insertion', () => {
    const filenames = [
        'Promotion_plan', 'WithdrawalAudit', 'HomePage', 'SystemLog', 'AutomaticTaskLog',
        'ApiLog', 'Log', 'BillDetail', 'JournalManagement', 'BalanceDetails1', 'ConfigurableOption', 'ContractsSetting',
    ];
    for (const filename of filenames) {
        const source = fs.readFileSync(path.resolve(__dirname, `../src/views/${filename}.vue`), 'utf8');
        const parsed = parseComponent(source);
        const {errors, render, staticRenderFns} = compile(parsed.template.content);
        assert.deepEqual(errors, [], filename);
        assert.doesNotMatch([render, ...staticRenderFns].join('\n'), /\b(?:innerHTML|outerHTML)\b/, filename);
        assert.doesNotMatch(parsed.script.content, /domProps\s*:\s*\{\s*(?:innerHTML|outerHTML)\b/, filename);
    }
});
