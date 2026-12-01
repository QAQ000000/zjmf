const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const { test } = require('node:test');
const vm = require('node:vm');

const script = new vm.Script(fs.readFileSync(path.resolve(__dirname,
    '../../public/themes/clientarea/QRuser/assets/js/service-list.js'), 'utf8'), { filename: 'service-list.js' });

const headCheckbox = 'input[name="headCheckbox"]';
const sortHeaders = '.tablelist > thead th[prop]';

function fixture({ statuses = [], defaultStatuses = ['Pending', 'Active', 'Suspended'], classified = false } = {}) {
    const element = (properties = {}) => ({ events: {}, attrs: {}, classes: new Set(), ...properties });
    const rows = [
        element({ id: 'customCheck22', dataset: { status: 'Active' }, badge: element({ textContent: 'Active' }) }),
        element({ id: 'customCheck23', dataset: { status: 'Suspended' }, badge: element({ textContent: 'Suspended' }) }),
    ];
    const header = property => element({ attrs: { prop: property }, up: element(), down: element() });
    const headers = [header('domainstatus'), header('nextduedate')];
    const dot = element();
    const selectors = Object.fromEntries([headCheckbox, '#readBtn', '#bulkOperation', '#statusSel', '#searchInp',
        '#searchIcon', '#limitSel', '#notesInp', '#modifyNotesModal', '#modifyNotesSubmit'].map(key => [key, element()]));
    selectors['#limitSel'].value = '50';
    const history = [], ajax = [], toasts = [];
    const location = { set href(url) { history.push(new URL(url, 'https://example.test/')); }, reload() { this.reloaded = true; } };
    const window = { location };

    function jquery(selector) {
        if (typeof selector === 'function') return selector();
        const elements = selector === '.row-checkbox' ? rows :
            selector === '.row-checkbox:checked' ? rows.filter(row => row.checked) :
            selector === sortHeaders ? headers : [selectors[selector] || selector].filter(Boolean);
        const change = callback => { elements.forEach(callback); return chain; };
        const chain = Object.assign(elements, {
            on: (event, callback) => change(el => { el.events[event] = callback; }),
            val: (...args) => args.length ? change(el => { el.value = args[0]; }) : elements[0]?.value,
            attr: (key, ...args) => args.length ? change(el => { el.attrs[key] = args[0]; }) : elements[0]?.attrs[key],
            prop: (key, value) => change(el => { el[key] = value; }),
            toggleClass: (name, enabled) => change(el => enabled ? el.classes.add(name) : el.classes.delete(name)),
            removeClass: () => change(el => el.classes.clear()),
            addClass: names => change(el => names.split(' ').forEach(name => el.classes.add(name))),
            css: (key, value) => change(el => { el[key] = value; }),
            show: () => change(el => { el.visible = true; }),
            append: markup => change(el => { el.appended = markup; }),
            each: callback => change(el => callback.call(el)),
            modal: action => change(el => { el.modal = action; }),
            closest: tag => { assert.equal(tag, 'tr'); return chain; },
            find: query => jquery(elements[0][{ '.badge-pill': 'badge', '.bx-caret-up': 'up', '.bx-caret-down': 'down' }[query]]),
            first: () => jquery(elements[0]),
            text: (...args) => args.length ? change(el => { el.textContent = args[0]; el.appended = ''; }) : elements[0]?.textContent,
            selectpicker: (method, values) => { assert.equal(method, 'val'); return chain.val(values); },
        });
        return chain;
    }
    jquery.ajax = options => ajax.push(options);

    const config = {
        query: { groupid: '29', keywords: 'initial', sort: 'desc', orderby: 'nextduedate', page: '2', limit: '15' },
        hostIds: [22, 23], statuses, defaultStatuses,
        labels: { copySucceeded: '<span>Copied</span>', powerAllowed: classified ? ['已激活'] : ['已激活', '已啟動', 'Active'] },
        urls: { list: 'service', renew: '/mulitrenew', provision: '/provision/default', remark: '/host/remark' },
    };
    const ip = { dataset: { serviceIps: '["192.0.2.1","192.0.2.2"]' }, closest: () => null };
    const clipboard = {};
    function ClipboardJS(selector, options) {
        Object.assign(clipboard, { selector, options, on: (event, fn) => { clipboard[event] = fn; } });
        return clipboard;
    }
    const timers = new Map();
    let timerId = 0;
    script.runInNewContext({
        window, jQuery: jquery, URLSearchParams, ClipboardJS,
        document: {
            currentScript: { dataset: { serviceList: JSON.stringify(config) } },
            getElementById: id => id === 'service22' ? dot : null,
            querySelector: () => ip,
        },
        setInterval: (fn, delay) => { timers.set(++timerId, { fn, delay }); return timerId; },
        clearInterval: id => timers.delete(id),
        toastr: { success: (...args) => toasts.push(args) }
    });
    const fire = (target, event, arg) => {
        const el = typeof target === 'string' ? selectors[target] : target;
        el.events[event].call(el, arg);
    };
    return { window, config, ajax, toasts, rows, headers, selectors, dot, history, fire, clipboard, ip, timers };
}

