@use('App\Services\Theme\ThemeOutput', 'Theme')

@include('clientarea.includes.modal')
@include('clientarea.includes.cancelrequire')
@include('clientarea.includes.tablestyle')
<script src="@themeAsset('assets/legacy-default/libs/moment/moment.js')"></script>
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
  class="status-{{ strtolower((string)($Detail['host_data']['domainstatus'] ?? null)) }} px-2 py-0 rounded-sm fs-12">
  {{ $Detail['host_data']['domainstatus_desc'] ?? '' }}</span>
  </div>
  <div class="mb-4">{{ $Detail['host_data']['productname'] ?? '' }}</div>
  <div class="mb-4 text-white-50">{{ $Detail['host_data']['domain'] ?? '' }}</div>
  <div class="mb-4">
<ul class="pl-4">
  @foreach(($Detail['config_options'] ?? []) as $configs)
  <li>{{ $configs['name'] ?? '' }}: {{ $configs['sub_name'] ?? '' }}</li>
  @endforeach
  @foreach(($Detail['custom_field_data'] ?? []) as $fields)
  @if(($fields['showdetail'] ?? null) == 1)
  <li>{{ $fields['fieldname'] ?? '' }}: {{ $fields['value'] ?? '' }}</li>
  @endif
  @endforeach
</ul>
<div>
  <span class="text-white-50">{{ $Lang['remarks_infors'] ?? '' }}： {{ (($Detail['host_data']['remark'] ?? null)) ? (($Detail['host_data']['remark'] ?? null)) : ('-') }}</span>
  <span class="bx bx-edit-alt pointer ml-2" data-toggle="modal" data-target="#modifyRemarkModal"></span>
</div>
  </div>
  @if(($Detail['host_data']['domainstatus'] ?? null) == 'Active' || ($Detail['host_data']['domainstatus'] ?? null) == 'Suspended')
  <div class="mb-4">
@if(($Detail['host_data']['cancel_control'] ?? null))
  @if(($Cancel['host_cancel'] ?? null))
  <button class="btn btn-danger mb-1" id="cancelStopBtn" onclick="cancelStop('{!! Theme::jsFragment(($Cancel['host_cancel']['type'] ?? null)) !!}', '{!! Theme::jsFragment(($themeQuery['id'] ?? null)) !!}')">{{ $Lang['stop_when_due'] ?? '' }}</button>
  @else
  <button class="btn btn-info px-4 py-1 rounded-sm" data-toggle="modal"
data-target=".cancelrequire">{{ $Lang['out_service'] ?? '' }}</button>
  @endif
@endif
<!--  20210331 增加产品转移hook输出按钮template_after_servicedetail_suspended.5-->
@foreach(hook('template_after_servicedetail_suspended',['hostid'=>$Detail['host_data']['id']]) as $item)
  <span class="btnzhuanyi">
  {{ $item ?? '' }}  </span>
  @endforeach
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
  <div class="my-1">{{ $Lang['authorization_code'] ?? '' }}</div>
  <div>
<span id="copyCodeContent">{{ $Detail['host_data']['domain'] ?? '' }}</span>
<i class="bx bx-copy pointer text-white btn-copy" data-clipboard-action="copy"
  data-clipboard-target="#copyCodeContent"></i>
  </div>
</div>
<div class="card card_body p-3 bg-warning">
  <div>
<i class="bx bx-shield"></i>
  </div>
  <div class="my-1">{{ $Lang['ip_address'] ?? '' }}</div>
  <div id="ipAddress">{{ (($Detail['host_data']['dedicatedip'] ?? null) ? ($Detail['host_data']['dedicatedip'] ?? null) : '-' ?? null) }}</div>
</div>
  </div>
</div>
<div class="row">
  <div class="col-12 text-black-50">
<div class="card card_body bg-light p-4">
  <div class="d-flex justify-content-between align-items-center mb-3">
<div>
  <i class="bx bx-bar-chart-alt"></i>
  <span class="mr-2">{{ (($Detail['module_client_main_area'][0] ?? null) ?
($Detail['module_client_main_area'][0]['name'] ?? null) :($Lang['valid_domain_name'] ?? null) ?? null) }}</span>
  <span id="validDomain">{{ (($Detail['module_client_main_area'][0] ?? null) ? ($Detail['module_client_main_area'][0]['value'] ?? null) : '-' ?? null) }}</span>
</div>
<!-- @if(($Detail['module_client_main_area'][0] ?? null)) -->
<button id="resetBtn" onclick="resetAuth('{!! Theme::jsFragment(($themeQuery['id'] ?? null)) !!}')" class="btn btn-info px-3 py-1 rounded-sm">{{ $Lang['reset_authorization'] ?? '' }}</button>
<!-- @endif -->
  </div>
  <div class="d-flex justify-content-between align-items-center mb-3">
