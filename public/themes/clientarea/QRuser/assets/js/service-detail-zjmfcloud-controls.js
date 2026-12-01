$(function () {
    $('.nav-tabs-custom').find('.nav-item').find('a').removeClass('active');
    $('.nav-tabs-custom').find('.nav-item').eq(0).find('a').addClass('active');
    // 暂停状态悬浮原因
    $('.container-fluid').on('mouseover', '.status-suspended', function () {
        $('.xf-bg').show();
    });
    $('.container-fluid').on('mouseout', '.status-suspended', function () {
        $('.xf-bg').hide();
    });
});
//点击更多信息
function isShowConfiguration(first = true) {
    let time = 0;
    if (first) {
        time = 500;
    }
    for (let i = 0; i < 99; i++) {
        if (i > 3) {
            $('.configuration').eq(i).toggle(time);
        }
    }
    $('.configuration-btn-down').toggleClass('isClick');
    $('.configuration-btn-down').text('查看更多信息');
    $('.configuration-btn-down.isClick').text('收起更多信息');
    if ($('.configuration_list').length < 4) {
        $('.configuration-btn-down').hide();
    }
}
isShowConfiguration(false);
// var showPWd = true
$(function () {
    // 复制IP
    var clipboard1 = new ClipboardJS('#btnCopyIP', {
        text: function (trigger) {
            return $('#copyIPContent').text();
            // return $("#copyIPOne").text()
        },
    });
    clipboard1.on('success', function (e) {
        toastr.success(serviceDetailLabel('copy_succeeded'), undefined, { escapeHtml: true });
    });

    // 一个ip时，不弹框，复制ip
    var clipboard = new ClipboardJS('.copyOneIp', {
        text: function (trigger) {
            return $('#copyOneIp').text();
        },
    });
    clipboard.on('success', function (e) {
        toastr.success(serviceDetailLabel('copy_succeeded'), undefined, { escapeHtml: true });
    });

    // 查看密码
    // $('#copyPwdContent').hide()
    // $('#hidePwdBox').hide()

    // 复制密码
    var clipboard2 = new ClipboardJS('.btnCopyPwd', {
        text: function (trigger) {
            return $('#copyPwdContent').text();
        },
    });
    clipboard2.on('success', function (e) {
        toastr.success(serviceDetailLabel('copy_succeeded'), undefined, { escapeHtml: true });
    });
});
// function togglePwd() {
//   showPWd = !showPWd

//   if (showPWd) {
// $('#copyPwdContent').show()
// $('#hidePwdBox').hide()
//   }
//   if (!showPWd) {
// $('#copyPwdContent').hide()
// $('#hidePwdBox').show()
//   }
// }

function togglePanelPasswd() {
    if ($('#hidePanelPasswd').is(':hidden')) {
        $('#hidePanelPasswd').show();
        $('#panelPasswd').hide();
    } else {
        $('#hidePanelPasswd').hide();
        $('#panelPasswd').show();
    }
}

// 远程地址 建站解析
// 复制授权码
var clipboardnat_aclBox = new ClipboardJS('#btnCopyaclBox', {
    text: function (trigger) {
        return $('#nat_aclBox').text();
    },
});
clipboardnat_aclBox.on('success', function (e) {
    toastr.success(serviceDetailLabel('copy_succeeded'), undefined, { escapeHtml: true });
});

// 复制授权码
var clipboardnat_webBox = new ClipboardJS('#btnCopywebBox', {
    text: function (trigger) {
        return $('#nat_webBox').text();
    },
});
clipboardnat_webBox.on('success', function (e) {
    toastr.success(serviceDetailLabel('copy_succeeded'), undefined, { escapeHtml: true });
});

// 复制面板管理密码
var clipboard_panelPasswd = new ClipboardJS('.btnCopyPanelPasswd', {
    text: function (trigger) {
        return $('#panelPasswd').text();
    },
});
clipboard_panelPasswd.on('success', function (e) {
    toastr.success(serviceDetailLabel('copy_succeeded'), undefined, { escapeHtml: true });
});
