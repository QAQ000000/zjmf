<?php echo \App\Services\Theme\BladeRenderer::GENERATED_PREFIX; ?>
<?php if ($themeAutoInclude ?? false) include \App\Services\Theme\BladeRenderer::compiledLayout('clientarea.header'); ?>
<!-- 发票查看 -->
<!-- select -->
<link rel="stylesheet"
href="@themeAsset('assets/libs/bootstrap-select/css/bootstrap-select.min.css')">
<script src="@themeAsset('assets/libs/bootstrap-select/js/bootstrap-select.min.js')"></script>
@include('clientarea.includes.paymodal', ['themeAutoInclude' => false, '__includeAttrs' => []])

@if(($Think['get']['action'] ?? null) == 'check')
<div class="card">
<div class="card-body">
<div class="container-fluid">
<div class="row mb-3">
<div class="col-12">
<label class="text-black-50">{{ \App\Services\Theme\BladeRenderer::text((($Lang['issue_type'] ?? null) ?? null)) }}：</label>
<span class="text-black">{{ \App\Services\Theme\BladeRenderer::text((($Invoicedetail['voucher']['issue_type_zh'] ?? null) ?? null)) }}</span>
</div>
<div class="col-xs-12 col-lg-6">
<label class="text-black-50">{{ \App\Services\Theme\BladeRenderer::text((($Lang['header_information'] ?? null) ?? null)) }}：</label>
<span class="text-black">{{ \App\Services\Theme\BladeRenderer::text((($Invoicedetail['voucher']['title'] ?? null) ?? null)) }}</span>
</div>
<div class="col-xs-12 col-lg-6">
<label class="text-black-50">{{ \App\Services\Theme\BladeRenderer::text((($Lang['express_information'] ?? null) ?? null)) }}：</label>
<span class="text-black">{{ \App\Services\Theme\BladeRenderer::text((($Invoicedetail['voucher']['name'] ?? null) ?? null)) }}</span>
</div>
<div class="col-12">
<label class="text-black-50">{{ \App\Services\Theme\BladeRenderer::text((($Lang['mailing_address'] ?? null) ?? null)) }}：</label>
<span
class="text-black">{{ \App\Services\Theme\BladeRenderer::text((($Invoicedetail['voucher']['province'] ?? null) ?? null)) }}{{ \App\Services\Theme\BladeRenderer::text((($Invoicedetail['voucher']['city'] ?? null) ?? null)) }}{{ \App\Services\Theme\BladeRenderer::text((($Invoicedetail['voucher']['region'] ?? null) ?? null)) }}{{ \App\Services\Theme\BladeRenderer::text((($Invoicedetail['voucher']['detail'] ?? null) ?? null)) }}</span>
</div>
</div>
</div>
<table class="table mb-0">
<thead>
<tr>
<th>{{ \App\Services\Theme\BladeRenderer::text((($Lang['product_name'] ?? null) ?? null)) }}</th>
<th>{{ \App\Services\Theme\BladeRenderer::text((($Lang['amount_money'] ?? null) ?? null)) }}</th>
<th>{{ \App\Services\Theme\BladeRenderer::text((($Lang['tax_rate'] ?? null) ?? null)) }}</th>
<th>{{ \App\Services\Theme\BladeRenderer::text((($Lang['tax_amount'] ?? null) ?? null)) }}</th>
</tr>
</thead>
<tbody>
@if(($Invoicedetail['invoices'] ?? null))
@foreach((($Invoicedetail['invoices'] ?? null) ?? []) as $list)
<tr>
<td>
@foreach((($list['items'] ?? null) ?? []) as $sublist)
<pre>{{ \App\Services\Theme\BladeRenderer::text((($sublist['description'] ?? null) ?? null)) }}</pre>
@endforeach
</td>
<td>{{ \App\Services\Theme\BladeRenderer::text((($Currency['prefix'] ?? null) ?? null)) }}{{ \App\Services\Theme\BladeRenderer::text((($list['subtotal'] ?? null) ?? null)) }}</td>
<td>{{ \App\Services\Theme\BladeRenderer::text((($list['taxed'] ?? null) ?? null)) }}</td>
<td>{{ \App\Services\Theme\BladeRenderer::text((($Currency['prefix'] ?? null) ?? null)) }}{{ \App\Services\Theme\BladeRenderer::text((($list['taxed_amount'] ?? null) ?? null)) }}</td>
</tr>
@endforeach
@else
<tr>
<td colspan="8">
<div class="no-data">{{ \App\Services\Theme\BladeRenderer::text((($Lang['nothing'] ?? null) ?? null)) }}</div>
</td>
</tr>
@endif

