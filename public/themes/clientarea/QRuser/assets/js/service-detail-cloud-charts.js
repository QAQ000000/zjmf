// 用量tabs

let usedChart = null;

let usedStartTime;

let usedEndTime;

$(document).ready(function () {
    chartOption();

    if ($('#startingTime,#endTime').length > 0) getData();

    window.addEventListener('resize', function () {
        usedChart.resize();
    });

    $('#usedLi').on('click', function () {
        setTimeout(() => {
            usedChart.resize();
        }, 0);
    });

    $('#startingTime,#endTime').change(function () {
        usedStartTime = $('#startingTime').val();

        usedEndTime = $('#endTime').val();

        getData();
    });

    // 图表配置

    function chartOption() {
        if ($('#usedChartBox').length == 0) {
            return;
        }

        usedChart = echarts.init(document.getElementById('usedChartBox'));

        usedChart.setOption({
            backgroundColor: '#fff',

            title: {
                subtext: '',

                left: 'center',

                textAlign: 'left',

                subtextStyle: {
                    lineHeight: 400,
                },
            },

            tooltip: {
                backgroundColor: '#fff',

                padding: [10, 20, 10, 8],

                textStyle: {
                    color: '#000',

                    fontSize: 12,
                },

                trigger: 'axis',

                axisPointer: {
                    type: 'line',

                    lineStyle: {
                        color: '#7dcb8f',
                    },
                },

                formatter: function (params, ticket, callback) {
                    //

                    const res = `

<div>

  <div>${serviceDetailEscape(serviceDetailLabel('traffic_usage'))}：${serviceDetailEscape(params[0].value)}GB </div>

  <div>${serviceDetailEscape(params[0].axisValue)}</div>

</div>

`;

                    return res;
                },

                extraCssText: 'box-shadow: 0px 4px 13px 1px rgba(1, 24, 167, 0.1);',
            },

            grid: {
                left: '80',

                top: 20,

                x: 70,

                x2: 50,

                y2: 80,
            },

            xAxis: {
                offset: 15,

                type: 'category',

                data: [],

                boundaryGap: false,

                axisTick: {
                    show: false,
                },

                // 改变x轴颜色

                axisLine: {
                    lineStyle: {
                        type: 'dashed',

                        color: '#ddd',

                        width: 1,
                    },
                },

                axisLabel: {
                    show: true,

                    textStyle: {
                        color: '#999',
                    },
                },
            },

            yAxis: {
                type: 'value',

                // 轴网格

                splitLine: {
                    show: true,

                    lineStyle: {
                        color: '#ddd',

                        type: 'dashed',
                    },
                },

                axisTick: {
                    show: false, // 轴刻度不显示
                },

                axisLine: {
                    show: false,
                },

                axisLabel: {
                    show: true,

                    textStyle: {
                        color: '#999',
                    },

                    formatter: '{value}GB',
                },
            },

            series: [
                {
                    name: '用量',

                    type: 'line',

                    smooth: true,

                    showSymbol: true,

                    symbol: 'circle',

                    symbolSize: 3,

                    // data: ['1200', '1400', '1008', '1411', '1026', '1288', '1300', '800', '1100', '1000', '1118', '123456'],

                    data: [],

                    areaStyle: {
                        normal: {
                            color: '#d4d1da',

                            opacity: 0.2,
                        },
                    },

                    itemStyle: {
                        normal: {
                            color: '#0061ff', // 主要线条的颜色
                        },
                    },

                    lineStyle: {
                        normal: {
                            width: 4,

                            shadowColor: 'rgba(0,0,0,0.4)',

                            shadowBlur: 10,

                            shadowOffsetY: 10,
                        },
                    },
                },
            ],
        });
    }

    // 获取数据

    async function getData() {
        usedChart.showLoading({
            text: '数据正在加载...',

            color: '#999',

            textStyle: {
                fontSize: 30,

                color: '#444',
            },

            effectOption: {
                backgroundColor: 'rgba(0, 0, 0, 0)',
            },
        });

        const obj = {
            id: qrServiceDetail.id,

            start: usedStartTime,

            end: usedEndTime,
        };

        $.ajax({
            type: 'get',

            url: '/host/trafficusage',

            data: obj,

            success: function (data) {
                usedChart.hideLoading();

                if (data.status !== 200) return false;

                const xData = [];

                const seriesData = [];

                (data.data || []).forEach((item) => {
                    xData.push(item.time);

                    seriesData.push(item.value);
                });

                usedChart.setOption({
                    title: {
                        subtext: xData.length ? '' : '暂无数据',
                    },

                    xAxis: {
                        data: xData,
                    },

                    series: [
                        {
                            data: seriesData,
                        },
                    ],
                });

                // 如果初始查询没有时间, 则设置默认时间为返回数据的第一个和最后一个时间

                if (!usedStartTime || !usedEndTime) {
                    if (data.data.length) {
                        usedStartTime = new Date().getFullYear() + '-' + data.data[0].time;

                        usedEndTime = new Date().getFullYear() + '-' + data.data[data.data.length - 1].time;

                        $('#startingTime').val(new Date().getFullYear() + '-' + data.data[0].time);

                        $('#endTime').val(
                            new Date().getFullYear() + '-' + data.data[data.data.length - 1].time,
                        );
                    }
                }
            },
        });
    }

    // 分辨率改变, 重绘图表

    function resize() {
        usedChart.resize();
    }

    // 时间选择改变

    function dateChange() {
        const startTimeStamp = new Date(usedStartTime).getTime();

        const endTimeStamp = new Date(usedEndTime).getTime();

        if (usedStartTime && usedEndTime && startTimeStamp < endTimeStamp) {
            getData();
        }
    }
});
