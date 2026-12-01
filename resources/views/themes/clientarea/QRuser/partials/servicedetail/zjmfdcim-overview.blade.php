@use('App\Services\Theme\ThemeOutput', 'Theme')

<div class="container-fluid">
  <div class="row mb-4">

<div class="col-12">
  <div class="row align-items-center server_header_box">
<div class="mr-3 power_box">
  <div class="text-white d-flex">
<!-- 电源状态 -->
@include('theme::partials.servicedetail.power-status')
<div>
  <section class="d-flex align-items-center mb-2">
<h4 class="text-white mb-0 font-weight-bold">{{ $Detail['host_data']['productname'] ?? '' }}</h4>
<span class="badge badge-pill ml-2 py-1 status-{{ strtolower((string)($Detail['host_data']['domainstatus'] ?? null)) }}"
  style="position: relative;">
  <div class="xf-bg">
<div class="xf-bg-text"><span style="color: #e31519;">暂停原因：</span>{{ (($Detail['host_data']['suspendreason'] ?? null)
  ?: ($Detail['host_data']['suspendreason_type'] ?? null) ?? null) }}</div>
<font class="sj"></font>
  </div>
  {{ $Detail['host_data']['domainstatus_desc'] ?? '' }}</span>
  </section>
  <section>
<span>{{ $Detail['host_data']['domain'] ?? '' }}</span>
<span class="cancelBtn" id="cancelDcimTask" style="display:none;"
  onclick="cancelDcimTask('{!! Theme::jsFragment(($themeQuery['id'] ?? null)) !!}')">{{ $Lang['cancel_task'] ?? '' }}</span>
  </section>
</div>
  </div>
</div>
<div class="pl-4 mr-3 box_left_wrap osbox">
  <span class="text-white-50 fs-12">{{ $Lang['operating_system'] ?? '' }}</span>
  @if(($Detail['host_data']['domainstatus'] ?? null)=="Active")
  <span class="ml-0">
<button type="button" class="dcim_service_module_button left_wrap_btn fs-12 restall-btn"
  data-func="reinstall" data-type="default"
  onclick="dcim_service_module_button($(this), '{!! Theme::jsFragment(($themeQuery['id'] ?? null)) !!}')">{{ $Lang['reinstall_system'] ?? '' }}</button>
  </span>
  @endif
  <h5 class="mt-2 font-weight-bold text-white">{{ $Detail['host_data']['os'] ?? '' }}</h5>
</div>

@foreach(($Detail['config_options'] ?? []) as $item)

@if(($item['option_type'] ?? null) == '6'||($item['option_type'] ?? null) == '8')

<div class="pl-4 mr-3 box_left_wrap">
  <span class="text-white-50 fs-12">{{ $item['name'] ?? '' }}</span>
  <h5 class="mt-2 font-weight-bold text-white">{{ $item['sub_name'] ?? '' }}</h5>
</div>

@endif

@endforeach

<div class="pl-4 mr-3 box_left_wrap">

  <span class="text-white-50 fs-12">{{ $Lang['ip_address'] ?? '' }}</span>

  <h5 class="mt-2 font-weight-bold text-white">

<span>
  @if(($Detail['host_data']['dedicatedip'] ?? null))
  @if(($Detail['host_data']['assignedips'] ?? null))

  <span id="copyIPContent" class="pointer">{{ $Detail['host_data']['dedicatedip'] ?? '' }}({{ (is_countable(($Detail['host_data']['assignedips'] ?? null)) ? count(($Detail['host_data']['assignedips'] ?? null)) : count((array)($Detail['host_data']['assignedips'] ?? null))) }})</span>
  @else
  <span id="copyOneIp" class="pointer copyOneIp">{{ $Detail['host_data']['dedicatedip'] ?? '' }}</span>
  @endif

  @else
  -
  @endif
</span>



  </h5>


</div>


<div class="d-flex justify-content-end flex-shrink-1 flex-grow-1">


  @if(($Detail['host_data']['type'] ?? null) == "dcim" && ($Detail['dcim']['auth'] ?? null) && ($Detail['host_data']['domainstatus'] ?? null)=="Active")
  <div class="btn-group ml-2 mr-2 mt-2">
<button type="button" class="btn btn-primary dropdown-toggle custom-button" data-toggle="dropdown"
  aria-haspopup="true" aria-expanded="false">{{ $Lang['control'] ?? '' }} <i class="mdi mdi-chevron-down"></i></button>
