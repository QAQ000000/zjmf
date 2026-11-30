<?php echo \App\Services\Theme\BladeRenderer::GENERATED_PREFIX; ?>

@include('cart.qrccart.topbar-categories', ['themeAutoInclude' => false, '__includeAttrs' => []])
<div class="row">
@if(!empty($Cart['products']))
@foreach((($Cart['products'] ?? null) ?? []) as $list)
  <div class="col-sm-3">
    <div class="product-wrap-box" style="border:1px solid #fff;">
@if(($list['stock_control'] ?? null)==1)
      <p class="card-tag" style="position:absolute;top:16px;right:-1px;padding:2px 10px 2px 17px;background:linear-gradient(90deg,#f9faff 0,#ebf0fc 100%);border-radius:4px;font-size:12px;line-height:24px;font-weight:700;color:#3860f4;top:4px;;right:16px">{{ \App\Services\Theme\BladeRenderer::text((($Lang['stock'] ?? null) ?? null)) }}： {{ \App\Services\Theme\BladeRenderer::text((($list['qty'] ?? null) ?? null)) }}</p>
@endif
      <div class="product-wrap-head">
        <div class="product-wrap-title">
        {{ \App\Services\Theme\BladeRenderer::text((($list['name'] ?? null) ?? null)) }}        </div>
@if(($list['sale_price'] ?? null)>0)
        <!-- 优化后的折扣价格显示 -->
        <div class="product-wrap-price position-relative">
          <div class="discount-badge">
            <span class="discount-percent">{{ \App\Services\Theme\BladeRenderer::text((round(((($list['product_price'] ?? null) - ($list['sale_price'] ?? null)) / ($list['product_price'] ?? null)) * 100) ?? null)) }}%折扣</span>
          </div>
          <div class="current-price">
            <span class="big sale-price">{{ \App\Services\Theme\BladeRenderer::text((($Cart['currency']['prefix'] ?? null) ?? null)) }} {{ \App\Services\Theme\BladeRenderer::text((($list['sale_price'] ?? null) ?? null)) }} {{ \App\Services\Theme\BladeRenderer::text((($Cart['currency']['suffix'] ?? null) ?? null)) }}</span>
            <span class="billing-cycle"> / 月</span>
          </div>
          <div class="original-price-line">
            <span class="original-price-text">原价：</span>
            <span class="original-price-value">{{ \App\Services\Theme\BladeRenderer::text((($Cart['currency']['prefix'] ?? null) ?? null)) }} {{ \App\Services\Theme\BladeRenderer::text((($list['product_price'] ?? null) ?? null)) }}</span>
            <span class="billing-cycle-original"> / {{ \App\Services\Theme\BladeRenderer::text((($list['billingcycle_zh'] ?? null) ?? null)) }}</span>
          </div>
          <div class="savings-amount">
            <span class="savings-text">立省：</span>
            <span class="savings-value">{{ \App\Services\Theme\BladeRenderer::text((($Cart['currency']['prefix'] ?? null) ?? null)) }} {{ \App\Services\Theme\BladeRenderer::text((($list['product_price'] ?? null) - ($list['sale_price'] ?? null) ?? null)) }}</span>
          </div>
        </div>
@if(($list['ontrial'] ?? null)==1)
        <div class="trial-price">
          <span class="trial-label">试用价格：</span>
          <span class="trial-amount">{{ \App\Services\Theme\BladeRenderer::text((($Cart['currency']['prefix'] ?? null) ?? null)) }} {{ \App\Services\Theme\BladeRenderer::text((($list['ontrial_setup_fee'] ?? null)+($list['ontrial_price'] ?? null) ?? null)) }}</span>
          <span class="trial-period"> / {{ \App\Services\Theme\BladeRenderer::text((($Lang['on_trial'] ?? null) ?? null)) }} {{ \App\Services\Theme\BladeRenderer::text((($list['ontrial_cycle'] ?? null) ?? null)) }} {{ \App\Services\Theme\BladeRenderer::text((($list['ontrial_cycle_type'] ?? null) == 'day' ? ($Lang['day'] ?? null) : ($Lang['hour'] ?? null) ?? null)) }}</span>
        </div>
@endif
@else
        <div class="product-wrap-price">
          <span class="big">{{ \App\Services\Theme\BladeRenderer::text((($Cart['currency']['prefix'] ?? null) ?? null)) }} {{ \App\Services\Theme\BladeRenderer::text((($list['product_price'] ?? null) ?? null)) }} {{ \App\Services\Theme\BladeRenderer::text((($Cart['currency']['suffix'] ?? null) ?? null)) }} / {{ \App\Services\Theme\BladeRenderer::text((($list['billingcycle_zh'] ?? null) ?? null)) }}</span>
        </div>
@if(($list['ontrial'] ?? null)==1)
        <div class="big"> {{ \App\Services\Theme\BladeRenderer::text((($Cart['currency']['prefix'] ?? null) ?? null)) }}          {{ \App\Services\Theme\BladeRenderer::text((($list['ontrial_setup_fee'] ?? null)+($list['ontrial_price'] ?? null) ?? null)) }} / {{ \App\Services\Theme\BladeRenderer::text((($Lang['on_trial'] ?? null) ?? null)) }} {{ \App\Services\Theme\BladeRenderer::text((($list['ontrial_cycle'] ?? null) ?? null)) }} {{ \App\Services\Theme\BladeRenderer::text((($list['ontrial_cycle_type'] ?? null) == 'day' ? ($Lang['day'] ?? null) : ($Lang['hour'] ?? null) ?? null)) }}        </div>
@endif
@endif
        <ul class="product-wrap-desc">
        {{ \App\Services\Theme\BladeRenderer::text((($list['description'] ?? null) ?? null)) }}        </ul>
      </div>
@if(($list['stock_control'] ?? null)==1 && ($list['qty'] ?? null)<1)
          <img src="@themeAsset('assets/img/saleout.svg', '/', 'province', 'cart')" style="position: absolute;top: 35px;right: 20px;width: 50px;" alt="">
          <a class="btn btn-warning" style="cursor: not-allowed;border-radius: 4px!important;">产品已售罄</a>
@else
        <a class="btn" style="border-color: @if($Night)#303243<?php ?>@else#0060ff<?php ?>@endif;@if($Night)#303243<?php ?>@else<?php ?>color: #0060ff<?php ?>@endif!important;border-radius: 4px!important;" href="/cart?action=configureproduct&pid={{ \App\Services\Theme\BladeRenderer::text((($list['id'] ?? null) ?? null)) }}@if(($Get['site'] ?? null))&site={{ \App\Services\Theme\BladeRenderer::text((($Get['site'] ?? null) ?? null)) }}@endif">{{ \App\Services\Theme\BladeRenderer::text((($Lang['buy_now'] ?? null) ?? null)) }}</a>
@endif
    </div>
  </div>
@endforeach
@else
  <div class="col-md-12">
    <div class="no-data">
      <div class="empty">
        <img src="@themeAsset('static/images/empty.svg', '/', 'user', 'clientarea')">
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
