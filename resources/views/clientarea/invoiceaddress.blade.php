@use('Illuminate\Support\Js', 'Js')
@use('App\Services\Theme\ThemeOutput', 'Theme')
@extends($themeLayout ?? 'clientarea.layouts.fragment')
@section('content')
<!-- 创建编辑 -->

@if(($themeQuery['action'] ?? null) == 'add' || ($themeQuery['action'] ?? null) == 'edit')
@if($ErrorMsg)
@include('clientarea.error.alert', ['value' => ($ErrorMsg ?? '')])
@endif

@if($SuccessMsg)
@include('clientarea.error.notifications', ['value' => ($SuccessMsg ?? ''), 'url' => 'invoiceaddress'])
@endif



<link rel="stylesheet" href="@themeAsset('assets/libs/ZdCascader/ZdCascader.css')">
<script type="text/javascript" src="@themeAsset('assets/libs/ZdCascader/ZdCascader.js')"></script>
<script type="text/javascript">
var areaArr = [];
$(function () {
areaArr = {!! (Js::encode($Areas) ?? null) !!};
zdCascaderInit()


if ('{!! Theme::jsFragment(($themeQuery['action'] ?? null)) !!}' == 'edit') {
$('#provinceInp').val('{!! Theme::jsFragment(($Invoiceaddress['province'] ?? null)) !!}')
$('#cityInp').val('{!! Theme::jsFragment(($Invoiceaddress['city'] ?? null)) !!}')
$('#regionInp').val('{!! Theme::jsFragment(($Invoiceaddress['region'] ?? null)) !!}')
}

// 是否默认地址
@if(($themeQuery['action'] ?? null) == 'add')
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
<label class="col-sm-2 col-form-label">{{ $Lang['recipient_name'] ?? '' }}</label>
<div class="col-sm-10">
<input type="text" class="form-control" name="username" @if($Invoiceaddress)value="{{ $Invoiceaddress['username'] ?? '' }}" @endif required>
</div>
</div>
<div class="form-group row mb-4">
<label class="col-sm-2 col-form-label">{{ $Lang['choose_location'] ?? '' }}</label>
<div class="col-sm-10 d-flex align-items-center" id="addressSelectBox">
<input type="hidden" id="provinceInp" name="province" />
<input type="hidden" id="cityInp" name="city" />
<input type="hidden" id="regionInp" name="region" />
@if(($themeQuery['action'] ?? null) != 'edit')
<input type="text" id="zdCascader" class="w-100" required />
@else
<span>{{ $Invoiceaddress['province'] ?? '' }}{{ $Invoiceaddress['city'] ?? '' }}{{ $Invoiceaddress['region'] ?? '' }}</span>
<span class="bx bx-edit-alt pointer ml-2 text-primary" onclick="editAddress()"></span>
@endif
</div>
</div>
<div class="form-group row mb-4">
<label class="col-sm-2 col-form-label">{{ $Lang['detailed_address'] ?? '' }}</label>
<div class="col-sm-10">
<input type="text" class="form-control" name="detail" @if($Invoiceaddress)value="{{ $Invoiceaddress['detail'] ?? '' }}"
@endif required>
</div>
</div>
<div class="form-group row mb-4">
<label class="col-sm-2 col-form-label">{{ $Lang['contact_number'] ?? '' }}</label>
<div class="col-sm-10">
<input type="text" class="form-control" name="phone" @if($Invoiceaddress)value="{{ $Invoiceaddress['phone'] ?? '' }}"
@endif required oninput="value=value.replace(/[^\d]/g,'');if(value.length>11)value=value.slice(0,11)">
</div>
</div>
<div class="form-group row mb-4">
<label class="col-sm-2 col-form-label">{{ $Lang['postal_code'] ?? '' }}</label>
<div class="col-sm-10">
<input type="text" class="form-control" name="post" @if($Invoiceaddress)value="{{ $Invoiceaddress['post'] ?? '' }}" @endif>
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
value="{{ (($Invoiceaddress['default'] ?? null) ? ($Invoiceaddress['default'] ?? null) :'0' ?? null) }}"> 
<label class="custom-control-label" for="customCheck1">{{ $Lang['default_address'] ?? '' }}</label>
</div>
<div>
<button type="submit" class="btn btn-primary btn-sm w-md submitBtn" >{{ $Lang['confirm'] ?? '' }}</button>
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

@include('clientarea.includes.tablestyle')
<script>
$(function () {
// 排序
var status = '{!! Theme::jsFragment(($themeQuery['status'] ?? null)) !!}'
$('.bg-light th').on('click', function () {
var sort = '{!! Theme::jsFragment(($themeQuery['sort'] ?? null)) !!}'
location.href = 'invoiceaddress?sort=' + (sort == 'desc' ? 'asc' : 'desc') + '&orderby=' + $(this).attr(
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
<a href="invoiceaddress?action=add" class="btn btn-primary btn-sm">{{ $Lang['add_shipping_address'] ?? '' }}</a>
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
<th>{{ $Lang['recipient_name'] ?? '' }}</th>
<th>
<span>{{ $Lang['telephone_number'] ?? '' }}</span>
</th>
<th>{{ $Lang['address'] ?? '' }}</th>
<th>{{ $Lang['postcode'] ?? '' }}</th>
<th>{{ $Lang['operating'] ?? '' }}</th>
</tr>
</thead>

<tbody>
@if($Invoiceaddress)
@foreach(($Invoiceaddress ?? []) as $list)
<tr>
<td>
{{ $list['id'] ?? '' }}@if(($list['default'] ?? null)=='1')
<span class="text-warning">
<i class="fas fa-star"></i>
</span>
@endif
</td>
<td>{{ $list['username'] ?? '' }}</td>
<td>{{ $list['phone'] ?? '' }}</td>
<td>{{ $list['province'] ?? '' }}{{ $list['city'] ?? '' }}{{ $list['region'] ?? '' }}{{ $list['detail'] ?? '' }}</td>
<td>{{ $list['post'] ?? '' }}</td>
<td>
<a href="#" class="text-{{ (($list['default'] ?? null) == '1'?'warning not-allowed':'muted' ?? null) }}"
onclick="defaultShippingAddress({{ Js::encode(($list['id'] ?? null)) }},'{!! Theme::jsFragment(($list['default'] ?? null)) !!}')"><i
class="fas fa-star"></i> {{ $Lang['as_default'] ?? '' }}</a>
<a href="invoiceaddress?action=edit&id={{ $list['id'] ?? '' }}" class="text-primary mr-2"><i
class="bx bx-edit-alt"></i> {{ $Lang['edit'] ?? '' }}</a>
<a href="#" class="text-danger" onclick="deleteShippingAddress({{ Js::encode(($list['id'] ?? null)) }})"><i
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
@include('clientarea.includes.tablefooter', ['url' => 'invoiceaddress'])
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

@endif
@endsection
