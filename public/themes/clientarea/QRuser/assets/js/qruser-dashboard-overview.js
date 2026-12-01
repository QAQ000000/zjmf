var qrDashboardOverview = JSON.parse(
    Array.from(document.querySelectorAll('script[data-qruser-config="qruser-dashboard-overview"]')).pop()
        .textContent,
);
$(function () {
    var credit = qrDashboardOverview.credit; // 余额
    var unpaid = qrDashboardOverview.unpaid; // 未支付
    var creditNum = parseFloat(credit.replace(qrDashboardOverview.element, ''));
    var unpaidNum = parseFloat(unpaid.replace(qrDashboardOverview.element, ''));
    var percentage = parseFloat(creditNum / (creditNum + unpaidNum)).toFixed(2);
    if (creditNum === 0 || (creditNum === 0 && unpaidNum === 0)) {
        percentage = 0;
    }
    var myChart = echarts.init(document.getElementById('balanceCharts'));
    var option = {
        title: {
            text: '{a|' + credit + '}\n\n{c|' + qrDashboardOverview.current_balance + '}',
            x: 'center',
            y: 'center',
            textStyle: {
                rich: {
                    a: {
                        fontSize: 16,
                        color: '#007bfc',
                    },
                    c: {
                        fontSize: 12,
                        color: qrDashboardOverview.balanceLabelColor,
                        padding: [5, 0],
                    },
                },
            },
        },
        series: [
            {
                type: 'gauge',
                radius: '80%',
                clockwise: true,
                startAngle: '270',
                endAngle: '-89.9999',
                //调整间隔距离
                splitNumber: 0,
                detail: {
                    offsetCenter: [0, -20],
                    formatter: ' ',
                },
                pointer: {
                    show: false,
                },
                axisLine: {
                    show: true,
                    lineStyle: {
                        color: [
                            [0, '#228cfc'],
                            //计算比例
                            [percentage, '#228cfc'],
                            [1, '#efefef'],
                        ],
                        width: 9,
                    },
                },
                axisTick: {
                    show: false,
                },
                splitLine: {
                    show: false,
                    length: 32,
                    lineStyle: {
                        color: '#fff',
                        width: 6,
                    },
                },
                axisLabel: {
                    show: false,
                },
            },
        ],
    };
    myChart.setOption(option, true);
    // echarts 随屏幕大小改变大小
    window.addEventListener('resize', function () {
        myChart.resize();
    });
    // 资源列表
    getSourceList();
});
function getSourceList() {
    $('#sourceListBox').html(
        `<div class="h-100 d-flex align-items-center justify-content-center">${qrDashboardOverview.data_loadingHtml}......</div>`,
    );
    $.ajax({
        type: 'get',
        url: '/clientarea',
        data: {
            action: 'list',
        },
        success: function (data) {
            $('#sourceListBox').html(data);
        },
    });
}
