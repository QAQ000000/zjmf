<?php echo \App\Services\Theme\BladeRenderer::GENERATED_PREFIX; ?>
<?php if ($themeAutoInclude ?? false) include \App\Services\Theme\BladeRenderer::compiledLayout('clientarea.header'); ?>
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
<th>{{ \App\Services\Theme\BladeRenderer::text((($Lang['describe'] ?? null) ?? null)) }}</th>
<th>{{ \App\Services\Theme\BladeRenderer::text((($Lang['amount_money'] ?? null) ?? null)) }}</th>
</tr>
</thead>
<tbody>
@foreach(($Combine_billing ?? []) as $index => $list)
  <tr class="table-secondary">
  <td>
<input type="hidden" name="ids[{{ \App\Services\Theme\BladeRenderer::text(($index ?? null)) }}]" value="{{ \App\Services\Theme\BladeRenderer::text((($list['id'] ?? null) ?? null)) }}"/>
{{ \App\Services\Theme\BladeRenderer::text((($Lang['bill'] ?? null) ?? null)) }}#{{ \App\Services\Theme\BladeRenderer::text((($list['id'] ?? null) ?? null)) }}  </td>
  <td>￥{{ \App\Services\Theme\BladeRenderer::text((($list['total'] ?? null) ?? null)) }}</td>
  </tr>
  @foreach((($list['items'] ?? null) ?? []) as $item)
  <tr>
  <td>{{ \App\Services\Theme\BladeRenderer::text((($item['description'] ?? null) ?? null)) }}</td>
  <td>￥{{ \App\Services\Theme\BladeRenderer::text((($item['amount'] ?? null) ?? null)) }}</td>
  </tr>
  @endforeach
@endforeach

</tbody>
</table>

  </div>

  <!-- 表单底部调用开始 -->
<div class="table-footer">
<div class="table-tools">
  <button class="btn btn-primary mr-1" type="submit">{{ \App\Services\Theme\BladeRenderer::text((($Lang['pay_immediately'] ?? null) ?? null)) }}</button>
  <button class="btn btn-outline-light " type="button" id="rebackd" onClick="rebackd">{{ \App\Services\Theme\BladeRenderer::text((($Lang['return'] ?? null) ?? null)) }}</button>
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



<?php if ($themeAutoInclude ?? false) include \App\Services\Theme\BladeRenderer::compiledLayout('clientarea.footer'); ?>
