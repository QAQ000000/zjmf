// These actions return the existing server-rendered table fragments.
for (const [action, selector] of [['log_page', '#settings1'], ['billing_page', '#finance']]) {
    $.ajax({
        type: 'get',
        url: '/servicedetail',
        data: { id: qrServiceDetail.id, action },
        success: markup => $(selector).append(markup)
    });
}
