<?php echo \App\Services\Theme\BladeRenderer::GENERATED_PREFIX; ?>
<?php if ($themeAutoInclude ?? false) include \App\Services\Theme\BladeRenderer::compiledLayout('clientarea.header'); ?>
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
<span class="msg-box">{{ \App\Services\Theme\BladeRenderer::text((($Lang['the_maximum_allowed_balance_exceeded'] ?? null) ?? null)) }}:{{ \App\Services\Theme\BladeRenderer::text((($Addfunds['addfunds']['addfunds_maximum_balance'] ?? null) ?? null)) }}</span>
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
1.{{ \App\Services\Theme\BladeRenderer::text((($Lang['scenarios'] ?? null) ?? null)) }}<br><br>2.{{ \App\Services\Theme\BladeRenderer::text((($Lang['1b1'] ?? null) ?? null)) }}<a href="supporttickets" class="btn btn-sm btn-primary"><i class="bx bx-paper-plane"></i>{{ \App\Services\Theme\BladeRenderer::text((($Lang['submitts'] ?? null) ?? null)) }}</a>
</div>
<div class="app-expense-alert__operational">
</div>
</div>
<div class="form-group row mb-4 align-items-center">
<label for="horizontal-firstname-input" class="col-sm-1 col-form-label">{{ \App\Services\Theme\BladeRenderer::text((($Lang['current_balance'] ?? null) ?? null)) }}</label>
<div class="col-sm-9">
<span class="fs-28 text-primary">{{ \App\Services\Theme\BladeRenderer::text((($Addfunds['addfunds']['credit'] ?? null) ?? null)) }}</span>{{ \App\Services\Theme\BladeRenderer::text((($Addfunds['addfunds']['currency']['suffix'] ?? null) ?? null)) }}</div>
</div>
<div class="form-group row mb-4 align-items-center">
<label for="horizontal-email-input" class="col-3 col-sm-1 col-form-label">{{ \App\Services\Theme\BladeRenderer::text((($Lang['recharge_amount'] ?? null) ?? null)) }}</label>
<div class="col-sm-2 col-6">
<input style="width: 100%;" type="text" name="amount" class="form-control text-center" id="addfundsInp" value="{{ \App\Services\Theme\BladeRenderer::text((($Addfunds['addfunds']['addfunds_minimum'] ?? null) ?? null)) }}" onblur="addfundsMaxMin()" />
</div>
<div class="col-sm-2 col-2">{{ \App\Services\Theme\BladeRenderer::text((($Addfunds['addfunds']['currency']['suffix'] ?? null) ?? null)) }}</div>
</div>
<div class="form-group row mb-3">
<label for="horizontal-password-input" class="col-sm-1 col-form-label">{{ \App\Services\Theme\BladeRenderer::text((($Lang['payment_method'] ?? null) ?? null)) }}</label>
<div class="col-sm-10">
<div class="row">
@foreach((($Addfunds['addfunds']['gateways'] ?? null) ?? []) as $index=>$gateways)
<div class="col-sm-3 addfunds" onclick="addfundsBtn(this)">
<div class="addfunds-payment @if($index==0)active<?php ?>@endif" data-payment="{{ \App\Services\Theme\BladeRenderer::text((($gateways['name'] ?? null) ?? null)) }}" title="{{ \App\Services\Theme\BladeRenderer::text((($gateways['title'] ?? null) ?? null)) }}" data-toggle="tooltip" data-placement="bottom">
<input type="radio" name="payment" class="hidden" value="{{ \App\Services\Theme\BladeRenderer::text((($gateways['name'] ?? null) ?? null)) }}" @if($index==0)checked<?php ?>@endif />
@if(($gateways['author_url'] ?? null))
<img src="{{ \App\Services\Theme\BladeRenderer::text(\think\View::safeUrl((($gateways['author_url'] ?? null) ?? null), true)) }}" />
@else
{{ \App\Services\Theme\BladeRenderer::text((($gateways['title'] ?? null) ?? null)) }}@endif
</div>
</div>
@endforeach
</div>
</div>
</div>

<div class="form-group row">
<label class="col-sm-1 col-form-label">{{ \App\Services\Theme\BladeRenderer::text((($Lang['confirm_recharge'] ?? null) ?? null)) }}</label>
<div class="col-sm-4">
<button type="button"  class="btn btn-primary btn-block pay-now-btn" style="width: auto;" onclick="formSubmitBtn();return false;">{{ \App\Services\Theme\BladeRenderer::text((($Lang['confirm_recharge'] ?? null) ?? null)) }}</button>
</div>
</div>
</div>
</div>
</div>
@include('clientarea.includes.paymodal', ['themeAutoInclude' => false, '__includeAttrs' => []])
<script type="text/javascript" src="@themeAsset('assets/libs/qrcode/jquery.qrcode.min.js')"></script>
<script src="@themeAsset('assets/libs/dropzone/min/dropzone.min.js')"></script>
<script type="text/javascript">
var intervalBox;
var max = '{!! \think\View::scriptString((($Addfunds['addfunds']['addfunds_maximum'] ?? null) ?? null)) !!}',
min = '{!! \think\View::scriptString((($Addfunds['addfunds']['addfunds_minimum'] ?? null) ?? null)) !!}'
,_url = '';
</script>
<script src="@themeAsset('assets/js/addfunds.js')"></script>
<?php if ($themeAutoInclude ?? false) include \App\Services\Theme\BladeRenderer::compiledLayout('clientarea.footer'); ?>
