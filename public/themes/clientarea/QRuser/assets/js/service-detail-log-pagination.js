// Dashboard resources, finance and logs return Blade fragments.
(function () {
    const container = '#sourceListBox, #finance, #settings1';
    const links = '#sourceListBox .pagination a.page-link, #finance .pagination a.page-link, #settings1 .pagination a.page-link';
    $(document).off('click.qrFragmentPagination', links).on('click.qrFragmentPagination', links, function (event) {
        const href = $(this).attr('href');
        if (!href || href === '#') {
            event.preventDefault();
            return;
        }
        if (event.ctrlKey || event.metaKey || event.shiftKey || event.altKey) return;

        event.preventDefault();
        const target = $(this).closest(container);
        $.ajax({url: href, type: 'GET', success: markup => target.html(markup)});
    });
})();
