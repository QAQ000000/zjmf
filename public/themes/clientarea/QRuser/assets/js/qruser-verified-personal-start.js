var qrVerifiedPersonalStart = JSON.parse(
    Array.from(document.querySelectorAll('script[data-qruser-config="qruser-verified-personal-start"]')).pop()
        .textContent,
);
$(function () {
    var url = qrVerifiedPersonalStart.pollUrl;
    var type = qrVerifiedPersonalStart.provider;
    if (url) {
        $('#qrcode').qrcode({
            render: 'canvas',
            width: 200,
            height: 200,
            text: url,
        });
        $('#qrcodeUrl').attr('href', url);
        getModal('verified', qrVerifiedPersonalStart.personal_certification);

        setTimeout(function () {
            startInterval(type);
        }, 3000);
    } else {
        location.href = 'verified';
    }
});
