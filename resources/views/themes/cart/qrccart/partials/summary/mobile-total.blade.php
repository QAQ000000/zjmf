<!-- 移动端底部价格展示 -->
<div class="mobile-bottom-total">
 <span class="total" style="position: fixed;left: 25px;color: #0064ff">{{ $Lang['total_price'] ?? '' }}：@if(!($ConfigureTotal['type'] ?? null))
{{ $ConfigureTotal['currency']['prefix'] ?? '' }}{{ (bcadd(($ConfigureTotal['signal_price'] ?? null),($ConfigureTotal['signal_setupfee'] ?? null)) ?? null) }}@else
{{ $ConfigureTotal['currency']['prefix'] ?? '' }}{{ (bcadd(($ConfigureTotal['sale_signal_price'] ?? null),($ConfigureTotal['sale_setupfee_total'] ?? null)) ?? null) }}@endif</span>
 <button type="button" style="cursor: pointer;border-radius: 0px;" class="btn btn-primary" id="addToCartBtnTwo"><i class="mdi mdi-cart-arrow-right mr-1"></i>{{ $Lang['add_cart'] ?? '' }}</button>
</div>
