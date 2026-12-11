var qrInvoiceCompanyFilters = JSON.parse(
    Array.from(document.querySelectorAll('script[data-qruser-config="qruser-invoice-company-filters"]')).pop()
        .textContent,
);
$(function () {
    // 排序
    var status = qrInvoiceCompanyFilters.status;
    $('.bg-light th').on('click', function () {
        var sort = qrInvoiceCompanyFilters.sort;
        location.href =
            'invoicecompany?sort=' +
            (sort == 'desc' ? 'asc' : 'desc') +
            '&orderby=' +
            $(this).attr('prop') +
            ('&page=' + qrInvoiceCompanyFilters.page + '&limit=' + qrInvoiceCompanyFilters.limit);
    });
});