</tbody>
</table>
<div>{{ \App\Services\Theme\BladeRenderer::text((($Lang['deduction_invoice'] ?? null) ?? null)) }}：{{ \App\Services\Theme\BladeRenderer::text((($Currency['prefix'] ?? null) ?? null)) }}{{ \App\Services\Theme\BladeRenderer::text((($Invoicedetail['voucher_amount'] ?? null) ?? null)) }} +
{{ \App\Services\Theme\BladeRenderer::text((($Lang['invoice_mailing_express_fee'] ?? null) ?? null)) }}{{ \App\Services\Theme\BladeRenderer::text((($Currency['prefix'] ?? null) ?? null)) }}{{ \App\Services\Theme\BladeRenderer::text((($Invoicedetail['voucher']['price'] ?? null) ?? null)) }}</div>
</div>
</div>

@elseif(($Think['get']['action'] ?? null) == 'invoiceapply')

<!-- 开具发票 -->
@if(($Think['get']['type'] ?? null) == 'issue')

@if($ErrorMsg)
@php($themeIncludeAttrs = \App\Services\Theme\BladeRenderer::includeAttributes(array (
  'value' => '$ErrorMsg',
), get_defined_vars()))@php(ob_start())@include('clientarea.error.alert', ['themeAutoInclude' => false, '__includeAttrs' => $themeIncludeAttrs] + $themeIncludeAttrs)<?= \App\Services\Theme\BladeRenderer::replaceIncludeAttributes(ob_get_clean(), $themeIncludeAttrs) ?>
@endif

@if($SuccessMsg)
@php($themeIncludeAttrs = \App\Services\Theme\BladeRenderer::includeAttributes(array (
  'value' => '$SuccessMsg',
  'url' => 'invoicelists',
), get_defined_vars()))@php(ob_start())@include('clientarea.error.notifications', ['themeAutoInclude' => false, '__includeAttrs' => $themeIncludeAttrs] + $themeIncludeAttrs)<?= \App\Services\Theme\BladeRenderer::replaceIncludeAttributes(ob_get_clean(), $themeIncludeAttrs) ?>
@endif

