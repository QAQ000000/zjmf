const qrccartConfigure = JSON.parse(document.querySelector('[data-qrccart-config="configure"]').textContent);
var passwordRules = qrccartConfigure.passwordRules;
var showPassword = qrccartConfigure.showPassword;
var links = qrccartConfigure.links;
var order_frm_tpl = qrccartConfigure.orderForm;
var tpl_type = qrccartConfigure.templateType;
var pwdRule = Object.fromEntries(
    ['len_num', 'num', 'upper', 'lower', 'special'].map(key => [key, String(passwordRules?.[key] ?? '')]),
);

function randomPwd() {
    verConfigGPsd();
}

function verConfigGPsd() {
    if (!passwordRules) return;
    setTimeout(function () {
        const password = $('.getPassword');
        const {num, upper, lower, special} = passwordRules;
        const result = checkingPwd1(password.val(), num, upper, lower, special);
        $('#password-error-tip').text(result.flag ? '' : result.msg).toggle(!result.flag);
        password.toggleClass('is-invalid', !result.flag);
    }, 10);
}

$(document).on('blur', '.getPassword', verConfigGPsd);
$(function () {
    $('.dropdown-menu .inner .show').css('maxHeight', '300px');
    $('#addCartForm').on('blur', '.getVal,.getTextareaVal', function () {
        const [required, pattern] = (this.dataset.object || '').split('||');
        if (required != 1) return;
        let valid = this.value !== '';
        if (valid && pattern) {
            try {
                valid = new RegExp(pattern).test(this.value);
            } catch {
                valid = false;
            }
        }
        this.classList.toggle('is-invalid', !valid);
    });
});
