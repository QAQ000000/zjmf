<div class="modal fade" id="modalUpgradeConfigStepTwo" tabindex="-1" role="dialog" aria-labelledby="myLargeModalLabel" aria-hidden="true">
<div class="modal-dialog modal-dialog-centered " style="min-width: 42%;">
<div class="modal-content">
<div class="modal-header">
<h5 class="modal-title mt-0" id="myLargeModalLabel">{{ $Lang['upgrade_settlement'] ?? '' }}</h5>
<button type="button" class="close" data-dismiss="modal" aria-label="Close">
<span aria-hidden="true">&times;</span>
</button>
</div>
<div class="modal-body">
<form>
<input type="hidden" value="{{ $Token ?? '' }}" style="display: none;" />

<div class="table-responsive">
<table class="table table-centered mb-0 table-nowrap">
<thead class="thead-light">
<tr>
<th scope="col">{{ $Lang['upgrade_original_configuration'] ?? '' }}</th>
<th scope="col">{{ $Lang['price'] ?? '' }}</th>
<th scope="col">{{ $Lang['upgrade_after_discount'] ?? '' }}</th>
<th scope="col"></th>
<th scope="col">{{ $Lang['upgrade_new_configuration'] ?? '' }}</th>
<th scope="col">{{ $Lang['price'] ?? '' }}</th>
<th scope="col">{{ $Lang['upgrade_after_discount'] ?? '' }}</th>
</tr>
</thead>
<tbody>
@foreach(($UpgradeConfig['alloption'] ?? []) as $item)
<tr>
<td scope="row">
<h5 class="font-size-14 text-truncate" style="position: relative;">{{ $item['option_name'] ?? '' }}:{{ (($item['option_type'] ?? null)==4 || ($item['option_type'] ?? null)==7 || ($item['option_type'] ?? null)==9 || ($item['option_type'] ?? null)==11 || ($item['option_type'] ?? null)==14 || ($item['option_type'] ?? null)==15 || ($item['option_type'] ?? null)==16 || ($item['option_type'] ?? null)==17 || ($item['option_type'] ?? null)==18 || ($item['option_type'] ?? null)==19) ? (' ') . (($item['old_qty'] ?? null)) . (' ') : (($item['old_suboption_name'] ?? null)) }}</h5>
</td>
<td>
<h5 class="font-size-14 text-truncate" style="position: relative;">{{ $item['old_sub_pricing_base'] ?? '' }}</h5>
</td>
<td>
<h5 class="font-size-14 text-truncate" style="position: relative;">{{ $item['old_sub_pricing'] ?? '' }}</h5>
</td>
<td>
<img style="width:16px; right:20%;margin-top: -10px;" src="@themeAsset('assets/images/left-icon.png')" />
</td>
<td>
<h5 class="font-size-14 text-truncate">{{ $item['option_name'] ?? '' }}:{{ (($item['option_type'] ?? null)==4 || ($item['option_type'] ?? null)==7 || ($item['option_type'] ?? null)==9 || ($item['option_type'] ?? null)==11 || ($item['option_type'] ?? null)==14 || ($item['option_type'] ?? null)==15 || ($item['option_type'] ?? null)==16 || ($item['option_type'] ?? null)==17 || ($item['option_type'] ?? null)==18 || ($item['option_type'] ?? null)==19) ? (' ') . (($item['qty'] ?? null)) . (' ') : (($item['suboption_name'] ?? null)) }}</h5>
</td>
<td>
<h5 class="font-size-14 text-truncate" style="position: relative;">{{ $item['new_sub_pricing_base'] ?? '' }}</h5>
</td>
<td>
<h5 class="font-size-14 text-truncate" style="position: relative;">{{ $item['new_sub_pricing'] ?? '' }}</h5>
</td>

</tr>
@endforeach