<script type="text/javascript">
$('.selectpicker').selectpicker();
$(function () {
setIssueType()
$('input[name="type"]').on('change', function () {
setIssueType()
})
});
// 不同开具类型 展示不同字段
function setIssueType() {
var activeRadio = $("input[name='type']:checked").val()
if (activeRadio == 'person') {
$('#personTitle').show()
$('#companyTitle').hide()
} else if (activeRadio == 'company') {
$('#personTitle').hide()
$('#companyTitle').show()
}
}
</script>
<div class="card">
<div class="card-body">
<form method="post" class="needs-validation" novalidate>
<div class="form-group row mb-4">
<label for="horizontal-firstname-input" class="col-sm-1 col-form-label">{{ \App\Services\Theme\BladeRenderer::text((($Lang['issue_type'] ?? null) ?? null)) }}</label>
<div class="col-sm-11">
<div class="custom-control custom-radio">
<span class="mr-5">
<input class="custom-control-input" type="radio" id="personRadio" name="type" value="person">
<label class="custom-control-label" for="personRadio">{{ \App\Services\Theme\BladeRenderer::text((($Lang['personal'] ?? null) ?? null)) }}</label>
</span>
<span>
<input class="custom-control-input" type="radio" id="companyRadio" name="type" value="company" checked>
<label class="custom-control-label" for="companyRadio">{{ \App\Services\Theme\BladeRenderer::text((($Lang['company'] ?? null) ?? null)) }}</label>
</span>
</div>
</div>
</div>
<div class="form-group row mb-4">
<label for="horizontal-email-input" class="col-sm-1 col-form-label">{{ \App\Services\Theme\BladeRenderer::text((($Lang['header_information'] ?? null) ?? null)) }}</label>
<div class="col-sm-5">
<select id="personTitle" class="form-control select2 select2-hidden-accessible" data-select2-id="1"
tabindex="-1" aria-hidden="true">
@foreach((($Issuevoucher['title']['person'] ?? null) ?? []) as $list)
<option value="CA" data-persontitleid="{{ \App\Services\Theme\BladeRenderer::text((($list['id'] ?? null) ?? null)) }}">{{ \App\Services\Theme\BladeRenderer::text((($list['title'] ?? null) ?? null)) }}</option>
@endforeach
</select>
<select id="companyTitle" class="form-control select2 select2-hidden-accessible" data-select2-id="1"
tabindex="-1" aria-hidden="true">
@foreach((($Issuevoucher['title']['company'] ?? null) ?? []) as $list)
<option value="CA" data-companytitleid="{{ \App\Services\Theme\BladeRenderer::text((($list['id'] ?? null) ?? null)) }}">{{ \App\Services\Theme\BladeRenderer::text((($list['title'] ?? null) ?? null)) }}</option>
@endforeach
</select>
</div>
<label for="horizontal-email-input" class="col-sm-1 col-form-label">{{ \App\Services\Theme\BladeRenderer::text((($Lang['express_information'] ?? null) ?? null)) }}</label>
<div class="col-sm-5">
<select class="form-control select2 select2-hidden-accessible" id="courierOptions" data-select2-id="1"
tabindex="-1" aria-hidden="true">
@foreach((($Issuevoucher['express'] ?? null) ?? []) as $list)
<option value="{{ \App\Services\Theme\BladeRenderer::text((($list['price'] ?? null) ?? null)) }}" data-courierid="{{ \App\Services\Theme\BladeRenderer::text((($list['id'] ?? null) ?? null)) }}">{{ \App\Services\Theme\BladeRenderer::text((($list['name'] ?? null) ?? null)) }}({{ \App\Services\Theme\BladeRenderer::text((($Lang['postage'] ?? null) ?? null)) }}{{ \App\Services\Theme\BladeRenderer::text((($list['price'] ?? null) ?? null)) }})
</option>
@endforeach
</select>
</div>
</div>
<div class="form-group row mb-4">
<label for="horizontal-password-input" class="col-sm-1 col-form-label">{{ \App\Services\Theme\BladeRenderer::text((($Lang['mailing_address'] ?? null) ?? null)) }}</label>
<div class="col-sm-11">
<select class="form-control select2 select2-hidden-accessible selectpicker" id="mailingAddress"
data-select2-id="1" tabindex="-1" aria-hidden="true">
@foreach((($Issuevoucher['post'] ?? null) ?? []) as $list)
<option value="CA" selected="@if(($list['default'] ?? null) == '1')true<?php ?>@else<?php ?>false<?php ?>@endif" data-addressid="{{ \App\Services\Theme\BladeRenderer::text((($list['id'] ?? null) ?? null)) }}"
data-content="@if(($list['default'] ?? null) == '1')<i class='fas fa-star text-warning mr-2'></i>@else<i class='fas fa-star text-warning mr-2' style='opacity: 0;'></i>@endif{{ \App\Services\Theme\BladeRenderer::text(\think\View::escapeText((($list['province'] ?? null) ?? null))) }}{{ \App\Services\Theme\BladeRenderer::text(\think\View::escapeText((($list['city'] ?? null) ?? null))) }}{{ \App\Services\Theme\BladeRenderer::text(\think\View::escapeText((($list['region'] ?? null) ?? null))) }}">
{{ \App\Services\Theme\BladeRenderer::text((($list['province'] ?? null) ?? null)) }}{{ \App\Services\Theme\BladeRenderer::text((($list['city'] ?? null) ?? null)) }}{{ \App\Services\Theme\BladeRenderer::text((($list['region'] ?? null) ?? null)) }}</option>
@endforeach
</select>
</div>
</div>

