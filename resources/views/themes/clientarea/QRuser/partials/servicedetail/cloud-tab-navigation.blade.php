<ul class="nav nav-tabs nav-tabs-custom" role="tablist">

@if(($Detail['module_chart'] ?? null))

<li class="nav-item" id="chartLi">

  <a class="nav-link active" data-toggle="tab" href="#home1" role="tab">

<!-- <span class="d-block d-sm-none"><i class="fas fa-home"></i></span> -->

<span>{{ $Lang['charts'] ?? '' }}</span>

  </a>

</li>

@endif

@if(($Detail['host_data']['allow_upgrade_config'] ?? null) || ($Detail['host_data']['allow_upgrade_product'] ?? null))

<li class="nav-item">

  <a class="nav-link {{ (!($Detail['module_chart'] ?? null)) ? ('active') : '' }}" data-toggle="tab" href="#profile1" role="tab">

<!-- <span class="d-block d-sm-none"><i class="far fa-user"></i></span> -->

<span>{{ $Lang['upgrade_downgrade'] ?? '' }}</span>

  </a>

</li>

@endif

@if(($Detail['download_data'] ?? null))

<li class="nav-item">

  <a class="nav-link {{ (!($Detail['module_chart'] ?? null) && !($Detail['host_data']['allow_upgrade_config'] ?? null) && !($Detail['host_data']['allow_upgrade_product'] ?? null)) ? ('active') : '' }}"
data-toggle="tab" href="#messages1" role="tab">

<!-- <span class="d-block d-sm-none"><i class="far fa-envelope"></i></span> -->

<span>{{ $Lang['file_download'] ?? '' }}</span>

  </a>

</li>

@endif

@if(($Detail['host_data']['show_traffic_usage'] ?? null))
<li class="nav-item" id="usedLi">

  <a class="nav-link {{ (!($Detail['module_chart'] ?? null) && !($Detail['host_data']['allow_upgrade_config'] ?? null) && !($Detail['host_data']['allow_upgrade_product'] ?? null) && !($Detail['download_data'] ?? null)) ? ('active') : '' }}"
data-toggle="tab" href="#dosage" role="tab">

<!-- <span class="d-block d-sm-none"><i class="far fa-envelope"></i></span> -->

<span>{{ $Lang['consumption'] ?? '' }}</span>

  </a>

</li>
@endif

@foreach(($Detail['module_client_area'] ?? []) as $key=>$item)

<li class="nav-item">

  <a class="nav-link{{ ($zjmfCloud ?? false) ? '' : '  ' }}{{ (!($zjmfCloud ?? false) && $key==0 && !($Detail['module_chart'] ?? null) && !($Detail['host_data']['allow_upgrade_config'] ?? null) && !($Detail['host_data']['allow_upgrade_product'] ?? null) && !($Detail['download_data'] ?? null)) ? ('active') : '' }}" data-toggle="tab" href="#module_client_area_{{ $item['key'] ?? '' }}" role="tab">

<!-- <span class="d-block d-sm-none"><i class="fas fa-cog"></i></span> -->

<span>{{ $item['name'] ?? '' }}</span>

  </a>

</li>

@endforeach

@if(!empty($Detail['local_security_groups']))
<li class="nav-item">
  <a class="nav-link" data-toggle="tab" href="#local-security-groups" role="tab">安全组</a>
</li>
@endif

<li class="nav-item">

  <a class="nav-link {{ (!($Detail['module_chart'] ?? null) && !($Detail['host_data']['allow_upgrade_config'] ?? null) && !($Detail['host_data']['allow_upgrade_product'] ?? null) && !($Detail['download_data'] ?? null) && !($Detail['host_data']['show_traffic_usage'] ?? null)) ? ('active') : '' }}"
data-toggle="tab" href="#settings1" role="tab">

<!-- <span class="d-block d-sm-none"><i class="fas fa-cog"></i></span> -->

<span>{{ $Lang['journal'] ?? '' }}</span>

  </a>

</li>

<li class="nav-item">

  <a class="nav-link" data-toggle="tab" href="#finance" role="tab">

<!-- <span class="d-block d-sm-none"><i class="fas fa-cog"></i></span> -->

<span>{{ $Lang['finance'] ?? '' }}</span>

  </a>

</li>

  </ul>
