<?php echo \App\Services\Theme\BladeRenderer::GENERATED_PREFIX; ?>
<?php if ($themeAutoInclude ?? false) include \App\Services\Theme\BladeRenderer::compiledLayout('clientarea.header'); ?>

@include('clientarea.includes.modal', ['themeAutoInclude' => false, '__includeAttrs' => []])
@include('clientarea.includes.cancelrequire', ['themeAutoInclude' => false, '__includeAttrs' => []])
@include('clientarea.includes.tablestyle', ['themeAutoInclude' => false, '__includeAttrs' => []])
<script src="@themeAsset('assets/libs/moment/moment.js', '/', 'default')"></script>
<style>
  .btnzhuanyi a{
color: #fff;
background-color: #50a5f1;
border-color: #50a5f1;
padding: 4px 20px;
  }
  .btnzhuanyi a:hover{
 background-color: #50a5f1a6;
 border-color:#50a5f1a6;
  }
</style>
<div class="container-fluid">
  <div class="row">
<div class="col-12 col-sm-8">
  <div class="card card_body p-3">
<div class="row">
  <div class="col-12 col-sm-8 text-white">
<div class="card card_body bg-primary p-4">
  <div class="mb-4">
<span
  class="status-{{ \App\Services\Theme\BladeRenderer::text(strtolower((string)(($Detail['host_data']['domainstatus'] ?? null) ?? null))) }} px-2 py-0 rounded-sm fs-12">
  {{ \App\Services\Theme\BladeRenderer::text((($Detail['host_data']['domainstatus_desc'] ?? null) ?? null)) }}</span>
  </div>
  <div class="mb-4">{{ \App\Services\Theme\BladeRenderer::text((($Detail['host_data']['productname'] ?? null) ?? null)) }}</div>
  <div class="mb-4 text-white-50">{{ \App\Services\Theme\BladeRenderer::text((($Detail['host_data']['domain'] ?? null) ?? null)) }}</div>
  <div class="mb-4">
<ul class="pl-4">
  @foreach((($Detail['config_options'] ?? null) ?? []) as $configs)
  <li>{{ \App\Services\Theme\BladeRenderer::text((($configs['name'] ?? null) ?? null)) }}: {{ \App\Services\Theme\BladeRenderer::text((($configs['sub_name'] ?? null) ?? null)) }}</li>
  @endforeach
  @foreach((($Detail['custom_field_data'] ?? null) ?? []) as $fields)
  @if(($fields['showdetail'] ?? null) == 1)
  <li>{{ \App\Services\Theme\BladeRenderer::text((($fields['fieldname'] ?? null) ?? null)) }}: {{ \App\Services\Theme\BladeRenderer::text((($fields['value'] ?? null) ?? null)) }}</li>
  @endif
  @endforeach
</ul>
<div>
  <span class="text-white-50">{{ \App\Services\Theme\BladeRenderer::text((($Lang['remarks_infors'] ?? null) ?? null)) }}： @if(($Detail['host_data']['remark'] ?? null)){{ \App\Services\Theme\BladeRenderer::text((($Detail['host_data']['remark'] ?? null) ?? null)) }}@else-@endif</span>
  <span class="bx bx-edit-alt pointer ml-2" data-toggle="modal" data-target="#modifyRemarkModal"></span>
</div>
  </div>
  @if(($Detail['host_data']['domainstatus'] ?? null) == 'Active' || ($Detail['host_data']['domainstatus'] ?? null) == 'Suspended')
  <div class="mb-4">
@if(($Detail['host_data']['cancel_control'] ?? null))
  @if(($Cancel['host_cancel'] ?? null))
  <button class="btn btn-danger mb-1" id="cancelStopBtn" onclick="cancelStop('{!! \think\View::scriptString((($Cancel['host_cancel']['type'] ?? null) ?? null)) !!}', '{!! \think\View::scriptString((($Think['get']['id'] ?? null) ?? null)) !!}')">{{ \App\Services\Theme\BladeRenderer::text((($Lang['stop_when_due'] ?? null) ?? null)) }}</button>
  @else
  <button class="btn btn-info px-4 py-1 rounded-sm" data-toggle="modal"
