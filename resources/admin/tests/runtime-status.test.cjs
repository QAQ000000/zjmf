const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const test = require('node:test');
const vm = require('node:vm');
const Vue = require('vue');
const {compile, compileToFunctions, parseComponent} = require('vue-template-compiler');

const source = fs.readFileSync(path.join(__dirname, '../src/views/RuntimeStatus.vue'), 'utf8');
const {script, template} = parseComponent(source);

function runtimeStatus(request) {
    const factory = vm.runInNewContext('(' + script.content.replace('export default ', '') + ')', {
        __adminRender0() {}, __adminStaticRenderFns0: [],
    });
    const requireModule = () => ({a: request});
    requireModule.r = () => {};
    const module = {exports: {}};
    factory(module, module.exports, requireModule);
    return module.exports.default;
}

test('Runtime status reads queue metrics with the existing read-only request', async () => {
    const queue = {
        driver: 'redis', available: true,
        queues: [{name: 'default', pending: 1, delayed: 0, reserved: 0, oldest_wait_seconds: 0}],
    };
    const page = runtimeStatus(async request => {
        assert.equal(request.url, 'system/runtime-status');
        assert.equal(request.method, 'get');
        return {data: {status: 200, data: {queue}}};
    });
    const state = page.data();
    assert.equal(page.computed.queue.call(state).available, false);
    await page.methods.load.call(state);
    assert.equal(page.computed.queue.call(state), queue);
});

test('Runtime status distinguishes zero, unknown, and an empty queue', () => {
    const {queueValue, queueWait} = runtimeStatus().methods;
    assert.equal(queueValue(0), 0);
    assert.equal(queueValue(null), '未知');
    assert.equal(queueWait({pending: 1, oldest_wait_seconds: 0}), '0 秒');
    assert.equal(queueWait({pending: 1, oldest_wait_seconds: null}), '未知');
    assert.equal(queueWait({pending: 0, oldest_wait_seconds: null}), '无待处理');

    const {render, errors} = compile(template.content);
    assert.deepEqual(errors, []);
    assert.match(render, /queue\.driver === 'redis' \? '队首等待（估算）'/);
    assert.match(render, /queue\.available/);
    assert.match(render, /queueWait\(row\)/);
    assert.doesNotMatch(render, /innerHTML/);
});


test('Runtime status renders notification failure counts and distinguishes unavailable channels', async () => {
    let data = {
        redis: {}, opcache: {}, notification_failures: {mail: 0, sms: 3, bot: null},
    };
    const component = runtimeStatus(async () => ({data: {status: 200, data}}));
    const page = new Vue({...component, created: undefined, ...compileToFunctions(template.content)});
    const notificationText = () => {
        const card = page._render().children.filter(node => node.tag === 'el-card').at(-1);
        return card.children.flatMap(node => node.children || []).flatMap(node =>
            (node.children || [node]).map(child => child.text).filter(text => text && text.trim())
        );
    };

    await page.load();
    assert.deepEqual(notificationText(), ['通知失败（近 24 小时）', '邮件', '0', '短信', '3', '机器人', '不可用']);
    data = {redis: {}, opcache: {}, notification_failures: {bot: 2}};
    await page.load();
    assert.deepEqual(notificationText(), ['通知失败（近 24 小时）', '邮件', '不可用', '短信', '不可用', '机器人', '2']);
    data = {redis: {}, opcache: {}};
    await page.load();
    assert.deepEqual(notificationText(), ['通知失败（近 24 小时）', '邮件', '不可用', '短信', '不可用', '机器人', '不可用']);
});
