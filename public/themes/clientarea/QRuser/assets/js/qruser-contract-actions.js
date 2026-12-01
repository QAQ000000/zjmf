// 获取接口需要的公共值
var contract_cancel_id;
var contract_id;
var cancel_mail_id;
$(function () {
    $('#signcontractSub').click(function () {
        if ($('.signatureCanvas').width() == undefined) {
            setTimeout(() => {
                $('#signature').jSignature({
                    lineWidth: 1,
                    width: $('#signature').width(),
                    height: 200,
                    cssclass: 'signatureCanvas',
                });
            }, 500);
        }
    });
    // popover提示
    $('span').popover();
});
// 生成img
function jSignatureTest() {
    if ($('#signature').jSignature('getData', 'native').length == 0) {
        // 签名没有数据
        toastr.error('请签名后保存');
        return;
    } else {
        // 生成base64文件
        var datapair = $('#signature').jSignature('getData', 'image');
        // 拼接文件
        var src_base64 = 'data:' + datapair[0] + ',' + datapair[1];
        $('.time-add').html('时间：' + moment(new Date()).format('YYYY年MM月DD日') + '');
        let contract_html = $('.content_html').html();
        let contract_table = $('.enclosure').html();
        $.ajax({
            url: '/contract/contract/' + contract_id,
            type: 'POST',
            data: {
                sign: src_base64,
                content: contract_html,
                enclosure: contract_table,
            },
            success: function (res) {
                let resData = res.data;
                if (res.status != 200) {
                    toastr.error(res.msg, undefined, { escapeHtml: true });
                } else {
                    toastr.success('签名生成成功');
                    location.href = '/contract';
                }
            },
        });
    }
}
// 重置
function reset() {
    $('#signature').jSignature('reset');
}

// 修改甲方信息按钮
$('#afcUpdateBtn').on('click', function () {
    // 变成可输入
    $('#paAddress').removeAttr('disabled');
    $('#paPhone').removeAttr('disabled');
    $('#paEmail').removeAttr('disabled');
    // 切换按钮
    $('#afcCreateBtn').hide();
    $('#afcUpdateBtn').hide();
    $('#afcSaveBtn').show();
    $('#afcCancelBtn').show();
    $('.red-color').show();
});

// 取消
$('#afcCancelBtn').on('click', function () {
    // 变成不可输入
    $('#paAddress').attr('disabled', true);
    $('#paPhone').attr('disabled', true);
    $('#paEmail').attr('disabled', true);
    // 切换按钮
    $('#afcCreateBtn').show();
    $('#afcUpdateBtn').show();
    $('#afcSaveBtn').hide();
    $('#afcCancelBtn').hide();
    $('.red-color').hide();
    // TODO 取消,需要还原地址\电话\邮箱等信息
});

// 保存
$('#afcSaveBtn').on('click', function () {
    // 变成不可输入
    $('#paAddress').attr('disabled', true);
    $('#paPhone').attr('disabled', true);
    $('#paEmail').attr('disabled', true);
    // 切换按钮
    $('#afcCreateBtn').show();
    $('#afcUpdateBtn').show();
    $('#afcSaveBtn').hide();
    $('#afcCancelBtn').hide();
    $.ajax({
        url: '/contract/base_info',
        type: 'POST',
        data: {
            address1: $('#paAddress').val(),
            phonenumber: $('#paPhone').val(),
            email: $('#paEmail').val(),
        },
        success: function (res) {
            if (res.status != 200) {
                toastr.error(res.msg, undefined, { escapeHtml: true });
            } else {
                toastr.success('保存成功');
            }
        },
    });
});

// 确认创建
$('#afcCreateBtn').on('click', function () {
    $('.modal').modal('hide');
});

// 创建合同按钮 TODO 列表渲染后再调试创建合同按钮
$('#afcCreateContractBtn').on('click', function () {
    // 重置按钮
    $('#paAddress').attr('disabled', true);
    $('#paPhone').attr('disabled', true);
    $('#paEmail').attr('disabled', true);
    // 切换按钮
    $('#afcCreateBtn').show();
    $('#afcUpdateBtn').show();
    $('#afcSaveBtn').hide();
    $('#afcCancelBtn').hide();
});

$('#applicationMailingSub').on('click', function () {
    $('#applicationMailing').modal('hide');
    $('#recipientInfo').modal('show');
    $('#addressName').attr('disabled', true);
    $('#addressPhone').attr('disabled', true);
    $('#addressAddress').attr('disabled', true);
});

$('#editAdreessBtn').on('click', function () {
    $('#addressName').removeAttr('disabled');
    $('#addressPhone').removeAttr('disabled');
    $('#addressAddress').removeAttr('disabled');
});

