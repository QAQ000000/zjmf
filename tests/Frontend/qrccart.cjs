const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');

const assets = path.join(__dirname, '../../public/themes/cart/qrccart/assets/js');
const payload = '<b id="fixture">plain text</b>';

function fixture(config, userAgent = 'Desktop') {
    const elements = new Map();
    const requests = [];
    const notifications = [];
    const countdowns = [];
    let reloaded = 0;

    function collection(nodes) {
        return {
            length: nodes.length,
            filter(selector) {
                assert.equal(selector, ':checked');
                return collection(nodes.filter(node => node.checked));
            },
            each(fn) { nodes.forEach(node => fn.call(node)); return this; },
            map(fn) { return {get: () => nodes.map(node => fn.call(node))}; },
            prop(key, value) { nodes.forEach(node => { node[key] = value; }); return this; },
        };
    }

    function $(selector) {
        if (typeof selector === 'function') return selector();
        if (selector && selector.node) return selector.node;
        if (selector === '.son_check') return collection(rows);
        if (!elements.has(selector) || String(selector).startsWith('<')) {
            elements.set(selector, {
                length: 0,
                children: [],
                events: {},
                properties: {},
                addClass() { return this; },
                removeClass() { return this; },
                attr() { return this; },
                toggleClass(key, value) { this[key] = value; return this; },
                removeAttr() { return this; },
                empty() { this.children = []; return this; },
                append(...children) { this.children.push(...children); return this; },
                prepend(...children) { this.children.unshift(...children); return this; },
                text(value) {
                    if (value === undefined) return this.textValue;
                    this.textValue = value;
                    return this;
                },
                html() { assert.fail('Unexpected HTML sink in cart interaction'); },
                data(key) { return this.dataset[key]; },
                val() { return this.value; },
                prop(key, value) {
                    if (arguments.length === 1) return this.properties[key];
                    this.properties[key] = value;
                    return this;
                },
                toggle(visible) { this.visible = visible; return this; },
                css() { return this; },
                remove() { this.removed = true; return this; },
                show() { this.visible = true; return this; },
                hide() { this.visible = false; return this; },
                click(handler) { this.events.click = handler; return this; },
                ready() { return this; },
                parent() { return this; },
                parents() { return this; },
                prev() { return this; },
                find() { return this; },
                modal(action) { this.modalAction = action; return this; },
                on(event, selector, handler) {
                    this.events[handler ? event + ' ' + selector : event] = handler || selector;
                    return this;
                },
                off(event) { delete this.events[event]; return this; },
                submit() { this.submitted = (this.submitted || 0) + 1; return this; },
            });
        }
        return elements.get(selector);
    }

    $.ajax = options => requests.push(options);
    const rows = [
        {checked: false, node: {data: key => ({price: 4.35, val: 8})[key]}},
        {checked: false, node: {data: key => ({price: ' 7.20 ', val: 9})[key]}},
    ];
    const source = {textContent: JSON.stringify(config), remove() {}};
    const document = {
        querySelector: () => source,
        querySelectorAll: () => [source],
        createTextNode: content => ({content}),
    };
    const context = vm.createContext({
        $, document, window: {},
        navigator: {userAgent},
        setTimeout: callback => callback(),
        timer: 12,
        clearInterval: () => {},
        setCutdown: type => countdowns.push(type),
        location: {href: '/cart?action=viewcart&pos[]=8', reload: () => reloaded++},
        toastr: {
            error: (message, title, options) => notifications.push({message, options}),
            success: (message, title, options) => notifications.push({message, options}),
        },
    });

    return {
        $, context, rows, requests, notifications, countdowns, document,
        reloads: () => reloaded,
        run(name) {
            const file = path.join(assets, 'qrccart-' + name + '.js');
            vm.runInContext(fs.readFileSync(file, 'utf8'), context, {filename: file});
        },
        runLegacy() {
            const file = path.join(assets, 'viewcart.js');
            vm.runInContext(fs.readFileSync(file, 'utf8'), context, {filename: file});
        },
    };
}

