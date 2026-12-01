
<div class="table-responsive">
  <table class="table mb-0 mt-3">
<thead class="thead-light">
  <tr>
<th>{{ (($Lang['operation_time'] ?? null) ?? null) }}</th>
<th>{{ (($Lang['operation_details'] ?? null) ?? null) }}</th>
<th>{{ (($Lang['operator'] ?? null) ?? null) }}</th>
<th>{{ (($Lang['ip_address'] ?? null) ?? null) }}</th>
  </tr>
</thead>
<tbody>
  @foreach(($RecordLog ?? []) as $item)
  <tr>
<td>{{ date("Y-m-d H:i:s", is_numeric((($item['create_time'] ?? null) ?? null)) ? (int)(($item['create_time'] ?? null) ?? null) : (int)strtotime((string)(($item['create_time'] ?? null) ?? null))) }}</td>
<td>{{ (($item['description'] ?? null) ?? null) }}</td>
<td>{{ (($item['user'] ?? null) ?? null) }}</td>
<td>{{ (($item['ipaddr'] ?? null) ?? null) }}</td>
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
  <span>{{ (($Lang['common'] ?? null) ?? null) }} {{ ($Total ?? null) }} {{ (($Lang['strips'] ?? null) ?? null) }}</span>
  <span class="mx-2">
{{ (($Lang['each_page'] ?? null) ?? null) }}<select name="" id="limitSel" class="log-limit" onchange="getGeneralLog('{!! \App\Services\Theme\ThemeOutput::jsFragment((($themeQuery['id'] ?? null) ?? null)) !!}', '{!! \App\Services\Theme\ThemeOutput::jsFragment((($themeQuery['page'] ?? null) ?? null)) !!}')">
  <option value="10" @if($Limit==10)selected{{ '' }}@endif()>10 </option>
  <option value="15" @if($Limit==15)selected{{ '' }}@endif()>15 </option>
  <option value="20" @if($Limit==20)selected{{ '' }}@endif()>20 </option>
  <option value="50" @if($Limit==50)selected{{ '' }}@endif()>50 </option>
  <option value="100" @if($Limit==100)selected{{ '' }}@endif()>100
  </option>
</select> {{ (($Lang['strips'] ?? null) ?? null) }} </span>
</div>
<ul class="pagination pagination-sm">
  {{ ($Pages ?? null) }}</ul>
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
</script>