data-target=".cancelrequire">{{ \App\Services\Theme\BladeRenderer::text((($Lang['out_service'] ?? null) ?? null)) }}</button>
  @endif
@endif
<!--  20210331 增加产品转移hook输出按钮template_after_servicedetail_suspended.5-->
<?php $hooks=hook('template_after_servicedetail_suspended',['hostid'=>$Detail['host_data']['id']]); ?>
@if($hooks)
  @foreach(($hooks ?? []) as $item)
  <span class="btnzhuanyi">
  {{ \App\Services\Theme\BladeRenderer::text(($item ?? null)) }}  </span>
  @endforeach
@endif
<!-- 结束 -->
  </div>
  @endif
</div>
  </div>
  <div class="col-12 col-sm-4 text-white">
<div class="card card_body mb-3 p-3 bg-danger">
  <div>
<i class="bx bx-shield"></i>
  </div>
  <div class="my-1">{{ \App\Services\Theme\BladeRenderer::text((($Lang['authorization_code'] ?? null) ?? null)) }}</div>
  <div>
<span id="copyCodeContent">{{ \App\Services\Theme\BladeRenderer::text((($Detail['host_data']['domain'] ?? null) ?? null)) }}</span>
<i class="bx bx-copy pointer text-white btn-copy" data-clipboard-action="copy"
  data-clipboard-target="#copyCodeContent"></i>
  </div>
</div>
<div class="card card_body p-3 bg-warning">
  <div>
<i class="bx bx-shield"></i>
  </div>
  <div class="my-1">{{ \App\Services\Theme\BladeRenderer::text((($Lang['ip_address'] ?? null) ?? null)) }}</div>
  <div id="ipAddress">{{ \App\Services\Theme\BladeRenderer::text((($Detail['host_data']['dedicatedip'] ?? null) ? ($Detail['host_data']['dedicatedip'] ?? null) : '-' ?? null)) }}</div>
</div>
  </div>
</div>
<div class="row">
  <div class="col-12 text-black-50">
<div class="card card_body bg-light p-4">
  <div class="d-flex justify-content-between align-items-center mb-3">
<div>
  <i class="bx bx-bar-chart-alt"></i>
  <span class="mr-2">{{ \App\Services\Theme\BladeRenderer::text((($Detail['module_client_main_area'][0] ?? null) ?
($Detail['module_client_main_area'][0]['name'] ?? null) :($Lang['valid_domain_name'] ?? null) ?? null)) }}</span>
  <span id="validDomain">{{ \App\Services\Theme\BladeRenderer::text((($Detail['module_client_main_area'][0] ?? null) ? ($Detail['module_client_main_area'][0]['value'] ?? null) : '-' ?? null)) }}</span>
</div>
<!-- @if(($Detail['module_client_main_area'][0] ?? null)) -->
<button id="resetBtn" onclick="resetAuth('{!! \think\View::scriptString((($Think['get']['id'] ?? null) ?? null)) !!}')" class="btn btn-info px-3 py-1 rounded-sm">{{ \App\Services\Theme\BladeRenderer::text((($Lang['reset_authorization'] ?? null) ?? null)) }}</button>
<!-- @endif -->
  </div>
  <div class="d-flex justify-content-between align-items-center mb-3">
<div>
  <i class="bx bx-bar-chart-alt"></i>
  <span class="mr-2">{{ \App\Services\Theme\BladeRenderer::text((($Detail['module_client_main_area'][1] ?? null) ?
($Detail['module_client_main_area'][1]['name'] ?? null) : ($Lang['valid_directory'] ?? null) ?? null)) }}</span>
  <span id="validPath">{{ \App\Services\Theme\BladeRenderer::text((($Detail['module_client_main_area'][1] ?? null) ? ($Detail['module_client_main_area'][1]['value'] ?? null) : '-' ?? null)) }}</span>
