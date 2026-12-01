@use('App\Services\Theme\ThemeOutput', 'Theme')
<div class="table-responsive">
  <table class="table table-centered table-nowrap table-hover mb-0">
<thead>
  <tr>
<th scope="col">{{ $Lang['file_name'] ?? '' }}</th>
<th scope="col">{{ $Lang['upload_time'] ?? '' }}</th>
<th scope="col" colspan="2">{{ $Lang['amount_downloads'] ?? '' }}</th>
  </tr>
</thead>
<tbody>
  @foreach(($Detail['download_data'] ?? []) as $item)
  <tr>
<td>
  <a href="{{ Theme::url(($item['down_link'] ?? null), false) }}" class="text-dark font-weight-medium">
<i
  class="{{ \App\Services\Theme\ThemePresentation::downloadIcon($item['type'] ?? '') }} font-size-16 mr-2"></i>
{{ $item['title'] ?? '' }}</a>
</td>
<td>{{ date('Y-m-d H:i', is_numeric(($item['create_time'] ?? null)) ? (int)($item['create_time'] ?? null) : (int)strtotime((string)($item['create_time'] ?? null))) }}</td>
<td>{{ $item['downloads'] ?? '' }}</td>
<td>
  <div class="dropdown">
<a href="{{ Theme::url(($item['down_link'] ?? null), false) }}" class="font-size-16 text-primary">
  <i class="bx bx-cloud-download"></i>
</a>
  </div>
</td>
  </tr>
  @endforeach
</tbody>
  </table>
</div>