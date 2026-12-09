const fs = require('node:fs');
const path = require('node:path');
const source = path.resolve(__dirname, '../node_modules/@simplewebauthn/browser');
const target = path.resolve(__dirname, '../../../public/vendor/simplewebauthn');
fs.mkdirSync(target, {recursive: true});
fs.copyFileSync(path.join(source, 'dist/bundle/index.umd.min.js'), path.join(target, 'browser.min.js'));
fs.copyFileSync(path.join(source, 'LICENSE.md'), path.join(target, 'LICENSE.md'));