<div class="dropdown-menu">
  @if(($Detail['dcim']['auth']['on'] ?? null) == 'on')
  <a class="dropdown-item dcim_service_module_button" href="javascript:void(0);"
onclick="dcim_service_module_button($(this), '{!! Theme::jsFragment(($themeQuery['id'] ?? null)) !!}')" data-func="on"
data-des="{{ $Lang['confirm_turn_on'] ?? '' }}">{{ $Lang['batch_operation'] ?? '' }}</a>
  @endif
  @if(($Detail['dcim']['auth']['off'] ?? null) == 'on')
  <a class="dropdown-item dcim_service_module_button" href="javascript:void(0);"
onclick="dcim_service_module_button($(this), '{!! Theme::jsFragment(($themeQuery['id'] ?? null)) !!}')" data-func="off"
data-des="{{ $Lang['confirm_turn_off'] ?? '' }}">{{ $Lang['shut_down'] ?? '' }}</a>
  @endif
  @if(($Detail['dcim']['auth']['reboot'] ?? null) == 'on')
  <a class="dropdown-item dcim_service_module_button" href="javascript:void(0);"
onclick="dcim_service_module_button($(this), '{!! Theme::jsFragment(($themeQuery['id'] ?? null)) !!}')" data-func="reboot"
data-des="{{ $Lang['confirm_turn_restart'] ?? '' }}">{{ $Lang['restart'] ?? '' }}</a>
  @endif
  @if(($Detail['dcim']['auth']['bmc'] ?? null) == 'on')
  <a class="dropdown-item dcim_service_module_button" href="javascript:void(0);"
onclick="dcim_service_module_button($(this), '{!! Theme::jsFragment(($themeQuery['id'] ?? null)) !!}')" data-func="bmc"
data-des="{{ $Lang['confirm_turn_mbc'] ?? '' }}">{{ $Lang['reset_bmc'] ?? '' }}</a>
  @endif

  @if(($Detail['dcim']['auth']['rescue'] ?? null) == 'on')
  <a class="dropdown-item dcim_service_module_button" href="javascript:void(0);"
onclick="dcim_service_module_button($(this), '{!! Theme::jsFragment(($themeQuery['id'] ?? null)) !!}')"
data-func="rescue">{{ $Lang['rescue_system'] ?? '' }}</a>
  @endif
</div>
  </div>
  <div class="btn-group ml-2 mr-2 mt-2">
<button type="button" class="btn btn-primary dropdown-toggle custom-button" data-toggle="dropdown"
  aria-haspopup="true" aria-expanded="false">{{ $Lang['console'] ?? '' }} <i class="mdi mdi-chevron-down"></i></button>
<div class="dropdown-menu">
  @if(($Detail['dcim']['auth']['kvm'] ?? null) == 'on')
  <a class="dropdown-item dcim_service_module_button" href="javascript:void(0);"
onclick="dcim_service_module_button($(this), '{!! Theme::jsFragment(($themeQuery['id'] ?? null)) !!}')" data-func="kvm">kvm</a>
  @endif
  @if(($Detail['dcim']['auth']['ikvm'] ?? null) == 'on')
  <a class="dropdown-item dcim_service_module_button" href="javascript:void(0);"
onclick="dcim_service_module_button($(this), '{!! Theme::jsFragment(($themeQuery['id'] ?? null)) !!}')" data-func="ikvm">ikvm</a>
  @endif
  @if(($Detail['dcim']['auth']['novnc'] ?? null) == 'on')
  <a class="dropdown-item dcim_service_module_button" href="javascript:void(0);"
onclick="dcim_service_module_button($(this), '{!! Theme::jsFragment(($themeQuery['id'] ?? null)) !!}');" data-func="vnc">vnc</a>
  @endif
</div>
  </div>

  @elseif(($Detail['module_button']['control'] ?? null))

  <div class="btn-group ml-2 mr-2 mt-2">

<button type="button" class="btn btn-primary dropdown-toggle custom-button" data-toggle="dropdown"
  aria-haspopup="true" aria-expanded="false">{{ $Lang['control'] ?? '' }} <i class="mdi mdi-chevron-down"></i></button>

