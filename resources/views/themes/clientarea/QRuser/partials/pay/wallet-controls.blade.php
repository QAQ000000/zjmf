<div class="modal-footer mt-2 d-flex justify-content-between ">
<div class="d-flex align-items-center footer-pay-balance ">

@if(($Action ?? null)!='recharge')
@if(($Pay['credit'] ?? null)>0)
<span class="mr-2">
<img width="20" src="@themeAsset('assets/images/gold.svg')" alt="">
</span>
<span class="font-weight-bold mr-2">
当前余额{{ $ViewBilling['currency']['prefix'] ?? '' }}{{ $Pay['credit'] ?? '' }}</span>
<div class="custom-control custom-checkbox">
<input type="checkbox" name="use_credit" class="custom-control-input use_credit" id="customCheckPay" @checked(($Pay['use_credit'] ?? null)==1)>
<label class="custom-control-label" for="customCheckPay">使用余额支付</label>
</div>
@endif
@endif

</div>
<div>

@if((($Pay['use_credit'] ?? null)==1&&($Pay['credit_enough'] ?? null)==1) || ($Pay['pay'] ?? null)==true)
<button type="button" class="btn btn-primary  waves-effect pay-now" onclick="payNow()">立即支付</button>
@endif

</div>
</div>
