var showPowerStatus = qrServiceDetail.showPowerStatus;
var powerStatus = {};

$(function () {
    if (showPowerStatus == '1') {
        dcimGetPowerStatus(qrServiceDetail.id);
    }

    $('#powerBox').on('click', function () {
        dcimGetPowerStatus(qrServiceDetail.id);
    });
});

var timeOut = null;
var timeInterval = null;
