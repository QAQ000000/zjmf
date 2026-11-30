// Execute the shipped client launcher and the admin bundle's actual URL expression.
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');
const root = path.resolve(__dirname, '../..');
const channel = process.argv[2];
const response = JSON.parse(process.argv[3]);
let openedUrl;

if (channel === 'client') {
    const buttonData = new Map([['func', 'vnc']]);
    const button = {
        data(key, value) {
            if (arguments.length === 2) buttonData.set(key, value);
            return buttonData.get(key);
        },
        removeData(key) { buttonData.delete(key); },
    };
    const jquery = () => { throw new Error('Unexpected UI action in console launcher'); };
    jquery.ajax = options => {
        if (options.type !== 'POST' || options.url !== 'http://synthetic.example.invalid/dcim/novnc'
            || options.data.id !== 71) throw new Error('Unexpected console launch request');
        options.success(response);
    };
    const context = vm.createContext({
        $: jquery,
        setting_web_url: 'http://synthetic.example.invalid',
        isNeedSecond: () => false,
        refreashPowerStatusCycle() {},
        window: {open(url) { openedUrl = url; }},
    });
    const source = fs.readFileSync(path.join(root,
        'public/themes/clientarea/QRuser/assets/legacy-default/js/servicedetail.js'), 'utf8');
    const actionStart = source.indexOf('function dcim_service_module_button ');
    const actionEnd = source.indexOf('var timeOut = null', actionStart);
    if (actionStart < 0 || actionEnd < 0) throw new Error('The client device action was not found');
    // Keep the complete shipped action, excluding unrelated top-level reinstall UI.
    vm.runInContext(source.slice(actionStart, actionEnd), context,
        {filename: 'servicedetail.js', timeout: 1000});
    context.button = button;
    vm.runInContext('dcim_service_module_button(button, 71)', context, {timeout: 1000});
} else if (channel === 'admin') {
    const {chunkFile, readScript} = require('../Frontend/support/admin-assets.cjs');
    const source = readScript(chunkFile('CustomerProductInnerpage~7d49c497'));
    const methodStart = source.indexOf('vncHandleClick:function()');
    const expressionStart = source.indexOf('n="dcim/novnc?password="', methodStart);
    const expressionEnd = source.indexOf(',s=1100', expressionStart);
    if (methodStart < 0 || expressionStart < 0 || expressionEnd < 0) {
        throw new Error('The admin console launch expression was not found');
    }
    // Evaluate the bundled assignment itself, including any appended token encoding.
    openedUrl = vm.runInNewContext(source.slice(expressionStart, expressionEnd) + '; n',
        {r: response}, {filename: 'admin-vnc-launch-expression.js', timeout: 1000});
} else {
    throw new Error(`Unknown launcher ${channel}`);
}

if (!openedUrl) throw new Error('The console launcher did not produce a URL');
const url = new URL(openedUrl, 'http://synthetic.example.invalid/admin/');
process.stdout.write(JSON.stringify({
    pathname: url.pathname,
    password: url.searchParams.get('password'),
    url: url.searchParams.get('url'),
    host_token: url.searchParams.get('host_token') ?? '',
}));
