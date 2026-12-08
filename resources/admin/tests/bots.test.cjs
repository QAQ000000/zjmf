const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');
const {test} = require('node:test');
const {parseComponent, compile} = require('vue-template-compiler');
const plain = value => JSON.parse(JSON.stringify(value));
const tick = () => new Promise(resolve => setImmediate(resolve));
function load(file, services = {}, globals = {}) {
    const source = fs.readFileSync(path.join(__dirname, '../src', file), 'utf8');
    const descriptor = file.endsWith('.vue') ? parseComponent(source) : null;
    const script = descriptor ? descriptor.script.content : source;
    const factory = vm.runInNewContext('(' + script.replace('export default ', '') + ')', {
        __adminRender0() {}, __adminStaticRenderFns0: [], setTimeout, clearTimeout, Object, ...globals,
    });
    const requireModule = id => services[id] || {};
    requireModule.r = () => {};
    const exports = {};
    factory({}, exports, requireModule);
    return {exports, descriptor};
}
function mount(file, api, globals = {}) {
    const {exports, descriptor} = load(file, {'bot-api': {request: api}}, globals);
    const messages = [];
    const page = {$message: {error: value => messages.push(value), success: value => messages.push(value)},
        $confirm: async () => {}, templateId: 7, ...exports.default.data()};
    for (const [key, method] of Object.entries(exports.default.methods)) page[key] = method.bind(page);
    return {page, component: exports.default, messages, descriptor};
}

test('bot pages and isolated controls compile within the file-size constraint', () => {
    for (const file of ['components/BotBindings.vue', 'components/BotTemplateEditor.vue', 'views/BotChannels.vue', 'views/BotDeliveries.vue']) {
        const {descriptor} = load(file);
        assert.deepEqual(compile(descriptor.template.content).errors, [], file);
        assert.ok(fs.readFileSync(path.join(__dirname, '../src', file), 'utf8').split('\n').length <= 600);
    }
});

test('bot API consumes business failures and uses the existing authenticated client', async () => {
    const calls = [];
    const {exports} = load('factories/bot-api.js', {a27e: {a: async options => {
        calls.push(plain(options));return {data: options.url === 'failed' ? {status: 403, msg: '拒绝'} : {status: 200, data: {saved: true}}};
    }}});
    assert.deepEqual(plain(await exports.request('bots/channels', 'put', {mode: 'polling'})), {saved: true});
    assert.equal(calls[0].method, 'put');assert.deepEqual(calls[0].data, {mode: 'polling'});
    assert.ok(calls[0].localStatuses.includes(403));
    await assert.rejects(exports.request('failed'), /拒绝/);
});

test('channel configuration never resubmits stored token and failed toggles retain server state', async () => {
    const calls = [], row = {platform: 'telegram', label: 'Telegram', configured: true, enabled: false, mode: 'polling', username: 'sample_bot'};
    const fixture = mount('views/BotChannels.vue', async (url, method = 'get', body) => {
        calls.push({url, method, body: body && plain(body)});
        if (url.endsWith('/toggle')) throw new Error('发送失败');
        return [row];
    });
    await fixture.page.load();fixture.page.edit(row);
    assert.equal(fixture.page.form.token, '');
    await fixture.page.save();
    assert.deepEqual(calls.find(call => call.method === 'put').body, {mode: 'polling'});
    await fixture.page.toggle(row, true);
    assert.equal(row.enabled, false);assert.equal(fixture.page.busy, false);assert.deepEqual(fixture.messages, ['发送失败']);
});

test('binding requires explicit website confirmation and stale polling cannot replace a newer challenge', async () => {
    const calls = [], timers = new Map();let nextTimer = 0, release;
    const fixture = mount('components/BotBindings.vue', async (url, method = 'get', body) => {
        calls.push({url, method, body});
        if (url.endsWith('/challenges')) return {id: 'one', url: 'https://t.me/sample_bot?start=one', expires_at: 999};
        if (url.endsWith('/confirm')) return {};
        if (url.endsWith('/one')) return new Promise(resolve => { release = resolve; });
        return [];
    }, {setTimeout: callback => {timers.set(++nextTimer, callback);return nextTimer;}, clearTimeout: id => timers.delete(id)});
    await fixture.page.bind({platform: 'telegram'});
    assert.equal(fixture.page.challenge.status, 'pending');
    assert.equal(calls.some(call => call.url.endsWith('/confirm')), false);
    const pending = fixture.page.poll();fixture.page.close();release({id: 'one', status: 'verified', display_name: '@Somebody'});await pending;
    assert.equal(fixture.page.challenge, null);assert.equal(timers.size, 0);
    fixture.page.challenge = {id: 'two', status: 'verified'};fixture.page.dialog = true;
    await fixture.page.confirm();
    assert.equal(calls.filter(call => call.url.endsWith('/confirm')).length, 1);
    assert.equal(fixture.page.dialog, false);
});

