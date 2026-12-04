(function () {
    'use strict';

    const selector = '[data-captcha-purpose]';
    const states = new WeakMap();
    const geetestUrl = 'https://static.geetest.com/v4/gt4.js';
    let sdk;

    function loadGeetest(url) {
        if (url !== geetestUrl) return Promise.reject(new Error('Invalid captcha provider'));
        if (!sdk) {
            sdk = new Promise((resolve, reject) => {
                const script = document.createElement('script');
                script.src = url;
                script.onload = () => typeof window.initGeetest4 === 'function' ? resolve(window.initGeetest4) : reject();
                script.onerror = reject;
                document.head.appendChild(script);
            }).catch(error => {
                sdk = null;
                throw error;
            });
        }
        return sdk;
    }

    function proof(value) {
        const result = {};
        for (const key of ['lot_number', 'captcha_output', 'pass_token', 'gen_time']) {
            const field = value && value[key];
            if (typeof field !== 'string' && !(key === 'gen_time' && Number.isInteger(field))) return '';
            if (String(field).trim() === '') return '';
            result[key] = field;
        }
        return JSON.stringify(result);
    }

    function currentPurpose(root) {
        const purpose = root.dataset.captchaPurpose;
        if (purpose === 'allow_login_email_captcha') {
            const account = root.closest('form')?.querySelector('[name="email"]:not(:disabled)')?.value.trim();
            if (account && !account.includes('@')) return 'allow_login_id_captcha';
        }
        return purpose;
    }

    function accountFor(root, purpose) {
        const form = root.closest('form');
        if (!form) return '';
        const field = /phone|sms|login_code/.test(purpose) ? 'phone' : 'email';
        return form.querySelector('[name="' + field + '"]:not(:disabled)')?.value.trim() || '';
    }

    function mount(root) {
        if (states.has(root)) return states.get(root);
        const fields = {
            image: root.querySelector('[data-captcha-image]'),
            input: root.querySelector('[name="captcha"]'),
            payload: root.querySelector('[name="captcha_payload"]'),
            instance: root.querySelector('[name="captcha_instance"]'),
            widget: root.querySelector('[data-captcha-widget]'),
            show: root.querySelector('[data-captcha-show]'),
            retry: root.querySelector('[data-captcha-retry]'),
        };
        const id = Array.from(crypto.getRandomValues(new Uint8Array(16)), byte => byte.toString(16).padStart(2, '0')).join('');
        const state = {root, fields, id, revision: 0};
        states.set(root, state);
        root.querySelector('[data-captcha-refresh]').addEventListener('click', () => refresh(state));
        fields.retry.addEventListener('click', () => refresh(state));
        fields.show.addEventListener('click', () => state.widget?.showCaptcha());
        return state;
    }

    function updateFields(state) {
        const {root, fields, driver, required} = state;
        const active = required && root.getClientRects().length > 0;
        fields.input.disabled = !active || driver !== 'image';
        fields.payload.disabled = !active || driver !== 'geetest';
        fields.instance.disabled = !active || driver !== 'image';
    }

    function setVisible(root, visible) {
        root.querySelector('[data-captcha-layout]').hidden = !visible;
        root.querySelector('[data-captcha-content]').hidden = !visible;
        if (root.hasAttribute('data-captcha-cart')) root.classList.toggle('col-sm-6', visible);
    }

    async function refresh(state, forced = false) {
        const {root, fields, id} = state;
        const purpose = currentPurpose(root);
        const account = accountFor(root, purpose);
        const revision = ++state.revision;
        state.purpose = purpose;
        state.lookupAccount = account;
        state.widget?.reset?.();
        state.widget?.destroy?.();
        state.widget = null;
        fields.input.value = fields.payload.value = '';
        fields.widget.replaceChildren();
        fields.show.hidden = fields.retry.hidden = true;
        fields.image.removeAttribute('src');
        fields.image.closest('[data-captcha-picture]').hidden = true;
        fields.instance.value = id;
        state.driver = null;
        const params = new URLSearchParams({format: 'json', name: purpose, captcha_instance: id});
        if (account) params.set('account', account);
        try {
            const response = await fetch('/verify?' + params, {
                credentials: 'same-origin', cache: 'no-store', headers: {Accept: 'application/json'},
            });
            const result = await response.json();
            if (state.revision !== revision || !root.isConnected) return;
            if (!response.ok || result.status !== 200 || !result.data) throw new Error('Challenge unavailable');
            const {required, driver, challenge} = result.data;
            state.required = required === true;
            setVisible(root, state.required);
            if (!state.required) return;
            if (driver === 'image' && /^data:image\/png;base64,[a-z0-9+/]+={0,2}$/i.test(challenge.image || '')) {
                fields.image.src = challenge.image;
                fields.image.closest('[data-captcha-picture]').hidden = false;
                state.driver = driver;
                return;
            }
            if (driver !== 'geetest') throw new Error('Unsupported captcha');
            const init = await loadGeetest(challenge.script_url);
            if (state.revision !== revision || !root.isConnected) return;
            const product = ['float', 'popup', 'bind'].includes(challenge.product) ? challenge.product : 'float';
            let initializationFailed = false;
            function initializationError() {
                if (state.revision !== revision || !root.isConnected) return;
                initializationFailed = true;
                state.driver = null;
                fields.payload.value = '';
                fields.show.hidden = true;
                fields.retry.hidden = false;
                updateFields(state);
            }
            init({
                captchaId: challenge.captcha_id, product, protocol: 'https://',
                // The SDK's default outage widget can report success without a valid proof.
                offlineCb: initializationError, onError: initializationError,
            }, widget => {
                if (state.revision !== revision || !root.isConnected || initializationFailed) {
                    widget.destroy?.();
                    return;
                }
                state.widget = widget;
                if (product === 'bind') fields.show.hidden = false;
                else widget.appendTo(fields.widget);
                widget.onSuccess(() => {
                    if (state.revision === revision && !initializationFailed) fields.payload.value = proof(widget.getValidate());
                });
                widget.onError?.(initializationError);
            });
            if (!initializationFailed) state.driver = driver;
        } catch {
            if (state.revision !== revision) return;
            setVisible(root, forced || state.required);
            fields.retry.hidden = false;
        } finally {
            if (state.revision === revision) updateFields(state);
        }
    }

    function find(purpose, scope = document, suffix = '') {
        return Array.from(scope.querySelectorAll(selector)).find(root =>
            root.dataset.captchaPurpose === purpose && (!suffix || root.dataset.captchaSuffix === suffix)
            && (scope !== document || suffix || root.getClientRects().length > 0));
    }

    function after(purpose, scope, result) {
        const root = typeof purpose === 'string' ? find(purpose, scope || document) : purpose;
        if (!root) return;
        const state = mount(root);
        if (result?.require_captcha === true || state.required) return refresh(state, result?.require_captcha === true);
    }

    function sync() {
        document.querySelectorAll(selector).forEach(root => {
            const visible = root.getClientRects().length > 0;
            if (!visible && !states.has(root)) return;
            const state = mount(root);
            if (visible && (!state.revision || state.purpose !== currentPurpose(root))) refresh(state);
            updateFields(state);
        });
    }

    function start() {
        sync();
        let scheduled = false;
        new MutationObserver(() => {
            if (scheduled) return;
            scheduled = true;
            requestAnimationFrame(() => {
                scheduled = false;
                sync();
            });
        }).observe(document.body, {subtree: true, childList: true, attributes: true, attributeFilter: ['style', 'class', 'hidden']});
        document.addEventListener('change', event => {
            if (!event.target.matches('[name="email"], [name="phone"]')) return;
            event.target.closest('form')?.querySelectorAll(selector).forEach(root => {
                if (!root.getClientRects().length) return;
                const state = mount(root);
                const purpose = currentPurpose(root);
                if (state.purpose !== purpose || state.lookupAccount !== accountFor(root, purpose)) refresh(state);
            });
        });
        document.addEventListener('submit', event => {
            event.target.querySelectorAll(selector).forEach(root => {
                if (states.has(root)) updateFields(states.get(root));
            });
        }, true);
    }

    window.ZjmfCaptcha = {
        values(purpose, scope = document, suffix = '') {
            const root = typeof purpose === 'string' ? find(purpose, scope, suffix) : purpose;
            if (!root) return {};
            const {fields, driver} = mount(root);
            if (driver === 'geetest') return {captcha_payload: fields.payload.value};
            if (driver === 'image') return {captcha: fields.input.value, captcha_instance: fields.instance.value};
            return {};
        },
        refresh(purpose, suffix = '') {
            const root = find(purpose, document, suffix);
            if (root) return refresh(mount(root));
        },
        after,
    };
    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', start, {once: true});
    else start();
})();
