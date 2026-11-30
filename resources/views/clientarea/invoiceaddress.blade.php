<?php echo \App\Services\Theme\BladeRenderer::GENERATED_PREFIX; ?>
<?php if ($themeAutoInclude ?? false) include \App\Services\Theme\BladeRenderer::compiledLayout('clientarea.header'); ?>
<!-- 创建编辑 -->

@if(($Think['get']['action'] ?? null) == 'add' || ($Think['get']['action'] ?? null) == 'edit')
@if($ErrorMsg)
@php($themeIncludeAttrs = \App\Services\Theme\BladeRenderer::includeAttributes(array (
  'value' => '$ErrorMsg',
), get_defined_vars()))@php(ob_start())@include('clientarea.error.alert', ['themeAutoInclude' => false, '__includeAttrs' => $themeIncludeAttrs] + $themeIncludeAttrs)<?= \App\Services\Theme\BladeRenderer::replaceIncludeAttributes(ob_get_clean(), $themeIncludeAttrs) ?>
@endif

@if($SuccessMsg)
@php($themeIncludeAttrs = \App\Services\Theme\BladeRenderer::includeAttributes(array (
  'value' => '$SuccessMsg',
  'url' => 'invoiceaddress',
), get_defined_vars()))@php(ob_start())@include('clientarea.error.notifications', ['themeAutoInclude' => false, '__includeAttrs' => $themeIncludeAttrs] + $themeIncludeAttrs)<?= \App\Services\Theme\BladeRenderer::replaceIncludeAttributes(ob_get_clean(), $themeIncludeAttrs) ?>
@endif



<link rel="stylesheet" href="@themeAsset('assets/libs/ZdCascader/ZdCascader.css')">
<script type="text/javascript" src="@themeAsset('assets/libs/ZdCascader/ZdCascader.js')"></script>
<script type="text/javascript">
var areaArr = [];
$(function () {
areaArr = {!! (\think\View::scriptJson($Areas) ?? null) !!};
zdCascaderInit()


if ('{!! \think\View::scriptString((($Think['get']['action'] ?? null) ?? null)) !!}' == 'edit') {
$('#provinceInp').val('{!! \think\View::scriptString((($Invoiceaddress['province'] ?? null) ?? null)) !!}')
$('#cityInp').val('{!! \think\View::scriptString((($Invoiceaddress['city'] ?? null) ?? null)) !!}')
$('#regionInp').val('{!! \think\View::scriptString((($Invoiceaddress['region'] ?? null) ?? null)) !!}')
}

// 是否默认地址
@if(($Think['get']['action'] ?? null) == 'add')
$('#customCheck1').prop('checked', false) 
@endif
$('#customCheck1').on('change', function () {
$('#customCheck1').val($('#customCheck1').is(':checked') ? 1 : 0)
})

if ($('input[name="username"]').val() != '' && $('#provinceInp').val() != '' && $('#cityInp').val() != '' && $('#regionInp').val() != ''
&& $('input[name="detail"]').val() != '' && $('input[name="phone"]').val() != '') {
// 提交加载中
$('.submitBtn').on('click', function () {
if ($(this).find('.bx-loader').length<1) {
$('.submitBtn').prepend('<i class="bx bx-loader bx-spin font-size-16 align-middle mr-2"></i>')
}
});
}


});
// 递归处理省市区数据
function dataFilter(arr) {

(arr || []).forEach(item => {
item.label = item.name
item.value = item.area_id
item.children = item.son
if (item.son && item.son.length) {
dataFilter(item.son)
} else {
delete item.son
delete item.children
}
})
return arr
}

// 级联初始化
function zdCascaderInit() {
// 
$('#zdCascader').zdCascader({
data: dataFilter(areaArr),
onChange: function (a, b, c) {
$('#provinceInp').val(c[2].label)
$('#cityInp').val(c[1].label)
$('#regionInp').val(c[0].label)
}
})
}

function editAddress() {
$('#addressSelectBox').html(`
<input type="text" id="zdCascader" class="w-100" required />
<input type="hidden" id="provinceInp" name="province" />
<input type="hidden" id="cityInp" name="city" />
<input type="hidden" id="regionInp" name="region" />
`)
zdCascaderInit()
}
</script>