</div>
@if(($Detail['download_data'] ?? null))
<a href="{{ \App\Services\Theme\BladeRenderer::text(\think\View::safeUrl((($Detail['download_data']['0']['down_link'] ?? null) ?? null), false)) }}" class="bg-info px-3 py-1 rounded-sm text-white">下载文件</a>
@endif
  </div>
</div>
  </div>
</div>
  </div>
</div>
<div class="col-12 col-sm-4">
  <div class="card card_body p-3">
<div class="card card_body bg-light fs-12">
  @if(($Renew['host']['billingcycle'] ?? null) != 'free' && ($Renew['host']['billingcycle'] ?? null) != 'onetime')
  <div class="mt-4 ml-4">
@if(($Renew['host']['status'] ?? null) == 'Unpaid')
<span class="px-2 bg-danger rounded-sm fs-12 text-white">{{ \App\Services\Theme\BladeRenderer::text((($Lang['unpaid'] ?? null) ?? null)) }}</span>
@endif
@if(($Renew['host']['status'] ?? null) == 'Paid')
<span
  class="px-2 rounded-sm fs-12 text-white {{ \App\Services\Theme\BladeRenderer::text((($Detail['host_data']['format_nextduedate']['class'] ?? null) ?? null)) }}">@if(($Detail['host_data']['format_nextduedate']['msg'] ?? null) == '不到期') - @else {{ \App\Services\Theme\BladeRenderer::text((($Detail['host_data']['format_nextduedate']['msg'] ?? null) ?? null)) }} @endif</span>
@endif
  </div>
  @endif
  <div class="my-2 ml-4">
<span
  class="font-weight-bold text-dark fs-18 mr-1">{{ \App\Services\Theme\BladeRenderer::text((($Renew['currency']['prefix'] ?? null) ?? null)) }}{{ \App\Services\Theme\BladeRenderer::text((($Renew['host']['firstpaymentamount'] ?? null) ?? null)) }}</span>
<label for="" class="text-black-50 fz-12">{{ \App\Services\Theme\BladeRenderer::text((($Lang['first_order_price'] ?? null) ?? null)) }}</label>
  </div>
  <ul class="text-black-50 fz-12">
<li class="mb-2">{{ \App\Services\Theme\BladeRenderer::text((($Lang['ordering_time'] ?? null) ?? null)) }}： {{ \App\Services\Theme\BladeRenderer::text(date("Y-m-d H:i", is_numeric((($Detail['host_data']['regdate'] ?? null) ?? null)) ? (int)(($Detail['host_data']['regdate'] ?? null) ?? null) : (int)strtotime((string)(($Detail['host_data']['regdate'] ?? null) ?? null)))) }}</li>

<li>{{ \App\Services\Theme\BladeRenderer::text((($Lang['due_date'] ?? null) ?? null)) }}：
  @if(($Renew['host']['status'] ?? null) === 'Unpaid')-
  @else
@if(($Detail['host_data']['nextduedate'] ?? null) && ($Detail['host_data']['billingcycle'] ?? null) != 'free' &&
($Detail['host_data']['billingcycle'] ?? null) != 'onetime')
  {{ \App\Services\Theme\BladeRenderer::text(date("Y-m-d H:i", is_numeric((($Detail['host_data']['nextduedate'] ?? null) ?? null)) ? (int)(($Detail['host_data']['nextduedate'] ?? null) ?? null) : (int)strtotime((string)(($Detail['host_data']['nextduedate'] ?? null) ?? null)))) }}@else
  {{ \App\Services\Theme\BladeRenderer::text((($Lang['not_due'] ?? null) ?? null)) }}@endif
  @endif
</li>

  </ul>
