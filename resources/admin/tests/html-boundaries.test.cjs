const assert = require('node:assert/strict');
const {readSource} = require('../tools/source-files.cjs');
const fs = require('node:fs');
const path = require('node:path');
const test = require('node:test');
const {parseExpression} = require('@babel/parser');
const {parseComponent} = require('vue-template-compiler');

const sourceRoot = path.join(__dirname, '../src');

test('admin templates use the appropriate sanitizer at every raw HTML boundary', () => {
    const unchecked = [];
    for (const file of fs.readdirSync(sourceRoot, {recursive: true}).filter(file => file.endsWith('.vue'))) {
        const {template, customBlocks} = parseComponent(readSource(path.join(sourceRoot, file)));
        for (const block of [template, ...customBlocks.filter(block => block.type === 'legacy-template')]) {
            for (const match of (block?.content ?? '').matchAll(/\bv-html\s*=\s*(["'])(.*?)\1/gs)) {
                const expression = parseExpression(match[2]);
                if (expression.type !== 'CallExpression' || expression.callee.type !== 'Identifier' ||
                    !/^\$safe(?:Html|IconHtml|EditorHtml)$/.test(expression.callee.name)) {
                    unchecked.push(`${file} ${match[2]}`);
                }
            }
        }
    }
    assert.deepEqual(unchecked, []);
});

test('editor hydration and upstream confirmation dialogs avoid direct HTML parsing', () => {
    const files = [
        'views/AddNews.vue',
        'views/AddHelp.vue',
        'views/AddContract.vue',
        'views/SmsTemplateIndex.vue',
        'views/SystemMessage.vue',
        'components/ConfigureEdit~commodityList~31ecd969/d1c8.vue',
        'components/EditProduct~ca2dc83e/de58.vue',
    ];
    for (const file of files) {
        const source = readSource(path.join(sourceRoot, file));
        assert.doesNotMatch(source, /\b(?:innerHTML|dangerouslyUseHTMLString)\b/, file);
    }
});
