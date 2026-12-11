var qrInvoiceList = JSON.parse(
    Array.from(document.querySelectorAll('script[data-qruser-config="qruser-invoice-list"]')).pop()
        .textContent,
);
$(function () {
    // 排序
    var status = qrInvoiceList.status;
    $('.bg-light th').on('click', function () {
        var sort = qrInvoiceList.sort;
        location.href =
            'invoicelist?sort=' +
            (sort == 'desc' ? 'asc' : 'desc') +
            '&orderby=' +
            $(this).attr('prop') +
            ('&page=' + qrInvoiceList.page + '&limit=' + qrInvoiceList.limit);
    });
});

function payamount(invoiceid) {
    var url = '' + '/pay?action=billing';
    $.ajax({
        type: 'POST',
        data: {
            invoiceid: invoiceid,
        },
        url: url,
        success: function (data) {
            $('#pay .modal-body').html(data);
            $('.pay').modal('show');
        },
    });
}
