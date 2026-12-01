var qrApiOpen = JSON.parse(
    Array.from(document.querySelectorAll('script[data-qruser-config="qruser-api-open"]')).pop().textContent,
);
$(function () {
    var Lang = qrApiOpen.activationText;
    $('.no-check-pro').hide();
    $('.no-check-pro-close').on('click', function () {
        $('.no-check-pro').hide();
    });
    $('.apiOn').on('click', function () {
        if (!$('.agreeOn')[0].checked) {
            $('.no-check-pro').show();
            var timer = setTimeout(() => {
                $('.no-check-pro').hide();
            }, 2000);
        } else {
            $('.no-check-pro').hide();
            var text = Lang.api_open_confirm;
            const content =
                '<div class="d-flex align-items-center"><i class="fas fa-exclamation-circle fs-20 text-warning mr-2"></i> ' +
                $('<span>').text(text).html() +
                '</div>';
            $('#customModal').modal('show');
            $('#customBody').html(content);
            $('#customSureBtn').off('click.qrApiConfirm').on('click.qrApiConfirm', function () {
                $.ajax({
                    url: '/zjmf_finance_api/open',
                    data: { api_open: 1 },
                    type: 'post',
                    dataType: 'json',
                    success: function (e) {
                        if (e.status != 200) {
                            toastr.error(e.msg, undefined, { escapeHtml: true });
                            return false;
                        } else {
                            toastr.success(e.msg, undefined, { escapeHtml: true });
                            location.reload();
                        }
                    },
                });
            });
        }
    });
});
