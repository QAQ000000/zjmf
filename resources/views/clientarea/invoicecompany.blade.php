@use('App\Services\Theme\ThemeOutput', 'Theme')
@extends($themeLayout ?? 'clientarea.layouts.fragment')
@section('content')
@if(($themeQuery['action'] ?? null) == 'add' || ($themeQuery['action'] ?? null) == 'edit')

@if($ErrorMsg)
@include('clientarea.error.alert', ['value' => ($ErrorMsg ?? '')])
@endif

@if($SuccessMsg)
@include('clientarea.error.notifications', ['value' => ($SuccessMsg ?? ''), 'url' => 'invoicecompany'])
@endif

<script type="text/javascript">
$(function () {
setIssueType()
$('input[name="issue_type"]').on('change', function () {
setIssueType()
})

// 提交加载中
$('.submitBtn').on('click', function () {
$('.submitBtn').prepend('<i class="bx bx-loader bx-spin font-size-16 align-middle mr-2"></i>')
});

setLoginIDRequire()
$("input[name='issue_type']").on('change', function () {
console.log($("input[name='issue_type']:checked").val())
setLoginIDRequire()
});
});
function setLoginIDRequire() {
let issuingType = $("input[name='issue_type']:checked").val()
console.log('issuingType: ', issuingType);
if (issuingType == 'person') {
$("input[name='tax_id']").removeAttr('required');
} else if (issuingType == 'company') {
$("input[name='tax_id']").attr('required', 'required');
}
}
// 不同开具类型 展示不同字段
function setIssueType() {
var activeRadio = $("input[name='issue_type']:checked").val()
if (activeRadio === 'person') {
$('#companyType').hide()
} else if (activeRadio === 'company') {
$('#companyType').show()
}
}

</script>

<div class="card">
<div class="card-body">
<form method="post" class="needs-validation" novalidate>
<div class="row">
<div class="col-md-8">
<div class="row">
<div class="col-md-6">
<div class="form-group">
<label for="formrow-email-input">{{ $Lang['issue_type'] ?? '' }}</label>
<div class="custom-control custom-radio">
<span class="mr-5">
<input type="radio" id="personRadio" name="issue_type" value="person" class="custom-control-input"
@checked(($Invoicecompany['voucher_info']['issue_type'] ?? null)=='person')> <label
class="custom-control-label" for="personRadio">{{ $Lang['personal'] ?? '' }}</label>
</span>
<span>
<input type="radio" id="companyRadio" name="issue_type" value="company" class="custom-control-input"
@checked(($Invoicecompany['voucher_info']['issue_type'] ?? null)=='company' || ($themeQuery['action'] ?? null) !='edit')> <label class="custom-control-label" for="companyRadio">{{ $Lang['company'] ?? '' }}</label>
</span>
</div>
</div>
</div>
<div class="col-md-6">
<div class="form-group">
<label>{{ $Lang['invoice_title'] ?? '' }}</label>
<input type="text" class="form-control" name="title" @if(($Invoicecompany['voucher_info']['title'] ?? null))value="{{ $Invoicecompany['voucher_info']['title'] ?? '' }}" @endif required>
</div>
</div>
</div>
</div>
<div class="col-md-8" id="companyType">
<div class="row">
<div class="col-md-6">
<div class="form-group">
<label for="formrow-email-input">{{ $Lang['invoice_type'] ?? '' }}</label>
<div class="custom-control custom-radio">
<span class="mr-5">
<input type="radio" id="addedTaxCommon" name="voucher_type" value="common"
class="custom-control-input" @checked(($Invoicecompany['voucher_info']['voucher_type'] ?? null)=='common' ||
($themeQuery['action'] ?? null)=='add')> <label class="custom-control-label"
for="addedTaxCommon">{{ $Lang['vat_invoice'] ?? '' }}</label>
</span>
<span>
<input type="radio" id="addedTaxDedicated" name="voucher_type" value="dedicated"
class="custom-control-input" @checked(($Invoicecompany['voucher_info']['voucher_type'] ?? null)=='dedicated')> <label class="custom-control-label" for="addedTaxDedicated">{{ $Lang['special_vat_invoice'] ?? '' }}</label>
</span>
</div>
</div>
</div>
<div class="col-md-6">
<div class="form-group">
<label>{{ $Lang['tax_registration_number'] ?? '' }}</label>
<input type="text" class="form-control" name="tax_id" id="loginID" @if(($Invoicecompany['voucher_info']['title'] ?? null))value="{{ $Invoicecompany['voucher_info']['tax_id'] ?? '' }}" @endif required>
</div>
</div>
</div>
<div class="row">
<div class="col-md-6">
<div class="form-group">
<label>{{ $Lang['name_deposit_bank'] ?? '' }}</label>
<input type="text" class="form-control" name="bank" @if(($Invoicecompany['voucher_info']['title'] ?? null))value="{{ $Invoicecompany['voucher_info']['bank'] ?? '' }}" @endif> </div> </div>
<div class="col-md-6">
<div class="form-group">
<label>{{ $Lang['account_number_deposit'] ?? '' }}</label>
<input type="text" class="form-control" name="account" @if(($Invoicecompany['voucher_info']['title'] ?? null))value="{{ $Invoicecompany['voucher_info']['account'] ?? '' }}" @endif
oninput="value=value.replace(/[^\d]/g,'')">
</div>
</div>
</div>
<div class="row">
<div class="col-md-6">
<div class="form-group">
<label>{{ $Lang['company_address'] ?? '' }}</label>
<input type="text" class="form-control" name="address" @if(($Invoicecompany['voucher_info']['title'] ?? null))value="{{ $Invoicecompany['voucher_info']['address'] ?? '' }}" @endif> </div>
</div> <div class="col-md-6">
<div class="form-group">
<label>{{ $Lang['contact_number'] ?? '' }}</label>
<input type="text" class="form-control" name="phone" @if(($Invoicecompany['voucher_info']['title'] ?? null))value="{{ $Invoicecompany['voucher_info']['phone'] ?? '' }}" @endif
oninput="value=value.replace(/[^\d]/g,'');if(value.length>11)value=value.slice(0,11)">
</div>
</div>
</div>
</div>
<div class="col-md-8">
<div class="row">
<div class="col-md-3">
<div class="form-group">
<button type="submit" class="btn btn-primary w-md w-100 submitBtn">{{ (($themeQuery['action'] ?? null) !='edit' ?
($Lang['establish'] ?? null) :
($Lang['modify'] ?? null) ?? null) }}</button>
</div>
</div>
<div class="col-md-3">
<div class="form-group">
<a href="invoicecompany" class="btn btn-outline-light w-md w-100">{{ $Lang['return'] ?? '' }}</a>
</div>
</div>
</div>
</div>
</div>
</form>
</div>
</div>

