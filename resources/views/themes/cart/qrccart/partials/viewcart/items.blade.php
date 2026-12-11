<div style="max-height: 50vh; overflow: auto; padding:0px 20px">
@foreach(($ShopData['cart_products'] ?? []) as $cart_val=>$cart)
<address>
<div class="d-flex justify-content-between">
<div style="display:flex;">

<strong>{{ $cart['productsname'] ?? '' }}:</strong>
</div>
@if(($cart['allow_qty'] ?? null)==1)
<div class="cart_qty form-inline">
<input type="hidden" name="i" value="{{ $cart_val ?? '' }}">
<input type="number" name="qty" class="number form-control" value="{{ $cart['qty'] ?? '' }}" min="1"
max="{{ min($cart['available_stock'] ?? PHP_INT_MAX, \App\Services\Cart\CheckoutCartInput::MAX_QUANTITY) }}" step="1" required
style="width: 70px;height:33.33px">
<button type="button" class="btn btn-sm qr-cart-update"
onclick="if (this.previousElementSibling.reportValidity()) cartQtyBtn(this)">{{ $Lang['to_update'] ?? '' }}</button>
</div>
@endif
<div>
<a href="cart?action=configureproduct&pid={{ $cart['productid'] ?? '' }}&i={{ $cart_val ?? '' }}"><i
class="fas fa-pen mr-1"></i></a>
<a href="javascript:;" data-cart-remove="{{ $cart_val ?? '' }}">
<i class="fas fa-times-circle"></i>
</a>
</div>
</div>
<div class="goods_info">
<span class="title"><font class="zk"> &gt; </font>{{ $cart['conf']['host'] ?? '' }}</span>
@foreach(($cart['conf_child'] ?? []) as $son_v)
<div class="info">{{ $son_v['name'] ?? '' }}：<font>{{ $son_v['sub_name'] ?? '' }}</font></div>
@endforeach

</div>
@foreach(($cart['configoptions'] ?? []) as $configoptions_key=>$configoptions_val)
<p class="mb-0">{{ $configoptions_key ?? '' }} : <span class="font-weight-medium">{{ $configoptions_val['value'] ?? '' }}</span>
</p>
@endforeach

</address>
@if(($cart['type'] ?? null))
<div class="font-size-16 mt-2 d-flex justify-content-between" style=""><span style="font-size: 12px;">{{ $Lang['price'] ?? '' }}:</span>
@if(($ShopData['cart_products'] ?? null))
<span class="qr-cart-item-price">{{ $ShopData['currency']['prefix'] ?? '' }}{{ $cart['product_pricing'] ?? '' }}</span>
@else
0.00
@endif
</div>


<div class="font-size-16 mt-2 d-flex justify-content-between" style="">
@if(($cart['type']['type'] ?? null)== '1')
<span style="font-size: 12px;">{{ $Lang['customer_discount_price'] ?? '' }}(<span class="discount-num">{{ $cart['type']['bates'] ?? '' }}</span>{{ $Lang['fracture'] ?? '' }}):
</span>
@elseif(($cart['type']['type'] ?? null)== '2')
<span style="font-size: 12px;">{{ $Lang['customer_discount_province'] ?? '' }}<span class="discount-num">{{ $ShopData['currency']['prefix'] ?? '' }}{{ $cart['type']['bates'] ?? '' }}):</span>
</span>
@endif

<span class="qr-cart-item-price">-{{ $ShopData['currency']['prefix'] ?? '' }}{{ $cart['saleproducts'] ?? '' }}</span>
</div>
@endif
<div class="font-size-16 mt-2 d-flex justify-content-between"><span style="font-size: 12px;">{{ $Lang['subtotal'] ?? '' }}:</span>
@if(($ShopData['cart_products'] ?? null))
@if(($cart['type'] ?? null))
<span style="font-size: 12px;">{{ $ShopData['currency']['prefix'] ?? '' }}<strong
class="font-size-18">{{ (bcmul(($cart['_sale_price'] ?? null),($cart['qty'] ?? null),2) ?? null) }}</strong></span>
@else
<span style="font-size: 12px;">{{ $ShopData['currency']['prefix'] ?? '' }}<strong
class="font-size-18">{{ (bcmul(($cart['product_pricing'] ?? null),($cart['qty'] ?? null),2) ?? null) }}</strong></span>
@endif
@else
0.00
@endif
</div>
<!-- 优惠码 -->
<!-- <div class="font-size-16 mt-2 d-flex justify-content-between" style="padding-bottom: 10px;margin-bottom: 20px;border-bottom: #ddd 1px solid;">
<span style="font-size: 12px;">优惠：</span>

<span class="font-size-18">-$120</span>
</div> -->
@endforeach

</div>