</div>
<hr>
@if(($Renew['host']['billingcycle'] ?? null) != 'free')
<div class="font-weight-bold text-dark fs-14 mb-3">{{ \App\Services\Theme\BladeRenderer::text((($Renew['host']['status'] ?? null) == 'Unpaid' ? ($Lang['payment_information'] ?? null) : ($Lang['renewal_information'] ?? null) ?? null)) }}</div>
<div>
  <label class="text-black-50 fs-12 mr-2">{{ \App\Services\Theme\BladeRenderer::text((($Lang['pay_price'] ?? null) ?? null)) }}</label>
  <span class="font-weight-bold text-dark fs-14">{{ \App\Services\Theme\BladeRenderer::text((($Renew['currency']['prefix'] ?? null) ?? null)) }}{{ \App\Services\Theme\BladeRenderer::text((($Renew['host']['firstpaymentamount'] ?? null) ?? null)) }}</span>
</div>
<div class="mb-2">
  <label class="text-black-50 fs-12 mr-2">{{ \App\Services\Theme\BladeRenderer::text((($Lang['payment_cycle'] ?? null) ?? null)) }}</label>
  @if(($Renew['host']['status'] ?? null) == 'Unpaid')
  <span class="font-weight-bold text-dark fs-14">{{ \App\Services\Theme\BladeRenderer::text((($Renew['host']['billingcycle_zh'] ?? null) ?? null)) }}</span>
  @endif
  @if(($Renew['host']['status'] ?? null) == 'Paid')
  <select class="form-control form-control-sm w-50 d-inline-block" name="" id="">
@foreach((($Renew['cycle'] ?? null) ?? []) as $cycle)
<option value="{{ \App\Services\Theme\BladeRenderer::text((($cycle['billingcycle'] ?? null) ?? null)) }}">{{ \App\Services\Theme\BladeRenderer::text((($cycle['billingcycle_zh'] ?? null) ?? null)) }}</option>
@endforeach
  </select>
  @endif
</div>
@if(($Renew['host']['billingcycle'] ?? null) != 'onetime' && ($Renew['host']['status'] ?? null) == 'Paid' && ($Renew['host']['billingcycle'] ?? null) != 'free')
<div>
  <label class="text-black-50 fs-12 mr-2">{{ \App\Services\Theme\BladeRenderer::text((($Lang['automatic_balance_renewal'] ?? null) ?? null)) }}</label>
  <div class="d-inline-block custom-control custom-switch custom-switch-md" dir="ltr">
<input type="checkbox" class="custom-control-input" id="automaticRenewal" onchange="automaticRenewal('{!! \think\View::scriptString((($Think['get']['id'] ?? null) ?? null)) !!}')" @if(($Detail['host_data']['initiative_renew'] ?? null) !=0)checked @endif>
<label class="custom-control-label" for="automaticRenewal"></label>
  </div>
</div>
@endif
<div>
  @if(($Renew['host']['status'] ?? null) == 'Paid')
  <span class="bg-primary px-3 py-1 pointer rounded-sm text-white" id="renew" onclick="renew($(this), '{!! \think\View::scriptString((($Think['get']['id'] ?? null) ?? null)) !!}')">{{ \App\Services\Theme\BladeRenderer::text((($Lang['immediate_renewal'] ?? null) ?? null)) }}</span>
  @endif
</div>
@endif
<!-- end:非免费 -->
  </div>
</div>
<div class="col-12">
  <div class="card card_body p-4">
<ul class="nav nav-tabs nav-tabs-custom" role="tablist">
  <li class="nav-item" onclick="getRechargeList('{!! \think\View::scriptString((($Think['get']['id'] ?? null) ?? null)) !!}')">
<a class="nav-link active" data-toggle="tab" href="#transaction" role="tab">  
  <span>{{ \App\Services\Theme\BladeRenderer::text((($Lang['transaction_records'] ?? null) ?? null)) }}</span>
</a>
  </li>
  
  @if(($Detail['host_data']['allow_upgrade_config'] ?? null) || ($Detail['host_data']['allow_upgrade_product'] ?? null))
  <li class="nav-item">
