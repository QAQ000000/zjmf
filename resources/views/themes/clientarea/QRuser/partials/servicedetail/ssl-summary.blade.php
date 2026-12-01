@use('Illuminate\Support\Js', 'Js')

<body>
  <div class="card mb-4 bg-primary sslStatus mb-4">
<div class="card-body">
<div class="row align-items-center text-white" style="height: 100%;">
<div class="col-sm-12 col-md-4">
<div class="sslStatusOne">
  <div class="sslStatusOnediv">
<div>
<div>
<img src="/static/images/{{ $Detail['host_data']['domainstatus'] ?? '' }}.png" alt="">
</div>
</div>
<div class="sslStatusOne_status">
<span style="font-size: 20px;font-weight: bold;">{{ $Detail['host_data']['productname'] ?? '' }}</span>
<span class="badge badge-pill font-size-12 status-{{ strtolower((string)($Detail['host_data']['domainstatus'] ?? null)) }}">{{ $Detail['host_data']['domainstatus_desc'] ?? '' }}</span>
</div>
  </div>
  <div class="sslStatusOnedivTwo">
  @if(($Detail['host_data']['domainstatus'] ?? null) == 'Pending')
  <a href="#">
  <button type="button" style="width:80px;" class="btn btn-primary btn-sm waves-effect waves-light" onclick="payamount({{ Js::encode(($Detail['host_data']['invoice_id'] ?? null)) }});">去付款</button>
  </a>
  @endif
  <!-- 未使用 ->签发 -->
  @if(($Detail['host_data']['domainstatus'] ?? null) == 'Active')
  <a href="#">
  <button type="button" style="width:80px;" id="IssueBtn" class="btn btn-primary btn-sm waves-effect waves-light issueCertBtn">签发</button>
  </a>
  @endif

  @if((($Detail['host_data']['domainstatus'] ?? null) != 'Pending' && ($Detail['host_data']['domainstatus'] ?? null) != 'Active' && ($Detail['host_data']['domainstatus'] ?? null) != 'Deleted'))
  <a href="#">
  <button type="button" style="min-width:80px;" id="againIssueBtn" class="btn btn-primary btn-sm waves-effect waves-light issueCertBtn">重新签发</button>
  </a>
  @endif


  </div>
</div>
</div>
<div class="col-sm-12 col-md-4 ssl_domain">
<div class="sslStatusTwo">
<div class="sslStatusTwoDiv">
<div>域名</div>
<div class="poitner" id="ipdomainNames" @if(($Detail['host_data']['certssl_orderinfo']['domainNames'] ?? null)) data-toggle="modal" data-target="#sslIPdialog" @endif>
{{ (($Detail['host_data']['certssl_orderinfo']['used_domainNames'] ?? null) ?? '-' ?? null) }}@if((($Detail['host_data']['certssl_orderinfo']['domainNames'] ?? null)))
({{ (count(($Detail['host_data']['certssl_orderinfo']['domainNames_arr'] ?? null)) ?? null) }})
@endif
</div>
</div>
<div class="sslStatusTwoDiv">

@if((($Detail['host_data']['domainstatus'] ?? null) != 'Issue_Active' && ($Detail['host_data']['domainstatus'] ?? null) != 'Deleted' && ($Detail['host_data']['domainstatus'] ?? null) != 'Overdue_Active'))
<div>购买周期</div>
<div>
@foreach(($Detail['config_options'] ?? []) as $k => $val)
@if(($val['name_k'] ?? null) == 'certssl_cert_year')
{{ $val['sub_name'] ?? '' }}@endif
@endforeach
</div>
@else
<div>到期时间</div>
<div>
@if((($Detail['host_data']['domainstatus'] ?? null) == 'Deleted'))
已过期
@endif
@if((($Detail['host_data']['domainstatus'] ?? null) == 'Issue_Active' || ($Detail['host_data']['domainstatus'] ?? null) == 'Overdue_Active'))
{{ $Detail['host_data']['certssl_orderinfo']['due_time_day'] ?? '' }}天后到期
@endif
</div>
@endif
</div>
</div>
</div>
<!-- <div class="col-sm-12 col-md-4 ssl_operations" style="text-align: right;">
<div class="btn-group sslStatusThree">
<button type="button" class="btn btn-default dropdown-toggle btn-sm" data-toggle="dropdown">更多操作
  <span class="caret"></span>
