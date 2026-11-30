<?php echo \App\Services\Theme\BladeRenderer::GENERATED_PREFIX; ?>
<?php if ($themeAutoInclude ?? false) include \App\Services\Theme\BladeRenderer::compiledLayout('clientarea.header'); ?>

@include('clientarea.includes.modal', ['themeAutoInclude' => false, '__includeAttrs' => []])
@include('clientarea.includes.pop', ['themeAutoInclude' => false, '__includeAttrs' => []])
<div class="container-fluid">
  <div class="row">
<div class="col-sm-12">
  <div class="card">
<div class="card-body">
  <div class="row">
<div class="col-lg-3 mb-1">
  <div class="p-5 bg-primary rounded text-white d-flex flex-column
justify-content-center align-items-center">
<h1 class="text-white">{{ \App\Services\Theme\BladeRenderer::text((($Detail['host_data']['productname'] ?? null) ?? null)) }}</h1>
<p class="mb-4">{{ \App\Services\Theme\BladeRenderer::text((($Detail['host_data']['domain'] ?? null) ?? null)) }}</p>
<p>
  <!-- 备注 -->
  <span class="text-white-50">{{ \App\Services\Theme\BladeRenderer::text((($Lang['remarks_infors'] ?? null) ?? null)) }}： @if(($Detail['host_data']['remark'] ?? null)){{ \App\Services\Theme\BladeRenderer::text((($Detail['host_data']['remark'] ?? null) ?? null)) }}@else-@endif</span>
  <span class="bx bx-edit-alt pointer ml-2" data-toggle="modal" data-target="#modifyRemarkModal"></span>
</p>
<span class="badge badge-pill py-1 status-{{ \App\Services\Theme\BladeRenderer::text(strtolower((string)(($Detail['host_data']['domainstatus'] ?? null) ?? null))) }}  mb-3">
  {{ \App\Services\Theme\BladeRenderer::text((($Detail['host_data']['domainstatus_desc'] ?? null) ?? null)) }}</span>
  </div>
</div>
<div class="col-lg-9 mb-1">
  <div class="d-flex justify-content-between">
<div class="table-responsive" style="min-height: auto;">
  <table class="table mb-0 table-bordered">
<tbody>
  <tr>
<th scope="row">{{ \App\Services\Theme\BladeRenderer::text((($Lang['price'] ?? null) ?? null)) }}</th>
<td>
  {{ \App\Services\Theme\BladeRenderer::text((($Detail['host_data']['firstpaymentamount_desc'] ?? null) ?? null)) }}  <span
class="ml-2 badge {{ \App\Services\Theme\BladeRenderer::text((($Detail['host_data']['format_nextduedate']['class'] ?? null) ?? null)) }}">@if(($Detail['host_data']['format_nextduedate']['msg'] ?? null) == '不到期')  @else {{ \App\Services\Theme\BladeRenderer::text((($Detail['host_data']['format_nextduedate']['msg'] ?? null) ?? null)) }} @endif</span>
</td>
  </tr>
  <tr>
<th scope="row">{{ \App\Services\Theme\BladeRenderer::text((($Lang['subscription_date'] ?? null) ?? null)) }}</th>
<td>{{ \App\Services\Theme\BladeRenderer::text(date("Y-m-d H:i", is_numeric((($Detail['host_data']['regdate'] ?? null) ?? null)) ? (int)(($Detail['host_data']['regdate'] ?? null) ?? null) : (int)strtotime((string)(($Detail['host_data']['regdate'] ?? null) ?? null)))) }}</td>
  </tr>
  <tr>
<th scope="row">{{ \App\Services\Theme\BladeRenderer::text((($Lang['payment_cycle'] ?? null) ?? null)) }}</th>
<td>{{ \App\Services\Theme\BladeRenderer::text((($Detail['host_data']['billingcycle_desc'] ?? null) ?? null)) }}</td>
  </tr>
  <tr>
