const assert = require('node:assert/strict');
const { execFileSync } = require('node:child_process');
const fs = require('node:fs');
const path = require('node:path');
const { test } = require('node:test');
const vm = require('node:vm');

const assets = path.resolve(__dirname, '../../public/themes/clientarea/QRuser/assets');

function fixture(overrides = {}) {
    const ready = [], requests = [], toasts = [], handlers = new Map(), nodes = new Map();
    const document = {
        currentScript: {
            dataset: { serviceDetail: JSON.stringify({
                id: '71', hostId: '71', domainStatus: 'Active', showPowerStatus: '1',
                passwordRules: { num: 1, upper: 1, lower: 1, special: 0 },
                assignedIps: [], labels: { copy_succeeded: 'copied', unknown: 'unknown' }, ...overrides,
            }) },
            hasAttribute: name => name === 'data-show-ips',
        },
        getElementById: id => id === 'serviceDetailLoginInformation'
            ? { content: { cloneNode: () => ({ fixtureLoginMarkup: true }) } }
            : get('#' + id),
    };

    function get(selector) {
        if (!nodes.has(selector)) {
            nodes.set(selector, {
                [0]: {}, length: 1, attrs: {}, stored: {}, classes: [],
                on(event, ...args) {
                    const filter = args.length === 2 ? args[0] : '';
                    handlers.set(JSON.stringify([selector, event, filter]), args.at(-1));
                    return this;
                },
                off(event, filter = '') {
                    handlers.delete(JSON.stringify([selector, event, filter]));
                    return this;
                },
                trigger() { return this; },
                change(handler) { return this.on('change', handler); },
                click(handler) { return this.on('click', handler); },
                ready(handler) { ready.push(handler); return this; },
                prop(key, ...args) {
                    if (!args.length) return this.attrs[key];
                    this.attrs[key] = args[0]; return this;
                },
                attr(key, value) {
                    if (arguments.length === 1 && typeof key === 'string') return this.attrs[key];
                    Object.assign(this.attrs, typeof key === 'object' ? key : { [key]: value }); return this;
                },
                data(key, ...args) {
                    if (!args.length) return this.stored[key];
                    this.stored[key] = args[0]; return this;
                },
                removeData(key) { delete this.stored[key]; return this; },
                css() { return this; },
                is() { return this.checked; },
                addClass(value) { this.classes.push(value); return this; },
                removeClass() { this.classes = []; return this; },
                toggleClass() { return this; },
                show() { return this; },
                hide() { return this; },
                find(query) { return get(selector + ' ' + query); },
                eq(index) { return get(selector + ' ' + index); },
                val(...args) {
                    if (!args.length) return this.value ?? '';
                    this.value = args[0]; return this;
                },
                text(...args) {
                    if (!args.length) return this.content ?? '';
                    this.content = args[0]; return this;
                },
                html(...args) {
                    if (args.length === 1 && args[0] === '') { this.content = ''; return this; }
                    assert.equal(args.length, 0, 'Fixture data must not be inserted with html()');
                    return String(this.content ?? '').replaceAll('&', '&amp;').replaceAll('<', '&lt;').replaceAll('>', '&gt;');
                },
                prepend() { return this; },
                append(...items) { this.children = [...(this.children || []), ...items]; return this; },
                appendTo(target) { target.append(this); return this; },
                empty() { this.children = []; return this; },
                serialize() { return this.formData; },
                modal(action) { this.modalAction = action; return this; },
            });
        }
        return nodes.get(selector);
    }
    const jquery = input => typeof input === 'function' ? ready.push(input)
        : input === document ? get('document')
        : typeof input === 'string' ? (input.startsWith('<') && nodes.has(input) ? get(input + nodes.size) : get(input))
        : input;
    jquery.ajax = request => requests.push(request);
    jquery.each = (items, visit) => Object.entries(items ?? {}).forEach(([key, value]) => visit(key, value));

    const sandbox = vm.createContext({
        $: jquery, document, URLSearchParams, console: { log() {} },
        moment: () => ({ format: () => 'Fixture date' }),
        window: { open() {} },
        location: { reload() {} },
        ClipboardJS: function () { this.on = () => {}; },
        toastr: {
            success(...args) { toasts.push(args); },
            error(...args) { toasts.push(args); },
        },
        setInterval(fn, delay) { sandbox.interval = { fn, delay }; return 7; },
        clearInterval(id) { sandbox.cleared = id; },
        setTimeout(fn) { fn(); },
        isNeedSecond: () => false,
        getModalConfirm(text, accept) { sandbox.confirmation = { text, accept }; },
    });

    function load(name, legacy = false) {
        const pathName = path.join(assets, legacy ? 'legacy-default/js/servicedetail.js' : 'js/service-detail-' + name + '.js');
        vm.runInContext(fs.readFileSync(pathName, 'utf8'), sandbox, { filename: pathName });
    }
    load('config');
    return {
        sandbox, requests, toasts, get, load, ready,
        fire: (selector, event, filter = '', node = get(selector), eventObject) =>
            handlers.get(JSON.stringify([selector, event, filter])).call(node, eventObject),
        invoke(code) { vm.runInContext(code, sandbox); },
    };
}

