<?php echo \App\Services\Theme\BladeRenderer::GENERATED_PREFIX; ?>
<?php if ($themeAutoInclude ?? false) include \App\Services\Theme\BladeRenderer::compiledLayout('clientarea.header'); ?>
<div class="table-responsive">
  <table class="table mb-0 mt-3">
<thead class="thead-light">
  <tr>
<th>{{ \App\Services\Theme\BladeRenderer::text((($Lang['payment_time'] ?? null) ?? null)) }}</th>
<th>{{ \App\Services\Theme\BladeRenderer::text((($Lang['source'] ?? null) ?? null)) }}</th>
<th>{{ \App\Services\Theme\BladeRenderer::text((($Lang['payment_amount'] ?? null) ?? null)) }}</th>
<th>{{ \App\Services\Theme\BladeRenderer::text((($Lang['serial_number'] ?? null) ?? null)) }}</th>
<th>{{ \App\Services\Theme\BladeRenderer::text((($Lang['payment_method'] ?? null) ?? null)) }}</th>
  </tr>
</thead>
<tbody>
  @foreach(($HostRecharge ?? []) as $item)
  <tr>
<td>{{ \App\Services\Theme\BladeRenderer::text(date("Y-m-d H:i:s", is_numeric((($item['pay_time'] ?? null) ?? null)) ? (int)(($item['pay_time'] ?? null) ?? null) : (int)strtotime((string)(($item['pay_time'] ?? null) ?? null)))) }}</td>
<td>{{ \App\Services\Theme\BladeRenderer::text((($item['type'] ?? null) ?? null)) }}</td>
<td>{{ \App\Services\Theme\BladeRenderer::text((($Currency['prefix'] ?? null) ?? null)) }}{{ \App\Services\Theme\BladeRenderer::text((($item['amount_in'] ?? null) ?? null)) }}{{ \App\Services\Theme\BladeRenderer::text((($Currency['suffix'] ?? null) ?? null)) }}</td>
<td>{{ \App\Services\Theme\BladeRenderer::text((($item['trans_id'] ?? null) ?? null)) }}</td>
<td>{{ \App\Services\Theme\BladeRenderer::text((($item['gateway'] ?? null) ?? null)) }}</td>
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
  <span>{{ \App\Services\Theme\BladeRenderer::text((($item['common'] ?? null) ?? null)) }} {{ \App\Services\Theme\BladeRenderer::text(($Total ?? null)) }} {{ \App\Services\Theme\BladeRenderer::text((($item['strips'] ?? null) ?? null)) }}</span>
  <span class="mx-2">
{{ \App\Services\Theme\BladeRenderer::text((($item['each_page'] ?? null) ?? null)) }}<select name="" id="limitSel" class="billing-limit" onchange="getGeneralBilling('{!! \think\View::scriptString((($Think['get']['id'] ?? null) ?? null)) !!}', '{!! \think\View::scriptString((($Think['get']['page'] ?? null) ?? null)) !!}')">
  <option value="10" @if($Limit == 10)selected<?php ?>@endif>10</option>
  <option value="15" @if($Limit == 15)selected<?php ?>@endif>15</option>
  <option value="20" @if($Limit == 20)selected<?php ?>@endif>20</option>
  <option value="50" @if($Limit == 50)selected<?php ?>@endif>50</option>
  <option value="100" @if($Limit == 100)selected<?php ?>@endif>100</option>
</select>
   {{ \App\Services\Theme\BladeRenderer::text((($item['strips'] ?? null) ?? null)) }} 
  </span>
</div>
<ul class="pagination pagination-sm">
  {{ \App\Services\Theme\BladeRenderer::text(($Pages ?? null)) }}</ul>
  </div>
</div><?php if ($themeAutoInclude ?? false) include \App\Services\Theme\BladeRenderer::compiledLayout('clientarea.footer'); ?>
