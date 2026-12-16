var qrUpgradeProductPromo = JSON.parse(
    Array.from(document.querySelectorAll('script[data-qruser-config="qruser-upgrade-product-promo"]')).pop()
        .textContent,
);
var product_type = qrUpgradeProductPromo.productType;
$('#modalUpgradeStepTwo .submit').on('click', function () {
    let postRequest = function () {
        $.ajax({
            url: '/upgrade/checkout_upgrade_product',
            data: {
                hid: qrUpgradeProductPromo.id,
            },
            type: 'POST',
            success: function (res) {
                if (res.status == 200) {
                    window.location.href = '/viewbilling?id=' + res.data.invoiceid;
                } else if (res.status == 1001) {
                    toastr.success(res.msg, undefined, { escapeHtml: true });
                    location.reload();
                } else {
                    toastr.error(res.msg, undefined, { escapeHtml: true });
                }
            },
            error: function () {},
        });
    };
    if (product_type == 'cloud' || product_type == 'dcimcloud') {
        $('#modalUpgradeStepTwo').modal('hide');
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
});

window.QrUpgradePromo.bindPromo({
    modalSelector: '#modalUpgradeStepTwo',
    panelSelector: '#modalUpgradeStepTwoDiv',
    containerSelector: '#upgradeProductDiv',
    modalId: 'modalUpgradeStepTwo',
    errorMarker: 'data-qruser-config="qruser-upgrade-product-error"',
    useAction: 'upgrade_use_promo_code',
    removeAction: 'upgrade_remove_promo_code',
    addUrl: '/upgrade/add_promo_code_product',
    upgradeType: 'product',
    config: qrUpgradeProductPromo,
});

$('#modalUpgradeStepTwo .goback').on('click', function () {
    $('#modalUpgradeStepTwo').modal('hide');
    $('.modal-backdrop.fade.show').remove();
    $('#modalUpgradeStepTwoDiv').html('');

    $('#modalUpgradeStepOne').modal('show');
});
