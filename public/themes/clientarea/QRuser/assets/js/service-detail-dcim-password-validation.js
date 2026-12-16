// 破解密码
$(document).on('blur', '.getCrackPsd', function () {
    veriCrackPsd();
});

function veriCrackPsd() {
    let result = checkingPwd(
        $('.getCrackPsd').val(),
        passwordRules.num,
        passwordRules.upper,
        passwordRules.lower,
        passwordRules.special,
    );
    if (result.flag) {
        $('#dcim-password-error-tip').css('display', 'none');
        $('.getCrackPsd').removeClass('is-invalid');
    } else {
        $('#dcim-password-error-tip').text(result.msg);
        $('.getCrackPsd').addClass('is-invalid');
        $('#dcim-password-error-tip').css('display', 'block');
    }
}
//重装系统
$(document).on('blur', '.getRebuildPsd', function () {
    veriRebuildPsd();
});

function veriRebuildPsd() {
    let result = checkingPwd(
        $('.getRebuildPsd').val(),
        passwordRules.num,
        passwordRules.upper,
        passwordRules.lower,
        passwordRules.special,
    );
    if (result.flag) {
        $('#password-error-tip-rebuild').css('display', 'none');
        $('.getRebuildPsd').removeClass('is-invalid');
    } else {
        $('#password-error-tip-rebuild').text(result.msg);
        $('.getRebuildPsd').addClass('is-invalid');
        $('#password-error-tip-rebuild').css('display', 'block');
    }
}

$(function () {
    $('#crackPsdForm').on('click', '.create_random_pass', function (e) {
        veriCrackPsd();
    });
    $('#rebuildPsdForm').on('click', '.create_random_pass', function (e) {
        veriRebuildPsd();
    });
});