<a class="nav-link" data-toggle="tab" href="#downgrade" role="tab">
  <span>{{ \App\Services\Theme\BladeRenderer::text((($Lang['upgrade_downgrade'] ?? null) ?? null)) }}</span>
</a>
  </li>
  @endif
  
  @if(($Detail['download_data'] ?? null))
  <li class="nav-item">
<a class="nav-link" data-toggle="tab" href="#filelist" role="tab">
  <span>{{ \App\Services\Theme\BladeRenderer::text((($Lang['file_download'] ?? null) ?? null)) }}</span>
</a>
  </li>
  @endif

  @foreach((($Detail['module_client_area'] ?? null) ?? []) as $item)

  <li class="nav-item">

<a class="nav-link" data-toggle="tab" href="#module_client_area_{{ \App\Services\Theme\BladeRenderer::text((($item['key'] ?? null) ?? null)) }}" role="tab">

  <!-- <span class="d-block d-sm-none"><i class="fas fa-cog"></i></span> -->

  <span>{{ \App\Services\Theme\BladeRenderer::text((($item['name'] ?? null) ?? null)) }}</span>

</a>

  </li>

  @endforeach
  
  <li class="nav-item" onclick="getLogList('{!! \think\View::scriptString((($Think['get']['id'] ?? null) ?? null)) !!}')">
<a class="nav-link" data-toggle="tab" href="#log" role="tab">
  <span>{{ \App\Services\Theme\BladeRenderer::text((($Lang['journal'] ?? null) ?? null)) }}</span>
</a>
  </li>
</ul>
<div class="tab-content p-3 text-white">
  <div class="tab-pane active" id="log" role="tabpanel">
<div class="table-container">
  <div class="table-header mb-2">
<div class="table-filter">
  <div class="row">
<div class="col"></div>
  </div>
</div>
<div class="table-search">
  <div class="row justify-content-end">
<div class="col-sm-6">
  <!-- <input type="text" class="form-control form-control-sm" id="logsearchInp" placeholder="{{ \App\Services\Theme\BladeRenderer::text((($Lang['search_by_keyword'] ?? null) ?? null)) }}"> -->
</div>
  </div>
</div>
  </div>
  <div class="table-responsive">
<table class="table tablelist">
  <colgroup>
<col>
<col>
<col>
<col>
  </colgroup>
  <thead class="bg-light">
<tr>
  <th class="pointer" prop="create_time">
<span>{{ \App\Services\Theme\BladeRenderer::text((($Lang['operation_time'] ?? null) ?? null)) }}</span>
<span class="text-black-50 d-inline-flex flex-column justify-content-center ml-1 offset-3">
  <i class="bx bx-caret-up"></i>
  <i class="bx bx-caret-down"></i>
</span>
  </th>
  <th class="pointer" prop="detail">
<span>{{ \App\Services\Theme\BladeRenderer::text((($Lang['operation_details'] ?? null) ?? null)) }}</span>
<span class="text-black-50 d-inline-flex flex-column justify-content-center ml-1 offset-3">
  <i class="bx bx-caret-up"></i>
  <i class="bx bx-caret-down"></i>
</span>
  </th>
  <th class="pointer" prop="type">
<span>{{ \App\Services\Theme\BladeRenderer::text((($Lang['operator'] ?? null) ?? null)) }}</span>
<span class="text-black-50 d-inline-flex flex-column justify-content-center ml-1 offset-3">
  <i class="bx bx-caret-up"></i>
  <i class="bx bx-caret-down"></i>
</span>
  </th>
  <th class="pointer" prop="ip">
<span>{{ \App\Services\Theme\BladeRenderer::text((($Lang['ip_address'] ?? null) ?? null)) }}</span>
<span class="text-black-50 d-inline-flex flex-column justify-content-center ml-1 offset-3">
  <i class="bx bx-caret-up"></i>
  <i class="bx bx-caret-down"></i>
</span>
  </th>
