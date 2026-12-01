var qrInvoiceApplyFilters = JSON.parse(
    Array.from(document.querySelectorAll('script[data-qruser-config="qruser-invoice-apply-filters"]')).pop()
        .textContent,
);
$(function () {
    // 关键字搜索
    $('#searchInp').val(qrInvoiceApplyFilters.keywords);

    $('#searchInp').on('keydown', function (e) {
        if (e.keyCode == 13) {
            location.href =
                'invoicelist?action=invoiceapply&keywords=' +
                $('#searchInp').val() +
                ('&sort=' +
                    qrInvoiceApplyFilters.sort +
                    '&orderby=' +
                    qrInvoiceApplyFilters.orderby +
                    '&page=' +
                    qrInvoiceApplyFilters.page +
                    '&limit=' +
                    qrInvoiceApplyFilters.limit);
        }
    });
    $('#searchIcon').on('click', function () {
        location.href =
            'invoicelist?action=invoiceapply&keywords=' +
            $('#searchInp').val() +
            ('&sort=' +
                qrInvoiceApplyFilters.sort +
                '&orderby=' +
                qrInvoiceApplyFilters.orderby +
                '&page=' +
                qrInvoiceApplyFilters.page +
                '&limit=' +
                qrInvoiceApplyFilters.limit);
    });

    // 排序
    $('.bg-light th:not(.checkbox)').on('click', function () {
        var sort = qrInvoiceApplyFilters.sort;
        location.href =
            'invoicelist?action=invoiceapply&keywords=' +
            encodeURIComponent(qrInvoiceApplyFilters.keywords) +
            '&sort=' +
            (sort == 'desc' ? 'asc' : 'desc') +
            '&orderby=' +
            $(this).attr('prop') +
            ('&page=' + qrInvoiceApplyFilters.page + '&limit=' + qrInvoiceApplyFilters.limit);
    });

    // 多选开具发票
    var headCheckbox = $('input[name="invoiceCheckHead"]');
    var rowCheckbox = $('input[name="invoiceCheckRow"]');
    // [...rowCheckbox].forEach(item => {
    //
    // $(item).removeAttr('checked')
    // })
    var invoice_ids = [];
    headCheckbox.on('change', function () {
        if (headCheckbox.is(':checked')) {
            rowCheckbox.attr('checked', true);
        } else {
            rowCheckbox.attr('checked', false);
        }

        [...rowCheckbox].forEach((item) => {
            invoice_ids.push(item.value);
        });
        //
    });

    rowCheckbox.on('change', function () {
        if ($(this).is(':checked')) {
            invoice_ids.push($(this)[0].value);
        }
    });

    $('#issueBtn').on('click', function () {
        invoice_ids = [];
        $('.row-checkbox:checked').each(function () {
            invoice_ids.push($(this).val());
        });
        if (invoice_ids.length > 0) {
            var params = '';
            invoice_ids.forEach((item) => {
                params += '&invoice_ids[]=' + item;
            });
            location.href = 'invoicelist?action=invoiceapply&type=issue' + params;
        }
    });
});
