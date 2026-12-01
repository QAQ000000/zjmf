var qrSecurityActions = JSON.parse(
    Array.from(document.querySelectorAll('script[data-qruser-config="qruser-security-actions"]')).pop()
        .textContent,
);
var _url = '';
var phoneType = qrSecurityActions.phoneChange;
var is_password = qrSecurityActions.hasPassword;
var emailType = qrSecurityActions.emailChange;
var WebUrl = '/';
//修改密码input事件
function oldPwdBlur() {
    var oldPwd = document.getElementById('oldPwd');
    if (oldPwd && oldPwd.value == '') {
        oldPwd.classList.remove('is-valid'); //清除合法状态
        oldPwd.classList.add('is-invalid'); //添加非法状态
        return;
    } else if (oldPwd) {
        oldPwd.classList.remove('is-invalid');
        oldPwd.classList.add('is-valid');
    }
}

function validateCode() {
    var valCode = document.getElementById('loginSmsReminderCode');
    if (valCode.value == '') {
        valCode.classList.remove('is-valid'); //清除合法状态
        valCode.classList.add('is-invalid'); //添加非法状态
        return;
    } else if (valCode) {
        valCode.classList.remove('is-invalid');
        valCode.classList.add('is-valid');
    }
}

function emailReminderCode() {
    var emailReminderCode = document.getElementById('loginEmailReminderCode');
    if (emailReminderCode.value == '') {
        emailReminderCode.classList.remove('is-valid'); //清除合法状态
        emailReminderCode.classList.add('is-invalid'); //添加非法状态
        return;
    } else if (emailReminderCode) {
        emailReminderCode.classList.remove('is-invalid');
        emailReminderCode.classList.add('is-valid');
    }
}

function pwdBlur() {
    var pwd = document.getElementById('pwd');
    if (pwd.value == '') {
        pwd.classList.remove('is-valid'); //清除合法状态
        pwd.classList.add('is-invalid'); //添加非法状态
        return;
    } else {
        pwd.classList.remove('is-invalid');
        pwd.classList.add('is-valid');
    }
}

function rePwdBlur() {
    var rePwd = document.getElementById('rePwd');
    if (rePwd.value == '') {
        rePwd.classList.remove('is-valid'); //清除合法状态
        rePwd.classList.add('is-invalid'); //添加非法状态
        return;
    } else {
        rePwd.classList.remove('is-invalid');
        rePwd.classList.add('is-valid');
    }
}
//修改手机绑定模态框 input事件
function bindPhoneChangeCode1Blur() {
    var code1 = document.getElementById('bindPhoneChangeCode1');
    if (code1.value == '') {
        code1.classList.remove('is-valid'); //清除合法状态
        code1.classList.add('is-invalid'); //添加非法状态
        return;
    } else {
        code1.classList.remove('is-invalid');
        code1.classList.add('is-valid');
    }
}
//修改手机绑定模态框 input事件
function changeEmailHandleCodeBlur() {
    var code1 = document.getElementById('changeEmailHandleCode1');
    if (code1.value == '') {
        code1.classList.remove('is-valid'); //清除合法状态
        code1.classList.add('is-invalid'); //添加非法状态
        return;
    } else {
        code1.classList.remove('is-invalid');
        code1.classList.add('is-valid');
    }
}

// The existing authenticated reveal modal consumes the text only when opened.
$(document).on('show.bs.modal', '#getapiModal', function () {
    const credential = document.getElementById('qruser-api-credential');
    const input = this.querySelector('input[name="api"]');
    if (credential && input && !input.value) {
        input.value = credential.content.textContent;
    }
});
