@include('theme::partials.servicedetail.config')
@use('App\Services\Theme\ThemeOutput', 'Theme')

@include('theme::includes.modal')
@include('theme::includes.pop')
<div class="container-fluid">
  <div class="row">
<div class="col-sm-12">
  <div class="card">
<div class="card-body">
  <div class="row">
<div class="col-lg-3 mb-1">
  <div class="p-5 bg-primary rounded text-white d-flex flex-column
justify-content-center align-items-center">
<h1 class="text-white">{{ $Detail['host_data']['productname'] ?? '' }}</h1>
<p class="mb-4">{{ $Detail['host_data']['domain'] ?? '' }}</p>
<p>
  <!-- 备注 -->
  <span class="text-white-50">{{ $Lang['remarks_infors'] ?? '' }}： {{ (($Detail['host_data']['remark'] ?? null)) ? (($Detail['host_data']['remark'] ?? null)) : ('-') }}</span>
  <span class="bx bx-edit-alt pointer ml-2" data-toggle="modal" data-target="#modifyRemarkModal"></span>
</p>
<span class="badge badge-pill py-1 status-{{ strtolower((string)($Detail['host_data']['domainstatus'] ?? null)) }}  mb-3">
  {{ $Detail['host_data']['domainstatus_desc'] ?? '' }}</span>
  </div>
</div>
<div class="col-lg-9 mb-1">
  <div class="d-flex justify-content-between">
<div class="table-responsive" style="min-height: auto;">
  <table class="table mb-0 table-bordered">
<tbody>
  <tr>
<th scope="row">{{ $Lang['price'] ?? '' }}</th>
<td>
  {{ $Detail['host_data']['firstpaymentamount_desc'] ?? '' }}  <span
class="ml-2 badge {{ $Detail['host_data']['format_nextduedate']['class'] ?? '' }}">{{ (($Detail['host_data']['format_nextduedate']['msg'] ?? null) == '不到期') ? ('  ') : (' ') . (($Detail['host_data']['format_nextduedate']['msg'] ?? null)) . (' ') }}</span>
</td>
  </tr>
  <tr>
<th scope="row">{{ $Lang['subscription_date'] ?? '' }}</th>
<td>{{ date("Y-m-d H:i", is_numeric(($Detail['host_data']['regdate'] ?? null)) ? (int)($Detail['host_data']['regdate'] ?? null) : (int)strtotime((string)($Detail['host_data']['regdate'] ?? null))) }}</td>
  </tr>
  <tr>
<th scope="row">{{ $Lang['payment_cycle'] ?? '' }}</th>
<td>{{ $Detail['host_data']['billingcycle_desc'] ?? '' }}</td>
  </tr>
  <tr>
<th scope="row">{{ $Lang['due_date'] ?? '' }}</th>
@if(($Detail['host_data']['billingcycle'] ?? null) == 'free' || ($Detail['host_data']['billingcycle'] ?? null) == 'onetime')
<td>
  @if(($Detail['host_data']['billingcycle_desc'] ?? null) == '一次性' || ($Detail['host_data']['billingcycle_desc'] ?? null) == '免费')
-
  @else
{{ $Detail['host_data']['format_nextduedate']['msg'] ?? '' }}  @endif
</td>
@else
<td>{{ date("Y-m-d H:i", is_numeric(($Detail['host_data']['nextduedate'] ?? null)) ? (int)($Detail['host_data']['nextduedate'] ?? null) : (int)strtotime((string)($Detail['host_data']['nextduedate'] ?? null))) }}</td>
@endif
  </tr>
  <tr>
<th scope="row">{{ $Lang['automatic_balance_renewal'] ?? '' }}</th>
<td>
  <div class="custom-control custom-switch custom-switch-md mb-3" dir="ltr">
  <input type="checkbox" {{ (($Detail['host_data']['billingcycle_desc'] ?? null) == '一次性' || ($Detail['host_data']['billingcycle_desc'] ?? null) == '免费') ? (' disabled ') : '' }} class="custom-control-input" id="automaticRenewal"
  onchange="automaticRenewal('{!! Theme::jsFragment(($themeQuery['id'] ?? null)) !!}')" {{ (($Detail['host_data']['initiative_renew'] ?? null)
  !=0) ? ('checked ') : '' }}> <label class="custom-control-label" for="automaticRenewal"></label>
  </div>
</td>
  </tr>
</tbody>
  </table>

