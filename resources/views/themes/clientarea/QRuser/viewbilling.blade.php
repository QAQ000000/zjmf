@use('Illuminate\Support\Js', 'Js')
@use('App\Services\Theme\ThemeOutput', 'Theme')
@extends($themeLayout ?? 'theme::layouts.fragment')
@section('content')

@include('theme::includes.tablestyle')

@include('theme::includes.deleteConfirm')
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
  <img class="head-img" src="{{ Theme::url(($Setting['logo_url_bill'] ?? null), true) }}"> 
  @else
<img class="head-img" src="{{ Theme::url(($Setting['system_url'] ?? null), true) }}/static/images/logo.png">
  @endif
</div>
<div class="col-sm-5 text-center text-sm-right">
  @if(($ViewBilling['detail']['status'] ?? null) == 'Paid')
  <p class="mb-0"><h3 class="text-success btnWidth text-style text-img-center">{{ $Lang['paid'] ?? '' }}</h3></p>
<p class="mb-0" style="display: none;"><button class="btn btn-primary btnWidth" id="payamount" onclick="javascript: payamount({{ Js::encode(($Pay['invoiceid'] ?? null)) }});">{{ $Lang['pay_immediately'] ?? '' }}</button></p>

  @elseif(($ViewBilling['detail']['status'] ?? null) == 'Unpaid')
  <p class="mb-0"><h3 class="text-danger btnWidth text-style" style="margin-bottom:.25rem">{{ $Lang['unpaid'] ?? '' }}</h3></p>
<p class="mb-0"><button class="btn btn-primary btnWidth" id="payamount" onclick="javascript: payamount({{ Js::encode(($Pay['invoiceid'] ?? null)) }});">{{ $Lang['pay_immediately'] ?? '' }}</button></p>
  @elseif(($ViewBilling['detail']['status'] ?? null) == 'Cancelled')
<p class="mb-0"><h5 class="text-success btnWidth text-style text-img-center">{{ $Lang['cancelled'] ?? '' }}</h5></p>
  @elseif(($ViewBilling['detail']['status'] ?? null) == 'Refunded')
<p class="mb-0"><h5 class="text-success btnWidth text-style text-img-center">{{ $Lang['refunded'] ?? '' }}</h5></p>
  @endif
</div>
  </div>
  <hr>
</header>
<main>
  <div class="row">
<div class="col-sm-6 text-sm-right order-sm-1"> <strong>{{ $Lang['payee_information'] ?? '' }}:</strong>
  <address>
{{ $ViewBilling['payee'] ?? '' }}  </address>
</div>
<div class="col-sm-6 order-sm-0"> <strong>{{ $Lang['payer_information'] ?? '' }}:</strong>
  <address>
{{ $ViewBilling['detail']['companyname'] ?? '' }}<br>
  {{ $Lang['full_name'] ?? '' }}：{{ $ViewBilling['detail']['username'] ?? '' }}<br>
  {{ $Lang['telephone'] ?? '' }}：@if(($ViewBilling['detail']['phonenumber'] ?? null) == "")-
@else{{ $ViewBilling['detail']['phonenumber'] ?? '' }}@endif
  </address>
</div>
  </div>
  <div class="row">
<div class="col-sm-6"> <strong>{{ $Lang['creation_time'] ?? '' }}:</strong><br>
  <span> {{ date("Y-m-d H:i:s", is_numeric(($ViewBilling['detail']['create_time'] ?? null)) ? (int)($ViewBilling['detail']['create_time'] ?? null) : (int)strtotime((string)($ViewBilling['detail']['create_time'] ?? null))) }} </span> <br>
  <br>
</div>
  </div>
  <div class="card">
<div class="card-body p-0">
  <div class="table-responsive" style="min-height:auto;border-radius: 0px 0px calc(.25rem - 1px) calc(.25rem - 1px);">
<table class="table mb-0" style="border:#ddd 1px solid">
  <thead class="card-header px-3">
<tr>
  <td class="border-top-0" style="width:80%"><strong>{{ $Lang['bill_details'] ?? '' }}</strong></td>
  <td class="text-center border-top-0" style="width:5%"><strong>{{ $Lang['table_title_divert_type'] ?? '' }}</strong></td>
  <td class="text-center border-top-0" style="width:15%"><strong>{{ $Lang['amount_money'] ?? '' }}</strong></td>
</tr>
  </thead>
  <tbody>
  @foreach(($ViewBilling['invoice_items'] ?? []) as $item)
<tr>
  <td>
@foreach((explode("\n", ($item['description'] ?? null)) ?? []) as $desc)
  <div>{{ $desc ?? '' }}</div>