<div class="form-group row justify-content-end">
<div class="col-sm-12" style="overflow: auto;">
<table class="table mb-0">
<thead>
<tr>
<th>{{ \App\Services\Theme\BladeRenderer::text((($Lang['product_name'] ?? null) ?? null)) }}</th>
<th>{{ \App\Services\Theme\BladeRenderer::text((($Lang['amount_money'] ?? null) ?? null)) }}</th>
<th>{{ \App\Services\Theme\BladeRenderer::text((($Lang['tax_rate'] ?? null) ?? null)) }}</th>
<th>{{ \App\Services\Theme\BladeRenderer::text((($Lang['tax_amount'] ?? null) ?? null)) }}</th>
</tr>
</thead>
<tbody>
@if(($Issuevoucher['invoices'] ?? null))
@foreach((($Issuevoucher['invoices'] ?? null) ?? []) as $list)
<tr>
<td>
@foreach((($list['items'] ?? null) ?? []) as $sublist)
<pre>{{ \App\Services\Theme\BladeRenderer::text((($sublist['description'] ?? null) ?? null)) }}</pre>
@endforeach
</td>
<td>{{ \App\Services\Theme\BladeRenderer::text((($Currency['prefix'] ?? null) ?? null)) }}{{ \App\Services\Theme\BladeRenderer::text((($list['subtotal'] ?? null) ?? null)) }}</td>
<td>{{ \App\Services\Theme\BladeRenderer::text((($list['taxed'] ?? null) ?? null)) }}</td>
<td>{{ \App\Services\Theme\BladeRenderer::text((($Currency['prefix'] ?? null) ?? null)) }}{{ \App\Services\Theme\BladeRenderer::text((($list['taxed_amount'] ?? null) ?? null)) }}</td>
</tr>
@endforeach
@else
<tr>
<td colspan="8">
<div class="no-data">{{ \App\Services\Theme\BladeRenderer::text((($Lang['nothing'] ?? null) ?? null)) }}</div>
</td>
</tr>
@endif

</tbody>
</table>
</div>
</div>
<div class="form-group row justify-content-between px-4">
<div>{{ \App\Services\Theme\BladeRenderer::text((($Lang['deduction_invoice'] ?? null) ?? null)) }}：{{ \App\Services\Theme\BladeRenderer::text((($Currency['prefix'] ?? null) ?? null)) }}{{ \App\Services\Theme\BladeRenderer::text((($Issuevoucher['voucher_amount'] ?? null) ?? null)) }} +
{{ \App\Services\Theme\BladeRenderer::text((($Lang['invoice_mailing_express_fee'] ?? null) ?? null)) }}<span id="courierFees"></span>
</div>

</div>
<div>
<!-- 跳账单页进行支付 -->
<button type="button" class="btn btn-primary w-md" onclick="confirmPayment()">{{ \App\Services\Theme\BladeRenderer::text((($Lang['confirm_payment'] ?? null) ?? null)) }}</button>
<button type="button" class="btn border w-md" onclick="goBack()">{{ \App\Services\Theme\BladeRenderer::text((($Lang['return'] ?? null) ?? null)) }}</button>
</div>
</form>
</div>
</div>
<script>
// 返回
function goBack() {
location.replace('/invoicelist?action=invoiceapply')
}
// 动态修改快递非哟领
$(document).ready(function () {
$('#courierFees').text($("#courierOptions option:selected").val());

$('#courierOptions').on('change', function () {
$('#courierFees').text($("#courierOptions option:selected").val());
});
});
//防抖

function debounce(fn, wait) {
let timer;
return function () {
clearTimeout(timer);
timer = setTimeout(() => {
fn.apply(this, arguments) // 把参数传进去
}, wait);
}
}
// 确认支付
const confirmPayment = debounce (function () {

// 表单验证
var activeRadio = $("input[name='type']:checked").val()
var personTitle = document.getElementById('personTitle')
var companyTitle = document.getElementById('companyTitle')
var courierOptions = document.getElementById('courierOptions')
var mailingAddress = document.getElementById('mailingAddress')
if (activeRadio === 'person') {
if (personTitle.value == '') {
personTitle.classList.remove("is-valid"); //清除合法状态
personTitle.classList.add("is-invalid"); //添加非法状态
return
} else {
personTitle.classList.remove("is-invalid");
personTitle.classList.add("is-valid");
}
} else if (activeRadio === 'company') {
if (companyTitle.value == '') {
companyTitle.classList.remove("is-valid"); //清除合法状态
companyTitle.classList.add("is-invalid"); //添加非法状态
return
} else {
companyTitle.classList.remove("is-invalid");
companyTitle.classList.add("is-valid");
}
}
if (courierOptions.value == '') {
courierOptions.classList.remove("is-valid"); //清除合法状态
courierOptions.classList.add("is-invalid"); //添加非法状态
return
} else {
courierOptions.classList.remove("is-invalid");
courierOptions.classList.add("is-valid");
}
if (mailingAddress.value == '') {
mailingAddress.classList.remove("is-valid"); //清除合法状态
mailingAddress.classList.add("is-invalid"); //添加非法状态
return
} else {
mailingAddress.classList.remove("is-invalid");
mailingAddress.classList.add("is-valid");
}

const queryObj = {
express_id: $("#courierOptions option:selected").attr("data-courierid"),
invoice_ids: {!! (\think\View::scriptJson(($Think['get']['invoice_ids'] ?? null)) ?? null) !!},
post_id: $("#mailingAddress option:selected").attr("data-addressid"),
type: $("input[name='type']:checked").val(),
type_id: '',
}
if (queryObj.type == 'company') {
queryObj.type_id = $('#companyTitle option:selected').attr('data-companytitleid')
} else if (queryObj.type == 'person') {
queryObj.type_id = $('#personTitle option:selected').attr('data-persontitleid')
}

$.ajax({
type: "post",
url: '' + '/voucher/issuevoucher',
data: JSON.stringify(queryObj),
dataType: 'JSON',
headers: {
'Content-Type': 'application/json;charset=UTF-8',
},
success: function (data) {

if (data.status === 1001) {
toastr.success(data.msg);
location.replace('/invoicelist?action=invoiceapply')
} else {

location.replace(`/viewbilling?id=${data.data.invoice_id}`)
}
}
});
},1000)
</script>