<div class="dropdown-menu">

  @foreach(($Detail['module_button']['control'] ?? []) as $item)

  @if(($item['func'] ?? null) != 'crack_pass' && ($item['func'] ?? null) != 'reinstall')

  <a class="dropdown-item service_module_button" href="javascript:void(0);"
onclick="service_module_button($(this), '{!! Theme::jsFragment(($themeQuery['id'] ?? null)) !!}', '{!! Theme::jsFragment(($Detail['host_data']['type'] ?? null)) !!}')"
data-func="{{ $item['func'] ?? '' }}" data-type="{{ $item['type'] ?? '' }}"
data-desc="{{ (($item['desc'] ?? null) ?: ($item['name'] ?? null) ?? null) }}">{{ $item['name'] ?? '' }}</a>

  @endif

  @endforeach

</div>

  </div>

  @if(($Detail['module_button']['console'] ?? null))

  <div class="btn-group ml-2 mr-2 mt-2">
@if(count((array) ($Detail['module_button']['console'] ?? null)) == 1)
@foreach(($Detail['module_button']['console'] ?? []) as $item)
<a class="btn btn-primary service_module_button d-flex align-items-center" href="javascript:void(0);"
  onclick="service_module_button($(this), '{!! Theme::jsFragment(($themeQuery['id'] ?? null)) !!}', '{!! Theme::jsFragment(($Detail['host_data']['type'] ?? null)) !!}')"
  data-func="{{ $item['func'] ?? '' }}" data-type="{{ $item['type'] ?? '' }}" data-desc="">{{ $item['name'] ?? '' }}</a>
@endforeach
@else
<button type="button" class="btn btn-primary dropdown-toggle custom-button" data-toggle="dropdown"
  aria-haspopup="true" aria-expanded="false">{{ $Lang['console'] ?? '' }} <i class="mdi mdi-chevron-down"></i></button>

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

  @endif



  <!--  20210331 增加产品转移hook输出按钮template_after_servicedetail_suspended.4-->
  @foreach(hook('template_after_servicedetail_suspended',['hostid'=>$Detail['host_data']['id']]) as $item)
  <div class="btn-group ml-2 mr-2 mt-2">
<span>
  {!! \App\Services\Theme\ThemeOutput::installedPluginHtml($item) !!}</span>
  </div>
  @endforeach
  <!-- 结束 -->
</div>

  </div>

</div>

  </div>
  <div class="row">
<div class="col-md-3">
  <div class="card">
<div class="card-body">


  <!-- 登录信息start -->
  <div class="row">
@if(($Detail['host_data']['domainstatus'] ?? null) == 'Active')
<div class="col-12 mb-2">
  <div class="bg-light card-body bg-gray">
<p class="text-gray">
  {{ $Lang['login_information'] ?? '' }}  <i class="bx bx-user login-info-icon"></i>
</p>
<p class="mb-0">{{ $Lang['user_name'] ?? '' }}：{{ $Detail['host_data']['username'] ?? '' }}</p>
<p class="mb-0">{{ $Lang['password'] ?? '' }}：

  @if(($Detail['host_data']['password'] ?? null) == '')
  <span class="text-black btnCopyPwd pointer dc">-</span>
  @else
  <span data-toggle="popover" data-placement="top" data-trigger="hover" data-content="复制"
id="copyPwdContent" class="text-black btnCopyPwd pointer dc">{{ $Detail['host_data']['password'] ?? '' }}</span>
  @endif


  @if(($Detail['host_data']['domainstatus'] ?? null)=="Active")
  <span>
<button type="button"
  class="btn btn-primary btn-sm waves-effect waves-light dcim_service_module_button fr rsb"
  onclick="dcim_service_module_button($(this), '{!! Theme::jsFragment(($themeQuery['id'] ?? null)) !!}')" data-func="crack_pass"
  data-type="default">{{ $Lang['crack_password'] ?? '' }}</button>
  </span>
  @endif
</p>
<p class="mb-0">{{ $Lang['port'] ?? '' }}：{{ (($Detail['host_data']['port'] ?? null) ==
  '0') ? (($Lang['defaults'] ?? null)) : (($Detail['host_data']['port'] ?? null)) }}</p>

  </div>
</div>
@endif
@if(($temp_custom_field_data = array_column($Detail['custom_field_data'] ?? [], 'value', 'fieldname')) &&
(isset($temp_custom_field_data['panel_address']) || isset($temp_custom_field_data['面板管理地址']) ||
isset($temp_custom_field_data['panel_passwd']) || isset($temp_custom_field_data['面板管理密码'])))
<div class="col-12 mb-2">
  <div class="bg-light card-body bg-gray">
