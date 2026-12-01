$(function () {
    getLogList(qrServiceDetail.id);

    if (qrServiceDetail.showPowerStatus == '1') {
        getNewStatus(qrServiceDetail.id);
    }
});
// 复制授权码
var clipboard = new ClipboardJS('.btn-copy', {
    text: function (trigger) {
        return $('#copyCodeContent').text();
    },
});
clipboard.on('success', function (e) {
    toastr.success(serviceDetailLabel('copy_succeeded'), undefined, { escapeHtml: true });
});

$('#transactionsearchInp').on('keydown', function (e) {
    if (e.keyCode == 13) {
        getRechargeList(qrServiceDetail.id);
    }
});