</div>

  </div>


  <div class="zddldl">

<button type="button" class="btn btn-primary" id="logininfo">
  {{ $Lang['login_information'] ?? '' }}
  <i class="mdi mdi-chevron-down"></i>
</button>

@if(($Detail['host_data']['billingcycle'] ?? null) != 'free' && ($Detail['host_data']['billingcycle'] ?? null) != 'onetime' &&
(($Detail['host_data']['domainstatus'] ?? null) == 'Active' || ($Detail['host_data']['domainstatus'] ?? null) == 'Suspended'))
<button type="button" class="btn btn-primary waves-effect waves-light" id="renew"
  onclick="renew($(this), '{!! Theme::jsFragment(($themeQuery['id'] ?? null)) !!}')">{{ $Lang['renew'] ?? '' }}</button>
@endif
@if(($Detail['host_data']['domainstatus'] ?? null) == 'Active' && ($Detail['host_data']['cancel_control'] ?? null))
<span>
  @if(($Cancel['host_cancel'] ?? null))
  <button class="btn btn-danger" id="cancelStopBtn"
onclick="cancelStop('{!! Theme::jsFragment(($Cancel['host_cancel']['type'] ?? null)) !!}', '{!! Theme::jsFragment(($themeQuery['id'] ?? null)) !!}')">{{ $Lang['stop_when_due'] ?? '' }}</button>
  @else
  <button class="btn btn-primary" data-toggle="modal"
data-target=".cancelrequire">{{ $Lang['out_service'] ?? '' }}</button>
  @endif
</span>
@endif
<!--  20210331 增加产品转移hook输出按钮template_after_servicedetail_suspended.3-->
@foreach(hook('template_after_servicedetail_suspended',['hostid'=>$Detail['host_data']['id']]) as $item)
<div class="btn-group ml-0 mr-2">
  <span>
  {!! \App\Services\Theme\ThemeOutput::installedPluginHtml($item) !!}  </span>
</div>
  @endforeach
<!-- 结束 -->

@if(($Detail['module_button']['control'] ?? null))

<div class="btn-group">

  <button type="button" class="btn btn-primary dropdown-toggle" data-toggle="dropdown"
aria-haspopup="true" aria-expanded="false">{{ $Lang['control'] ?? '' }} <i
  class="mdi mdi-chevron-down"></i></button>

  <div class="dropdown-menu">

@foreach(($Detail['module_button']['control'] ?? []) as $item)

<a class="dropdown-item service_module_button" href="javascript:void(0);"
  onclick="service_module_button($(this), '{!! Theme::jsFragment(($themeQuery['id'] ?? null)) !!}', '{!! Theme::jsFragment(($Detail['host_data']['type'] ?? null)) !!}')"
  data-func="{{ $item['func'] ?? '' }}" data-type="{{ $item['type'] ?? '' }}"
  data-desc="{{ (($item['desc'] ?? null) ?: ($item['name'] ?? null) ?? null) }}">{{ $item['name'] ?? '' }}</a>

@endforeach

  </div>

</div>
@endif
@if(($Detail['module_button']['console'] ?? null))

<div class="btn-group">
  @if(count((array) ($Detail['module_button']['console'] ?? null)) == 1)
  @foreach(($Detail['module_button']['console'] ?? []) as $item)
  <a class="btn btn-primary service_module_button d-flex align-items-center" href="javascript:void(0);"
onclick="service_module_button($(this), '{!! Theme::jsFragment(($themeQuery['id'] ?? null)) !!}', '{!! Theme::jsFragment(($Detail['host_data']['type'] ?? null)) !!}')"
data-func="{{ $item['func'] ?? '' }}" data-type="{{ $item['type'] ?? '' }}" data-desc="">{{ $item['name'] ?? '' }}</a>
  @endforeach
  @else
  <button type="button" class="btn btn-primary dropdown-toggle" data-toggle="dropdown"
aria-haspopup="true" aria-expanded="false">{{ $Lang['console'] ?? '' }} <i
  class="mdi mdi-chevron-down"></i></button>

  <div class="dropdown-menu">

@foreach(($Detail['module_button']['console'] ?? []) as $item)

<a class="dropdown-item service_module_button" href="javascript:void(0);"
  onclick="service_module_button($(this), '{!! Theme::jsFragment(($themeQuery['id'] ?? null)) !!}', '{!! Theme::jsFragment(($Detail['host_data']['type'] ?? null)) !!}')"
  data-func="{{ $item['func'] ?? '' }}" data-type="{{ $item['type'] ?? '' }}" data-desc="">{{ $item['name'] ?? '' }}</a>

