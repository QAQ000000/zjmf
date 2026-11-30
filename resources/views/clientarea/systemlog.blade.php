<?php echo \App\Services\Theme\BladeRenderer::GENERATED_PREFIX; ?>
<?php if ($themeAutoInclude ?? false) include \App\Services\Theme\BladeRenderer::compiledLayout('clientarea.header'); ?>
@include('clientarea.includes.tablestyle', ['themeAutoInclude' => false, '__includeAttrs' => []])


<div class="card">
<div class="card-body">
<ul class="nav nav-tabs" role="tablist">
<li class="nav-item">
<a class="nav-link active">
<!-- <span class="d-block d-sm-none"><i class="fas fa-home"></i></span> -->
<span">{{ \App\Services\Theme\BladeRenderer::text((($Lang['system_log'] ?? null) ?? null)) }}</span>
</a>
</li>
<li class="nav-item">
<a class="nav-link " href="loginlog">
<!-- <span class="d-block d-sm-none"><i class="far fa-user"></i></span> -->
<span">{{ \App\Services\Theme\BladeRenderer::text((($Lang['log_in'] ?? null) ?? null)) }}</span>
</a>
</li>
<li class="nav-item">
<a class="nav-link " href="apilog">
<!-- <span class="d-block d-sm-none"><i class="far fa-user"></i></span> -->
<span">{{ \App\Services\Theme\BladeRenderer::text((($Lang['api_log'] ?? null) ?? null)) }}</span>
</a>
</li>
</ul>



<div class="table-container mt-3">
<div class="table-header">
<div class="table-filter">
<div class="row">
<div class="col-sm-6">
</div>
</div>
</div>
<div class="table-search">
@php($themeIncludeAttrs = \App\Services\Theme\BladeRenderer::includeAttributes(array (
  'url' => 'systemlog',
), get_defined_vars()))@php(ob_start())@include('clientarea.includes.tablesearch', ['themeAutoInclude' => false, '__includeAttrs' => $themeIncludeAttrs] + $themeIncludeAttrs)<?= \App\Services\Theme\BladeRenderer::replaceIncludeAttributes(ob_get_clean(), $themeIncludeAttrs) ?>
</div>
</div>
<div class="table-responsive">
<table class="table tablelist">
<colgroup>
<col width="50%">
<col>
<col>
<col>
</colgroup>
<thead class="bg-light">
<tr>
<!--<th class="pointer" prop="description">
<span>{{ \App\Services\Theme\BladeRenderer::text((($Lang['operation_details'] ?? null) ?? null)) }}</span>
<span class="text-black-50 d-inline-flex flex-column justify-content-center ml-1 offset-3">
<i class="bx bx-caret-up"></i>
<i class="bx bx-caret-down"></i>
</span>
</th>-->
<th>
<span>{{ \App\Services\Theme\BladeRenderer::text((($Lang['operation_details'] ?? null) ?? null)) }}</span>
</th>
<th class="pointer" prop="create_time">
<span>{{ \App\Services\Theme\BladeRenderer::text((($Lang['operation_time'] ?? null) ?? null)) }}</span>
<span class="text-black-50 d-inline-flex flex-column justify-content-center ml-1 offset-3">
<i class="bx bx-caret-up"></i>
<i class="bx bx-caret-down"></i>
</span>
</th>
<!--<th class="pointer" prop="ipaddr">
<span>{{ \App\Services\Theme\BladeRenderer::text((($Lang['ip_address'] ?? null) ?? null)) }}</span>
<span class="text-black-50 d-inline-flex flex-column justify-content-center ml-1 offset-3">
<i class="bx bx-caret-up"></i>
<i class="bx bx-caret-down"></i>
</span>
</th>-->
<th>
<span>{{ \App\Services\Theme\BladeRenderer::text((($Lang['ip_address'] ?? null) ?? null)) }}</span>
</th>
<!--<th class="pointer" prop="user">
<span>{{ \App\Services\Theme\BladeRenderer::text((($Lang['operator'] ?? null) ?? null)) }}</span>
<span class="text-black-50 d-inline-flex flex-column justify-content-center ml-1 offset-3">
<i class="bx bx-caret-up"></i>
<i class="bx bx-caret-down"></i>
</span>
</th>-->
<th>
<span>{{ \App\Services\Theme\BladeRenderer::text((($Lang['operator'] ?? null) ?? null)) }}</span>
</th>
</tr>
</thead>
<tbody>
@foreach(($SystemLog ?? []) as $list)
<tr>
<td class="d-flex">{{ \App\Services\Theme\BladeRenderer::text((($list['description'] ?? null) ?? null)) }}</td>
<td>{{ \App\Services\Theme\BladeRenderer::text(date("Y-m-d H:i", is_numeric((($list['create_time'] ?? null) ?? null)) ? (int)(($list['create_time'] ?? null) ?? null) : (int)strtotime((string)(($list['create_time'] ?? null) ?? null)))) }}</td>
<td>{{ \App\Services\Theme\BladeRenderer::text((($list['ipaddr'] ?? null) ?? null)) }}</td>
<td>{{ \App\Services\Theme\BladeRenderer::text((($list['user'] ?? null) ?? null)) }}</td>
</tr>
@endforeach
</tbody>
</table>
</div>
<!-- 表单底部调用开始 -->
@php($themeIncludeAttrs = \App\Services\Theme\BladeRenderer::includeAttributes(array (
  'url' => 'systemlog',
), get_defined_vars()))@php(ob_start())@include('clientarea.includes.tablefooter', ['themeAutoInclude' => false, '__includeAttrs' => $themeIncludeAttrs] + $themeIncludeAttrs)<?= \App\Services\Theme\BladeRenderer::replaceIncludeAttributes(ob_get_clean(), $themeIncludeAttrs) ?>
</div>
</div>
</div><?php if ($themeAutoInclude ?? false) include \App\Services\Theme\BladeRenderer::compiledLayout('clientarea.footer'); ?>
