(function () {
    const configs = document.querySelectorAll('script[data-qruser-config="qruser-payment"]');
    const source = configs[configs.length - 1];
    if (!source) return;
    const config = JSON.parse(source.textContent);
    const gateway = source.parentNode.querySelector('[data-qruser-gateway]');
    const paymentContent = $(source.closest('#pay-content, #pay .modal-body') || '#pay .modal-body');
    source.remove();
    const modal = $('#pay');
    let timer = null;
    let mounted = true;
    const disposePrevious = modal.data('qrPaymentDispose');
    if (disposePrevious) disposePrevious();
    modal.data('qrPaymentDispose', dispose);

    function dispose() {
        mounted = false;
        stopPolling();
    }

    function stopPolling() {
        if (timer !== null) clearInterval(timer);
        timer = null;
    }

    function safeDestination(value) {
        if (!value || typeof value !== 'string') return '';
        try {
            const url = new URL(value, location.href);
            return url.protocol === 'http:' || url.protocol === 'https:' ? value : '';
        } catch {
            return '';
        }
    }

    function complete(redirect) {
        const fallback =
            config.hostId === '0'
                ? 'service?groupid=' + encodeURIComponent(config.groupId)
                : 'servicedetail?id=' + encodeURIComponent(config.hostId);
        location.href = safeDestination(redirect) || config.returnUrl || config.invoiceUrl || fallback;
    }

    function startPolling() {
        if (!config.invoiceId) return;
        timer = setInterval(() => {
            $.post('/check_order', { id: config.invoiceId }, (result) => {
                if (mounted && result.status == 1000) {
                    stopPolling();
                    complete(result.data);
                }
            });
        }, 2000);
    }

    function replacePayment(url, data, ready) {
        $.ajax({
            type: 'POST',
            url,
            data,
            success: (markup) => {
                if (!mounted) return;
                stopPolling();
                // The payment endpoint returns Blade and installed gateway markup, including gateway scripts.
                paymentContent.html(markup);
                $('.pay').modal('show');
                if (ready) ready();
            },
        });
    }

    function changeGateway() {
        if (['billing', 'credit', 'verified'].some((page) => location.pathname.includes(page))) {
            refreshInvoice();
            return;
        }
        $.ajax({
            type: 'POST',
            url: '/pay?action=recharge',
            data: {
                amount: $('input[name=amount]').val(),
                payment: $('.select-pay').val(),
                use_credit_limit: 0,
            },
            success: (markup) => {
                if (!mounted) return;
                stopPolling();
                paymentContent.html(markup);
                $('.pay').modal('show');
            },
        });
    }

    function refreshInvoice() {
        const useCredit = $('input[name=use_credit]').prop('checked') ? 1 : 0;
        const payment = $('.select-pay').val();
        paymentContent.html($('#loading-icon').html());
        replacePayment('/pay?action=billing', {
            invoiceid: config.invoiceId,
            use_credit: useCredit,
            payment,
            use_credit_limit: 0,
        });
    }

    window.payNow = function () {
        const wallet = $('.paySelect option:selected').val();
        replacePayment(
            '/pay?action=billing&pay=true',
            {
                invoiceid: config.invoiceId,
                use_credit: wallet == 0 ? 1 : 0,
                payment: $('.select-pay').val(),
                use_credit_limit: wallet == 1 ? 1 : 0,
            },
            () => {
                if (config.creditEnough || config.useCreditLimit) complete();
            },
        );
    };

    $(function () {
        if (!mounted) return;
        const heading = $('#myLargeModalLabel').text('账单 - ' + config.invoiceId);
        if (
            !$('.modal-header .paySelect').length &&
            config.invoiceStatus !== 'Paid' &&
            config.action !== 'recharge'
        ) {
            const wallet = $('<select>')
                .addClass('form-control paySelect')
                .on('change', () => payTypeChange(config.invoiceId));
            wallet.append($('<option>').val('0').text('现金支付'));
            if (config.showCreditLimit) {
                wallet.append(
                    $('<option>').val('1').text('信用额支付').prop('selected', config.useCreditLimit),
                );
            }
            heading.after(wallet);
        }

        if (config.paymentStatus === 'Paid') {
            $('.pay_area_mask').css({ display: 'flex', 'flex-flow': 'column' });
            $('.pay-amount').text('支付成功');
            $('.select-pay,.pay-now,.footer-pay-balance').remove();
        } else if (!(config.creditEnough && config.useCredit) && config.gatewayType) {
            const destination = gateway?.content.textContent || '';
            if (config.gatewayType === 'url' && destination) {
                $('#pay-type #canvas')
                    .empty()
                    .qrcode({ render: 'canvas', width: 200, height: 200, text: destination })
                    .attr('href', safeDestination(destination) || null);
            } else if (config.gatewayType === 'jump' && safeDestination(destination)) {
                window.open(destination, '_blank', 'noopener');
            }
            startPolling();
        }

        modal.off('hidden.bs.modal.qrPayment').on('hidden.bs.modal.qrPayment', () => {
            dispose();
            location.href = location.href.includes('viewbilling')
                ? '/viewbilling?id=' + encodeURIComponent(config.invoiceId)
                : location.href;
        });
        $('#pay .select-pay').off('change.qrPayment').on('change.qrPayment', changeGateway);
        $('#pay-content .select-pay,.use_credit')
            .off('change.qrPayment')
            .on('change.qrPayment', refreshInvoice);
    });
})();