test('notification updates preserve other subscriptions and cancelled unbind sends no request', async () => {
    const calls = [];
    const fixture = mount('components/BotBindings.vue', async (url, method, body) => { calls.push({url, method, body: body && plain(body)});return []; });
    const row = {platform: 'telegram', label: 'Telegram', binding: {enabled: true, preferences: {order: true, ticket: false, product: true}}};
    await fixture.page.update(row, {enabled: false});
    assert.deepEqual(calls[0].body, {enabled: false, preferences: row.binding.preferences});
    fixture.page.$confirm = async () => {throw new Error('cancel');};
    await fixture.page.unbind(row);assert.equal(calls.length, 2);
    fixture.component.beforeDestroy.call(fixture.page);
});

test('administrator notification choices include account security and save an explicit disabled preference', async () => {
    const calls = [];
    const fixture = mount('components/BotBindings.vue', async (url, method, body) => {calls.push({url, method, body: body && plain(body)});return [];});
    assert.deepEqual(plain(fixture.page.categories), {order: '订单', ticket: '工单', product: '产品', security: '账号安全'});
    const row = {platform: 'telegram', binding: {enabled: true, preferences: {order: false, ticket: true, product: true, security: true}}};
    const selected = fixture.page.selected(row.binding.preferences).filter(key => key !== 'security');
    await fixture.page.update(row, {preferences: fixture.page.preferences(selected)});
    assert.deepEqual(calls[0].body.preferences, {order: false, ticket: true, product: true, security: false});
});

test('leaving the profile before challenge creation completes cannot reopen a dialog or start polling', async () => {
    let release;const timers = [];
    const fixture = mount('components/BotBindings.vue', () => new Promise(resolve => {release = resolve;}), {
        setTimeout: callback => {timers.push(callback);return 1;}, clearTimeout() {}
    });
    const pending = fixture.page.bind({platform: 'telegram', label: 'Telegram'});
    fixture.component.beforeDestroy.call(fixture.page);
    release({id: 'old', url: 'https://t.me/sample_bot?start=old'});await pending;
    assert.equal(fixture.page.dialog, false);assert.equal(fixture.page.challenge, null);assert.equal(timers.length, 0);
});

test('template editor keeps email fields separate and preserves disabled state when restoring default text', async () => {
    const calls = [];
    const fixture = mount('components/BotTemplateEditor.vue', async (url, method, body) => {
        calls.push({url, method, body: body && plain(body)});
        if (method === 'post') return {text: 'Rendered 12.34'};
        return {bot_message: 'Original {USERNAME}', bot_disabled: 1, variables: [{name: '客户', variable: '{USERNAME}'}]};
    });
    await fixture.page.load();assert.equal(fixture.page.enabled, false);
    fixture.page.insert('{USERNAME}');await fixture.page.preview();assert.equal(fixture.page.previewText, 'Rendered 12.34');
    assert.equal(calls.at(-1).body.bot_message, 'Original {USERNAME}{USERNAME}');
    await fixture.page.restore();assert.deepEqual(calls.at(-1).body, {bot_message: '', bot_disabled: 1});
    assert.equal(fixture.page.message, '');fixture.page.message = 'New';fixture.page.enabled = true;await fixture.page.save();
    assert.deepEqual(calls.at(-1).body, {bot_message: 'New', bot_disabled: 0});
});

test('delivery filtering resets pagination and delayed old pages cannot overwrite current rows', async () => {
    const pending = [];
    const fixture = mount('views/BotDeliveries.vue', (url, method, body) => new Promise(resolve => pending.push({body: plain(body), resolve})));
    fixture.page.query.page = 4;const old = fixture.page.load();
    fixture.page.query.status = 'failed';const current = fixture.page.filter();
    assert.equal(pending[1].body.page, 1);assert.equal(pending[1].body.limit, 20);
    pending[1].resolve({list: [{id: 2}], total: 1});await current;
    pending[0].resolve({list: [{id: 1}], total: 100});await old;
    assert.deepEqual(plain(fixture.page.rows), [{id: 2}]);assert.equal(fixture.page.total, 1);
});
