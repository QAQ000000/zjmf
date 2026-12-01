$('.selectpicker').selectpicker();
$(function () {
    setIssueType();
    $('input[name="type"]').on('change', function () {
        setIssueType();
    });
});
// 不同开具类型 展示不同字段
function setIssueType() {
    var activeRadio = $("input[name='type']:checked").val();
    if (activeRadio == 'person') {
        $('#personTitle').show();
        $('#companyTitle').hide();
    } else if (activeRadio == 'company') {
        $('#personTitle').hide();
        $('#companyTitle').show();
    }
}
