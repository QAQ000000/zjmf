<div class="modal fade" id="modalUpgradeStepTwo" tabindex="-1" role="dialog" aria-labelledby="myLargeModalLabel" aria-hidden="true">
<div class="modal-dialog modal-dialog-centered modal-lg">
<div class="modal-content">
<div class="modal-header">
<h5 class="modal-title mt-0" id="myLargeModalLabel">升降级</h5>
<button type="button" class="close" data-dismiss="modal" aria-label="Close">
<span aria-hidden="true">&times;</span>
</button>
</div>
<div class="modal-body">
<form>
<input type="hidden" style="display: none;" value="{{ $Token ?? '' }}" />

<div class="table-responsive">
<table class="table table-centered mb-0 table-nowrap">
<thead class="thead-light">
<tr>
<th scope="col">原产品</th>
<th scope="col"></th>
<th scope="col">升级产品</th>
<th scope="col">金额</th>
</tr>
</thead>
<tbody>
<tr>
<td>
  <h5 class="font-size-14 text-truncate" style="position: relative;">{{ $Upgrade['old_host']['host'] ?? '' }}</h5>
</td>
<td>
<img style="width:16px;" src="@themeAsset('assets/images/left-icon.png')" />
</td>
<td>
<h5 class="font-size-14 text-truncate">{{ $Upgrade['des'] ?? '' }}</h5>
</td>
<td>{{ $Upgrade['currency']['prefix'] ?? '' }}{{ $Upgrade['amount'] ?? '' }}{{ $Upgrade['currency']['suffix'] ?? '' }}/{{ $Upgrade['billingcycle_zh'] ?? '' }}</td>
</tr>
</tbody>
</table>
</div>
<!-- 文本框效果 -->
<div class="yhm-flex row">
<div class="col-lg-6">
<div class="d-flex mb-3 change-height" style="position:relative; margin-bottom: 0px !important">
<span class="tips-text">优惠码</span>
<img class="clear-icon" src="@themeAsset('assets/images/clear-icon.png')" />
<span class="error-text"></span>
@if(!($Upgrade['promo_code'] ?? null))
<input type="text" name="pormo_code" class="form-control get-input-focus" value="{{ $Upgrade['promo_code'] ?? '' }}" placeholder="优惠码" style="width:108px"/>
<button class="btn btn-primary ml-2 use_promo_code focus-button" disabled
type="button" style="width: auto;  height:38px">{{ $Lang['verification'] ?? '' }}</button>
@else
<span class="tips-text" style="display: block;">优惠码</span>
<span class="form-control" style="width:108px">{{ $Upgrade['promo_code'] ?? '' }}</span>
<button class="btn btn-primary ml-2 remove_promo_code" type="button" style="width: 56px; height:38px">{{ $Lang['modify'] ?? '' }}</button>
@endif
</div>

