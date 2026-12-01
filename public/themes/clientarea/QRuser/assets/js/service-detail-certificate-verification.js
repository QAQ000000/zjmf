/**
 * 获取验证信息
 */
function getVerifyInfo() {
    var domainName = $('#domainCurrent').val();
    $.ajax({
        url: '/provision/sslCertFunc',
        data: { id: hostId, func: 'getVerifiedInfo', domainName: domainName },
        type: 'post',
        dataType: 'json',
        success: function (e) {
            $('.verifyDoamin').text('域名验证');
            if (e.status != 200) {
                toastr.error(e.msg, undefined, { escapeHtml: true });
                return false;
            }
            handleVerifyContent(e.data);
        },
    });
}

$('#domainCurrent').change(function () {
    getVerifyInfo();
});

/**
 * 验证信息回显
 * @param data
 */
function handleVerifyContent(data) {
    const domains = Object.values(data.list).map((domain) => {
        const selected = domain.dnsNames === data.info.dnsNames;
        if (selected) $('.domain-info-status').text(domain.status == 2002 ? '已验证' : '待验证');
        const suffix = domain.status == 2001 ? '-待验证' : domain.status == 2002 ? '-已验证' : '';
        return $('<option>')
            .val(domain.dnsNames)
            .text(domain.dnsNames + suffix)
            .prop('selected', selected);
    });
    $('#domainCurrent').empty().append(domains);

    $('.verify_type').removeClass('v-active');

    if (data.info.dcvMethod == 'dns') {
        $('#dnsVerification').addClass('v-active');
        $('#v-operation-text').text('1. 创建DNS解析记录');
        $('#dns-table').css({ display: 'block' });
        $('#file-table').css({ display: 'none' });
        $('#record_type_info').text(data.info.recordType);
        $('#host_record_info').text(data.info.hostRecord);
        $('#record_value_info').text(data.info.hashValue);

        $('#sslVerification').modal('show');
        return;
    }
    $('#fileVerification').addClass('v-active');
    $('#v-operation-text').text('1. 创建文件解析记录');
    $('#dns-table').css({ display: 'none' });
    $('#file-table').css({ display: 'block' });
    $('#file_position').text(data.info.filePath);
    $('#file_name').text(data.info.fileName);
    $('#file_verified').text(data.info.hashValue);

    $('#sslVerification').modal('show');
}
// 选择验证方式
$('#dnsVerification').on('click', function () {
    $('.verify_type').removeClass('v-active');
    $(this).addClass('v-active');
    $('#v-operation-text').text('1. 创建DNS解析记录');
    $('#dns-table').css({ display: 'block' });
    $('#file-table').css({ display: 'none' });

    switchVerifyMode('dns', function (e) {
        if (e.status != 200) {
            toastr.error(e.msg, undefined, { escapeHtml: true });
        }
        getVerifyInfo();
    });
});
$('#fileVerification').on('click', function () {
    $('.verify_type').removeClass('v-active');
    $(this).addClass('v-active');
    $('#v-operation-text').text('1. 上传文件进行验证');
    $('#dns-table').css({ display: 'none' });
    $('#file-table').css({ display: 'block' });

    switchVerifyMode('file', function (e) {
        if (e.status != 200) {
            toastr.error(e.msg, undefined, { escapeHtml: true });
        }
        getVerifyInfo();
    });
});

function switchVerifyMode(verifyMethod = 'dns', fun) {
    var domainName = $('#domainCurrent').val();

    $.ajax({
        url: '/provision/sslCertFunc',
        data: { id: hostId, func: 'replaceDcvMethod', verifyMethod: verifyMethod, domainName: domainName },
        type: 'post',
        dataType: 'json',
        success: function (e) {
            fun(e);
        },
    });
}

// 修改备注
function editSubmit(serverid) {
    $.ajax({
        type: 'POST',
        url: '/host/remark',
        data: {
            id: serverid,
            remark: $('#sslOrderRemarkInput').val(),
        },
        dataType: 'json',
        success: function (data) {
            toastr.success(data.msg, undefined, { escapeHtml: true });
            $('#sslOrderRemark').modal('hide');
            location.reload();
        },
    });
}

//复制 记录类型
var clipboard = new ClipboardJS('#record_typecopy', {
    text: function (trigger) {
        console.log($('#record_type_info').text());
        return $('#record_type_info').text();
    },
    container: document.getElementById('sslVerification'), //弹框里的复制 必须获取焦点
});
clipboard.on('success', function (e) {
    toastr.success(serviceDetailLabel('copy_succeeded'), undefined, { escapeHtml: true });
});
//复制 主机记录
var clipboardT = new ClipboardJS('#host_recordcopy', {
    text: function (trigger) {
        return $('#host_record_info').text();
    },
    container: document.getElementById('sslVerification'),
});
clipboardT.on('success', function (e) {
    toastr.success(serviceDetailLabel('copy_succeeded'), undefined, { escapeHtml: true });
});
//复制 记录值
var clipboardS = new ClipboardJS('#record_valuecopy', {
    text: function (trigger) {
        return $('#record_value_info').text();
    },
    container: document.getElementById('sslVerification'),
});
clipboardS.on('success', function (e) {
    toastr.success(serviceDetailLabel('copy_succeeded'), undefined, { escapeHtml: true });
});
//复制 文件位置
var clipboardS = new ClipboardJS('#file_positioncopy', {
    text: function (trigger) {
        return $('#file_position').text();
    },
    container: document.getElementById('sslVerification'),
});
clipboardS.on('success', function (e) {
    toastr.success(serviceDetailLabel('copy_succeeded'), undefined, { escapeHtml: true });
});
//复制 文件名
var clipboardS = new ClipboardJS('#file_namecopy', {
    text: function (trigger) {
        return $('#file_name').text();
    },
    container: document.getElementById('sslVerification'),
});
clipboardS.on('success', function (e) {
    toastr.success(serviceDetailLabel('copy_succeeded'), undefined, { escapeHtml: true });
});
//复制 文件内容
var clipboardS = new ClipboardJS('#file_verifiedcopy', {
    text: function (trigger) {
        return $('#file_verified').text();
    },
    container: document.getElementById('sslVerification'),
});
clipboardS.on('success', function (e) {
    toastr.success(serviceDetailLabel('copy_succeeded'), undefined, { escapeHtml: true });
});