<th scope="row">{{ \App\Services\Theme\BladeRenderer::text((($Lang['due_date'] ?? null) ?? null)) }}</th>
@if(($Detail['host_data']['billingcycle'] ?? null) == 'free' || ($Detail['host_data']['billingcycle'] ?? null) == 'onetime')
<td>
  @if(($Detail['host_data']['billingcycle_desc'] ?? null) == '一次性' || ($Detail['host_data']['billingcycle_desc'] ?? null) == '免费')
-
  @else
{{ \App\Services\Theme\BladeRenderer::text((($Detail['host_data']['format_nextduedate']['msg'] ?? null) ?? null)) }}  @endif
</td>
@else
<td>{{ \App\Services\Theme\BladeRenderer::text(date("Y-m-d H:i", is_numeric((($Detail['host_data']['nextduedate'] ?? null) ?? null)) ? (int)(($Detail['host_data']['nextduedate'] ?? null) ?? null) : (int)strtotime((string)(($Detail['host_data']['nextduedate'] ?? null) ?? null)))) }}</td>
@endif
  </tr>
  <tr>
<th scope="row">{{ \App\Services\Theme\BladeRenderer::text((($Lang['automatic_balance_renewal'] ?? null) ?? null)) }}</th>
<td>
  <div class="custom-control custom-switch custom-switch-md mb-3" dir="ltr">
  <input type="checkbox" @if(($Detail['host_data']['billingcycle_desc'] ?? null) == '一次性' || ($Detail['host_data']['billingcycle_desc'] ?? null) == '免费') disabled @endif class="custom-control-input" id="automaticRenewal"
  onchange="automaticRenewal('{!! \think\View::scriptString((($Think['get']['id'] ?? null) ?? null)) !!}')" @if(($Detail['host_data']['initiative_renew'] ?? null)
  !=0)checked @endif> <label class="custom-control-label" for="automaticRenewal"></label>
  </div>
</td>
  </tr>
</tbody>
  </table>

</div>

  </div>


  <div class="zddldl">

<button type="button" class="btn btn-primary" id="logininfo">
  {{ \App\Services\Theme\BladeRenderer::text((($Lang['login_information'] ?? null) ?? null)) }}
  <i class="mdi mdi-chevron-down"></i>
</button>

@if(($Detail['host_data']['billingcycle'] ?? null) != 'free' && ($Detail['host_data']['billingcycle'] ?? null) != 'onetime' &&
(($Detail['host_data']['domainstatus'] ?? null) == 'Active' || ($Detail['host_data']['domainstatus'] ?? null) == 'Suspended'))
<button type="button" class="btn btn-primary waves-effect waves-light" id="renew"
  onclick="renew($(this), '{!! \think\View::scriptString((($Think['get']['id'] ?? null) ?? null)) !!}')">{{ \App\Services\Theme\BladeRenderer::text((($Lang['renew'] ?? null) ?? null)) }}</button>
@endif
@if(($Detail['host_data']['domainstatus'] ?? null) == 'Active' && ($Detail['host_data']['cancel_control'] ?? null))
<span>
  @if(($Cancel['host_cancel'] ?? null))
  <button class="btn btn-danger" id="cancelStopBtn"
onclick="cancelStop('{!! \think\View::scriptString((($Cancel['host_cancel']['type'] ?? null) ?? null)) !!}', '{!! \think\View::scriptString((($Think['get']['id'] ?? null) ?? null)) !!}')">{{ \App\Services\Theme\BladeRenderer::text((($Lang['stop_when_due'] ?? null) ?? null)) }}</button>
  @else
  <button class="btn btn-primary" data-toggle="modal"
data-target=".cancelrequire">{{ \App\Services\Theme\BladeRenderer::text((($Lang['out_service'] ?? null) ?? null)) }}</button>
  @endif
</span>
@endif
<!--  20210331 增加产品转移hook输出按钮template_after_servicedetail_suspended.3-->
<?php $hooks=hook('template_after_servicedetail_suspended',['hostid'=>$Detail['host_data']['id']]); ?>
@if($hooks)
  @foreach(($hooks ?? []) as $item)
<div class="btn-group ml-0 mr-2">
  <span>
  {{ \App\Services\Theme\BladeRenderer::text(($item ?? null)) }}  </span>
