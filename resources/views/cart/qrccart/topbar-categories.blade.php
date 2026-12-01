@use('App\Services\Theme\ThemeOutput', 'Theme')
<link rel="stylesheet" type="text/css" href="@themeAsset('assets/css/topbar.css', '../')" />
@if(($CustomDepot['cartround'] ?? null) != '1')@else()
<link rel="stylesheet" type="text/css" href="@themeAsset('assets/css/round.qr.css', '../')" />
@endif()
<!-- 字体引用已优化：移除重复的字体引用，继承用户中心侧边栏的字体设置 -->
<link rel="stylesheet" type="text/css" href="@themeAsset('assets/css/toastr.min.css', '../')" />
<link rel="stylesheet" type="text/css" href="@themeAsset('assets/css/custom.css', '../')" />
@if(($CustomDepot['GG'] ?? null))
<link rel="stylesheet" type="text/css" href="@themeAsset('assets/jconfirm/jquery-confirm.min.css', '../')" />
<script type="text/javascript" src="@themeAsset('assets/jconfirm/jquery-confirm.min.js', '../')"></script>
@else()@endif()
@if(($CustomDepot['AlertGG'] ?? null) != '1')@else()
<div class="app-expense-alert">
  <span class="app-expense-alert__decoration">
    <i class="app-expense-icon app-expense-icon-infoblue" role="img" aria-label="infoblue"></i>
  </span>
  <div class="app-expense-alert__info">{{ $Setting['company_name'] ?? '' }}公告
    <br>
    <strong>
      <b>{{ $CustomDepot['GG'] ?? '' }}</b>
    </strong>
  </div>
</div>
@endif()
<div class="project-item">
  <div class="project-item-name">
    <span>产品导航</span>
  </div>
  <div class="product-info clearfix">
    <div class="firstgroup_box mb-2" style="border: 1px solid #fff;border-radius: 0px;">
      <div class="firstgroup_box_prov mr-2">分类：</div>
      <div class="firstgroup_box_group">
@foreach(($Cart['product_groups'] ?? []) as $index=>$first)
@if(($first['id'] ?? null)==($themeQuery['fid'] ?? null) || (!($themeQuery['fid'] ?? null) && $index==0))
        <div class="firstgroup_item pointer active">
          <a style="color:#fff;" href="/cart?fid={{ $first['id'] ?? '' }}@if(($Get['site'] ?? null))&site={{ $Get['site'] ?? '' }}@endif()">{{ $first['name'] ?? '' }}</a>
        </div>


@else()
        <div class="firstgroup_item pointer">
          <a href="/cart?fid={{ $first['id'] ?? '' }}@if(($Get['site'] ?? null))&site={{ $Get['site'] ?? '' }}@endif()">{{ $first['name'] ?? '' }}</a>
        </div>
@endif()
@endforeach()
      </div>
    </div>
    <div class="secondgroup_box mb-2" style="border: 1px solid #fff;">
      <div class="secondgroup_box_area mr-2">产品：</div>
      <div class="secondgroup_box_group">
@foreach(($cart_second ?? []) as $index=>$secondItem)
@if(($secondItem['id'] ?? null) == ($themeQuery['gid'] ?? null) || (!($themeQuery['gid'] ?? null) && $index==0))
        <div class="secondgroup_item pointer active">
          <a style="color:#fff;" href="/cart?fid={{ $cart_first_id ?? '' }}&gid={{ $secondItem['id'] ?? '' }}@if(($Get['site'] ?? null))&site={{ $Get['site'] ?? '' }}@endif()">{{ $secondItem['name'] ?? '' }}</a>
        </div>

@else()
        <div class="secondgroup_item pointer">
          <a href="/cart?fid={{ $cart_first_id ?? '' }}&gid={{ $secondItem['id'] ?? '' }}@if(($Get['site'] ?? null))&site={{ $Get['site'] ?? '' }}@endif()">{{ $secondItem['name'] ?? '' }}</a>
        </div>
@endif()
@endforeach()
      </div>
    </div>
@if(($Cart['product_groups_checked']['tagline'] ?? null))
    <div class="firstgroup_box mb-2" style="border: 1px solid #fff;border-radius: 0px;">
      <div class="firstgroup_box_prov mr-2">介绍：</div>
      <div class="firstgroup_box_group">
@if(($Get['keywords'] ?? null))
        <p class="card-text">{{ $Lang['product'] ?? '' }}：{{ (count(($Cart['products'] ?? null)) ?? null) }}{{ $Lang['individual'] ?? '' }}</p>
@else()
        <p class="card-text">{{ $Cart['product_groups_checked']['headline'] ?? '' }}</p>
				<p class="card-text">{{ $Cart['product_groups_checked']['tagline'] ?? '' }}</p>
@endif()
      </div>
    </div>
@endif()
  </div>
</div>
@if(($CustomDepot['ConfirmGG'] ?? null) != '1')@else()
<script>
$.confirm({
title: '{!! Theme::jsFragment(($Setting['company_name'] ?? null)) !!}{!! Theme::jsFragment(($Lang['gongg'] ?? null)) !!}',
content: '<b>{!! Theme::jsFragment(e(($CustomDepot['GG'] ?? null))) !!}<b>',
type: '{!! Theme::jsFragment(($CustomDepot['confirmcolor'] ?? null) ?: 'default') !!}',
buttons: {
omg: {
text: '确定',
btnClass: 'btn-{!! Theme::jsFragment(($CustomDepot['confirmcolor'] ?? null) ?: 'default') !!}',
},
}
});
</script>
@endif()
