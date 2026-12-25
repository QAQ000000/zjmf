@use('App\Services\Products\ProductDescription', 'ProductDescription')
<div class="row">
@if(!empty($Cart['products']))
@foreach(($Cart['products'] ?? []) as $list)
  <div class="col-sm-3">
    <div class="product-wrap-box qr-cart-product">
@if(($list['available_stock'] ?? null) !== null)
      <p class="card-tag qr-stock">{{ $Lang['stock'] ?? '' }}： {{ $list['available_stock'] }}</p>
@endif
      <div class="product-wrap-head">
        <div class="product-wrap-title">
        {{ $list['name'] ?? '' }}        </div>
@if(($list['sale_price'] ?? null)>0)
        <!-- 优化后的折扣价格显示 -->
        <div class="product-wrap-price position-relative">
          <div class="discount-badge">
            <span class="discount-percent">{{ (round(((($list['product_price'] ?? null) - ($list['sale_price'] ?? null)) / ($list['product_price'] ?? null)) * 100) ?? null) }}%折扣</span>
          </div>
          <div class="current-price">
            <span class="big sale-price">{{ $Cart['currency']['prefix'] ?? '' }} {{ $list['sale_price'] ?? '' }} {{ $Cart['currency']['suffix'] ?? '' }}</span>
            <span class="billing-cycle"> / 月</span>
          </div>
          <div class="original-price-line">
            <span class="original-price-text">原价：</span>
            <span class="original-price-value">{{ $Cart['currency']['prefix'] ?? '' }} {{ $list['product_price'] ?? '' }}</span>
            <span class="billing-cycle-original"> / {{ $list['billingcycle_zh'] ?? '' }}</span>
          </div>
          <div class="savings-amount">
            <span class="savings-text">立省：</span>
            <span class="savings-value">{{ $Cart['currency']['prefix'] ?? '' }} {{ (($list['product_price'] ?? null) - ($list['sale_price'] ?? null) ?? null) }}</span>
          </div>
        </div>
@if(($list['ontrial'] ?? null)==1)
        <div class="trial-price">
          <span class="trial-label">试用价格：</span>
          <span class="trial-amount">{{ $Cart['currency']['prefix'] ?? '' }} {{ (($list['ontrial_setup_fee'] ?? null)+($list['ontrial_price'] ?? null) ?? null) }}</span>
          <span class="trial-period"> / {{ $Lang['on_trial'] ?? '' }} {{ $list['ontrial_cycle'] ?? '' }} {{ (($list['ontrial_cycle_type'] ?? null) == 'day' ? ($Lang['day'] ?? null) : ($Lang['hour'] ?? null) ?? null) }}</span>
        </div>
@endif
@else
        <div class="product-wrap-price">
          <span class="big">{{ $Cart['currency']['prefix'] ?? '' }} {{ $list['product_price'] ?? '' }} {{ $Cart['currency']['suffix'] ?? '' }} / {{ $list['billingcycle_zh'] ?? '' }}</span>
        </div>
@if(($list['ontrial'] ?? null)==1)
        <div class="big"> {{ $Cart['currency']['prefix'] ?? '' }}          {{ (($list['ontrial_setup_fee'] ?? null)+($list['ontrial_price'] ?? null) ?? null) }} / {{ $Lang['on_trial'] ?? '' }} {{ $list['ontrial_cycle'] ?? '' }} {{ (($list['ontrial_cycle_type'] ?? null) == 'day' ? ($Lang['day'] ?? null) : ($Lang['hour'] ?? null) ?? null) }}        </div>
@endif
@endif
        <div class="product-wrap-desc qr-product-description">
          {!! ProductDescription::html($list['description'] ?? '') !!}
        </div>
      </div>
@if(($list['available_stock'] ?? null) === 0)
          <img src="@themeAsset('assets/img/saleout.svg')" style="position: absolute;top: 35px;right: 20px;width: 50px;" alt="">
          <x-qruser.button variant="warning" class="qr-cart-unavailable" disabled>产品已售罄</x-qruser.button>
@else
        <x-qruser.button variant="primary" class="qr-cart-buy" :href="'/cart?'.http_build_query(array_filter(['action' => 'configureproduct', 'pid' => $list['id'] ?? '', 'site' => $Get['site'] ?? null], static fn ($value) => $value !== null && $value !== ''))">{{ $Lang['buy_now'] ?? '' }}</x-qruser.button>
@endif
    </div>
  </div>
@endforeach
@else
  <div class="col-md-12">
    <x-qruser.empty>
      <div class="empty">
        <img src="@themeAsset('assets/img/empty.svg')" alt="">
        <p>未查询到该区域下的相关产品</p>
      </div>
    </x-qruser.empty>
  </div>
@endif
</div>
