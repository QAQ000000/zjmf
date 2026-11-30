<?php echo \App\Services\Theme\BladeRenderer::GENERATED_PREFIX; ?>
<?php if ($themeAutoInclude ?? false) include \App\Services\Theme\BladeRenderer::compiledLayout('clientarea.header'); ?>
@include('clientarea.includes.tablestyle', ['themeAutoInclude' => false, '__includeAttrs' => []])

<div class="card">
<div class="card-body">
<div class="table-container">
<div class="table-header">
<div class="table-filter">
<div class="row">
<div class="col">
</div>
</div>
</div>
<div class="table-search">
<div class="row justify-content-end">
<div class="col-sm-6">
<div class="search-box">
<div class="position-relative">
<input type="text" class="form-control" placeholder="Search...">
<i class="bx bx-search-alt search-icon"></i>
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
<col width="15%">
<col>
<col>
<col>
<col width="10%">
</colgroup>
<thead class="thead-light">
<tr>
<th><input type="checkbox" /></th>
<th>{{ \App\Services\Theme\BladeRenderer::text((($Lang['bill_no'] ?? null) ?? null)) }}</th>
<th>{{ \App\Services\Theme\BladeRenderer::text((($Lang['amount_money'] ?? null) ?? null)) }}</th>
<th>{{ \App\Services\Theme\BladeRenderer::text((($Lang['type'] ?? null) ?? null)) }}</th>
<th>{{ \App\Services\Theme\BladeRenderer::text((($Lang['payment_time'] ?? null) ?? null)) }}</th>
<th>{{ \App\Services\Theme\BladeRenderer::text((($Lang['operating'] ?? null) ?? null)) }}</th>
</tr>
</thead>
<tbody>
@if($Invoiceapply)
@foreach(($Invoiceapply ?? []) as $list)
<tr>
<td><input type="checkbox" /></td>
<td><span class="badge badge-light"># {{ \App\Services\Theme\BladeRenderer::text((($list['id'] ?? null) ?? null)) }}</span></td>
<td>{{ \App\Services\Theme\BladeRenderer::text((($list['subtotal'] ?? null) ?? null)) }}</td>
<td>{{ \App\Services\Theme\BladeRenderer::text((($list['type_zh'] ?? null) ?? null)) }}</td>
<td>@if(($list['paid_time'] ?? null)){{ \App\Services\Theme\BladeRenderer::text(date("Y-m-d H:i", is_numeric((($list['paid_time'] ?? null) ?? null)) ? (int)(($list['paid_time'] ?? null) ?? null) : (int)strtotime((string)(($list['paid_time'] ?? null) ?? null)))) }}@else-@endif</td>
<td>
<a href="#" class="text-primary mr-2">{{ \App\Services\Theme\BladeRenderer::text((($Lang['invoice'] ?? null) ?? null)) }}</a>
</td>
</tr>
@endforeach
@else
<tr>
<td colspan="12">
<div class="no-data">{{ \App\Services\Theme\BladeRenderer::text((($Lang['nothing'] ?? null) ?? null)) }}</div>
</td>
</tr>
@endif
</tbody>
</table>
</div>
<!-- 表单底部调用开始 -->
@include('clientarea.includes.tablefooter', ['themeAutoInclude' => false, '__includeAttrs' => []])
</div>
</div>
</div><?php if ($themeAutoInclude ?? false) include \App\Services\Theme\BladeRenderer::compiledLayout('clientarea.footer'); ?>
