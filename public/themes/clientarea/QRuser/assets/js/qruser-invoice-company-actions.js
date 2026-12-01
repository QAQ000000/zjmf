function delTitle(id) {

    $.ajax({
        type: 'DELETE',
        url: '/voucher/voucherinfo',
        data: {
            id,
        },
        success: function (data) {
            if (data.status !== 200) {
                toastr.error(data.msg, undefined, { escapeHtml: true });
                return;
            }
            toastr.success(data.msg, undefined, { escapeHtml: true });
            location.reload();
        },
    });
}
