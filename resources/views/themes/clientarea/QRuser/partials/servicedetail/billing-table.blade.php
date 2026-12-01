@use('App\Services\Theme\ThemeOutput', 'Theme')
<div class="table-responsive">
  <table class="table mb-0 mt-3">
<thead class="thead-light">
  <tr>
<th>{{ $Lang['payment_time'] ?? '' }}</th>
<th>{{ $Lang['source'] ?? '' }}</th>
<th>{{ $Lang['payment_amount'] ?? '' }}</th>
<th>{{ $Lang['serial_number'] ?? '' }}</th>
<th>{{ $Lang['payment_method'] ?? '' }}</th>
  </tr>
</thead>
<tbody>
  @foreach(($HostRecharge ?? []) as $item)
  <tr>
<td>{{ date("Y-m-d H:i:s", is_numeric(($item['pay_time'] ?? null)) ? (int)($item['pay_time'] ?? null) : (int)strtotime((string)($item['pay_time'] ?? null))) }}</td>
<td>{{ $item['type'] ?? '' }}</td>
<td>{{ $Currency['prefix'] ?? '' }}{{ $item['amount_in'] ?? '' }}{{ $Currency['suffix'] ?? '' }}</td>
<td>{{ $item['trans_id'] ?? '' }}</td>
<td>{{ $item['gateway'] ?? '' }}</td>
  </tr>
  @endforeach
</tbody>
  </table>
</div>
<div class="table-footer">
  <div class="table-tools">

  </div>
  <div class="table-pagination">
<div class="table-pageinfo mr-2">
  <span>{{ $billingLabels['common'] ?? '' }} {{ $Total ?? '' }} {{ $billingLabels['strips'] ?? '' }}</span>
  <span class="mx-2">
{{ $billingLabels['each_page'] ?? '' }}<select name="" id="limitSel" class="billing-limit" onchange="getGeneralBilling('{!! Theme::jsFragment(($themeQuery['id'] ?? null)) !!}', '{!! Theme::jsFragment(($themeQuery['page'] ?? null)) !!}')">
  <option value="10" @selected($Limit==10)>10</option>
  <option value="15" @selected($Limit==15)>15</option>
  <option value="20" @selected($Limit==20)>20</option>
  <option value="50" @selected($Limit==50)>50</option>
  <option value="100" @selected($Limit==100)>100</option>
</select>
{{ $billingLabels['strips'] ?? '' }}  </span>
</div>
<ul class="pagination pagination-sm">
  {{ $Pages ?? '' }}</ul>
  </div>
</div>
