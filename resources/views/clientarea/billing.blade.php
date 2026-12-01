@extends($themeLayout ?? 'clientarea.layouts.fragment')
@section('content')
@include('clientarea.includes.tablestyle')

@include('clientarea.includes.deleteConfirm')
<div class="card">
<div class="card-body">
<form action="combinebilling">
<div class="table-container"> 
<div class="table-header">
<div class="table-filter">

</div>
<div class="table-search d-flex justify-content-end">
<select class="selectpicker" data-style="btn-default" id="statusSel" name="statusSel" style="width: 150px">
<option value="">{{ (($Lang['whole'] ?? null) ?? null) }}</option>
<option value="Unpaid">{{ (($Lang['unpaid'] ?? null) ?? null) }}</option>
<option value="Paid">{{ (($Lang['paid'] ?? null) ?? null) }}</option>
<option value="Cancelled">{{ (($Lang['cancelled'] ?? null) ?? null) }}</option>
<option value="Refunded">{{ (($Lang['refunded'] ?? null) ?? null) }}</option>
</select>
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
<col>
<col>
<col>
</colgroup>
<thead class="bg-light">
<tr>
<th class="checkbox">
<div class="custom-control custom-checkbox mb-3">
<input type="checkbox" name="headCheckbox" onchange="headCheckboxAll(this)" class="custom-control-input" id="customCheck" >
<label class="custom-control-label" for="customCheck"></label>
</div>
</th>
<th class="pointer" prop="id">
<span>{{ (($Lang['bill_no'] ?? null) ?? null) }}</span>
<span class="text-black-50 d-inline-flex flex-column justify-content-center ml-1 offset-3">
<i class="bx bx-caret-up"></i>
<i class="bx bx-caret-down"></i>
</span>
</th>
<th>
<span>{{ (($Lang['type'] ?? null) ?? null) }}</span>
</th>
<th class="pointer" prop="subtotal">
<span>{{ (($Lang['amount_money'] ?? null) ?? null) }}</span>
<span class="text-black-50 d-inline-flex flex-column justify-content-center ml-1 offset-3">
<i class="bx bx-caret-up"></i>
<i class="bx bx-caret-down"></i>
</span>
</th>
<th class="pointer" prop="paid_time">
<span>{{ (($Lang['payment_time'] ?? null) ?? null) }}</span>
<span class="text-black-50 d-inline-flex flex-column justify-content-center ml-1 offset-3">
<i class="bx bx-caret-up"></i>
<i class="bx bx-caret-down"></i>
</span>
</th>
<th class="pointer" prop="payment_zh">
<span>{{ (($Lang['payment_zh'] ?? null) ?? null) }}</span>
</th>
<th class="pointer" prop="due_time">
<span>{{ (($Lang['overdue_time'] ?? null) ?? null) }}</span>
<span class="text-black-50 d-inline-flex flex-column justify-content-center ml-1 offset-3">
<i class="bx bx-caret-up"></i>
<i class="bx bx-caret-down"></i>
</span>
</th>
<th class="pointer" prop="status">
<span>{{ (($Lang['state'] ?? null) ?? null) }}</span>
<span class="text-black-50 d-inline-flex flex-column justify-content-center ml-1 offset-3">
<i class="bx bx-caret-up"></i>
<i class="bx bx-caret-down"></i>
</span>
</th>
<th width="180px">{{ (($Lang['operating'] ?? null) ?? null) }}</th>
</tr>
</thead>
<tbody>
@if($Billing)
@foreach(($Billing ?? []) as $index => $bill)
<tr>
<td>
<div class="custom-control custom-checkbox mb-3">
<input type="checkbox" class="custom-control-input row-checkbox" onclick="rowCheckbox(this)" id="customCheck{{ (($bill['id'] ?? null) ?? null) }}" data-name="ids[{{ ($index ?? null) }}]" name="ids[{{ ($index ?? null) }}]" data-value="{{ (($bill['id'] ?? null) ?? null) }}" value="{{ (($bill['id'] ?? null) ?? null) }}">
<label class="custom-control-label" for="customCheck{{ (($bill['id'] ?? null) ?? null) }}"></label>
</div>
</td>
<td><a href="viewbilling?id={{ (($bill['id'] ?? null) ?? null) }}"><span class="badge badge-light"># {{ (($bill['id'] ?? null) ?? null) }}</span></a></td>
<td>{{ (($bill['type_zh'] ?? null) ?? null) }}</td>
<td>{{ (($bill['subtotal'] ?? null) ?? null) }}</td>
<td>@if(($bill['paid_time'] ?? null)){{ date("Y-m-d H:i", is_numeric((($bill['paid_time'] ?? null) ?? null)) ? (int)(($bill['paid_time'] ?? null) ?? null) : (int)strtotime((string)(($bill['paid_time'] ?? null) ?? null))) }}@else()-@endif()</td>
<td>@if(($bill['payment_zh'] ?? null)){{ (($bill['payment_zh'] ?? null) ?? null) }}@else()-@endif()</td>
<td>@if(($bill['due_time'] ?? null)){{ date("Y-m-d H:i", is_numeric((($bill['due_time'] ?? null) ?? null)) ? (int)(($bill['due_time'] ?? null) ?? null) : (int)strtotime((string)(($bill['due_time'] ?? null) ?? null))) }}@else()-@endif()</td>
<td>
<span class="status badge status-{{ strtolower((string)(($bill['status'] ?? null) ?? null)) }}">{{ (($bill['status_zh']['name'] ?? null) ?? null) }}</span>
</td>
<td>
<a href="viewbilling?id={{ (($bill['id'] ?? null) ?? null) }}" class="text-success mr-2"><i class="fas fa-eye"></i> {{ (($Lang['see'] ?? null) ?? null) }}</a>
@if(($bill['status'] ?? null) == 'Unpaid')
<a href="javascript: payamount({{ \App\Services\Theme\ThemeOutput::json((($bill['id'] ?? null) ?? null)) }});" class="text-primary mr-2"><i class="fas fa-check-circle"></i> {{ (($Lang['payment'] ?? null) ?? null) }}</a>
<a href="javascript: deleteConfirm('invoices', '{!! \App\Services\Theme\ThemeOutput::jsFragment((($Lang['delete_bill'] ?? null) ?? null)) !!}', '{!! \App\Services\Theme\ThemeOutput::jsFragment((($Lang['want_delete_the_bill'] ?? null) ?? null)) !!}', {id: {{ \App\Services\Theme\ThemeOutput::json((($bill['id'] ?? null) ?? null)) }}, token: '{!! \App\Services\Theme\ThemeOutput::jsFragment(($Token ?? null)) !!}'});"
class="text-danger"><i class="fas fa-times-circle"></i> {{ (($Lang['delete'] ?? null) ?? null) }}</a>
@endif()
</td>
</tr>
@endforeach()
@else()
<tr>
<td colspan="12">
<div class="no-data">
<div class="empty">
<img src="data:image/svg+xml;base64,PHN2ZyB3aWR0aD0iODAiIGhlaWdodD0iODAiIHhtbG5zPSJodHRwOi8vd3d3LnczLm9yZy8yMDAwL3N2ZyI+PGcgZmlsbD0ibm9uZSIgZmlsbC1ydWxlPSJldmVub2RkIj48Y2lyY2xlIGN4PSI0MCIgY3k9IjQwIiByPSI0MCIgZmlsbD0iI0VCRUZGNSIvPjxwYXRoIGZpbGw9IiNGRkYiIGQ9Ik0yMiA1N1Y0M2gxMnYxNHoiLz48cGF0aCBmaWxsPSIjQzFDQ0REIiBkPSJNMzQgNTdWMzNoMTJ2MjR6Ii8+PHBhdGggc3Ryb2tlPSIjQzFDQ0REIiBzdHJva2Utd2lkdGg9IjIiIGQ9Ik0xOCAzOC43NDdsMTItMTJoN0w0My43NDcgMjAiLz48cGF0aCBmaWxsPSIjRkZGIiBkPSJNNDYgNTdWMjFoMTJ2MzZ6Ii8+PGcgdHJhbnNmb3JtPSJ0cmFuc2xhdGUoNDggNDQpIj48Y2lyY2xlIGZpbGw9IiNGRkYiIGN4PSIxMCIgY3k9IjEwIiByPSI3Ii8+PHBhdGggZD0iTTEwIDJhOCA4IDAgMTEwIDE2IDggOCAwIDAxMC0xNnptMSAxMEg5djJoMnYtMnptMC02SDl2NWgyVjZ6IiBmaWxsPSIjMDA2RUZGIi8+PC9nPjwvZz48L3N2Zz4=">
<b><p style="text-align:center;"><br>{{ (($Lang['nothing'] ?? null) ?? null) }}</p></b>
</div>
</div>
</td>
</tr>
@endif()
</tbody>
</table>
</div>
<!-- 表单底部调用开始 -->
<div class="table-footer">
<div class="table-tools " >
  <button class="btn btn-primary mr-1 " disabled id="readBtn" type="submit">{{ (($Lang['consolidated_payment'] ?? null) ?? null) }}</button>
  <span id="pay-combine">{{ (($Lang['you_have'] ?? null) ?? null) }}{{ ($Count ?? null) }}{{ (($Lang['paid_total'] ?? null) ?? null) }}{{ ($Total_money ?? null) }}{{ (($Lang['element'] ?? null) ?? null) }}<span>