@endforeach
  </td>
  <td class="text-center">{{ $item['type_zh'] ?? '' }}</td>
  <td class="text-center">{{ $ViewBilling['currency']['prefix'] ?? '' }}{{ $item['amount'] ?? '' }}{{ $ViewBilling['currency']['suffix'] ?? '' }}</td>
</tr>
  @endforeach
  </tbody>
<tfoot class="card-footer">
  <tr>
  <td class="text-left"></td>
  <td class="text-center"><strong>{{ $Lang['total'] ?? '' }}</strong></td>
  <td class="text-center"><strong>{{ $ViewBilling['currency']['prefix'] ?? '' }}{{ $Pay['total'] ?? '' }}{{ $ViewBilling['currency']['suffix'] ?? '' }}</strong></td>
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
  <td class="text-center"><strong>{{ $Lang['transaction_serial_number'] ?? '' }}</strong></td>
  <td class="text-center"><strong>{{ $Lang['amount_money'] ?? '' }}</strong></td>
  <td class="text-center"><strong>{{ $Lang['payment_zh'] ?? '' }}</strong></td>
  <td class="text-center"><strong>{{ $Lang['payment_time'] ?? '' }}</strong></td>
</tr>
  </thead>
  <tbody>
@foreach(($ViewBilling['accounts'] ?? []) as $var)
  <tr>
<td class="text-center">{{ $var['trans_id'] ?? '' }}</td>
<td class="text-center">{{ $ViewBilling['currency']['prefix'] ?? '' }}{{ $var['amount_in'] ?? '' }}{{ $ViewBilling['currency']['suffix'] ?? '' }}</td>
<td class="text-center">{{ $var['gateway'] ?? '' }}</td>
<td class="text-center">{{ date("Y-m-d H:i:s", is_numeric(($var['pay_time'] ?? null)) ? (int)($var['pay_time'] ?? null) : (int)strtotime((string)($var['pay_time'] ?? null))) }}</td>
  </tr>
@endforeach
  </tbody>
  @endif
</table>
  </div>
  @endif
</main>
  <!-- Footer -->
  <footer class="text-center">
<div class="btn-group btn-group-sm d-print-none"> <a href="javascript:window.print()" class="btn btn-light border text-black-50 shadow-none printicon"><i class="fa fa-print"></i> Print</a> <a href="#" class="btn btn-light border text-black-50 shadow-none pdfdownload"><i class="fa fa-download"></i> Download</a> </div>
  </footer>
  </div>
</div>
@include('theme::includes.paymodal')
<script src="@themeAsset('assets/libs/html2canvas/html2canvas.min.js')"></script>
<script src="@themeAsset('assets/libs/jspdf/jspdf.umd.min.js')"></script>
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
  toastr.success('{!! Theme::jsFragment(($Lang['please_wait_while_building'] ?? null)) !!}...')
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
PDF.save('{!! Theme::jsFragment(($Lang['bill'] ?? null)) !!}#{!! Theme::jsFragment(($themeQuery['id'] ?? null)) !!}_' + new Date().getTime())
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
var payStatus = '{!! Theme::jsFragment(($ViewBilling['detail']['status'] ?? null)) !!}';
if(payStatus == 'Paid'){
  setTimeout(function () {
$('#pay').hide();
$('.modal-backdrop').hide();
let invoiceid = '{!! Theme::jsFragment(($Pay['invoiceid'] ?? null)) !!}'
$.post('/check_order', {id:'{!! Theme::jsFragment(($Pay['invoiceid'] ?? null)) !!}'},
function(data){
if(data.status==1000){
$("#myLargeModalLabel").html("账单 - "+invoiceid);
if (data.data){
location.href = data.data
} else if ('{!! Theme::jsFragment(($ReturnUrl ?? null)) !!}') {
location.href = '{!! Theme::jsFragment(($ReturnUrl ?? null)) !!}'
} else if ('{!! Theme::jsFragment(($ViewBilling['detail']['url'] ?? null)) !!}') { // 账单有回跳地址 优先处理
location.href = '{!! Theme::jsFragment(($ViewBilling['detail']['url'] ?? null)) !!}'
} else if ('{!! Theme::jsFragment(($ViewBilling['invoice_items']['0']['hid'] ?? null)) !!}' == '0') {
location.href = 'service?groupid={!! Theme::jsFragment(($ViewBilling['invoice_items']['0']['groupid'] ?? null)) !!}'
} else {
location.href = 'servicedetail?id={!! Theme::jsFragment(($ViewBilling['invoice_items']['0']['hid'] ?? null)) !!}'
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
