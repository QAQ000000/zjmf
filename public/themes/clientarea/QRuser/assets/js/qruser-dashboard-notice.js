var qrDashboardNotice = JSON.parse(
    Array.from(document.querySelectorAll('script[data-qruser-config="qruser-dashboard-notice"]')).pop()
        .textContent,
);
$.confirm({
    title: qrDashboardNotice.companyNameHtml + qrDashboardNotice.titleHtml,
    content:
        '<b>' +
        qrDashboardNotice.noticeHtml +
        '</b><br>本站唯一域名：' +
        qrDashboardNotice.domainHtml +
        '<br>客服在线时间：' +
        qrDashboardNotice.hoursHtml +
        '<br>其它：' +
        qrDashboardNotice.extraHtml,

    type: qrDashboardNotice.noticeColor,
    buttons: {
        omg: {
            text: qrDashboardNotice.closeit,
            btnClass: 'btn-' + qrDashboardNotice.noticeColor,
        },
    },
});
