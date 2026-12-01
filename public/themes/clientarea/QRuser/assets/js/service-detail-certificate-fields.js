//高级选择
$('#issueContacts').on('click', function () {
    console.log(123123, $('#issueContacts')[0].checked);
    if ($('#issueContacts')[0].checked) {
        $('#issueseniorDiv').show();
        $('#issueseniorDivTitle').show();
    } else {
        $('#issueseniorDiv').hide();
        $('#issueseniorDivTitle').hide();
    }
});
//csr 操作
$('#issueCsrRadios2').on('change', function () {
    $('#RadioTextarea').show();
});
$('#issueCsrRadios1').on('change', function () {
    $('#RadioTextarea').hide();
});
//签发打开弹窗
$('#IssueBtn').on('click', function () {
    $('#IssueTitle')[0].innerText = '申请签发';
});
$('#againIssueBtn').on('click', function () {
    $('#IssueTitle')[0].innerText = '重新签发';
});

//输入姓 验证
$('#issueLastname').on('blur', function () {
    var dom = $('#issueLastname')[0];
    if (dom.value == '') {
        dom.classList.add('is-invalid'); //添加非法状态
        return;
    } else {
        dom.classList.remove('is-invalid');
    }
});
//输入 名验证
$('#issueName').on('blur', function () {
    var dom = $('#issueName')[0];
    if (dom.value == '') {
        dom.classList.add('is-invalid'); //添加非法状态
        return;
    } else {
        dom.classList.remove('is-invalid');
    }
});
//输入职位验证
$('#issuePosition').on('blur', function () {
    var dom = $('#issuePosition')[0];
    if (dom.value == '') {
        dom.classList.add('is-invalid'); //添加非法状态
        return;
    } else {
        dom.classList.remove('is-invalid');
    }
});
//输入邮箱验证
$('#issueEmail').on('blur', function () {
    var dom = $('#issueEmail')[0];
    if (dom.value == '') {
        dom.classList.add('is-invalid'); //添加非法状态
        return;
    } else {
        dom.classList.remove('is-invalid');
    }
});
//输入电话验证
$('#issuePhone').on('blur', function () {
    var dom = $('#issuePhone')[0];
    if (dom.value == '') {
        dom.classList.add('is-invalid'); //添加非法状态
        return;
    } else {
        dom.classList.remove('is-invalid');
    }
});
//输入公司名称验证
$('#issueCorporatename').on('blur', function () {
    var dom = $('#issueCorporatename')[0];
    if (isCompanyInfo == 1) {
        if (dom.value == '') {
            dom.classList.add('is-invalid'); //添加非法状态
            return;
        } else {
            dom.classList.remove('is-invalid');
        }
    }
});
//输入公司电话验证
$('#issueCorporatephone').on('blur', function () {
    var dom = $('#issueCorporatephone')[0];
    if (isCompanyInfo == 1) {
        if (dom.value == '') {
            dom.classList.add('is-invalid'); //添加非法状态
            return;
        } else {
            dom.classList.remove('is-invalid');
        }
    }
});
//输入信用代码验证
$('#issueCreditCode').on('blur', function () {
    var dom = $('#issueCreditCode')[0];
    if (isCompanyInfo == 1) {
        if (dom.value == '') {
            dom.classList.add('is-invalid'); //添加非法状态
            return;
        } else {
            dom.classList.remove('is-invalid');
        }
    }
});
//输入国家验证
$('#issueCountry').on('blur', function () {
    var dom = $('#issueCountry')[0];
    if (isCompanyInfo == 1) {
        if (dom.value == '') {
            dom.classList.add('is-invalid'); //添加非法状态
            return;
        } else {
            dom.classList.remove('is-invalid');
        }
    }
});
//输入省份验证
$('#issueProvince').on('blur', function () {
    var dom = $('#issueProvince')[0];
    if (isCompanyInfo == 1) {
        if (dom.value == '') {
            dom.classList.add('is-invalid'); //添加非法状态
            return;
        } else {
            dom.classList.remove('is-invalid');
        }
    }
});
//输入城市验证
$('#issueCity').on('blur', function () {
    var dom = $('#issueCity')[0];
    if (isCompanyInfo == 1) {
        if (dom.value == '') {
            dom.classList.add('is-invalid'); //添加非法状态
            return;
        } else {
            dom.classList.remove('is-invalid');
        }
    }
});
//输入公司地址验证
$('#issueCompanyaddress').on('blur', function () {
    var dom = $('#issueCompanyaddress')[0];
    if (isCompanyInfo == 1) {
        if (dom.value == '') {
            dom.classList.add('is-invalid'); //添加非法状态
            return;
        } else {
            dom.classList.remove('is-invalid');
        }
    }
});
//输入邮政编码验证
$('#issuePostalCode').on('blur', function () {
    var dom = $('#issuePostalCode')[0];
    if (isCompanyInfo == 1) {
        if (dom.value == '') {
            dom.classList.add('is-invalid'); //添加非法状态
            return;
        } else {
            dom.classList.remove('is-invalid');
        }
    }
});
//输入注册国家
$('#issueCountryRegistration').on('blur', function () {
    var dom = $('#issueCountryRegistration')[0];
    if (isCompanyInfo == 1) {
        if (dom.value == '') {
            dom.classList.add('is-invalid'); //添加非法状态
            return;
        } else {
            dom.classList.remove('is-invalid');
        }
    }
});
//输入注册省份
$('#issueRegisteredProvince').on('blur', function () {
    var dom = $('#issueRegisteredProvince')[0];
    if (isCompanyInfo == 1) {
        if (dom.value == '') {
            dom.classList.add('is-invalid'); //添加非法状态
            return;
        } else {
            dom.classList.remove('is-invalid');
        }
    }
});
//输入注册城市
$('#issueRegisteredCity').on('blur', function () {
    var dom = $('#issueRegisteredCity')[0];
    if (isCompanyInfo == 1) {
        if (dom.value == '') {
            dom.classList.add('is-invalid'); //添加非法状态
            return;
        } else {
            dom.classList.remove('is-invalid');
        }
    }
});
//输入注册地址
$('#issueRegisteredAddress').on('blur', function () {
    var dom = $('#issueRegisteredAddress')[0];
    if (isCompanyInfo == 1) {
        if (dom.value == '') {
            dom.classList.add('is-invalid'); //添加非法状态
            return;
        } else {
            dom.classList.remove('is-invalid');
        }
    }
});
//输入注册日期
$('#issueDateRegistration').on('blur', function () {
    var dom = $('#issueDateRegistration')[0];
    if (isCompanyInfo == 1) {
        if (dom.value == '') {
            dom.classList.add('is-invalid'); //添加非法状态
            return;
        } else {
            dom.classList.remove('is-invalid');
        }
    }
});

$('#showDomain').on('click', function () {
    console.log(123);
    $(this).css('display', 'none');
    $('#hideDomain').css('display', 'flex');
    $('#issueDomainTow').show();
});
$('#hideDomain').on('click', function () {
    console.log(123);
    $(this).css('display', 'none');
    $('#showDomain').css('display', 'flex');
    $('#issueDomainTow').hide();
});
