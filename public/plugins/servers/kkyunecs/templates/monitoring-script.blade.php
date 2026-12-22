<script>

    // 添加标志位，防止重复初始化
    var isMonitoringInitialized = false;

    $(document).ready(function() {
        $('.nav-item').click(function(){
            let tab=$(this).find('.nav-link span').html()
            if(tab==='监控' && !isMonitoringInitialized){
                // 延迟执行，确保DOM已完全渲染
                setTimeout(() => {
                    resizeAllCharts()
                    realtimeQuery()
                    isMonitoringInitialized = true;
                }, 0);
            }
        })

        // 页面加载时检查是否默认就在监控tab
        setTimeout(() => {
            if($('.nav-link.active span').html() === '监控' && !isMonitoringInitialized){
                resizeAllCharts()
                realtimeQuery()
                isMonitoringInitialized = true;
            }
        }, 500); // 改为500ms，减少等待时间
    })

    // 重置所有图表大小
    function resizeAllCharts() {
        cpuChart && cpuChart.resize();
        cacheChart && cacheChart.resize();
        diskChart && diskChart.resize();
        networkChart && networkChart.resize();
        networkBandwidthChart && networkBandwidthChart.resize();
    }

    $('.card-search li a').click(function(){
        $(this).parents('.card-search').find('li').removeClass('on')
        $(this).parent().addClass('on')
        var type = $(this).data('type')
        if (type != 'define') $('.datepicker input').val('')
    })

    // start-------------------------echars 基础样式初始化开始---------------------------------
    var cpuChart = echarts.init(document.getElementById('cpu'));
    var cacheChart = echarts.init(document.getElementById('cache'));
    var diskChart = echarts.init(document.getElementById('disk'));
    var networkChart = echarts.init(document.getElementById('network'));
    var networkBandwidthChart = echarts.init(document.getElementById('network-bandwidth'));
    // end-------------------------echars 基础样式初始化完成---------------------------------

    // 显示时间
    function formatDate(now) {
        Y = now.getFullYear() + '-';
        M = (now.getMonth() + 1 < 10 ? '0' + (now.getMonth() + 1) : now.getMonth() + 1) + '-';
        D = (now.getDate() < 10 ? ('0' + now.getDate()) : now.getDate()) + ' ';
        h = (now.getHours() < 10 ? ('0' + now.getHours()) : now.getHours()) + ':';
        m = (now.getMinutes() < 10 ? ('0' + now.getMinutes()) : now.getMinutes()) + ':';
        s = now.getSeconds() < 10 ? ('0' + now.getSeconds()) : now.getSeconds();
        return Y + M + D + h + m + s;
    }

    var st;
    var status = "{{ $product['status'] ?? '' }}"
    var cacheData = []
    var diskData = []
    var networkData =[]
    var bandwidthData =[]
    var timeX =[]
    function realtimeQuery() {
        if (status != 'on') return
        $('.j-submit.on').trigger("click")
    }
    $('.j-submit').on('click', function () {
        if (status != 'on') return
        var cur = $('.switch').find("li.on"),
            _type = cur.find('a').attr("data-type"),
            start_date = "",
            mo_type = 0,
            end_date = formatDate(new Date());

        switch (_type) {
            case "realtime":
                mo_type = 1;
                var frontOneHour = new Date(new Date().getTime() - 60 * 60 * 1000)
                start_date = formatDate(frontOneHour);
                clearInterval(st)
                st = setInterval("realtimeQuery()", 60 * 1000);
                break;
            case "day":
                mo_type = 2;
                var frontDay = new Date(new Date().getTime() - 24 * 60 * 60 * 1000)
                start_date = formatDate(frontDay);
                clearInterval(st)
                break;
            case "week":
                mo_type = 3;
                var frontWeek = new Date(new Date().getTime() - 7 * 24 * 60 * 60 * 1000)
                start_date = formatDate(frontWeek);
                clearInterval(st)
                break;
            case "month":
                mo_type = 4;
                var frontWeek = new Date(new Date().getTime() - 30 * 24 * 60 * 60 * 1000)
                start_date = formatDate(frontWeek);
                clearInterval(st)
                break;
            case "quarter":
                mo_type = 5;
                var frontWeek = new Date(new Date().getTime() - 90 * 24 * 60 * 60 * 1000)
                start_date = formatDate(frontWeek);
                clearInterval(st)
                break;
        }


        var postData = {
            start_date: start_date,
            end_date: end_date,
            func: "getProductMonitoring",
        }
        showChartId()
        $('#cache-unit').hide()
        $('#disk-unit').hide()
        $('#network-unit').hide()
        $('#network-bandwidth-unit').hide()
        cpuChart.showLoading()
        cacheChart.showLoading()
        diskChart.showLoading()
        networkChart.showLoading()
        $(".empty").remove()
        $.ajax({
            type:"post",
            url:"{!! \App\Services\Theme\ThemeOutput::jsFragment(($MODULE_CUSTOM_API ?? null)) !!}",
            data:postData,
            success:function(data){
                var res = data.data;
                var xData = [];
                var html ="<div class='empty'>" +
                    "<img src='./plugins/servers/kkyunecs/img/empty-jigui.svg'/>" +
                    "<p>暂无监控数据~</p>" +
                    "</div>";
                if (data.status == 200) {
                    if (res == false){
                        emptyHtml(html)
                        return
                    }
                    if (res.sample_info != null) {
                        res.sample_info.map(function (item) {
                            var t = item.timestamp
                                .replace(" ", "\n")
                                .replace("-", "/")
                            xData.push(t)
                        })
                    }
                    diskData = JSON.parse(JSON.stringify(res.disk))
                    cacheData = JSON.parse(JSON.stringify(res.memory))
                    networkData = JSON.parse(JSON.stringify(res.network))
                    bandwidthData = JSON.parse(JSON.stringify(res.bandwidth))
                    timeX = JSON.parse(JSON.stringify(xData))
                    reloadLineEchart(res.cpu, cpuChart, "cpu", "CPU", xData)
                    reloadLineEchart(res.disk, diskChart, "disk", "磁盘", xData)
                    reloadLineEchart(res.memory, cacheChart, "cache", "内存", xData)
                    reloadLineEchart(res.network, networkChart, "network", "流量", xData)
                    reloadLineEchart(res.bandwidth, networkBandwidthChart, "network-bandwidth", "带宽", xData)
                    // 数据加载完成后重置图表大小
                    setTimeout(() => {
                        resizeAllCharts()
                    }, 100);
                } else {
                    emptyHtml(html)
                }
            }
        })
    })

    $('.submit').on('click', function () {
        $('.j-submit').removeClass('on')
        var postData = {
            start_date: $('#starTime').val()+' 00:00:00',
            end_date: $('#endTime').val()+' 23:59:59',
            func: "getProductMonitoring",
        }
        showChartId()
        cpuChart.showLoading()
        cacheChart.showLoading()
        diskChart.showLoading()
        networkChart.showLoading()
        $(".empty").remove()
        $.ajax({
            type:"post",
            url:"{!! \App\Services\Theme\ThemeOutput::jsFragment(($MODULE_CUSTOM_API ?? null)) !!}",
            data:postData,
            success:function(data){
                var res = data.data;
                var xData = [];
                var html ="<div class='empty'>" +
                    "<img src='./plugins/servers/kkyunecs/img/empty-jigui.svg'/>" +
                    "<p>暂无监控数据~</p>" +
                    "</div>";
                if (data.status == 200) {
                    if (res == false){
                        emptyHtml(html)
                        return
                    }
                    if (res.sample_info != null) {
                        res.sample_info.map(function (item) {
                            var t = item.timestamp
                                .replace(" ", "\n")
                                .replace("-", "/")
                            xData.push(t)
                        })
                    }
                    reloadLineEchart(res.cpu, cpuChart, "cpu", "CPU", xData)
                    reloadLineEchart(res.disk, diskChart, "disk", "磁盘", xData)
                    reloadLineEchart(res.memory, cacheChart, "cache", "内存", xData)
                    reloadLineEchart(res.network, networkChart, "network", "带宽", xData)
                    // 数据加载完成后重置图表大小
                    setTimeout(() => {
                        resizeAllCharts()
                    }, 100);
                } else {
                    emptyHtml(html)
                }
            }
        })
    })
    function showChartId() {
        $("#cpu").show()
        $("#cache").show()
        $("#disk").show()
        $("#network").show()
        $("#network-bandwidth").show()
    }
    function hideChartId() {
        $("#cpu").hide()
        $("#cache").hide()
        $("#disk").hide()
        $("#network").hide()
        $("#network-bandwidth").hide()
    }
    function emptyHtml(html) {
        cpuChart.hideLoading()
        cacheChart.hideLoading()
        diskChart.hideLoading()
        networkChart.hideLoading()
        hideChartId()
        $('.empty').remove()
        $('.card-body-monitor').after(html)
    }

    // 切换单位
    $('#cache-unit').change(function(){
        reloadLineEchart(cacheData, cacheChart, "cache", "内存", timeX)
        setTimeout(() => { cacheChart && cacheChart.resize(); }, 100);
    })
    $('#disk-unit').change(function(){
        reloadLineEchart(diskData, diskChart, "disk", "磁盘", timeX)
        setTimeout(() => { diskChart && diskChart.resize(); }, 100);
    })
    $('#network-unit').change(function(){
        reloadLineEchart(networkData, networkChart, "network", "流量", timeX)
        setTimeout(() => { networkChart && networkChart.resize(); }, 100);
    })
    $('#network-bandwidth-unit').change(function(){
        reloadLineEchart(bandwidthData, networkBandwidthChart, "network-bandwidth", "带宽", timeX)
        setTimeout(() => { networkBandwidthChart && networkBandwidthChart.resize(); }, 100);
    })

    // 重载数据
    function reloadLineEchart(resData, chart, targetId, chartTitle, xData) {
        let originData=JSON.parse(JSON.stringify(resData))
        if (originData != null) {
            $("#"+targetId).show()
            var seriesData = []
            if(targetId === 'cache'){
                let noUseData = []
                let totalData = []
                let UseData = []
                originData.forEach((item,index)=>{
                    if(item.title === "空闲内存"){
                        noUseData = item.value
                    }else if(item.title === "内存分配"){
                        totalData = item.value
                    }
                })

                UseData = noUseData.map((item,index)=>{
                    let use = totalData[index] - item
                    if(use === 0 || totalData[index] === 0){
                        return 0
                    }else{
                        return (use / totalData[index] * 100).toFixed(2)
                    }
                })
                var _data = {
                        name: '内存使用率(%)',
                        type: 'line',
                        yAxisIndex : 1,
                        areaStyle: {opacity: 0.2},
                        data: UseData,
                    }
                seriesData.push(_data)

                // 使用量
                let unit = $(`#${targetId}-unit`).val()
                originData.forEach((item,index)=>{
                    if(item.title === '空闲内存'){
                        item.title = '已用内存(' + unit + ')'
                        item.value = item.value.map((v,vindex)=>{
                            return totalData[vindex] - v > totalData[vindex] ? totalData[vindex] : totalData[vindex] - v
                        })
                    }else if(item.title === '内存分配'){
                        item.title = '内存分配(' + unit + ')'
                    }

                    if( unit ==='MB'){
                        item.value = item.value.map(odata=>(odata / 1024).toFixed(2))
                    }else if(unit ==='GB'){
                        item.value = item.value.map(odata=>(odata / 1024 / 1024).toFixed(2))
                    }

                    var _data1 = {
                        name: item.title,
                        type: 'line',
                        areaStyle: {opacity: 0.2},
                        data: item.value,
                    }
                    seriesData.push(_data1)
                })
            } else if (targetId === 'network-bandwidth') {
                let unit = $(`#${targetId}-unit`).val()
                originData.forEach((item,index)=>{
                    if(unit ==='Mbps'){
                        item.value = item.value.map(odata=>(odata / 1000).toFixed(2))
                    }else if(unit ==='Gbps'){
                        item.value = item.value.map(odata=>(odata / 1000 / 1000).toFixed(2))
                    }
                    var _data = {
                        name: item.title,
                        type: 'line',
                        areaStyle: {opacity: 0.2},
                        data: item.value,
                    }
                    seriesData.push(_data)
                })
            } else{
                originData.map(function (item) {
                    if(targetId === 'disk' || targetId === 'network'){
                        let unit = $(`#${targetId}-unit`).val()
                        if( unit ==='MB' || unit ==='MiB'){
                            item.value = item.value.map(odata=>(odata / 1024).toFixed(2))
                        }else if(unit ==='GB' || unit ==='GiB'){
                            item.value = item.value.map(odata=>(odata / 1024 / 1024).toFixed(2))
                        }
                    }
                    var _data = {
                        name: item.title,
                        type: 'line',
                        areaStyle: {opacity: 0.2},
                        data: item.value,
                    }
                    seriesData.push(_data)
                })
            }

            initLineEchart(chart, chartTitle, xData, seriesData, targetId)
            chart.hideLoading()
        } else {
            $("#"+targetId).hide()
        }
    }
    // 初始化数据
    function initLineEchart (chart, chartTitle, xData, seriesData ,targetId) {
        // console.log(seriesData)
        var xAxisOpiton = {
            type: 'category',
            boundaryGap: false,
            axisLine: { //坐标轴轴线相关设置。数学上的x轴
                show: true,
                lineStyle: {
                    color: '#eaedf0'
                },
            },
            axisLabel: { //坐标轴刻度标签的相关设置
                textStyle: {
                    color: '#444444',
                    fontSize: 12,
                    lineHeight: 15
                },
                formatter: function(data) {
                    return data
                }
            },
            splitLine: {
                show: true,
                lineStyle: {
                    color: '#eaedf0'
                },
            },
            axisTick: {
                show: false,
            }
        }
        var formatter;

        let hasData = false;
        if(seriesData && seriesData.length > 0){
            seriesData.forEach(item=>{
                if(item.data &&  item.data.length ){
                    hasData = true;
                }
            })
        }

        if(hasData){
            if(targetId !== 'cpu'){
                $(`#${targetId}-unit`).show()
            }
            var option = {
                tooltip: {
                    trigger: 'axis',
                    extraCssText: 'background-color:#1e222d;opacity: 0.82;padding:15px;',
                    textStyle: {
                        fontSize: '12px',
                        color:'#ffffff'
                    },
                    axisPointer: {
                        type: "line",
                        lineStyle: {
                            type:'dashed',
                            color: "#386cfd",
                        },
                    },
                    formatter: formatter
                },
                color:['#386cfd','#ff9f59','#2cbb79'],
                legend: {
                    right: '2%',
                    textStyle: {
                        color: '#68a9ff',
                        fontSize: 12,
                        padding:[0,8,0,8]
                    }
                },
                grid: {
                    top: '15%',
                    left: '7%',
                    right: '4%',
                    bottom: '15%',
                },
                yAxis: [{
                    type: 'value',
                    splitNumber: 1.5,
                    nameTextStyle: {
                        color: "#444444",
                        fontSize: 14,
                        padding: 10,
                        fontWeight:'bold'
                    },
                    min: 0,
                    splitLine: {
                        show: true,
                        lineStyle: {
                            color: '#eaedf0'
                        },
                    },
                    axisLine: {
                        show: true,
                        lineStyle: {
                            color: "#eaedf0"
                        }
                    },
                    axisLabel: {
                        show: true,
                        textStyle: {
                            color: '#444444',
                        },
                        formatter: function(value) {
                            var val = value
                            if(val === 0) return 0
                            val = val + $(`#${targetId}-unit`).val()
                            return val
                        }
                    },
                    axisTick: {
                        show: false,
                    },
                },{
                    type: 'value',
                    splitNumber: 1.5,
                    nameTextStyle: {
                        color: "#444444",
                        fontSize: 14,
                        padding: 10,
                        fontWeight:'bold'
                    },
                    min: 0,
                    splitLine: {
                        show: true,
                        lineStyle: {
                            color: '#eaedf0'
                        },
                    },
                    axisLine: {
                        show: true,
                        lineStyle: {
                            color: "#eaedf0"
                        }
                    },
                    axisLabel: {
                        show: true,
                        textStyle: {
                            color: '#444444',
                        },
                        formatter: '{value}%'
                    },
                    axisTick: {
                        show: false,
                    },
                }],
                series: [],
            };
        }else{
            $(`#${targetId}-unit`).hide()
            var option = {
                title: {
                    text: chartTitle,
                    left: '2%',
                    textStyle: {
                        fontSize: 14
                    }
                },
                graphic: [
                    {
                        type: 'image', // 类型：文本
                        left: 'center',
                        top: '40%',
                        silent: true, // 不响应事件
                        showSpinner: false,
                        style: {
                            image: './plugins/servers/kkyunecs/img/empty-ecs-list.png',
                            width: 103,
                        }
                    },
                    {
                        type: 'text',
                        left: 'center', // 相对父元素居中
                        top: '68%', // 相对父元素上下的位置
                        style: {
                            text: '暂无数据',
                            fill: '#666',
                            fontWeight: 'normal',
                            fontSize: 16
                        }
                    }
                ],
                yAxis: null,
                xAxis: null
            }
        }

        var defineOpt = {
            xAxis: [$.extend(true, xAxisOpiton, { data: xData })],
            series: seriesData,
            title: {
                text: chartTitle,
                left: '2%',
                textStyle: {
                    fontSize: 14
                }
            }
        }
        if(xData && xData.length > 0){
            var chartOption = $.extend($.extend(true, {}, option), defineOpt)

        }else{
            var chartOption = option
        }
        chart.setOption(chartOption, true);

        window.addEventListener("resize", function() {
            chart && chart.resize();
        });

        $('.main-body').resize(function(){
            chart && chart.resize();
        })
    }
</script>