<p class="text-gray">
  {{ $Lang['panel_manage_info'] ?? '' }}  <i class="bx bx-receipt dc"></i>
</p>
@if(isset($temp_custom_field_data['panel_address']) || isset($temp_custom_field_data['面板管理地址']))
<p class="mb-0">{{ $Lang['panel_manage_address'] ?? '' }}：{{ (($temp_custom_field_data['panel_address'] ?? null) ??
  ($temp_custom_field_data['面板管理地址'] ?? null) ?? null) }}</p>
@endif
@if(isset($temp_custom_field_data['panel_passwd']) || isset($temp_custom_field_data['面板管理密码']))

<span data-toggle="popover" data-placement="top" data-trigger="hover" data-content="复制" id="panelPasswd"
  class="btnCopyPanelPasswd dc pointer">{{ (($temp_custom_field_data['panel_passwd'] ?? null) ??
  (($temp_custom_field_data['面板管理密码'] ?? null) ?:'--') ?? null) }}</span>

</p>
@endif
  </div>
</div>
@endif
  </div>
  <!-- 登录信息end -->

  <!-- 流量 -->
  @if((($Detail['host_data']['domainstatus'] ?? null) == 'Active' || (($Detail['host_data']['domainstatus'] ?? null) == 'Suspended' && ($Detail['host_data']['suspendreason_type'] ?? null) == 'flow')) && ($Detail['host_data']['bwlimit'] ?? null) > 0)

  <div class="mt-4 mb-3">
<i class="bx bx-circle" style="color:#f0ad4e"></i> {{ $Lang['used_flow'] ?? '' }}：<span id="usedFlowSpan">-</span>
<i class="bx bx-circle" style="color:#34c38f"></i> {{ $Lang['residual_flow'] ?? '' }}：<span id="remainingFlow">-</span>
  </div>
  <div class="mb-4 ll-flex">
<div class="progress w-75">
  <div class="progress-bar progress-bar-striped bg-success" id="totalProgress" role="progressbar"
style="width: 100%" aria-valuenow="100" aria-valuemin="0" aria-valuemax="100">100%
  </div>
</div>
<button type="button" class="btn btn-success btn-sm waves-effect waves-light rsb" id="orderFlowBtn"
  onclick="orderFlow($(this), '{!! Theme::jsFragment(($themeQuery['id'] ?? null)) !!}')">{{ $Lang['order_flow'] ?? '' }}</button>
  </div>
  @endif
  <!-- 流量end -->
  <!-- 订购价格start -->
  <div class="row">

<div class="col-12 mb-2">
  <div class="bg-light card-body bg-gray pre-money-box">
<p class="text-gray">
  {{ $Lang['first_order_price'] ?? '' }}  <span class="fr">{{ (($Detail['host_data']['billingcycle'] ?? null) == 'free' || ($Detail['host_data']['billingcycle'] ?? null) ==
'onetime') ? ('  ') : (($Detail['host_data']['format_nextduedate']['msg'] ?? null)) }}</span>
</p>
<section class="d-flex align-items-center">
  <h3 class="mb-0 mr-2 dc">
{{ (($Detail['host_data']['firstpaymentamount_desc'] ?? null)?($Detail['host_data']['firstpaymentamount_desc'] ?? null):'-' ?? null) }}</h3>


</section>

<section class="d-flex align-items-center flex-wrap">
  @if(($Detail['host_data']['billingcycle'] ?? null) != 'free' && ($Detail['host_data']['billingcycle'] ?? null) != 'onetime' &&
  ($Detail['host_data']['status'] ?? null) == 'Paid')
  <span>{{ $Lang['automatic_balance_renewal'] ?? '' }}</span>
  <div class="custom-control custom-switch custom-switch-md mb-4 ml-2" dir="ltr">