<div class="card">
<div class="card-body">
<form method="post" class="needs-validation" novalidate id="formMain">
<div class="col-8">
<div class="form-group row mb-4">
<label class="col-sm-2 col-form-label">{{ \App\Services\Theme\BladeRenderer::text((($Lang['recipient_name'] ?? null) ?? null)) }}</label>
<div class="col-sm-10">
<input type="text" class="form-control" name="username" @if($Invoiceaddress)value="{{ \App\Services\Theme\BladeRenderer::text((($Invoiceaddress['username'] ?? null) ?? null)) }}" @endif required>
</div>
</div>
<div class="form-group row mb-4">
<label class="col-sm-2 col-form-label">{{ \App\Services\Theme\BladeRenderer::text((($Lang['choose_location'] ?? null) ?? null)) }}</label>
<div class="col-sm-10 d-flex align-items-center" id="addressSelectBox">
<input type="hidden" id="provinceInp" name="province" />
<input type="hidden" id="cityInp" name="city" />
<input type="hidden" id="regionInp" name="region" />
@if(($Think['get']['action'] ?? null) != 'edit')
<input type="text" id="zdCascader" class="w-100" required />
@else
<span>{{ \App\Services\Theme\BladeRenderer::text((($Invoiceaddress['province'] ?? null) ?? null)) }}{{ \App\Services\Theme\BladeRenderer::text((($Invoiceaddress['city'] ?? null) ?? null)) }}{{ \App\Services\Theme\BladeRenderer::text((($Invoiceaddress['region'] ?? null) ?? null)) }}</span>
<span class="bx bx-edit-alt pointer ml-2 text-primary" onclick="editAddress()"></span>
@endif
</div>
</div>
<div class="form-group row mb-4">
<label class="col-sm-2 col-form-label">{{ \App\Services\Theme\BladeRenderer::text((($Lang['detailed_address'] ?? null) ?? null)) }}</label>
<div class="col-sm-10">
<input type="text" class="form-control" name="detail" @if($Invoiceaddress)value="{{ \App\Services\Theme\BladeRenderer::text((($Invoiceaddress['detail'] ?? null) ?? null)) }}"
@endif required>
</div>
</div>
<div class="form-group row mb-4">
<label class="col-sm-2 col-form-label">{{ \App\Services\Theme\BladeRenderer::text((($Lang['contact_number'] ?? null) ?? null)) }}</label>
<div class="col-sm-10">
<input type="text" class="form-control" name="phone" @if($Invoiceaddress)value="{{ \App\Services\Theme\BladeRenderer::text((($Invoiceaddress['phone'] ?? null) ?? null)) }}"
@endif required oninput="value=value.replace(/[^\d]/g,'');if(value.length>11)value=value.slice(0,11)">
</div>
</div>
<div class="form-group row mb-4">
<label class="col-sm-2 col-form-label">{{ \App\Services\Theme\BladeRenderer::text((($Lang['postal_code'] ?? null) ?? null)) }}</label>
<div class="col-sm-10">
<input type="text" class="form-control" name="post" @if($Invoiceaddress)value="{{ \App\Services\Theme\BladeRenderer::text((($Invoiceaddress['post'] ?? null) ?? null)) }}" @endif>
</div>
</div>
<div class="form-group row justify-content-between px-3">
<input type="hidden" name="default" id="hiddenInput" />
</div>
<div class="form-group row justify-content-between px-3">
<div class="custom-control custom-checkbox mb-3">
<input type="checkbox" class="custom-control-input" id="customCheck1" name="default" 
@if(($Invoiceaddress['default'] ?? null))
checked="checked"
@endif
value="{{ \App\Services\Theme\BladeRenderer::text((($Invoiceaddress['default'] ?? null) ? ($Invoiceaddress['default'] ?? null) :'0' ?? null)) }}"> 
<label class="custom-control-label" for="customCheck1">{{ \App\Services\Theme\BladeRenderer::text((($Lang['default_address'] ?? null) ?? null)) }}</label>
</div>
<div>
<button type="submit" class="btn btn-primary btn-sm w-md submitBtn" >{{ \App\Services\Theme\BladeRenderer::text((($Lang['confirm'] ?? null) ?? null)) }}</button>
</div>
</div>

</div>
</form>
</div>
</div>
<script>
$(document).ready(function () {
$('#hiddenInput').val($('#customCheck1').val());
$('#customCheck1').on('change', function () {
$('#hiddenInput').val($('#customCheck1').val());
});
});
function submitForm() {
const formData = $('#formMain').serializeArray()
const includesDefault = formData.reduce((acc,cur)=>{
acc.push(cur.name)
return acc
},[]).includes('default')
if (!includesDefault) {
formData.push({name:'default',value:'0'})
}

// $('#formMain').submit();
}
</script>

<!-- 列表 -->
@else

