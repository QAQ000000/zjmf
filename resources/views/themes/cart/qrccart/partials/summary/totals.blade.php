<table class="table mb-5 mt-2 ordersummary">
<tbody>
<tr>
<td class="qr-cart-muted mw-250">{{ $ConfigureTotal['product_name'] ?? '' }}:</td>
<td class="text-right">{{ $ConfigureTotal['currency']['prefix'] ?? '' }}{{ $ConfigureTotal['product_price'] ?? '' }}@if(($ConfigureTotal['product_setup_fee'] ?? null)>0)
+{{ $ConfigureTotal['currency']['prefix'] ?? '' }}{{ $ConfigureTotal['product_setup_fee'] ?? '' }}{{ $Lang['initial_installation_fee'] ?? '' }}@endif
</td>
</tr>
@foreach(($ConfigureTotal['child'] ?? []) as $configure)
<tr>
<td class="mw-250">
<span class="qr-cart-muted">{{ $configure['option_name'] ?? '' }}:</span>
@if(($configure['option_type'] ?? null) == '12')
@if(($configure['icon_flag'] ?? null))
<img class='mr-1' src='/upload/common/country/{{ $configure['icon_flag'] ?? '' }}.png' height='15'/>
@endif
@elseif(($configure['option_type'] ?? null) == '5')
@if(($configure['icon_os'] ?? null))
<img class='mr-1' src='/upload/common/system/{{ $configure['icon_os'] ?? '' }}.svg' height='20'/>
@endif
@endif
<span style="word-break: break-all;white-space: normal;">
{{ (($configure['qty'] ?? null)) ? (($configure['qty'] ?? null)) : (($configure['sub_name'] ?? null)) }}</span>
</td>
<td class="text-right">{{ $ConfigureTotal['currency']['prefix'] ?? '' }}{{ $configure['suboption_price'] ?? '' }}{{ (($configure['suboption_setup_fee'] ?? null) > 0) ? (' + ') . (($ConfigureTotal['currency']['prefix'] ?? null)) . (($configure['suboption_setup_fee'] ?? null)) . (($Lang['initial_installation_fee'] ?? null)) : '' }}</td>
</tr>
@endforeach

<tr>
<td class="pr-0">
<hr class="my-2">
</td>
<td class="pl-0">
<hr class="my-2">
</td>
</tr>
<!-- 有折扣时， 才显示总价 -->
@if(($ConfigureTotal['type'] ?? null))
<tr>
<td class="qr-cart-muted">{{ $Lang['price'] ?? '' }}:</td>
<td class="qr-cart-item-price text-right">
{{ $ConfigureTotal['currency']['prefix'] ?? '' }}{{ $ConfigureTotal['total'] ?? '' }}</td>
</tr>
@endif

@if(($ConfigureTotal['type'] ?? null))
<tr>
<td class="qr-cart-muted">
@if(($ConfigureTotal['type']['type'] ?? null) == '1')
<span class="">{{ $Lang['customer_discount_price'] ?? '' }}(<span class="discount-num"></span>{{ $Lang['fracture'] ?? '' }}):
</span>
@elseif(($ConfigureTotal['type']['type'] ?? null) == '2')
<span class="">{{ $Lang['customer_discount_province'] ?? '' }}<span class="discount-num">{{ $ConfigureTotal['currency']['prefix'] ?? '' }}{{ $ConfigureTotal['type']['bates'] ?? '' }}):</span>
</span>
@endif
</td>
<td class="qr-cart-item-price text-right">-
{{ $ConfigureTotal['currency']['prefix'] ?? '' }}{{ (bcsub(bcsub(($ConfigureTotal['total'] ?? null),($ConfigureTotal['sale_setupfee_total'] ?? null)),($ConfigureTotal['sale_signal_price'] ?? null)) ?? null) }}</td>
</tr>

@endif

<tr class="mobile-hide">
<td class="qr-cart-muted">{{ $Lang['total_price'] ?? '' }}:</td>
<td class="font-weight-bold qr-cart-item-price text-right">
@if(!($ConfigureTotal['type'] ?? null))
{{ $ConfigureTotal['currency']['prefix'] ?? '' }}{{ (bcadd(($ConfigureTotal['signal_price'] ?? null),($ConfigureTotal['signal_setupfee'] ?? null)) ?? null) }}@else
{{ $ConfigureTotal['currency']['prefix'] ?? '' }}{{ (bcadd(($ConfigureTotal['sale_signal_price'] ?? null),($ConfigureTotal['sale_setupfee_total'] ?? null)) ?? null) }}@endif
</td>
</tr>
</tbody>
</table>

<div class="text-sm-right mt-4 mt-sm-0 mobile-hide" style="position: absolute;bottom: 20px;right: 20px;">
<button type="button" style="cursor: pointer;" class="btn btn-primary" id="addToCartBtn"><i class="mdi mdi-cart-arrow-right mr-1"></i>{{ $Lang['add_cart'] ?? '' }}</button>
</div>