<input type="checkbox" class="custom-control-input" id="automaticRenewal"
  onchange="automaticRenewal('{!! Theme::jsFragment(($themeQuery['id'] ?? null)) !!}')" @if(($Detail['host_data']['initiative_renew'] ?? null) !=0)checked
  @endif> <label class="custom-control-label" for="automaticRenewal"></label>
  </div>
  @endif
  @if(($Detail['host_data']['billingcycle'] ?? null) != 'free' && ($Detail['host_data']['billingcycle'] ?? null) != 'onetime' &&
  (($Detail['host_data']['domainstatus'] ?? null) == 'Active' || ($Detail['host_data']['domainstatus'] ?? null) == 'Suspended'))
  @if(($Detail['host_data']['status'] ?? null) == 'Paid')
  <button type="button" class="btn btn-success btn-sm waves-effect waves-light rsb" id="renew"
onclick="renew($(this), '{!! Theme::jsFragment(($themeQuery['id'] ?? null)) !!}')">{{ $Lang['renew'] ?? '' }}</button>
  @endif
  @if(($Detail['host_data']['status'] ?? null) == 'Unpaid')
  <a href="viewbilling?id={{ $Detail['host_data']['invoice_id'] ?? '' }}">
<button type="button" class="btn btn-success btn-sm waves-effect waves-light rsb"
  id="renewpay">{{ $Lang['renew'] ?? '' }}</button>
  </a>
  @endif
  @endif

  @if(($Detail['host_data']['domainstatus'] ?? null) == 'Active' && ($Detail['host_data']['cancel_control'] ?? null))
  @if(($Cancel['host_cancel'] ?? null))

  <button class="btn btn-primary btn-sm rsb ml-2" id="cancelStopBtn" data-container="body"
data-toggle="popover" data-placement="top" data-trigger="hover"
data-content="将于{{{ date('Y-m-d', is_numeric(($Detail['host_data']['deletedate'] ?? null)) ? (int)($Detail['host_data']['deletedate'] ?? null) : (int)strtotime((string)($Detail['host_data']['deletedate'] ?? null))) }}}自动删除"
onclick="cancelStop('{!! Theme::jsFragment(($Cancel['host_cancel']['type'] ?? null)) !!}', '{!! Theme::jsFragment(($themeQuery['id'] ?? null)) !!}')">{{ $Lang['cancel_out'] ?? '' }}</button>
  @else
  <button class="btn btn-danger btn-sm rsb ml-2" data-toggle="modal"
data-target=".cancelrequire">{{ $Lang['apply_out'] ?? '' }}</button>
  @endif
  @endif
</section>

<section class="text-gray">
  <p>{{ $Lang['subscription_date'] ?? '' }}：{{ date("Y-m-d H:i", is_numeric(($Detail['host_data']['regdate'] ?? null)) ? (int)($Detail['host_data']['regdate'] ?? null) : (int)strtotime((string)($Detail['host_data']['regdate'] ?? null))) }}</p>
  <p>{{ $Lang['payment_cycle'] ?? '' }}：{{ $Detail['host_data']['billingcycle_desc'] ?? '' }}</p>

  @if(($Detail['host_data']['billingcycle'] ?? null) == 'free' || ($Detail['host_data']['billingcycle'] ?? null) == 'onetime')
  <p>{{ $Lang['due_date'] ?? '' }}：-</p>
  @else
  <p>{{ $Lang['due_date'] ?? '' }}：{{ date("Y-m-d H:i", is_numeric(($Detail['host_data']['nextduedate'] ?? null)) ? (int)($Detail['host_data']['nextduedate'] ?? null) : (int)strtotime((string)($Detail['host_data']['nextduedate'] ?? null))) }}</p>
  @endif
</section>
  </div>
</div>
  </div>
  <!-- 订购价格end -->
@include('theme::partials.servicedetail.dcim-configuration')
data-content="{{ $Lang['remarks_infors'] ?? '' }}：{{ (($Detail['host_data']['remark'] ?? null)?($Detail['host_data']['remark'] ?? null):'-' ?? null) }}"
class="bg-light card-body  bg-gray mg-0 row">
<p class="text-gray col-md-3 plr-0 text-nowrap">{{ $Lang['remarks_infors'] ?? '' }}</p>
<p class="mb-0 col-md-9 plr-0 text-nowrap">{{ (($Detail['host_data']['remark'] ?? null)?($Detail['host_data']['remark'] ?? null):'-' ?? null) }}  <span class="bx bx-edit-alt pointer ml-2" data-toggle="modal" data-target="#modifyRemarkModal"></span>
</p>

  </div>
</div>
  </div>
</div>
  </div>
</div>
<div class="col-md-9">
