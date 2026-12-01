function refresh(type) {
    location.reload();
}

// 查看密码
var showPWd = false;
$('#copyPwdContent').hide();
function togglePwd() {
    showPWd = !showPWd;

    if (showPWd) {
        $('#copyPwdContent').show();
        $('#hidePwdBox').hide();
    }
    if (!showPWd) {
        $('#copyPwdContent').hide();
        $('#hidePwdBox').show();
    }
}

// 复制密码
var clipboard = new ClipboardJS('.btn-copy', {
    text: function (trigger) {
        return $('#copyPwdContent').text();
    },
});
clipboard.on('success', function (e) {
    toastr.success(serviceDetailLabel('copy_succeeded'), undefined, { escapeHtml: true });
});
