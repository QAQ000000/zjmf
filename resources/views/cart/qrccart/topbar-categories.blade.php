<?php echo \App\Services\Theme\BladeRenderer::GENERATED_PREFIX; ?>
<link rel="stylesheet" type="text/css" href="@themeAsset('assets/css/topbar.css', '../')" />
@if(($CustomDepot['cartround'] ?? null) != '1')@else
<link rel="stylesheet" type="text/css" href="@themeAsset('assets/css/round.qr.css', '../')" />
@endif
<!-- 字体引用已优化：移除重复的字体引用，继承用户中心侧边栏的字体设置 -->
<link rel="stylesheet" type="text/css" href="@themeAsset('assets/css/toastr.min.css', '../')" />
<link rel="stylesheet" type="text/css" href="@themeAsset('assets/css/custom.css', '../')" />
@if(($CustomDepot['GG'] ?? null))
<link rel="stylesheet" type="text/css" href="@themeAsset('assets/jconfirm/jquery-confirm.min.css', '../')" />
<script type="text/javascript" src="@themeAsset('assets/jconfirm/jquery-confirm.min.js', '../')"></script>
@else<?php ?>@endif
@if(($CustomDepot['AlertGG'] ?? null) != '1')@else
<div class="app-expense-alert">
  <span class="app-expense-alert__decoration">
    <i class="app-expense-icon app-expense-icon-infoblue" role="img" aria-label="infoblue"></i>
  </span>
  <div class="app-expense-alert__info">{{ \App\Services\Theme\BladeRenderer::text((($Setting['company_name'] ?? null) ?? null)) }}公告
    <br>
    <strong>
      <b>{{ \App\Services\Theme\BladeRenderer::text((($CustomDepot['GG'] ?? null) ?? null)) }}</b>
    </strong>
  </div>
</div>
@endif
<div class="project-item">
  <div class="project-item-name">
    <span>产品导航</span>
  </div>
  <div class="product-info clearfix">
    <div class="firstgroup_box mb-2" style="border: 1px solid #fff;border-radius: 0px;">
      <div class="firstgroup_box_prov mr-2">分类：</div>
      <div class="firstgroup_box_group">
@foreach((($Cart['product_groups'] ?? null) ?? []) as $index=>$first)
@if(($first['id'] ?? null)==($Think['get']['fid'] ?? null) || (!($Think['get']['fid'] ?? null) && $index==0))
        <div class="firstgroup_item pointer active">
          <a style="color:#fff;" href="/cart?fid={{ \App\Services\Theme\BladeRenderer::text((($first['id'] ?? null) ?? null)) }}@if(($Get['site'] ?? null))&site={{ \App\Services\Theme\BladeRenderer::text((($Get['site'] ?? null) ?? null)) }}@endif">{{ \App\Services\Theme\BladeRenderer::text((($first['name'] ?? null) ?? null)) }}</a>
        </div>
<?php $cart_first_id = ($first['id'] ?? null); ?>
<?php $cart_second = ($first['second'] ?? null); ?>
@else
        <div class="firstgroup_item pointer">
          <a href="/cart?fid={{ \App\Services\Theme\BladeRenderer::text((($first['id'] ?? null) ?? null)) }}@if(($Get['site'] ?? null))&site={{ \App\Services\Theme\BladeRenderer::text((($Get['site'] ?? null) ?? null)) }}@endif">{{ \App\Services\Theme\BladeRenderer::text((($first['name'] ?? null) ?? null)) }}</a>
        </div>
@endif
@endforeach
      </div>
    </div>
    <div class="secondgroup_box mb-2" style="border: 1px solid #fff;">
      <div class="secondgroup_box_area mr-2">产品：</div>
      <div class="secondgroup_box_group">
@foreach(($cart_second ?? []) as $index=>$secondItem)
@if(($secondItem['id'] ?? null) == ($Think['get']['gid'] ?? null) || (!($Think['get']['gid'] ?? null) && $index==0))
        <div class="secondgroup_item pointer active">
          <a style="color:#fff;" href="/cart?fid={{ \App\Services\Theme\BladeRenderer::text(($cart_first_id ?? null)) }}&gid={{ \App\Services\Theme\BladeRenderer::text((($secondItem['id'] ?? null) ?? null)) }}@if(($Get['site'] ?? null))&site={{ \App\Services\Theme\BladeRenderer::text((($Get['site'] ?? null) ?? null)) }}@endif">{{ \App\Services\Theme\BladeRenderer::text((($secondItem['name'] ?? null) ?? null)) }}</a>
        </div>
<?php $cart_gid = ($secondItem['id'] ?? null); ?>
@else
        <div class="secondgroup_item pointer">
          <a href="/cart?fid={{ \App\Services\Theme\BladeRenderer::text(($cart_first_id ?? null)) }}&gid={{ \App\Services\Theme\BladeRenderer::text((($secondItem['id'] ?? null) ?? null)) }}@if(($Get['site'] ?? null))&site={{ \App\Services\Theme\BladeRenderer::text((($Get['site'] ?? null) ?? null)) }}@endif">{{ \App\Services\Theme\BladeRenderer::text((($secondItem['name'] ?? null) ?? null)) }}</a>
        </div>
@endif
@endforeach
      </div>
    </div>
@if(($Cart['product_groups_checked']['tagline'] ?? null))
    <div class="firstgroup_box mb-2" style="border: 1px solid #fff;border-radius: 0px;">
      <div class="firstgroup_box_prov mr-2">介绍：</div>
      <div class="firstgroup_box_group">
@if(($Get['keywords'] ?? null))
        <p class="card-text">{{ \App\Services\Theme\BladeRenderer::text((($Lang['product'] ?? null) ?? null)) }}：{{ \App\Services\Theme\BladeRenderer::text((count(($Cart['products'] ?? null)) ?? null)) }}{{ \App\Services\Theme\BladeRenderer::text((($Lang['individual'] ?? null) ?? null)) }}</p>
@else
        <p class="card-text">{{ \App\Services\Theme\BladeRenderer::text((($Cart['product_groups_checked']['headline'] ?? null) ?? null)) }}</p>
				<p class="card-text">{{ \App\Services\Theme\BladeRenderer::text((($Cart['product_groups_checked']['tagline'] ?? null) ?? null)) }}</p>
@endif
      </div>
    </div>
@endif
  </div>
</div>
@if(($CustomDepot['ConfirmGG'] ?? null) != '1')@else
<script>
$.confirm({
title: '{!! \think\View::scriptString((($Setting['company_name'] ?? null) ?? null)) !!}{!! \think\View::scriptString((($Lang['gongg'] ?? null) ?? null)) !!}',
content: '<b>{!! \think\View::scriptString(\think\View::escapeText((($CustomDepot['GG'] ?? null) ?? null))) !!}<b>',
type: '@if(($CustomDepot['confirmcolor'] ?? null)){!! \think\View::scriptString((($CustomDepot['confirmcolor'] ?? null) ?? null)) !!}@else<?php ?>default<?php ?>@endif',
buttons: {
omg: {
text: '确定',
btnClass: 'btn-@if(($CustomDepot['confirmcolor'] ?? null)){!! \think\View::scriptString((($CustomDepot['confirmcolor'] ?? null) ?? null)) !!}@else<?php ?>default<?php ?>@endif',
},
}
});
</script>
@endif
