const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');

const assets = path.join(__dirname, '../../public/themes/clientarea/QRuser/assets/js');
const load = (name, globals) => vm.runInNewContext(
    fs.readFileSync(path.join(assets, 'qruser-' + name + '.js'), 'utf8'), globals,
);
const payload = '<span>plain text</span>';

function fixture(config = {}, deferReady = false) {
    const elements = new Map();
    const requests = [];
    const timers = new Map();
    const ready = [];
    const source = {
        textContent: JSON.stringify(config),
        parentNode: {querySelector: () => ({content: {textContent: config.target}})},
        closest: () => config.paymentContainer,
        remove() {},
    };
    function $(selector) {
        if (typeof selector === 'function') {
            if (deferReady) ready.push(selector);
            else selector();
            return;
        }
        if (typeof selector === 'object' && selector !== document) return selector;
        if (!elements.has(selector) || String(selector).startsWith('<')) {
            elements.set(selector, {
                length: 0, attributes: {}, properties: {}, handlers: {}, children: [],
                selector: String(selector),
                find(suffix) { return $(this.selector + ' ' + suffix); },
                on(event, selector, handler) {
                    this.handlers[handler ? event + ' ' + selector : event] = handler ?? selector; return this;
                },
                off(event, selector) { delete this.handlers[selector ? event + ' ' + selector : event]; return this; },
                addClass() { return this; }, removeClass() { return this; }, css() { return this; },
                hide() { return this; }, show() { return this; }, empty() { return this; },
                modal() { return this; }, remove() { return this; }, blur() { return this; },
                data(key, value) { return value === undefined ? this[key] : (this[key] = value); },
                val(value) { if (value === undefined) return this.value; this.value = value; return this; },
                text(value) { this.textValue = value; return this; },
                attr(key, value) { this.attributes[key] = value; return this; },
                prop(key, value) {
                    if (arguments.length === 1) return this.properties[key];
                    this.properties[key] = value; return this;
                },
                append(child) { this.children.push(child); return this; },
                after(child) { this.inserted = child; return this; },
                qrcode(options) { this.qr = options; return this; },
                serialize() { return 'pormo_code=A%26B'; },
                html() { throw new Error('Unexpected write to html()'); },
            });
        }
        return elements.get(selector);
    }
    $.ajax = (options) => requests.push(options);
    $.post = (url, data, success) => requests.push({url, data, success});
    const document = {querySelectorAll: () => [source]};
    const location = {href: 'https://example.test/viewbilling?id=23', pathname: '/viewbilling', search: '?id=23'};
    let nextTimer = 0;
    const globals = {
        $, document, URL, location, window: {location},
        setInterval(callback) { const id = ++nextTimer; timers.set(id, callback); return id; },
        clearInterval(id) { timers.delete(id); },
    };
    return {$, document, globals, requests, timers, ready};
}

{
    const invoiceId = '23';
    const target = 'https://example.test/qr?fixture=A&B';
    const data = {invoiceId, gatewayType: 'url', hostId: '8', target, showCreditLimit: true, useCreditLimit: true};
    const f = fixture(data);
    f.$('input[name=use_credit]').prop('checked', true);
    f.$('.select-pay').val('demo');
    load('payment', f.globals);
    assert.equal(f.$('#myLargeModalLabel').inserted, undefined);
    assert.equal(f.$('#pay-type #canvas').qr.text, target);
    assert.equal(f.$('#pay-type #canvas').attributes.href, target);

    f.globals.window.payNow();
    const payment = f.requests.shift();
    assert.equal(payment.url, '/pay?action=billing&pay=true');
    assert.deepEqual({...payment.data}, {invoiceid: '23', use_credit: 1, payment: 'demo'});

    load('payment', f.globals);
    assert.equal(f.timers.size, 1, 'Refreshing a fragment only leaves one poll active');
    [...f.timers.values()][0]();
    const poll = f.requests.shift();
    assert.equal(poll.url, '/check_order');
    assert.equal(poll.data.id, invoiceId);
    poll.success({status: 1000, data: 'javascript:invalid',});
    assert.equal(f.timers.size, 0);
    assert.equal(f.globals.location.href, 'servicedetail?id=8');
}

{
    const f = fixture({invoiceId: '23', gatewayType: 'html', paymentContainer: '#pay-content'});
    const mounts = [];
    f.$('#pay-content').html = markup => mounts.push(markup);
    load('payment', f.globals);
    f.globals.window.payNow();
    const fragment = '<div class="add-html"><form action="/gateway"><button>Pay</button></form></div>';
    const payment = f.requests.shift();
    assert.equal(payment.data.use_credit, 0);
    payment.success(fragment);
    assert.deepEqual(mounts, [fragment]);
    assert.equal(f.timers.size, 0, 'Replacing the payment fragment stops the previous poll');
}

{
    const f = fixture({invoiceId: '23', gatewayType: 'url'}, true);
    load('payment', f.globals);
    load('payment', f.globals);
    f.ready.forEach(initialize => initialize());
    assert.equal(f.timers.size, 1, 'A replaced fragment cannot start a deferred poll');
}

{
    const f = fixture({id: '23&tail', productType: 'hosting'});
    const modal = '#modalUpgradeStepTwoDiv #modalUpgradeStepTwo';
    f.$(modal + ' .get-input-focus').val('A&B');
    load('upgrade-promo-shared', {...f.globals, window: f.globals.window});
    load('upgrade-product-promo', f.globals);
    f.$('#modalUpgradeStepTwoDiv').handlers['click.qrUpgradePromo .use_promo_code'].call(f.$('button'));
    assert.match(f.requests[0].url, /id=23%26tail&action=upgrade_use_promo_code$/);
    assert.equal(f.requests[0].data, 'pormo_code=A%26B');
    assert.equal(f.requests[1].data.pormo_code, 'A&B');
    f.requests[1].success({status: 400, msg: payload});
    assert.equal(f.$(modal + ' .error-text').textValue, payload);
    f.$('#modalUpgradeStepTwo .submit').handlers.click();
    assert.equal(f.requests[2].url, '/upgrade/checkout_upgrade_product');
}

{
    const f = fixture({hasPassword: true});
    const input = {value: ''};
    const classes = new Set();
    f.document.getElementById = (id) => id === 'qruser-api-credential'
        ? {content: {textContent: payload}}
        : {...input, classList: {add: (name) => classes.add(name), remove: (name) => classes.delete(name)}};
    load('security-actions', f.globals);
    f.globals.oldPwdBlur();
    assert.deepEqual([...classes], ['is-invalid']);
    input.value = 'entered by the customer';
    f.globals.oldPwdBlur();
    assert.deepEqual([...classes], ['is-valid']);
    const output = {value: ''};
    f.$(f.document).handlers['show.bs.modal #getapiModal'].call({querySelector: () => output});
    assert.equal(output.value, payload);
}

console.log('QRuser account scripts: wallet, polling, upgrade, plain text and credential reveal passed');