<div>
  <i class="bx bx-bar-chart-alt"></i>
  <span class="mr-2">{{ (($Detail['module_client_main_area'][1] ?? null) ?
($Detail['module_client_main_area'][1]['name'] ?? null) : ($Lang['valid_directory'] ?? null) ?? null) }}</span>
  <span id="validPath">{{ (($Detail['module_client_main_area'][1] ?? null) ? ($Detail['module_client_main_area'][1]['value'] ?? null) : '-' ?? null) }}</span>
</div>
@if(($Detail['download_data'] ?? null))
<a href="{{ Theme::url(($Detail['download_data']['0']['down_link'] ?? null), false) }}" class="bg-info px-3 py-1 rounded-sm text-white">下载文件</a>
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
<span class="px-2 bg-danger rounded-sm fs-12 text-white">{{ $Lang['unpaid'] ?? '' }}</span>
@endif
@if(($Renew['host']['status'] ?? null) == 'Paid')
<span
  class="px-2 rounded-sm fs-12 text-white {{ $Detail['host_data']['format_nextduedate']['class'] ?? '' }}">{{ (($Detail['host_data']['format_nextduedate']['msg'] ?? null) == '不到期') ? (' - ') : (' ') . (($Detail['host_data']['format_nextduedate']['msg'] ?? null)) . (' ') }}</span>
@endif
  </div>
  @endif
  <div class="my-2 ml-4">
<span
  class="font-weight-bold text-dark fs-18 mr-1">{{ $Renew['currency']['prefix'] ?? '' }}{{ $Renew['host']['firstpaymentamount'] ?? '' }}</span>
<label for="" class="text-black-50 fz-12">{{ $Lang['first_order_price'] ?? '' }}</label>
  </div>
  <ul class="text-black-50 fz-12">
<li class="mb-2">{{ $Lang['ordering_time'] ?? '' }}： {{ date("Y-m-d H:i", is_numeric(($Detail['host_data']['regdate'] ?? null)) ? (int)($Detail['host_data']['regdate'] ?? null) : (int)strtotime((string)($Detail['host_data']['regdate'] ?? null))) }}</li>

<li>{{ $Lang['due_date'] ?? '' }}：
  @if(($Renew['host']['status'] ?? null) === 'Unpaid')-
  @else
@if(($Detail['host_data']['nextduedate'] ?? null) && ($Detail['host_data']['billingcycle'] ?? null) != 'free' &&
($Detail['host_data']['billingcycle'] ?? null) != 'onetime')
  {{ date("Y-m-d H:i", is_numeric(($Detail['host_data']['nextduedate'] ?? null)) ? (int)($Detail['host_data']['nextduedate'] ?? null) : (int)strtotime((string)($Detail['host_data']['nextduedate'] ?? null))) }}@else
  {{ $Lang['not_due'] ?? '' }}@endif
  @endif
</li>

  </ul>
</div>
<hr>
@if(($Renew['host']['billingcycle'] ?? null) != 'free')
<div class="font-weight-bold text-dark fs-14 mb-3">{{ (($Renew['host']['status'] ?? null) == 'Unpaid' ? ($Lang['payment_information'] ?? null) : ($Lang['renewal_information'] ?? null) ?? null) }}</div>
<div>
  <label class="text-black-50 fs-12 mr-2">{{ $Lang['pay_price'] ?? '' }}</label>
  <span class="font-weight-bold text-dark fs-14">{{ $Renew['currency']['prefix'] ?? '' }}{{ $Renew['host']['firstpaymentamount'] ?? '' }}</span>
</div>
<div class="mb-2">
  <label class="text-black-50 fs-12 mr-2">{{ $Lang['payment_cycle'] ?? '' }}</label>
  @if(($Renew['host']['status'] ?? null) == 'Unpaid')
  <span class="font-weight-bold text-dark fs-14">{{ $Renew['host']['billingcycle_zh'] ?? '' }}</span>
  @endif
  @if(($Renew['host']['status'] ?? null) == 'Paid')
  <select class="form-control form-control-sm w-50 d-inline-block" name="" id="">
@foreach(($Renew['cycle'] ?? []) as $cycle)
<option value="{{ $cycle['billingcycle'] ?? '' }}">{{ $cycle['billingcycle_zh'] ?? '' }}</option>
@endforeach
  </select>
  @endif
</div>
@if(($Renew['host']['billingcycle'] ?? null) != 'onetime' && ($Renew['host']['status'] ?? null) == 'Paid' && ($Renew['host']['billingcycle'] ?? null) != 'free')
<div>
  <label class="text-black-50 fs-12 mr-2">{{ $Lang['automatic_balance_renewal'] ?? '' }}</label>
  <div class="d-inline-block custom-control custom-switch custom-switch-md" dir="ltr">
