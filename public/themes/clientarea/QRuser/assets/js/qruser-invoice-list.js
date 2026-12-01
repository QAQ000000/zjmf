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
    //排序样式
    changeStyle();

    function changeStyle() {
        $('.bg-light th.pointer').children().children().css('color', 'rgba(0, 0, 0, 0.1)');
        var sort = qrInvoiceList.sort;
        let orderby = qrInvoiceList.orderby;
        let index, n;
        if (orderby === 'create_time') {
            n = 0;
        } else if (orderby === 'amount') {
            n = 1;
        } else if (orderby === 'status') {
            n = 2;
        }
        if (sort === 'desc') {
            index = 1 + 2 * n;
        } else if (sort === 'asc') {
            index = 0 + 2 * n;
        }
        $('.bg-light th.pointer').children().children().eq(index).css('color', 'rgba(0, 0, 0, 0.8)');
    }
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