$('#signNowBtn').on('click', function () {
    $('#signModal').modal('show');
});
function contract_cancel(id) {
    contract_cancel_id = id;
}
$('#toVoidSub').on('click', function () {
    $.ajax({
        url: '/contract/cancel/' + contract_cancel_id,
        success: function (res) {
            if (res.status != 200) {
                toastr.error(res.msg, undefined, { escapeHtml: true });
            } else {
                toastr.success('合同已作废');
            }
            location.reload();
        },
    });
});
function nowSign(id) {
    $.ajax({
        url: '/contract/contract_page',
        data: {
            id,
        },
        success: function (res) {
            let resData = res.data;
            if (res.status != 200) {
                toastr.error(res.msg, undefined, { escapeHtml: true });
            } else {
                var checkedArr = [];
                $('.row-checkbox:checked').each(function () {
                    checkedArr.push($(this).data('value'));
                });

                // TODO 创建合同
                $('.content_title').text(resData.contract.name);
                $('.party_addr').text(resData.party.addr);
                $('.party_email').text(resData.party.email);
                $('.party_institutions').text(resData.party.institutions);
                $('.party_phone').text(resData.party.phone);
                $('.party_username').text(resData.party.username);
                $('.party_b_addr').text(resData.party_b.addr);
                $('.party_b_email').text(resData.party_b.email);
                $('.party_b_institutions').text(resData.party_b.institutions);
                $('.party_b_phone').text(resData.party_b.phone);
                $('.party_b_username').text(resData.party_b.username);
                $('#signContractContent').html(resData.contract.content_html);
                if (resData.host.length == 0) {
                    $('.enclosure').hide();
                } else {
                    $('.fj_amount').text(resData.host.amount);
                    $('.fj_description')
                        .empty()
                        .append(
                            ...String(resData.host.description ?? '')
                                .split(/\n|\r/)
                                .flatMap((line, index) =>
                                    index
                                        ? [document.createElement('br'), document.createTextNode(line)]
                                        : [document.createTextNode(line)],
                                ),
                        );
                    $('.fj_name').text(resData.host.name);
                    $('.fj_ordernum').text(resData.host.ordernum);
                    $('.fj_nextduedate').html(moment(resData.host.nextduedate * 1000).format('YYYY-MM-DD'));
                }
                $('.modal').modal('hide');
                $('#signContract').modal('show');
                contract_id = resData.id;
            }
        },
    });
}
// 邮寄信息
function cancel_mail(id) {
    cancel_mail_id = id;
}

// 查看下载
function downloadPdf(id) {
    $.ajax({
        url: '/contract/download/' + id,
        success: function (res) {
            if (res.status != 200) {
                toastr.error(res.msg, undefined, { escapeHtml: true });
            } else {
                window.open(res.data.pdf_address);
            }
        },
    });
}
function generatePdf(id) {
    $.ajax({
        url: '/contract/contract_page',
        data: {
            id,
        },
        success: function (res) {
            let resData = res.data;
            if (res.status != 200) {
                toastr.error(res.msg, undefined, { escapeHtml: true });
            } else {
                // TODO 创建合同
                $('.content_title').text(resData.contract.name);
                $('.party_addr').text(resData.party.addr);
                $('.party_email').text(resData.party.email);
                $('.party_institutions').text(resData.party.institutions);
                $('.party_phone').text(resData.party.phone);
                $('.party_username').text(resData.party.username);
                $('.party_b_addr').text(resData.party_b.addr);
                $('.party_b_email').text(resData.party_b.email);
                $('.party_b_institutions').text(resData.party_b.institutions);
                $('.party_b_phone').text(resData.party_b.phone);
                $('.party_b_username').text(resData.party_b.username);
                $('#signContractContent').html(resData.contract.content_html);
                if (resData.host.length == 0) {
                    $('.enclosure').hide();
                } else {
                    $('.fj_amount').text(resData.host.amount);
                    $('.fj_description')
                        .empty()
                        .append(
                            ...String(resData.host.description ?? '')
                                .split(/\n|\r/)
                                .flatMap((line, index) =>
                                    index
                                        ? [document.createElement('br'), document.createTextNode(line)]
                                        : [document.createTextNode(line)],
                                ),
                        );
                    $('.fj_name').text(resData.host.name);
                    $('.fj_ordernum').text(resData.host.ordernum);
                    $('.fj_nextduedate').html(moment(resData.host.nextduedate * 1000).format('YYYY-MM-DD'));
                }
                let contract_html = $('.content_html').html();
                let contract_table = $('.enclosure').html();
                $.ajax({
                    url: '/contract/contract/' + resData.id,
                    type: 'POST',
                    data: {
                        content: contract_html,
                        enclosure: contract_table,
                        type: 'I',
                    },
                    success: function (res) {
                        if (res.status != 200) {
                            toastr.error(res.msg, undefined, { escapeHtml: true });
                        } else {
                            downloadPdf(id);
                        }
                    },
                });
            }
        },
    });
}
// 立即签订
function ljSign(id) {
    $.ajax({
        url: '/contract/contract',
        type: 'POST',
        data: {
            tplid: id,
        },
        success: function (res) {
            let resData = res.data;
            if (res.status != 200) {
                toastr.error(res.msg, undefined, { escapeHtml: true });
            } else {
                $('.content_title').text(resData.contract.name);
                $('.party_addr').text(resData.party.addr);
                $('.party_email').text(resData.party.email);
                $('.party_institutions').text(resData.party.institutions);
                $('.party_phone').text(resData.party.phone);
                $('.party_username').text(resData.party.username);
                $('.party_b_addr').text(resData.party_b.addr);
                $('.party_b_email').text(resData.party_b.email);
                $('.party_b_institutions').text(resData.party_b.institutions);
                $('.party_b_phone').text(resData.party_b.phone);
                $('.party_b_username').text(resData.party_b.username);
                $('#signContractContent').html(resData.contract.content_html);
                if (resData.host.length == 0) {
                    $('.enclosure').hide();
                } else {
                    $('.fj_amount').text(resData.host.amount);
                    $('.fj_description')
                        .empty()
                        .append(
                            ...String(resData.host.description ?? '')
                                .split(/\n|\r/)
                                .flatMap((line, index) =>
                                    index
                                        ? [document.createElement('br'), document.createTextNode(line)]
                                        : [document.createTextNode(line)],
                                ),
                        );
                    $('.fj_name').text(resData.host.name);
                    $('.fj_ordernum').text(resData.host.ordernum);
                    $('.fj_nextduedate').html(moment(resData.host.nextduedate * 1000).format('YYYY-MM-DD'));
                }
                $('.modal').modal('hide');
                $('#signContract').modal('show');
                contract_id = resData.id;
            }
        },
    });
}
