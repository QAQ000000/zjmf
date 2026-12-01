@extends($themeLayout ?? 'clientarea.layouts.fragment')
@section('content')

@include('clientarea.includes.tablestyle')

@include('clientarea.includes.deleteConfirm')
<style>
  .pb-md-36, .py-md-36 {
padding-bottom: 9rem!important;
  }
  .pt-md-36, .py-md-36 {
padding-top: 9rem!important;
  }
  .pb-md-30, .py-md-30 {
padding-bottom: 7.5rem!important;
  }
  .pt-md-30, .py-md-30 {
padding-top: 7.5rem!important;
  }
  .text-dark-50 {
color: #7e8299!important;
  }
  .mb-10, .my-10 {
margin-bottom: 2.5rem!important;
  }
  .border-right-md {
border-right: 1px solid #ebedf3!important;
  }

  .pl-md-5, .px-md-5 {
padding-left: 1.25rem!important;
  }

  .pb-9, .py-9 {
  padding-bottom: 2.25rem!important;
  }
  .pt-1, .py-1 {
  padding-top: .25rem!important;
  }
  .table.noborr thead th{
border: none;
  }
  .box{
width:100%;
height: auto;
background:#fff;
border-radius:6px;
padding: 1.25rem;
font-size:.875rem;
  }
  .head-img {
height:4.4rem;
  }
  .btnWidth{
width: 7rem
  }
  .text-style{
text-align: center;
display: inline-block;
font-weight: bold
  }
  .text-img-center{
padding-top: 1.25rem
  }
</style>
<div class="box" id="pdfCentent">
  <div class="col-md-12">
<header>
  <div class="row align-items-center">
<div class="col-sm-7 text-center text-sm-left mb-3 mb-sm-0"> 
  @if(($Setting['logo_url_bill'] ?? null) !='')
  <img class="head-img" src="{{ \App\Services\Theme\ThemeOutput::url((($Setting['logo_url_bill'] ?? null) ?? null), true) }}"> 
  @else()
<img class="head-img" src="{{ \App\Services\Theme\ThemeOutput::url((($Setting['system_url'] ?? null) ?? null), true) }}/static/images/logo.png">
  @endif()
</div>
<div class="col-sm-5 text-center text-sm-right">
  @if(($ViewBilling['detail']['status'] ?? null) == 'Paid')
  <p class="mb-0"><h3 class="text-success btnWidth text-style text-img-center">{{ (($Lang['paid'] ?? null) ?? null) }}</h3></p>
<p class="mb-0" style="display: none;"><button class="btn btn-primary btnWidth" id="payamount" onclick="javascript: payamount({{ \App\Services\Theme\ThemeOutput::json((($Pay['invoiceid'] ?? null) ?? null)) }});">{{ (($Lang['pay_immediately'] ?? null) ?? null) }}</button></p>

  @elseif(($ViewBilling['detail']['status'] ?? null) == 'Unpaid')
  <p class="mb-0"><h3 class="text-danger btnWidth text-style" style="margin-bottom:.25rem">{{ (($Lang['unpaid'] ?? null) ?? null) }}</h3></p>
<p class="mb-0"><button class="btn btn-primary btnWidth" id="payamount" onclick="javascript: payamount({{ \App\Services\Theme\ThemeOutput::json((($Pay['invoiceid'] ?? null) ?? null)) }});">{{ (($Lang['pay_immediately'] ?? null) ?? null) }}</button></p>
  @elseif(($ViewBilling['detail']['status'] ?? null) == 'Cancelled')
<p class="mb-0"><h5 class="text-success btnWidth text-style text-img-center">{{ (($Lang['cancelled'] ?? null) ?? null) }}</h5></p>
  @elseif(($ViewBilling['detail']['status'] ?? null) == 'Refunded')
<p class="mb-0"><h5 class="text-success btnWidth text-style text-img-center">{{ (($Lang['refunded'] ?? null) ?? null) }}</h5></p>
  @endif()
</div>
  </div>
  <hr>
</header>
<main>
  <div class="row">
