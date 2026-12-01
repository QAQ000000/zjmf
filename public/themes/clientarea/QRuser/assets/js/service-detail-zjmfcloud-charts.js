// 用量tabs

let usedChart = null;

let usedStartTime;

let usedEndTime;

$(document).ready(function () {
    //chartOption()

    if ($('#startingTime,#endTime').length > 0) getData();

    window.addEventListener('resize', function () {
        if (usedChart) usedChart.resize();
    });

    $('#usedLi').on('click', function () {
        if (usedChart) {
            setTimeout(function () {
                usedChart.resize();
            }, 0);
        }
    });

    $('#startingTime,#endTime').change(function () {
        usedStartTime = $('#startingTime').val();

        usedEndTime = $('#endTime').val();

        getData();
    });

    // 获取数据

    async function getData() {
        usedChart = echarts.init(document.getElementById('usedChartBox'));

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

                const xAxisData = [];

                const seriesData = [];
                const seriesData2 = [];

                (data.data || []).forEach((item) => {
                    xAxisData.push(item.time);
                    seriesData.push(item.in);
                    seriesData2.push(item.out);
                });

                usedChart = echarts.init(document.getElementById('usedChartBox'));

                usedChart.setOption({
                    backgroundColor: '#fff',
                    title: {
                        subtext: '',
                        left: 'center',
                        textAlign: 'left',
                        subtextStyle: {
                            lineHeight: 250,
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
                            //console.log('bar:', params)
                            const res = `
  <div>
  <div>接收流量(GB)：${serviceDetailEscape(params[0].value)} </div>
  <div>发送流量(GB)：${serviceDetailEscape(params[1].value)}</div>
  <div>${serviceDetailEscape(params[0].axisValue)}</div>
  </div>`;
                            return res;
                        },
                        extraCssText: 'box-shadow: 0px 4px 13px 1px rgba(1, 24, 167, 0.1);',
                    },
                    grid: {
                        left: '80',
                        top: 30,
                        x: 70,
                        x2: 50,
                        y2: 80,
                    },
                    dataZoom: [
                        // 缩放
                        {
                            type: 'inside',
                            throttle: 50,
                        },
                    ],
                    xAxis: {
                        offset: 15,
                        axisLabel: {
                            show: true,
                            textStyle: {
                                color: '#999',
                            },
                        },
                        type: 'category',
                        // 改变x轴颜色
                        axisLine: {
                            lineStyle: {
                                type: 'dashed',
                                color: '#ddd',
                                width: 1,
                            },
                        },
                        // data: ['2020-08-11 11:30:00', '2020-08-11 11:30:00', '2020-08-11 11:30:00', '2020-08-11 11:30:00', '2020-08-11 11:30:00', '2020-08-11 11:30:00', '2020-08-11 11:30:00', '2020-08-11 11:30:00', '2020-08-11 11:30:00'].map(function (str) {
                        //   return str.replace(' ', '\n')
                        // })
                        data: xAxisData,
                    },
                    yAxis: {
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
                            //  formatter: '{value}' + 'GB'
                        },
                        // 轴网格
                        splitLine: {
                            show: true,
                            lineStyle: {
                                color: '#ddd',
                                type: 'dashed',
                            },
                        },
                    },
                    series: [
                        {
                            name: '21',
                            type: 'bar',
                            stack: '接收流量',
                            barGap: '-100%',
                            //data: [136, 132, 101, 134, 90, 230, 210, 100, 300],
                            data: seriesData,
                            itemStyle: {
                                barBorderRadius: [5, 5, 0, 0],
                                color: '#737dff',
                            },
                        },
                        {
                            name: '2',
                            type: 'bar',
                            stack: '使用流量',
                            // data: [964, 182, 191, 234, 290, 330, 310, 100, 500],
                            data: seriesData2,
                            itemStyle: {
                                barBorderRadius: [5, 5, 0, 0],
                                color: '#ccc',
                                opacity: 0.3,
                            },
                        },
                    ],
                });

                // 如果初始查询没有时间, 则设置默认时间为返回数据的第一个和最后一个时间

                if (!usedStartTime || !usedEndTime) {
                    if (data.data.length) {
                        usedStartTime = new Date().getFullYear() + '-' + data.data[0].time;

                        usedEndTime = new Date().getFullYear() + '-' + data.data[data.data.length - 1].time;

                        $('#startingTime').val(data.data[0].time);

                        $('#endTime').val(data.data[data.data.length - 1].time);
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
