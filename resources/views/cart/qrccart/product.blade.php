@extends($themeLayout ?? 'clientarea.layouts.fragment')
@section('content')

@include('cart.qrccart.topbar-categories')
<div class="row">
@if(!empty($Cart['products']))
@foreach(($Cart['products'] ?? []) as $list)
  <div class="col-sm-3">
    <div class="product-wrap-box" style="border:1px solid #fff;">
@if(($list['stock_control'] ?? null)==1)
      <p class="card-tag" style="position:absolute;top:16px;right:-1px;padding:2px 10px 2px 17px;background:linear-gradient(90deg,#f9faff 0,#ebf0fc 100%);border-radius:4px;font-size:12px;line-height:24px;font-weight:700;color:#3860f4;top:4px;;right:16px">{{ $Lang['stock'] ?? '' }}： {{ $list['qty'] ?? '' }}</p>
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
        <ul class="product-wrap-desc">
        {{ $list['description'] ?? '' }}        </ul>
      </div>
@if(($list['stock_control'] ?? null)==1 && ($list['qty'] ?? null)<1)
          <img src="@themeAsset('assets/img/saleout.svg')" style="position: absolute;top: 35px;right: 20px;width: 50px;" alt="">
          <a class="btn btn-warning" style="cursor: not-allowed;border-radius: 4px!important;">产品已售罄</a>
@else
        <a class="btn" style="border-color: {{ ($Night) ? ('#303243') : ('#0060ff') }};{{ ($Night) ? ('#303243') : ('color: #0060ff') }}!important;border-radius: 4px!important;" href="/cart?action=configureproduct&pid={{ $list['id'] ?? '' }}@if(($Get['site'] ?? null))&site={{ $Get['site'] ?? '' }}@endif">{{ $Lang['buy_now'] ?? '' }}</a>
@endif
    </div>
  </div>
@endforeach
@else
  <div class="col-md-12">
    <div class="no-data">
      <div class="empty">
        <img src="@themeAsset('assets/img/empty.svg')">
        <p>未查询到该区域下的相关产品</p>
      </div>
    </div>
  </div>
</div>
@endif
</div>
</div>
<script>
  $(function () {
  $('.cartitem').on('mouseover', function () {
  $(this).addClass('active')
  })
  $('.cartitem').on('mouseleave', function () {
  $(this).removeClass('active')
  })
  })
</script>

@endsection
