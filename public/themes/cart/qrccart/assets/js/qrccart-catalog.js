$(function () {
    $('.cartitem').on('mouseover mouseleave', function (event) {
        $(this).toggleClass('active', event.type === 'mouseover');
    });
});
