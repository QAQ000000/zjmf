var qrUpgradeProductSubmit = JSON.parse(
    Array.from(document.querySelectorAll('script[data-qruser-config="qruser-upgrade-product-submit"]')).pop()
        .textContent,
);
$('.upgradeRadio').click(function () {
    $('#modalUpgradeStepOne select').attr('disabled', 'disabled');
    $('.upgradeSelect' + $(this).data('key')).removeAttr('disabled');
});

$('#modalUpgradeStepOne .submit').on('click', function () {
    if (!$(this).data('submit')) {
        $(this).data('submit', 1);
        let _this = $(this);
        $(this).prepend('<i class="bx bx-loader bx-spin font-size-16 align-middle mr-2"></i>');
        $.ajax({
            url: '/servicedetail?id=' + encodeURIComponent(qrUpgradeProductSubmit.id) + '&action=upgrade',
            type: 'POST',
            data: $('#modalUpgradeStepOne form').serialize(),
            success: function (res) {
                if (res.indexOf('modalUpgradeStepTwo') > -1) {
                    $('#modalUpgradeStepOne').modal('hide');
                    $('.modal-backdrop.fade.show').remove();

                    if ($('#modalUpgradeStepTwoDiv').length == 0) {
                        $('#upgradeProductDiv').after('<div id="modalUpgradeStepTwoDiv"></div>');
                    }
                    //$("#upgradeProductDiv").html(res);
                    $('#modalUpgradeStepTwoDiv').html(res);
                    $('#modalUpgradeStepTwo').modal('show');
                } else if (res.includes('data-qruser-config="qruser-upgrade-product-error"') || res.trimStart().startsWith('<script>')) {
                    $('#upgradeProductDiv').append(res);
                }
                _this.removeData('submit');
                _this.html('下一步');
            },
            error: function () {
                _this.removeData('submit');
                _this.html('下一步');
            },
        });
    }
});
