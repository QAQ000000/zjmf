<?php echo \App\Services\Theme\BladeRenderer::GENERATED_PREFIX; ?>
<?php if ($themeAutoInclude ?? false) include \App\Services\Theme\BladeRenderer::compiledLayout('clientarea.header'); ?>

<div class="table-responsive">
  <table class="table mb-0 mt-3">
<thead class="thead-light">
  <tr>
<th>{{ \App\Services\Theme\BladeRenderer::text((($Lang['operation_time'] ?? null) ?? null)) }}</th>
<th>{{ \App\Services\Theme\BladeRenderer::text((($Lang['operation_details'] ?? null) ?? null)) }}</th>
<th>{{ \App\Services\Theme\BladeRenderer::text((($Lang['operator'] ?? null) ?? null)) }}</th>
<th>{{ \App\Services\Theme\BladeRenderer::text((($Lang['ip_address'] ?? null) ?? null)) }}</th>
  </tr>
</thead>
<tbody>
  @foreach(($RecordLog ?? []) as $item)
  <tr>
<td>{{ \App\Services\Theme\BladeRenderer::text(date("Y-m-d H:i:s", is_numeric((($item['create_time'] ?? null) ?? null)) ? (int)(($item['create_time'] ?? null) ?? null) : (int)strtotime((string)(($item['create_time'] ?? null) ?? null)))) }}</td>
<td>{{ \App\Services\Theme\BladeRenderer::text((($item['description'] ?? null) ?? null)) }}</td>
<td>{{ \App\Services\Theme\BladeRenderer::text((($item['user'] ?? null) ?? null)) }}</td>
<td>{{ \App\Services\Theme\BladeRenderer::text((($item['ipaddr'] ?? null) ?? null)) }}</td>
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
  <span>{{ \App\Services\Theme\BladeRenderer::text((($Lang['common'] ?? null) ?? null)) }} {{ \App\Services\Theme\BladeRenderer::text(($Total ?? null)) }} {{ \App\Services\Theme\BladeRenderer::text((($Lang['strips'] ?? null) ?? null)) }}</span>
  <span class="mx-2">
{{ \App\Services\Theme\BladeRenderer::text((($Lang['each_page'] ?? null) ?? null)) }}<select name="" id="limitSel" class="log-limit" onchange="getGeneralLog('{!! \think\View::scriptString((($Think['get']['id'] ?? null) ?? null)) !!}', '{!! \think\View::scriptString((($Think['get']['page'] ?? null) ?? null)) !!}')">
  <option value="10" @if($Limit==10)selected<?php ?>@endif>10 </option>
  <option value="15" @if($Limit==15)selected<?php ?>@endif>15 </option>
  <option value="20" @if($Limit==20)selected<?php ?>@endif>20 </option>
  <option value="50" @if($Limit==50)selected<?php ?>@endif>50 </option>
  <option value="100" @if($Limit==100)selected<?php ?>@endif>100
  </option>
</select> {{ \App\Services\Theme\BladeRenderer::text((($Lang['strips'] ?? null) ?? null)) }} </span>
</div>
<ul class="pagination pagination-sm">
  {{ \App\Services\Theme\BladeRenderer::text(($Pages ?? null)) }}</ul>
  </div>
</div>

<script>

  $(document).on('click', "a[class='page-link']", function () {
var _this = $(this)
$.ajax({
  url: _this.prop('href'),
  type: 'GET',
  success: function (res) {
$('#settings1').html(res)
  }
})

return false;
  });
</script><?php if ($themeAutoInclude ?? false) include \App\Services\Theme\BladeRenderer::compiledLayout('clientarea.footer'); ?>
