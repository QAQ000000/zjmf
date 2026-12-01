var qrInvoicePaymentStatus = JSON.parse(
    Array.from(document.querySelectorAll('script[data-qruser-config="qruser-invoice-payment-status"]')).pop()
        .textContent,
);
function getQueryString(name) {
    var reg = new RegExp('(^|&)' + name + '=([^&]*)(&|$)', 'i');
    var r = window.location.search.substr(1).match(reg);
    if (r != null) return unescape(r[2]);
    return null;
}

window.addEventListener('load', function () {
    //来自购物车页面就自动唤醒支付窗口
    var wakeup = getQueryString('wakeup');
    if (wakeup == 1) {
        $('#payamount').click();
        var payStatus = qrInvoicePaymentStatus.status;
        if (payStatus == 'Paid') {
            setTimeout(function () {
                $('#pay').hide();
                $('.modal-backdrop').hide();
                let invoiceid = qrInvoicePaymentStatus.invoiceId;
                $.post('/check_order', { id: qrInvoicePaymentStatus.invoiceId }, function (data) {
                    if (data.status == 1000) {
                        $('#myLargeModalLabel').text('账单 - ' + invoiceid);
                        let destination = null;
                        try {
                            if (typeof data.data === 'string' && data.data) {
                                const parsed = new URL(data.data, location.href);
                                if (parsed.protocol === 'http:' || parsed.protocol === 'https:') destination = parsed.href;
                            }
                        } catch {
                            // The invoice's configured return link is used below.
                        }
                        if (destination) {
                            location.href = destination;
                        } else if (qrInvoicePaymentStatus.returnUrl) {
                            location.href = qrInvoicePaymentStatus.returnUrl;
                        } else if (qrInvoicePaymentStatus.invoiceUrl) {
                            // 账单有回跳地址 优先处理
                            location.href = qrInvoicePaymentStatus.invoiceUrl;
                        } else if (qrInvoicePaymentStatus.hostId == '0') {
                            location.href =
                                'service?groupid=' + encodeURIComponent(qrInvoicePaymentStatus.groupId);
                        } else {
                            location.href = 'servicedetail?id=' + encodeURIComponent(qrInvoicePaymentStatus.hostId);
                        }
                    }
                });
            }, 3000);
        }
    }
});
