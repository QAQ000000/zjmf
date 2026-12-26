@use('Illuminate\Support\Js', 'Js')
@use('App\Services\Theme\ThemeOutput', 'Theme')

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
  @if(!empty($RenewInvoice))
    <a class="btn btn-link px-0" href="/mulitrenew?renew_invoice={{ $RenewInvoice }}">使用续费优惠码</a>
  @endif
  @elseif(($ViewBilling['detail']['status'] ?? null) == 'Cancelled')
<p class="mb-0"><h5 class="text-success btnWidth text-style text-img-center">{{ $Lang['cancelled'] ?? '' }}</h5></p>
  @elseif(($ViewBilling['detail']['status'] ?? null) == 'Refunded')
<p class="mb-0"><h5 class="text-success btnWidth text-style text-img-center">{{ $Lang['refunded'] ?? '' }}</h5></p>
  @endif
  @include('theme::partials.invoice.partial-refund', ['invoice' => $ViewBilling['detail'] ?? [], 'currency' => $ViewBilling['currency'] ?? []])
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
