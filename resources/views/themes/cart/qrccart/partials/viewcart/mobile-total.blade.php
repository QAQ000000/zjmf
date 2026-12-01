@use('App\Services\Theme\ThemeOutput', 'Theme')
<!-- 移动端底部价格展示 -->
<div class="mobile-bottom-total">
<div class="font-size-16 mt-2 d-flex justify-content-between" style="padding:0px 20px">
<span>{{ $Lang['total'] ?? '' }}:</span>
@if(($ShopData['cart_products'] ?? null))
<span style="color:#999999; font-size:12px">共<span class="len-num">{{ (count(($ShopData['cart_products'] ?? null)) ?? null) }}</span>件<strong
class="font-size-18 text-primary" style="margin-left: 10px;">{{ $ShopData['currency']['prefix'] ?? '' }}<span class="price-num">{{ $ShopData['total_price'] ?? '' }}</span></strong></span>
@else
0.00
@endif
</div>
<div class="d-print-none">
<div class="payDiv mobile-flex">
<div class="custom-control custom-checkboxalign-items-end mr-2">
<input type="checkbox" class="custom-control-input" id="terms" name="terms" value="1" required>
<label class="custom-control-label" for="terms">{{ $Lang['agree'] ?? '' }}<a href="{{ Theme::url(($Setting['web_tos_url'] ?? null), false) }}" target="blank">{{ $Lang['terms_service'] ?? '' }}</a></label>
<!-- <div class="invalid-feedback">你在提交之前必须同意。</div> -->

<!-- <input type="checkbox" class="custom-control-input" id="terms" name="terms" value="1">
<label class="custom-control-label" for="terms">
{{ $Lang['agree'] ?? '' }}<a href="{{ Theme::url(($Setting['web_tos_url'] ?? null), false) }}" target="blank">{{ $Lang['terms_service'] ?? '' }}</a>
</label>-->
</div>
<div class="text-sm-right mt-2">
<button class="btn btn-primary w-100" type="submit" {{ (!($ShopData['cart_products'] ?? null)) ? ('disabled') : '' }}><i
class="mdi mdi-truck-fast mr-1"></i>{{ $Lang['check_out_now'] ?? '' }}</button>
</div>
</div>
<!-- <div class="text-sm-right mt-2 deleteBtn">
<button class="btn btn-danger w-100" type="button">{{ $Lang['delete'] ?? '' }}</button>
</div> -->
</div>
</div>
</div>
