const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const test = require('node:test');
const os = require('node:os');
const {inspectBaseline, selectBaseline} = require('../tools/baseline.cjs');
const {compileStylesheet, parseStyleSource, recoverStylesheet, writeStyleSource} = require('../tools/styles.cjs');

test('external layout styles preserve source order and scoped compilation', context => {
    const dir = fs.mkdtempSync(path.join(os.tmpdir(), 'zjmf-layout-style-'));
    context.after(() => fs.rmSync(dir, {recursive: true, force: true}));
    fs.writeFileSync(path.join(dir, 'top.css'), '.top { color: red; }\n');
    const scope = 'data-v-12345678';
    const inline = '<style>.before {display:block}</style><style scoped data-scope="' + scope + '">.top { color: red; }</style>';
    const external = '<style>.before {display:block}</style><style scoped data-scope="' + scope + '" src="./top.css"></style>';
    assert.equal(compileStylesheet(parseStyleSource(external, path.join(dir, 'MainLayout.vue')), 'fixture.css'),
        compileStylesheet(parseStyleSource(inline), 'fixture.css'));
});

test('restores deep selectors, nested media, keyframes and global assets in cascade order', () => {
    const scope = 'data-v-01234567';
    const css = '.panel{background:url(../img/admin.png);*zoom:1}' +
        `@media(max-width:767px){.panel[${scope}]:hover .label{display:none}}` +
        `@-webkit-keyframes reveal-${scope}{from{opacity:0}to{opacity:1}}` +
        `@keyframes reveal-${scope}{from{opacity:0}to{opacity:1}}` +
        `.panel [${scope}]{-webkit-animation:reveal-${scope} 1s linear;animation-name:reveal-${scope}}` +
        '.label{color:#000}';
    const blocks = recoverStylesheet(css, 'fixture.css');
    assert.deepEqual(blocks.map(block => block.mode), ['global', 'scoped', 'global']);
    assert.equal(blocks[1].scope, scope);
    assert.match(blocks[1].content, /\.panel:hover::v-deep \.label/);
    assert.match(blocks[1].content, /\.panel \*/);
    assert.match(blocks[1].content, /@keyframes reveal \{/);
    assert.match(blocks[1].content, /animation-name: reveal;/);
    assert.doesNotMatch(blocks[1].content, /data-v-/);
    const source = `<template><div/></template>\n${writeStyleSource(blocks)}`;
    assert.deepEqual(parseStyleSource(source), blocks);
    assert.equal(compileStylesheet(parseStyleSource(source), 'fixture.css'), css);
});

test('keeps minifier-merged multi-scope selectors intact between recovered blocks', () => {
    const css = '.before[data-v-01234567]{z-index:1}' +
        '[data-v-01234567] .el-form-item__label,[data-v-76543210] .el-form-item__label{line-height:20px}' +
        '.after[data-v-76543210]{z-index:2}';
    const blocks = recoverStylesheet(css, 'fixture.css');
    assert.deepEqual(blocks.map(block => block.mode), ['scoped', 'compiled', 'scoped']);
    assert.match(blocks[1].reason, /merged across scopes/);
    assert.equal(compileStylesheet(parseStyleSource(writeStyleSource(blocks)), 'fixture.css'), css);
});

test('all 171 active stylesheets recompile to the bytes in the frozen tag', async () => {
    await selectBaseline({}, (directory, revision) => {
        const inventory = inspectBaseline(directory, revision);
        const files = new Set([
            ...inventory.initialAssets.map(asset => asset.file).filter(file => file.endsWith('.css')),
            ...Object.values(inventory.chunks).map(chunk => chunk.css).filter(Boolean),
        ]);
        assert.equal(files.size, 171);
        const scopes = new Set();
        const preserved = [];
        for (const file of files) {
            const css = fs.readFileSync(path.join(directory, file), 'utf8');
            const blocks = recoverStylesheet(css, file);
            const source = writeStyleSource(blocks);
            assert.deepEqual(parseStyleSource(source), blocks, file);
            assert.equal(compileStylesheet(parseStyleSource(source), file), css, file);
            for (const block of blocks) {
                if (block.scope) scopes.add(block.scope);
                if (block.mode === 'compiled') {
                    preserved.push([file, block.reason]);
                    for (const scope of block.content.match(/data-v-[a-f0-9]{8}\b/g) ?? []) scopes.add(scope);
                }
            }
        }
        assert.deepEqual([...scopes].sort(), Object.keys(inventory.scopedCss).sort());
        assert.deepEqual(preserved.sort(), [
            ['css/BaseInfo~31ecd969.36483496.css', 'Selector list merged across scopes'],
            ['css/ThemeTemplate~f71cff67.e4e6cc6c.css', 'Selector list merged across scopes'],
            ['css/app~d0ae3f07.188ebac8.css', 'Original stylesheet comment spacing'],
        ].sort());
    });
});
