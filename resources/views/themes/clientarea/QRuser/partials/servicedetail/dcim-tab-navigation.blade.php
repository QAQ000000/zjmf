<ul class="nav nav-tabs nav-tabs-custom" role="tablist">
  @if(($Detail['host_data']['domainstatus'] ?? null) == 'Active' && (($zjmfDcim ?? false) ? ($Detail['host_data']['dcimid'] ?? null) : ($Detail['dcim'] ?? null)) && ($Detail['dcim']['auth']['traffic'] ?? null) == 'on')
  <li class="nav-item" id="chartLi">
    <a class="nav-link active" data-toggle="tab" href="#home1" role="tab">
      <!-- <span class="d-block d-sm-none"><i class="fas fa-home"></i></span> -->
      <span>{{ $Lang['charts'] ?? '' }}</span>
    </a>
  </li>
  @endif
  @if(($Detail['host_data']['domainstatus'] ?? null) == 'Active' && (($Detail['host_data']['allow_upgrade_config'] ?? null) ||
  ($Detail['host_data']['allow_upgrade_product'] ?? null)))
  <li class="nav-item">
    <a class="nav-link {{ (!(($Detail['dcim'] ?? null) && ($Detail['dcim']['auth']['traffic'] ?? null) == 'on')) ? ('active') : '' }}" data-toggle="tab"
      href="#profile1" role="tab">
      <!-- <span class="d-block d-sm-none"><i class="far fa-user"></i></span> -->
      <span>{{ $Lang['upgrade_downgrade'] ?? '' }}</span>
    </a>
  </li>
  @endif
  @if(($Detail['download_data'] ?? null))
  <li class="nav-item">
    <a class="nav-link {{ (!(($Detail['host_data']['domainstatus'] ?? null) == 'Active' && ($Detail['dcim'] ?? null) && ($Detail['dcim']['auth']['traffic'] ?? null) == 'on') && !(($Detail['host_data']['domainstatus'] ?? null) == 'Active' && (($Detail['host_data']['allow_upgrade_config'] ?? null) ||
    ($Detail['host_data']['allow_upgrade_product'] ?? null)))) ? ('active') : '' }}" data-toggle="tab" href="#messages1" role="tab">
      <!-- <span class="d-block d-sm-none"><i class="far fa-envelope"></i></span> -->
      <span>{{ $Lang['file_download'] ?? '' }}</span>
    </a>
  </li>
  @endif
  @if(($Detail['host_data']['show_traffic_usage'] ?? null))
  <li class="nav-item" id="usedLi">
    <a class="nav-link {{ (!(($Detail['host_data']['domainstatus'] ?? null) == 'Active' && ($Detail['dcim'] ?? null) && ($Detail['dcim']['auth']['traffic'] ?? null) == 'on') && !(($Detail['host_data']['domainstatus'] ?? null) == 'Active' && (($Detail['host_data']['allow_upgrade_config'] ?? null) ||
    ($Detail['host_data']['allow_upgrade_product'] ?? null))) && !($Detail['download_data'] ?? null)) ? ('active') : '' }}" data-toggle="tab"
      href="#dosage" role="tab">
      <!-- <span class="d-block d-sm-none"><i class="far fa-envelope"></i></span> -->
      <span>{{ $Lang['consumption'] ?? '' }}</span>
    </a>
  </li>
  @endif
  <li class="nav-item">
    <a class="nav-link {{ (!(($Detail['host_data']['domainstatus'] ?? null) == 'Active' && ($Detail['dcim'] ?? null) && ($Detail['dcim']['auth']['traffic'] ?? null) == 'on') && !(($Detail['host_data']['domainstatus'] ?? null) == 'Active' && (($Detail['host_data']['allow_upgrade_config'] ?? null) ||
    ($Detail['host_data']['allow_upgrade_product'] ?? null))) && !($Detail['download_data'] ?? null) && !($Detail['host_data']['show_traffic_usage'] ?? null)) ? ('active') : '' }}"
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
