$(function () {
    setIssueType();
    $('input[name="issue_type"]').on('change', function () {
        setIssueType();
    });

    // 提交加载中
    $('.submitBtn').on('click', function () {
        $('.submitBtn').prepend('<i class="bx bx-loader bx-spin font-size-16 align-middle mr-2"></i>');
    });

    setLoginIDRequire();
    $("input[name='issue_type']").on('change', function () {

        setLoginIDRequire();
    });
});
function setLoginIDRequire() {
    let issuingType = $("input[name='issue_type']:checked").val();

    if (issuingType == 'person') {
        $("input[name='tax_id']").removeAttr('required');
    } else if (issuingType == 'company') {
        $("input[name='tax_id']").attr('required', 'required');
    }
}
// 不同开具类型 展示不同字段
function setIssueType() {
    var activeRadio = $("input[name='issue_type']:checked").val();
    if (activeRadio === 'person') {
        $('#companyType').hide();
    } else if (activeRadio === 'company') {
        $('#companyType').show();
    }
}