<div class="col-sm-6 text-sm-right order-sm-1"> <strong>{{ (($Lang['payee_information'] ?? null) ?? null) }}:</strong>
  <address>
{{ (($ViewBilling['payee'] ?? null) ?? null) }}  </address>
</div>
<div class="col-sm-6 order-sm-0"> <strong>{{ (($Lang['payer_information'] ?? null) ?? null) }}:</strong>
  <address>
{{ (($ViewBilling['detail']['companyname'] ?? null) ?? null) }}<br>
  {{ (($Lang['full_name'] ?? null) ?? null) }}：{{ (($ViewBilling['detail']['username'] ?? null) ?? null) }}<br>
  {{ (($Lang['telephone'] ?? null) ?? null) }}：@if(($ViewBilling['detail']['phonenumber'] ?? null) == "")-
@else(){{ (($ViewBilling['detail']['phonenumber'] ?? null) ?? null) }}@endif()
  </address>
</div>
  </div>
  <div class="row">
<div class="col-sm-6"> <strong>{{ (($Lang['creation_time'] ?? null) ?? null) }}:</strong><br>
  <span> {{ date("Y-m-d H:i:s", is_numeric((($ViewBilling['detail']['create_time'] ?? null) ?? null)) ? (int)(($ViewBilling['detail']['create_time'] ?? null) ?? null) : (int)strtotime((string)(($ViewBilling['detail']['create_time'] ?? null) ?? null))) }} </span> <br>
  <br>
</div>
  </div>
  <div class="card">
<div class="card-body p-0">
  <div class="table-responsive" style="min-height:auto;border-radius: 0px 0px calc(.25rem - 1px) calc(.25rem - 1px);">
<table class="table mb-0" style="border:#ddd 1px solid">
  <thead class="card-header px-3">
<tr>
  <td class="border-top-0" style="width:80%"><strong>{{ (($Lang['bill_details'] ?? null) ?? null) }}</strong></td>
  <td class="text-center border-top-0" style="width:5%"><strong>{{ (($Lang['table_title_divert_type'] ?? null) ?? null) }}</strong></td>
  <td class="text-center border-top-0" style="width:15%"><strong>{{ (($Lang['amount_money'] ?? null) ?? null) }}</strong></td>
</tr>
  </thead>
  <tbody>
  @foreach((($ViewBilling['invoice_items'] ?? null) ?? []) as $item)
<tr>
  <td>
@foreach((explode("\n", ($item['description'] ?? null)) ?? []) as $desc)
  <div>{{ ($desc ?? null) }}</div>
@endforeach()
  </td>
  <td class="text-center">{{ (($item['type_zh'] ?? null) ?? null) }}</td>
  <td class="text-center">{{ (($ViewBilling['currency']['prefix'] ?? null) ?? null) }}{{ (($item['amount'] ?? null) ?? null) }}{{ (($ViewBilling['currency']['suffix'] ?? null) ?? null) }}</td>
</tr>
  @endforeach()
  </tbody>
<tfoot class="card-footer">
  <tr>
  <td class="text-left"></td>
  <td class="text-center"><strong>{{ (($Lang['total'] ?? null) ?? null) }}</strong></td>
  <td class="text-center"><strong>{{ (($ViewBilling['currency']['prefix'] ?? null) ?? null) }}{{ (($Pay['total'] ?? null) ?? null) }}{{ (($ViewBilling['currency']['suffix'] ?? null) ?? null) }}</strong></td>
</tr>
</tfoot>
</table>
  </div>
</div>
  </div>
  <br>
  @if(($ViewBilling['detail']['status'] ?? null) == 'Paid' || ($ViewBilling['detail']['status'] ?? null) == 'Refunded')
  <div class="table-responsive d-print-none" style="min-height:auto;">
<table class="table table-bordered">
  @if(($ViewBilling['accounts'] ?? null))
  <thead>
<tr>
  <td class="text-center"><strong>{{ (($Lang['transaction_serial_number'] ?? null) ?? null) }}</strong></td>
  <td class="text-center"><strong>{{ (($Lang['amount_money'] ?? null) ?? null) }}</strong></td>
  <td class="text-center"><strong>{{ (($Lang['payment_zh'] ?? null) ?? null) }}</strong></td>
  <td class="text-center"><strong>{{ (($Lang['payment_time'] ?? null) ?? null) }}</strong></td>
</tr>
  </thead>
  <tbody>
@foreach((($ViewBilling['accounts'] ?? null) ?? []) as $var)
  <tr>