</button>
<ul class="dropdown-menu ssl-more-operations" role="menu">
<li>
<a href="#">功能</a>
</li>
<li>
<a href="#">另一个功能</a>
</li>
<li>
<a href="#">其他</a>
</li>
<li class="divider"></li>
<li>
<a href="#">分离的链接</a>
</li>
</ul>
</div>
</div> -->
</div>
</div>
  </div>
  <!-- 订单详情  其他信息 -->
  <div class="row">
  <div class="col-sm-12 col-md-8">
  <div class="card">
  <div class="card-body ssl_detailDiv">
  <div style="background: #eff2f7;padding: 20px;">
<p class="ssl_p">证书信息</p>
<form class="form-horizontal" role="form">
  <div class="row">
  @foreach(($Detail['config_options'] ?? []) as $k => $val)
  @if(($val['name_k'] ?? null) != 'certssl_cert_year')
<div class="form-group ssl_orderDetail col-md-4 col-sm-12">
  <label class="control-label">{{ $val['name'] ?? '' }}：</label>
  <div>
<span>{{ $val['sub_name'] ?? '' }}</span>
  </div>
</div>
  @endif
  @endforeach
  </div>
</form>
  </div>
  <div style="margin-top: 20px;background: #eff2f7;padding: 20px;">
  <p class="ssl_p">订单信息</p>
  <form class="form-horizontal" role="form">
  <div class="form-group ssl_orderDetail">
<label class="control-label">订单号：</label>
<div>
  <span>{{ $Detail['host_data']['ordernum'] ?? '' }}</span>
</div>
  </div>
  <div class="row">
<div class="form-group ssl_orderDetail col-md-4 col-sm-12">
  <label class="control-label">订购时间：</label>
  <div>
<span>{{ date("Y-m-d H:i", is_numeric(($Detail['host_data']['regdate'] ?? null)) ? (int)($Detail['host_data']['regdate'] ?? null) : (int)strtotime((string)($Detail['host_data']['regdate'] ?? null))) }}</span>
  </div>
</div>
<div class="form-group ssl_orderDetail col-md-4 col-sm-12">
  <label class="control-label">签发时间：</label>
  <div>
<span>{{ (($Detail['host_data']['certssl_orderinfo']['issus_time'] ?? null) ?? '-' ?? null) }}</span>
  </div>
</div>
<div class="form-group ssl_orderDetail col-md-4 col-sm-12">
  <label class="control-label">到期时间：</label>
  <div>
<span>{{ (($Detail['host_data']['certssl_orderinfo']['due_time'] ?? null) ?? '-' ?? null) }}</span>
  </div>
</div>
  </div>
  <div class="form-group ssl_orderDetail">
<label class="control-label">客户备注：</label>
<div>
  <span>{{ $Detail['host_data']['remark'] ?? '' }}</span>
  <i class="bx bx-edit-alt pointer text-primary" data-toggle="modal"
  data-target="#sslOrderRemark"></i>
</div>
  </div>
  </form>
  </div>
  @if(($Detail['host_data']['domainstatus'] ?? null) != 'Pending' && ($Detail['host_data']['domainstatus'] ?? null) != 'Active')
  <div style="margin-top: 20px;background: #eff2f7;padding: 20px;">
<p class="ssl_p">其他信息</p>
<p style="padding-left: 12px;">联系人信息</p>
<form class="form-horizontal" role="form">
  <div class="row">
<div class="form-group ssl_orderDetail col-md-6 col-sm-12">
  <label class="control-label">姓名：</label>
  <div>
<span>{{ (($Detail['host_data']['certssl_orderinfo']['lastname'] ?? null) ?? '-' ?? null) }}{{ (($Detail['host_data']['certssl_orderinfo']['firstname'] ?? null) ?? '-' ?? null) }}</span>
  </div>
</div>
  <div class="form-group ssl_orderDetail col-md-6 col-sm-12">
