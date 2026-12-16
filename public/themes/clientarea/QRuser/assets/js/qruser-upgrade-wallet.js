$('.get-input-focus').focus(function () {
    const row = $(this).closest('.change-height');
    row.find('.use_promo_code').removeAttr('disabled').removeClass('focus-button');
    row.find('.tips-text,.clear-icon').show();
    row.find('.tips-text').css({ color: '#999' });
    $(this).css({ border: '1px solid #6064FF', color: '#6064FF' });
    row.find('.error-text').hide();
    row.css({ height: '37px' });
});
$('.get-input-focus').blur(function () {
    if ($(this).val().trim() == '') {
        const row = $(this).closest('.change-height');
        row.find('.use_promo_code').addClass('focus-button').attr('disabled', 'disabled');
        row.find('.tips-text,.clear-icon').hide();
        $(this).css({ border: '1px solid #ced4da', color: '#6064FF' });
    }
});
$('.modal-body').off('click.qrUpgradeWallet', '.tips-div font').on('click.qrUpgradeWallet', '.tips-div font', function () {
    $('.tips-div').hide();
});
$('.modal-body').off('click.qrUpgradeWallet', '.clear-icon').on('click.qrUpgradeWallet', '.clear-icon', function () {
    $('.get-input-focus').val('').focus();
});
