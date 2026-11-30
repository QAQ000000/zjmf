<?php echo \App\Services\Theme\BladeRenderer::GENERATED_PREFIX; ?>
<?php if ($themeAutoInclude ?? false) include \App\Services\Theme\BladeRenderer::compiledLayout('clientarea.header'); ?>
@include('clientarea.includes.modal', ['themeAutoInclude' => false, '__includeAttrs' => []])
<div class="withdraw" style="display: none;">
<form>
<input type="hidden" value="{{ \App\Services\Theme\BladeRenderer::text(($Token ?? null)) }}" />
<input type="hidden" name="type" value="1" />
<div class="form-group row mb-4">
<label class="col-sm-3 col-form-label text-right">{{ \App\Services\Theme\BladeRenderer::text((($Lang['withdrawal_amount'] ?? null) ?? null)) }}</label>
<div class="col-sm-8">
<input type="number" name="num" min="0" class="form-control" placeholder="{{ \App\Services\Theme\BladeRenderer::text((($Lang['please_withdrawal_amount'] ?? null) ?? null)) }}" required />
</div>
</div>
</form>
</div>
<div class="row">
<div class="col-sm-4">
<div class="card" style="@if($Night)@else<?php ?>background-color:#f78400!important;color:#fff!important;background-image: linear-gradient( #f78400,#f78400,#f78400);@endif">
<div class="card-body">
<h4 class="fs-16 fw-400 text-white" style="@if($Night)@else<?php ?>color:#fff!important;@endif">{{ \App\Services\Theme\BladeRenderer::text((($Lang['can_ordering_time'] ?? null) ?? null)) }}</h4>
<div class="row">
<div class="col-12">
<div class="aff-amo-num aff-amo-nums">
{{ \App\Services\Theme\BladeRenderer::text((($Affiliates['data']['balance'] ?? null) ?? null)) }}<small class="suffix">{{ \App\Services\Theme\BladeRenderer::text((($Affiliates['data']['suffix'] ?? null) ?? null)) }}</small>
</div>
</div>
<div class="col">
<div class="aff-amo-num">
{{ \App\Services\Theme\BladeRenderer::text((($Affiliates['data']['withdraw_ing'] ?? null) ?? null)) }}<small class="suffix">{{ \App\Services\Theme\BladeRenderer::text((($Affiliates['data']['suffix'] ?? null) ?? null)) }}</small>
</div>
<div class="aff-amo-title">
{{ \App\Services\Theme\BladeRenderer::text((($Lang['amount_withdrawal'] ?? null) ?? null)) }}</div>
</div>
<div class="col">
<div class="aff-amo-num">
{{ \App\Services\Theme\BladeRenderer::text((($Affiliates['data']['audited_balance'] ?? null) ?? null)) }}<small class="suffix">{{ \App\Services\Theme\BladeRenderer::text((($Affiliates['data']['suffix'] ?? null) ?? null)) }}</small>
</div>
<div class="aff-amo-title">
{{ \App\Services\Theme\BladeRenderer::text((($Lang['frozen_amount'] ?? null) ?? null)) }}</div>
</div>
<div class="col d-flex align-items-center justify-content-center"
  data-toggle="popover" data-trigger="hover" data-html="true" data-content="{{ \App\Services\Theme\BladeRenderer::text(\think\View::escapeText((($Lang['minimum_withdrawal_amount'] ?? null) ?? null))) }}:{{ \App\Services\Theme\BladeRenderer::text(\think\View::escapeText((($Affiliates['affiliate_withdraw'] ?? null) ?? null))) }}{{ \App\Services\Theme\BladeRenderer::text(\think\View::escapeText((($Affiliates['data']['suffix'] ?? null) ?? null))) }}"
  >
<button onClick="getModal('withdraw', '{!! \think\View::scriptString((($Lang['immediate_withdrawal'] ?? null) ?? null)) !!}',undefined,undefined,
refresh)" class="btn bg-white px-3" id="withdrawNow"

 @if(($Affiliates['affiliate_withdraw'] ?? null)>($Affiliates['data']['balance'] ?? null))disabled<?php ?>@endif @if($Night)@else<?php ?>style="color: #f7a200;@endif">{{ \App\Services\Theme\BladeRenderer::text((($Lang['immediate_withdrawal'] ?? null) ?? null)) }}</button>


