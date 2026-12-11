var _url = '';

const qrccartCheckout = JSON.parse(document.querySelector('[data-qrccart-config="checkout"]').textContent);

function init_tpl() {
    if ($('.payment-checkbox:checked').length) {
        $('.addfunds-payment').removeClass('active').find('input[name="payment"]').prop('checked', false).removeAttr('checked');
    }
}

// Keep the registration endpoint and countdown provided by viewcart.js.
function getCode(type, button) {
    if (type !== 'phone' && type !== 'email') return;
    const purpose = 'allow_register_' + type + '_captcha';
    const scope = button?.closest?.('form') || document;
    const registerArea = button?.closest?.('.old-user');
    const data = {
        mk: qrccartCheckout.smsChallenge,
        captcha: $('.register' + type + ' input[name="captcha"]').val(),
        ...window.ZjmfCaptcha?.values(purpose, scope),
        [type]: registerArea?.querySelector('[name="' + type + '"]:not(:disabled)')?.value ?? $('#register_' + type).val(),
    };
    if (type === 'phone') data.phone_code = registerArea?.querySelector('[name="phone_code"]')?.value ?? $('#phoneCodeSel').val();
    setCutdown(type);

    function resetCountdown() {
        clearInterval(timer);
        $('#register_' + type + '_get_code')
            .removeAttr('disabled')
            .text(type === 'phone' ? '获取手机验证码' : '获取邮箱验证码');
    }

    $.ajax({
        type: 'POST',
        url: 'register_' + type + '_send',
        data,
        dataType: 'json',
        success(response) {
            window.ZjmfCaptcha?.after(purpose, scope, response);
            if (response.status === 200) {
                setCutdown(type);
                toastr.success(response.msg, undefined, { escapeHtml: true });
            } else {
                resetCountdown();
                toastr.error(response.msg, undefined, { escapeHtml: true });
            }
        },
        error(xhr) {
            window.ZjmfCaptcha?.after(purpose, scope, xhr.responseJSON);
            resetCountdown();
            toastr.error(xhr.responseJSON?.msg || '验证码发送失败', undefined, { escapeHtml: true });
        },
    });
}

(function () {
    $(function () {
        if (qrccartCheckout.guestAction === 'login') changeType('old');
        if (['phone', 'email'].includes(qrccartCheckout.guestMethod)) {
            $('#' + qrccartCheckout.guestAction + ' input[value="' + qrccartCheckout.guestMethod + '"]').trigger('click');
        }
    });
    const items = () => $('.son_check');
    function updateSelection() {
        const checked = items().filter(':checked');
        let total = '0.00';
        checked.each(function () {
            total = (parseFloat($(this).data('price')) + Number(total)).toFixed(2);
        });
        $('.all_checkbox').prop('checked', checked.length > 0 && checked.length === items().length);
        $('.len-num').text(checked.length);
        $('.price-num').text(total);
    }

    function confirmRemoval(ids, text) {
        const modal = $('#customModal');
        const confirm = $('#customSureBtn');
        const warning = $('<i>').addClass('fas fa-exclamation-circle fs-20 text-warning mr-2');
        const body = $('<div>').addClass('d-flex align-items-center')
            .append(warning, document.createTextNode(' ' + text));
        $('#customTitle').text(qrccartCheckout.deleteTitle || '提示');
        $('#customBody').empty().append(body);
        confirm.off('click.qrccartRemove').on('click.qrccartRemove', function () {
            if (confirm.prop('disabled')) return;
            confirm.prop('disabled', true);
            const spinner = $('<i>').addClass('bx bx-loader bx-spin font-size-16 align-middle mr-2 text-white');
            confirm.prepend(spinner);
            $.ajax({
                url: _url + '/cart/remove_product',
                type: 'POST',
                data: {i: ids},
                dataType: 'json',
                success(response) {
                    if (response?.status != 200) {
                        toastr.error(response?.msg || '删除商品失败，请重试', undefined, { escapeHtml: true });
                        return;
                    }
                    toastr.success(response.msg, undefined, { escapeHtml: true });
                    // Removing a line renumbers the cart; discard old selection positions.
                    location.href = _url + '/cart?action=viewcart';
                },
                error(xhr) {
                    toastr.error(xhr.responseJSON?.msg || '删除商品失败，请重试', undefined, { escapeHtml: true });
                },
                complete() {
                    confirm.prop('disabled', false);
                    spinner.remove();
                },
            });
        });
        modal.modal('show');
    }

    init_tpl();
    $(function () {
        if (/mobile/i.test(navigator.userAgent)) {
            $('.mobile-bottom-total').show();
            $('.mobile-hide').remove();
        } else {
            $('.mobile-bottom-total').remove();
        }

        $('.checkbox').on('change', '.payment-checkbox', function () {
            const checked = $(this).prop('checked');
            const wallet = $(this).parent();
            wallet.toggleClass('checkboxSelect', checked);
            wallet.siblings('.checkboxDiv').removeClass('checkboxSelect');
            if (checked) {
                wallet.siblings('.checkboxDiv').find('input').prop('checked', false);
                $('.addfunds-payment').removeClass('active').find('input[name="payment"]')
                    .prop('checked', false).removeAttr('checked');
            }
        });
        $('.addfunds-payment').on('click', function () {
            $('input[name="paymt"]').prop('checked', false).parent().removeClass('checkboxSelect');
        });
        $('.card-body')
            .on('click', '.goods_info .title', function () {
                $(this).find('font').toggleClass('zk');
                $(this).siblings('.info').slideToggle();
            })
            .on('click', '.all_checkbox', function () {
                items().prop('checked', this.checked);
                updateSelection();
            })
            .on('click', '.son_check', updateSelection)
            .on('click', '[data-cart-remove]', function (event) {
                event.preventDefault();
                confirmRemoval($(this).data('cart-remove'), qrccartCheckout.deleteText);
            });
        $('.administrationBtn,.completeBtn').on('click', function () {
            const managing = $(this).hasClass('administrationBtn');
            $('.administrationBtn,.payDiv').toggle(!managing);
            $('.completeBtn,.deleteBtn').toggle(managing);
        });
        $('.deleteBtn > button').on('click', function () {
            if (!items().length) return;
            const ids = items().filter(':checked').map(function () { return $(this).data('val'); }).get();
            if (!ids.length) {
                toastr.error('请选择要删除的商品！');
                return;
            }
            confirmRemoval(ids, '您确定要删除这' + ids.length + '种商品吗？');
        });
    });
})();