test('fragment pagination fetches the next page once and updates its own container', () => {
    const f = fixture();
    f.load('log-pagination');
    f.load('log-pagination');
    const selector = '#sourceListBox .pagination a.page-link, #finance .pagination a.page-link, #settings1 .pagination a.page-link';
    const link = f.get('a').attr('href', '/servicedetail?action=billing_page&page=2');
    const finance = f.get('#finance');
    link.closest = () => finance;
    let mounted;
    finance.html = markup => { mounted = markup; };
    const event = { prevented: 0, preventDefault() { this.prevented++; } };
    f.fire('document', 'click.qrFragmentPagination', selector, link, event);
    assert.equal(event.prevented, 1);
    assert.equal(f.requests.length, 1);
    assert.equal(f.requests[0].url, '/servicedetail?action=billing_page&page=2');
    f.requests[0].success('<table id="next"></table>');
    assert.equal(mounted, '<table id="next"></table>');
    link.attr('href', '#');
    f.fire('document', 'click.qrFragmentPagination', selector, link, event);
    assert.equal(f.requests.length, 1);
});

test('software activity and finance tables separate server links from plain text fields', () => {
    const f = fixture();
    f.load('servicedetail', true);
    const payload = '<em>Literal field</em>';
    const markup = '<a href="/billing">Invoice ID:1</a>';
    const original = f.sandbox.$;
    const jquery = selector => {
        const node = original(selector);
        if (selector === '<td>') {
            node.html = value => {
                assert.equal(value, markup);
                node.markup = value;
                return node;
            };
        }
        return node;
    };
    jquery.ajax = original.ajax;
    f.sandbox.$ = jquery;
    f.invoke('getLogList(71)');
    f.requests.shift().success({status: 200, data: {log_list: [{description: markup, user: payload, ipaddr: payload}]}});
    const log = f.get('#logTableData').children[0][0].children;
    assert.equal(log[1].markup, markup);
    assert.equal(log[2].content, payload);
    assert.equal(log[3].content, payload);

    f.invoke('getRechargeList(71)');
    f.requests.shift().success({status: 200, data: {invoices: [{type: payload, trans_id: payload, gateway: payload}]}});
    const finance = f.get('#transactionTableData').children[0][0].children;
    assert.equal(finance[1].content, payload);
    assert.equal(finance[3].content, payload);
    assert.equal(finance[4].content, payload);
});

test('cloud power status and certificate payment keep their polling lifecycle', () => {
    const f = fixture();
    f.load('cloud-power');
    f.ready.forEach(callback => callback());
    assert.equal(f.requests.at(-1).url, '/provision/default');
    assert.equal(f.requests.at(-1).data.func, 'status');
    f.requests.at(-1).success({ status: 200, data: { status: 'on', des: 'Running' } });
    assert.deepEqual(f.get('#powerStatusIcon').classes, ['sprite start']);
    f.fire('#powerBox', 'click');
    assert.equal(f.requests.length, 2);

    const ssl = fixture({ domainStatus: 'Pending' });
    ssl.load('certificate-order');
    assert.equal(ssl.sandbox.interval.delay, 3000);
    ssl.sandbox.interval.fn();
    assert.equal(ssl.requests.at(-1).url, '/getHostStatus');
    assert.equal(ssl.requests.at(-1).data.hid, '71');
    ssl.requests.at(-1).success({ status: 200, data: 1 });
    assert.equal(ssl.sandbox.cleared, 7);
});

