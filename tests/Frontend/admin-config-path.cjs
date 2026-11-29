const assert = require('node:assert/strict');
const {readFileSync} = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');

const config = readFileSync(path.join(__dirname, '../../public/admin/config.js'), 'utf8');

for (const directory of ['admin', 'backoffice']) {
    const window = {location: {href: `https://billing.example.invalid/${directory}/`}};
    vm.runInNewContext(config, {window, URL, document: {currentScript: {src: `https://billing.example.invalid/${directory}/config.js`}}});
    assert.equal(window.global, '.');
    assert.equal(window.directory, directory);
}

const window = {global: '/custom-api', directory: 'custom'};
vm.runInNewContext(config, {window});
assert.equal(window.global, '/custom-api');
assert.equal(window.directory, 'custom');
console.log('PASS standalone admin config honors default, custom and injected paths');
