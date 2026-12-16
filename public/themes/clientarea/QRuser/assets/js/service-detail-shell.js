// 重置密码密码校验规则
var passwordRules = qrServiceDetail.passwordRules;
var setting_web_url = '';
$(document).on('blur', '.getPassword', function () {
    veriPassword();
});
function veriPassword() {
    if (!passwordRules) return;
    let result = checkingPwd1(
        $('.getPassword').val(),
        passwordRules.num,
        passwordRules.upper,
        passwordRules.lower,
        passwordRules.special,
    );

    if (result.flag) {
        $('#module-reset-password-error-tip').css('display', 'none');
        $('.getPassword').removeClass('is-invalid');
    } else {
        $('#module-reset-password-error-tip').text(result.msg);
        $('.getPassword').addClass('is-invalid');
        $('#module-reset-password-error-tip').css('display', 'block');
    }
}
$(function () {
    $('#resetPassword').on('click', '.create_random_pass', function (e) {
        veriPassword();
    });
    $('.qd_cancel').on('click', function () {
        $('.contract_mc,.modal').hide();
    });
});

$('.getForce').change(function () {
    if ($(this).is(':checked')) {
        $('#force-error-tip').css('display', 'none');
    } else {
        $('#force-error-tip').text('请勾选同意强制关机');
        $('#force-error-tip').css('display', 'block');
    }
});