@endforeach

  </div>
  @endif
</div>
@endif

  </div>
</div>

  </div>
</div>
  </div>
</div>
<div class="col-sm-12">
  <div class="card">
<div class="card-body">
  <ul class="nav nav-tabs nav-tabs-custom" role="tablist">
@foreach(($Detail['module_client_area'] ?? []) as $key=>$item)

<li class="nav-item">

  <a class="nav-link {{ ($key==0) ? ('active') : '' }}" data-toggle="tab"
href="#module_client_area_{{ $item['key'] ?? '' }}" role="tab">
<span>{{ $item['name'] ?? '' }}</span>

  </a>

</li>
@endforeach

@if(($Detail['config_options'] ?? null))
<li class="nav-item">
  <a class="nav-link {{ (!($Detail['module_client_area'] ?? null)) ? ('active') : '' }}" data-toggle="tab" href="#profile1"
role="tab">
<span>{{ $Lang['configuration_option'] ?? '' }}</span>
  </a>
</li>
@endif

@if(($Detail['host_data']['allow_upgrade_config'] ?? null) || ($Detail['host_data']['allow_upgrade_product'] ?? null))
<li class="nav-item">
  <a class="nav-link {{ (!($Detail['module_client_area'] ?? null) && !($Detail['config_options'] ?? null)) ? ('active') : '' }}"
data-toggle="tab" href="#downgrade" role="tab">
<span>{{ $Lang['upgrade_downgrade'] ?? '' }}</span>
  </a>
</li>
@endif

<li class="nav-item">
  <a class="nav-link {{ (!($Detail['module_client_area'] ?? null) && !($Detail['config_options'] ?? null) && !($Detail['host_data']['allow_upgrade_config'] ?? null) && !($Detail['host_data']['allow_upgrade_product'] ?? null)) ? ('active') : '' }}"
data-toggle="tab" href="#finance" role="tab">
<span>{{ $Lang['financial_information'] ?? '' }}</span>
  </a>
</li>
@if(($Detail['download_data'] ?? null))
<li class="nav-item">
  <a class="nav-link" data-toggle="tab" href="#download" role="tab">
<span>{{ $Lang['file_download'] ?? '' }}</span>
  </a>
</li>
@endif
<li class="nav-item">
  <a class="nav-link" data-toggle="tab" href="#settings1" role="tab">
<span>{{ $Lang['journal'] ?? '' }}</span>
  </a>
</li>

  </ul>

  <!-- Tab panes -->
  <div class="tab-content p-3 text-muted">
@if(($Detail['config_options'] ?? null))
<div class="tab-pane  {{ (!($Detail['module_client_area'] ?? null)) ? ('active') : '' }}" id="profile1" role="tabpanel">
  <div class="row">
@foreach(($Detail['config_options'] ?? []) as $item)
<div class="col-md-2 mb-2">
  <div class="bg-light">
<div class="card-body">
  <p>{{ $item['name'] ?? '' }}</p>
  <span>{{ $item['sub_name'] ?? '' }}</span>
</div>
  </div>
</div>
@endforeach
@foreach(($Detail['custom_field_data'] ?? []) as $item)
@if(($item['showdetail'] ?? null) == 1)
<div class="col-md-2 mb-2">
  <div class="bg-light">
<div class="card-body">
  <p>{{ $item['fieldname'] ?? '' }}</p>
  <span>{{ $item['value'] ?? '' }}</span>
</div>
  </div>
</div>
@endif
@endforeach

  </div>
</div>
@endif
<div class="tab-pane {{ (!($Detail['module_client_area'] ?? null) && !($Detail['config_options'] ?? null) && !($Detail['host_data']['allow_upgrade_config'] ?? null) && !($Detail['host_data']['allow_upgrade_product'] ?? null)) ? ('active') : '' }}" id="finance" role="tabpanel">

</div>
<div class="tab-pane" id="settings1" role="tabpanel">

</div>
@if(($Detail['download_data'] ?? null))
<div class="tab-pane" id="download" role="tabpanel">
  @include('theme::servicedetail.servicedetail-download')
