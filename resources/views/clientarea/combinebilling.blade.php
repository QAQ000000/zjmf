@extends($themeLayout ?? 'clientarea.layouts.fragment')
@section('content')
<style>
  .table-responsive{
overflow: visible;
  }
  .table td{
white-space: unset;
  }
</style>
<div class="card">
<div class="card-body">
  <form action="combinebilling" method="post">
<div class="table-container">
  
<div class="table-responsive">
<table class="table mb-0">
<thead>
<tr>
<th>{{ (($Lang['describe'] ?? null) ?? null) }}</th>
<th>{{ (($Lang['amount_money'] ?? null) ?? null) }}</th>
</tr>
</thead>
<tbody>
@foreach(($Combine_billing ?? []) as $index => $list)
  <tr class="table-secondary">
  <td>
<input type="hidden" name="ids[{{ ($index ?? null) }}]" value="{{ (($list['id'] ?? null) ?? null) }}"/>
{{ (($Lang['bill'] ?? null) ?? null) }}#{{ (($list['id'] ?? null) ?? null) }}  </td>
  <td>￥{{ (($list['total'] ?? null) ?? null) }}</td>
  </tr>
  @foreach((($list['items'] ?? null) ?? []) as $item)
  <tr>
  <td>{{ (($item['description'] ?? null) ?? null) }}</td>
  <td>￥{{ (($item['amount'] ?? null) ?? null) }}</td>
  </tr>
  @endforeach()
@endforeach()

</tbody>
</table>

  </div>

  <!-- 表单底部调用开始 -->
<div class="table-footer">
<div class="table-tools">
  <button class="btn btn-primary mr-1" type="submit">{{ (($Lang['pay_immediately'] ?? null) ?? null) }}</button>
  <button class="btn btn-outline-light " type="button" id="rebackd" onClick="rebackd">{{ (($Lang['return'] ?? null) ?? null) }}</button>
</div>
  </div>

</div>
   </form>
</div>
</div>

<script>

$('#rebackd').click(function(){
  window.history.go(-1);
})

</script>




@endsection