<label class="control-label">部门(职位)：</label>
<div>
  <span>{{ (($Detail['host_data']['certssl_orderinfo']['position'] ?? null) ?? '-' ?? null) }}</span>
</div>
  </div>
  <div class="form-group ssl_orderDetail col-md-6 col-sm-12">
<label class="control-label">电子邮箱：</label>
<div>
  <span>{{ (($Detail['host_data']['certssl_orderinfo']['email'] ?? null) ?? '-' ?? null) }}</span>
</div>
  </div>
  <div class="form-group ssl_orderDetail col-md-6 col-sm-12">
<label class="control-label">联系电话：</label>
<div>
  <span>{{ (($Detail['host_data']['certssl_orderinfo']['telephone'] ?? null) ?? '-' ?? null) }}</span>
</div>
  </div>
  </div>
</form>
  @if((isset($Detail['host_data']['cert_pinfo']) && ($Detail['host_data']['cert_pinfo']['cert_type'] ?? null) != 'dv'))
  <p style="padding-left: 12px;">公司/组织信息</p>
  <form class="form-horizontal" role="form">
  <div class="row">
  <div class="form-group ssl_orderDetail col-md-6 col-sm-12">
  <label class="control-label">公司名称：</label>
  <div>
  <span>{{ (($Detail['host_data']['certssl_orderinfo']['orgName'] ?? null) ?? '-' ?? null) }}</span>
  </div>
  </div>
  <div class="form-group ssl_orderDetail col-md-6 col-sm-12">
  <label class="control-label">地址：</label>
  <div>
  <span>{{ (($Detail['host_data']['certssl_orderinfo']['country_name'] ?? null) ?? '-' ?? null) }}、{{ (($Detail['host_data']['certssl_orderinfo']['province'] ?? null) ?? '-' ?? null) }}、{{ (($Detail['host_data']['certssl_orderinfo']['locality'] ?? null) ?? '-' ?? null) }}</span>
  </div>
  </div>
  <div class="form-group ssl_orderDetail col-md-6 col-sm-12">
  <label class="control-label">邮政编码：</label>
  <div>
  <span>{{ (($Detail['host_data']['certssl_orderinfo']['postalCode'] ?? null) ?? '-' ?? null) }}</span>
  </div>
  </div>
  <div class="form-group ssl_orderDetail col-md-6 col-sm-12">
  <label class="control-label">联系电话：</label>
  <div>
  <span>{{ (($Detail['host_data']['certssl_orderinfo']['company_phone'] ?? null) ?? '-' ?? null) }}</span>
  </div>
  </div>
  <div class="form-group ssl_orderDetail col-md-6 col-sm-12">
  <label class="control-label">公司地址：</label>
  <div>
  <span>{{ (($Detail['host_data']['certssl_orderinfo']['address'] ?? null) ?? '-' ?? null) }}</span>
  </div>
  </div>
  </div>
@endif
  </div>
  @endif
  </div>
  </div>
  </div>
  <div class="col-sm-12 col-md-4">
<div class="card">
<div class="card-body">
<div>
<p class="ssl_p">快速上手</p>
<div class="stepDiv">
<div class="step
{{ (($Detail['host_data']['domainstatus'] ?? null) == 'Pending') ? (' sslIncompleteStep ') : '' }}{{ (($Detail['host_data']['domainstatus'] ?? null) == 'Active' || ($Detail['host_data']['domainstatus'] ?? null) == 'Cancelled' || ($Detail['host_data']['domainstatus'] ?? null) == 'Verifiy_Active') ? (' sslCurrentStep ') : '' }}{{ (($Detail['host_data']['domainstatus'] ?? null) != 'Pending' && ($Detail['host_data']['domainstatus'] ?? null) != 'Active' && ($Detail['host_data']['domainstatus'] ?? null) != 'Cancelled' && ($Detail['host_data']['domainstatus'] ?? null) != 'Verifiy_Active') ? (' sslCompletedStep ') : '' }}">
<div class="yuan">01</div>
<div class="stepContent">
<div style="font-size: 16px;font-weight: bold;">申请证书</div>
@if(($Detail['host_data']['domainstatus'] ?? null) != 'Pending')
@if(($Detail['host_data']['domainstatus'] ?? null) == 'Active')
<div class="stepContent_text">您可以点击签发开始进行证书申请</div>
@endif
@if(($Detail['host_data']['domainstatus'] ?? null) == 'Cancelled')
<div class="stepContent_text">您可以点击重新签发开始进行证书申请</div>
@endif
@if(($Detail['host_data']['domainstatus'] ?? null) == 'Verifiy_Active')
<div class="stepContent_text">请您尽快添加解析记录，CA扫描认证通过后即可发布证书</div>
@endif
@if(($Detail['host_data']['domainstatus'] ?? null) == 'Issue_Active' || ($Detail['host_data']['domainstatus'] ?? null) == 'Deleted')
<div class="stepContent_text">当前证书已于{{ (($Detail['host_data']['certssl_orderinfo']['issus_time'] ?? null) ?? '-' ?? null) }}签发成功</div>
@endif

