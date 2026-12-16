var qrUpgradeConfigPromo = JSON.parse(
    Array.from(document.querySelectorAll('script[data-qruser-config="qruser-upgrade-config-promo"]')).pop()
        .textContent,
);
function getUrlParam(name) {
    var reg = new RegExp('(^|&)' + name + '=([^&]*)(&|$)'); //构造一个含有目标参数的正则表达式对象

    var r = window.location.search.substr(1).match(reg); //匹配目标参数

    if (r != null) return unescape(r[2]);

    return null; // 没有参数值
}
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

$('#modalUpgradeConfigStepTwo .use_promo_code').on('click', function () {
    if (!$(this).data('submit')) {
        $(this).data('submit', 1);
        const modal = '#modalUpgradeConfigStepTwo ';
        /* $(this).prepend('<i class="bx bx-loader bx-spin font-size-16 align-middle mr-2"></i>'); */
        let _this = $(this);
        $.ajax({
            url:
                '/servicedetail?id=' +
                encodeURIComponent(qrUpgradeConfigPromo.id) +
                '&action=upgrade_config_use_promo_code',
            type: 'POST',
            data: $('#modalUpgradeConfigStepTwo form').serialize(),
            success: function (res) {
                if (res.indexOf('modalUpgradeConfigStepTwo') > -1) {
                    $('#modalUpgradeConfigStepTwo').modal('hide');
                    $('.modal-backdrop.fade.show').remove();
                    $('#modalUpgradeConfigStepTwoDiv').html(res);
                    $('#modalUpgradeConfigStepTwo').modal('show');
                } else if (res.includes('data-qruser-config="qruser-upgrade-config-error"') || res.trimStart().startsWith('<script>')) {
                    $('#upgradeConfigDiv').append(res);
                }
                _this.removeData('submit');
                _this.text(qrUpgradeConfigPromo.application);
            },
            error: function () {
                _this.removeData('submit');
                _this.text(qrUpgradeConfigPromo.application);
            },
        });
        $.ajax({
            url: '/upgrade/add_promo_code',
            type: 'POST',
            data: {
                hid: getUrlParam('id'),
                pormo_code: $(modal + '.get-input-focus').val(),
                upgrade_type: 'configoptions',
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

$('#modalUpgradeConfigStepTwo .remove_promo_code').on('click', function () {
    if (!$(this).data('submit')) {
        $(this).data('submit', 1);
        $(this).prepend('<i class="bx bx-loader bx-spin font-size-16 align-middle mr-2"></i>');
        let _this = $(this);
        $.ajax({
            url:
                '/servicedetail?id=' +
                encodeURIComponent(qrUpgradeConfigPromo.id) +
                '&action=upgrade_config_remove_promo_code',
            type: 'POST',
            data: $('#modalUpgradeConfigStepTwo form').serialize(),
            success: function (res) {
                if (res.indexOf('modalUpgradeConfigStepTwo') > -1) {
                    $('#modalUpgradeConfigStepTwo').modal('hide');
                    $('.modal-backdrop.fade.show').remove();
                    $('#modalUpgradeConfigStepTwoDiv').html(res);
                    $('#modalUpgradeConfigStepTwo').modal('show');
                } else if (res.includes('data-qruser-config="qruser-upgrade-config-error"') || res.trimStart().startsWith('<script>')) {
                    $('#upgradeConfigDiv').append(res);
                }
                _this.removeData('submit');
                _this.text(qrUpgradeConfigPromo.remove);
            },
            error: function () {
                _this.removeData('submit');
                _this.text(qrUpgradeConfigPromo.remove);
            },
        });
    }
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
