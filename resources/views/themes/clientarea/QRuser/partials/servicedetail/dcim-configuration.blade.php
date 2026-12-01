<!-- 配置项 -->
<div class="row">
  @foreach(($Detail['config_options'] ?? []) as $item)
  @if(($item['option_type'] ?? null) == '5'||($item['option_type'] ?? null) == '6'||($item['option_type'] ?? null) == '8')
  @else
  <div class="col-md-12 mb-2 configuration configuration_list">
    <div data-toggle="popover" data-placement="top" data-trigger="hover"
      data-content="{{ $item['name'] ?? '' }}：{{ $item['sub_name'] ?? '' }}" class="bg-light card-body bg-gray mg-0 row">
      <p class="text-gray col-md-6 plr-0 text-nowrap">
        {{ $item['name'] ?? '' }}                </p>
      <p class="mb-0 col-md-6 plr-0 text-nowrap text-right pl-2">
        @if(($item['option_type'] ?? null)===12)
        <img src="/upload/common/country/{{ $item['code'] ?? '' }}.png" width="20px">
        @endif
        {{ $item['sub_name'] ?? '' }}                </p>
    </div>
  </div>
  @endif
  @endforeach

  @foreach(($Detail['custom_field_data'] ?? []) as $item)
  @if(($item['showdetail'] ?? null) == 1)
  <div class="col-md-12 mb-2 configuration configuration_list">
    <div data-toggle="popover" data-placement="top" data-trigger="hover"
      data-content="{{ $item['fieldname'] ?? '' }}：{{ $item['value'] ?? '' }}" class="bg-light card-body bg-gray mg-0 row">
      <p class="text-gray col-md-6 plr-0 text-nowrap">{{ $item['fieldname'] ?? '' }}</p>
      <p class="mb-0 col-md-6 plr-0 text-nowrap text-right pl-2">
        {{ $item['value'] ?? '' }}                </p>
    </div>
  </div>
  @endif
  @endforeach
  <div onclick="isShowConfiguration()" class="configuration-btn-down isClick">查看更多信息</div>
  <div class="col-12 mb-2">
    <div data-toggle="popover" data-placement="top" data-trigger="hover"
