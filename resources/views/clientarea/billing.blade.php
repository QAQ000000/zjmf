@use('Illuminate\Support\Js', 'Js')
@use('App\Services\Theme\ThemeOutput', 'Theme')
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
<option value="">{{ $Lang['whole'] ?? '' }}</option>
<option value="Unpaid">{{ $Lang['unpaid'] ?? '' }}</option>
<option value="Paid">{{ $Lang['paid'] ?? '' }}</option>
<option value="Cancelled">{{ $Lang['cancelled'] ?? '' }}</option>
<option value="Refunded">{{ $Lang['refunded'] ?? '' }}</option>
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
<span>{{ $Lang['bill_no'] ?? '' }}</span>
<span class="text-black-50 d-inline-flex flex-column justify-content-center ml-1 offset-3">
<i class="bx bx-caret-up"></i>
<i class="bx bx-caret-down"></i>
</span>
</th>
<th>
<span>{{ $Lang['type'] ?? '' }}</span>
</th>
<th class="pointer" prop="subtotal">
<span>{{ $Lang['amount_money'] ?? '' }}</span>
<span class="text-black-50 d-inline-flex flex-column justify-content-center ml-1 offset-3">
<i class="bx bx-caret-up"></i>
<i class="bx bx-caret-down"></i>
</span>
</th>
<th class="pointer" prop="paid_time">
<span>{{ $Lang['payment_time'] ?? '' }}</span>
<span class="text-black-50 d-inline-flex flex-column justify-content-center ml-1 offset-3">
<i class="bx bx-caret-up"></i>
<i class="bx bx-caret-down"></i>
</span>
</th>
<th class="pointer" prop="payment_zh">
<span>{{ $Lang['payment_zh'] ?? '' }}</span>
</th>
<th class="pointer" prop="due_time">
<span>{{ $Lang['overdue_time'] ?? '' }}</span>
<span class="text-black-50 d-inline-flex flex-column justify-content-center ml-1 offset-3">
<i class="bx bx-caret-up"></i>
<i class="bx bx-caret-down"></i>
</span>
</th>
<th class="pointer" prop="status">
<span>{{ $Lang['state'] ?? '' }}</span>
<span class="text-black-50 d-inline-flex flex-column justify-content-center ml-1 offset-3">
<i class="bx bx-caret-up"></i>
<i class="bx bx-caret-down"></i>
</span>
</th>
<th width="180px">{{ $Lang['operating'] ?? '' }}</th>
</tr>
</thead>
<tbody>
@if($Billing)
@foreach(($Billing ?? []) as $index => $bill)
<tr>
<td>
<div class="custom-control custom-checkbox mb-3">
<input type="checkbox" class="custom-control-input row-checkbox" onclick="rowCheckbox(this)" id="customCheck{{ $bill['id'] ?? '' }}" data-name="ids[{{ $index ?? '' }}]" name="ids[{{ $index ?? '' }}]" data-value="{{ $bill['id'] ?? '' }}" value="{{ $bill['id'] ?? '' }}">
<label class="custom-control-label" for="customCheck{{ $bill['id'] ?? '' }}"></label>
</div>
</td>
<td><a href="viewbilling?id={{ $bill['id'] ?? '' }}"><span class="badge badge-light"># {{ $bill['id'] ?? '' }}</span></a></td>
<td>{{ $bill['type_zh'] ?? '' }}</td>
<td>{{ $bill['subtotal'] ?? '' }}</td>
<td>{{ (($bill['paid_time'] ?? null)) ? (date("Y-m-d H:i", is_numeric(($bill['paid_time'] ?? null)) ? (int)($bill['paid_time'] ?? null) : (int)strtotime((string)($bill['paid_time'] ?? null)))) : ('-') }}</td>
<td>{{ (($bill['payment_zh'] ?? null)) ? (($bill['payment_zh'] ?? null)) : ('-') }}</td>
<td>{{ (($bill['due_time'] ?? null)) ? (date("Y-m-d H:i", is_numeric(($bill['due_time'] ?? null)) ? (int)($bill['due_time'] ?? null) : (int)strtotime((string)($bill['due_time'] ?? null)))) : ('-') }}</td>
<td>
<span class="status badge status-{{ strtolower((string)($bill['status'] ?? null)) }}">{{ $bill['status_zh']['name'] ?? '' }}</span>
</td>
<td>
<a href="viewbilling?id={{ $bill['id'] ?? '' }}" class="text-success mr-2"><i class="fas fa-eye"></i> {{ $Lang['see'] ?? '' }}</a>
@if(($bill['status'] ?? null) == 'Unpaid')
<a href="javascript: payamount({{ Js::encode(($bill['id'] ?? null)) }});" class="text-primary mr-2"><i class="fas fa-check-circle"></i> {{ $Lang['payment'] ?? '' }}</a>
<a href="javascript: deleteConfirm('invoices', '{!! Theme::jsFragment(($Lang['delete_bill'] ?? null)) !!}', '{!! Theme::jsFragment(($Lang['want_delete_the_bill'] ?? null)) !!}', {id: {{ Js::encode(($bill['id'] ?? null)) }}, token: '{!! Theme::jsFragment(($Token ?? null)) !!}'});"
class="text-danger"><i class="fas fa-times-circle"></i> {{ $Lang['delete'] ?? '' }}</a>
@endif
</td>
</tr>
@endforeach
@else
<tr>
<td colspan="12">
<div class="no-data">
<div class="empty">
<img src="data:image/svg+xml;base64,PHN2ZyB3aWR0aD0iODAiIGhlaWdodD0iODAiIHhtbG5zPSJodHRwOi8vd3d3LnczLm9yZy8yMDAwL3N2ZyI+PGcgZmlsbD0ibm9uZSIgZmlsbC1ydWxlPSJldmVub2RkIj48Y2lyY2xlIGN4PSI0MCIgY3k9IjQwIiByPSI0MCIgZmlsbD0iI0VCRUZGNSIvPjxwYXRoIGZpbGw9IiNGRkYiIGQ9Ik0yMiA1N1Y0M2gxMnYxNHoiLz48cGF0aCBmaWxsPSIjQzFDQ0REIiBkPSJNMzQgNTdWMzNoMTJ2MjR6Ii8+PHBhdGggc3Ryb2tlPSIjQzFDQ0REIiBzdHJva2Utd2lkdGg9IjIiIGQ9Ik0xOCAzOC43NDdsMTItMTJoN0w0My43NDcgMjAiLz48cGF0aCBmaWxsPSIjRkZGIiBkPSJNNDYgNTdWMjFoMTJ2MzZ6Ii8+PGcgdHJhbnNmb3JtPSJ0cmFuc2xhdGUoNDggNDQpIj48Y2lyY2xlIGZpbGw9IiNGRkYiIGN4PSIxMCIgY3k9IjEwIiByPSI3Ii8+PHBhdGggZD0iTTEwIDJhOCA4IDAgMTEwIDE2IDggOCAwIDAxMC0xNnptMSAxMEg5djJoMnYtMnptMC02SDl2NWgyVjZ6IiBmaWxsPSIjMDA2RUZGIi8+PC9nPjwvZz48L3N2Zz4=">
<b><p style="text-align:center;"><br>{{ $Lang['nothing'] ?? '' }}</p></b>
</div>
</div>
</td>
</tr>
@endif
</tbody>
</table>
</div>
<!-- 表单底部调用开始 -->
<div class="table-footer">
<div class="table-tools " >
  <button class="btn btn-primary mr-1 " disabled id="readBtn" type="submit">{{ $Lang['consolidated_payment'] ?? '' }}</button>
  <span id="pay-combine">{{ $Lang['you_have'] ?? '' }}{{ $Count ?? '' }}{{ $Lang['paid_total'] ?? '' }}{{ $Total_money ?? '' }}{{ $Lang['element'] ?? '' }}<span>