<input type="checkbox" class="custom-control-input" id="automaticRenewal" onchange="automaticRenewal('{!! Theme::jsFragment(($themeQuery['id'] ?? null)) !!}')" {{ (($Detail['host_data']['initiative_renew'] ?? null) !=0) ? ('checked ') : '' }}>
<label class="custom-control-label" for="automaticRenewal"></label>
  </div>
</div>
@endif
<div>
  @if(($Renew['host']['status'] ?? null) == 'Paid')
  <span class="bg-primary px-3 py-1 pointer rounded-sm text-white" id="renew" onclick="renew($(this), '{!! Theme::jsFragment(($themeQuery['id'] ?? null)) !!}')">{{ $Lang['immediate_renewal'] ?? '' }}</span>
  @endif
</div>
@endif
<!-- end:非免费 -->
  </div>
</div>
<div class="col-12">
  <div class="card card_body p-4">
<ul class="nav nav-tabs nav-tabs-custom" role="tablist">
  <li class="nav-item" onclick="getRechargeList('{!! Theme::jsFragment(($themeQuery['id'] ?? null)) !!}')">
<a class="nav-link active" data-toggle="tab" href="#transaction" role="tab">  
  <span>{{ $Lang['transaction_records'] ?? '' }}</span>
</a>
  </li>
  
  @if(($Detail['host_data']['allow_upgrade_config'] ?? null) || ($Detail['host_data']['allow_upgrade_product'] ?? null))
  <li class="nav-item">
<a class="nav-link" data-toggle="tab" href="#downgrade" role="tab">
  <span>{{ $Lang['upgrade_downgrade'] ?? '' }}</span>
</a>
  </li>
  @endif
  
  @if(($Detail['download_data'] ?? null))
  <li class="nav-item">
<a class="nav-link" data-toggle="tab" href="#filelist" role="tab">
  <span>{{ $Lang['file_download'] ?? '' }}</span>
</a>
  </li>
  @endif

  @foreach(($Detail['module_client_area'] ?? []) as $item)

  <li class="nav-item">

<a class="nav-link" data-toggle="tab" href="#module_client_area_{{ $item['key'] ?? '' }}" role="tab">

  <!-- <span class="d-block d-sm-none"><i class="fas fa-cog"></i></span> -->

  <span>{{ $item['name'] ?? '' }}</span>

</a>

  </li>

  @endforeach
  
  <li class="nav-item" onclick="getLogList('{!! Theme::jsFragment(($themeQuery['id'] ?? null)) !!}')">
<a class="nav-link" data-toggle="tab" href="#log" role="tab">
  <span>{{ $Lang['journal'] ?? '' }}</span>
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
  <!-- <input type="text" class="form-control form-control-sm" id="logsearchInp" placeholder="{{ $Lang['search_by_keyword'] ?? '' }}"> -->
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
<span>{{ $Lang['operation_time'] ?? '' }}</span>
<span class="text-black-50 d-inline-flex flex-column justify-content-center ml-1 offset-3">
  <i class="bx bx-caret-up"></i>
  <i class="bx bx-caret-down"></i>
</span>
  </th>
  <th class="pointer" prop="detail">
<span>{{ $Lang['operation_details'] ?? '' }}</span>
<span class="text-black-50 d-inline-flex flex-column justify-content-center ml-1 offset-3">
  <i class="bx bx-caret-up"></i>
  <i class="bx bx-caret-down"></i>
</span>
  </th>
  <th class="pointer" prop="type">
<span>{{ $Lang['operator'] ?? '' }}</span>
<span class="text-black-50 d-inline-flex flex-column justify-content-center ml-1 offset-3">
  <i class="bx bx-caret-up"></i>
  <i class="bx bx-caret-down"></i>
</span>
  </th>
  <th class="pointer" prop="ip">
<span>{{ $Lang['ip_address'] ?? '' }}</span>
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
  <!-- @include('clientarea.includes.tablefooter') -->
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
placeholder="{{ $Lang['search_by_keyword'] ?? '' }}">
</div>
  </div>
</div>
  </div>
  <div class="table-responsive">
<table class="table mb-0">
  <thead class="{{ ($Night) ? '' : ('thead-light') }}">
<tr>
  <th>{{ $Lang['payment_time'] ?? '' }}</th>
  <th>{{ $Lang['source'] ?? '' }}</th>
  <th>{{ $Lang['payment_amount'] ?? '' }}</th>
  <th>{{ $Lang['serial_number'] ?? '' }}</th>
  <th>{{ $Lang['payment_method'] ?? '' }}</th>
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
  <!-- @include('clientarea.includes.tablefooter') -->
</div>
  </div>
  <div class="tab-pane" id="filelist" role="tabpanel">
