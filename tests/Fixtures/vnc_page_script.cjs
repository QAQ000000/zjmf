// Execute the rendered page's connection code without a browser or a network.
const fs = require('node:fs');
const vm = require('node:vm');
const html = fs.readFileSync(0, 'utf8');
const scripts = [...html.matchAll(/<script\b[^>]*type="module"[^>]*>([\s\S]*?)<\/script>/gi)];
const source = scripts.map(match => match[1]).find(script => script.includes('new RFB('));
if (!source) throw new Error('The rendered noVNC module is missing');
const nodes = new Map();
let connection;
const jquery = () => ({on() {}, click() {}});
const context = {
    window: {addEventListener() {}},
    document: {
        location: {href: 'http://synthetic.example.invalid/dcim/novnc'},
        getElementById(id) {
            if (!nodes.has(id)) nodes.set(id, {});
            return nodes.get(id);
        },
    },
    RFB: class {
        constructor(target, url, options) { connection = {url, password: options.credentials.password}; }
        addEventListener() {}
    },
    $: jquery,
};
vm.runInNewContext(source.replace(/^\s*import RFB from [^\n]+;\s*$/m, ''), context,
    {filename: 'rendered-novnc-module.js', timeout: 1000});
if (!connection) throw new Error('The rendered page did not create its noVNC connection');
process.stdout.write(JSON.stringify(connection));