</tbody>
</table>
</div>
<div class="yhm-flex">
<div style="width:60%">
<div class="d-flex mb-3 change-height" style="position:relative; margin-bottom: 0px !important">
<span class="tips-text">{{ $Lang['discount_code'] ?? '' }}</span>
<img class="clear-icon" src="@themeAsset('assets/images/clear-icon.png')" />
<span class="error-text"></span>
@if(!($UpgradeConfig['promo_code'] ?? null))
<input type="text" name="pormo_code" class="form-control get-input-focus" value="{{ $UpgradeConfig['promo_code'] ?? '' }}" placeholder="{{ $Lang['discount_code'] ?? '' }}" style="width:108px"/>
<button class="btn btn-primary ml-2 use_promo_code focus-button" disabled
type="button" style="width: auto; height:38px">{{ $Lang['application'] ?? '' }}</button>
@else
<span class="tips-text" style="display: block;">{{ $Lang['discount_code'] ?? '' }}</span>
<span class="form-control" style="width:108px">{{ $UpgradeConfig['promo_code'] ?? '' }}</span>
<button class="btn btn-primary ml-2 remove_promo_code" type="button" style="width: auto; height:38px" >{{ $Lang['remove'] ?? '' }}</button>
@endif
</div>
@if(($UpgradeConfig['has_renew'] ?? null) == true)
<div class="tips-div"><img src="@themeAsset('assets/images/warning-icon.png')">{{ $Lang['invoice_error'] ?? '' }}<font>x</font></div>
@endif
</div>
<div style="width: 40%;">
<div class="text-right font-size-18" style="font-size: 12px !important; color:#999 !important; margin-bottom:10px !important">
{{ $Lang['total'] ?? '' }}：<span class="text-primary" style="color:#6064FF !important;font-size:12px !important">{{ $UpgradeConfig['currency']['prefix'] ?? '' }}<font style="font-weight: bold !important; font-size:18px !important">{{ $UpgradeConfig['total'] ?? '' }}</font>{{ $UpgradeConfig['currency']['suffix'] ?? '' }}/{{ $UpgradeConfig['billingcycle_zh'] ?? '' }}</span>
</div>
</div>
</div>
<input type="hidden" name="hid" style="display: none;" value="{{ $themeQuery['id'] ?? '' }}">
@foreach(($UpgradeConfig['configoptions'] ?? []) as $key=>$item)
<input type="hidden" style="display: none;" name="configoption[{{ $key ?? '' }}]" value="{{ $item ?? '' }}">
@endforeach
</form>
<div class="modal-footer">
<button type="button" class="btn btn-primary waves-effect waves-light submit">{{ $Lang['upgrade_next_step'] ?? '' }}</button>
<button type="button" class="btn btn-secondary waves-effect goback">{{ $Lang['return'] ?? '' }}</button>
</div>
</div>
</div>
</div>
</div>
<div class="modal fade" id="modalUpgradeConfigStepSure" tabindex="-1" role="dialog" aria-labelledby="myLargeModalLabel" aria-hidden="true">
<div class="modal-dialog modal-dialog-centered ">
<div class="modal-content">
<div class="modal-header">
<h5 class="modal-title mt-0" id="myLargeModalLabel">确认</h5>
<button type="button" class="close" data-dismiss="modal" aria-label="Close">
<span aria-hidden="true">&times;</span>
</button>
</div>
<div class="modal-body">
<p style="line-height: 100px;">您正在修改该产品的配置信息，请确认是否继续操作</p>
<div class="modal-footer">
<button type="button" class="btn btn-primary waves-effect waves-light submit">确认</button>
<button type="button" class="btn btn-secondary waves-effect goback">{{ $Lang['return'] ?? '' }}</button>
</div>
</div>
</div>
</div>
</div>

@include('theme::partials.page-script', ['qrScript' => 'qruser-upgrade-wallet'])
@include('theme::partials.page-script', ['qrScript' => 'qruser-upgrade-promo-shared'])
@include('theme::partials.page-script', ['qrScript' => 'qruser-upgrade-config-promo', 'qrScriptConfig' => [
    'productType' => (is_scalar($Detail['host_data']['type'] ?? null) ? (string) ($Detail['host_data']['type']) : ''),
    'id' => (is_scalar($themeQuery['id'] ?? null) ? (string) ($themeQuery['id']) : ''),
    'application' => (is_scalar($Lang['application'] ?? null) ? (string) ($Lang['application']) : ''),
    'remove' => (is_scalar($Lang['remove'] ?? null) ? (string) ($Lang['remove']) : ''),
]])