test('shell validation and legacy reset, reinstall, remark and power submissions use the existing routes', () => {
    const f = fixture();
    f.load('shell');
    f.load('', true);
    f.get('.getPassword').val('Short');
    f.fire('document', 'blur', '.getPassword');
    assert.match(f.get('#module-reset-password-error-tip').text(), /密码最短/);
    assert.ok(f.get('.getPassword').classes.includes('is-invalid'));

    f.get('.getPassword').val('Fixture123');
    f.get('#force')[0].checked = true;
    f.get('#moduleResetPass form').formData = 'id=71&func=crack_pass';
    f.sandbox.button = f.get('#resetSubmit');
    f.invoke('moduleResetPass(button)');
    assert.equal(f.requests.at(-1).url, '/provision/default');
    assert.match(f.requests.at(-1).data, /id=71&func=crack_pass/);

    f.sandbox.button = f.get('#reinstallSubmit');
    f.get('#moduleReinstallConfirm').prop('checked', true);
    f.get('#moduleReinstall form').formData = 'id=71&func=reinstall&os=2';
    f.invoke('moduleReinstall(button)');
    assert.match(f.requests.at(-1).data, /id=71&func=reinstall&os=2/);

    f.get('#remarkInp').val('Rack & row');
    f.invoke('modifyRemarkSubmit(71)');
    assert.equal(f.requests.at(-1).url, '/host/remark');
    assert.equal(f.requests.at(-1).data.remark, 'Rack & row');

    f.sandbox.button = f.get('#poweron').data('func', 'on').data('type', 'default').data('desc', 'Start server?');
    const before = f.requests.length;
    f.invoke('service_module_button(button, 71, "cloud")');
    assert.equal(f.sandbox.confirmation.text, 'Start server?');
    assert.equal(f.requests.length, before);
    f.sandbox.confirmation.accept();
    assert.equal(f.requests.at(-1).data.func, 'on');
});

test('certificate verification and login/IP dialogs place supplied values in text nodes', () => {
    const marker = '<em>Plain text</em>';
    const f = fixture({ assignedIps: [marker] });
    f.load('certificate-order');
    f.load('certificate-verification');
    f.sandbox.verification = {
        info: { dnsNames: marker, dcvMethod: 'dns', recordType: 'TXT', hostRecord: marker, hashValue: marker },
        list: [{ dnsNames: marker, status: 2001 }],
    };
    f.invoke('handleVerifyContent(verification)');
    assert.equal(f.get('#record_value_info').text(), marker);
    assert.equal(f.get('#host_record_info').text(), marker);
    assert.equal(f.get('#domainCurrent').children[0][0].text(), marker + '-待验证');
    f.load('login');
    f.fire('document', 'click', '#copyIPContent');
    assert.equal(f.get('#popContent').children[0].children[0].text(), marker);
    f.fire('document', 'click', '#logininfo');
    assert.deepEqual(f.get('#popContent').children, [{ fixtureLoginMarkup: true }]);
});

test('custom tabs preserve URL encoding and the existing console launcher keeps its URL contract', () => {
    const f = fixture();
    f.get('[data-service-detail-module]').each = function (callback) {
        const panel = f.get('#fixture-panel');
        panel.dataset = { serviceDetailModule: 'Panel & stats' };
        panel.hasAttribute = () => true;
        callback.call(panel);
    };
    f.load('module-tabs');
    f.ready.forEach(callback => callback());
    const url = new URL(f.requests[0].url, 'https://example.test');
    assert.equal(url.pathname, '/provision/custom/content');
    assert.equal(url.searchParams.get('key'), 'Panel & stats');
    assert.equal(url.searchParams.get('id'), '71');
    assert.ok(url.searchParams.has('date'));

    const response = { status: 200, data: { password: 'console-fixture', url: 'host.example:5901', host_token: 'fixture-token' } };
    const result = JSON.parse(execFileSync(process.execPath, [
        path.resolve(__dirname, '../Fixtures/vnc_launch_script.cjs'), 'client', JSON.stringify(response),
    ], { encoding: 'utf8' }));
    assert.equal(result.pathname, '/dcim/novnc');
    assert.equal(result.host_token, 'fixture-token');
});
