var qrContractFilters = JSON.parse(
    Array.from(document.querySelectorAll('script[data-qruser-config="qruser-contract-filters"]')).pop()
        .textContent,
);
var _url = '';
var status = qrContractFilters.status;
// 排序
$('.bg-light .pointer').on('click', function () {
    var sort = qrContractFilters.sort;
    location.href =
        '/contract?domainstatus=' +
        encodeURIComponent(qrContractFilters.domainstatus) +
        '&status=' +
        encodeURIComponent(qrContractFilters.status) +
        '&sort=' +
        (sort == 'desc' ? 'asc' : 'desc') +
        '&order=' +
        $(this).attr('prop') +
        ('&page=' + qrContractFilters.page + '&limit=' + qrContractFilters.limit);
});
//排序样式
changeStyle();
function changeStyle() {
    $('.bg-light th.pointer').children().children().css('color', 'rgba(0, 0, 0, 0.1)');
    var sort = qrContractFilters.sort;
    let order = qrContractFilters.order;
    let index, n;
    if (order === 'create_time') {
        n = 0;
    }
    if (sort === 'desc') {
        index = 1 + 2 * n;
    } else if (sort === 'asc') {
        index = 0 + 2 * n;
    }
    $('.bg-light th.pointer').children().children().eq(index).css('color', 'rgba(0, 0, 0, 0.8)');
}

// 产品状态
$('#domainstatusSel').on('change', function () {
    location.href =
        '/contract?domainstatus=' +
        $('#domainstatusSel').val() +
        ('&status=' +
            qrContractFilters.status +
            '&sort=' +
            qrContractFilters.sort +
            '&order=' +
            qrContractFilters.order +
            '&page=' +
            qrContractFilters.page +
            '&limit=' +
            qrContractFilters.limit);
});
// 合同状态
$('#statusSel').on('change', function () {
    location.href =
        '/contract?domainstatus=' +
        encodeURIComponent(qrContractFilters.domainstatus) +
        '&status=' +
        $('#statusSel').val() +
        ('&sort=' +
            qrContractFilters.sort +
            '&order=' +
            qrContractFilters.order +
            '&page=' +
            qrContractFilters.page +
            '&limit=' +
            qrContractFilters.limit);
});

// 每页数量选择改变
$('#limitSel').on('change', function () {
    location.href =
        '/contract?domainstatus=' +
        encodeURIComponent(qrContractFilters.domainstatus) +
        '&status=' +
        encodeURIComponent(qrContractFilters.status) +
        '&sort=' +
        encodeURIComponent(qrContractFilters.sort) +
        '&order=' +
        encodeURIComponent(qrContractFilters.order) +
        '&page=1&limit=' +
        $('#limitSel').val();
});
