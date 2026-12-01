// 获取基础数据

const obj = {
    host_id: qrServiceDetail.id,
};

$.ajax({
    type: 'get',

    url: '/host/dedicatedserver',

    data: obj,

    success: function (data) {
        const totalFlow = data.data.host_data.bwlimit; // 总流量

        const usedFlow = data.data.host_data.bwusage.toFixed(1); // 已用流量

        const remainingFlow = (totalFlow - usedFlow).toFixed(1);

        let percentUsed = 100 - parseInt((usedFlow / totalFlow) * 100) || 0;

        $('#totalProgress')
            .css('width', percentUsed + '%')
            .attr('aria-valuenow', percentUsed)
            .text(`${percentUsed}%`);

        $('#usedFlowSpan').text(`${usedFlow > 1024 ? (usedFlow / 1024).toFixed(2) + 'TB' : usedFlow + 'GB'}`);
        $('#remainingFlow').text(
            `${remainingFlow > 1024 ? (remainingFlow / 1024).toFixed(2) + 'TB' : remainingFlow + 'GB'}`,
        );

        // 产品状态
        $('#statusBox').append($('<span>').addClass('sprite2').addClass(data.data.host_data.domainstatus));
    },
});
