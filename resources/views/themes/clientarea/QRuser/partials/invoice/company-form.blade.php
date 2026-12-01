@if($ErrorMsg)
@include('theme::error.alert', ['value' => ($ErrorMsg ?? '')])
@endif

@if($SuccessMsg)
@include('theme::error.notifications', ['value' => ($SuccessMsg ?? ''), 'url' => 'invoicecompany'])
@endif

@include('theme::partials.page-script', ['qrScript' => 'qruser-invoice-company-form'])

<div class="card">
<div class="card-body">
<form method="post" class="needs-validation" novalidate>
<div class="row">
<div class="col-md-8">
<div class="row">
<div class="col-md-6">
<div class="form-group">
<label for="formrow-email-input">{{ $Lang['issue_type'] ?? '' }}</label>
<div class="custom-control custom-radio">
<span class="mr-5">
<input type="radio" id="personRadio" name="issue_type" value="person" class="custom-control-input"
@checked(($Invoicecompany['voucher_info']['issue_type'] ?? null)=='person')> <label
class="custom-control-label" for="personRadio">{{ $Lang['personal'] ?? '' }}</label>
</span>
<span>
<input type="radio" id="companyRadio" name="issue_type" value="company" class="custom-control-input"
@checked(($Invoicecompany['voucher_info']['issue_type'] ?? null)=='company' || ($themeQuery['action'] ?? null) !='edit')> <label class="custom-control-label" for="companyRadio">{{ $Lang['company'] ?? '' }}</label>
</span>
</div>
</div>
</div>
<div class="col-md-6">
<div class="form-group">
<label>{{ $Lang['invoice_title'] ?? '' }}</label>
<input type="text" class="form-control" name="title" @if(($Invoicecompany['voucher_info']['title'] ?? null))value="{{ $Invoicecompany['voucher_info']['title'] ?? '' }}" @endif required>
</div>
</div>
</div>
</div>
<div class="col-md-8" id="companyType">
<div class="row">
<div class="col-md-6">
<div class="form-group">
<label for="formrow-email-input">{{ $Lang['invoice_type'] ?? '' }}</label>
<div class="custom-control custom-radio">
<span class="mr-5">
<input type="radio" id="addedTaxCommon" name="voucher_type" value="common"
class="custom-control-input" @checked(($Invoicecompany['voucher_info']['voucher_type'] ?? null)=='common' ||
($themeQuery['action'] ?? null)=='add')> <label class="custom-control-label"
for="addedTaxCommon">{{ $Lang['vat_invoice'] ?? '' }}</label>
</span>
<span>
<input type="radio" id="addedTaxDedicated" name="voucher_type" value="dedicated"
class="custom-control-input" @checked(($Invoicecompany['voucher_info']['voucher_type'] ?? null)=='dedicated')> <label class="custom-control-label" for="addedTaxDedicated">{{ $Lang['special_vat_invoice'] ?? '' }}</label>
</span>
</div>
</div>
</div>
<div class="col-md-6">
<div class="form-group">
<label>{{ $Lang['tax_registration_number'] ?? '' }}</label>
<input type="text" class="form-control" name="tax_id" id="loginID" @if(($Invoicecompany['voucher_info']['title'] ?? null))value="{{ $Invoicecompany['voucher_info']['tax_id'] ?? '' }}" @endif required>
</div>
</div>
</div>
<div class="row">
<div class="col-md-6">
<div class="form-group">
<label>{{ $Lang['name_deposit_bank'] ?? '' }}</label>
<input type="text" class="form-control" name="bank" @if(($Invoicecompany['voucher_info']['title'] ?? null))value="{{ $Invoicecompany['voucher_info']['bank'] ?? '' }}" @endif> </div> </div>
<div class="col-md-6">
<div class="form-group">
<label>{{ $Lang['account_number_deposit'] ?? '' }}</label>
<input type="text" class="form-control" name="account" @if(($Invoicecompany['voucher_info']['title'] ?? null))value="{{ $Invoicecompany['voucher_info']['account'] ?? '' }}" @endif
oninput="value=value.replace(/[^\d]/g,'')">
</div>
</div>
</div>
<div class="row">
<div class="col-md-6">
<div class="form-group">
<label>{{ $Lang['company_address'] ?? '' }}</label>
<input type="text" class="form-control" name="address" @if(($Invoicecompany['voucher_info']['title'] ?? null))value="{{ $Invoicecompany['voucher_info']['address'] ?? '' }}" @endif> </div>
</div> <div class="col-md-6">
<div class="form-group">
<label>{{ $Lang['contact_number'] ?? '' }}</label>
<input type="text" class="form-control" name="phone" @if(($Invoicecompany['voucher_info']['title'] ?? null))value="{{ $Invoicecompany['voucher_info']['phone'] ?? '' }}" @endif
oninput="value=value.replace(/[^\d]/g,'');if(value.length>11)value=value.slice(0,11)">
</div>
</div>
</div>
</div>
<div class="col-md-8">
<div class="row">
<div class="col-md-3">
<div class="form-group">
<button type="submit" class="btn btn-primary w-md w-100 submitBtn">{{ (($themeQuery['action'] ?? null) !='edit' ?
($Lang['establish'] ?? null) :
($Lang['modify'] ?? null) ?? null) }}</button>
</div>
</div>
<div class="col-md-3">
<div class="form-group">
<a href="invoicecompany" class="btn btn-outline-light w-md w-100">{{ $Lang['return'] ?? '' }}</a>
</div>
</div>
</div>
</div>
</div>
</form>
</div>
</div>
