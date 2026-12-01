@if($ErrorMsg)
@include('theme::error.alert', ['value' => ($ErrorMsg ?? '')])
@endif

@if($SuccessMsg)
@include('theme::error.notifications', ['value' => ($SuccessMsg ?? ''), 'url' => 'invoicelists'])
@endif

@include('theme::partials.page-script', ['qrScript' => 'qruser-invoice-types'])
<div class="card">
<div class="card-body">
<form method="post" class="needs-validation" novalidate>
<div class="form-group row mb-4">
<label for="horizontal-firstname-input" class="col-sm-1 col-form-label">{{ $Lang['issue_type'] ?? '' }}</label>
<div class="col-sm-11">
<div class="custom-control custom-radio">
<span class="mr-5">
<input class="custom-control-input" type="radio" id="personRadio" name="type" value="person">
<label class="custom-control-label" for="personRadio">{{ $Lang['personal'] ?? '' }}</label>
</span>
<span>
<input class="custom-control-input" type="radio" id="companyRadio" name="type" value="company" checked>
<label class="custom-control-label" for="companyRadio">{{ $Lang['company'] ?? '' }}</label>
</span>
</div>
</div>
</div>
<div class="form-group row mb-4">
<label for="horizontal-email-input" class="col-sm-1 col-form-label">{{ $Lang['header_information'] ?? '' }}</label>
<div class="col-sm-5">
<select id="personTitle" class="form-control select2 select2-hidden-accessible" data-select2-id="1"
tabindex="-1" aria-hidden="true">
@foreach(($Issuevoucher['title']['person'] ?? []) as $list)
<option value="CA" data-persontitleid="{{ $list['id'] ?? '' }}">{{ $list['title'] ?? '' }}</option>
@endforeach
</select>
<select id="companyTitle" class="form-control select2 select2-hidden-accessible" data-select2-id="1"
tabindex="-1" aria-hidden="true">
@foreach(($Issuevoucher['title']['company'] ?? []) as $list)
<option value="CA" data-companytitleid="{{ $list['id'] ?? '' }}">{{ $list['title'] ?? '' }}</option>
@endforeach
</select>
</div>
<label for="horizontal-email-input" class="col-sm-1 col-form-label">{{ $Lang['express_information'] ?? '' }}</label>
<div class="col-sm-5">
<select class="form-control select2 select2-hidden-accessible" id="courierOptions" data-select2-id="1"
tabindex="-1" aria-hidden="true">
@foreach(($Issuevoucher['express'] ?? []) as $list)
<option value="{{ $list['price'] ?? '' }}" data-courierid="{{ $list['id'] ?? '' }}">{{ $list['name'] ?? '' }}({{ $Lang['postage'] ?? '' }}{{ $list['price'] ?? '' }})
</option>
@endforeach
</select>
</div>
</div>
<div class="form-group row mb-4">
<label for="horizontal-password-input" class="col-sm-1 col-form-label">{{ $Lang['mailing_address'] ?? '' }}</label>
<div class="col-sm-11">
<select class="form-control select2 select2-hidden-accessible selectpicker" id="mailingAddress"
data-select2-id="1" tabindex="-1" aria-hidden="true">
@foreach(($Issuevoucher['post'] ?? []) as $list)
<option value="CA" selected="{{ (($list['default'] ?? null) == '1') ? ('true') : ('false') }}" data-addressid="{{ $list['id'] ?? '' }}"
data-content="@if(($list['default'] ?? null) == '1')<i class='fas fa-star text-warning mr-2'></i>@else<i class='fas fa-star text-warning mr-2' style='opacity: 0;'></i>@endif{{ e(($list['province'] ?? null)) }}{{ e(($list['city'] ?? null)) }}{{ e(($list['region'] ?? null)) }}">
{{ $list['province'] ?? '' }}{{ $list['city'] ?? '' }}{{ $list['region'] ?? '' }}</option>
@endforeach
</select>
</div>
</div>

<div class="form-group row justify-content-end">
<div class="col-sm-12" style="overflow: auto;">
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
@if(($Issuevoucher['invoices'] ?? null))
@foreach(($Issuevoucher['invoices'] ?? []) as $list)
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
</div>
</div>
<div class="form-group row justify-content-between px-4">
<div>{{ $Lang['deduction_invoice'] ?? '' }}：{{ $Currency['prefix'] ?? '' }}{{ $Issuevoucher['voucher_amount'] ?? '' }} +
{{ $Lang['invoice_mailing_express_fee'] ?? '' }}<span id="courierFees"></span>
</div>

</div>
<div>
<!-- 跳账单页进行支付 -->
<button type="button" class="btn btn-primary w-md" onclick="confirmPayment()">{{ $Lang['confirm_payment'] ?? '' }}</button>
<button type="button" class="btn border w-md" onclick="goBack()">{{ $Lang['return'] ?? '' }}</button>
</div>
</form>
</div>
</div>
@include('theme::partials.page-script', ['qrScript' => 'qruser-invoice-apply', 'qrScriptConfig' => [
    'invoiceIds' => $themeQuery['invoice_ids'] ?? null,
]])
