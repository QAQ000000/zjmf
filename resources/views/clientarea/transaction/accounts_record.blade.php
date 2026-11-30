<?php echo \App\Services\Theme\BladeRenderer::GENERATED_PREFIX; ?>
<?php if ($themeAutoInclude ?? false) include \App\Services\Theme\BladeRenderer::compiledLayout('clientarea.header'); ?>
<table class="table tablelist">
  <colgroup>
<col>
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
<span>ID</span>
<span class="text-black-50 d-inline-flex flex-column justify-content-center ml-1 offset-3">
  <i class="bx bx-caret-up"></i>
  <i class="bx bx-caret-down"></i>
</span>
  </th>
  <th class="pointer" prop="invoice_id">
<span>{{ \App\Services\Theme\BladeRenderer::text((($Lang['bill_no'] ?? null) ?? null)) }}</span>
<span class="text-black-50 d-inline-flex flex-column justify-content-center ml-1 offset-3">
  <i class="bx bx-caret-up"></i>
  <i class="bx bx-caret-down"></i>
</span>
  </th>
  <th class="pointer" prop="amount_in">
<span>{{ \App\Services\Theme\BladeRenderer::text((($Lang['amount_money'] ?? null) ?? null)) }}</span>
<span class="text-black-50 d-inline-flex flex-column justify-content-center ml-1 offset-3">
  <i class="bx bx-caret-up"></i>
  <i class="bx bx-caret-down"></i>
</span>
  </th>
  <th>
<span>{{ \App\Services\Theme\BladeRenderer::text((($Lang['describe'] ?? null) ?? null)) }}</span>
  </th>
  <th>
<span>{{ \App\Services\Theme\BladeRenderer::text((($Lang['payment_method'] ?? null) ?? null)) }}</span>
  </th>
  <th>
<span>{{ \App\Services\Theme\BladeRenderer::text((($Lang['type'] ?? null) ?? null)) }}</span>
  </th>
  <th class="pointer" prop="transaction_time">
<span>{{ \App\Services\Theme\BladeRenderer::text((($Lang['transaction_time'] ?? null) ?? null)) }}</span>
<span class="text-black-50 d-inline-flex flex-column justify-content-center ml-1 offset-3">
  <i class="bx bx-caret-up"></i>
  <i class="bx bx-caret-down"></i>
</span>
  </th>
  <th class="pointer" prop="trans_id">
<span>{{ \App\Services\Theme\BladeRenderer::text((($Lang['transaction_serial_number'] ?? null) ?? null)) }}</span>
<span class="text-black-50 d-inline-flex flex-column justify-content-center ml-1 offset-3">
  <i class="bx bx-caret-up"></i>
  <i class="bx bx-caret-down"></i>
</span>
  </th>
</tr>
  </thead>
  <tbody>
@if($Transaction)
@foreach(($Transaction ?? []) as $list)
<tr>
  <td>{{ \App\Services\Theme\BladeRenderer::text((($list['id'] ?? null) ?? null)) }}</td>
  <td><a href="viewbilling?id={{ \App\Services\Theme\BladeRenderer::text((($list['invoice_id'] ?? null) ?? null)) }}"><span class="badge badge-light">#{{ \App\Services\Theme\BladeRenderer::text((($list['invoice_id'] ?? null) ?? null)) }}</span></a></td>
  <td>{{ \App\Services\Theme\BladeRenderer::text((($Currency['prefix'] ?? null) ?? null)) }}@if(($list['refund'] ?? null)){{ \App\Services\Theme\BladeRenderer::text((($list['amount_in'] ?? null) ?? null)) }}@else{{ \App\Services\Theme\BladeRenderer::text((($list['amount_out'] ?? null) ?? null)) }}@endif</td>
  <td>{{ \App\Services\Theme\BladeRenderer::text((($list['description'] ?? null) ?? null)) }}</td>
  <td>{{ \App\Services\Theme\BladeRenderer::text((($list['payment_zh'] ?? null) ?? null)) }}</td>
  <td>{{ \App\Services\Theme\BladeRenderer::text((($list['type_zh'] ?? null) ?? null)) }}</td>
  <td>{{ \App\Services\Theme\BladeRenderer::text(date("Y-m-d H:i:s", is_numeric((($list['pay_time'] ?? null) ?? null)) ? (int)(($list['pay_time'] ?? null) ?? null) : (int)strtotime((string)(($list['pay_time'] ?? null) ?? null)))) }}</td>
  <td>{{ \App\Services\Theme\BladeRenderer::text((($list['trans_id'] ?? null) ?? null)) }}</td>
</tr>
@endforeach
@else
<tr>
  <td colspan="8">
<div class="no-data">
<div class="empty">
<img src="data:image/svg+xml;base64,PHN2ZyB3aWR0aD0iODAiIGhlaWdodD0iODAiIHhtbG5zPSJodHRwOi8vd3d3LnczLm9yZy8yMDAwL3N2ZyI+PGcgZmlsbD0ibm9uZSIgZmlsbC1ydWxlPSJldmVub2RkIj48Y2lyY2xlIGN4PSI0MCIgY3k9IjQwIiByPSI0MCIgZmlsbD0iI0VCRUZGNSIvPjxwYXRoIGZpbGw9IiNGRkYiIGQ9Ik0yMiA1N1Y0M2gxMnYxNHoiLz48cGF0aCBmaWxsPSIjQzFDQ0REIiBkPSJNMzQgNTdWMzNoMTJ2MjR6Ii8+PHBhdGggc3Ryb2tlPSIjQzFDQ0REIiBzdHJva2Utd2lkdGg9IjIiIGQ9Ik0xOCAzOC43NDdsMTItMTJoN0w0My43NDcgMjAiLz48cGF0aCBmaWxsPSIjRkZGIiBkPSJNNDYgNTdWMjFoMTJ2MzZ6Ii8+PGcgdHJhbnNmb3JtPSJ0cmFuc2xhdGUoNDggNDQpIj48Y2lyY2xlIGZpbGw9IiNGRkYiIGN4PSIxMCIgY3k9IjEwIiByPSI3Ii8+PHBhdGggZD0iTTEwIDJhOCA4IDAgMTEwIDE2IDggOCAwIDAxMC0xNnptMSAxMEg5djJoMnYtMnptMC02SDl2NWgyVjZ6IiBmaWxsPSIjMDA2RUZGIi8+PC9nPjwvZz48L3N2Zz4=">
<b><p style="text-align:center;"><br>{{ \App\Services\Theme\BladeRenderer::text((($Lang['nothing'] ?? null) ?? null)) }}</p></b>
</div>
</div>
  </td>
</tr>
@endif
  </tbody>
</table><?php if ($themeAutoInclude ?? false) include \App\Services\Theme\BladeRenderer::compiledLayout('clientarea.footer'); ?>
