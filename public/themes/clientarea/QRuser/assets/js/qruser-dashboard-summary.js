var qrDashboardSummary = JSON.parse(
    Array.from(document.querySelectorAll('script[data-qruser-config="qruser-dashboard-summary"]')).pop()
        .textContent,
);
$(function () {
    var credit = qrDashboardSummary.credit; // 余额
    var unpaid = qrDashboardSummary.unpaid; // 未支付
    var creditNum = parseFloat(credit.replace(qrDashboardSummary.element, ''));
    var unpaidNum = parseFloat(unpaid.replace(qrDashboardSummary.element, ''));

    var percentage = parseFloat(creditNum / (creditNum + unpaidNum)).toFixed(2);

    if (creditNum === 0 || (creditNum === 0 && unpaidNum === 0)) {
        percentage = 0;
    }
    var myChart = echarts.init(document.getElementById('balanceCharts'));
    // 资源列表
    getSourceList();
});

function getSourceList() {
    $('#sourceListBox').html(
        `<div class="h-100 d-flex align-items-center justify-content-center">${qrDashboardSummary.data_loadingHtml}......</div>`,
    );
    $.ajax({
        type: 'get',
        url: qrDashboardSummary.webUrl + '/clientarea',
        data: {
            action: 'list',
        },
        success: function (data) {
            $('#sourceListBox').html(data);
        },
    });
}
$(function () {
    // 状态筛选
    var parmas = [];
    var urlParams = qrDashboardSummary.statuses;
    var statusSelected = urlParams.split(',');
    if (!statusSelected[0]) {
        statusSelected = ['Pending', 'Active', 'Suspended'];
    }

    $('#statusSel').selectpicker('val', statusSelected);
    $('#statusSel').on('change', function () {
        statusSelected = $('#statusSel').val();
        statusSelected.forEach((item) => {
            parmas += '&domain_status[]=' + item;
        });

        location.href = 'service?groupid=' + encodeURIComponent(qrDashboardSummary.groupid) + parmas;
    });
    // 关键字搜索
    $('#searchInp').val(qrDashboardSummary.keywords);

    $('#searchInp').on('keydown', function (e) {
        if (e.keyCode == 13) {
            location.href =
                'service?groupid=' +
                encodeURIComponent(qrDashboardSummary.groupid) +
                '&keywords=' +
                $('#searchInp').val() +
                ('&sort=' +
                    qrDashboardSummary.sort +
                    '&orderby=' +
                    qrDashboardSummary.orderby +
                    '&page=' +
                    qrDashboardSummary.page +
                    '&limit=' +
                    qrDashboardSummary.limit);
        }
    });
    $('#searchIcon').on('click', function () {
        location.href =
            'service?groupid=' +
            encodeURIComponent(qrDashboardSummary.groupid) +
            '&keywords=' +
            $('#searchInp').val() +
            ('&sort=' +
                qrDashboardSummary.sort +
                '&orderby=' +
                qrDashboardSummary.orderby +
                '&page=' +
                qrDashboardSummary.page +
                '&limit=' +
                qrDashboardSummary.limit);
    });

    // 排序
    $('.bg-light th:not(.checkbox)').on('click', function () {
        var sort = qrDashboardSummary.sort;
        location.href =
            'service?groupid=' +
            encodeURIComponent(qrDashboardSummary.groupid) +
            '&keywords=' +
            encodeURIComponent(qrDashboardSummary.keywords) +
            '&sort=' +
            (sort == 'desc' ? 'asc' : 'desc') +
            '&orderby=' +
            $(this).attr('prop') +
            ('&page=' + qrDashboardSummary.page + '&limit=' + qrDashboardSummary.limit);
    });
});

$(function () {
    // 关键字搜索
    $('#searchInp2').val(qrDashboardSummary.keywords);

    $('#searchInp2').on('keydown', function (e) {
        if (e.keyCode == 13) {
            location.href =
                'service?groupid=' +
                encodeURIComponent(qrDashboardSummary.groupid) +
                '&keywords=' +
                $('#searchInp2').val() +
                ('&sort=' +
                    qrDashboardSummary.sort +
                    '&orderby=' +
                    qrDashboardSummary.orderby +
                    '&page=' +
                    qrDashboardSummary.page +
                    '&limit=' +
                    qrDashboardSummary.limit);
        }
    });
    $('#searchIcon2').on('click', function () {
        location.href =
            'service?groupid=' +
            encodeURIComponent(qrDashboardSummary.groupid) +
            '&keywords=' +
            $('#searchInp2').val() +
            ('&sort=' +
                qrDashboardSummary.sort +
                '&orderby=' +
                qrDashboardSummary.orderby +
                '&page=' +
                qrDashboardSummary.page +
                '&limit=' +
                qrDashboardSummary.limit);
    });
});