@else

@include('clientarea.includes.tablestyle')

<script>
$(function () {
// 排序
var status = '{!! Theme::jsFragment(($themeQuery['status'] ?? null)) !!}'
$('.bg-light th').on('click', function () {
var sort = '{!! Theme::jsFragment(($themeQuery['sort'] ?? null)) !!}'
location.href = 'invoicecompany?sort=' + (sort == 'desc' ? 'asc' : 'desc') + '&orderby=' + $(this).attr(
'prop') + '&page={!! Theme::jsFragment(($themeQuery['page'] ?? null)) !!}&limit={!! Theme::jsFragment(($themeQuery['limit'] ?? null)) !!}'
})
//排序样式
changeStyle()
function changeStyle() {
$('.bg-light th.pointer').children().children().css('color','rgba(0, 0, 0, 0.1)')
var sort = '{!! Theme::jsFragment(($themeQuery['sort'] ?? null)) !!}'
let orderby = '{!! Theme::jsFragment(($themeQuery['orderby'] ?? null)) !!}'
let index,
n
if(orderby === 'id') {
n = 0
} else if(orderby === 'tax_id') {
n = 1
} 
if (sort === 'desc') {
index = 1 + 2 * n
} else if(sort === 'asc'){
index = 0 + 2 * n
}
$('.bg-light th.pointer').children().children().eq(index).css('color','rgba(0, 0, 0, 0.8)')
}
})
</script>
<div class="card">
<div class="card-body">
<div class="table-container">

<div class="table-header">
<div class="table-tools">
<a href="invoicecompany?action=add" class="btn btn-primary btn-sm waves-effect waves-light">{{ $Lang['add_invoice_information'] ?? '' }}</a>
</div>
<div class="table-tools">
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
<col width="15%">
</colgroup>
<thead class="bg-light">
<tr>
<th class="pointer" prop="id">
<span>ID</span>
<span class="text-black-50 d-inline-flex flex-column justify-content-center ml-1 offset-3">
<i class="bx bx-caret-up"></i>
<i class="bx bx-caret-down"></i>
</span>
</th>
<th>
<span>{{ $Lang['header_information'] ?? '' }}</span>
</th>
<th>
<span>{{ $Lang['issue_type'] ?? '' }}</span>
</th>
<th>
<span>{{ $Lang['invoice_type'] ?? '' }}</span>
</th>
<th class="pointer" prop="tax_id">
<span>{{ $Lang['tax_registration_number'] ?? '' }}</span>
<span class="text-black-50 d-inline-flex flex-column justify-content-center ml-1 offset-3">
<i class="bx bx-caret-up"></i>
<i class="bx bx-caret-down"></i>
</span>
</th>
<th>{{ $Lang['operating'] ?? '' }}</th>
</tr>
</thead>
<tbody>
@if($Invoicecompany)
@foreach(($Invoicecompany ?? []) as $list)
<tr>
<td>{{ $list['id'] ?? '' }}</td>
<td>{{ $list['title'] ?? '' }}</td>
<td>{{ $list['issue_type_zh'] ?? '' }}</td>
<td>{{ $list['voucher_type_zh'] ?? '' }}</td>
<td>{{ $list['tax_id'] ?? '' }}</td>
<td>
<a href="invoicecompany?action=edit&id={{ $list['id'] ?? '' }}" class="text-primary mr-2"><i
class="bx bx-edit-alt"></i> {{ $Lang['modify'] ?? '' }}</a>
<a href="javascript:void(0)" class="text-danger" onclick="delTitle('{!! Theme::jsFragment(($list['id'] ?? null)) !!}')"><i
class="fas fa-times-circle"></i> {{ $Lang['delete'] ?? '' }}</a>
</td>
</tr>
@endforeach
@else
<tr>
<td colspan="8">
<div class="no-data">{{ $Lang['nothing'] ?? '' }}</div>
</td>
</tr>
@endif
</tbody>
</table>
</div>
<!-- 表单底部调用开始 -->
@include('clientarea.includes.tablefooter', ['url' => 'invoicecompany'])
</div>
</div>
</div>
<script>
function delTitle(id) {
console.log(id)
$.ajax({
type: "DELETE",
url: '/voucher/voucherinfo',
data: {
id
},
success: function (data) {
if (data.status !== 200) {
toastr.error(data.msg)
return
}
toastr.success(data.msg)
location.reload()
}
});
}
</script>
@endif
@endsection
