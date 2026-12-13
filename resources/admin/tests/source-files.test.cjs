const assert = require('node:assert/strict');
const fs = require('node:fs');
const os = require('node:os');
const path = require('node:path');
const test = require('node:test');
const {readSource} = require('../tools/source-files.cjs');

test('source includes expand in order and preserve the enclosing template and script', context => {
    const directory = fs.mkdtempSync(path.join(os.tmpdir(), 'admin-source-parts-'));
    context.after(() => fs.rmSync(directory, {recursive: true, force: true}));
    const source = path.join(directory, 'View.vue');
    fs.mkdirSync(path.join(directory, 'parts'));
    fs.writeFileSync(source, `<template>
<div>
  <!-- @include ./parts/label.html -->
</div>
</template>
<script>
export default {
  // @include ./parts/data.js
}
</script>
`);
    fs.writeFileSync(path.join(directory, 'parts/label.html'), '  <span>{{ label }}</span>\n');
    fs.writeFileSync(path.join(directory, 'parts/data.js'), '  data: () => ({ label: "Name" })');
    const seen = [];
    assert.equal(readSource(source, file => seen.push(path.relative(directory, file))), `<template>
<div>
  <span>{{ label }}</span>
</div>
</template>
<script>
export default {
  data: () => ({ label: "Name" })
}
</script>
`);
    assert.deepEqual(seen.sort(), ['parts/data.js', 'parts/label.html']);
});

test('source includes reject cycles and files outside the containing directory', context => {
    const directory = fs.mkdtempSync(path.join(os.tmpdir(), 'admin-source-parts-'));
    context.after(() => fs.rmSync(directory, {recursive: true, force: true}));
    fs.mkdirSync(path.join(directory, 'parts'));
    const source = path.join(directory, 'parts', 'source.js');
    const other = path.join(directory, 'parts', 'other.js');
    fs.writeFileSync(source, '// @include ./other.js\n');
    fs.writeFileSync(other, '// @include ./source.js\n');
    assert.throws(() => readSource(source), /Circular source include/);
    fs.writeFileSync(other, '// @include ./../outside.js\n');
    assert.throws(() => readSource(source), /Source part is outside/);
    fs.unlinkSync(other);
    fs.writeFileSync(path.join(directory, 'outside.js'), 'true\n');
    fs.symlinkSync('../outside.js', other);
    assert.throws(() => readSource(source), /Source part is outside/);
});