@if(($Upgrade['has_renew'] ?? null) == true)
<div class="tips-div"><img src="@themeAsset('assets/images/warning-icon.png')">发现尚未支付的续费账单，续费账单将会被删除<font>x</font></div>
@endif
</div>
<div class="col-lg-6">
<!-- 优惠码 -->
@if(($Upgrade['promo_msg'] ?? null))
<div class="text-right font-size-18" style="font-size: 12px !important; color:#999 !important; margin-bottom:10px !important">
@if(($Upgrade['promo_msg']['type'] ?? null) == 'percent')
{{ $Lang['discount_code'] ?? '' }}({{ (($Upgrade['promo_msg']['value'] ?? null) / 10 ?? null) }}{{ $Lang['fracture'] ?? '' }})：<span class="text-primary" style="font-size: 12px !important; color:#333 !important">-{{ $Upgrade['currency']['prefix'] ?? '' }}{{ $Upgrade['discount'] ?? '' }}{{ $Upgrade['currency']['suffix'] ?? '' }}</span>
@elseif(($Upgrade['promo_msg']['type'] ?? null) == 'fixed')
{{ $Lang['discount_code'] ?? '' }}({{ $Lang['reduction'] ?? '' }}{{ $Upgrade['currency']['prefix'] ?? '' }}{{ $Upgrade['promo_msg']['value'] ?? '' }}{{ $Upgrade['currency']['suffix'] ?? '' }}): <span class="text-primary" style="font-size: 12px !important; color:#333 !important">-{{ $Upgrade['currency']['prefix'] ?? '' }}{{ $Upgrade['discount'] ?? '' }}{{ $Upgrade['currency']['suffix'] ?? '' }}</span>
@elseif(($Upgrade['promo_msg']['type'] ?? null) == 'override')
{{ $Lang['discount_code'] ?? '' }}({{ $Lang['replacement_price'] ?? '' }}): <span class="text-primary" style="font-size: 12px !important; color:#333 !important">-{{ $Upgrade['currency']['prefix'] ?? '' }}{{ $Upgrade['discount'] ?? '' }}{{ $Upgrade['currency']['suffix'] ?? '' }}</span>
@elseif(($Upgrade['promo_msg']['type'] ?? null) == 'free')
{{ $Lang['discount_code'] ?? '' }}（{{ $Lang['free_installation'] ?? '' }}）: <span class="text-primary" style="font-size: 12px !important; color:#333 !important">-{{ $Upgrade['currency']['prefix'] ?? '' }}{{ $Upgrade['discount'] ?? '' }}{{ $Upgrade['currency']['suffix'] ?? '' }}</span>
@endif
</div>
@endif
<!-- 用户有折扣时 -->
@if(($Upgrade['type'] ?? null))
<div class="text-right font-size-18" style="font-size: 12px !important; color:#999 !important; margin-bottom:10px !important">
@if(($Upgrade['type']['type'] ?? null) == '1')
{{ $Lang['customer_discount_price'] ?? '' }}({{ $Upgrade['type']['bates'] ?? '' }}{{ $Lang['fracture'] ?? '' }})：<span class="text-primary" style="font-size: 12px !important; color:#333 !important">-{{ $Upgrade['currency']['prefix'] ?? '' }}{{ $Upgrade['saleproducts'] ?? '' }}{{ $Upgrade['currency']['suffix'] ?? '' }}</span>
@elseif(($Upgrade['type']['type'] ?? null) == '2')
{{ $Lang['customer_discount_province'] ?? '' }}{{ $Upgrade['currency']['prefix'] ?? '' }}{{ $Upgrade['type']['bates'] ?? '' }}{{ $Upgrade['currency']['suffix'] ?? '' }}): <span class="text-primary" style="font-size: 12px !important; color:#333 !important">-{{ $Upgrade['currency']['prefix'] ?? '' }}{{ $Upgrade['saleproducts'] ?? '' }}{{ $Upgrade['currency']['suffix'] ?? '' }}</span>
@endif
</div>
@endif
<div class="text-right font-size-18" style="font-size: 12px !important; color:#999 !important; margin-bottom:10px !important">
总计：<span class="text-primary" style="color:#6064FF !important;font-size:12px !important">{{ $Upgrade['currency']['prefix'] ?? '' }}<font style="font-weight: bold !important; font-size:18px !important">{{ $Upgrade['amount_total'] ?? '' }}</font>{{ $Upgrade['currency']['suffix'] ?? '' }}/{{ $Upgrade['billingcycle_zh'] ?? '' }}</span>
</div>
</div>
</div>
</form>
<div class="modal-footer">
<button type="button" class="btn btn-primary waves-effect waves-light submit">下一步</button>
<button type="button" class="btn btn-secondary waves-effect goback">返回</button>
</div>
</div>
</div>
</div>
</div>

@include('theme::partials.page-script', ['qrScript' => 'qruser-upgrade-wallet'])
@include('theme::partials.page-script', ['qrScript' => 'qruser-upgrade-promo-shared'])
@include('theme::partials.page-script', ['qrScript' => 'qruser-upgrade-product-promo', 'qrScriptConfig' => [
    'productType' => (is_scalar($Detail['host_data']['type'] ?? null) ? (string) ($Detail['host_data']['type']) : ''),
    'id' => (is_scalar($themeQuery['id'] ?? null) ? (string) ($themeQuery['id']) : ''),
]])
