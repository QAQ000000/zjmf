(function ($) {
    'use strict';
    function init(form) {
        if (!form || form.dataset.ready) return;
        form.dataset.ready = '1';
        const find = selector => form.querySelector(selector);
        const single = form.dataset.host;
        const amount = find(single ? '#cycle-amount' : '.renewAmount');
        const submit = find('button[type="submit"]');
        const submitLabel = submit.textContent;
        const input = find('[data-promo-input]');
        const apply = find('[data-apply-promo]');
        const remove = find('[data-remove-promo]');
        const summary = find('[data-promo-summary]');
        const error = find('[data-promo-error]');
        const currency = find('[data-renew-promo]').dataset.currency;
        const code = form.elements.renew_promo;
        const quote = form.elements.renew_quote;
        const source = form.elements.renew_invoice;
        const empty = !find(single ? 'input[name="billingcycles"]' : '.hostid');
        let pending = null;
        let failed = !!input.value;
        let sending = false;

        function refresh() {
            const busy = !!pending || sending;
            submit.disabled = !!(empty || busy || failed || ((input.value.trim() || source) && !quote.value));
            input.readOnly = !!code.value || busy;
            apply.hidden = !!code.value;
            apply.disabled = busy || empty;
            remove.hidden = !code.value && !failed;
            remove.disabled = sending || empty;
            form.setAttribute('aria-busy', String(busy));
        }
        function warn(message) {
            failed = true;
            error.textContent = message || '报价失败，请重新选择周期或重试';
            error.hidden = false;
            summary.hidden = true;
            amount.textContent = '—';
            code.value = quote.value = '';
        }
        function requestPrice(useCode) {
            if (pending) pending.abort();
            code.value = quote.value = '';
            error.hidden = true;
            failed = false;
            form.querySelectorAll('[data-line-discount]').forEach(node => node.hidden = true);
            const data = {host_ids: [], cycles: {}, renew_promo: useCode ? input.value.trim() : ''};
            if (useCode && source) data.renew_invoice = source.value;
            if (single) {
                const radio = find('input[name="billingcycles"]:checked');
                const label = radio.closest('label');
                find('#billingcycle').textContent = label.dataset.billingcycle;
                find('[data-renew-end-display]').textContent = label.dataset.renewEnd;
                data.host_ids.push(single);
                data.cycles[single] = radio.value;
                if (!useCode) {
                    amount.textContent = label.dataset.amount;
                    summary.hidden = true;
                    refresh();
                    return;
                }
            } else {
                form.querySelectorAll('.hostid').forEach(node => {
                    data.host_ids.push(node.value);
                    data.cycles[node.value] = node.closest('tr').querySelector('.cycles').value;
                });
            }
            summary.hidden = false;
            summary.textContent = '正在计算续费金额…';
            amount.textContent = '—';
            pending = $.ajax({type: 'POST', url: '/host/batchrenewpage', data, dataType: 'json', timeout: 15000});
            refresh();
            pending.done(response => {
                const result = response?.data;
                if (response?.status != 200 || !result?.hosts?.length || result.hosts.length !== data.host_ids.length || (useCode && !result.renew_quote)) {
                    warn(response?.msg);
                    return;
                }
                if (!single) result.hosts.forEach(item => {
                    const row = form.elements['cycles[' + item.id + ']'].closest('tr');
                    row.querySelector('.nextduedate_renew').textContent = moment(item.nextduedate_renew * 1000).format('YYYY-MM-DD HH:mm');
                    const line = row.querySelector('[data-line-discount]');
                    if (Number(item.promo_discount) > 0) {
                        line.hidden = false;
                        line.textContent = `减 ${currency}${item.promo_discount}，实付 ${currency}${item.payable}`;
                    }
                });
                amount.textContent = result.total;
                summary.hidden = !useCode;
                if (useCode) {
                    code.value = data.renew_promo;
                    quote.value = result.renew_quote;
                    summary.textContent = `原价 ${currency}${result.original_total}，本次优惠 ${currency}${result.promo_discount}`;
                }
            }).fail((_, status) => {
                if (status !== 'abort') warn();
            }).always(() => {
                pending = null;
                refresh();
            });
        }
        find('[data-open-promo]').onclick = function () {
            this.hidden = true;
            find('[data-promo-panel]').hidden = false;
            input.focus();
        };
        apply.onclick = () => {
            if (!input.value.trim()) return input.focus();
            requestPrice(true);
        };
        remove.onclick = () => {
            input.value = '';
            requestPrice(false);
        };
        input.oninput = () => {
            if (!empty && failed && !input.value.trim()) requestPrice(false);
            else refresh();
        };
        input.onkeydown = event => {
            if (event.key === 'Enter') {
                event.preventDefault();
                if (!code.value) apply.click();
            }
        };
        $(form).on('change', '.cycles, input[name="billingcycles"]', () => requestPrice(!!(code.value || (pending && input.value.trim()))));
        if (find('.goBack')) find('.goBack').onclick = () => history.back();
        form.addEventListener('submit', event => {
            if (submit.disabled || sending) return event.preventDefault();
            sending = true;
            submit.textContent = '提交中…';
            refresh();
        });
        form.restoreRenewal = () => {
            sending = false;
            submit.textContent = submitLabel;
            if (!empty && (code.value || pending)) requestPrice(!!input.value.trim());
            else refresh();
        };
        refresh();
    }
    window.qrRenewForm = init;
    init(document.getElementById('batchRenew'));
    window.addEventListener('pageshow', event => {
        if (event.persisted) document.querySelectorAll('[data-renew-form]').forEach(form => form.restoreRenewal?.());
    });
})(jQuery);
