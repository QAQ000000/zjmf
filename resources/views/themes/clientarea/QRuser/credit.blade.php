@use('Illuminate\Support\Js', 'Js')
@extends($themeLayout ?? 'theme::layouts.fragment')
@section('content')
@include('theme::includes.tablestyle')
<style>
  .height_edu{
  height: 120px;
  border-radius: 6px;
  }
  .fontws{
font-weight: bold;
  }
  .befoestl{position: relative;}
  .befoestl::before{
content: "";
position: absolute;
width: 8px;
height: 54px;
background-color: rgba(255,255,255,.1);
left: 16px;
-webkit-transform: rotate(32deg);
transform: rotate(32deg);
top: -5px;
-webkit-transition: all .4s;
transition: all .4s;
  }
  @media screen and (max-width:  992px) {
.marg_il{
  margin-bottom: 10px;
}
}

.prepayment{
  display: inline-block;
  min-width: 59px;
  height: 20px;
  line-height: 16px;
  border: 1px solid #6064FF;
  border-radius: 100px;
  font-size: 12px;
  font-weight: 400;
  color: #6064FF;
  text-align: center;
  cursor: pointer;
  margin-left: 5px;
}

</style>
<div class="card">
<div class="card-body">
<div class="row">
  <div class="col-md-6 marg_il">
<div class="d-flex justify-content-between bg-light height_edu">
  <div class="px-3 py-3" style="width: 100%;">
<div class="float-left pt-2">
  <div class="fontws">{{ $Lang['bill_this_month'] ?? '' }}</div>
  <div class="mt-2">
@if(($Credit['this_month_bill']['status'] ?? null) == 'Paid')
-
@else
<span class="fontws font-size-14">
{{ $Credit['prefix'] ?? '' }}{{ (isset($Credit['this_month_bill']['subtotal']) ? ($Credit['this_month_bill']['subtotal'] ?? null) : '0.00' ?? null) }}{{ $Credit['suffix'] ?? '' }}</span>
<span class="badge badge-warning">{{ $Lang['to_repaid'] ?? '' }}</span>
@endif
  </div>
   <!--   <div class="fontws mt-2 text-primary">{{ $Credit['username'] ?? '' }}</div>-->
</div>
<div class="float-right pt-3">
<div class="avatar-sm rounded-circle bg-primary align-self-center befoestl">
  <span class="avatar-title rounded-circle bg-primary"><i class="bx bx-file font-size-24"></i></span>
</div>
</div>

  </div>
  <div></div>
</div>
  </div>
  <div class="col-md-6 marg_il">
<div class="d-flex justify-content-between bg-light height_edu">
  <div class="px-3 py-3" style="width: 100%;">
<div class="float-left pt-2">
  <div class="fontws">
{{ $Lang['amount_settled'] ?? '' }}
@if((float) ($Credit['amount_to_be_settled'] ?? 0) > 0)
<a href="javascript: prepayment();">
  <span class="prepayment">{{ $Lang['prepayment'] ?? '' }}</span>
</a>
@endif
  </div>
  <div class="fontws mt-2 font-size-14">{{ $Credit['prefix'] ?? '' }}{{ $Credit['amount_to_be_settled'] ?? '' }}{{ $Credit['suffix'] ?? '' }}</div>
  <div class="mt-2">{{ $Lang['next_month'] ?? '' }}：{{ $Credit['bill_generation_date'] ?? '' }}日</div>
</div>
<div class="float-right pt-3">
  <div class="avatar-sm rounded-circle bg-primary align-self-center befoestl">
<span class="avatar-title rounded-circle bg-primary"><i class="bx bx-yen font-size-24"></i></span>
  </div>
</div>

  </div>
  <div></div>
</div>
  </div>
</div>

<h4 class="mt-1">{{ $Lang['credit_bill'] ?? '' }}</h4>
<div class="table-container">
<div class="table-header">
<div class="table-filter">

</div>
<div class="table-search d-flex justify-content-end">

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
  
