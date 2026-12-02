@use('Illuminate\Support\Js', 'Js')
@use('App\Services\Theme\ThemeOutput', 'Theme')

<table class="table tablelist">
<colgroup>
<col>
<col>
<col>
</colgroup>
<thead class="thead-light">
<tr>
<th style="width: 20px;">
<div class="custom-control custom-checkbox">
<input type="checkbox" class="custom-control-input" id="customCheckHead" name="headCheckbox">
<label class="custom-control-label" for="customCheckHead">&nbsp;</label>
</div>
</th>
<th>{{ $Lang['title_content'] ?? '' }}</th>
<th>{{ $Lang['submission_time'] ?? '' }}</th>
<th>{{ $Lang['type'] ?? '' }}</th>
</tr>
</thead>
<tbody>
@if(!empty($Message))
@foreach(($Message ?? []) as $key=>$list)
<tr>
<td>
<div class="custom-control custom-checkbox">
<input type="checkbox" class="custom-control-input row-checkbox" id="customCheck{{ $list['id'] ?? '' }}">
<label class="custom-control-label" for="customCheck{{ $list['id'] ?? '' }}">&nbsp;</label>
</div>
</td>
<td onclick="openContent({{ Js::encode(($key ?? null)) }},[{{ Js::encode(($list['id'] ?? null)) }}])" style="cursor: pointer;" data-toggle="modal" data-target=".bs-example-modal-lg">
@if(($list['read_time'] ?? null) == '0')
<span class="bg-danger d-inline-block rounded-circle mr-1" style="width: 6px;height: 6px;margin-bottom: 2px;"></span>
@endif
{{ $list['title'] ?? '' }}</td>
<td>{{ (($list['create_time'] ?? null)) ? (date("Y-m-d H:i", is_numeric(($list['create_time'] ?? null)) ? (int)($list['create_time'] ?? null) : (int)strtotime((string)($list['create_time'] ?? null)))) : ('-') }}</td>
<td>{{ (($Lang[($list['type_text'] ?? null)] ?? null) ?? null) }}</td>
</tr>
@endforeach
@else
<tr>
<td colspan="8">
<div class="no-data" style="margin-top:8px;min-height:0px!important;">
<div class="empty">
<img src="data:image/svg+xml;base64,PHN2ZyB3aWR0aD0iODAiIGhlaWdodD0iODAiIHhtbG5zPSJodHRwOi8vd3d3LnczLm9yZy8yMDAwL3N2ZyI+PGcgZmlsbD0ibm9uZSIgZmlsbC1ydWxlPSJldmVub2RkIj48Y2lyY2xlIGN4PSI0MCIgY3k9IjQwIiByPSI0MCIgZmlsbD0iI0VCRUZGNSIvPjxwYXRoIGZpbGw9IiNGRkYiIGQ9Ik0yMiA1N1Y0M2gxMnYxNHoiLz48cGF0aCBmaWxsPSIjQzFDQ0REIiBkPSJNMzQgNTdWMzNoMTJ2MjR6Ii8+PHBhdGggc3Ryb2tlPSIjQzFDQ0REIiBzdHJva2Utd2lkdGg9IjIiIGQ9Ik0xOCAzOC43NDdsMTItMTJoN0w0My43NDcgMjAiLz48cGF0aCBmaWxsPSIjRkZGIiBkPSJNNDYgNTdWMjFoMTJ2MzZ6Ii8+PGcgdHJhbnNmb3JtPSJ0cmFuc2xhdGUoNDggNDQpIj48Y2lyY2xlIGZpbGw9IiNGRkYiIGN4PSIxMCIgY3k9IjEwIiByPSI3Ii8+PHBhdGggZD0iTTEwIDJhOCA4IDAgMTEwIDE2IDggOCAwIDAxMC0xNnptMSAxMEg5djJoMnYtMnptMC02SDl2NWgyVjZ6IiBmaWxsPSIjMDA2RUZGIi8+PC9nPjwvZz48L3N2Zz4=">
<b><p style="text-align:center;"><br>{{ $Lang['nothing'] ?? '' }}</p></b>
</div>
</div>
  </td>
</tr>
@endif
  </tbody>
</table>


<div class="modal fade bs-example-modal-lg" tabindex="-1" role="dialog" aria-labelledby="myExtraLargeModalLabel"
  aria-hidden="true">
  <div class="modal-dialog modal-dialog-centered modal-lg">
<div class="modal-content">
  <div class="modal-header">
<h5 class="modal-title mt-0" id="myExtraLargeModalLabel">{{ $Lang['news_details'] ?? '' }}</h5>
<button type="button" class="close" data-dismiss="modal" aria-label="Close">
  <span aria-hidden="true">&times;</span>
</button>
  </div>
  <div class="modal-body">
<div id="msgContent">

</div>
  </div>
</div><!-- /.modal-content -->
  </div><!-- /.modal-dialog modal-dialog-centered -->
</div>

<script>
  // 打开详情
var message = @js(array_map(static function ($item) {
    $item['content'] = Theme::html($item['content'] ?? '');
    $item['attachment'] = array_map(static function ($attachment) {
        return ['path' => Theme::url($attachment['path'] ?? ''), 'name' => $attachment['name'] ?? ''];
    }, is_array($item['attachment'] ?? null) ? $item['attachment'] : []);
    return $item;
}, $Message ?? []));
function openContent(key,ids) {
  $('#msgContent').html(message[key].content);
  if (message[key].attachment?.length) {
const str = `
  <hr />
  <p class="mb-2">{!! Theme::jsFragment(e(($Lang['enclosure'] ?? null))) !!}:</p>
`
$("#msgContent").append(str);
  }
$.each(message[key].attachment, function (key, attachment) {
  if (!attachment.path) return;
  $('<div>').addClass('mb-1').append(
    $('<a>').attr({ href: attachment.path, target: '_blank', rel: 'noopener' }).text(attachment.name)
  ).appendTo('#msgContent');
});

  $.get('' + '/read_messgage', {ids},
function (data, textStatus, jqXHR) {},
"dataType"
  );
}

</script>