</div>
  @endforeach
@endif
<!-- 结束 -->

@if(($Detail['module_button']['control'] ?? null))

<div class="btn-group">

  <button type="button" class="btn btn-primary dropdown-toggle" data-toggle="dropdown"
aria-haspopup="true" aria-expanded="false">{{ \App\Services\Theme\BladeRenderer::text((($Lang['control'] ?? null) ?? null)) }} <i
  class="mdi mdi-chevron-down"></i></button>

  <div class="dropdown-menu">

@foreach((($Detail['module_button']['control'] ?? null) ?? []) as $item)

<a class="dropdown-item service_module_button" href="javascript:void(0);"
  onclick="service_module_button($(this), '{!! \think\View::scriptString((($Think['get']['id'] ?? null) ?? null)) !!}', '{!! \think\View::scriptString((($Detail['host_data']['type'] ?? null) ?? null)) !!}')"
  data-func="{{ \App\Services\Theme\BladeRenderer::text((($item['func'] ?? null) ?? null)) }}" data-type="{{ \App\Services\Theme\BladeRenderer::text((($item['type'] ?? null) ?? null)) }}"
  data-desc="{{ \App\Services\Theme\BladeRenderer::text((($item['desc'] ?? null) ?: ($item['name'] ?? null) ?? null)) }}">{{ \App\Services\Theme\BladeRenderer::text((($item['name'] ?? null) ?? null)) }}</a>

@endforeach

  </div>

</div>
@endif
@if(($Detail['module_button']['console'] ?? null))

<div class="btn-group">
  @if(count((array) ($Detail['module_button']['console'] ?? null)) == 1)
  @foreach((($Detail['module_button']['console'] ?? null) ?? []) as $item)
  <a class="btn btn-primary service_module_button d-flex align-items-center" href="javascript:void(0);"
onclick="service_module_button($(this), '{!! \think\View::scriptString((($Think['get']['id'] ?? null) ?? null)) !!}', '{!! \think\View::scriptString((($Detail['host_data']['type'] ?? null) ?? null)) !!}')"
data-func="{{ \App\Services\Theme\BladeRenderer::text((($item['func'] ?? null) ?? null)) }}" data-type="{{ \App\Services\Theme\BladeRenderer::text((($item['type'] ?? null) ?? null)) }}" data-desc="">{{ \App\Services\Theme\BladeRenderer::text((($item['name'] ?? null) ?? null)) }}</a>
  @endforeach
  @else
  <button type="button" class="btn btn-primary dropdown-toggle" data-toggle="dropdown"
aria-haspopup="true" aria-expanded="false">{{ \App\Services\Theme\BladeRenderer::text((($Lang['console'] ?? null) ?? null)) }} <i
  class="mdi mdi-chevron-down"></i></button>

  <div class="dropdown-menu">

@foreach((($Detail['module_button']['console'] ?? null) ?? []) as $item)

<a class="dropdown-item service_module_button" href="javascript:void(0);"
  onclick="service_module_button($(this), '{!! \think\View::scriptString((($Think['get']['id'] ?? null) ?? null)) !!}', '{!! \think\View::scriptString((($Detail['host_data']['type'] ?? null) ?? null)) !!}')"
  data-func="{{ \App\Services\Theme\BladeRenderer::text((($item['func'] ?? null) ?? null)) }}" data-type="{{ \App\Services\Theme\BladeRenderer::text((($item['type'] ?? null) ?? null)) }}" data-desc="">{{ \App\Services\Theme\BladeRenderer::text((($item['name'] ?? null) ?? null)) }}</a>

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
@foreach((($Detail['module_client_area'] ?? null) ?? []) as $key=>$item)

<li class="nav-item">

  <a class="nav-link @if($key==0)active<?php ?>@endif" data-toggle="tab"
href="#module_client_area_{{ \App\Services\Theme\BladeRenderer::text((($item['key'] ?? null) ?? null)) }}" role="tab">
<span>{{ \App\Services\Theme\BladeRenderer::text((($item['name'] ?? null) ?? null)) }}</span>

  </a>

