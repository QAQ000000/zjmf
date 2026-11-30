<?php echo \App\Services\Theme\BladeRenderer::GENERATED_PREFIX; ?>
<?php if ($themeAutoInclude ?? false) include \App\Services\Theme\BladeRenderer::compiledLayout('clientarea.header'); ?>
@include('clientarea.includes.tablestyle', ['themeAutoInclude' => false, '__includeAttrs' => []])

<div class="table-container">
<div class="table-header">
<div class="table-filter">
<div class="row">
<div class="col-sm-6">
</div>
</div>
</div>
<div class="table-search">
<div class="row justify-content-end">
<div class="col-sm-6">
<div class="search-box">
<div class="position-relative">
<input type="text" class="form-control" id="affbuyrecordSearchInp"
placeholder="{{ \App\Services\Theme\BladeRenderer::text((($Lang['search_by_keyword'] ?? null) ?? null)) }}">
<i class="bx bx-search-alt search-icon" id="affbuyrecordSearchIcon"></i>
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
<col>
<col>
<col>
<col>
<col>
<col>
</colgroup>
<thead class="bg-light">
<tr>
<th class="pointer" prop="create_time">{{ \App\Services\Theme\BladeRenderer::text((($Lang['ordering_time'] ?? null) ?? null)) }}<span class="text-black-50 d-inline-flex flex-column justify-content-center ml-1 offset-3">
<i class="bx bx-caret-up"></i>
<i class="bx bx-caret-down"></i>
</span>
</th>
<th class="pointer" prop="subtotal">{{ \App\Services\Theme\BladeRenderer::text((($Lang['order_amount'] ?? null) ?? null)) }}<span class="text-black-50 d-inline-flex flex-column justify-content-center ml-1 offset-3">
<i class="bx bx-caret-up"></i>
<i class="bx bx-caret-down"></i>
</span>
</th>
<th>{{ \App\Services\Theme\BladeRenderer::text((($Lang['type'] ?? null) ?? null)) }}</th>
<th prop="aff_type">{{ \App\Services\Theme\BladeRenderer::text((($Lang['mode'] ?? null) ?? null)) }}</th>
<th>{{ \App\Services\Theme\BladeRenderer::text((($Lang['confirmation_time'] ?? null) ?? null)) }}</th>
<th>{{ \App\Services\Theme\BladeRenderer::text((($Lang['state'] ?? null) ?? null)) }}</th>
<th class="pointer" prop="aff_commission">{{ \App\Services\Theme\BladeRenderer::text((($Lang['commission'] ?? null) ?? null)) }}<span class="text-black-50 d-inline-flex flex-column justify-content-center ml-1 offset-3">
<i class="bx bx-caret-up"></i>
<i class="bx bx-caret-down"></i>
</span>
</th>
<!-- <th class="pointer" prop="aff_commmission_bates">{{ \App\Services\Theme\BladeRenderer::text((($Lang['commission_rate'] ?? null) ?? null)) }}<span class="text-black-50 d-inline-flex flex-column justify-content-center ml-1 offset-3">
<i class="bx bx-caret-up"></i>
<i class="bx bx-caret-down"></i>
</span>
</th> -->
</tr>
</thead>
<tbody>
@foreach(($AffBuyRecord ?? []) as $value)
<tr>
<td>{{ \App\Services\Theme\BladeRenderer::text(date("Y-m-d H:i", is_numeric((($value['create_time'] ?? null) ?? null)) ? (int)(($value['create_time'] ?? null) ?? null) : (int)strtotime((string)(($value['create_time'] ?? null) ?? null)))) }}</td>
<td>{{ \App\Services\Theme\BladeRenderer::text((($value['prefix'] ?? null) ?? null)) }}{{ \App\Services\Theme\BladeRenderer::text((($value['subtotal'] ?? null) ?? null)) }}{{ \App\Services\Theme\BladeRenderer::text((($value['suffix'] ?? null) ?? null)) }}</td>
<td>{{ \App\Services\Theme\BladeRenderer::text((($value['type'] ?? null) ?? null)) }}</td>
<td>{{ \App\Services\Theme\BladeRenderer::text((($value['aff_type'] ?? null) ?? null)) }}</td>
<td>
@if(($value['is_aff'] ?? null) && ($value['aff_sure_time'] ?? null) > 0)
{{ \App\Services\Theme\BladeRenderer::text(date("Y-m-d H:i", is_numeric((($value['aff_sure_time'] ?? null) ?? null)) ? (int)(($value['aff_sure_time'] ?? null) ?? null) : (int)strtotime((string)(($value['aff_sure_time'] ?? null) ?? null)))) }}@elseif(!($value['is_aff'] ?? null) && is_numeric(($value['paid_time'] ?? null)) && ($value['paid_time'] ?? null) > 0)
{{ \App\Services\Theme\BladeRenderer::text(date("Y-m-d H:i", is_numeric((($value['paid_time'] ?? null) ?? null)) ? (int)(($value['paid_time'] ?? null) ?? null) : (int)strtotime((string)(($value['paid_time'] ?? null) ?? null)))) }}@else
—
@endif
</td>
<td>
@if(($value['is_aff'] ?? null))
<span style="color: #34c38f;">
{{ \App\Services\Theme\BladeRenderer::text((($Lang['confirmed'] ?? null) ?? null)) }}</span>
@else
{{ \App\Services\Theme\BladeRenderer::text((($Lang['no_confirmed'] ?? null) ?? null)) }}@endif
</td>
<td>{{ \App\Services\Theme\BladeRenderer::text((($value['prefix'] ?? null) ?? null)) }}{{ \App\Services\Theme\BladeRenderer::text((($value['commission'] ?? null) ?? null)) }}{{ \App\Services\Theme\BladeRenderer::text((($value['suffix'] ?? null) ?? null)) }}</td>
<!-- <td>{{ \App\Services\Theme\BladeRenderer::text((($value['commission_bates'] ?? null) ?? null)) }}@if(($value['commission_bates_type'] ?? null) == 2)%@endif</td> -->
</tr>
@endforeach
</tbody>
</table>
</div>
<!-- 表单底部调用开始 -->
<!-- @php($themeIncludeAttrs = \App\Services\Theme\BladeRenderer::includeAttributes(array (
  'url' => 'affiliates',
  'action' => 'affbuyrecord',
), get_defined_vars()))@php(ob_start())@include('clientarea.includes.tablefooter', ['themeAutoInclude' => false, '__includeAttrs' => $themeIncludeAttrs] + $themeIncludeAttrs)<?= \App\Services\Theme\BladeRenderer::replaceIncludeAttributes(ob_get_clean(), $themeIncludeAttrs) ?> -->
<div class="table-footer">
<div class="table-tools">

