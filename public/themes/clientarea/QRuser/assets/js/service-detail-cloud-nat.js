//net
var url = '/servicedetail?' + new URLSearchParams({ action: 'nat', id: qrServiceDetail.id });
$.ajax({
    url: url,
    type: 'GET',
    success: function (res) {
        $('#cloud_nat').html(res);
    },
});