{
    const f = fixture({deleteTitle: payload, deleteText: payload, smsChallenge: 'fixture-sms'});
    f.run('checkout');
    assert.equal(f.$('.mobile-bottom-total').removed, true);
    f.$('.card-body').events['click .all_checkbox'].call({checked: true});
    assert.equal(f.$('.price-num').text(), '11.55');
    assert.equal(f.$('.len-num').text(), 2);
    f.rows[1].checked = false;
    f.$('.card-body').events['click .son_check']();
    assert.equal(f.$('.all_checkbox').prop('checked'), false);
    f.$('.deleteBtn > button').events.click();
    assert.equal(f.$('#customModal').modalAction, 'show');
    assert.match(f.$('#customBody').children[0].children[1].content, /1种商品/);
    f.$('#customSureBtn').events['click.qrccartRemove']();
    assert.deepEqual(Array.from(f.requests[0].data.i), [8]);
    assert.equal(f.requests[0].url, '/cart/remove_product');
    f.$('#customSureBtn').events['click.qrccartRemove']();
    assert.equal(f.requests.length, 1, 'confirmation stays single while the request is pending');
    f.requests[0].success({status: 200, msg: payload});
    assert.equal(f.notifications[0].options.escapeHtml, true);
    assert.equal(f.context.location.href, '/cart?action=viewcart', 'discard old positions after the cart is renumbered');
    f.requests[0].complete();

    const individual = f.$('.card-body').events['click [data-cart-remove]'];
    individual.call({node: {data: () => 9}}, {preventDefault() {}});
    individual.call({node: {data: () => 10}}, {preventDefault() {}});
    assert.equal(f.$('#customTitle').text(), payload);
    assert.equal(f.$('#customBody').children[0].children[1].content, ' ' + payload);
    f.$('#customSureBtn').events['click.qrccartRemove']();
    assert.equal(f.requests.length, 2);
    assert.equal(f.requests[1].data.i, 10);
    assert.equal(f.requests[1].url, '/cart/remove_product');

    f.$('#register_phone').value = '13000000000';
    f.$('#phoneCodeSel').value = '+86';
    f.context.getCode('phone');
    assert.equal(f.requests[2].url, 'register_phone_send');
    assert.equal(f.requests[2].data.mk, 'fixture-sms');
    assert.equal(f.requests[2].data.phone_code, '+86');
    f.requests[2].error({responseJSON: {msg: payload}});
    assert.equal(f.notifications.at(-1).options.escapeHtml, true);
    f.context.getCode('email');
    assert.equal(f.requests[3].url, 'register_email_send');
    assert.deepEqual(f.countdowns, ['phone', 'email']);
}

for (const result of ['business', 'http', 'parsererror']) {
    const f = fixture({deleteText: 'Remove item'});
    f.run('checkout');
    f.$('.card-body').events['click [data-cart-remove]']
        .call({node: {data: () => 0}}, {preventDefault() {}});
    f.$('#customSureBtn').events['click.qrccartRemove']();
    assert.equal(f.requests[0].data.i, 0);
    if (result === 'business') f.requests[0].success({status: 400, msg: payload});
    else f.requests[0].error(result === 'http' ? {responseJSON: {msg: payload}} : {});
    f.requests[0].complete();
    assert.equal(f.context.location.href, '/cart?action=viewcart&pos[]=8');
    assert.equal(f.notifications.length, 1);
    assert.equal(f.notifications[0].options.escapeHtml, true);
    assert.equal(f.$('#customSureBtn').prop('disabled'), false);
    f.$('#customSureBtn').events['click.qrccartRemove']();
    assert.equal(f.requests.length, 2, 'a failed deletion can be retried');
}

for (const result of ['success', 'business', 'shop-error', 'http', 'parsererror']) {
    const f = fixture({});
    f.runLegacy();
    const button = f.$('#quantity-button');
    button.value = '0';
    f.context._url = '';
    f.context.cartQtyBtn({node: button});
    const request = f.requests[0];
    assert.equal(request.url, '/cart/modify_product_qty');
    assert.equal(request.data.i, '0');
    assert.equal(button.prop('disabled'), true);
    f.context.cartQtyBtn({node: button});
    assert.equal(f.requests.length, 1);
    if (result === 'success') request.success({status: 200});
    else if (result === 'business' || result === 'shop-error') request.success({status: result === 'shop-error' ? 'error' : 400, msg: payload});
    else request.error(result === 'http' ? {responseJSON: {msg: payload}} : {});
    request.complete();
    assert.equal(f.reloads(), result === 'success' ? 1 : 0);
    assert.equal(button.prop('disabled'), false);
    if (result !== 'success') {
        assert.equal(f.notifications.length, 1);
        assert.equal(f.notifications[0].options.escapeHtml, true);
    }
}

{
    const f = fixture({
        passwordRules: {num: 1, upper: 1, lower: 1, special: 0},
        showPassword: 1, links: [{id: 7}], orderForm: 'qrccart', templateType: 'custom',
    });
    f.context.checkingPwd1 = () => ({flag: false, msg: payload});
    f.run('configure');
    assert.equal(f.context.order_frm_tpl, 'qrccart');
    assert.equal(f.context.pwdRule.num, '1');
    assert.equal(f.context.links[0].id, 7);
    f.context.randomPwd();
    assert.equal(f.$('#password-error-tip').text(), payload);
    let invalid;
    f.$('#addCartForm').events['blur .getVal,.getTextareaVal'].call({
        dataset: {object: '1||^ok$'}, value: 'bad',
        classList: {toggle: (name, state) => { invalid = state; }},
    });
    assert.equal(invalid, true);
}

{
    const f = fixture({discountType: '1', discountRate: 87.5}, 'Mobile');
    f.context.passwordRules = {};
    f.context.showPassword = 1;
    f.context.checkingPwd1 = () => ({flag: false, msg: payload});
    f.run('summary');
    assert.equal(f.$('.discount-num').text(), '8.75');
    assert.equal(f.$('.mobile-hide').removed, true);
    const submit = f.$('#addToCartBtn,#addToCartBtnTwo').events['click.qrccartSummary'];
    submit();
    assert.equal(f.$('#addCartForm').submitted, undefined);
    assert.equal(f.notifications[0].message, payload);
    assert.equal(f.notifications[0].options.escapeHtml, true);
    f.context.checkingPwd1 = () => ({flag: true});
    submit();
    assert.equal(f.$('#addCartForm').submitted, 1);
}

console.log('QRccart checkout, batch selection/removal, guest verification, configuration and summary passed');
