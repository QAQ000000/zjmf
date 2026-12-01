$('#domainVerification').on('blur', function () {
    let verificationText = '';
    var arrtwo = [];
    var arr = $(this)
        .val()
        .split('\n')
        .map((item) => {
            if (item.replace(/\s+/g, '') != '') arrtwo.push(item);
        });
    var ary = arrtwo;
    var nary = ary.sort();
    for (var i = 0; i < ary.length; i++) {
        if (nary[i] == nary[i + 1]) {
            // alert("数组重复内容："+nary[i]);
            verificationText += ` ${nary[i]},`;
        }
    }
    $('#currentNum').text(arrtwo.length);
    if ($('#domainNum').text() == arrtwo.length) {
        $(this).removeClass('borderRed');
    } else {
        $(this).addClass('borderRed');
    }
    if (verificationText != '')
        toastr.error(verificationText.slice(0, verificationText.length - 1) + '域名重复', undefined, {
            escapeHtml: true,
        });
});

let isCompanyInfo = 0;
var hostId = qrServiceDetail.hostId;
var domainStatus = qrServiceDetail.domainStatus;
var timer;

// 状态为未付款时， 轮询
if (domainStatus == 'Pending') {
    var timer = setInterval(function () {
        $.ajax({
            url: '/getHostStatus',
            data: { hid: hostId },
            type: 'get',
            dataType: 'json',
            success: function (e) {
                if (e.status != 200) {
                    clearInterval(timer);
                }
                if (e.data == 1) {
                    clearInterval(timer);
                    location.reload();
                }
            },
        });
    }, 3000);
}

$('.sslIncompleteStep button').attr('disabled', true);
$('.sslCompletedStep button').attr('disabled', true);
// 签发提交
$('#issueApply').click(function () {
    let _that = $(this);
    let text = $(this).text();
    $(this)
        .text(text)
        .prepend('<i class="bx bx-loader bx-spin font-size-16 align-middle mr-2"  style="color:#fff;"></i>');
    $.ajax({
        url: '/provision/sslCertFunc',
        data: $('#issus_form').serialize(),
        type: 'post',
        dataType: 'json',
        success: function (e) {
            _that.text(text);
            if (e.status != 200) {
                toastr.error(e.msg, undefined, { escapeHtml: true });
                return false;
            }
            toastr.success(e.msg, undefined, { escapeHtml: true });
            setTimeout(function () {
                location.reload();
            }, 2000);
        },
    });
});
$('#downSslCert').click(function () {
    let _that = $(this);
    let text = $(this).text();
    $(this)
        .text(text)
        .prepend('<i class="bx bx-loader bx-spin font-size-16 align-middle mr-2" style="color:#fff;"></i>');
    $.ajax({
        url: '/provision/sslCertFunc',
        data: { id: hostId, func: 'downloadCert' },
        type: 'post',
        success: function (e) {
            _that.text(text);
            if (e.status != 200) {
                toastr.error(e.msg, undefined, { escapeHtml: true });
                return false;
            }
            window.open(e.data.path + hostId);
        },
    });
});
// 域名验证 获取验证所需信息
$('.verifyDoamin').click(function () {
    let text = $(this).text();
    $(this)
        .text(text)
        .prepend('<i class="bx bx-loader bx-spin font-size-16 align-middle mr-2"  style="color:#fff;"></i>');
    getVerifyInfo();
});
// 取消审核
$('#cancelIssueOrder').click(function () {
    let _that = $(this);
    let text = $(this).text();
    $(this).text(text).prepend('<i class="bx bx-loader bx-spin font-size-16 align-middle mr-2"></i>');
    $.ajax({
        url: '/provision/sslCertFunc',
        data: { id: hostId, func: 'cancelVerify' },
        type: 'post',
        dataType: 'json',
        success: function (e) {
            _that.text(text);
            if (e.status != 200) {
                toastr.error(e.msg, undefined, { escapeHtml: true });
                return false;
            }
            toastr.success(e.msg, undefined, { escapeHtml: true });
            setTimeout(function () {
                location.reload();
            }, 2000);
        },
    });
});

/*
 * 签发是 企业信息是否必填，以及 csr 算法的提示信息
 */
$('.issueCertBtn').click(function () {
    let _that = $(this);
    let text = $(this).text();
    if (_that.hasClass('btn-ssl')) {
        $(this).text(text).prepend('<i class="bx bx-loader bx-spin font-size-16 align-middle mr-2"></i>');
    } else {
        $(this)
            .text(text)
            .prepend(
                '<i class="bx bx-loader bx-spin font-size-16 align-middle mr-2" style="color:#fff;"></i>',
            );
    }
    issueBeforeCheckInfo(function (e) {
        _that.text(text);
        if (e.status != 200) {
            toastr.error(e.msg, undefined, { escapeHtml: true });
            return false;
        }
        // 企业信息是否必填
        var is_companyInfo = e.data.is_companyInfo;
        isCompanyInfo = e.data.is_companyInfo;
        for (let item of $('.verificationDiv_t')[0].children) {
            if (is_companyInfo == 0) {
                item.children[0].classList.remove('redStar');
            } else {
                item.children[0].classList.add('redStar');
            }
        }

        if (is_companyInfo == 0) {
            $('.company-box').hide();
        }
        // csr提示信息
        var algorithm_tips = e.data.algorithm_tips;
        if (algorithm_tips != '') {
            $('#algorithmTips')[0].placeholder = algorithm_tips;
        } else {
            $('#algorithmTips')[0].placeholder = '';
        }
        $('#sslIssue').modal('show');
        if (e.data.flex_num == 1) {
            $('#issueDomainTow').hide();
        }
        if (e.data.flex_num > 1) {
            $('#issueDomainTow').show();
        }
        $('#domainNum').text(e.data.flex_num - 1);
        var arrtwo = [];
        var arr = $('#domainVerification')
            .val()
            .split('\n')
            .map((item) => {
                if (item.replace(/\s+/g, '') != '') arrtwo.push(item);
            });
        $('#currentNum').text(arrtwo.length);
    });
});
// 检查验证状态
$('#inspectVerifyStatus').click(function () {
    let _that = $(this);
    let text = $(this).text();
    $(this)
        .text(text)
        .prepend('<i class="bx bx-loader bx-spin font-size-16 align-middle mr-2"  style="color:#fff;"></i>');
    $.ajax({
        url: '/provision/sslCertFunc',
        data: { id: hostId, func: 'getVerifiedStatus' },
        type: 'post',
        dataType: 'json',
        success: function (e) {
            _that.text(text);
            if (e.status != 200) {
                toastr.error(e.msg, undefined, { escapeHtml: true });
                return false;
            }
            toastr.success(e.msg, undefined, { escapeHtml: true });
            setTimeout(function () {
                location.reload();
            }, 2000);
        },
    });
});

function issueBeforeCheckInfo(fun) {
    $.ajax({
        url: '/provision/sslCertFunc',
        data: { id: hostId, func: 'issueBeforeCheckInfo' },
        type: 'post',
        dataType: 'json',
        success: function (e) {
            fun(e);
        },
    });
}