test('status filters keep bracketed parameters and handle no selection or SSL defaults', () => {
    const ssl = ['Pending', 'Active', 'Issue_Active'];
    const f = fixture({ defaultStatuses: ssl });
    const status = f.selectors['#statusSel'];
    assert.deepEqual(Array.from(status.value), ssl);
    status.value = ['Active', 'Issue & renew'];
    f.fire(status, 'change');
    assert.deepEqual(f.history.at(-1).searchParams.getAll('domain_status[]'), status.value);
    assert.equal(f.history.at(-1).searchParams.get('groupid'), '29');
    status.value = null;
    f.fire(status, 'change');
    assert.deepEqual(f.history.at(-1).searchParams.getAll('domain_status[]'), []);
    assert.deepEqual(Array.from(fixture({ statuses: ['Suspended'] }).selectors['#statusSel'].value), ['Suspended']);
});

test('search, sorting and page length navigate with encoded query values', () => {
    const f = fixture();
    const search = f.selectors['#searchInp'];
    assert.equal(search.value, 'initial');
    search.value = 'A&B + #中文';
    f.fire(search, 'keydown', { key: 'Tab' });
    assert.equal(f.history.length, 0);
    f.fire(search, 'keydown', { key: 'Enter' });
    f.fire('#searchIcon', 'click');
    assert.equal(f.history[0].href, f.history[1].href);
    assert.equal(f.history[1].searchParams.get('keywords'), search.value);
    assert.equal(f.history[1].searchParams.get('page'), '2');
    assert.equal(f.headers[1].down.color, 'rgba(0, 0, 0, 0.8)');
    assert.equal(f.headers[0].down.color, 'rgba(0, 0, 0, 0.1)');
    f.fire(f.headers[0], 'click');
    assert.equal(f.history.at(-1).searchParams.get('sort'), 'asc');
    assert.equal(f.history.at(-1).searchParams.get('orderby'), 'domainstatus');
    f.fire('#limitSel', 'change');
    assert.equal(f.history.at(-1).searchParams.get('page'), '1');
    assert.equal(f.history.at(-1).searchParams.get('limit'), '50');
});

test('select all, per-row eligibility, renew and power requests preserve their contracts', () => {
    const f = fixture();
    const [active, suspended] = f.rows;
    const head = f.selectors[headCheckbox];
    const renew = f.selectors['#readBtn'];
    const power = f.selectors['#bulkOperation'];
    assert.equal(renew.disabled, true);
    assert.equal(power.disabled, true);
    head.checked = true;
    f.fire(head, 'change');
    assert.ok(active.checked && suspended.checked);
    assert.equal(renew.disabled, false);
    assert.equal(power.disabled, true);
    f.fire(renew, 'click');
    assert.equal(f.history[0].pathname, '/mulitrenew');
    assert.deepEqual(f.history[0].searchParams.getAll('host_ids[]'), ['22', '23']);
    suspended.checked = false;
    f.fire(suspended, 'change');
    assert.equal(head.checked, false);
    assert.equal(power.disabled, false);
    f.window.handleOperating('reboot');
    assert.equal(f.ajax.at(-1).url, '/provision/default');
    assert.equal(f.ajax.at(-1).data.func, 'reboot');
    assert.deepEqual(Array.from(f.ajax.at(-1).data.id), ['22']);
    f.ajax.at(-1).success({ status: 200, msg: '<b>reboot</b>' });
    assert.equal(f.toasts.at(-1)[2].escapeHtml, true);
    assert.equal(f.ajax.at(-1).data.func, 'status ');
    const timer = f.timers.values().next().value;
    assert.equal(timer.delay, 15000);
    timer.fn();
    assert.equal(f.ajax.at(-1).data.func, 'status ');
    const classified = fixture({ classified: true });
    classified.rows[0].checked = true;
    classified.fire(classified.rows[0], 'change');
    assert.equal(classified.selectors['#bulkOperation'].disabled, true);
});

test('notes, power status and clipboard use text and preserve server fields', () => {
    const f = fixture();
    const text = '<strong>plain & quoted "text"</strong>';
    f.window.editNotesHandleClick('22', text);
    assert.equal(f.selectors['#notesInp'].value, text);
    assert.equal(f.selectors['#modifyNotesModal'].modal, 'show');
    f.fire('#modifyNotesSubmit', 'click');
    const remark = f.ajax.at(-1);
    assert.equal(remark.url, '/host/remark');
    assert.equal(remark.data.id, '22');
    assert.equal(remark.data.remark, text);
    remark.success({ msg: text });
    assert.equal(f.toasts.at(-1)[2].escapeHtml, true);
    assert.equal(f.window.location.reloaded, true);
    f.window.getStatus([{ id: 22, status: { data: { status: 'on' } } }, { id: 23 }]);
    assert.deepEqual(Array.from(f.ajax.at(-1).data.id), [23]);
    f.window.getSingleStatus('22');
    assert.match(f.dot.appended, /bx-loader/);
    f.ajax.at(-1).success({ data: { 22: { status: 200, data: { status: 'on', des: text } } } });
    assert.equal(f.dot.textContent, '');
    assert.equal(f.dot.appended, '');
    assert.equal(f.dot.attrs['data-original-title'], text);
    assert.ok(f.dot.classes.has('on_color'));
    assert.equal(f.clipboard.options.text(f.ip), '192.0.2.1\n192.0.2.2');
    f.clipboard.success();
    assert.equal(f.toasts.at(-1)[2].escapeHtml, true);
});
