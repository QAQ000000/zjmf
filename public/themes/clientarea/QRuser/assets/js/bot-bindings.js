(function () {
    'use strict';
    if (window.qrBotBindings) window.qrBotBindings.destroy();
    const root = document.getElementById('bot-bindings');
    if (!root) return;
    const modal = document.getElementById('botBindingModal');
    const container = root.querySelector('[data-bot-channels]');
    const categories = {invoice: '账单', ticket: '工单', product: '产品', security: '账号安全', account: '账户'};
    let alive = true, busy = false, challenge = null, pollTimer = null;
    const node = (tag, text, className) => {
        const element = document.createElement(tag);
        if (text !== undefined) element.textContent = text;
        if (className) element.className = className;
        return element;
    };
    function error(message, dialog = false) {
        const target = (dialog ? modal : root).querySelector(dialog ? '[data-bot-modal-error]' : '[data-bot-error]');
        target.textContent = message || ''; target.hidden = !message;
        if (message && !dialog) root.hidden = false;
    }
    async function api(path, method = 'GET', data) {
        const csrf = document.querySelector('meta[name="csrf-token"]');
        const response = await fetch('/bots/' + path, {method, credentials: 'same-origin', headers: {
            'Accept': 'application/json', 'Content-Type': 'application/json', 'X-Requested-With': 'XMLHttpRequest',
            ...(csrf ? {'X-CSRF-TOKEN': csrf.content} : {})
        }, ...(data !== undefined ? {body: JSON.stringify(data)} : {})});
        const result = await response.json();
        if (!response.ok || Number(result.status) !== 200) throw new Error(result.msg || '请求失败');
        return result.data;
    }
    async function action(callback, dialog = false) {
        if (busy || !alive) return;
        busy = true; error('', dialog);
        setDisabled(true);
        try { await callback(); }
        catch (failure) { if (alive) error(failure.message, dialog); }
        finally { busy = false; if (alive) setDisabled(false); }
    }
    function setDisabled(disabled) {
        root.querySelectorAll('button,input').forEach(element => { element.disabled = disabled || element.dataset.channelDisabled === '1'; });
        modal.querySelector('[data-bot-confirm]').disabled = disabled;
    }
    function button(text, callback, disabled = false) {
        const element = node('button', text, 'btn btn-outline-primary btn-sm mr-2');
        element.type = 'button'; element.disabled = disabled;
        element.dataset.channelDisabled = disabled ? '1' : '0';
        element.addEventListener('click', callback);
        return element;
    }
    async function load() {
        const channels = await api('bindings');
        if (!alive) return;
        container.replaceChildren(); root.hidden = channels.length === 0;
        for (const channel of channels) {
            const row = node('div', undefined, 'border-top py-3'); row.dataset.platform = channel.platform;
            row.append(node('strong', channel.label + ' · ' + (channel.binding ? channel.binding.display_name : '未绑定')));
            if (!channel.enabled) row.append(node('span', '渠道已停用', 'badge badge-secondary ml-2'));
            const actions = node('div', undefined, 'mt-2');
            if (!channel.binding) actions.append(button('绑定', () => start(channel), !channel.enabled));
            else {
                const options = node('div', undefined, 'my-2');
                const values = {enabled: Boolean(channel.binding.enabled), preferences: {...channel.binding.preferences}};
                const checkbox = (key, text, checked, update) => {
                    const label = node('label', undefined, 'mr-3 mb-1');
                    const input = node('input'); input.type = 'checkbox'; input.checked = checked;
                    input.dataset.preference = key; input.disabled = !channel.enabled;
                    input.dataset.channelDisabled = !channel.enabled ? '1' : '0';
                    input.addEventListener('change', () => action(async () => {
                        const previous = {enabled: values.enabled, preferences: {...values.preferences}};
                        update(input.checked);
                        try { await api(channel.platform + '/binding', 'PUT', values); await load(); }
                        catch (failure) { Object.assign(values, previous); input.checked = checked; throw failure; }
                    }));
                    label.append(input, document.createTextNode(' ' + text)); options.append(label);
                };
                checkbox('enabled', '接收通知', values.enabled, value => { values.enabled = value; });
                for (const [key, text] of Object.entries(categories)) checkbox(key, text, Boolean(values.preferences[key]), value => { values.preferences[key] = value; });
                row.append(options);
                actions.append(button('测试', () => action(async () => {
                    await api(channel.platform + '/test', 'POST');
                    if (alive) window.toastr?.success('测试消息已提交');
                }), !channel.enabled));
                actions.append(button('解绑', () => {
                    if (window.confirm('解除 ' + channel.label + ' 绑定？')) action(async () => {
                        await api(channel.platform + '/binding', 'DELETE'); await load();
                    });
                }));
            }
            row.append(actions); container.append(row);
        }
    }
    function close() {
        clearTimeout(pollTimer); challenge = null;
        modal.querySelector('[data-bot-confirm]').hidden = true;
    }
    function start(channel) {
        return action(async () => {
            const data = await api(channel.platform + '/challenges', 'POST');
            if (!alive) return;
            const url = new URL(data.url);
            if (url.protocol !== 'https:') throw new Error('绑定地址无效');
            challenge = {...data, status: 'pending'};
            modal.querySelector('[data-bot-link]').href = url.href;
            modal.querySelector('[data-bot-link]').textContent = '打开 ' + channel.label;
            modal.querySelector('[data-bot-account]').textContent = '';
            modal.querySelector('[data-bot-status]').textContent = '等待机器人验证';
            modal.querySelector('[data-bot-confirm]').hidden = true; error('', true);
            window.jQuery(modal).modal('show'); schedule();
        });
    }
    function schedule() {
        clearTimeout(pollTimer);
        if (alive && challenge?.status === 'pending') pollTimer = setTimeout(poll, 2000);
    }
    async function poll() {
        const id = challenge?.id;
        if (!alive || !id) return;
        try {
            const data = await api('challenges/' + id);
            if (!alive || challenge?.id !== id) return;
            challenge = {...challenge, ...data};
            modal.querySelector('[data-bot-account]').textContent = data.display_name || '';
            modal.querySelector('[data-bot-status]').textContent = {pending: '等待机器人验证', verified: '请确认绑定账号', expired: '绑定已过期', confirmed: '已绑定', cancelled: '绑定已失效'}[data.status] || '';
            modal.querySelector('[data-bot-confirm]').hidden = data.status !== 'verified'; schedule();
        } catch (failure) { if (alive && challenge?.id === id) error(failure.message, true); }
    }
    const confirm = () => action(async () => {
        if (challenge?.status !== 'verified') return;
        await api('challenges/' + challenge.id + '/confirm', 'POST');
        if (!alive) return;
        window.jQuery(modal).modal('hide'); close(); await load();
    }, true);
    modal.querySelector('[data-bot-confirm]').addEventListener('click', confirm);
    window.jQuery(modal).on('hidden.bs.modal.bot-bindings', close);
    const controller = {destroy() {
        alive = false; close();
        window.jQuery(modal).off('.bot-bindings');
        modal.querySelector('[data-bot-confirm]').removeEventListener('click', confirm);
        window.removeEventListener('pagehide', controller.destroy);
    }};
    window.qrBotBindings = controller; window.addEventListener('pagehide', controller.destroy);
    action(load);
})();
