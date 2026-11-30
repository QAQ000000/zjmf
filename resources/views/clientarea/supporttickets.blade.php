<?php echo \App\Services\Theme\BladeRenderer::GENERATED_PREFIX; ?>
<?php if ($themeAutoInclude ?? false) include \App\Services\Theme\BladeRenderer::compiledLayout('clientarea.header'); ?>
@include('clientarea.includes.tablestyle', ['themeAutoInclude' => false, '__includeAttrs' => []])

<div class="card">
<div class="card-body">
<div class="table-container">
<div class="table-header">
<!-- <div class="table-filter">
<div class="row">
<div class="col">
<select class="selectpicker" data-style="btn-default" title="请选择状态" multiple>
<option>待回复</option>
<option>已回复</option>
<option>已关闭</option>
<option>已取消</option>
</select>
</div>
</div>
</div>
<div class="table-search">
<div class="row justify-content-end">
<div class="col-sm-6">
<div class="input-group">
<div class="input-group-prepend">
<span class="input-group-text">
<i class="far fa-search"></i>
</span>
</div>
<input type="text" class="form-control" placeholder="{{ \App\Services\Theme\BladeRenderer::text((($Lang['search_by_keyword'] ?? null) ?? null)) }}" />
</div>
</div>
</div>
</div> -->
<div >
  <a href="submitticket">
<button type="button" class="btn btn-success btn-rounded waves-effect waves-light mb-2 mr-2"><i class="mdi mdi-plus mr-1"></i> {{ \App\Services\Theme\BladeRenderer::text((($Lang['submit_work_order'] ?? null) ?? null)) }}</button>
  </a>
</div>
</div>
<div class="table-responsive">
<table class="table tablelist">
<colgroup>
<col>
<col width="35%">
<col>
<col>
<col>
<col>
</colgroup>
<thead class="bg-light">
<tr>
<th>{{ \App\Services\Theme\BladeRenderer::text((($Lang['work_order_department'] ?? null) ?? null)) }}</th>
<th>{{ \App\Services\Theme\BladeRenderer::text((($Lang['title'] ?? null) ?? null)) }}</th>
<th>{{ \App\Services\Theme\BladeRenderer::text((($Lang['creation_time'] ?? null) ?? null)) }}</th>
<th>{{ \App\Services\Theme\BladeRenderer::text((($Lang['update_time'] ?? null) ?? null)) }}</th>
<th>{{ \App\Services\Theme\BladeRenderer::text((($Lang['state'] ?? null) ?? null)) }}</th>
<th>{{ \App\Services\Theme\BladeRenderer::text((($Lang['operating'] ?? null) ?? null)) }}</th>
</tr>
</thead>
<tbody>
@if($SupportTickets)
@foreach(($SupportTickets ?? []) as $ticket)
<tr>
<td><span class="badge badge-secondary">{{ \App\Services\Theme\BladeRenderer::text((($ticket['department_name'] ?? null) ?? null)) }}</span></td>
<td><a href="viewticket?tid={{ \App\Services\Theme\BladeRenderer::text((($ticket['tid'] ?? null) ?? null)) }}&c={{ \App\Services\Theme\BladeRenderer::text((($ticket['c'] ?? null) ?? null)) }}"
class="text-primary">#{{ \App\Services\Theme\BladeRenderer::text((($ticket['tid'] ?? null) ?? null)) }}-{{ \App\Services\Theme\BladeRenderer::text((($ticket['title'] ?? null) ?? null)) }}</a></td>
<td>{{ \App\Services\Theme\BladeRenderer::text(date("Y-m-d H:i", is_numeric((($ticket['create_time'] ?? null) ?? null)) ? (int)(($ticket['create_time'] ?? null) ?? null) : (int)strtotime((string)(($ticket['create_time'] ?? null) ?? null)))) }}</td>
<td>{{ \App\Services\Theme\BladeRenderer::text(date("Y-m-d H:i", is_numeric((($ticket['last_reply_time'] ?? null) ?? null)) ? (int)(($ticket['last_reply_time'] ?? null) ?? null) : (int)strtotime((string)(($ticket['last_reply_time'] ?? null) ?? null)))) }}</td>
<td>
<span class="status badge" style="background-color: {{ \App\Services\Theme\BladeRenderer::text((($ticket['status']['color'] ?? null) ?? null)) }};">
{{ \App\Services\Theme\BladeRenderer::text((($ticket['status']['title'] ?? null) ?? null)) }}</span>
</td>
<td>
<a href="viewticket?tid={{ \App\Services\Theme\BladeRenderer::text((($ticket['tid'] ?? null) ?? null)) }}&c={{ \App\Services\Theme\BladeRenderer::text((($ticket['c'] ?? null) ?? null)) }}" class="text-primary">
<i class="fas fa-eye"></i> {{ \App\Services\Theme\BladeRenderer::text((($Lang['see'] ?? null) ?? null)) }}</a>
</td>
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
</table>
</div>
<div class="table-footer">
<div class="table-pageinfo">
{{ \App\Services\Theme\BladeRenderer::text((($Lang['common'] ?? null) ?? null)) }} {{ \App\Services\Theme\BladeRenderer::text(($Total ?? null)) }} {{ \App\Services\Theme\BladeRenderer::text((($Lang['strips'] ?? null) ?? null)) }}</div>
<div class="table-pagination">
<ul class="pagination pagination-sm">
{{ \App\Services\Theme\BladeRenderer::text(($Pages ?? null)) }}</ul>
</div>
</div>
</div>
</div>
</div><?php if ($themeAutoInclude ?? false) include \App\Services\Theme\BladeRenderer::compiledLayout('clientarea.footer'); ?>