<div class="table-container">
  <div class="table-responsive">
<table class="table table-centered table-nowrap table-hover mb-0">
  <thead>
<tr>
  <th scope="col">{{ $Lang['file_name'] ?? '' }}</th>
  <th scope="col">{{ $Lang['upload_time'] ?? '' }}</th>
  <th scope="col" colspan="2">{{ $Lang['amount_downloads'] ?? '' }}</th>
</tr>
  </thead>
  <tbody>
@if(($Detail['download_data'] ?? null))
@foreach(($Detail['download_data'] ?? []) as $item)
<tr>
  <td>
<a href="{{ Theme::url(($item['down_link'] ?? null), false) }}" class="text-dark font-weight-medium">
  <i class="mdi mdi-folder font-size-16 text-warning mr-2"></i>
  {{ $item['title'] ?? '' }}</a>
  </td>
  <td>{{ date('Y-m-d H:i', is_numeric(($item['create_time'] ?? null)) ? (int)($item['create_time'] ?? null) : (int)strtotime((string)($item['create_time'] ?? null))) }}</td>
  <td>{{ $item['downloads'] ?? '' }}</td>
  <td>
<div class="dropdown">
  <a href="{{ Theme::url(($item['down_link'] ?? null), false) }}" class="font-size-16 text-primary">
<i class="bx bx-cloud-download"></i>
  </a>
</div>
  </td>
</tr>
@endforeach
@else
<tr>
  <td colspan="12">
<div class="no-data">{{ $Lang['nothing'] ?? '' }}</div>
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
<h5>{{ $Lang['upgrade_downgrade'] ?? '' }}</h5>
  </div>
  <div class="col-md-6">
<span class="text-muted ">{{ $Lang['upgrade_downgrade_two'] ?? '' }}</span>
  </div>
  <div class="col-md-3">
<button type="button" class="btn btn-primary waves-effect waves-light float-right"
  id="upgradeProductBtn" onclick="upgradeProduct($(this), '{!! Theme::jsFragment(($themeQuery['id'] ?? null)) !!}')">{{ $Lang['upgrade_downgrade'] ?? '' }}</button>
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
<span class="text-muted ">{{ $Lang['upgrade_downgrade_description'] ?? '' }}</span>
  </div>
  <div class="col-md-3">
<button type="button" class="btn btn-primary waves-effect waves-light float-right"
  id="upgradeConfigBtn" onclick="upgradeConfig($(this), '{!! Theme::jsFragment(($themeQuery['id'] ?? null)) !!}')">{{ $Lang['upgrade_downgrade_options'] ?? '' }}</button>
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
<div class="tab-pane" role="tabpanel" id="module_client_area_{{ $item['key'] ?? '' }}">
  <div style="min-height: 550px;width:100%">
<script>
  $.ajax({
url : '/provision/custom/content?id={!! Theme::jsFragment(($themeQuery['id'] ?? null)) !!}&key={!! Theme::jsFragment(($item['key'] ?? null)) !!}&date='+Date.parse(new Date()) 
,type : 'get'
,success : function(res) {
$('#module_client_area_{!! Theme::jsFragment(($item['key'] ?? null)) !!} > div').html(res);
}
  })
</script>
  </div>
  <!-- <iframe src="/provision/custom/content?id={{ $themeQuery['id'] ?? '' }}&key={{ $item['key'] ?? '' }}"
onload="this.height=$($('.main-content .card-body')[1]).height()-72" frameborder="0"
width="100%"></iframe> -->
  <!-- <iframe src="/provision/custom/content?id={{ $themeQuery['id'] ?? '' }}&key={{ $item['key'] ?? '' }}"
frameborder="0" width="100%" style="min-height: 550px;"></iframe> -->

</div>

  @endforeach
</div>

  </div>
</div>
  </div>
</div>

<script src="@themeAsset('assets/legacy-default/libs/clipboard/clipboard.min.js')"></script>
<script>
  $(function () {
getLogList('{!! Theme::jsFragment(($themeQuery['id'] ?? null)) !!}')

if ('{!! Theme::jsFragment(($Detail['module_power_status'] ?? null)) !!}' == '1') {
  getNewStatus('{!! Theme::jsFragment(($themeQuery['id'] ?? null)) !!}')
}
  })
  // 复制授权码
  var clipboard = new ClipboardJS('.btn-copy', {
text: function (trigger) {
  return $('#copyCodeContent').text()
}
  });
  clipboard.on('success', function (e) {
toastr.success('{!! Theme::jsFragment(($Lang['copy_succeeded'] ?? null)) !!}');
  })

  $('#transactionsearchInp').on('keydown', function (e) {
if (e.keyCode == 13) {
  getRechargeList('{!! Theme::jsFragment(($themeQuery['id'] ?? null)) !!}')
}
  })

</script>