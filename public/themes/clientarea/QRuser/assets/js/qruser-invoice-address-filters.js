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
});
