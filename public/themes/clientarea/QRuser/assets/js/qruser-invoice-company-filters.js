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
    //排序样式
    changeStyle();
    function changeStyle() {
        $('.bg-light th.pointer').children().children().css('color', 'rgba(0, 0, 0, 0.1)');
        var sort = qrInvoiceCompanyFilters.sort;
        let orderby = qrInvoiceCompanyFilters.orderby;
        let index, n;
        if (orderby === 'id') {
            n = 0;
        } else if (orderby === 'tax_id') {
            n = 1;
        }
        if (sort === 'desc') {
            index = 1 + 2 * n;
        } else if (sort === 'asc') {
            index = 0 + 2 * n;
        }
        $('.bg-light th.pointer').children().children().eq(index).css('color', 'rgba(0, 0, 0, 0.8)');
    }
});