</div> 
</div>
</div>
</div>
<div class="card">
<div class="card-body p-0">
<div class="aff-items">
<div class="aff-item border-bottom">
<div class="aff-item-title">
<i class="bx bx-shopping-bag mr-2"></i>
{{ \App\Services\Theme\BladeRenderer::text((($Lang['purchase_order_quantity'] ?? null) ?? null)) }}</div>
<div class="aff-item-num">{{ \App\Services\Theme\BladeRenderer::text((($Affiliates['data']['payamount'] ?? null) ?? null)) }}</div>
</div>
<div class="aff-item border-bottom">
<div class="aff-item-title">
<i class="bx bx-calendar mr-2"></i>
{{ \App\Services\Theme\BladeRenderer::text((($Lang['promotion_link_visits'] ?? null) ?? null)) }}</div>
<div class="aff-item-num">{{ \App\Services\Theme\BladeRenderer::text((($Affiliates['data']['visitors'] ?? null) ?? null)) }}</div>
</div>
<div class="aff-item">
<div class="aff-item-title">
<i class="bx bx-user mr-2"></i>
{{ \App\Services\Theme\BladeRenderer::text((($Lang['registered_users'] ?? null) ?? null)) }}</div>
<div class="aff-item-num">{{ \App\Services\Theme\BladeRenderer::text((($Affiliates['data']['registcount'] ?? null) ?? null)) }}</div>
</div>
</div>
</div>
</div>
<div class="card">
<div class="card-body">
@foreach((($Affiliates['datarr'] ?? null) ?? []) as $data)
<div class="security-item">
<div class="security-item-info">
<div class="security-item-text">
<h4 class="security-item-title">
{{ \App\Services\Theme\BladeRenderer::text((($data['affiliate_name'] ?? null) ?? null)) }}</h4>
<div class="security-item-desc">
{{ \App\Services\Theme\BladeRenderer::text((($data['affiliate_des'] ?? null) ?? null)) }}</div>
</div>
<span class="badge badge-pill badge-soft-success">
{{ \App\Services\Theme\BladeRenderer::text((($data['affiliate_type'] ?? null) ?? null)) }}{{ \App\Services\Theme\BladeRenderer::text((($data['affiliate_bates'] ?? null) ?? null)) }}</span>
</div>
</div>
<!-- Security-item END -->
@endforeach
</div>
</div>
</div>
<div class="col-sm-8">
<div class="card">
<div class="card-body">
<div class="input-group">
<div class="input-group-prepend">
<span class="input-group-text bg-white fw-500">{{ \App\Services\Theme\BladeRenderer::text((($Lang['recommended_links'] ?? null) ?? null)) }}</span>
</div>

<input class="form-control col-sm-7" id="referralLink" style="border-radius:0px!important;" type="text" value="{{ \App\Services\Theme\BladeRenderer::text((($Affiliates['data']['url'] ?? null) ?? null)) }}" readonly />

<div class="input-group-append">
<button class="btn-copy btn btn-default" id="copyBtn" data-toggle="tooltip" data-original-title="{{ \App\Services\Theme\BladeRenderer::text((($Lang['fzone'] ?? null) ?? null)) }}">
<i class="fas fa-copy"></i>
</button>
</div>


</div>
</div>
</div>
<div class="card">
<div class="card-body p-0">
<ul class="affs-nav nav nav-tabs nav-tabs-custom nav-justified" role="tablist">
<li class="nav-item">
<a class="nav-link active" data-toggle="tab" href="#affbuyrecord" role="tab" aria-selected="true">
{{ \App\Services\Theme\BladeRenderer::text((($Lang['promotion_record'] ?? null) ?? null)) }}</a>
</li>
<li class="nav-item">
<a class="nav-link" data-toggle="tab" href="#withdrawrecord" role="tab" aria-selected="false">
{{ \App\Services\Theme\BladeRenderer::text((($Lang['withdrawal_record'] ?? null) ?? null)) }}</a>
</li>
<li class="nav-item">
<a class="nav-link" data-toggle="tab" href="#useraffilist" role="tab" aria-selected="false">
{{ \App\Services\Theme\BladeRenderer::text((($Lang['registered_users'] ?? null) ?? null)) }}</a>
</li>
</ul>
<div class="tab-content p-3 text-muted">
<div id="affbuyrecord" class="tab-pane active" role="tabpanel">

</div>
<div id="withdrawrecord" class="tab-pane" role="tabpanel">

</div>
<div id="useraffilist" class="tab-pane" role="tabpanel">

</div>
</div>
</div>
</div>
</div>
</div>
<script>
function refresh() { 
location.reload();
}
$(document).ready(function () {
$('#copyBtn').on('click', function () {
$('#referralLink').select()
document.execCommand("Copy")
toastr.success('{!! \think\View::scriptString((($Lang['copy_succeeded'] ?? null) ?? null)) !!}')
});
});
</script>

<script>
$(document).ready(function () {
$.ajax({
type: "get",
url: '' + '/affiliates',
data: {
action: 'affbuyrecord'
},
success: function (data) {
$(data).appendTo('#affbuyrecord');
}
});
$.ajax({
type: "get",
url: '' + '/affiliates',
data: {
action: 'withdrawrecord'
},
success: function (data) {
$(data).appendTo('#withdrawrecord');
}
});
$.ajax({
type: "get",
url: '' + '/affiliates',
data: {
action: 'useraffilist'
},
success: function (data) {
$(data).appendTo('#useraffilist');
}
});
});
</script><?php if ($themeAutoInclude ?? false) include \App\Services\Theme\BladeRenderer::compiledLayout('clientarea.footer'); ?>
