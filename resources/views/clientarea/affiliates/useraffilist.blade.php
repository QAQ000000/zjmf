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
<input type="text" class="form-control" id="useraffilistSearchInp"
placeholder="{{ \App\Services\Theme\BladeRenderer::text((($Lang['search_by_keyword'] ?? null) ?? null)) }}">
<i class="bx bx-search-alt search-icon" id="useraffilistSearchIcon"></i>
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
</colgroup>
<thead class="bg-light">
<tr>
<th>{{ \App\Services\Theme\BladeRenderer::text((($Lang['user_name'] ?? null) ?? null)) }}</th>
<th>{{ \App\Services\Theme\BladeRenderer::text((($Lang['mailbox'] ?? null) ?? null)) }}</th>
<th>{{ \App\Services\Theme\BladeRenderer::text((($Lang['mobile_phone'] ?? null) ?? null)) }}</th>
<th class="pointer" prop="create_time">{{ \App\Services\Theme\BladeRenderer::text((($Lang['registration_time'] ?? null) ?? null)) }}<span class="text-black-50 d-inline-flex flex-column justify-content-center ml-1 offset-3">
<i class="bx bx-caret-up"></i>
<i class="bx bx-caret-down"></i>
</span>
</th>
<th class="pointer" prop="lastlogin">{{ \App\Services\Theme\BladeRenderer::text((($Lang['login_last'] ?? null) ?? null)) }}<span class="text-black-50 d-inline-flex flex-column justify-content-center ml-1 offset-3">
<i class="bx bx-caret-up"></i>
<i class="bx bx-caret-down"></i>
</span>
</th>
</tr>
</thead>
<tbody>
@foreach(($UserAffilist ?? []) as $value)
<tr>
<td>{{ \App\Services\Theme\BladeRenderer::text((($value['username'] ?? null) ?? null)) }}</td>
<td>{{ \App\Services\Theme\BladeRenderer::text((($value['email'] ?? null) ?? null)) }}</td>
<td>{{ \App\Services\Theme\BladeRenderer::text((($value['phonenumber'] ?? null) ?? null)) }}</td>
<td>{{ \App\Services\Theme\BladeRenderer::text(date("Y-m-d H:i", is_numeric((($value['create_time'] ?? null) ?? null)) ? (int)(($value['create_time'] ?? null) ?? null) : (int)strtotime((string)(($value['create_time'] ?? null) ?? null)))) }}</td>
<td>@if(($value['lastlogin'] ?? null)){{ \App\Services\Theme\BladeRenderer::text(date("Y-m-d H:i", is_numeric((($value['lastlogin'] ?? null) ?? null)) ? (int)(($value['lastlogin'] ?? null) ?? null) : (int)strtotime((string)(($value['lastlogin'] ?? null) ?? null)))) }}@else-@endif</td>
</tr>
@endforeach
</tbody>
</table>
</div>
<!-- 表单底部调用开始 -->
<!-- @php($themeIncludeAttrs = \App\Services\Theme\BladeRenderer::includeAttributes(array (
  'url' => 'affiliates',
  'action' => 'useraffilist',
), get_defined_vars()))@php(ob_start())@include('clientarea.includes.tablefooter', ['themeAutoInclude' => false, '__includeAttrs' => $themeIncludeAttrs] + $themeIncludeAttrs)<?= \App\Services\Theme\BladeRenderer::replaceIncludeAttributes(ob_get_clean(), $themeIncludeAttrs) ?> -->
<div class="table-footer">
<div class="table-tools">

</div>
<div class="table-pagination">
<div class="table-pageinfo mr-2">
<span>{{ \App\Services\Theme\BladeRenderer::text((($Lang['common'] ?? null) ?? null)) }} {{ \App\Services\Theme\BladeRenderer::text(($Total ?? null)) }} {{ \App\Services\Theme\BladeRenderer::text((($Lang['strips'] ?? null) ?? null)) }}</span>
<span class="mx-2">
{{ \App\Services\Theme\BladeRenderer::text((($Lang['each_page'] ?? null) ?? null)) }}<select name="" id="useraffilistlimitSel">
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
$('#useraffilistSearchInp').on('keydown', function (e) {
if (e.keyCode == 13) {
getuseraffilistData('keywords')
}
})
$('#useraffilistSearchIcon').on('click', function () {
getuseraffilistData('keywords')
});

// 排序
$('.bg-light th').on('click', function () {
if (['type', 'opt'].includes($(this).attr('prop'))) return false
getuseraffilistData('sort', $(this).attr('prop'))
})

// 每页数量选择改变
$('#useraffilistlimitSel').on('change', function () {
getuseraffilistData('limit')
})

// 分页
$('.page-link').on('click', function (e) {
e.preventDefault()
$.get('' + $(this).attr('href'), function (data) {
$('#useraffilist').html(data)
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
n = 7
} else if (row === 'lastlogin') {
n = 8
}
if (sort === 'desc') {
index = 1 + 2 * n
} else if (sort === 'asc') {
index = 0 + 2 * n
}
$('.bg-light th.pointer').children().children().eq(index).css('color', 'rgba(0, 0, 0, 0.8)')
}
function getuseraffilistData(searchType, orderby) {
// 搜索条件
var searchObj = {
action: 'useraffilist'
}
if (searchType == 'keywords') {
searchObj.keywords = $('#useraffilistSearchInp').val()
}
if (searchType == 'sort') {
searchObj.sort = (localStorage.getItem('sort') == 'asc') ? 'desc' : 'asc'
localStorage.setItem('sort', searchObj.sort)
searchObj.orderby = orderby
}
if (searchType == 'limit') {
searchObj.limit = $('#useraffilistlimitSel').val()
searchObj.page = 1
}
$.ajax({
type: "get",
url: '' + '/affiliates',
data: searchObj,
success: function (data) {
$('#useraffilist').html(data)
changeStyle(searchObj.orderby, localStorage.getItem('sort'))
}
});
}
</script><?php if ($themeAutoInclude ?? false) include \App\Services\Theme\BladeRenderer::compiledLayout('clientarea.footer'); ?>
