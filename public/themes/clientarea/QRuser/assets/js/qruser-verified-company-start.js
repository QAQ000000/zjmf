var qrVerifiedCompanyStart = JSON.parse(
    Array.from(document.querySelectorAll('script[data-qruser-config="qruser-verified-company-start"]')).pop()
        .textContent,
);
$(function () {
    var url = qrVerifiedCompanyStart.pollUrl;
    var type = qrVerifiedCompanyStart.provider;
    if (url) {
        $('#qrcodeEnterprises').qrcode({
            render: 'canvas',
            width: 200,
            height: 200,
            text: url,
        });
        getModal('verified', qrVerifiedCompanyStart.enterprise_certification);

        setTimeout(function () {
            startInterval(type);
        }, 3000);
    } else {
        location.href = 'verified';
    }
});
