
{include file="cart/qrccart/topbar-categories"}
<div class="row">
{if !empty($Cart.products)}
{foreach $Cart.products as $list}
  <div class="col-sm-3">
    <div class="product-wrap-box" style="border:1px solid #fff;">
{if $list.stock_control==1}
      <p class="card-tag" style="position:absolute;top:16px;right:-1px;padding:2px 10px 2px 17px;background:linear-gradient(90deg,#f9faff 0,#ebf0fc 100%);border-radius:4px;font-size:12px;line-height:24px;font-weight:700;color:#3860f4;top:4px;;right:16px">{$Lang.stock}： {$list.qty}</p>
{/if}
      <div class="product-wrap-head">
        <div class="product-wrap-title">
        {$list.name}
        </div>
{if $list.sale_price>0}
        <!-- 优化后的折扣价格显示 -->
        <div class="product-wrap-price position-relative">
          <div class="discount-badge">
            <span class="discount-percent">{:round((($list.product_price - $list.sale_price) / $list.product_price) * 100)}%折扣</span>
          </div>
          <div class="current-price">
            <span class="big sale-price">{$Cart.currency.prefix} {$list.sale_price} {$Cart.currency.suffix}</span>
            <span class="billing-cycle"> / 月</span>
          </div>
          <div class="original-price-line">
            <span class="original-price-text">原价：</span>
            <span class="original-price-value">{$Cart.currency.prefix} {$list.product_price}</span>
            <span class="billing-cycle-original"> / {$list.billingcycle_zh}</span>
          </div>
          <div class="savings-amount">
            <span class="savings-text">立省：</span>
            <span class="savings-value">{$Cart.currency.prefix} {:$list.product_price - $list.sale_price}</span>
          </div>
        </div>
{if $list.ontrial==1}
        <div class="trial-price">
          <span class="trial-label">试用价格：</span>
          <span class="trial-amount">{$Cart.currency.prefix} {$list.ontrial_setup_fee+$list.ontrial_price}</span>
          <span class="trial-period"> / {$Lang.on_trial} {$list.ontrial_cycle} {$list.ontrial_cycle_type == 'day' ? $Lang.day : $Lang.hour}</span>
        </div>
{/if}
{else}
        <div class="product-wrap-price">
          <span class="big">{$Cart.currency.prefix} {$list.product_price} {$Cart.currency.suffix} / {$list.billingcycle_zh}</span>
        </div>
{if $list.ontrial==1}
        <div class="big"> {$Cart.currency.prefix}
          {$list.ontrial_setup_fee+$list.ontrial_price} / {$Lang.on_trial} {$list.ontrial_cycle} {$list.ontrial_cycle_type == 'day' ? $Lang.day : $Lang.hour}
        </div>
{/if}
{/if}
        <ul class="product-wrap-desc">
        {$list.description}
        </ul>
      </div>
{if $list.stock_control==1 && $list.qty<1}
          <img src="/themes/cart/province/assets/img/saleout.svg" style="position: absolute;top: 35px;right: 20px;width: 50px;" alt="">
          <a class="btn btn-warning" style="cursor: not-allowed;border-radius: 4px!important;">产品已售罄</a>
{else}
        <a class="btn" style="border-color: {if $Night}#303243{else/}#0060ff{/if};{if $Night}#303243{else/}color: #0060ff{/if}!important;border-radius: 4px!important;" href="/cart?action=configureproduct&pid={$list.id}{if $Get.site}&site={$Get.site}{/if}">{$Lang.buy_now}</a>
{/if}
    </div>
  </div>
{/foreach}
{else/}
  <div class="col-md-12">
    <div class="no-data">
      <div class="empty">
        <img src="/themes/clientarea/user/static/images/empty.svg">
        <p>未查询到该区域下的相关产品</p>
      </div>
    </div>
  </div>
</div>
{/if}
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