</li>
@endforeach

@if(($Detail['config_options'] ?? null))
<li class="nav-item">
  <a class="nav-link @if(!($Detail['module_client_area'] ?? null))active<?php ?>@endif" data-toggle="tab" href="#profile1"
role="tab">
<span>{{ \App\Services\Theme\BladeRenderer::text((($Lang['configuration_option'] ?? null) ?? null)) }}</span>
  </a>
</li>
@endif

@if(($Detail['host_data']['allow_upgrade_config'] ?? null) || ($Detail['host_data']['allow_upgrade_product'] ?? null))
<li class="nav-item">
  <a class="nav-link @if(!($Detail['module_client_area'] ?? null) && !($Detail['config_options'] ?? null))active<?php ?>@endif"
data-toggle="tab" href="#downgrade" role="tab">
<span>{{ \App\Services\Theme\BladeRenderer::text((($Lang['upgrade_downgrade'] ?? null) ?? null)) }}</span>
  </a>
</li>
@endif

<li class="nav-item">
  <a class="nav-link @if(!($Detail['module_client_area'] ?? null) && !($Detail['config_options'] ?? null) && !($Detail['host_data']['allow_upgrade_config'] ?? null) && !($Detail['host_data']['allow_upgrade_product'] ?? null))active<?php ?>@endif"
data-toggle="tab" href="#finance" role="tab">
<span>{{ \App\Services\Theme\BladeRenderer::text((($Lang['financial_information'] ?? null) ?? null)) }}</span>
  </a>
</li>
@if(($Detail['download_data'] ?? null))
<li class="nav-item">
  <a class="nav-link" data-toggle="tab" href="#download" role="tab">
<span>{{ \App\Services\Theme\BladeRenderer::text((($Lang['file_download'] ?? null) ?? null)) }}</span>
  </a>
</li>
@endif
<li class="nav-item">
  <a class="nav-link" data-toggle="tab" href="#settings1" role="tab">
<span>{{ \App\Services\Theme\BladeRenderer::text((($Lang['journal'] ?? null) ?? null)) }}</span>
  </a>
</li>

  </ul>

  <!-- Tab panes -->
  <div class="tab-content p-3 text-muted">
@if(($Detail['config_options'] ?? null))
<div class="tab-pane  @if(!($Detail['module_client_area'] ?? null))active<?php ?>@endif" id="profile1" role="tabpanel">
  <div class="row">
@foreach((($Detail['config_options'] ?? null) ?? []) as $item)
<div class="col-md-2 mb-2">
  <div class="bg-light">
<div class="card-body">
  <p>{{ \App\Services\Theme\BladeRenderer::text((($item['name'] ?? null) ?? null)) }}</p>
  <span>{{ \App\Services\Theme\BladeRenderer::text((($item['sub_name'] ?? null) ?? null)) }}</span>
</div>
  </div>
</div>
@endforeach
@foreach((($Detail['custom_field_data'] ?? null) ?? []) as $item)
@if(($item['showdetail'] ?? null) == 1)
<div class="col-md-2 mb-2">
  <div class="bg-light">
<div class="card-body">
  <p>{{ \App\Services\Theme\BladeRenderer::text((($item['fieldname'] ?? null) ?? null)) }}</p>
  <span>{{ \App\Services\Theme\BladeRenderer::text((($item['value'] ?? null) ?? null)) }}</span>
</div>
  </div>
</div>
@endif
@endforeach

  </div>
</div>
@endif
<div class="tab-pane @if(!($Detail['module_client_area'] ?? null) && !($Detail['config_options'] ?? null) && !($Detail['host_data']['allow_upgrade_config'] ?? null) && !($Detail['host_data']['allow_upgrade_product'] ?? null))active<?php ?>@endif" id="finance" role="tabpanel">

</div>
<div class="tab-pane" id="settings1" role="tabpanel">

</div>
@if(($Detail['download_data'] ?? null))
<div class="tab-pane" id="download" role="tabpanel">
  @include('clientarea.servicedetail.servicedetail-download', ['themeAutoInclude' => false, '__includeAttrs' => []])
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

  <h5>{{ \App\Services\Theme\BladeRenderer::text((($Lang['upgrade_downgrade'] ?? null) ?? null)) }}</h5>
