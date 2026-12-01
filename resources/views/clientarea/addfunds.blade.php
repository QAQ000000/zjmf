@extends($themeLayout ?? 'clientarea.layouts.fragment')
@section('content')
<style>
@media (min-width: 560px) and (max-width: 930px) {
.addfunds-payment img{
height: 16px;
}
}
</style>
<div class="card">
<div class="card-body">
<div class="beforecheck-box">
<div class="alert alert-danger alert-dismissible fade hidden beforecheck" role="alert">
<i class="mdi mdi-block-helper mr-2"></i>
<span class="msg-box">{{ (($Lang['the_maximum_allowed_balance_exceeded'] ?? null) ?? null) }}:{{ (($Addfunds['addfunds']['addfunds_maximum_balance'] ?? null) ?? null) }}</span>
<button type="button" class="close" data-dismiss="alert" aria-label="Close">
<span aria-hidden="true">×</span>
</button>
</div>
</div>
<div method="post">
<div class="app-expense-alert">
<span class="app-expense-alert__decoration">
<i class="app-expense-icon app-expense-icon-infoblue" role="img" aria-label="infoblue">
</i>
</span>
<div class="app-expense-alert__info">
1.{{ (($Lang['scenarios'] ?? null) ?? null) }}<br><br>2.{{ (($Lang['1b1'] ?? null) ?? null) }}<a href="supporttickets" class="btn btn-sm btn-primary"><i class="bx bx-paper-plane"></i>{{ (($Lang['submitts'] ?? null) ?? null) }}</a>
</div>
<div class="app-expense-alert__operational">
</div>
</div>
<div class="form-group row mb-4 align-items-center">
<label for="horizontal-firstname-input" class="col-sm-1 col-form-label">{{ (($Lang['current_balance'] ?? null) ?? null) }}</label>
<div class="col-sm-9">
<span class="fs-28 text-primary">{{ (($Addfunds['addfunds']['credit'] ?? null) ?? null) }}</span>{{ (($Addfunds['addfunds']['currency']['suffix'] ?? null) ?? null) }}</div>
</div>
<div class="form-group row mb-4 align-items-center">
<label for="horizontal-email-input" class="col-3 col-sm-1 col-form-label">{{ (($Lang['recharge_amount'] ?? null) ?? null) }}</label>
<div class="col-sm-2 col-6">
<input style="width: 100%;" type="text" name="amount" class="form-control text-center" id="addfundsInp" value="{{ (($Addfunds['addfunds']['addfunds_minimum'] ?? null) ?? null) }}" onblur="addfundsMaxMin()" />
</div>
<div class="col-sm-2 col-2">{{ (($Addfunds['addfunds']['currency']['suffix'] ?? null) ?? null) }}</div>
</div>
<div class="form-group row mb-3">
<label for="horizontal-password-input" class="col-sm-1 col-form-label">{{ (($Lang['payment_method'] ?? null) ?? null) }}</label>
<div class="col-sm-10">
<div class="row">
@foreach((($Addfunds['addfunds']['gateways'] ?? null) ?? []) as $index=>$gateways)
<div class="col-sm-3 addfunds" onclick="addfundsBtn(this)">
<div class="addfunds-payment @if($index==0)active{{ '' }}@endif()" data-payment="{{ (($gateways['name'] ?? null) ?? null) }}" title="{{ (($gateways['title'] ?? null) ?? null) }}" data-toggle="tooltip" data-placement="bottom">
<input type="radio" name="payment" class="hidden" value="{{ (($gateways['name'] ?? null) ?? null) }}" @if($index==0)checked{{ '' }}@endif() />
@if(($gateways['author_url'] ?? null))
<img src="{{ \App\Services\Theme\ThemeOutput::url((($gateways['author_url'] ?? null) ?? null), true) }}" />
@else()
{{ (($gateways['title'] ?? null) ?? null) }}@endif()
</div>
</div>
@endforeach()
</div>
</div>
</div>

<div class="form-group row">
<label class="col-sm-1 col-form-label">{{ (($Lang['confirm_recharge'] ?? null) ?? null) }}</label>
<div class="col-sm-4">
<button type="button"  class="btn btn-primary btn-block pay-now-btn" style="width: auto;" onclick="formSubmitBtn();return false;">{{ (($Lang['confirm_recharge'] ?? null) ?? null) }}</button>
</div>
</div>
</div>
</div>
</div>
@include('clientarea.includes.paymodal')
<script type="text/javascript" src="@themeAsset('assets/libs/qrcode/jquery.qrcode.min.js')"></script>
<script src="@themeAsset('assets/libs/dropzone/min/dropzone.min.js')"></script>
<script type="text/javascript">
var intervalBox;
var max = '{!! \App\Services\Theme\ThemeOutput::jsFragment((($Addfunds['addfunds']['addfunds_maximum'] ?? null) ?? null)) !!}',
min = '{!! \App\Services\Theme\ThemeOutput::jsFragment((($Addfunds['addfunds']['addfunds_minimum'] ?? null) ?? null)) !!}'
,_url = '';
</script>
<script src="@themeAsset('assets/js/addfunds.js')"></script>

@endsection
