@use('App\Services\Theme\ThemeOutput', 'Theme')

<div class="row">
@foreach(($Detail['module_chart'] ?? []) as $key=>$item)

  <div class="chartbox">
<div class="module_chart module_chart_{{ $item['type'] ?? '' }}" data-type="{{ $item['type'] ?? '' }}" data-title="{{ $item['title'] ?? '' }}">
  <div style="height: 60px;">
<h4 style="float: left;">{{ $item['title'] ?? '' }}</h4>
@if(($item['select'] ?? null))
<div style="width:200px;float: right;margin-right: 20px;">
  <select class="module_chart_select_{{ $item['type'] ?? '' }} form-control selectpicker_refresh" onchange="getChartDataFn('','{!! Theme::jsFragment(($key ?? null)) !!}')">
@foreach(($item['select'] ?? []) as $item2)
<option value="{{ $item2['value'] ?? '' }}">{{ $item2['name'] ?? '' }}</option>
@endforeach
  </select>
</div>
@endif
  </div>
  <div class="module_chart_date">
<input class="form-control startTime" type="datetime-local" onchange="getChartDataFn('','{!! Theme::jsFragment(($key ?? null)) !!}')">
<span class="ml-1 mr-1">{{ $Lang['reach'] ?? '' }}</span>
<input class="form-control endTime mr-3" type="datetime-local" onchange="getChartDataFn('','{!! Theme::jsFragment(($key ?? null)) !!}')">
  </div>

</div>

<div class="w-100 h-100 ">

  <div style="height: 500px" class="chart_content_box w-100" id="module_chart_{{ $item['type'] ?? '' }}"></div>

</div>
  </div>
@endforeach

</div>
