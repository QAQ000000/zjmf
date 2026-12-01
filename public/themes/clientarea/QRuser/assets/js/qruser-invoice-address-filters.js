var qrInvoiceAddressFilters = JSON.parse(
    Array.from(document.querySelectorAll('script[data-qruser-config="qruser-invoice-address-filters"]')).pop()
        .textContent,
);
$(function () {
    // 排序
    var status = qrInvoiceAddressFilters.status;
    $('.bg-light th').on('click', function () {
        var sort = qrInvoiceAddressFilters.sort;
        location.href =
            'invoiceaddress?sort=' +
            (sort == 'desc' ? 'asc' : 'desc') +
            '&orderby=' +
            $(this).attr('prop') +
            ('&page=' + qrInvoiceAddressFilters.page + '&limit=' + qrInvoiceAddressFilters.limit);
    });
    //排序样式
    changeStyle();
    function changeStyle() {
        $('.bg-light th.pointer').children().children().css('color', 'rgba(0, 0, 0, 0.1)');
        var sort = qrInvoiceAddressFilters.sort;
        let orderby = qrInvoiceAddressFilters.orderby;
        let index, n;
        if (orderby === 'id') {
            n = 0;
        }
        if (sort === 'desc') {
            index = 1 + 2 * n;
        } else if (sort === 'asc') {
            index = 0 + 2 * n;
        }
        $('.bg-light th.pointer').children().children().eq(index).css('color', 'rgba(0, 0, 0, 0.8)');
    }
});
