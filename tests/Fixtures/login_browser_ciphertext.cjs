// Generate only synthetic test inputs with the exact scripts shipped to browsers.
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');

const root = path.resolve(__dirname, '../..');
const sandbox = vm.createContext({$: () => {}});
vm.runInContext(fs.readFileSync(path.join(root,
    'public/themes/clientarea/QRuser/assets/js/crypto-js.min.js'), 'utf8'), sandbox);
vm.runInContext(fs.readFileSync(path.join(root,
    'public/themes/clientarea/QRuser/assets/js/publictfs.js'), 'utf8'), sandbox);
process.stdout.write(sandbox.encrypt(process.argv[2]));
