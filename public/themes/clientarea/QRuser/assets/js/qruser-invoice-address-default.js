$(document).ready(function () {
    $('#hiddenInput').val($('#customCheck1').val());
    $('#customCheck1').on('change', function () {
        $('#hiddenInput').val($('#customCheck1').val());
    });
});
function submitForm() {
    const formData = $('#formMain').serializeArray();
    const includesDefault = formData
        .reduce((acc, cur) => {
            acc.push(cur.name);
            return acc;
        }, [])
        .includes('default');
    if (!includesDefault) {
        formData.push({ name: 'default', value: '0' });
    }

    // $('#formMain').submit();
}