</div>
<div class="table-pagination">
  <div class="table-pageinfo mr-2">
<span>{{ (($Lang['common'] ?? null) ?? null) }} {{ ($Total ?? null) }} {{ (($Lang['strips'] ?? null) ?? null) }}</span>
<span class="mx-2">
  {{ (($Lang['each_page'] ?? null) ?? null) }}  <select name="" id="limitSel">
<option value="10" @if($Limit==10)selected{{ '' }}@endif()>10</option>
<option value="15" @if($Limit==15)selected{{ '' }}@endif()>15</option>
<option value="20" @if($Limit==20)selected{{ '' }}@endif()>20</option>
<option value="50" @if($Limit==50)selected{{ '' }}@endif()>50</option>
<option value="100" @if($Limit==100)selected{{ '' }}@endif()>100</option>
  </select>
  {{ (($Lang['strips'] ?? null) ?? null) }}</span>
  </div>
  <ul class="pagination pagination-sm">
{{ ($Pages ?? null) }}  </ul>
</div>
  </div>
</div>
</form>
</div>
</div>

@include('clientarea.includes.paymodal')


<script>
var _url = '';
var status = '{!! \App\Services\Theme\ThemeOutput::jsFragment((($themeQuery['status'] ?? null) ?? null)) !!}'
// 排序
$('.bg-light .pointer').on('click', function () {
var sort = '{!! \App\Services\Theme\ThemeOutput::jsFragment((($themeQuery['sort'] ?? null) ?? null)) !!}'
location.href = 'billing?status={!! \App\Services\Theme\ThemeOutput::jsFragment((($themeQuery['status'] ?? null) ?? null)) !!}&sort=' + (sort == 'desc' ? 'asc' : 'desc') + '&orderby=' + $(this).attr('prop') + '&page={!! \App\Services\Theme\ThemeOutput::jsFragment((($themeQuery['page'] ?? null) ?? null)) !!}&limit={!! \App\Services\Theme\ThemeOutput::jsFragment((($themeQuery['limit'] ?? null) ?? null)) !!}'
})
//排序样式
changeStyle()
function changeStyle() {
$('.bg-light th.pointer').children().children().css('color','rgba(0, 0, 0, 0.1)')
var sort = '{!! \App\Services\Theme\ThemeOutput::jsFragment((($themeQuery['sort'] ?? null) ?? null)) !!}'
let orderby = '{!! \App\Services\Theme\ThemeOutput::jsFragment((($themeQuery['orderby'] ?? null) ?? null)) !!}'
let index,
n
if(orderby === 'id') {
n = 0
} else if(orderby === 'subtotal') {
n = 1
} else if(orderby === 'paid_time'){
n = 2
} else if(orderby === 'due_time') {
n = 3
} else if(orderby === 'status') {
n = 4
}
if (sort === 'desc') {
index = 1 + 2 * n
} else if(sort === 'asc'){
index = 0 + 2 * n
}
$('.bg-light th.pointer').children().children().eq(index).css('color','rgba(0, 0, 0, 0.8)')
}
// 状态筛选
$('#statusSel').on('change', function () {
location.href = "billing?status=" + $('#statusSel').val() + "&sort={!! \App\Services\Theme\ThemeOutput::jsFragment((($themeQuery['sort'] ?? null) ?? null)) !!}&orderby={!! \App\Services\Theme\ThemeOutput::jsFragment((($themeQuery['orderby'] ?? null) ?? null)) !!}&page={!! \App\Services\Theme\ThemeOutput::jsFragment((($themeQuery['page'] ?? null) ?? null)) !!}&limit={!! \App\Services\Theme\ThemeOutput::jsFragment((($themeQuery['limit'] ?? null) ?? null)) !!}"
});
// 每页数量选择改变
$('#limitSel').on('change', function () {
location.href = '/billing?keywords={!! \App\Services\Theme\ThemeOutput::jsFragment((($themeQuery['keywords'] ?? null) ?? null)) !!}&sort={!! \App\Services\Theme\ThemeOutput::jsFragment((($themeQuery['sort'] ?? null) ?? null)) !!}&orderby={!! \App\Services\Theme\ThemeOutput::jsFragment((($themeQuery['orderby'] ?? null) ?? null)) !!}&page=1&limit=' + $('#limitSel').val()

})
</script>
<script src="@themeAsset('assets/js/billing.js')"></script>
@endsection