</div>
<div class="table-pagination">
  <div class="table-pageinfo mr-2">
<span>{{ $Lang['common'] ?? '' }} {{ $Total ?? '' }} {{ $Lang['strips'] ?? '' }}</span>
<span class="mx-2">
  {{ $Lang['each_page'] ?? '' }}  <select name="" id="limitSel">
<option value="10" @selected($Limit==10)>10</option>
<option value="15" @selected($Limit==15)>15</option>
<option value="20" @selected($Limit==20)>20</option>
<option value="50" @selected($Limit==50)>50</option>
<option value="100" @selected($Limit==100)>100</option>
  </select>
  {{ $Lang['strips'] ?? '' }}</span>
  </div>
  <ul class="pagination pagination-sm">
{{ $Pages ?? '' }}  </ul>
</div>
  </div>
</div>
</form>
</div>
</div>

@include('clientarea.includes.paymodal')


<script>
var _url = '';
var status = '{!! Theme::jsFragment(($themeQuery['status'] ?? null)) !!}'
// 排序
$('.bg-light .pointer').on('click', function () {
var sort = '{!! Theme::jsFragment(($themeQuery['sort'] ?? null)) !!}'
location.href = 'billing?status={!! Theme::jsFragment(($themeQuery['status'] ?? null)) !!}&sort=' + (sort == 'desc' ? 'asc' : 'desc') + '&orderby=' + $(this).attr('prop') + '&page={!! Theme::jsFragment(($themeQuery['page'] ?? null)) !!}&limit={!! Theme::jsFragment(($themeQuery['limit'] ?? null)) !!}'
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
location.href = "billing?status=" + $('#statusSel').val() + "&sort={!! Theme::jsFragment(($themeQuery['sort'] ?? null)) !!}&orderby={!! Theme::jsFragment(($themeQuery['orderby'] ?? null)) !!}&page={!! Theme::jsFragment(($themeQuery['page'] ?? null)) !!}&limit={!! Theme::jsFragment(($themeQuery['limit'] ?? null)) !!}"
});
// 每页数量选择改变
$('#limitSel').on('change', function () {
location.href = '/billing?keywords={!! Theme::jsFragment(($themeQuery['keywords'] ?? null)) !!}&sort={!! Theme::jsFragment(($themeQuery['sort'] ?? null)) !!}&orderby={!! Theme::jsFragment(($themeQuery['orderby'] ?? null)) !!}&page=1&limit=' + $('#limitSel').val()

})
</script>
<script src="@themeAsset('assets/js/billing.js')"></script>
@endsection
