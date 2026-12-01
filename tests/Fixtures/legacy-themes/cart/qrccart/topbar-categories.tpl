<link rel="stylesheet" type="text/css" href="../themes/cart/qrccart/assets/css/topbar.css" />
{if $CustomDepot.cartround != '1'}{else/}
<link rel="stylesheet" type="text/css" href="../themes/cart/qrccart/assets/css/round.qr.css" />
{/if}
<!-- 字体引用已优化：移除重复的字体引用，继承用户中心侧边栏的字体设置 -->
<link rel="stylesheet" type="text/css" href="../themes/cart/qrccart/assets/css/toastr.min.css" />
<link rel="stylesheet" type="text/css" href="../themes/cart/qrccart/assets/css/custom.css" />
{if $CustomDepot.GG}
<link rel="stylesheet" type="text/css" href="../themes/cart/qrccart/assets/jconfirm/jquery-confirm.min.css" />
<script type="text/javascript" src="../themes/cart/qrccart/assets/jconfirm/jquery-confirm.min.js"></script>
{else/}{/if}
{if $CustomDepot.AlertGG != '1'}{else/}
<div class="app-expense-alert">
  <span class="app-expense-alert__decoration">
    <i class="app-expense-icon app-expense-icon-infoblue" role="img" aria-label="infoblue"></i>
  </span>
  <div class="app-expense-alert__info">{$Setting.company_name}公告
    <br>
    <strong>
      <b>{$CustomDepot.GG}</b>
    </strong>
  </div>
</div>
{/if}
<div class="project-item">
  <div class="project-item-name">
    <span>产品导航</span>
  </div>
  <div class="product-info clearfix">
    <div class="firstgroup_box mb-2" style="border: 1px solid #fff;border-radius: 0px;">
      <div class="firstgroup_box_prov mr-2">分类：</div>
      <div class="firstgroup_box_group">
{foreach $Cart.product_groups as $index=>$first}
{if $first.id==$Think.get.fid || (!$Think.get.fid && $index==0)}
        <div class="firstgroup_item pointer active">
          <a style="color:#fff;" href="/cart?fid={$first.id}{if $Get.site}&site={$Get.site}{/if}">{$first.name}</a>
        </div>
{assign name="cart_first_id" value="$first.id" /}
{assign name="cart_second" value="$first.second" /}
{else/}
        <div class="firstgroup_item pointer">
          <a href="/cart?fid={$first.id}{if $Get.site}&site={$Get.site}{/if}">{$first.name}</a>
        </div>
{/if}
{/foreach}
      </div>
    </div>
    <div class="secondgroup_box mb-2" style="border: 1px solid #fff;">
      <div class="secondgroup_box_area mr-2">产品：</div>
      <div class="secondgroup_box_group">
{foreach $cart_second as $index=>$secondItem}
{if $secondItem.id == $Think.get.gid || (!$Think.get.gid && $index==0)}
        <div class="secondgroup_item pointer active">
          <a style="color:#fff;" href="/cart?fid={$cart_first_id}&gid={$secondItem.id}{if $Get.site}&site={$Get.site}{/if}">{$secondItem.name}</a>
        </div>
{assign name="cart_gid" value="$secondItem.id" /}
{else/}
        <div class="secondgroup_item pointer">
          <a href="/cart?fid={$cart_first_id}&gid={$secondItem.id}{if $Get.site}&site={$Get.site}{/if}">{$secondItem.name}</a>
        </div>
{/if}
{/foreach}
      </div>
    </div>
{if $Cart.product_groups_checked.tagline}
    <div class="firstgroup_box mb-2" style="border: 1px solid #fff;border-radius: 0px;">
      <div class="firstgroup_box_prov mr-2">介绍：</div>
      <div class="firstgroup_box_group">
{if $Get.keywords /}
        <p class="card-text">{$Lang.product}：{:count($Cart.products)}{$Lang.individual}</p>
{else /}
        <p class="card-text">{$Cart.product_groups_checked.headline}</p>
				<p class="card-text">{$Cart.product_groups_checked.tagline}</p>
{/if}
      </div>
    </div>
{/if}
  </div>
</div>
{if $CustomDepot.ConfirmGG != '1'}{else/}
<script>
$.confirm({
title: '{$Setting.company_name}{$Lang.gongg}',
content: '<b>{$CustomDepot.GG}<b>',
type: '{if $CustomDepot.confirmcolor}{$CustomDepot.confirmcolor}{else/}default{/if}',
buttons: {
omg: {
text: '确定',
btnClass: 'btn-{if $CustomDepot.confirmcolor}{$CustomDepot.confirmcolor}{else/}default{/if}',
},
}
});
</script>
{/if}