<!-- 发票申请列表 -->
@else
<script>
$(function () {
// 关键字搜索
$('#searchInp').val('{!! \think\View::scriptString((($Think['get']['keywords'] ?? null) ?? null)) !!}')

$('#searchInp').on('keydown', function (e) {
if (e.keyCode == 13) {
location.href = 'invoicelist?action=invoiceapply&keywords=' + $('#searchInp').val() +
'&sort={!! \think\View::scriptString((($Think['get']['sort'] ?? null) ?? null)) !!}&orderby={!! \think\View::scriptString((($Think['get']['orderby'] ?? null) ?? null)) !!}&page={!! \think\View::scriptString((($Think['get']['page'] ?? null) ?? null)) !!}&limit={!! \think\View::scriptString((($Think['get']['limit'] ?? null) ?? null)) !!}'
}
})
$('#searchIcon').on('click', function () {
location.href = 'invoicelist?action=invoiceapply&keywords=' + $('#searchInp').val() +
'&sort={!! \think\View::scriptString((($Think['get']['sort'] ?? null) ?? null)) !!}&orderby={!! \think\View::scriptString((($Think['get']['orderby'] ?? null) ?? null)) !!}&page={!! \think\View::scriptString((($Think['get']['page'] ?? null) ?? null)) !!}&limit={!! \think\View::scriptString((($Think['get']['limit'] ?? null) ?? null)) !!}'
});

// 排序
$('.bg-light th:not(.checkbox)').on('click', function () {
var sort = '{!! \think\View::scriptString((($Think['get']['sort'] ?? null) ?? null)) !!}'
location.href = 'invoicelist?action=invoiceapply&keywords={!! \think\View::scriptString((($Think['get']['keywords'] ?? null) ?? null)) !!}&sort=' + (sort == 'desc' ?
'asc' : 'desc') + '&orderby=' + $(this).attr('prop') +
'&page={!! \think\View::scriptString((($Think['get']['page'] ?? null) ?? null)) !!}&limit={!! \think\View::scriptString((($Think['get']['limit'] ?? null) ?? null)) !!}'
})

// 多选开具发票
var headCheckbox = $('input[name="invoiceCheckHead"]')
var rowCheckbox = $('input[name="invoiceCheckRow"]');
// [...rowCheckbox].forEach(item => {
// 
// $(item).removeAttr('checked')
// })
var invoice_ids = []
headCheckbox.on('change', function () {
if (headCheckbox.is(':checked')) {
rowCheckbox.attr('checked', true)
} else {
rowCheckbox.attr('checked', false)
}

[...rowCheckbox].forEach(item => {
invoice_ids.push(item.value)
})
// 

});

rowCheckbox.on('change', function () {
if ($(this).is(':checked')) {
invoice_ids.push($(this)[0].value)
}
});

$('#issueBtn').on('click', function () {
invoice_ids = []
$('.row-checkbox:checked').each(function () {
invoice_ids.push($(this).val())
})
if (invoice_ids.length > 0) {
var params = ''
invoice_ids.forEach(item => {
params += '&invoice_ids[]=' + item
})
location.href = 'invoicelist?action=invoiceapply&type=issue' + params
}
});


})
</script>
@include('clientarea.includes.tablestyle', ['themeAutoInclude' => false, '__includeAttrs' => []])
<div class="card">
<div class="card-body">
<div class="table-container">
<div class="table-header">
<div class="table-filter">
<div class="row">
<div class="col">
</div>
</div>
</div>
<div class="table-search">
<div class="row justify-content-end">
<div class="col-sm-6">
<div class="search-box">
<div class="position-relative">
<input type="text" class="form-control" id="searchInp" placeholder="{{ \App\Services\Theme\BladeRenderer::text((($Lang['search_by_keyword'] ?? null) ?? null)) }}">
<i class="bx bx-search-alt search-icon" id="searchIcon"></i>
</div>
</div>
</div>
</div>
</div>
</div>
<div class="table-responsive">
<table class="table tablelist">
<colgroup>
<col>
<col width="15%">
<col>
<col>
<col>
<col width="10%">
</colgroup>
<thead class="bg-light">
<tr>
<th class="checkbox"><input type="checkbox" name="invoiceCheckHead" /></th>
<th class="pointer" prop="id">
<span>{{ \App\Services\Theme\BladeRenderer::text((($Lang['bill_no'] ?? null) ?? null)) }}</span>
<span class="text-black-50 d-inline-flex flex-column justify-content-center ml-1 offset-3">
<i class="bx bx-caret-up"></i>
<i class="bx bx-caret-down"></i>
</span>
</th>
<th class="pointer" prop="subtotal">
<span>{{ \App\Services\Theme\BladeRenderer::text((($Lang['amount_money'] ?? null) ?? null)) }}</span>
<span class="text-black-50 d-inline-flex flex-column justify-content-center ml-1 offset-3">
<i class="bx bx-caret-up"></i>
<i class="bx bx-caret-down"></i>
</span>
</th>
<th class="pointer" prop="type">
<span>{{ \App\Services\Theme\BladeRenderer::text((($Lang['type'] ?? null) ?? null)) }}</span>
<span class="text-black-50 d-inline-flex flex-column justify-content-center ml-1 offset-3">
<i class="bx bx-caret-up"></i>
<i class="bx bx-caret-down"></i>
</span>
</th>
<th class="pointer" prop="paid_time">
<span>{{ \App\Services\Theme\BladeRenderer::text((($Lang['payment_time'] ?? null) ?? null)) }}</span>
<span class="text-black-50 d-inline-flex flex-column justify-content-center ml-1 offset-3">
<i class="bx bx-caret-up"></i>
<i class="bx bx-caret-down"></i>
</span>
</th>
<th>{{ \App\Services\Theme\BladeRenderer::text((($Lang['operating'] ?? null) ?? null)) }}</th>
</tr>
</thead>
<tbody>
@if($Invoiceapply)
@foreach(($Invoiceapply ?? []) as $list)
<tr>
<td><input class="row-checkbox" type="checkbox" name="invoiceCheckRow" value="{{ \App\Services\Theme\BladeRenderer::text((($list['id'] ?? null) ?? null)) }}" /></td>
<td><span class="badge badge-light"># {{ \App\Services\Theme\BladeRenderer::text((($list['id'] ?? null) ?? null)) }}</span></td>
<td>{{ \App\Services\Theme\BladeRenderer::text((($Currency['prefix'] ?? null) ?? null)) }}{{ \App\Services\Theme\BladeRenderer::text((($list['subtotal'] ?? null) ?? null)) }}</td>
<td>{{ \App\Services\Theme\BladeRenderer::text((($list['type_zh'] ?? null) ?? null)) }}</td>
<td>@if(($list['paid_time'] ?? null)){{ \App\Services\Theme\BladeRenderer::text(date("Y-m-d H:i", is_numeric((($list['paid_time'] ?? null) ?? null)) ? (int)(($list['paid_time'] ?? null) ?? null) : (int)strtotime((string)(($list['paid_time'] ?? null) ?? null)))) }}@else-@endif</td>
<td>
<a href="invoicelist?action=invoiceapply&type=issue&invoice_ids={{ \App\Services\Theme\BladeRenderer::text((($list['id'] ?? null) ?? null)) }}"
class="text-primary mr-2">{{ \App\Services\Theme\BladeRenderer::text((($Lang['invoice'] ?? null) ?? null)) }}</a>
</td>
</tr>
@endforeach
@else
<tr>
<td colspan="12">
<div class="no-data">{{ \App\Services\Theme\BladeRenderer::text((($Lang['nothing'] ?? null) ?? null)) }}</div>
</td>
</tr>
@endif
</tbody>
</table>
<button class="btn btn-primary btn-sm" id="issueBtn">{{ \App\Services\Theme\BladeRenderer::text((($Lang['invoice'] ?? null) ?? null)) }}</button>
</div>
<!-- 表单底部调用开始 -->
@php($themeIncludeAttrs = \App\Services\Theme\BladeRenderer::includeAttributes(array (
  'url' => 'invoicelist',
), get_defined_vars()))@php(ob_start())@include('clientarea.includes.tablefooter', ['themeAutoInclude' => false, '__includeAttrs' => $themeIncludeAttrs] + $themeIncludeAttrs)<?= \App\Services\Theme\BladeRenderer::replaceIncludeAttributes(ob_get_clean(), $themeIncludeAttrs) ?>
</div>
</div>
</div>

