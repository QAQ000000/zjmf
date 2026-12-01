var qrContractHost = JSON.parse(
    Array.from(document.querySelectorAll('script[data-qruser-config="qruser-contract-host"]')).pop()
        .textContent,
);
// 创建时需要的hid
var create_hid;
var contract_id;
var contract_html;
$(function () {
    if (getQueryVariable('type')) {
        $("#statusSel option[value='" + getQueryVariable('type') + "']").attr('selected', 'selected');
    }
    if (getQueryVariable('start_time')) {
        $('#startTime').val(moment(getQueryVariable('start_time') * 1000).format('YYYY-MM-DD'));
    }
    if (getQueryVariable('end_time')) {
        $('#endTime').val(moment(getQueryVariable('end_time') * 1000).format('YYYY-MM-DD'));
    }
    // popover提示
    $('span').popover();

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
        $.ajax({
            url: '/contract/contract',
            type: 'POST',
            data: {
                hid: create_hid,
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
                        $('.fj_nextduedate').html(
                            moment(resData.host.nextduedate * 1000).format('YYYY-MM-DD'),
                        );
                    }
                    $('.modal').modal('hide');
                    $('#signContract').modal('show');
                    contract_id = resData.id;
                }
            },
        });
    });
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
    // 双击关联合同
    $('.relatedContract').dblclick(function () {
        // TODO 新开地址打开pdf
        window.open('');
    });
    $('#signContract').on('hidden.bs.modal', function () {
        location.reload();
    });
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
    // 生成base64文件
    // var datapair = $("#signature").jSignature("getData", "image")

    // var img = new Image();
    // 拼接文件
    // img.src = "data:" + datapair[0] + "," + datapair[1]
    // $("#image").empty();
    // $(img).appendTo($("#image"))
}
// 重置
function reset() {
    $('#signature').jSignature('reset');
}

// 创建合同
function createContract(hid) {
    create_hid = hid;
    $('#afcModal').modal('show');
    // 重置按钮
    $('#paAddress').attr('disabled', true);
    $('#paPhone').attr('disabled', true);
    $('#paEmail').attr('disabled', true);
    // 切换按钮
    $('#afcCreateBtn').show();
    $('#afcUpdateBtn').show();
    $('#afcSaveBtn').hide();
    $('#afcCancelBtn').hide();
}

// 每页条数
$('#limitSel').blur(function () {
    var limit = 'limit=' + this.value;
    window.location.href = 'contracthost?' + limit;
});
// 关键词搜索
$('#keywords').val(qrContractHost.keywords);
$('#keywords').on('keydown', function (e) {
    if (e.keyCode == 13) {
        searchAll();
    }
});
$('#searchIcon').on('click', function (e) {
    searchAll();
});
$('.clear-search').on('click', function () {
    location.href = '/contracthost';
});
// 条件搜索
function searchAll() {
    let startTime =
        $('#startTime').val() == ''
            ? $('#startTime').val()
            : new Date($('#startTime').val()).getTime() / 1000;
    let endTime =
        $('#endTime').val() == '' ? $('#endTime').val() : new Date($('#endTime').val()).getTime() / 1000;
    location.href =
        '/contracthost?' +
        'keywords=' +
        $('#keywords').val() +
        ('&page=' + qrContractHost.page + '&limit=' + qrContractHost.limit + '&type=') +
        $('#statusSel option:selected').val() +
        '&start_time=' +
        startTime +
        '&end_time=' +
        endTime +
        '';
}
function getQueryVariable(variable) {
    var query = window.location.search.substring(1);
    var vars = query.split('&');
    for (var i = 0; i < vars.length; i++) {
        var pair = vars[i].split('=');
        if (pair[0] == variable) {
            return pair[1];
        }
    }
    return false;
}
