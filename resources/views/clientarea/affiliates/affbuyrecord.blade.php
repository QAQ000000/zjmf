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
<input type="text" class="form-control" id="affbuyrecordSearchInp"
placeholder="{{ (($Lang['search_by_keyword'] ?? null) ?? null) }}">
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
<th class="pointer" prop="create_time">{{ (($Lang['ordering_time'] ?? null) ?? null) }}<span class="text-black-50 d-inline-flex flex-column justify-content-center ml-1 offset-3">
<i class="bx bx-caret-up"></i>
<i class="bx bx-caret-down"></i>
</span>
</th>
<th class="pointer" prop="subtotal">{{ (($Lang['order_amount'] ?? null) ?? null) }}<span class="text-black-50 d-inline-flex flex-column justify-content-center ml-1 offset-3">
<i class="bx bx-caret-up"></i>
<i class="bx bx-caret-down"></i>
</span>
</th>
<th>{{ (($Lang['type'] ?? null) ?? null) }}</th>
<th prop="aff_type">{{ (($Lang['mode'] ?? null) ?? null) }}</th>
<th>{{ (($Lang['confirmation_time'] ?? null) ?? null) }}</th>
<th>{{ (($Lang['state'] ?? null) ?? null) }}</th>
<th class="pointer" prop="aff_commission">{{ (($Lang['commission'] ?? null) ?? null) }}<span class="text-black-50 d-inline-flex flex-column justify-content-center ml-1 offset-3">
<i class="bx bx-caret-up"></i>
<i class="bx bx-caret-down"></i>
</span>
</th>
<!-- <th class="pointer" prop="aff_commmission_bates">{{ (($Lang['commission_rate'] ?? null) ?? null) }}<span class="text-black-50 d-inline-flex flex-column justify-content-center ml-1 offset-3">
<i class="bx bx-caret-up"></i>
<i class="bx bx-caret-down"></i>
</span>
</th> -->
</tr>
</thead>
<tbody>
@foreach(($AffBuyRecord ?? []) as $value)
<tr>
<td>{{ date("Y-m-d H:i", is_numeric((($value['create_time'] ?? null) ?? null)) ? (int)(($value['create_time'] ?? null) ?? null) : (int)strtotime((string)(($value['create_time'] ?? null) ?? null))) }}</td>
<td>{{ (($value['prefix'] ?? null) ?? null) }}{{ (($value['subtotal'] ?? null) ?? null) }}{{ (($value['suffix'] ?? null) ?? null) }}</td>
<td>{{ (($value['type'] ?? null) ?? null) }}</td>
<td>{{ (($value['aff_type'] ?? null) ?? null) }}</td>
<td>
@if(($value['is_aff'] ?? null) && ($value['aff_sure_time'] ?? null) > 0)
{{ date("Y-m-d H:i", is_numeric((($value['aff_sure_time'] ?? null) ?? null)) ? (int)(($value['aff_sure_time'] ?? null) ?? null) : (int)strtotime((string)(($value['aff_sure_time'] ?? null) ?? null))) }}@elseif(!($value['is_aff'] ?? null) && is_numeric(($value['paid_time'] ?? null)) && ($value['paid_time'] ?? null) > 0)
{{ date("Y-m-d H:i", is_numeric((($value['paid_time'] ?? null) ?? null)) ? (int)(($value['paid_time'] ?? null) ?? null) : (int)strtotime((string)(($value['paid_time'] ?? null) ?? null))) }}@else()
—
@endif()
</td>
<td>
@if(($value['is_aff'] ?? null))
<span style="color: #34c38f;">
{{ (($Lang['confirmed'] ?? null) ?? null) }}</span>
@else()
{{ (($Lang['no_confirmed'] ?? null) ?? null) }}@endif()
</td>
<td>{{ (($value['prefix'] ?? null) ?? null) }}{{ (($value['commission'] ?? null) ?? null) }}{{ (($value['suffix'] ?? null) ?? null) }}</td>
<!-- <td>{{ (($value['commission_bates'] ?? null) ?? null) }}@if(($value['commission_bates_type'] ?? null) == 2)%@endif()</td> -->
</tr>
@endforeach()
</tbody>
</table>
</div>
<!-- 表单底部调用开始 -->
{{-- @include('clientarea.includes.tablefooter', ['url' => 'affiliates', 'action' => 'affbuyrecord']) --}}
<div class="table-footer">
<div class="table-tools">

</div>
<div class="table-pagination">
<div class="table-pageinfo mr-2">
<span>{{ (($Lang['common'] ?? null) ?? null) }} {{ ($Total ?? null) }} {{ (($Lang['strips'] ?? null) ?? null) }}</span>
<span class="mx-2">
{{ (($Lang['each_page'] ?? null) ?? null) }}<select name="" id="affbuyrecordlimitSel">
<option value="10" @if($Limit==10)selected{{ '' }}@endif()>10 </option> <option value="15" @if($Limit==15)selected{{ '' }}@endif()>15 </option> <option value="20" @if($Limit==20)selected{{ '' }}@endif()>20 </option> <option
value="50" @if($Limit==50)selected{{ '' }}@endif()>50 </option> <option value="100" @if($Limit==100)selected{{ '' }}@endif()>100
</option> </select> {{ (($Lang['strips'] ?? null) ?? null) }} </span> </div> <ul class="pagination pagination-sm">
{{ ($Pages ?? null) }}</ul>
</div>
</div>

</div>

<script>
$(function () {
// 关键字搜索
// $('#searchInp').val('{!! \App\Services\Theme\ThemeOutput::json((($themeQuery['keywords'] ?? null) ?? null)) !!}')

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
</script>