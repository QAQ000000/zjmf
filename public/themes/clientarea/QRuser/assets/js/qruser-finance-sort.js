(() => {
    const query = new URLSearchParams(location.search);
    const sort = query.get('sort');
    if (sort !== 'asc' && sort !== 'desc') return;

    const field = query.get('orderby');
    const headers = document.querySelectorAll('.qr-finance-table th.pointer[prop]');
    const header = Array.from(headers).find(node => node.getAttribute('prop') === field);
    header?.setAttribute('aria-sort', sort === 'asc' ? 'ascending' : 'descending');
})();
