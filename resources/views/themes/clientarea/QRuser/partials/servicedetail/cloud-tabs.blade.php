@use('App\Services\Theme\ThemeOutput', 'Theme')

<div class="card">

<div class="card-body">

@include('theme::partials.servicedetail.cloud-tab-navigation', ['zjmfCloud' => $zjmfCloud ?? false])
  <!-- Tab panes -->

  <div class="tab-content p-3 text-muted">

@if(($Detail['module_chart'] ?? null))

<div class="tab-pane active" id="home1" role="tabpanel">

  @include('theme::includes.chart')

</div>

@endif

@if(($Detail['host_data']['allow_upgrade_config'] ?? null) || ($Detail['host_data']['allow_upgrade_product'] ?? null))
<div class="tab-pane {{ (!($Detail['module_chart'] ?? null)) ? ('active') : '' }}" id="profile1" role="tabpanel">

<div class="container-fluid">
@if(($Detail['host_data']['allow_upgrade_product'] ?? null))
<div class="row mb-3{{ ($zjmfCloud ?? false) ? '' : ' borderbl' }}">

<div class="col-12">

<div class="bg-light  rounded card-body">

<div class="row">

<div class="col-sm-3">

<h5>{{ $Lang['upgrade_downgrade'] ?? '' }}</h5>

</div>

<div class="col-sm-6">

<span>{{ $Lang['upgrade_downgrade_two'] ?? '' }}</span>

</div>

<div class="col-sm-3">

<button type="button" class="btn btn-primary waves-effect waves-light float-right" id="upgradeProductBtn" onclick="upgradeProduct($(this), '{!! Theme::jsFragment(($themeQuery['id'] ?? null)) !!}')">{{ $Lang['upgrade_downgrade'] ?? '' }}</button>

</div>

</div>

</div>

</div>

</div>
@endif
@if(($Detail['host_data']['allow_upgrade_config'] ?? null))
<div class="row mb-3{{ ($zjmfCloud ?? false) ? '' : ' borderbl' }}">

<div class="col-12">

<div class="bg-light  rounded card-body">

<div class="row">

<div class="col-sm-3">

<h5>{{ $Lang['upgrade_downgrade_options'] ?? '' }}</h5>

</div>

<div class="col-sm-6">

<span>{{ $Lang['upgrade_downgrade_description'] ?? '' }}</span>

</div>

<div class="col-sm-3">

<button type="button" class="btn btn-primary waves-effect waves-light float-right" id="upgradeConfigBtn" onclick="upgradeConfig($(this), '{!! Theme::jsFragment(($themeQuery['id'] ?? null)) !!}')">{{ $Lang['upgrade_downgrade_options'] ?? '' }}</button>

</div>

</div>

</div>

</div>

</div>

@endif
</div>
</div>
@endif

@if(($Detail['download_data'] ?? null))

<div
  class="tab-pane {{ (!($Detail['module_chart'] ?? null) && !($Detail['host_data']['allow_upgrade_config'] ?? null) && !($Detail['host_data']['allow_upgrade_product'] ?? null)) ? ('active') : '' }}"
  id="messages1" role="tabpanel">

  @include('theme::servicedetail.servicedetail-download')

</div>

@endif



@if($zjmfCloud ?? false)
<div
  class="tab-pane {{ (!($Detail['module_chart'] ?? null) && !($Detail['host_data']['allow_upgrade_config'] ?? null) && !($Detail['host_data']['allow_upgrade_product'] ?? null) && !($Detail['download_data'] ?? null) && !($Detail['host_data']['show_traffic_usage'] ?? null)) ? ('active') : '' }}"
  id="settings1" role="tabpanel">

  <!-- 日志 -->

</div>
@endif
@foreach(($Detail['module_client_area'] ?? []) as $key=>$item)

<div class="tab-pane {{ (!($zjmfCloud ?? false) && $key==0 && !($Detail['module_chart'] ?? null) && !($Detail['download_data'] ?? null) && !($Detail['host_data']['allow_upgrade_config'] ?? null) && !($Detail['host_data']['allow_upgrade_product'] ?? null)) ? ('active') : '' }}" role="tabpanel" id="module_client_area_{{ $item['key'] ?? '' }}">
  <div style="width:100%{{ ($zjmfCloud ?? false) ? ';min-height: 550px;' : '' }}" data-service-detail-module="{{ $item['key'] ?? '' }}">
@once
    @include('theme::partials.servicedetail.script', ['script' => 'module-tabs'])
@endonce
  </div>



</div>

@endforeach

@if(!empty($Detail['local_security_groups']))
@include('theme::partials.servicedetail.security-groups')
@endif

@if(($Detail['host_data']['show_traffic_usage'] ?? null))
<div
  class="tab-pane {{ (!($Detail['module_chart'] ?? null) && !($Detail['host_data']['allow_upgrade_config'] ?? null) && !($Detail['host_data']['allow_upgrade_product'] ?? null) && !($Detail['download_data'] ?? null)) ? ('active') : '' }}"
  id="dosage" role="tabpanel">

  <div class="row d-flex align-items-center">

<div class="col-md-3">

  <input class="form-control" type="date" id="startingTime">

</div>

<span>{{ $Lang['reach'] ?? '' }}</span>

<div class="col-md-3">

  <input class="form-control" type="date" id="endTime">

</div>

  </div>

  <div class="w-100 h-100">

<div style="height: 500px" class="chart_content_box w-100" id="usedChartBox"></div>

  </div>

</div>
@endif
@unless($zjmfCloud ?? false)
<div
  class="tab-pane {{ (!($Detail['module_chart'] ?? null) && !($Detail['host_data']['allow_upgrade_config'] ?? null) && !($Detail['host_data']['allow_upgrade_product'] ?? null) && !($Detail['download_data'] ?? null) && !($Detail['host_data']['show_traffic_usage'] ?? null) && !($Detail['module_client_area'] ?? null)) ? ('active') : '' }}"
  id="settings1" role="tabpanel">

  <!-- 日志 -->

</div>
@endunless
<div class="tab-pane" id="finance" role="tabpanel">

  <!-- 财务 -->

</div>

  </div>

</div>

  </div>
  </div>

@if($zjmfCloud ?? false)
</div>
@endif
</div>