@endif

<!-- 发票列表 -->
@else

@include('clientarea.includes.tablestyle', ['themeAutoInclude' => false, '__includeAttrs' => []])
<script>
$(function () {
// 排序
var status = '{!! \think\View::scriptString((($Think['get']['status'] ?? null) ?? null)) !!}'
$('.bg-light th').on('click', function () {
var sort = '{!! \think\View::scriptString((($Think['get']['sort'] ?? null) ?? null)) !!}'
location.href = 'invoicelist?sort=' + (sort == 'desc' ? 'asc' : 'desc') + '&orderby=' + $(this).attr(
'prop') + '&page={!! \think\View::scriptString((($Think['get']['page'] ?? null) ?? null)) !!}&limit={!! \think\View::scriptString((($Think['get']['limit'] ?? null) ?? null)) !!}'
})
//排序样式
changeStyle()

function changeStyle() {
$('.bg-light th.pointer').children().children().css('color', 'rgba(0, 0, 0, 0.1)')
var sort = '{!! \think\View::scriptString((($Think['get']['sort'] ?? null) ?? null)) !!}'
let orderby = '{!! \think\View::scriptString((($Think['get']['orderby'] ?? null) ?? null)) !!}'
let index,
n
if (orderby === 'create_time') {
n = 0
} else if (orderby === 'amount') {
n = 1
} else if (orderby === 'status') {
n = 2
}
if (sort === 'desc') {
index = 1 + 2 * n
} else if (sort === 'asc') {
index = 0 + 2 * n
}
$('.bg-light th.pointer').children().children().eq(index).css('color', 'rgba(0, 0, 0, 0.8)')
}
})

