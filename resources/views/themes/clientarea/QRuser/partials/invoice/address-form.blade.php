@if($ErrorMsg)
@include('theme::error.alert', ['value' => ($ErrorMsg ?? '')])
@endif

@if($SuccessMsg)
@include('theme::error.notifications', ['value' => ($SuccessMsg ?? ''), 'url' => 'invoiceaddress'])
@endif



<link rel="stylesheet" href="@themeAsset('assets/libs/ZdCascader/ZdCascader.css')">
<script type="text/javascript" src="@themeAsset('assets/libs/ZdCascader/ZdCascader.js')"></script>
@include('theme::partials.page-script', ['qrScript' => 'qruser-invoice-address-form', 'qrScriptConfig' => [
    'areas' => $Areas ?? null,
    'action' => (is_scalar($themeQuery['action'] ?? null) ? (string) ($themeQuery['action']) : ''),
    'province' => (is_scalar($Invoiceaddress['province'] ?? null) ? (string) ($Invoiceaddress['province']) : ''),
    'city' => (is_scalar($Invoiceaddress['city'] ?? null) ? (string) ($Invoiceaddress['city']) : ''),
    'region' => (is_scalar($Invoiceaddress['region'] ?? null) ? (string) ($Invoiceaddress['region']) : ''),
]])

<div class="card">
<div class="card-body">
<form method="post" class="needs-validation" novalidate id="formMain">
<div class="col-8">
<div class="form-group row mb-4">
<label class="col-sm-2 col-form-label">{{ $Lang['recipient_name'] ?? '' }}</label>
<div class="col-sm-10">
<input type="text" class="form-control" name="username" @if(!empty($Invoiceaddress))value="{{ $Invoiceaddress['username'] ?? '' }}" @endif required>
</div>
</div>
<div class="form-group row mb-4">
<label class="col-sm-2 col-form-label">{{ $Lang['choose_location'] ?? '' }}</label>
<div class="col-sm-10 d-flex align-items-center" id="addressSelectBox">
<input type="hidden" id="provinceInp" name="province" />
<input type="hidden" id="cityInp" name="city" />
<input type="hidden" id="regionInp" name="region" />
@if(($themeQuery['action'] ?? null) != 'edit')
<input type="text" id="zdCascader" class="w-100" required />
@else
<span>{{ $Invoiceaddress['province'] ?? '' }}{{ $Invoiceaddress['city'] ?? '' }}{{ $Invoiceaddress['region'] ?? '' }}</span>
<span class="bx bx-edit-alt pointer ml-2 text-primary" onclick="editAddress()"></span>
@endif
</div>
</div>
<div class="form-group row mb-4">
<label class="col-sm-2 col-form-label">{{ $Lang['detailed_address'] ?? '' }}</label>
<div class="col-sm-10">
<input type="text" class="form-control" name="detail" @if(!empty($Invoiceaddress))value="{{ $Invoiceaddress['detail'] ?? '' }}"
@endif required>
</div>
</div>
<div class="form-group row mb-4">
<label class="col-sm-2 col-form-label">{{ $Lang['contact_number'] ?? '' }}</label>
<div class="col-sm-10">
<input type="text" class="form-control" name="phone" @if(!empty($Invoiceaddress))value="{{ $Invoiceaddress['phone'] ?? '' }}"
@endif required oninput="value=value.replace(/[^\d]/g,'');if(value.length>11)value=value.slice(0,11)">
</div>
</div>
<div class="form-group row mb-4">
<label class="col-sm-2 col-form-label">{{ $Lang['postal_code'] ?? '' }}</label>
<div class="col-sm-10">
<input type="text" class="form-control" name="post" @if(!empty($Invoiceaddress))value="{{ $Invoiceaddress['post'] ?? '' }}" @endif>
</div>
</div>
<div class="form-group row justify-content-between px-3">
<input type="hidden" name="default" id="hiddenInput" />
</div>
<div class="form-group row justify-content-between px-3">
<div class="custom-control custom-checkbox mb-3">
<input type="checkbox" class="custom-control-input" id="customCheck1" name="default"
@if(($Invoiceaddress['default'] ?? null))
checked="checked"
@endif
value="{{ (($Invoiceaddress['default'] ?? null) ? ($Invoiceaddress['default'] ?? null) :'0' ?? null) }}">
<label class="custom-control-label" for="customCheck1">{{ $Lang['default_address'] ?? '' }}</label>
</div>
<div>
<button type="submit" class="btn btn-primary btn-sm w-md submitBtn" >{{ $Lang['confirm'] ?? '' }}</button>
</div>
</div>

</div>
</form>
</div>
</div>
@include('theme::partials.page-script', ['qrScript' => 'qruser-invoice-address-default'])

<!-- 列表 -->
