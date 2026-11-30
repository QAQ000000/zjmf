<?php echo \App\Services\Theme\BladeRenderer::GENERATED_PREFIX; ?>
<?php if ($themeAutoInclude ?? false) include \App\Services\Theme\BladeRenderer::compiledLayout('clientarea.header'); ?>
@if(($Think['get']['action'] ?? null) == 'add' || ($Think['get']['action'] ?? null) == 'edit')

@if($ErrorMsg)
@php($themeIncludeAttrs = \App\Services\Theme\BladeRenderer::includeAttributes(array (
  'value' => '$ErrorMsg',
), get_defined_vars()))@php(ob_start())@include('clientarea.error.alert', ['themeAutoInclude' => false, '__includeAttrs' => $themeIncludeAttrs] + $themeIncludeAttrs)<?= \App\Services\Theme\BladeRenderer::replaceIncludeAttributes(ob_get_clean(), $themeIncludeAttrs) ?>
@endif

@if($SuccessMsg)
@php($themeIncludeAttrs = \App\Services\Theme\BladeRenderer::includeAttributes(array (
  'value' => '$SuccessMsg',
  'url' => 'invoicecompany',
), get_defined_vars()))@php(ob_start())@include('clientarea.error.notifications', ['themeAutoInclude' => false, '__includeAttrs' => $themeIncludeAttrs] + $themeIncludeAttrs)<?= \App\Services\Theme\BladeRenderer::replaceIncludeAttributes(ob_get_clean(), $themeIncludeAttrs) ?>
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
<label for="formrow-email-input">{{ \App\Services\Theme\BladeRenderer::text((($Lang['issue_type'] ?? null) ?? null)) }}</label>
<div class="custom-control custom-radio">
<span class="mr-5">
<input type="radio" id="personRadio" name="issue_type" value="person" class="custom-control-input"
@if(($Invoicecompany['voucher_info']['issue_type'] ?? null)=='person')checked<?php ?>@endif> <label
class="custom-control-label" for="personRadio">{{ \App\Services\Theme\BladeRenderer::text((($Lang['personal'] ?? null) ?? null)) }}</label>
</span>
<span>
<input type="radio" id="companyRadio" name="issue_type" value="company" class="custom-control-input"
@if(($Invoicecompany['voucher_info']['issue_type'] ?? null)=='company' || ($Think['get']['action'] ?? null) !='edit')checked<?php ?>@endif> <label class="custom-control-label" for="companyRadio">{{ \App\Services\Theme\BladeRenderer::text((($Lang['company'] ?? null) ?? null)) }}</label>
</span>
</div>
</div>
</div>
<div class="col-md-6">
<div class="form-group">
<label>{{ \App\Services\Theme\BladeRenderer::text((($Lang['invoice_title'] ?? null) ?? null)) }}</label>
<input type="text" class="form-control" name="title" @if(($Invoicecompany['voucher_info']['title'] ?? null))value="{{ \App\Services\Theme\BladeRenderer::text((($Invoicecompany['voucher_info']['title'] ?? null) ?? null)) }}" @endif required>
</div>
</div>
</div>
</div>
<div class="col-md-8" id="companyType">
<div class="row">
<div class="col-md-6">
<div class="form-group">
<label for="formrow-email-input">{{ \App\Services\Theme\BladeRenderer::text((($Lang['invoice_type'] ?? null) ?? null)) }}</label>
<div class="custom-control custom-radio">
<span class="mr-5">
<input type="radio" id="addedTaxCommon" name="voucher_type" value="common"
class="custom-control-input" @if(($Invoicecompany['voucher_info']['voucher_type'] ?? null)=='common' ||
($Think['get']['action'] ?? null)=='add')checked<?php ?>@endif> <label class="custom-control-label"
for="addedTaxCommon">{{ \App\Services\Theme\BladeRenderer::text((($Lang['vat_invoice'] ?? null) ?? null)) }}</label>
</span>
<span>
<input type="radio" id="addedTaxDedicated" name="voucher_type" value="dedicated"
class="custom-control-input" @if(($Invoicecompany['voucher_info']['voucher_type'] ?? null)=='dedicated')checked<?php ?>@endif> <label class="custom-control-label" for="addedTaxDedicated">{{ \App\Services\Theme\BladeRenderer::text((($Lang['special_vat_invoice'] ?? null) ?? null)) }}</label>
</span>
</div>
</div>
</div>
<div class="col-md-6">
<div class="form-group">
<label>{{ \App\Services\Theme\BladeRenderer::text((($Lang['tax_registration_number'] ?? null) ?? null)) }}</label>
<input type="text" class="form-control" name="tax_id" id="loginID" @if(($Invoicecompany['voucher_info']['title'] ?? null))value="{{ \App\Services\Theme\BladeRenderer::text((($Invoicecompany['voucher_info']['tax_id'] ?? null) ?? null)) }}" @endif required>
</div>
</div>
</div>
<div class="row">
<div class="col-md-6">
<div class="form-group">
<label>{{ \App\Services\Theme\BladeRenderer::text((($Lang['name_deposit_bank'] ?? null) ?? null)) }}</label>
<input type="text" class="form-control" name="bank" @if(($Invoicecompany['voucher_info']['title'] ?? null))value="{{ \App\Services\Theme\BladeRenderer::text((($Invoicecompany['voucher_info']['bank'] ?? null) ?? null)) }}" @endif> </div> </div>
<div class="col-md-6">
<div class="form-group">
<label>{{ \App\Services\Theme\BladeRenderer::text((($Lang['account_number_deposit'] ?? null) ?? null)) }}</label>
<input type="text" class="form-control" name="account" @if(($Invoicecompany['voucher_info']['title'] ?? null))value="{{ \App\Services\Theme\BladeRenderer::text((($Invoicecompany['voucher_info']['account'] ?? null) ?? null)) }}" @endif
oninput="value=value.replace(/[^\d]/g,'')">
</div>
</div>
</div>
<div class="row">
<div class="col-md-6">
<div class="form-group">
<label>{{ \App\Services\Theme\BladeRenderer::text((($Lang['company_address'] ?? null) ?? null)) }}</label>
<input type="text" class="form-control" name="address" @if(($Invoicecompany['voucher_info']['title'] ?? null))value="{{ \App\Services\Theme\BladeRenderer::text((($Invoicecompany['voucher_info']['address'] ?? null) ?? null)) }}" @endif> </div>
</div> <div class="col-md-6">
<div class="form-group">
<label>{{ \App\Services\Theme\BladeRenderer::text((($Lang['contact_number'] ?? null) ?? null)) }}</label>
<input type="text" class="form-control" name="phone" @if(($Invoicecompany['voucher_info']['title'] ?? null))value="{{ \App\Services\Theme\BladeRenderer::text((($Invoicecompany['voucher_info']['phone'] ?? null) ?? null)) }}" @endif
oninput="value=value.replace(/[^\d]/g,'');if(value.length>11)value=value.slice(0,11)">
</div>
</div>
</div>
</div>
<div class="col-md-8">
<div class="row">
<div class="col-md-3">
<div class="form-group">
<button type="submit" class="btn btn-primary w-md w-100 submitBtn">{{ \App\Services\Theme\BladeRenderer::text((($Think['get']['action'] ?? null) !='edit' ?
($Lang['establish'] ?? null) :
($Lang['modify'] ?? null) ?? null)) }}</button>
</div>
</div>
<div class="col-md-3">
<div class="form-group">
<a href="invoicecompany" class="btn btn-outline-light w-md w-100">{{ \App\Services\Theme\BladeRenderer::text((($Lang['return'] ?? null) ?? null)) }}</a>
</div>
</div>
</div>
</div>
</div>
</form>
</div>
</div>

