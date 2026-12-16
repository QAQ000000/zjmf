var qrUpgradeProductPromo = JSON.parse(
    Array.from(document.querySelectorAll('script[data-qruser-config="qruser-upgrade-product-promo"]')).pop()
        .textContent,
);
function getUrlParam(name) {
    var reg = new RegExp('(^|&)' + name + '=([^&]*)(&|$)'); //构造一个含有目标参数的正则表达式对象

    var r = window.location.search.substr(1).match(reg); //匹配目标参数

    if (r != null) return unescape(r[2]);

    return null; //返回参数值
}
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

$('#modalUpgradeStepTwo .use_promo_code').on('click', function () {
    let _this = $(this);
    if (!$(this).data('submit')) {
        const modal = '#modalUpgradeStepTwo ';
        $.ajax({
            url:
                '/servicedetail?id=' +
                encodeURIComponent(qrUpgradeProductPromo.id) +
                '&action=upgrade_use_promo_code',
            type: 'POST',
            data: $('#modalUpgradeStepTwo form').serialize(),
            success: function (res) {
                if (res.indexOf('modalUpgradeStepTwo') > -1) {
                    $('#modalUpgradeStepTwo').modal('hide');
                    $('.modal-backdrop.fade.show').remove();
                    $('#modalUpgradeStepTwoDiv').html(res);
                    $('#modalUpgradeStepTwo').modal('show');
                } else if (res.includes('data-qruser-config="qruser-upgrade-product-error"') || res.trimStart().startsWith('<script>')) {
                    $('#upgradeProductDiv').append(res);
                }
            },
        });
        $.ajax({
            url: '/upgrade/add_promo_code_product',
            type: 'POST',
            data: {
                hid: getUrlParam('id'),
                pormo_code: $(modal + '.get-input-focus').val(),
                upgrade_type: 'product',
            },
            success: function (res) {
                if (res.status != 200) {
                    $(modal + '.get-input-focus').css({ border: '1px solid #FF0000', color: '#999999' }).blur();
                    $(modal + '.use_promo_code').addClass('focus-button').attr('disabled', 'disabled');
                    $(modal + '.tips-text').css({ color: '#FF0000' });
                    $(modal + '.change-height').css({ height: '60px' });
                    $(modal + '.error-text').text(res.msg).show();
                }
            },
        });
    }
});

$('#modalUpgradeStepTwo .remove_promo_code').on('click', function () {
    let _this = $(this);
    if (!$(this).data('submit')) {
        $.ajax({
            url:
                '/servicedetail?id=' +
                encodeURIComponent(qrUpgradeProductPromo.id) +
                '&action=upgrade_remove_promo_code',
            type: 'POST',
            data: $('#modalUpgradeStepTwo form').serialize(),
            success: function (res) {
                if (res.indexOf('modalUpgradeStepTwo') > -1) {
                    $('#modalUpgradeStepTwo').modal('hide');
                    $('.modal-backdrop.fade.show').remove();
                    $('#modalUpgradeStepTwoDiv').html(res);
                    $('#modalUpgradeStepTwo').modal('show');
                } else if (res.includes('data-qruser-config="qruser-upgrade-product-error"') || res.trimStart().startsWith('<script>')) {
                    $('#upgradeProductDiv').append(res);
                }
            },
        });
    }
});

$('#modalUpgradeStepTwo .goback').on('click', function () {
    $('#modalUpgradeStepTwo').modal('hide');
    $('.modal-backdrop.fade.show').remove();
    $('#modalUpgradeStepTwoDiv').html('');

    $('#modalUpgradeStepOne').modal('show');
});