function payamount(invoiceid) {
var url = '' + '/pay?action=billing';
$.ajax({
type: "POST",
data: {
invoiceid: invoiceid
},
url: url,
success: function (data) {

$("#pay .modal-body").html(data);
$('.pay').modal('show');
}
})
}
</script>
<div class="card">
<div class="card-body">
<a href="invoicelist?action=invoiceapply">
<button type="button"
class="btn btn-success btn-sm waves-effect waves-light mb-2">{{ \App\Services\Theme\BladeRenderer::text((($Lang['invoice_application'] ?? null) ?? null)) }}</button>
</a>
<div class="table-container">

<div class="table-responsive">
<table class="table tablelist">
<colgroup>
<col>
<col>
<col>
<col>
<col>
<col>
<col width="15%">
</colgroup>
<thead class="bg-light">
<tr>
<th class="pointer" prop="create_time">
<span>{{ \App\Services\Theme\BladeRenderer::text((($Lang['application_time'] ?? null) ?? null)) }}</span>
<span class="text-black-50 d-inline-flex flex-column justify-content-center ml-1 offset-3">
<i class="bx bx-caret-up"></i>
<i class="bx bx-caret-down"></i>
</span>
</th>
<th>
<span>{{ \App\Services\Theme\BladeRenderer::text((($Lang['invoice_title'] ?? null) ?? null)) }}</span>
</th>
<th class="pointer" prop="amount">
<span>{{ \App\Services\Theme\BladeRenderer::text((($Lang['total_invoice_amount'] ?? null) ?? null)) }}</span>
<span class="text-black-50 d-inline-flex flex-column justify-content-center ml-1 offset-3">
<i class="bx bx-caret-up"></i>
<i class="bx bx-caret-down"></i>
</span>
</th>
<th class="pointer" prop="status">
<span>{{ \App\Services\Theme\BladeRenderer::text((($Lang['invoice_status'] ?? null) ?? null)) }}</span>
<span class="text-black-50 d-inline-flex flex-column justify-content-center ml-1 offset-3">
<i class="bx bx-caret-up"></i>
<i class="bx bx-caret-down"></i>
</span>
</th>
<th>{{ \App\Services\Theme\BladeRenderer::text((($Lang['mailing_address'] ?? null) ?? null)) }}</th>
<th>
<span>{{ \App\Services\Theme\BladeRenderer::text((($Lang['express'] ?? null) ?? null)) }}</span>
</th>
<th>{{ \App\Services\Theme\BladeRenderer::text((($Lang['operating'] ?? null) ?? null)) }}</th>
</tr>
</thead>
<tbody>
@if($Invoicelist)
@foreach(($Invoicelist ?? []) as $list)
<tr>
<td>@if(($list['create_time'] ?? null)){{ \App\Services\Theme\BladeRenderer::text(date("Y-m-d H:i", is_numeric((($list['create_time'] ?? null) ?? null)) ? (int)(($list['create_time'] ?? null) ?? null) : (int)strtotime((string)(($list['create_time'] ?? null) ?? null)))) }}@else-@endif</td>
<td>{{ \App\Services\Theme\BladeRenderer::text((($list['title'] ?? null) ?? null)) }}</td>
<td>
@if(($list['invoices_subtotal'] ?? null))
{{ \App\Services\Theme\BladeRenderer::text((($Currency['prefix'] ?? null) ?? null)) }}{{ \App\Services\Theme\BladeRenderer::text((($list['invoices_subtotal'] ?? null) ?? null)) }}{{ \App\Services\Theme\BladeRenderer::text((($Currency['suffix'] ?? null) ?? null)) }}@else-
@endif
</td>
<td>{{ \App\Services\Theme\BladeRenderer::text((($list['status_zh'] ?? null) ?? null)) }}</td>
<td>{{ \App\Services\Theme\BladeRenderer::text((($list['province'] ?? null) ?? null)) }}{{ \App\Services\Theme\BladeRenderer::text((($list['city'] ?? null) ?? null)) }}{{ \App\Services\Theme\BladeRenderer::text((($list['region'] ?? null) ?? null)) }}{{ \App\Services\Theme\BladeRenderer::text((($list['detail'] ?? null) ?? null)) }}</td>
<td>{{ \App\Services\Theme\BladeRenderer::text((($list['name'] ?? null) ?? null)) }}</td>
<td>
<a href="invoicelist?action=check&id={{ \App\Services\Theme\BladeRenderer::text((($list['id'] ?? null) ?? null)) }}" class="text-success mr-2"><i class="fas fa-eye"></i>
{{ \App\Services\Theme\BladeRenderer::text((($Lang['see'] ?? null) ?? null)) }}</a>
@if(($list['status'] ?? null) == 'Unpaid')
<a href="javascript: payamount({{ \App\Services\Theme\BladeRenderer::text(\think\View::scriptJson((($list['invoice_id'] ?? null) ?? null))) }});" class="text-primary mr-2"><i
class="fas fa-check-circle"></i> {{ \App\Services\Theme\BladeRenderer::text((($Lang['payment'] ?? null) ?? null)) }}</a>
@endif
</td>
</tr>
@endforeach
@else
<tr>
<td colspan="12">
<div class="no-data">{{ \App\Services\Theme\BladeRenderer::text((($Lang['nothing'] ?? null) ?? null)) }}</div>
</td>
</tr>
@endif
</tbody>
</table>
</div>
<!-- 表单底部调用开始 -->
@php($themeIncludeAttrs = \App\Services\Theme\BladeRenderer::includeAttributes(array (
  'url' => 'invoicelist',
), get_defined_vars()))@php(ob_start())@include('clientarea.includes.tablefooter', ['themeAutoInclude' => false, '__includeAttrs' => $themeIncludeAttrs] + $themeIncludeAttrs)<?= \App\Services\Theme\BladeRenderer::replaceIncludeAttributes(ob_get_clean(), $themeIncludeAttrs) ?>
</div>
</div>
</div>


@endif<?php ?><?php if ($themeAutoInclude ?? false) include \App\Services\Theme\BladeRenderer::compiledLayout('clientarea.footer'); ?>