</div>
<div class="col-md-6">
  <span>{{ \App\Services\Theme\BladeRenderer::text((($Lang['upgrade_downgrade_two'] ?? null) ?? null)) }}</span>
</div>
<div class="col-md-3">
  <button type="button" class="btn btn-primary waves-effect waves-light float-right"
id="upgradeProductBtn"
onclick="upgradeProduct($(this), '{!! \think\View::scriptString((($Think['get']['id'] ?? null) ?? null)) !!}')">{{ \App\Services\Theme\BladeRenderer::text((($Lang['upgrade_downgrade'] ?? null) ?? null)) }}</button>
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
  <h5>{{ \App\Services\Theme\BladeRenderer::text((($Lang['upgrade_downgrade_options'] ?? null) ?? null)) }}</h5>
</div>
<div class="col-md-6">
  <span>{{ \App\Services\Theme\BladeRenderer::text((($Lang['upgrade_downgrade_description'] ?? null) ?? null)) }}</span>
</div>
<div class="col-md-3">
  <button type="button" class="btn btn-primary waves-effect waves-light float-right"
id="upgradeConfigBtn"
onclick="upgradeConfig($(this), '{!! \think\View::scriptString((($Think['get']['id'] ?? null) ?? null)) !!}')">{{ \App\Services\Theme\BladeRenderer::text((($Lang['upgrade_downgrade_options'] ?? null) ?? null)) }}</button>
</div>
  </div>
</div>
  </div>
</div>
@endif
  </div>
</div>
@endif
@foreach((($Detail['module_client_area'] ?? null) ?? []) as $key=>$item)

<div class="tab-pane @if($key==0)active<?php ?>@endif" role="tabpanel"
  id="module_client_area_{{ \App\Services\Theme\BladeRenderer::text((($item['key'] ?? null) ?? null)) }}">

  <div class="width:100%">
<script>
  $.ajax({
url : '/provision/custom/content?id={!! \think\View::scriptString((($Think['get']['id'] ?? null) ?? null)) !!}&key={!! \think\View::scriptString((($item['key'] ?? null) ?? null)) !!}&date='+Date.parse(new Date()) 
,type : 'get'
,success : function(res) {
  $('#module_client_area_{!! \think\View::scriptString((($item['key'] ?? null) ?? null)) !!} > div').html(res);
}
  })
</script>
  </div>

  <!-- <iframe src="/provision/custom/content?id={{ \App\Services\Theme\BladeRenderer::text((($Think['get']['id'] ?? null) ?? null)) }}&key={{ \App\Services\Theme\BladeRenderer::text((($item['key'] ?? null) ?? null)) }}"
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
  <input type="hidden" value="{{ \App\Services\Theme\BladeRenderer::text(($Token ?? null)) }}" />
  <input type="hidden" name="id" value="{{ \App\Services\Theme\BladeRenderer::text((($Think['get']['id'] ?? null) ?? null)) }}" />
  <div class="form-group row mb-4">
<label class="col-sm-3 col-form-label text-right">{{ \App\Services\Theme\BladeRenderer::text((($Lang['cancellation_time'] ?? null) ?? null)) }}</label>
<div class="col-sm-8">
  <select class="form-control" class="second_type" name="type">
<option value="Immediate">{{ \App\Services\Theme\BladeRenderer::text((($Lang['remarks_infors'] ?? null) ?? null)) }}立即</option>
<option value="Endofbilling" selected>{{ \App\Services\Theme\BladeRenderer::text((($Lang['billing_cycle'] ?? null) ?? null)) }}</option>
  </select>
</div>
  </div>
  <div class="form-group row mb-0">
<label class="col-sm-3 col-form-label text-right">{{ \App\Services\Theme\BladeRenderer::text((($Lang['cancelreason'] ?? null) ?? null)) }}</label>
<div class="col-sm-8">
  <div class="input-group">
