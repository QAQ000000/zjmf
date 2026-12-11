var qrApiSummary = JSON.parse(
    Array.from(document.querySelectorAll('script[data-qruser-config="qruser-api-summary"]')).pop()
        .textContent,
);
// 若已开启API功能 隐藏锁定提示
if (qrApiSummary.locked) {
    $('.api-manage-modal').css('display', 'flex');
}
// 窗口大小改变,重载
// window.onresize = function () {
//location.reload()
// }
function resetApiPwd() {
    var text = '是否确定重置API';
    const content =
        '<div class="d-flex align-items-center"><i class="fas fa-exclamation-circle fs-20 text-warning mr-2"></i> ' +
        text +
        '</div>';
    $('#customModal').modal('show');
    $('#customBody').html(content);
    $('#customSureBtn').off('click.qrApiConfirm').on('click.qrApiConfirm', function () {
        $.ajax({
            url: '/zjmf_finance_api/reset',
            data: '',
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
function closeApi() {
    var text = '是否确定关闭API';
    const content =
        '<div class="d-flex align-items-center"><i class="fas fa-exclamation-circle fs-20 text-warning mr-2"></i> ' +
        text +
        '</div>';
    $('#customModal').modal('show');
    $('#customBody').html(content);
    $('#customSureBtn').off('click.qrApiConfirm').on('click.qrApiConfirm', function () {
        $.ajax({
            url: '/zjmf_finance_api/open',
            data: { api_open: 0 },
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

// 获取echarts渲染数据
var formApi = qrApiSummary.activity;

// 获取近七日时间
function getDay(day) {
    var today = new Date();
    var targetday_milliseconds = today.getTime() + 1000 * 60 * 60 * 24 * day;
    today.setTime(targetday_milliseconds);
    var tYear = today.getFullYear();
    var tMonth = today.getMonth();
    var tDate = today.getDate();
    tMonth = doHandleMonth(tMonth + 1);
    tDate = doHandleMonth(tDate);
    return tYear + '-' + tMonth + '-' + tDate;
}
function doHandleMonth(month) {
    var m = month;
    if (month.toString().length == 1) {
        m = '0' + month;
    }
    return m;
}
$(function () {
    // 默认今日echarts
    let xData = [],
        yData = [];
    xData = [getDay(-6), getDay(-5), getDay(-4), getDay(-3), getDay(-2), getDay(-1), getDay(0)];
    yData = formApi;
    drawEcharts(xData, yData);

    $('.date-select-item').each(function () {
        $(this).on('click', function () {
            // 全部取消样式
            $('.date-select-item').each(function () {
                $(this).removeClass('date-select-item-active');
            });
            // 给目标上样式
            $(this).addClass('date-select-item-active');

            //ajax 请求-本周/本月/全年

            switch ($(this)[0].dataset.date) {
                case 'week':
                    xData = [
                        getDay(-6),
                        getDay(-5),
                        getDay(-4),
                        getDay(-3),
                        getDay(-2),
                        getDay(-1),
                        getDay(0),
                    ];
                    yData = formApi;
                    drawEcharts(xData, yData);
                    break;
                // 月/年
                // case 'month':
                // xData = ['2021-05-01', '2021-05-02', '2021-05-03', '2021-05-04', '2021-05-05', '2021-05-06', '2021-05-07', '2021-05-08', '2021-05-09', '2021-05-10', '2021-05-11', '2021-05-12', '2021-05-13', '2021-05-14', '2021-05-15', '2021-05-16', '2021-05-17', '2021-05-18', '2021-05-19', '2021-05-20', '2021-05-21', '2021-05-22', '2021-05-23', '2021-05-24', '2021-05-25', '2021-05-26', '2021-05-27', '2021-05-28', '2021-05-29', '2021-05-30']
                // yData = [35, 38, 25, 40, 45, 40, 50, 60, 70, 55, 66, 77, 45, 60, 55, 35, 38, 25, 40, 45, 40, 50, 60, 70, 55, 66, 77, 45, 60, 55]
                // drawEcharts(xData, yData)
                // break;
                // case 'year':
                // xData = ['2021-01', '2021-02', '2021-03', '2021-04', '2021-05', '2021-06', '2021-07', '2021-08', '2021-09', '2021-10', '2021-11', '2021-12']
                // yData = [35, 38, 25, 40, 45, 40, 50, 60, 70, 55, 66, 77, 45, 60]
                // drawEcharts(xData, yData)
                // break;
                default:
                    break;
            }
        });
    });
});

// 日期选择筛选
function getDataFn() {
    var startTime = $('.api-charts-date-start').val();
    var endTime = $('.api-charts-date-end').val();


}

// 传入xData,yData 画图
function drawEcharts(xData, yData) {
    const chart = document.getElementById('api-charts-main');
    const style = getComputedStyle(chart);
    const label = style.getPropertyValue('--qr-color-muted').trim() || '#526176';
    const axis = style.getPropertyValue('--qr-color-control-border').trim() || '#a8b7cb';
    const grid = style.getPropertyValue('--qr-color-border').trim() || '#dce3ed';
    const line = style.getPropertyValue('--qr-color-link').trim() || '#0064ff';
    const area = style.getPropertyValue('--qr-color-accent').trim() || '#99CEFA';
    const tooltipSurface = style.getPropertyValue('--qr-color-surface').trim() || '#fff';
    const tooltipText = style.getPropertyValue('--qr-color-text').trim() || '#1d2939';
    const axisStyle = {axisLabel: {color: label}, axisLine: {lineStyle: {color: axis}}};
    const myChart = echarts.getInstanceByDom(chart) || echarts.init(chart);

    myChart.setOption({
        tooltip: {
            show: true,
            trigger: 'axis',
            axisPointer: {lineStyle: {color: axis}},
            backgroundColor: tooltipSurface,
            borderColor: grid,
            borderWidth: 1,
            textStyle: {color: tooltipText},
        },
        xAxis: {
            ...axisStyle,
            type: 'category',
            boundaryGap: false,
            data: xData,
        },
        yAxis: {
            ...axisStyle,
            type: 'value',
            splitLine: {lineStyle: {color: grid}},
        },
        series: [
            {
                name: 'API请求次数',
                data: yData,
                type: 'line',
                smooth: true,
                itemStyle: {color: line},
                lineStyle: {color: line},
                areaStyle: {color: area},
            },
        ],
    });
}