</div>
<div class="table-pagination">
<div class="table-pageinfo mr-2">
<span>{{ \App\Services\Theme\BladeRenderer::text((($Lang['common'] ?? null) ?? null)) }} {{ \App\Services\Theme\BladeRenderer::text(($Total ?? null)) }} {{ \App\Services\Theme\BladeRenderer::text((($Lang['strips'] ?? null) ?? null)) }}</span>
<span class="mx-2">
{{ \App\Services\Theme\BladeRenderer::text((($Lang['each_page'] ?? null) ?? null)) }}<select name="" id="affbuyrecordlimitSel">
<option value="10" @if($Limit==10)selected<?php ?>@endif>10 </option> <option value="15" @if($Limit==15)selected<?php ?>@endif>15 </option> <option value="20" @if($Limit==20)selected<?php ?>@endif>20 </option> <option
value="50" @if($Limit==50)selected<?php ?>@endif>50 </option> <option value="100" @if($Limit==100)selected<?php ?>@endif>100
</option> </select> {{ \App\Services\Theme\BladeRenderer::text((($Lang['strips'] ?? null) ?? null)) }} </span> </div> <ul class="pagination pagination-sm">
{{ \App\Services\Theme\BladeRenderer::text(($Pages ?? null)) }}</ul>
</div>
</div>

</div>

<script>
$(function () {
// 关键字搜索
// $('#searchInp').val('{!! \think\View::scriptJson((($Think['get']['keywords'] ?? null) ?? null)) !!}')

$('#affbuyrecordSearchInp').on('keydown', function (e) {
if (e.keyCode == 13) {
getaffbuyrecordData('keywords')
}
})
$('#affbuyrecordSearchIcon').on('click', function () {
getaffbuyrecordData('keywords')
});

// 排序
$('.bg-light th').on('click', function () {
if ($(this).attr('prop') == 'aff_type') return false
getaffbuyrecordData('sort', $(this).attr('prop'))
})



// 每页数量选择改变
$('#affbuyrecordlimitSel').on('change', function () {
getaffbuyrecordData('limit')
})

// 分页
$('.page-link').on('click', function (e) {
e.preventDefault()
$.get('' + $(this).attr('href'), function (data) {
$('#affbuyrecord').html(data)
})
})
})
//排序样式
$('.bg-light th.pointer').children().children().css('color', 'rgba(0, 0, 0, 0.1)')
function changeStyle(row, sort) {
$('.bg-light th.pointer').children().children().css('color', 'rgba(0, 0, 0, 0.1)')
let index,
n
if (row === 'create_time') {
n = 0
} else if (row === 'subtotal') {
n = 1
} else if (row === 'aff_commission') {
n = 2
} else if (row === 'aff_commmission_bates') {
n = 3
}
if (sort === 'desc') {
index = 1 + 2 * n
} else if (sort === 'asc') {
index = 0 + 2 * n
}
$('.bg-light th.pointer').children().children().eq(index).css('color', 'rgba(0, 0, 0, 0.8)')
}

function getaffbuyrecordData(searchType, orderby) {
// 搜索条件
var searchObj = {
action: 'affbuyrecord'
}
if (searchType == 'keywords') {
searchObj.keywords = $('#affbuyrecordSearchInp').val()
}
if (searchType == 'sort') {
searchObj.sort = (localStorage.getItem('sort') == 'asc') ? 'desc' : 'asc'
localStorage.setItem('sort', searchObj.sort)
searchObj.orderby = orderby
}
if (searchType == 'limit') {
searchObj.limit = $('#affbuyrecordlimitSel').val()

searchObj.page = 1
}
$.ajax({
type: "get",
url: '' + '/affiliates',
data: searchObj,
success: function (data) {
$('#affbuyrecord').html(data)
changeStyle(searchObj.orderby, localStorage.getItem('sort'))
}
});
}
</script><?php if ($themeAutoInclude ?? false) include \App\Services\Theme\BladeRenderer::compiledLayout('clientarea.footer'); ?>