<th class="pointer" prop="id">
<span>{{ $Lang['credit_id'] ?? '' }}</span>
<span class="text-black-50 d-inline-flex flex-column justify-content-center ml-1 offset-3">
<i class="bx bx-caret-up"></i>
<i class="bx bx-caret-down"></i>
</span>
</th>
<th class="pointer" prop="type">
<span>{{ $Lang['amount_money'] ?? '' }}</span>
<span class="text-black-50 d-inline-flex flex-column justify-content-center ml-1 offset-3">
<i class="bx bx-caret-up"></i>
<i class="bx bx-caret-down"></i>
</span>
</th>
<th class="pointer" prop="subtotal">
<span>{{ $Lang['generation_date'] ?? '' }}</span>
<span class="text-black-50 d-inline-flex flex-column justify-content-center ml-1 offset-3">
<i class="bx bx-caret-up"></i>
<i class="bx bx-caret-down"></i>
</span>
</th>
<th class="pointer" prop="paid_time">
<span>{{ $Lang['expected_date_bill'] ?? '' }}</span>
<span class="text-black-50 d-inline-flex flex-column justify-content-center ml-1 offset-3">
<i class="bx bx-caret-up"></i>
<i class="bx bx-caret-down"></i>
</span>
</th>
<th>
<span>{{ $Lang['payment_method'] ?? '' }}</span>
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
@if(!empty($Invoices))
@foreach(($Invoices ?? []) as $index => $item)
<tr>
<td><a href="creditdetail?id={{ $item['id'] ?? '' }}"><span class="badge badge-light">#{{ $item['id'] ?? '' }}</span></a></td>
<td>{{ $item['subtotal'] ?? '' }}</td>
<td>{{ date("Y-m-d", is_numeric(($item['create_time'] ?? null)) ? (int)($item['create_time'] ?? null) : (int)strtotime((string)($item['create_time'] ?? null))) }}</td>
<td>{{ date("Y-m-d", is_numeric(($item['due_time'] ?? null)) ? (int)($item['due_time'] ?? null) : (int)strtotime((string)($item['due_time'] ?? null))) }}</td>
<td>{{ $item['payment'] ?? '' }}</td>
  @if(($item['status'] ?? null) == 'Paid')<td>{{ $Lang['paid'] ?? '' }}</td>@endif
  @if(($item['status'] ?? null) == 'Unpaid')<td>{{ $Lang['unpaid'] ?? '' }}</td>@endif
  @if(($item['status'] ?? null) == 'Draft')<td>{{ $Lang['completed'] ?? '' }}</td>@endif
  @if(($item['status'] ?? null) == 'Overdue')<td>{{ $Lang['overdue'] ?? '' }}</td>@endif
  @if(($item['status'] ?? null) == 'Cancelled')<td>{{ $Lang['paid'] ?? '' }}cancelled</td>@endif
  @if(($item['status'] ?? null) == 'Refunded')<td>{{ $Lang['refunded'] ?? '' }}</td>@endif
  @if(($item['status'] ?? null) == 'Collections')<td>{{ $Lang['collected'] ?? '' }}</td>@endif
<td>
@if(($item['status'] ?? null) == 'Unpaid')
<a href="javascript: payamount({{ Js::encode(($item['id'] ?? null)) }});" class="text-primary mr-2"><i class="fas fa-check-circle"></i> {{ $Lang['payment'] ?? '' }}</a>
@endif
<a href="creditdetail?id={{ $item['id'] ?? '' }}" class="text-success mr-2"><i class="fas fa-eye"></i> {{ $Lang['detailed'] ?? '' }}</a>
</td>
</tr>
@endforeach
@else
<tr>
<td colspan="8">
<div class="no-data">{{ $Lang['nothing_content'] ?? '' }}</div>
</td>
</tr>
@endif
</tbody>
</table>
</div>
<!-- 表单底部调用开始 -->
<div class="table-footer">
<div class="table-tools " >
  <!-- <button class="btn btn-primary mr-1 " id="readBtn" type="submit">{{ $Lang['consolidated_payment'] ?? '' }}</button>
  <span id="pay-combine">{{ $Lang['you_have'] ?? '' }}{{ $Count ?? '' }}{{ $Lang['paid_total'] ?? '' }}{{ $Total_money ?? '' }}{{ $Lang['element'] ?? '' }}<span> -->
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

</div>
</div>
<script>
var _url = '';
</script> 
@include('theme::includes.paymodal')
<script src="@themeAsset('assets/js/billing.js')"></script>
@endsection
