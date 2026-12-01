<div class="table-responsive">
  <table class="table mb-0 mt-3">
<thead class="thead-light">
  <tr>
<th>{{ (($Lang['payment_time'] ?? null) ?? null) }}</th>
<th>{{ (($Lang['source'] ?? null) ?? null) }}</th>
<th>{{ (($Lang['payment_amount'] ?? null) ?? null) }}</th>
<th>{{ (($Lang['serial_number'] ?? null) ?? null) }}</th>
<th>{{ (($Lang['payment_method'] ?? null) ?? null) }}</th>
  </tr>
</thead>
<tbody>
  @foreach(($HostRecharge ?? []) as $item)
  <tr>
<td>{{ date("Y-m-d H:i:s", is_numeric((($item['pay_time'] ?? null) ?? null)) ? (int)(($item['pay_time'] ?? null) ?? null) : (int)strtotime((string)(($item['pay_time'] ?? null) ?? null))) }}</td>
<td>{{ (($item['type'] ?? null) ?? null) }}</td>
<td>{{ (($Currency['prefix'] ?? null) ?? null) }}{{ (($item['amount_in'] ?? null) ?? null) }}{{ (($Currency['suffix'] ?? null) ?? null) }}</td>
<td>{{ (($item['trans_id'] ?? null) ?? null) }}</td>
<td>{{ (($item['gateway'] ?? null) ?? null) }}</td>
  </tr>
  @endforeach()
</tbody>
  </table>
</div>
<div class="table-footer">
  <div class="table-tools">

  </div>
  <div class="table-pagination">
<div class="table-pageinfo mr-2">
  <span>{{ (($item['common'] ?? null) ?? null) }} {{ ($Total ?? null) }} {{ (($item['strips'] ?? null) ?? null) }}</span>
  <span class="mx-2">
{{ (($item['each_page'] ?? null) ?? null) }}<select name="" id="limitSel" class="billing-limit" onchange="getGeneralBilling('{!! \App\Services\Theme\ThemeOutput::jsFragment((($themeQuery['id'] ?? null) ?? null)) !!}', '{!! \App\Services\Theme\ThemeOutput::jsFragment((($themeQuery['page'] ?? null) ?? null)) !!}')">
  <option value="10" @if($Limit == 10)selected{{ '' }}@endif()>10</option>
  <option value="15" @if($Limit == 15)selected{{ '' }}@endif()>15</option>
  <option value="20" @if($Limit == 20)selected{{ '' }}@endif()>20</option>
  <option value="50" @if($Limit == 50)selected{{ '' }}@endif()>50</option>
  <option value="100" @if($Limit == 100)selected{{ '' }}@endif()>100</option>
</select>
   {{ (($item['strips'] ?? null) ?? null) }} 
  </span>
</div>
<ul class="pagination pagination-sm">
  {{ ($Pages ?? null) }}</ul>
  </div>
</div>