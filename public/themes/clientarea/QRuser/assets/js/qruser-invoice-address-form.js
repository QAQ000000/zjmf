var qrInvoiceAddressForm = JSON.parse(
    Array.from(document.querySelectorAll('script[data-qruser-config="qruser-invoice-address-form"]')).pop()
        .textContent,
);
var areaArr = [];
$(function () {
    areaArr = qrInvoiceAddressForm.areas;
    zdCascaderInit();

    if (qrInvoiceAddressForm.action == 'edit') {
        $('#provinceInp').val(qrInvoiceAddressForm.province);
        $('#cityInp').val(qrInvoiceAddressForm.city);
        $('#regionInp').val(qrInvoiceAddressForm.region);
    }

    // 是否默认地址
    if (qrInvoiceAddressForm.action === 'add') {
        $('#customCheck1').prop('checked', false);
    }
    $('#customCheck1').on('change', function () {
        $('#customCheck1').val($('#customCheck1').is(':checked') ? 1 : 0);
    });

    if (
        $('input[name="username"]').val() != '' &&
        $('#provinceInp').val() != '' &&
        $('#cityInp').val() != '' &&
        $('#regionInp').val() != '' &&
        $('input[name="detail"]').val() != '' &&
        $('input[name="phone"]').val() != ''
    ) {
        // 提交加载中
        $('.submitBtn').on('click', function () {
            if ($(this).find('.bx-loader').length < 1) {
                $('.submitBtn').prepend(
                    '<i class="bx bx-loader bx-spin font-size-16 align-middle mr-2"></i>',
                );
            }
        });
    }
});
// 递归处理省市区数据
function dataFilter(arr) {
    (arr || []).forEach((item) => {
        item.label = item.name;
        item.value = item.area_id;
        item.children = item.son;
        if (item.son && item.son.length) {
            dataFilter(item.son);
        } else {
            delete item.son;
            delete item.children;
        }
    });
    return arr;
}

// 级联初始化
function zdCascaderInit() {
    //
    $('#zdCascader').zdCascader({
        data: dataFilter(areaArr),
        onChange: function (a, b, c) {
            $('#provinceInp').val(c[2].label);
            $('#cityInp').val(c[1].label);
            $('#regionInp').val(c[0].label);
        },
    });
}

function editAddress() {
    $('#addressSelectBox').html(`
<input type="text" id="zdCascader" class="w-100" required />
<input type="hidden" id="provinceInp" name="province" />
<input type="hidden" id="cityInp" name="city" />
<input type="hidden" id="regionInp" name="region" />
`);
    zdCascaderInit();
}