@else

@include('clientarea.includes.tablestyle', ['themeAutoInclude' => false, '__includeAttrs' => []])

<script>
$(function () {
// 排序
var status = '{!! \think\View::scriptString((($Think['get']['status'] ?? null) ?? null)) !!}'
$('.bg-light th').on('click', function () {
var sort = '{!! \think\View::scriptString((($Think['get']['sort'] ?? null) ?? null)) !!}'
location.href = 'invoicecompany?sort=' + (sort == 'desc' ? 'asc' : 'desc') + '&orderby=' + $(this).attr(
'prop') + '&page={!! \think\View::scriptString((($Think['get']['page'] ?? null) ?? null)) !!}&limit={!! \think\View::scriptString((($Think['get']['limit'] ?? null) ?? null)) !!}'
})
//排序样式
changeStyle()
function changeStyle() {
$('.bg-light th.pointer').children().children().css('color','rgba(0, 0, 0, 0.1)')
var sort = '{!! \think\View::scriptString((($Think['get']['sort'] ?? null) ?? null)) !!}'
let orderby = '{!! \think\View::scriptString((($Think['get']['orderby'] ?? null) ?? null)) !!}'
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
<a href="invoicecompany?action=add" class="btn btn-primary btn-sm waves-effect waves-light">{{ \App\Services\Theme\BladeRenderer::text((($Lang['add_invoice_information'] ?? null) ?? null)) }}</a>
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
<span>{{ \App\Services\Theme\BladeRenderer::text((($Lang['header_information'] ?? null) ?? null)) }}</span>
</th>
<th>
<span>{{ \App\Services\Theme\BladeRenderer::text((($Lang['issue_type'] ?? null) ?? null)) }}</span>
</th>
<th>
<span>{{ \App\Services\Theme\BladeRenderer::text((($Lang['invoice_type'] ?? null) ?? null)) }}</span>
</th>
<th class="pointer" prop="tax_id">
<span>{{ \App\Services\Theme\BladeRenderer::text((($Lang['tax_registration_number'] ?? null) ?? null)) }}</span>
<span class="text-black-50 d-inline-flex flex-column justify-content-center ml-1 offset-3">
<i class="bx bx-caret-up"></i>
<i class="bx bx-caret-down"></i>
</span>
</th>
<th>{{ \App\Services\Theme\BladeRenderer::text((($Lang['operating'] ?? null) ?? null)) }}</th>
</tr>
</thead>
<tbody>
@if($Invoicecompany)
@foreach(($Invoicecompany ?? []) as $list)
<tr>
<td>{{ \App\Services\Theme\BladeRenderer::text((($list['id'] ?? null) ?? null)) }}</td>
<td>{{ \App\Services\Theme\BladeRenderer::text((($list['title'] ?? null) ?? null)) }}</td>
<td>{{ \App\Services\Theme\BladeRenderer::text((($list['issue_type_zh'] ?? null) ?? null)) }}</td>
<td>{{ \App\Services\Theme\BladeRenderer::text((($list['voucher_type_zh'] ?? null) ?? null)) }}</td>
<td>{{ \App\Services\Theme\BladeRenderer::text((($list['tax_id'] ?? null) ?? null)) }}</td>
<td>
<a href="invoicecompany?action=edit&id={{ \App\Services\Theme\BladeRenderer::text((($list['id'] ?? null) ?? null)) }}" class="text-primary mr-2"><i
class="bx bx-edit-alt"></i> {{ \App\Services\Theme\BladeRenderer::text((($Lang['modify'] ?? null) ?? null)) }}</a>
<a href="javascript:void(0)" class="text-danger" onclick="delTitle('{!! \think\View::scriptString((($list['id'] ?? null) ?? null)) !!}')"><i
class="fas fa-times-circle"></i> {{ \App\Services\Theme\BladeRenderer::text((($Lang['delete'] ?? null) ?? null)) }}</a>
</td>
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
<!-- 表单底部调用开始 -->
@php($themeIncludeAttrs = \App\Services\Theme\BladeRenderer::includeAttributes(array (
  'url' => 'invoicecompany',
), get_defined_vars()))@php(ob_start())@include('clientarea.includes.tablefooter', ['themeAutoInclude' => false, '__includeAttrs' => $themeIncludeAttrs] + $themeIncludeAttrs)<?= \App\Services\Theme\BladeRenderer::replaceIncludeAttributes(ob_get_clean(), $themeIncludeAttrs) ?>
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
@endif<?php ?><?php if ($themeAutoInclude ?? false) include \App\Services\Theme\BladeRenderer::compiledLayout('clientarea.footer'); ?>
