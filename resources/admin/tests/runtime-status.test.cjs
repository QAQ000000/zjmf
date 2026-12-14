const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const test = require('node:test');
const vm = require('node:vm');
const {compile, parseComponent} = require('vue-template-compiler');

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