</tr>
  </thead>
  <tbody id="logTableData">
<!-- <tr>
  <td>2021-02-01 18:00:00</td>
  <td>取消重置密码成功 - Host ID:2641</td>
  <td>智简魔方</td>
  <td>106.81.231.193</td>
</tr> -->
  </tbody>
</table>
  </div>
  <!-- 表单底部调用开始 -->
  <!-- @include('clientarea.includes.tablefooter', ['themeAutoInclude' => false, '__includeAttrs' => []]) -->
</div>
  </div>
  <div class="tab-pane" id="transaction" role="tabpanel">
<div class="table-container">
  <div class="table-header mb-2">
<div class="table-filter">
  <div class="row">
<div class="col"></div>
  </div>
</div>
<div class="table-search">
  <div class="row justify-content-end">
<div class="col-sm-6">
  <input type="text" class="form-control form-control-sm" id="transactionsearchInp"
placeholder="{{ \App\Services\Theme\BladeRenderer::text((($Lang['search_by_keyword'] ?? null) ?? null)) }}">
</div>
  </div>
</div>
  </div>
  <div class="table-responsive">
<table class="table mb-0">
  <thead class="@if($Night)@else<?php ?>thead-light<?php ?>@endif">
<tr>
  <th>{{ \App\Services\Theme\BladeRenderer::text((($Lang['payment_time'] ?? null) ?? null)) }}</th>
  <th>{{ \App\Services\Theme\BladeRenderer::text((($Lang['source'] ?? null) ?? null)) }}</th>
  <th>{{ \App\Services\Theme\BladeRenderer::text((($Lang['payment_amount'] ?? null) ?? null)) }}</th>
  <th>{{ \App\Services\Theme\BladeRenderer::text((($Lang['serial_number'] ?? null) ?? null)) }}</th>
  <th>{{ \App\Services\Theme\BladeRenderer::text((($Lang['payment_method'] ?? null) ?? null)) }}</th>
</tr>
  </thead>
  <tbody id="transactionTableData">
<!-- <tr>
  <td>2021-02-01 18:00</td>
  <td>来源</td>
  <td>¥22.00</td>
  <td>12564654654</td>
  <td>微信支付</td>
</tr> -->
  </tbody>
</table>
  </div>
  <!-- 表单底部调用开始 -->
  <!-- @include('clientarea.includes.tablefooter', ['themeAutoInclude' => false, '__includeAttrs' => []]) -->
</div>
  </div>
  <div class="tab-pane" id="filelist" role="tabpanel">
<div class="table-container">
  <div class="table-responsive">
<table class="table table-centered table-nowrap table-hover mb-0">
  <thead>
<tr>
  <th scope="col">{{ \App\Services\Theme\BladeRenderer::text((($Lang['file_name'] ?? null) ?? null)) }}</th>
  <th scope="col">{{ \App\Services\Theme\BladeRenderer::text((($Lang['upload_time'] ?? null) ?? null)) }}</th>
  <th scope="col" colspan="2">{{ \App\Services\Theme\BladeRenderer::text((($Lang['amount_downloads'] ?? null) ?? null)) }}</th>
</tr>
  </thead>
  <tbody>
@if(($Detail['download_data'] ?? null))
@foreach((($Detail['download_data'] ?? null) ?? []) as $item)
<tr>
  <td>
<a href="{{ \App\Services\Theme\BladeRenderer::text(\think\View::safeUrl((($item['down_link'] ?? null) ?? null), false)) }}" class="text-dark font-weight-medium">
  <i class="mdi mdi-folder font-size-16 text-warning mr-2"></i>
  {{ \App\Services\Theme\BladeRenderer::text((($item['title'] ?? null) ?? null)) }}</a>
  </td>
  <td>{{ \App\Services\Theme\BladeRenderer::text(date('Y-m-d H:i', is_numeric((($item['create_time'] ?? null) ?? null)) ? (int)(($item['create_time'] ?? null) ?? null) : (int)strtotime((string)(($item['create_time'] ?? null) ?? null)))) }}</td>
  <td>{{ \App\Services\Theme\BladeRenderer::text((($item['downloads'] ?? null) ?? null)) }}</td>
  <td>