<td class="text-center">{{ (($var['trans_id'] ?? null) ?? null) }}</td>
<td class="text-center">{{ (($ViewBilling['currency']['prefix'] ?? null) ?? null) }}{{ (($var['amount_in'] ?? null) ?? null) }}{{ (($ViewBilling['currency']['suffix'] ?? null) ?? null) }}</td>
<td class="text-center">{{ (($var['gateway'] ?? null) ?? null) }}</td>
<td class="text-center">{{ date("Y-m-d H:i:s", is_numeric((($var['pay_time'] ?? null) ?? null)) ? (int)(($var['pay_time'] ?? null) ?? null) : (int)strtotime((string)(($var['pay_time'] ?? null) ?? null))) }}</td>
  </tr>
@endforeach()
  </tbody>
  @endif()
</table>
  </div>
  @endif()
</main>
  <!-- Footer -->
  <footer class="text-center">
<div class="btn-group btn-group-sm d-print-none"> <a href="javascript:window.print()" class="btn btn-light border text-black-50 shadow-none printicon"><i class="fa fa-print"></i> Print</a> <a href="#" class="btn btn-light border text-black-50 shadow-none pdfdownload"><i class="fa fa-download"></i> Download</a> </div>
  </footer>
  </div>
</div>
@include('clientarea.includes.paymodal')
<script src="@themeAsset('assets/libs/html2canvas/html2canvas.min.js')"></script>
<script src="@themeAsset('assets/libs/jspdf/jspdf.umd.min.js')"></script>
<script>
  /* 原HTML代码
  <div class="card card-custom position-relative overflow-hidden col-md-9" id="pdfCentent">
  <!--begin::Shape-->
  <div class="position-absolute opacity-30" style="left:0;z-index:1">
<span class="svg-icon svg-icon-10x svg-logo-white">
  <!--begin::Svg Icon | path:/metronic/theme/html/demo1/dist/assets/media/svg/shapes/abstract-8.svg-->
  <svg xmlns="http://www.w3.org/2000/svg" width="176" height="165" viewBox="0 0 176 165" fill="none">
<g clip-path="url(#clip0)">
  <path d="M-10.001 135.168C-10.001 151.643 3.87924 165.001 20.9985 165.001C38.1196 165.001 51.998 151.643 51.998 135.168C51.998 118.691 38.1196 105.335 20.9985 105.335C3.87924 105.335 -10.001 118.691 -10.001 135.168Z" fill="#AD84FF"></path>
  <path d="M28.749 64.3117C28.749 78.7296 40.8927 90.4163 55.8745 90.4163C70.8563 90.4163 83 78.7296 83 64.3117C83 49.8954 70.8563 38.207 55.8745 38.207C40.8927 38.207 28.749 49.8954 28.749 64.3117Z" fill="#AD84FF"></path>
  <path d="M82.9996 120.249C82.9996 144.964 103.819 165 129.501 165C155.181 165 176 144.964 176 120.249C176 95.5342 155.181 75.5 129.501 75.5C103.819 75.5 82.9996 95.5342 82.9996 120.249Z" fill="#AD84FF"></path>
  <path d="M98.4976 23.2928C98.4976 43.8887 115.848 60.5856 137.249 60.5856C158.65 60.5856 176 43.8887 176 23.2928C176 2.69692 158.65 -14 137.249 -14C115.848 -14 98.4976 2.69692 98.4976 23.2928Z" fill="#AD84FF"></path>
  <path d="M-10.0011 8.37466C-10.0011 20.7322 0.409554 30.7493 13.2503 30.7493C26.0911 30.7493 36.5 20.7322 36.5 8.37466C36.5 -3.98287 26.0911 -14 13.2503 -14C0.409554 -14 -10.0011 -3.98287 -10.0011 8.37466Z" fill="#AD84FF"></path>
  <path d="M-2.24881 82.9565C-2.24881 87.0757 1.22081 90.4147 5.50108 90.4147C9.78135 90.4147 13.251 87.0757 13.251 82.9565C13.251 78.839 9.78135 75.5 5.50108 75.5C1.22081 75.5 -2.24881 78.839 -2.24881 82.9565Z" fill="#AD84FF"></path>
  <path d="M55.8744 12.1044C55.8744 18.2841 61.0788 23.2926 67.5001 23.2926C73.9196 23.2926 79.124 18.2841 79.124 12.1044C79.124 5.92653 73.9196 0.917969 67.5001 0.917969C61.0788 0.917969 55.8744 5.92653 55.8744 12.1044Z" fill="#AD84FF"></path>
</g>
  </svg>
  <!--end::Svg Icon-->
</span>
  </div>
  <!--end::Shape-->
  <!--begin::Invoice header-->
  <div class="row justify-content-center py-8 px-8 py-md-36 px-md-0 bg-primary" style="position: relative;">
<div class="col-md-9">
  <div class="d-flex justify-content-between align-items-md-center flex-column flex-md-row" >
<div class="d-flex flex-column px-0 order-2 order-md-1" style="z-index:2">
  <span class="font-size-20 font-weight-bold text-white mb-3">{!! \App\Services\Theme\ThemeOutput::json((($ViewBilling['detail']['username'] ?? null) ?? null)) !!}</span>

  <span class="d-flex flex-column font-size-16 font-weight-bold text-white">
<span>{!! \App\Services\Theme\ThemeOutput::json((($ViewBilling['detail']['companyname'] ?? null) ?? null)) !!}</span>
<span>{!! \App\Services\Theme\ThemeOutput::json((($UserInfo['user']['address1'] ?? null) ?? null)) !!}</span>
  </span>
</div>
<h3 class="display-4 font-weight-bold text-white order-1 order-md-2">
@if(($Pay['PayStatus'] ?? null)=='Paid')
{!! \App\Services\Theme\ThemeOutput::json((($Lang['paid'] ?? null) ?? null)) !!}@else()
{!! \App\Services\Theme\ThemeOutput::json((($Lang['unpaid'] ?? null) ?? null)) !!}@endif()
</h3>
  </div>
</div>

<i class="bx bx-cloud-download text-white fs-24 pdfdownload pointer" style="position: absolute;right: 20px;bottom: 20px;"></i>
  </div>
  
  <!-- 下载pdf -->
  <!-- <div class="text-right pt-4" style="min-height: 43px;">
<span class="pdfdownload pointer">
  <i class="bx bx-cloud-download"></i>
  下载
</span>
  </div> -->
  
  <!--end::Invoice header-->
  <div class="row justify-content-center py-8 px-8 py-md-30 px-md-0">
<div class="col-md-9">
  <!--begin::Invoice body-->
  <div class="row pb-26">
<div class="col-md-3 border-right-md pr-md-10 py-md-10">
  <!--begin::Invoice To-->
  <div class="text-dark-50 font-size-lg font-weight-bold mb-3">{!! \App\Services\Theme\ThemeOutput::json((($Lang['payment_to'] ?? null) ?? null)) !!}:</div>
  <div class="font-size-lg font-weight-bold mb-10">{!! \App\Services\Theme\ThemeOutput::json((($ViewBilling['payee'] ?? null) ?? null)) !!}</div>
  <!--end::Invoice To-->
  <!--begin::Invoice No-->
  <div class="text-dark-50 font-size-lg font-weight-bold mb-3">{!! \App\Services\Theme\ThemeOutput::json((($Lang['payment_method'] ?? null) ?? null)) !!}:</div>
  <div class="font-size-lg font-weight-bold mb-10">{!! \App\Services\Theme\ThemeOutput::json((($ViewBilling['detail']['payment_zh'] ?? null) ?? null)) !!}</div>
  <!--end::Invoice No-->
  <!--begin::Invoice Date-->
  <div class="text-dark-50 font-size-lg font-weight-bold mb-3">{!! \App\Services\Theme\ThemeOutput::json((($Lang['billing_time'] ?? null) ?? null)) !!}:</div>
  <div class="font-size-lg font-weight-bold">@if(($ViewBilling['detail']['paid_time'] ?? null))
  {!! \App\Services\Theme\ThemeOutput::json(date("Y-m-d H:i:s", is_numeric((($ViewBilling['detail']['paid_time'] ?? null) ?? null)) ? (int)(($ViewBilling['detail']['paid_time'] ?? null) ?? null) : (int)strtotime((string)(($ViewBilling['detail']['paid_time'] ?? null) ?? null)))) !!}<br><br>
@else()
  -
@endif()</div>
  <!--end::Invoice Date-->
</div>
<div class="col-md-9 py-10 pl-md-10">
  <div class="table-responsive">
<table class="table noborr">
  <colgroup>
<col width="80px">
<col >
<col width="120px">
  </colgroup>
  <thead>
<tr>
  <th class="pt-1 pb-9 pl-0 pl-md-5 font-weight-bolder text-muted font-size-lg text-uppercase">{!! \App\Services\Theme\ThemeOutput::json((($Lang['type'] ?? null) ?? null)) !!}</th>
  <th class="pt-1 pb-9 text-left font-weight-bolder text-muted font-size-lg text-uppercase">{!! \App\Services\Theme\ThemeOutput::json((($Lang['project'] ?? null) ?? null)) !!}</th>
  <th class="pt-1 pb-9 text-right font-weight-bolder text-muted font-size-lg text-uppercase">{!! \App\Services\Theme\ThemeOutput::json((($Lang['amount_money'] ?? null) ?? null)) !!}</th>
</tr>
  </thead>
  <tbody>
  @foreach((($ViewBilling['invoice_items'] ?? null) ?? []) as $item)
  <tr>
  <td class="font-weight-bold pl-0 pl-md-5 pt-7 d-flex align-items-center">{!! \App\Services\Theme\ThemeOutput::json((($item['type_zh'] ?? null) ?? null)) !!}</td>
  <td class="text-left pt-7">
  @foreach((explode("\n", ($item['description'] ?? null)) ?? []) as $desc)
<div class="font-weight-bold">{!! \App\Services\Theme\ThemeOutput::json(($desc ?? null)) !!}</div>
  @endforeach()</td>
  <td class="text-right pt-7 font-weight-bold">{!! \App\Services\Theme\ThemeOutput::json((($ViewBilling['currency']['prefix'] ?? null) ?? null)) !!}{!! \App\Services\Theme\ThemeOutput::json((($item['amount'] ?? null) ?? null)) !!}{!! \App\Services\Theme\ThemeOutput::json((($ViewBilling['currency']['suffix'] ?? null) ?? null)) !!}</td>
  </tr>
  @endforeach()
  
  </tbody>
</table>
  </div>
</div>
  </div>
  <!--end::Invoice body-->
  

  @if(($ViewBilling['accounts'] ?? null))
  <div class="table-responsive mt-3">
  <table class="table table-bordered mb-0">

  <thead>
  <tr>
  <th>{!! \App\Services\Theme\ThemeOutput::json((($Lang['transaction_date'] ?? null) ?? null)) !!}</th>
  <th>{!! \App\Services\Theme\ThemeOutput::json((($Lang['payment_method'] ?? null) ?? null)) !!}</th>
  <th>{!! \App\Services\Theme\ThemeOutput::json((($Lang['transaction_serial_number'] ?? null) ?? null)) !!}</th>
  <th>{!! \App\Services\Theme\ThemeOutput::json((($Lang['amount_money'] ?? null) ?? null)) !!}</th>
  </tr>
  </thead>
  <tbody>
@foreach((($ViewBilling['accounts'] ?? null) ?? []) as $accounts)
  <tr class="table-light">
  <td>{!! \App\Services\Theme\ThemeOutput::json(date("Y-m-d H:i:s", is_numeric((($accounts['pay_time'] ?? null) ?? null)) ? (int)(($accounts['pay_time'] ?? null) ?? null) : (int)strtotime((string)(($accounts['pay_time'] ?? null) ?? null)))) !!}</td>
  <td>{!! \App\Services\Theme\ThemeOutput::json((($accounts['gateway'] ?? null) ?? null)) !!}</td>
  <td>@if(($accounts['trans_id'] ?? null)){!! \App\Services\Theme\ThemeOutput::json((($accounts['trans_id'] ?? null) ?? null)) !!}@else()-@endif()</td>
  <td>{!! \App\Services\Theme\ThemeOutput::json((($accounts['amount_in'] ?? null) ?? null)) !!}</td>
  </tr>
@endforeach()

  </tbody>
  </table>
  </div>
  @endif()
</div>
  </div>


  
  
</div>




<div class="col-sm-3">
<div class="card">
<div class="card-body">
  
   <div id="pay-content">

</div>
</div>
</div>
</div>
  */
