@use('App\Services\Theme\ThemeOutput', 'Theme')
@if(($Setting['cart_product_description'] ?? null))
<div class="alert alert-success alert-dismissable mt-5">{!! Theme::html($Setting['cart_product_description'] ?? '') !!}</div>
@endif
<!--销售-->
@if($Userinfo && ($Userinfo['user']['sale_id'] ?? null) == '0' && $sale_setting == '2')
<div class="col-sm-12 mb-3 qr-cart-muted">{{ $Lang['sales_representative'] ?? '' }}</div>
<div class="col-sm-6">
<select name="sale_id" class="form-control selectpicker"  data-style="btn-default">
<option value="0">{{ $Lang['nothing_two'] ?? '' }}</option>
@foreach(($saler ?? []) as $saler)
<option value="{{ $saler['id'] ?? '' }}" {{ (($sale && $sale == ($saler['id'] ?? null))) ? (' selected ') : '' }}>{{ $saler['user_nickname'] ?? '' }}</option>
@endforeach
</select>
</div>
@endif

<div class="col-sm-12 my-3 qr-cart-muted">客户备注</div>
<div class="col-sm-6">
<input type="text" class="form-control remarksInput" placeholder="选填，请先和商家协商一致" value="" maxLength="200" name="notes">
</div>

<p class="mt-5">{{ $Lang['payment_method'] ?? '' }}</p>

<div class="col-sm-12 mb-3 checkbox checkDiv" style="display: flex;align-items: center;">
<!-- 其他方式：
<input type="radio" name="paymt" data-name="switch" value="" id="paymt"> -->
@if(($Userinfo['user']['credit'] ?? null) > 0)
<div class="checkboxDiv">
<input class="payment-checkbox" type="checkbox" name="paymt" data-name="switch" value="credit" id="paymt" style="margin-right:5px"
{{ ((isset($ShopData['total_price']) && ($ShopData['total_price'] ?? null) <= ($Userinfo['user']['credit'] ?? null))) ? (' checked ') : '' }} > 使用余额支付
<span class="mr-1" style="margin-left: 35px;">
<img width="20" src="@themeAsset('assets/img/gold.svg')" alt="">
</span>
{{ $ShopData['currency']['prefix'] ?? '' }}{{ $Userinfo['user']['credit'] ?? '' }}</div>

@endif

@if(!empty($client['is_open_credit_limit']) && ($client['credit_limit_balance'] ?? null) >= ($ShopData['total_price'] ?? null) && $is_open_shd_credit_limit)
<div class="checkboxDiv">
<input class="payment-checkbox" type="checkbox" name="paymt" data-name="switch" value="credit_limit" id="paymt" style="margin-right:5px;"> 使用信用额支付
<span class="mr-1" style="margin-left: 35px;padding-bottom:5px;">
<img width="20" src="@themeAsset('assets/img/CreditCard.png')" alt="">
</span>
{{ $ShopData['currency']['prefix'] ?? '' }}{{ $client['credit_limit_balance'] ?? '' }}</div>
@endif
</div>

<div class="row">
@foreach(($ShopData['gateway_list'] ?? []) as $list)
<div class="col-sm-3 addfunds">

<label class="addfunds-payment {{ (($list['name'] ?? null)==($ShopData['default_gateway'] ?? null)) ? ('active') : '' }}"
data-payment="{{ $list['name'] ?? '' }}" title="" data-toggle="tooltip" data-placement="bottom"
data-original-title="{{ $list['title'] ?? '' }}">
<input type="radio" name="payment" class="sr-only" value="{{ $list['name'] ?? '' }}" @if(($list['name'] ?? null)==($ShopData['default_gateway'] ?? null))checked="checked" @endif>
@if(($list['author_url'] ?? null))
<img src="{{ Theme::url(($list['author_url'] ?? null), true) }}" alt="{{ $list['title'] ?? '' }}" />
@else
{{ $list['title'] ?? '' }}@endif
</label>
</div>
@endforeach
</div>
