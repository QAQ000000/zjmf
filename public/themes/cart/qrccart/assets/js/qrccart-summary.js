(function () {
    const configs = document.querySelectorAll('[data-qrccart-config="summary"]');
    const source = configs[configs.length - 1];
    const config = JSON.parse(source.textContent);
    source.remove();

    $(function () {
        if (/mobile/i.test(navigator.userAgent)) {
            $('.mobile-bottom-total').show();
            $('.mobile-hide').remove();
        } else {
            $('.mobile-bottom-total').remove();
        }

        if (config.discountType === '1') {
            const rate = parseFloat(config.discountRate);
            $('.discount-num').text(rate % 10 === 0 ? rate / 10 : (rate / 10).toFixed(2));
        }

        $('#addToCartBtn,#addToCartBtnTwo').off('click.qrccartSummary').on('click.qrccartSummary', function () {
            if (typeof passwordRules !== 'undefined' && passwordRules != null && showPassword == 1) {
                const {num, upper, lower, special} = passwordRules;
                const result = checkingPwd1($('.getPassword').val(), num, upper, lower, special);
                if (!result.flag) {
                    toastr.error($('.is-invalid').parents('.form-group').find('.error-tip').text() || result.msg,
                        undefined, { escapeHtml: true });
                    return;
                }
            }
            $('#addCartForm').submit();
        });
    });
})();
