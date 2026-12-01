var clickBtnId;
$('.click-btn').click(function () {
    clickBtnId = $(this).attr('data-contract-pdf-id');
});
//删除
$('#deleteContractSub').click(function () {
    var id = clickBtnId;
    $.ajax({
        type: 'delete',
        url: '/contract/delete/' + id,
        success: function (data) {
            if (data.status == 200) {
                toastr.success(data.msg, undefined, { escapeHtml: true });
                location.reload();
            } else {
                toastr.error(data.msg, undefined, { escapeHtml: true });
            }
        },
    });
});

//申请邮件
$('#recipientInfoSub').click(function () {
    $.ajax({
        type: 'POST',
        url: 'contract/post/' + clickBtnId,
        data: {
            id: clickBtnId,
            voucher_id: $('#addressId').val(),
            username: $('#addressName').val(),
            phone: $('#addressPhone').val(),
            detail: $('#addressAddress').val(),
        },
        dataType: 'json',
        success: function (data) {
            if (data.status == 200) {
                if (data.data.invoice_id > 0) {
                    $('#recipientInfo').modal('hide');
                    payamount(data.data.invoice_id);
                } else {
                    location.reload();
                }
            } else {
                toastr.error(data.msg, undefined, { escapeHtml: true });
            }
        },
    });
});

//邮寄信息
$('.seeInformationBtn').click(function () {
    var id = $(this).data('id');
    $.ajax({
        url: '/contract/mail/' + id,
        dataType: 'json',
        type: 'get',
        success: function (res) {
            if (res.status != 200) {
                toastr.error(res.msg, undefined, { escapeHtml: true });
                return false;
            }
            $('#emailInformationT').hide();
            $('#emailInformationN').hide();
            if (res.data.type == 3) {
                $('#emailInformationT').show();
                $('#seeInformation .seeInformationDivN').text(res.msg);
                $('#seeInformation').modal('show');
            }
            if (res.data.type == 4) {
                $('#emailInformationN').show();
                $('#emailInformationN .seeInformationDivN').text(res.data.data.express_company);
                $('#emailInformationN .seeInformationDivT').text(res.data.data.express_order);
                $('#seeInformation').modal('show');
            }
        },
    });
});
