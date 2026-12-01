<div class="card">
<div class="card-body">
<div class="container-fluid">
<div class="row mb-3">
<div class="col-12">
<label class="text-black-50">{{ $Lang['issue_type'] ?? '' }}：</label>
<span class="text-black">{{ $Invoicedetail['voucher']['issue_type_zh'] ?? '' }}</span>
</div>
<div class="col-xs-12 col-lg-6">
<label class="text-black-50">{{ $Lang['header_information'] ?? '' }}：</label>
<span class="text-black">{{ $Invoicedetail['voucher']['title'] ?? '' }}</span>
</div>
<div class="col-xs-12 col-lg-6">
<label class="text-black-50">{{ $Lang['express_information'] ?? '' }}：</label>
<span class="text-black">{{ $Invoicedetail['voucher']['name'] ?? '' }}</span>
</div>
<div class="col-12">
<label class="text-black-50">{{ $Lang['mailing_address'] ?? '' }}：</label>
<span
class="text-black">{{ $Invoicedetail['voucher']['province'] ?? '' }}{{ $Invoicedetail['voucher']['city'] ?? '' }}{{ $Invoicedetail['voucher']['region'] ?? '' }}{{ $Invoicedetail['voucher']['detail'] ?? '' }}</span>
</div>
</div>
</div>
<table class="table mb-0">
<thead>
<tr>
<th>{{ $Lang['product_name'] ?? '' }}</th>
<th>{{ $Lang['amount_money'] ?? '' }}</th>
<th>{{ $Lang['tax_rate'] ?? '' }}</th>
<th>{{ $Lang['tax_amount'] ?? '' }}</th>
</tr>
</thead>
<tbody>
@if(($Invoicedetail['invoices'] ?? null))
@foreach(($Invoicedetail['invoices'] ?? []) as $list)
<tr>
<td>
@foreach(($list['items'] ?? []) as $sublist)
<pre>{{ $sublist['description'] ?? '' }}</pre>
@endforeach
</td>
<td>{{ $Currency['prefix'] ?? '' }}{{ $list['subtotal'] ?? '' }}</td>
<td>{{ $list['taxed'] ?? '' }}</td>
<td>{{ $Currency['prefix'] ?? '' }}{{ $list['taxed_amount'] ?? '' }}</td>
</tr>
@endforeach
@else
<tr>
<td colspan="8">
<div class="no-data">{{ $Lang['nothing'] ?? '' }}</div>
</td>
</tr>
@endif

</tbody>
</table>
<div>{{ $Lang['deduction_invoice'] ?? '' }}：{{ $Currency['prefix'] ?? '' }}{{ $Invoicedetail['voucher_amount'] ?? '' }} +
{{ $Lang['invoice_mailing_express_fee'] ?? '' }}{{ $Currency['prefix'] ?? '' }}{{ $Invoicedetail['voucher']['price'] ?? '' }}</div>
</div>
</div>