<select class="form-control" class="second_type" name="reason">
  @foreach((($Detail['cancelist'] ?? null) ?? []) as $item)
  <option value="{{ \App\Services\Theme\BladeRenderer::text((($item['reason'] ?? null) ?? null)) }}">{{ \App\Services\Theme\BladeRenderer::text((($item['reason'] ?? null) ?? null)) }}</option>
  @endforeach
</select>
  </div>
</div>
</form>
  </div>
</div>

@include('clientarea.includes.cancelrequire', ['themeAutoInclude' => false, '__includeAttrs' => []])
<script src="@themeAsset('assets/libs/clipboard/clipboard.min.js', '/', 'default')"></script>
<script>
  function refresh(type) {
location.reload();
  }


  // 查看密码
  var showPWd = false
  $('#copyPwdContent').hide()
  function togglePwd() {
showPWd = !showPWd

if (showPWd) {
  $('#copyPwdContent').show()
  $('#hidePwdBox').hide()
}
if (!showPWd) {
  $('#copyPwdContent').hide()
  $('#hidePwdBox').show()
}
  }

  // 复制密码
  var clipboard = new ClipboardJS('.btn-copy', {
text: function (trigger) {
  return $('#copyPwdContent').text()
}
  });
  clipboard.on('success', function (e) {
toastr.success('{!! \think\View::scriptString((($Lang['copy_succeeded'] ?? null) ?? null)) !!}');
  })

</script>
<script>
  const logObj = {
id: '{!! \think\View::scriptString((($Think['get']['id'] ?? null) ?? null)) !!}',
action: 'log_page'
  }
  $.ajax({
type: "get",
url: '' + '/servicedetail',
data: logObj,
success: function (data) {
  $(data).appendTo('#settings1');
}
  });
  const financialObj = {
id: '{!! \think\View::scriptString((($Think['get']['id'] ?? null) ?? null)) !!}',
action: 'billing_page'
  }
  $.ajax({
type: "get",
url: '' + '/servicedetail',
data: financialObj,
success: function (data) {
  $(data).appendTo('#finance');
}
  });

  // 复制用户密码
  $(document).on('click', '#logininfo', function () {
$('#popModal').modal('show')
$('#popTitle').text('登录信息')

$('#popContent').html(`
  <div>{!! \think\View::scriptString(\think\View::escapeText((($Lang['user_name'] ?? null) ?? null))) !!}：{!! \think\View::scriptString(\think\View::escapeText((($Detail['host_data']['username'] ?? null) ?? null))) !!}</div>
  <div>
{!! \think\View::scriptString(\think\View::escapeText((($Lang['password'] ?? null) ?? null))) !!}：<span id="poppwd">{!! \think\View::scriptString(\think\View::escapeText((($Detail['host_data']['password'] ?? null) ?? null))) !!}</span>
<i class="bx bx-copy pointer text-primary ml-1 btn-copy" id="poppwdcopy" data-clipboard-action="copy" data-clipboard-target="#poppwd"></i>
  </div>
  <div>{!! \think\View::scriptString(\think\View::escapeText((($Lang['port'] ?? null) ?? null))) !!}：@if(($Detail['host_data']['port'] ?? null) == '0'){!! \think\View::scriptString(\think\View::escapeText((($Lang['defaults'] ?? null) ?? null))) !!}@else{!! \think\View::scriptString(\think\View::escapeText((($Detail['host_data']['port'] ?? null) ?? null))) !!}@endif</div>
  
`)
  });


  $('#popModal').on('shown.bs.modal',function() {
if (clipboardpoppwd) {
clipboardpoppwd.destroy()
  }
 clipboardpoppwd = new ClipboardJS('#poppwdcopy', {
  text: function (trigger) {
return $('#poppwd').text()
  },
  container: document.getElementById('popModal')
});
clipboardpoppwd.on('success', function (e) {
  toastr.success('{!! \think\View::scriptString((($Lang['copy_succeeded'] ?? null) ?? null)) !!}');
})
  })
</script><?php if ($themeAutoInclude ?? false) include \App\Services\Theme\BladeRenderer::compiledLayout('clientarea.footer'); ?>