<div class="dropdown">
  <a href="{{ \App\Services\Theme\BladeRenderer::text(\think\View::safeUrl((($item['down_link'] ?? null) ?? null), false)) }}" class="font-size-16 text-primary">
<i class="bx bx-cloud-download"></i>
  </a>
</div>
  </td>
</tr>
@endforeach
@else
<tr>
  <td colspan="12">
<div class="no-data">{{ \App\Services\Theme\BladeRenderer::text((($Lang['nothing'] ?? null) ?? null)) }}</div>
  </td>
</tr>
@endif
  </tbody>
</table>
  </div>
</div>
  </div>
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
<span class="text-muted ">{{ \App\Services\Theme\BladeRenderer::text((($Lang['upgrade_downgrade_two'] ?? null) ?? null)) }}</span>
  </div>
  <div class="col-md-3">
<button type="button" class="btn btn-primary waves-effect waves-light float-right"
  id="upgradeProductBtn" onclick="upgradeProduct($(this), '{!! \think\View::scriptString((($Think['get']['id'] ?? null) ?? null)) !!}')">{{ \App\Services\Theme\BladeRenderer::text((($Lang['upgrade_downgrade'] ?? null) ?? null)) }}</button>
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
<span class="text-muted ">{{ \App\Services\Theme\BladeRenderer::text((($Lang['upgrade_downgrade_description'] ?? null) ?? null)) }}</span>
  </div>
  <div class="col-md-3">
<button type="button" class="btn btn-primary waves-effect waves-light float-right"
  id="upgradeConfigBtn" onclick="upgradeConfig($(this), '{!! \think\View::scriptString((($Think['get']['id'] ?? null) ?? null)) !!}')">{{ \App\Services\Theme\BladeRenderer::text((($Lang['upgrade_downgrade_options'] ?? null) ?? null)) }}</button>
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
<div class="tab-pane" role="tabpanel" id="module_client_area_{{ \App\Services\Theme\BladeRenderer::text((($item['key'] ?? null) ?? null)) }}">
  <div style="min-height: 550px;width:100%">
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
  <!-- <iframe src="/provision/custom/content?id={{ \App\Services\Theme\BladeRenderer::text((($Think['get']['id'] ?? null) ?? null)) }}&key={{ \App\Services\Theme\BladeRenderer::text((($item['key'] ?? null) ?? null)) }}"
frameborder="0" width="100%" style="min-height: 550px;"></iframe> -->

</div>

  @endforeach
</div>

  </div>
</div>
  </div>
</div>

<script src="@themeAsset('assets/libs/clipboard/clipboard.min.js', '/', 'default')"></script>
<script>
  $(function () {
getLogList('{!! \think\View::scriptString((($Think['get']['id'] ?? null) ?? null)) !!}')

if ('{!! \think\View::scriptString((($Detail['module_power_status'] ?? null) ?? null)) !!}' == '1') {
  getNewStatus('{!! \think\View::scriptString((($Think['get']['id'] ?? null) ?? null)) !!}')
}
  })
  // 复制授权码
  var clipboard = new ClipboardJS('.btn-copy', {
text: function (trigger) {
  return $('#copyCodeContent').text()
}
  });
  clipboard.on('success', function (e) {
toastr.success('{!! \think\View::scriptString((($Lang['copy_succeeded'] ?? null) ?? null)) !!}');
  })

  $('#transactionsearchInp').on('keydown', function (e) {
if (e.keyCode == 13) {
  getRechargeList('{!! \think\View::scriptString((($Think['get']['id'] ?? null) ?? null)) !!}')
}
  })

</script><?php if ($themeAutoInclude ?? false) include \App\Services\Theme\BladeRenderer::compiledLayout('clientarea.footer'); ?>