<div>
@if(($Detail['host_data']['domainstatus'] ?? null) == 'Verifiy_Active')
<a href="#">
<button type="button" style="min-width:80px;" class="btn btn-ssl-b btn-sm waves-effect waves-light verifyDoamin" data-hostid="{{ $Detail['host_data']['id'] ?? '' }}">域名验证</button>
</a>
@endif
@if(($Detail['host_data']['domainstatus'] ?? null) == 'Active')
<a href="#">
  <button type="button" style="width:80px;" class="btn btn-ssl-b btn-sm waves-effect waves-light issueCertBtn">签发</button>
</a>
@endif
@if(($Detail['host_data']['domainstatus'] ?? null) == 'Cancelled')
<a href="#">
<button type="button" style="min-width:80px;" class="btn btn-ssl btn-sm waves-effect waves-light issueCertBtn">重新签发</button>
</a>
@endif
<!-- 待验证时才显示中止审核 中止审核的意思就是取消订单 -->
@if(($Detail['host_data']['domainstatus'] ?? null) == 'Verifiy_Active')
<a href="#">
<button type="button" style="min-width:80px;" class="btn btn-ssl btn-sm btn-outline-light" id="cancelIssueOrder">终止审核</button>
</a>
@endif
</div>
@endif
</div>
</div>
<div class="step
{{ (($Detail['host_data']['domainstatus'] ?? null) == 'Overdue_Active' || ($Detail['host_data']['domainstatus'] ?? null) == 'Issue_Active') ? (' sslCurrentStep ') : '' }}{{ (($Detail['host_data']['domainstatus'] ?? null) == 'Pending' || ($Detail['host_data']['domainstatus'] ?? null) == 'Active' || ($Detail['host_data']['domainstatus'] ?? null) == 'Cancelled' || ($Detail['host_data']['domainstatus'] ?? null) == 'Verifiy_Active') ? (' sslIncompleteStep ') : '' }}{{ (($Detail['host_data']['domainstatus'] ?? null) == 'Deleted') ? (' sslCompletedStep ') : '' }}">
<div class="yuan">02</div>
<div class="stepContent">
<div style="font-size: 16px;font-weight: bold;">使用证书</div>
@if(($Detail['host_data']['domainstatus'] ?? null) != 'Pending')
<div class="stepContent_text">您可以下载证书进行安装</div>
<div>
<a href="#">
<button type="button" style="min-width:80px;" class="btn btn-ssl-b btn-sm waves-effect waves-light" id="downSslCert">下载证书</button>
</a>
</div>
@endif
</div>
</div>
<div style="border-color: #fff;" class="step
{{ (($Detail['host_data']['domainstatus'] ?? null) == 'Deleted') ? (' sslCurrentStep ') : '' }}{{ (($Detail['host_data']['domainstatus'] ?? null) != 'Deleted') ? (' sslIncompleteStep ') : '' }}">
<div class="yuan">03</div>
<div class="stepContent">
<div style="font-size: 16px;font-weight: bold;">证书过期</div>
@if(($Detail['host_data']['domainstatus'] ?? null) != 'Pending')
<div class="stepContent_text">证书到期后重新购买即可！</div>
@endif
</div>
</div>
</div>
</div>
</div>
</div>
  </div>
  </div>