</div>
@endif
@if(($Detail['host_data']['allow_upgrade_config'] ?? null) || ($Detail['host_data']['allow_upgrade_product'] ?? null))
<div class="tab-pane" id="downgrade" role="tabpanel">
  <div class="container-fluid">
@if(($Detail['host_data']['allow_upgrade_product'] ?? null))
<div class="row mb-3">
  <div class="col-12">
<div class="bg-light  rounded card-body">
  <div class="row">
<div class="col-md-3">

  <h5>{{ $Lang['upgrade_downgrade'] ?? '' }}</h5>
</div>
<div class="col-md-6">
  <span>{{ $Lang['upgrade_downgrade_two'] ?? '' }}</span>
</div>
<div class="col-md-3">
  <button type="button" class="btn btn-primary waves-effect waves-light float-right"
id="upgradeProductBtn"
onclick="upgradeProduct($(this), '{!! Theme::jsFragment(($themeQuery['id'] ?? null)) !!}')">{{ $Lang['upgrade_downgrade'] ?? '' }}</button>
</div>
  </div>
</div>
  </div>
</div>
@endif
@if(($Detail['host_data']['allow_upgrade_config'] ?? null))
<div class="row mb-3">
  <div class="col-12">
<div class="bg-light  rounded card-body">
  <div class="row">
<div class="col-md-3">
  <h5>{{ $Lang['upgrade_downgrade_options'] ?? '' }}</h5>
</div>
<div class="col-md-6">
  <span>{{ $Lang['upgrade_downgrade_description'] ?? '' }}</span>
</div>
<div class="col-md-3">
  <button type="button" class="btn btn-primary waves-effect waves-light float-right"
id="upgradeConfigBtn"
onclick="upgradeConfig($(this), '{!! Theme::jsFragment(($themeQuery['id'] ?? null)) !!}')">{{ $Lang['upgrade_downgrade_options'] ?? '' }}</button>
</div>
  </div>
</div>
  </div>
</div>
@endif
  </div>
</div>
@endif
@foreach(($Detail['module_client_area'] ?? []) as $key=>$item)

<div class="tab-pane {{ ($key==0) ? ('active') : '' }}" role="tabpanel"
  id="module_client_area_{{ $item['key'] ?? '' }}">

  <div class="width:100%" data-service-detail-module="{{ $item['key'] ?? '' }}" data-service-detail-module-uncached>
@once
    @include('theme::partials.servicedetail.script', ['script' => 'module-tabs'])
@endonce
  </div>

  <!-- <iframe src="/provision/custom/content?id={{ $themeQuery['id'] ?? '' }}&key={{ $item['key'] ?? '' }}"
onload="this.height=$($('.main-content .card-body')[1]).height()-72" frameborder="0"
width="100%"></iframe> -->

</div>

@endforeach
  </div>
</div>
  </div>
</div>
  </div>
  <div class="deactivateDia" style="display: none;">
<form>
  <input type="hidden" value="{{ $Token ?? '' }}" />
  <input type="hidden" name="id" value="{{ $themeQuery['id'] ?? '' }}" />
  <div class="form-group row mb-4">
<label class="col-sm-3 col-form-label text-right">{{ $Lang['cancellation_time'] ?? '' }}</label>
<div class="col-sm-8">
  <select class="form-control" class="second_type" name="type">
<option value="Immediate">{{ $Lang['remarks_infors'] ?? '' }}立即</option>
<option value="Endofbilling" selected>{{ $Lang['billing_cycle'] ?? '' }}</option>
  </select>
</div>
  </div>
  <div class="form-group row mb-0">
<label class="col-sm-3 col-form-label text-right">{{ $Lang['cancelreason'] ?? '' }}</label>
<div class="col-sm-8">
  <div class="input-group">
<select class="form-control" class="second_type" name="reason">
  @foreach(($Detail['cancelist'] ?? []) as $item)
  <option value="{{ $item['reason'] ?? '' }}">{{ $item['reason'] ?? '' }}</option>
  @endforeach
</select>
  </div>
</div>
</form>
  </div>
</div>

@include('theme::includes.cancelrequire')
<script src="@themeAsset('assets/legacy-default/libs/clipboard/clipboard.min.js')"></script>
@include('theme::partials.servicedetail.script', ['script' => 'general-controls'])
@include('theme::partials.servicedetail.script', ['script' => 'tables'])
@include('theme::partials.servicedetail.login-information', ['loginPanel' => 'general'])
@include('theme::partials.servicedetail.script', ['script' => 'login'])