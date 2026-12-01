var showPowerStatus = qrServiceDetail.showPowerStatus;
var powerStatus = {
    status: '',
    des: '',
};

$(function () {
    // The full page loads the legacy function before DOM ready. Standalone panels use the fallback.
    const refresh = typeof getPowerStatus === 'function' ? getPowerStatus : requestCloudPowerStatus;
    const update = () => refresh(qrServiceDetail.id);
    if (showPowerStatus == '1') update();
    $('#powerBox').on('click', update);
});

// 获取电源状态
function requestCloudPowerStatus(id) {
    $('#powerStatusIcon').removeClass();
    $('#powerStatusIcon').addClass('bx bx-loader');

    $.ajax({
        type: 'POST',
        url: '/provision/default',
        data: {
            id,
            func: 'status',
        },
        success: function (data) {
            $('#powerStatusIcon').attr('data-content', data.data ? data.data.des : data.msg);
            $('#powerStatusIcon').removeClass();
            if (data.status != 200) {
                powerStatus.status = 'unknown';
                powerStatus.des = data.msg;
                $('#powerStatusIcon').addClass('sprite unknown');
            } else {
                powerStatus.status = data.data ? data.data.status : 'unknown';
                powerStatus.des = data.data ? data.data.des : serviceDetailLabel('unknown');
                if (powerStatus.status === 'process') {
                    $('#powerStatusIcon').addClass('bx bx-loader');
                } else if (powerStatus.status === 'on') {
                    $('#powerStatusIcon').addClass('sprite start');
                } else if (powerStatus.status === 'off') {
                    $('#powerStatusIcon').addClass('sprite closed');
                } else if (powerStatus.status === 'waiting') {
                    $('#powerStatusIcon').addClass('sprite waitOn');
                } else if (powerStatus.status === 'suspend') {
                    $('#powerStatusIcon').addClass('sprite pause');
                } else if (powerStatus.status === 'wait_reboot' || powerStatus.status === 'wait') {
                    $('#powerStatusIcon').addClass('sprite waiting');
                } else if (powerStatus.status === 'cold_migrate') {
                    $('#powerStatusIcon').addClass('iconfont icon-shujuqianyi');
                } else if (powerStatus.status === 'hot_migrate') {
                    $('#powerStatusIcon').addClass('iconfont icon-shujuqianyi');
                } else {
                    $('#powerStatusIcon').addClass('sprite unknown');
                }

                if (powerStatus.status !== 'process') {
                    // 状态改变, 清除定时器
                    clearInterval(timeInterval);
                }
            }
        },
    });
}

var timeOut = null;
var timeInterval = null;
