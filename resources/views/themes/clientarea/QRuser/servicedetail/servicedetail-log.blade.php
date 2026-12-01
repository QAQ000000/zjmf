@use('App\Services\Theme\ThemeOutput', 'Theme')

<div class="table-responsive">
  <table class="table mb-0 mt-3">
<thead class="thead-light">
  <tr>
<th>{{ $Lang['operation_time'] ?? '' }}</th>
<th>{{ $Lang['operation_details'] ?? '' }}</th>
<th>{{ $Lang['operator'] ?? '' }}</th>
<th>{{ $Lang['ip_address'] ?? '' }}</th>
  </tr>
</thead>
<tbody>
  @foreach(($RecordLog ?? []) as $item)
  <tr>
<td>{{ date("Y-m-d H:i:s", is_numeric(($item['create_time'] ?? null)) ? (int)($item['create_time'] ?? null) : (int)strtotime((string)($item['create_time'] ?? null))) }}</td>
<td>{{ $item['description'] ?? '' }}</td>
<td>{{ $item['user'] ?? '' }}</td>
<td>{{ $item['ipaddr'] ?? '' }}</td>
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
  <span>{{ $Lang['common'] ?? '' }} {{ $Total ?? '' }} {{ $Lang['strips'] ?? '' }}</span>
  <span class="mx-2">
{{ $Lang['each_page'] ?? '' }}<select name="" id="limitSel" class="log-limit" onchange="getGeneralLog('{!! Theme::jsFragment(($themeQuery['id'] ?? null)) !!}', '{!! Theme::jsFragment(($themeQuery['page'] ?? null)) !!}')">
  <option value="10" @selected($Limit==10)>10 </option>
  <option value="15" @selected($Limit==15)>15 </option>
  <option value="20" @selected($Limit==20)>20 </option>
  <option value="50" @selected($Limit==50)>50 </option>
  <option value="100" @selected($Limit==100)>100
  </option>
</select> {{ $Lang['strips'] ?? '' }} </span>
</div>
<ul class="pagination pagination-sm">
  {{ $Pages ?? '' }}</ul>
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