</script>

<script>
  var _url = '';

  $(function() {
$(document).on('click', '.pdfdownload', function () {
  let targetElement = document.getElementById('pdfCentent')
  let scrollHeight = targetElement.getBoundingClientRect().top + window.scrollY;
  window.scroll({
top: scrollHeight
  });
  $(this).hide();
  $(".printicon").hide();
  setTimeout(function(){
$(".pdfdownload").show();
$(".printicon").show();
  }, 100);
  toastr.success('{!! \App\Services\Theme\ThemeOutput::jsFragment((($Lang['please_wait_while_building'] ?? null) ?? null)) !!}...')
  html2canvas(document.getElementById('pdfCentent'), {
allowTaint: true
  }).then(function (canvas) {
let contentWidth = canvas.width
let contentHeight = canvas.height
let pageHeight = contentWidth / 592.28 * 841.89
let leftHeight = contentHeight
let position = 0
let imgWidth = 595.28
let imgHeight = 592.28 / contentWidth * contentHeight
let pageData = canvas.toDataURL('image/jpeg', 1.0)
let PDF = new jsPDF('', 'pt', 'a4')
if (leftHeight < pageHeight) {
  PDF.addImage(pageData, 'JPEG', 0, 0, imgWidth, imgHeight)
} else {
  while (leftHeight > 0) {
PDF.addImage(pageData, 'JPEG', 0, position, imgWidth, imgHeight)
leftHeight -= pageHeight
position -= 841.89
if (leftHeight > 0) {
  PDF.addPage()
}
  }
}
PDF.save('{!! \App\Services\Theme\ThemeOutput::jsFragment((($Lang['bill'] ?? null) ?? null)) !!}#{!! \App\Services\Theme\ThemeOutput::jsFragment((($themeQuery['id'] ?? null) ?? null)) !!}_' + new Date().getTime())
  })
});
  })
