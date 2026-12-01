// 图表tabs
$(document).ready(function () {
    getComponentData();
});

let switch_id = [];
let chartsData = [];
let timeArray = [];
let name = [];
let typeArray = [];
let myChart = null;

$('#chartLi').on('click', function () {
    setTimeout(function () {
        myChart.resize();
    }, 0);
});
async function getChartDataFn(index) {
    selectTimeTypeFunc(index);
    const queryObj = {
        id: qrServiceDetail.id,
        switch_id: switch_id[index],
        port_name: name[index],
        start_time: moment(timeArray[index].startTime).valueOf(),
    };
    $.ajax({
        type: 'post',
        url: '' + '/dcim/traffic',
        data: queryObj,
        success: function (data) {
            var obj = data.data.traffic || [];
            var inArray = [];
            var outArray = [];
            var xName = [];
            var inVal = [];
            var outVal = [];
            for (const item of obj) {
                if (item.type === 'in') {
                    inArray.push(item);
                    xName.push(moment(item.time).format('MM-DD HH:mm:ss'));
                    inVal.push(item.value);
                } else if (item.type === 'out') {
                    outArray.push(item);
                    outVal.push(item.value);
                }
            }
            chartFunc(index, xName, inVal, outVal, data.data.unit);
            if (data.status === 200) {
                var obj = data.data.traffic;
                var inArray = [];
                var outArray = [];
                var xName = [];
                var inVal = [];
                var outVal = [];
                for (const item of obj) {
                    if (item.type === 'in') {
                        inArray.push(item);
                        xName.push(moment(item.time).format('MM-DD HH:mm:ss'));
                        inVal.push(item.value);
                    } else if (item.type === 'out') {
                        outArray.push(item);
                        outVal.push(item.value);
                    }
                }
                chartFunc(index, xName, inVal, outVal, data.data.unit);
            }
        },
    });
}

async function getComponentData() {
    const obj = {
        id: qrServiceDetail.id,
    };
    $.ajax({
        type: 'GET',
        url: '' + '/dcim/detail',
        data: obj,
        success: function (data) {
            if (data.status !== 200) {
                return;
            }
            chartsData = data.data.switch ? data.data.switch : [];
            let str = ``;
            for (let i = 0; i < chartsData.length; i++) {
                const item = chartsData[i];
                timeArray.push({
                    startTime: '',
                    endTime: '',
                });
                typeArray.push({
                    type: '7',
                });
                switch_id.push(chartsData[i].switch_id);
                name.push(chartsData[i].name);
                str += `<div
                    class="w-100 h-100">
                    <select class="form-control" id="chartSelect${i}" class="second_type" name="type" onchange="getChartDataFn(${i})">
                      <option value="24">24${serviceDetailEscape(serviceDetailLabel('hour'))}</option>
                      <option value="3">3${serviceDetailEscape(serviceDetailLabel('day'))}</option>
                      <option value="7" selected>7${serviceDetailEscape(serviceDetailLabel('day'))}</option>
                      <option value="30">30${serviceDetailEscape(serviceDetailLabel('day'))}</option>
                      <option value="999">${serviceDetailEscape(serviceDetailLabel('whole'))}</option>
                    </select>
                    <div style="height: 500px" class="w-100 h-100 d-flex justify-content-center" id="balanceCharts${i}"></div>
                    </div>`;
            }
            $('#home1').append(str);
            for (let j = 0; j < chartsData.length; j++) {
                getChartDataFn(j);
            }
        },
    });
}

function selectTimeTypeFunc(index) {
    typeArray[index].type = $(`#chartSelect${index}`).val();

    if (typeArray[index].type === '7') {
        // 7天
        timeArray[index].startTime = moment(Date.now() - 7 * 24 * 3600 * 1000).format('YYYY-MM-DD');
    } else if (typeArray[index].type === '3') {
        // 3天
        timeArray[index].startTime = moment(Date.now() - 3 * 24 * 3600 * 1000).format('YYYY-MM-DD');
    } else if (typeArray[index].type === '30') {
        // 30天
        timeArray[index].startTime = moment(Date.now() - 30 * 24 * 3600 * 1000).format('YYYY-MM-DD');
    } else if (typeArray[index].type === '24') {
        // 24h
        timeArray[index].startTime = moment(Date.now() - 24 * 3600 * 1000).format('YYYY-MM-DD');
    } else if (typeArray[index].type === '999') {
        // q全部
        timeArray[index].startTime = '';
    }
}

function chartFunc(index, xNameArray, inValArray, outValArray, unitY) {
    var inflow = serviceDetailLabel('inflow_flow');
    var outflow = serviceDetailLabel('outflow_flow');
    // 基于准备好的dom，初始化echarts实例
    myChart = echarts.init(document.getElementById('balanceCharts' + index));
    var option = {
        tooltip: {
            show: true,
            backgroundColor: '#fff',
            borderColor: '#eee',
            showContent: true,
            extraCssText: 'box-shadow: 0 1px 9px rgba(0, 0, 0, 0.1);',
            textStyle: {
                color: '#1e1e2d',
                textBorderWidth: 1,
            },
            trigger: 'axis',
            axisPointer: {
                color: '#D9DAEA',
            },
        },
        grid: {
            left: '5%',
            right: '5%',
            bottom: '10%',
            top: '8%',
            containLabel: true,
        },
        color: ['#007bfc', '#3fbf70'],
        dataZoom: [
            // 缩放
            {
                type: 'inside',
                throttle: 50,
            },
        ],
        xAxis: {
            splitLine: {
                show: false,
            },
            axisLine: {
                lineStyle: {
                    color: '#1e1e2d',
                },
            },
            axisTick: {
                show: false,
            },
            type: 'category',
            boundaryGap: false,
            data: xNameArray,
        },
        yAxis: {
            axisLabel: {
                // formatter: '{value}' + unitY
                formatter: function (value) {
                    return value + unitY;
                },
            },
            axisLine: {
                show: false,
            },
            minorTick: {
                show: false,
            },
            axisTick: {
                show: false,
            },
            splitLine: {
                lineStyle: {
                    color: '#f5f4f8',
                },
            },
            type: 'value',
        },
        series: [
            {
                name: inflow,
                type: 'line',
                smooth: true,
                data: inValArray,
            },
            {
                name: outflow,
                type: 'line',
                smooth: true,
                data: outValArray,
            },
        ],
    };
    myChart.setOption(option, true); // true重绘
    window.addEventListener('resize', function () {
        myChart.resize();
    });
}
