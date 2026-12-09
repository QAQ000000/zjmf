const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');
const crypto = require('node:crypto');

const root = path.resolve(__dirname, '../..');
const read = file => fs.readFileSync(path.join(root, file), 'utf8');
const template = read('resources/views/themes/clientarea/QRuser/register.blade.php');
const forms = [...template.matchAll(/<form\b[^>]*action="\/register\?action=(email|phone)"[\s\S]*?<\/form>/g)];
assert.equal(forms.length, 2);
const passwordIds = forms.flatMap(([markup]) => [...markup.matchAll(/<input\b[^>]*type="password"[^>]*>/g)]
    .filter(([input]) => /\bname="(?:password|checkPassword)"/.test(input))
    .map(([input]) => input.match(/\bid="([^"]+)"/)[1]));
assert.equal(new Set(passwordIds).size, passwordIds.length, 'password fields must have unique DOM ids');
assert.match(template, /@if\(\(\$CustomDepot\['tfs'\][^\n]+name="password_transport" value="plain">@endif/);

for (const name of ['assets/js/public.js', 'assets/js/publictfs.js', 'assets/legacy-default/js/public.js']) {
    const script = read('public/themes/clientarea/QRuser/' + name);
    const nodes = new Map();
    for (const [markup] of forms) {
        const form = {
            versions: [],
            querySelector() { return this.versions[0]; },
            appendChild(input) { this.versions.push(input); },
        };
        assert.match(markup, /name="password_transport" value="plain"/);
        for (const input of markup.matchAll(/<input\b[^>]*type="password"[^>]*>/g)) {
            if (!/\bname="(?:password|checkPassword)"/.test(input[0])) continue;
            const id = input[0].match(/\bid="([^"]+)"/)[1];
            nodes.set(id, {form, value: 'Synthetic-register-2026!'});
        }
    }
    const sandbox = vm.createContext({$: () => {}, document: {
        getElementById: id => nodes.get(id), createElement: () => ({}),
    }});
    vm.runInContext(read('public/themes/clientarea/QRuser/assets/js/crypto-js.min.js'), sandbox);
    vm.runInContext(script, sandbox);
    for (const [markup, type] of forms) {
        const handler = markup.match(/onsubmit="([^"]*)"/)[1];
        vm.runInContext('(function () {' + handler + '})()', sandbox);
        const password = nodes.get(type + 'Pwd');
        const check = nodes.get(type + 'PwdCheck');
        assert.equal(password.value, check.value, 'both fields in the submitted form must encrypt');
        assert.equal(password.form.versions.length, 1);
        assert.equal(password.form.versions[0].value, 'aes-cbc-2026');
        const decipher = crypto.createDecipheriv('aes-128-cbc', 'BibrIyAiQ8kd1EsK', 'cd4b8b5f1c4305f1');
        assert.equal(Buffer.concat([decipher.update(password.value, 'base64'), decipher.final()]).toString(),
            'Synthetic-register-2026!');
    }
}
console.log('PASS registration form ownership, unique ids, password confirmation and transport versions');
