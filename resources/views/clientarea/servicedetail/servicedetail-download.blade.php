<div class="table-responsive">
  <table class="table table-centered table-nowrap table-hover mb-0">
<thead>
  <tr>
<th scope="col">{{ (($Lang['file_name'] ?? null) ?? null) }}</th>
<th scope="col">{{ (($Lang['upload_time'] ?? null) ?? null) }}</th>
<th scope="col" colspan="2">{{ (($Lang['amount_downloads'] ?? null) ?? null) }}</th>
  </tr>
</thead>
<tbody>
  @foreach((($Detail['download_data'] ?? null) ?? []) as $item)
  <tr>
<td>
  <a href="{{ \App\Services\Theme\ThemeOutput::url((($item['down_link'] ?? null) ?? null), false) }}" class="text-dark font-weight-medium">
<i
  class="@if(($item['type'] ?? null) == '1')mdi mdi-folder-zip text-warning@elseif(($item['type'] ?? null) == '2')mdi mdi-image text-success@elseif(($item['type'] ?? null) == '3')mdi mdi-text-box text-muted{{ '' }}@endif() font-size-16 mr-2"></i>
{{ (($item['title'] ?? null) ?? null) }}</a>
</td>
<td>{{ date('Y-m-d H:i', is_numeric((($item['create_time'] ?? null) ?? null)) ? (int)(($item['create_time'] ?? null) ?? null) : (int)strtotime((string)(($item['create_time'] ?? null) ?? null))) }}</td>
<td>{{ (($item['downloads'] ?? null) ?? null) }}</td>
<td>
  <div class="dropdown">
<a href="{{ \App\Services\Theme\ThemeOutput::url((($item['down_link'] ?? null) ?? null), false) }}" class="font-size-16 text-primary">
  <i class="bx bx-cloud-download"></i>
</a>
  </div>
</td>
  </tr>
  @endforeach()
</tbody>
  </table>
</div>