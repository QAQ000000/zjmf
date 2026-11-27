// Execute the rendered page's connection code without a browser or a network.
const fs = require('node:fs');
const vm = require('node:vm');
const html = fs.readFileSync(0, 'utf8');
const options = JSON.parse(process.argv[2] || '{}');
const scripts = [...html.matchAll(/<script\b[^>]*type="module"[^>]*>([\s\S]*?)<\/script>/gi)];
const source = scripts.map(match => match[1]).find(script => script.includes('new RFB('));
if (!source) throw new Error('The rendered noVNC module is missing');
const nodes = new Map();
const visibleHtml = html.replace(/<!--[\s\S]*?-->/g, '');
const elementIds = new Set([...visibleHtml.matchAll(/\bid=["']([^"']+)["']/g)].map(match => match[1]));
const clickHandlers = new Map();
const keys = [];
const timers = [];
let focusCount = 0;
let promptCount = 0;
let connection;
const jquery = selector => ({
    on() {},
    click(handler) {
        if (typeof selector === 'string' && selector.startsWith('#') && elementIds.has(selector.slice(1))) {
            clickHandlers.set(selector, handler);
        }
    },
});
const context = {
    window: {addEventListener() {}},
    document: {
        location: {href: options.href || 'http://synthetic.example.invalid/dcim/novnc'},
        getElementById(id) {
            if (!nodes.has(id)) nodes.set(id, {});
            return nodes.get(id);
        },
    },
    RFB: class {
        constructor(target, url, options) { connection = {url, password: options.credentials.password}; }
        addEventListener() {}
        focus() { focusCount++; }
        sendKey(keysym, code, down) { keys.push({keysym: Number(keysym), code, down}); }
    },
    prompt() { promptCount++; return options.prompt ?? null; },
    setTimeout(callback) { timers.push(callback); },
    $: jquery,
};
vm.runInNewContext(source.replace(/^\s*import RFB from [^\n]+;\s*$/m, ''), context,
    {filename: 'rendered-novnc-module.js', timeout: 1000});
if (!connection) throw new Error('The rendered page did not create its noVNC connection');
if (options.click) {
    const handler = clickHandlers.get(options.click);
    if (!handler) throw new Error(`No clickable element or handler for ${options.click}`);
    handler();
    while (timers.length) timers.shift()();
    process.stdout.write(JSON.stringify({connection, keys, focusCount, promptCount}));
} else {
    process.stdout.write(JSON.stringify(connection));
}
