var qrUpgradeConfigPromo = JSON.parse(
    Array.from(document.querySelectorAll('script[data-qruser-config="qruser-upgrade-config-promo"]')).pop()
        .textContent,
);
var product_type = qrUpgradeConfigPromo.productType;
var flag = true;
$('#modalUpgradeConfigStepTwo .submit').on('click', function () {
    if (flag) {
        $('#modalUpgradeConfigStepTwo').modal('hide');
        $('.modal-backdrop.fade.show').remove();
        $('#modalUpgradeConfigStepSure').modal('show');
    }
});
$('#modalUpgradeConfigStepSure .submit').on('click', function () {
    if (flag) {
        flag = false;
        $(this).prepend('<i class="bx bx-loader bx-spin font-size-16 align-middle mr-2"></i>');
        let _this = $(this);
        let postRequest = function () {
            let url = '/upgrade/checkout_config_upgrade';
            $.ajax({
                url: '/upgrade/checkout_config_upgrade',
                data: $('#modalUpgradeConfigStepTwo form').serialize(),
                type: 'POST',
                success: function (res) {
                    // flag = true
                    if (res.status == 200) {
                        window.location.href = '/viewbilling?id=' + res.data.invoiceid;
                    } else if (res.status == 1001) {
                        toastr.success(res.msg, undefined, { escapeHtml: true });
                        window.location.reload();
                    } else {
                        toastr.error(res.msg, undefined, { escapeHtml: true });
                    }
                    $('#modalUpgradeConfigStepSure').modal('hide');
                },
                error: function () {
                    //  flag = true
                    $('#modalUpgradeConfigStepSure').modal('hide');
                },
            });
        };
        if (product_type == 'cloud' || product_type == 'dcimcloud') {
            $('#modalUpgradeConfigStepTwo').modal('hide');
            $('.modal-backdrop.fade.show').remove();
            let content =
                '<div>' +
                '<p>升降级需要服务器在关机状态下进行：</p>' +
                '<p> 为了避免数据丢失，实例将关机中断您的业务，请仔细确认。 </p>' +
                '<p> 强制关机可能会导致数据丢失或文件系统损坏，您也可以主动关机后再进行操作。</p>' +
                '</div>';
            getModalConfirm(content, function () {
                postRequest();
            });
        } else {
            postRequest();
        }
    }
});

window.QrUpgradePromo.bindPromo({
    modalSelector: '#modalUpgradeConfigStepTwo',
    panelSelector: '#modalUpgradeConfigStepTwoDiv',
    containerSelector: '#upgradeConfigDiv',
    modalId: 'modalUpgradeConfigStepTwo',
    errorMarker: 'data-qruser-config="qruser-upgrade-config-error"',
    useAction: 'upgrade_config_use_promo_code',
    removeAction: 'upgrade_config_remove_promo_code',
    addUrl: '/upgrade/add_promo_code',
    upgradeType: 'configoptions',
    useLabel: qrUpgradeConfigPromo.application,
    removeLabel: qrUpgradeConfigPromo.remove,
    removeLoader: true,
    config: qrUpgradeConfigPromo,
});

$('#modalUpgradeConfigStepTwo .goback').on('click', function () {
    $('#modalUpgradeConfigStepTwo').modal('hide');
    $('.modal-backdrop.fade.show').remove();
    $('#modalUpgradeConfigStepTwoDiv').html('');

    $('#modalUpgradeConfigStepOne').modal('show');
});

$('#modalUpgradeConfigStepSure .goback').on('click', function () {
    $('#modalUpgradeConfigStepSure').modal('hide');
    $('.modal-backdrop.fade.show').remove();

    $('#modalUpgradeConfigStepTwo').modal('show');
});
