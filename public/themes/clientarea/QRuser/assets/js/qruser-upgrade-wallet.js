$('.get-input-focus').focus(function () {
    $('.use_promo_code').removeAttr('disabled').removeClass('focus-button');
    $('.tips-text,.clear-icon').show();
    $('.tips-text').css({ color: '#999' });
    $(this).css({ border: '1px solid #6064FF', color: '#6064FF' });
    $('.error-text').hide();
    $('.change-height').css({ height: '37px' });
});
$('.get-input-focus').blur(function () {
    if ($('.get-input-focus').val().trim() == '') {
        $('.use_promo_code').addClass('focus-button').attr('disabled', 'disabled');
        $('.tips-text,.clear-icon').hide();
        $(this).css({ border: '1px solid #ced4da', color: '#6064FF' });
    }
});
$('.modal-body').off('click.qrUpgradeWallet', '.tips-div font').on('click.qrUpgradeWallet', '.tips-div font', function () {
    $('.tips-div').hide();
});
$('.modal-body').off('click.qrUpgradeWallet', '.clear-icon').on('click.qrUpgradeWallet', '.clear-icon', function () {
    $('.get-input-focus').val('').focus();
});