</script>
<script>
  function getQueryString(name) {
var reg = new RegExp("(^|&)" + name + "=([^&]*)(&|$)", "i");
var r = window.location.search.substr(1).match(reg);
if (r != null) return unescape(r[2]);
return null;
  }

  window.onload = function() {
//来自购物车页面就自动唤醒支付窗口
var wakeup = getQueryString("wakeup");
if (wakeup == 1) {
$("#payamount").click();
var payStatus = '{!! \App\Services\Theme\ThemeOutput::jsFragment((($ViewBilling['detail']['status'] ?? null) ?? null)) !!}';
if(payStatus == 'Paid'){
  setTimeout(function () {
$('#pay').hide();
$('.modal-backdrop').hide();
let invoiceid = '{!! \App\Services\Theme\ThemeOutput::jsFragment((($Pay['invoiceid'] ?? null) ?? null)) !!}'
$.post('/check_order', {id:'{!! \App\Services\Theme\ThemeOutput::jsFragment((($Pay['invoiceid'] ?? null) ?? null)) !!}'},
function(data){
if(data.status==1000){
$("#myLargeModalLabel").html("账单 - "+invoiceid);
if (data.data){
location.href = data.data
} else if ('{!! \App\Services\Theme\ThemeOutput::jsFragment(($ReturnUrl ?? null)) !!}') {
location.href = '{!! \App\Services\Theme\ThemeOutput::jsFragment(($ReturnUrl ?? null)) !!}'
} else if ('{!! \App\Services\Theme\ThemeOutput::jsFragment((($ViewBilling['detail']['url'] ?? null) ?? null)) !!}') { // 账单有回跳地址 优先处理
location.href = '{!! \App\Services\Theme\ThemeOutput::jsFragment((($ViewBilling['detail']['url'] ?? null) ?? null)) !!}'
} else if ('{!! \App\Services\Theme\ThemeOutput::jsFragment((($ViewBilling['invoice_items']['0']['hid'] ?? null) ?? null)) !!}' == '0') {
location.href = 'service?groupid={!! \App\Services\Theme\ThemeOutput::jsFragment((($ViewBilling['invoice_items']['0']['groupid'] ?? null) ?? null)) !!}'
} else {
location.href = 'servicedetail?id={!! \App\Services\Theme\ThemeOutput::jsFragment((($ViewBilling['invoice_items']['0']['hid'] ?? null) ?? null)) !!}'
}
}

}
)
  },3000)
  }
}
  }
</script>
<script src="@themeAsset('assets/js/billing.js')"></script>

@endsection
