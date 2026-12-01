var qrInvoiceApply = JSON.parse(
    Array.from(document.querySelectorAll('script[data-qruser-config="qruser-invoice-apply"]')).pop()
        .textContent,
);
// 返回
function goBack() {
    location.replace('/invoicelist?action=invoiceapply');
}
// 动态修改快递非哟领
$(document).ready(function () {
    $('#courierFees').text($('#courierOptions option:selected').val());

    $('#courierOptions').on('change', function () {
        $('#courierFees').text($('#courierOptions option:selected').val());
    });
});
//防抖

function debounce(fn, wait) {
    let timer;
    return function () {
        clearTimeout(timer);
        timer = setTimeout(() => {
            fn.apply(this, arguments); // 把参数传进去
        }, wait);
    };
}
// 确认支付
const confirmPayment = debounce(function () {
    // 表单验证
    var activeRadio = $("input[name='type']:checked").val();
    var personTitle = document.getElementById('personTitle');
    var companyTitle = document.getElementById('companyTitle');
    var courierOptions = document.getElementById('courierOptions');
    var mailingAddress = document.getElementById('mailingAddress');
    if (activeRadio === 'person') {
        if (personTitle.value == '') {
            personTitle.classList.remove('is-valid'); //清除合法状态
            personTitle.classList.add('is-invalid'); //添加非法状态
            return;
        } else {
            personTitle.classList.remove('is-invalid');
            personTitle.classList.add('is-valid');
        }
    } else if (activeRadio === 'company') {
        if (companyTitle.value == '') {
            companyTitle.classList.remove('is-valid'); //清除合法状态
            companyTitle.classList.add('is-invalid'); //添加非法状态
            return;
        } else {
            companyTitle.classList.remove('is-invalid');
            companyTitle.classList.add('is-valid');
        }
    }
    if (courierOptions.value == '') {
        courierOptions.classList.remove('is-valid'); //清除合法状态
        courierOptions.classList.add('is-invalid'); //添加非法状态
        return;
    } else {
        courierOptions.classList.remove('is-invalid');
        courierOptions.classList.add('is-valid');
    }
    if (mailingAddress.value == '') {
        mailingAddress.classList.remove('is-valid'); //清除合法状态
        mailingAddress.classList.add('is-invalid'); //添加非法状态
        return;
    } else {
        mailingAddress.classList.remove('is-invalid');
        mailingAddress.classList.add('is-valid');
    }

    const queryObj = {
        express_id: $('#courierOptions option:selected').attr('data-courierid'),
        invoice_ids: qrInvoiceApply.invoiceIds,
        post_id: $('#mailingAddress option:selected').attr('data-addressid'),
        type: $("input[name='type']:checked").val(),
        type_id: '',
    };
    if (queryObj.type == 'company') {
        queryObj.type_id = $('#companyTitle option:selected').attr('data-companytitleid');
    } else if (queryObj.type == 'person') {
        queryObj.type_id = $('#personTitle option:selected').attr('data-persontitleid');
    }

    $.ajax({
        type: 'post',
        url: '' + '/voucher/issuevoucher',
        data: JSON.stringify(queryObj),
        dataType: 'JSON',
        headers: {
            'Content-Type': 'application/json;charset=UTF-8',
        },
        success: function (data) {
            if (data.status === 1001) {
                toastr.success(data.msg, undefined, { escapeHtml: true });
                location.replace('/invoicelist?action=invoiceapply');
            } else {
                location.replace(`/viewbilling?id=${data.data.invoice_id}`);
            }
        },
    });
}, 1000);
