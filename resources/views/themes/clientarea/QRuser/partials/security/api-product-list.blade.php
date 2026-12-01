<!-- 豁免产品列表 -->
<div>
<div>
<p class="api-manage-sub-title mb-10">{{ $Lang['api_exempted_products'] ?? '' }}</p>
</div>
<div>
<div class="table-responsive">
<table class="table tablelist">
<colgroup>
<col>
<col>
<col>
<col>
</colgroup>
<thead class="bg-light">
<tr>
<th>
<span>{{ $Lang['product_name'] ?? '' }}</span>
</th>
<th class="pointer" prop="num">
<span>{{ $Lang['api_trial_quantity'] ?? '' }}</span>
<span class="text-black-50 d-inline-flex flex-column justify-content-center ml-1 offset-3">
  <i class="bx bx-caret-up"></i>
  <i class="bx bx-caret-down"></i>
</span>
</th>
<th class="pointer" prop="max_num">
<span>{{ $Lang['api_buy_maxnum'] ?? '' }}</span>
<span class="text-black-50 d-inline-flex flex-column justify-content-center ml-1 offset-3">
  <i class="bx bx-caret-up"></i>
  <i class="bx bx-caret-down"></i>
</span>
</th>
</tr>
</thead>
<tbody>
@foreach(($API['free_products'] ?? []) as $free_product)
<tr>
<td>{{ $free_product['name'] ?? '' }}</td>
<td>{{ $free_product['ontrial'] ?? '' }}</td>
<td>{{ $free_product['qty'] ?? '' }}</td>
</tr>
@endforeach
</tbody>
</table>
</div>
<!-- 表单底部调用开始 -->
{{-- @include('theme::includes.tablefooter', ['url' => 'apilog']) --}}
</div>
</div>