@include('clientarea.includes.tablestyle', ['themeAutoInclude' => false, '__includeAttrs' => []])
<script>
$(function () {
// 排序
var status = '{!! \think\View::scriptString((($Think['get']['status'] ?? null) ?? null)) !!}'
$('.bg-light th').on('click', function () {
var sort = '{!! \think\View::scriptString((($Think['get']['sort'] ?? null) ?? null)) !!}'
location.href = 'invoiceaddress?sort=' + (sort == 'desc' ? 'asc' : 'desc') + '&orderby=' + $(this).attr(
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
<a href="invoiceaddress?action=add" class="btn btn-primary btn-sm">{{ \App\Services\Theme\BladeRenderer::text((($Lang['add_shipping_address'] ?? null) ?? null)) }}</a>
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
<col width="20%">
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
<th>{{ \App\Services\Theme\BladeRenderer::text((($Lang['recipient_name'] ?? null) ?? null)) }}</th>
<th>
<span>{{ \App\Services\Theme\BladeRenderer::text((($Lang['telephone_number'] ?? null) ?? null)) }}</span>
</th>
<th>{{ \App\Services\Theme\BladeRenderer::text((($Lang['address'] ?? null) ?? null)) }}</th>
<th>{{ \App\Services\Theme\BladeRenderer::text((($Lang['postcode'] ?? null) ?? null)) }}</th>
<th>{{ \App\Services\Theme\BladeRenderer::text((($Lang['operating'] ?? null) ?? null)) }}</th>
</tr>
</thead>

<tbody>
@if($Invoiceaddress)
@foreach(($Invoiceaddress ?? []) as $list)
<tr>
<td>
{{ \App\Services\Theme\BladeRenderer::text((($list['id'] ?? null) ?? null)) }}@if(($list['default'] ?? null)=='1')
<span class="text-warning">
<i class="fas fa-star"></i>
</span>
@endif
</td>
<td>{{ \App\Services\Theme\BladeRenderer::text((($list['username'] ?? null) ?? null)) }}</td>
<td>{{ \App\Services\Theme\BladeRenderer::text((($list['phone'] ?? null) ?? null)) }}</td>
<td>{{ \App\Services\Theme\BladeRenderer::text((($list['province'] ?? null) ?? null)) }}{{ \App\Services\Theme\BladeRenderer::text((($list['city'] ?? null) ?? null)) }}{{ \App\Services\Theme\BladeRenderer::text((($list['region'] ?? null) ?? null)) }}{{ \App\Services\Theme\BladeRenderer::text((($list['detail'] ?? null) ?? null)) }}</td>
<td>{{ \App\Services\Theme\BladeRenderer::text((($list['post'] ?? null) ?? null)) }}</td>
<td>
<a href="#" class="text-{{ \App\Services\Theme\BladeRenderer::text((($list['default'] ?? null) == '1'?'warning not-allowed':'muted' ?? null)) }}"
onclick="defaultShippingAddress({{ \App\Services\Theme\BladeRenderer::text(\think\View::scriptJson((($list['id'] ?? null) ?? null))) }},'{!! \think\View::scriptString((($list['default'] ?? null) ?? null)) !!}')"><i
class="fas fa-star"></i> {{ \App\Services\Theme\BladeRenderer::text((($Lang['as_default'] ?? null) ?? null)) }}</a>
<a href="invoiceaddress?action=edit&id={{ \App\Services\Theme\BladeRenderer::text((($list['id'] ?? null) ?? null)) }}" class="text-primary mr-2"><i
class="bx bx-edit-alt"></i> {{ \App\Services\Theme\BladeRenderer::text((($Lang['edit'] ?? null) ?? null)) }}</a>
<a href="#" class="text-danger" onclick="deleteShippingAddress({{ \App\Services\Theme\BladeRenderer::text(\think\View::scriptJson((($list['id'] ?? null) ?? null))) }})"><i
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
  'url' => 'invoiceaddress',
), get_defined_vars()))@php(ob_start())@include('clientarea.includes.tablefooter', ['themeAutoInclude' => false, '__includeAttrs' => $themeIncludeAttrs] + $themeIncludeAttrs)<?= \App\Services\Theme\BladeRenderer::replaceIncludeAttributes(ob_get_clean(), $themeIncludeAttrs) ?>
</div>
</div>
</div>
<script>
function deleteShippingAddress(id) {
$.ajax({
type: "DELETE",
url: '' + '/voucher/voucherpost',
data: {
id
},
success: function (data) {
if (data.status !== 200) {
toastr.error(data.msg)
return
}
toastr.success(data.msg)
location.reload();
}
});
}

function defaultShippingAddress(id,isDefault) {
if (isDefault == '1') return
const obj={
id,
default:1
}
$.ajax({
type: "post",
url: '' + '/voucher/voucherdefaultpost',
data: obj,
success: function (data) {
if (data.status !== 200) {
toastr.error(data.msg)
return
}
toastr.success(data.msg)
location.reload();
}
});
}
</script>

@endif<?php ?><?php if ($themeAutoInclude ?? false) include \App\Services\Theme\BladeRenderer::compiledLayout('clientarea.footer'); ?>
