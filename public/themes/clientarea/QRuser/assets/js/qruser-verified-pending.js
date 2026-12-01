var qrVerifiedPending = JSON.parse(
    Array.from(document.querySelectorAll('script[data-qruser-config="qruser-verified-pending"]')).pop()
        .textContent,
);
$(function () {
    var url = qrVerifiedPending.pollUrl;
    var type = qrVerifiedPending.provider;
    var qrcodeurl = qrVerifiedPending.qrUrl;
    if (qrcodeurl) {
        $('#qrcode').qrcode({
            render: 'canvas',
            width: 200,
            height: 200,
            text: qrcodeurl,
        });
        $('#qrcodeUrl').attr('href', qrcodeurl);
    }
    if (url) {
        setTimeout(function () {
            startInterval(type);
        }, 3000);
    }
});
