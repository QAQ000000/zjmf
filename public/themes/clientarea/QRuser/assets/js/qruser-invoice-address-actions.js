function deleteShippingAddress(id) {
    $.ajax({
        type: 'DELETE',
        url: '' + '/voucher/voucherpost',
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

function defaultShippingAddress(id, isDefault) {
    if (isDefault == '1') return;
    const obj = {
        id,
        default: 1,
    };
    $.ajax({
        type: 'post',
        url: '' + '/voucher/voucherdefaultpost',
        data: obj,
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
