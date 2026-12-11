<!-- 头部框框 -->
<div class="api-manage-top">
<div class="api-manage-top-item">
<p class="flex-between">
<span class="api-manage-top-item-title">{{ $Lang['api_key'] ?? '' }}：{{ $API['client']['api_password'] ?? '' }}</span>
<span>
  <button id="resetApi" type="button" class="btn btn-primary btn-sm waves-effect waves-light" onclick="resetApiPwd()">{{ $Lang['api_reset'] ?? '' }}</button>
  <button id="closeApi" type="button" class="btn qr-button btn-danger btn-sm waves-effect waves-light" onclick="closeApi()">{{ $Lang['api_close'] ?? '' }}</button>
</span>
</p>
<p class="mt-10 api-manage-top-item-title">{{ $Lang['api_open_date'] ?? '' }}：{{ (($API['client']['api_create_time'] ?? null)) ? (date("Y-m-d H:i:s", is_numeric(($API['client']['api_create_time'] ?? null)) ? (int)($API['client']['api_create_time'] ?? null) : (int)strtotime((string)($API['client']['api_create_time'] ?? null)))) : ('-') }}</p>
</div>
<div class="api-manage-top-item flex">
<img class="img" src="@themeAsset('assets/images/api1.png')">
<p class="flex-col">
<span class="api-manage-top-item-title">{{ $Lang['api_product_num'] ?? '' }}</span>
<span class="api-manage-top-item-value">{{ $API['client']['active_count'] ?? '' }}/{{ $API['client']['host_count'] ?? '' }}</span>
</p>
</div>
<div class="api-manage-top-item flex">
<img class="img" src="@themeAsset('assets/images/api2.png')">
<p class="flex-col">
<span class="api-manage-top-item-title">{{ $Lang['api_agents_num'] ?? '' }}</span>
<span class="api-manage-top-item-value">{{ $API['client']['agent_count'] ?? '' }}</span>
</p>
</div>
<div class="api-manage-top-item flex">
<img class="img" src="@themeAsset('assets/images/api3.png')">
<div class="flex-col">
<span class="api-manage-top-item-title">{{ $Lang['api_link_num_today'] ?? '' }}</span>
<p>
<span class="api-manage-top-item-value">{{ $API['client']['api_count'] ?? '' }}</span>
<span class="api-manage-top-item-title ml-10">{{ $Lang['api_comparison'] ?? '' }}@if(($API['client']['up'] ?? null))
<i class="bx bx-caret-up" style="color:#34c38f;font-size: 18px;"></i>{{ $API['client']['ratio'] ?? '' }}@else
<i class="bx bx-caret-down" style="color:#34c38f;font-size: 18px;"></i>{{ $API['client']['ratio'] ?? '' }}@endif
</span>
</p>
</div>
</div>
</div>
<!-- API请求次数 -->
<div class="api-charts">
<div class="api-charts-top">
<p class="api-manage-sub-title">{{ $Lang['api_link_time'] ?? '' }}</p>
<p>
<span data-date="week" class="date-select-item date-select-item-active">{{ $Lang['api_week'] ?? '' }}</span>
<!--<span data-date="month" class="date-select-item">本月</span>
<span data-date="year" class="date-select-item">全年</span>
<input class="api-charts-date-start" type="datetime-local" onchange="getDataFn()">
<span>到</span>
<input class="api-charts-date-end" type="datetime-local" onchange="getDataFn()">-->
</p>
</div>
<div id="api-charts-main" style="width: 100%;height:400px;"></div>
</div>
