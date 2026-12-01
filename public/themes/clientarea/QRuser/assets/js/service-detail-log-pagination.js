// This fragment may be rendered repeatedly as the user pages through logs.
$(document).off('click.qrServiceDetailLog', "a[class='page-link']")
    .on('click.qrServiceDetailLog', "a[class='page-link']", function () {
        $.ajax({
            url: $(this).prop('href'),
            type: 'GET',
            success: markup => $('#settings1').html(markup)
        });
        return false;
    });
