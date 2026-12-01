@include('clientarea.includes.tablestyle')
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
<input type="text" class="form-control" id="withdrawrecordSearchInp" placeholder="{{ $Lang['search_by_keyword'] ?? '' }}">
<i class="bx bx-search-alt search-icon" id="withdrawrecordSearchIcon"></i>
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
</colgroup>
<thead class="bg-light">
<tr>
<th class="pointer" prop="create_time">{{ $Lang['withdrawal_time'] ?? '' }}<span class="text-black-50 d-inline-flex flex-column justify-content-center ml-1 offset-3">
<i class="bx bx-caret-up"></i>
<i class="bx bx-caret-down"></i>
</span>
</th>
<th class="pointer" prop="num">{{ $Lang['withdrawal_amount'] ?? '' }}<span class="text-black-50 d-inline-flex flex-column justify-content-center ml-1 offset-3">
<i class="bx bx-caret-up"></i>
<i class="bx bx-caret-down"></i>
</span>
</th>
<th prop="type">{{ $Lang['mode'] ?? '' }}</th>
<th class="pointer" prop="status">{{ $Lang['state'] ?? '' }}<span class="text-black-50 d-inline-flex flex-column justify-content-center ml-1 offset-3">
<i class="bx bx-caret-up"></i>
<i class="bx bx-caret-down"></i>
</span>
</th>
<th prop="opt">{{ $Lang['operator'] ?? '' }}</th>
</tr>
</thead>
<tbody>
@foreach(($WithdrawRecord ?? []) as $value)
<tr>
<td>{{ date("Y-m-d H:i", is_numeric(($value['create_time'] ?? null)) ? (int)($value['create_time'] ?? null) : (int)strtotime((string)($value['create_time'] ?? null))) }}</td>
<td>{{ $value['prefix'] ?? '' }}{{ $value['num'] ?? '' }}{{ $value['suffix'] ?? '' }}</td>
<td>
@if(($value['type'] ?? null) == 1){{ $Lang['balance'] ?? '' }}@elseif(($value['type'] ?? null) == 2){{ $Lang['record_only'] ?? '' }}@elseif(($value['type'] ?? null) == 3){{ $Lang['flow_support'] ?? '' }}@else-
@endif
</td>
<td>
@if(($value['status'] ?? null) == 1){{ $Lang['to_be_reviewed'] ?? '' }}@elseif(($value['status'] ?? null) == 2){{ $Lang['approved'] ?? '' }}@elseif(($value['status'] ?? null) == 3){{ $Lang['refuse'] ?? '' }}{{ (($value['reason'] ?? null)) ? ('(') . (($value['reason'] ?? null)) . (')') : '' }}@endif
</td>
<td>{{ (($value['user_nickname'] ?? null)?($value['user_nickname'] ?? null):'-' ?? null) }}</td>
</tr>
@endforeach
</tbody>
</table>
</div>
<!-- 表单底部调用开始 -->
{{-- @include('clientarea.includes.tablefooter', ['url' => 'affiliates', 'action' => 'withdrawrecord']) --}}
<div class="table-footer">
<div class="table-tools">

</div>
<div class="table-pagination">
<div class="table-pageinfo mr-2">
<span>{{ $Lang['common'] ?? '' }} {{ $Total ?? '' }} {{ $Lang['strips'] ?? '' }}</span>
<span class="mx-2">
{{ $Lang['each_page'] ?? '' }}<select name="" id="withdrawrecordlimitSel">
<option value="10" @selected($Limit==10)>10</option>
<option value="15" @selected($Limit==15)>15</option>
<option value="20" @selected($Limit==20)>20</option>
<option value="50" @selected($Limit==50)>50</option>
<option value="100" @selected($Limit==100)>100</option>
</select>
{{ $Lang['strips'] ?? '' }}</span>
</div>
<ul class="pagination pagination-sm">
{{ $Pages ?? '' }}</ul>
</div>
</div>

</div>

<script>
$(function () {
// 关键字搜索
$('#withdrawrecordSearchInp').on('keydown', function (e) {
if (e.keyCode == 13) {
getwithdrawrecordData('keywords')
}
})
$('#withdrawrecordSearchIcon').on('click', function () {
getwithdrawrecordData('keywords')
});

// 排序
$('.bg-light th').on('click', function () {
if (['type', 'opt'].includes($(this).attr('prop'))) return false
getwithdrawrecordData('sort', $(this).attr('prop'))
})

// 每页数量选择改变
$('#withdrawrecordlimitSel').on('change', function () {
getwithdrawrecordData('limit')
})

// 分页
var isClick = true;
$('.page-link').on('click', function (e) {

e.preventDefault()
$.get('' + $(this).attr('href'), function (data) {
$('#withdrawrecord').html(data)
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
n = 4
} else if (row === 'num') {
n = 5
} else if (row === 'status') {
n = 6
}
if (sort === 'desc') {
index = 1 + 2 * n
} else if (sort === 'asc') {
index = 0 + 2 * n
}
$('.bg-light th.pointer').children().children().eq(index).css('color', 'rgba(0, 0, 0, 0.8)')
}
function getwithdrawrecordData(searchType, orderby) {
// 搜索条件
var searchObj = {
action: 'withdrawrecord'
}
if (searchType == 'keywords') {
searchObj.keywords = $('#withdrawrecordSearchInp').val()
}
if (searchType == 'sort') {
searchObj.sort = (localStorage.getItem('sort') == 'asc') ? 'desc' : 'asc'
localStorage.setItem('sort', searchObj.sort)
searchObj.orderby = orderby
}
if (searchType == 'limit') {
searchObj.limit = $('#withdrawrecordlimitSel').val()

searchObj.page = 1
}
$.ajax({
type: "get",
url: '' + '/affiliates',
data: searchObj,
success: function (data) {
$('#withdrawrecord').html(data)
changeStyle(searchObj.orderby, localStorage.getItem('sort'))
}
});
}
</script>