var qrAccessLogin = JSON.parse(
    Array.from(document.querySelectorAll('script[data-qruser-config="qruser-access-login"]')).pop()
        .textContent,
);
function phoneCheckToken(button, phone) {
    if (button) $(button).hide().siblings().show();
    if (phone == 'allow_login_phone_captcha') {
        $('#phone form').attr('action', '/loginAccessToken?action=phone_code');
        $('.allow_login_phone_captcha').hide();
        $('.allow_login_phone_captcha input').attr('disabled', 'disabled');
        $('.allow_login_code_captcha').show();
        $('.allow_login_code_captcha input').removeAttr('disabled');
    } else if (phone == 'allow_login_code_captcha') {
        $('#phone form').attr('action', '/loginAccessToken?action=phone');
        $('.allow_login_code_captcha').hide();
        $('.allow_login_code_captcha input').attr('disabled', 'disabled');
        $('.allow_login_phone_captcha').show();
        $('.allow_login_phone_captcha input').removeAttr('disabled');
    }
}

if (qrAccessLogin.phoneCode) {
    phoneCheckToken('', 'allow_login_phone_captcha');
} else {
    phoneCheckToken('', 'allow_login_code_captcha');
}
