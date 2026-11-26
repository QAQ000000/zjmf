// The legacy admin has no Vue sources/build manifest. Keep its original chunk
// intact and produce a cacheable patched chunk from the readable adapter.
const fs = require('node:fs');
const path = require('node:path');
const crypto = require('node:crypto');
const root = path.resolve(__dirname, '..');
const js = path.join(root, 'public/admin/js');
const original = fs.readFileSync(path.join(js, 'PermissionsEdit~31ecd969.663ca023.js'), 'utf8');
const hook = 'f=l,m=(r("7223")';
if (original.split(hook).length !== 2) throw new Error('Unexpected legacy PermissionsEdit chunk');
const adapter = fs.readFileSync(path.join(js, 'permissions-tree-compat.js'), 'utf8');
const output = adapter + '\n' + original.replace(hook, 'f=r("zjmf-permissions-tree")(l,c),m=(r("7223")');
const hash = crypto.createHash('sha256').update(output).digest('hex').slice(0, 8);
const name = `PermissionsEdit~31ecd969.${hash}.js`;
fs.writeFileSync(path.join(js, name), output);
const runtimePath = path.join(js, 'app~5a11b65b.94a330a1.js');
const runtime = fs.readFileSync(runtimePath, 'utf8');
const mapping = /("PermissionsEdit~31ecd969":")[a-f0-9]{8}(?=")/g;
if ([...runtime.matchAll(mapping)].length !== 2) throw new Error('Unexpected JS/CSS chunk mappings');
// Only change the first hash (JavaScript); the second hash is the unchanged CSS.
fs.writeFileSync(runtimePath, runtime.replace(new RegExp(mapping.source), (match, prefix) => prefix + hash));
const indexPath = path.join(root, 'public/admin/index.html');
const index = fs.readFileSync(indexPath, 'utf8');
const runtimeRef = /js\/app~5a11b65b\.94a330a1\.js(?:\?v=[a-f0-9]{8})?/g;
if ([...index.matchAll(runtimeRef)].length !== 1) throw new Error('Unexpected admin runtime reference');
fs.writeFileSync(indexPath, index.replace(runtimeRef, `js/app~5a11b65b.94a330a1.js?v=${hash}`).replace(/\r\n/g, '\n'));
console.log(name);
