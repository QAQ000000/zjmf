// Module actions return rendered HTML, including controls for their own panel.
$(function () {
    $('[data-service-detail-module]').each(function () {
        const target = $(this);
        const params = new URLSearchParams({ id: qrServiceDetail.id, key: this.dataset.serviceDetailModule });
        if (this.hasAttribute('data-service-detail-module-uncached')) {
            params.set('date', Date.parse(new Date()));
        }
        $.ajax({
            url: '/provision/custom/content?' + params,
            type: 'get',
            success: (markup) => target.html(markup),
        });
    });
});
