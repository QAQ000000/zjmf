<?php use App\Support\ThinkDbBridge as Db; echo \App\Services\Theme\BladeRenderer::GENERATED_PREFIX; ?>
<?php if ($themeAutoInclude ?? false) include \App\Services\Theme\BladeRenderer::compiledLayout('clientarea.header'); ?>
<header id="page-topbar">
<div class="navbar-header">
<div class="navbar-left">
 <div class="dashboard_toggle" id="clickBtn">
<svg width="16" height="16" viewBox="0 0 16 16" fill="none" xmlns="http://www.w3.org/2000/svg"><path d="M0 1H16V3H0V1Z" fill="#C9CDD4"></path><path d="M0 7H16V9H0V7Z" fill="#C9CDD4"></path><path d="M0 13H16V15H0V13Z" fill="#C9CDD4"></path></svg>
</div>
</div>

<div class="navigation-down">
<div id="product" class="nav-down-menu menu-1" style="display: none;" _t_nav="product">
<div class="navigation-down-inner">
<div class="pls-nav-dropdown-content">
  <main class="pls-nav-dropdown-main">
<div class="pls-nav-p-bar">
  <div class="pls-nav-p-search">
<input tabindex="-1" class="pls-nav-p-search-input" id="searchInp2"  placeholder="{{ \App\Services\Theme\BladeRenderer::text((($Lang['nothing_keyword'] ?? null) ?? null)) }}" value="">
<button class="pls-nav-p-search-btn" id="searchIcon2">{{ \App\Services\Theme\BladeRenderer::text((($Lang['search'] ?? null) ?? null)) }}</button></div>
  <div class="pls-nav-p-tags">
<a href="cart">{{ \App\Services\Theme\BladeRenderer::text((($Lang['product_yfwq'] ?? null) ?? null)) }}</a>
<a id="development-a">{{ \App\Services\Theme\BladeRenderer::text((($Lang['product_ysql'] ?? null) ?? null)) }} MySQL</a>
<a id="development-b">{{ \App\Services\Theme\BladeRenderer::text((($Lang['product_com'] ?? null) ?? null)) }}</a>
<a id="development-c">{{ \App\Services\Theme\BladeRenderer::text((($Lang['product_oss'] ?? null) ?? null)) }} oss</a></div>
</div>
<div class="pls-nav-p-menu-grid type-recommend">
  <div class="pls-nav-p-menu-col">
<div class="pls-nav-p-menu-box type-recommend">
  <div class="pls-nav-p-menu-box-hd">
<span href="">{{ \App\Services\Theme\BladeRenderer::text((($Lang['product_remen'] ?? null) ?? null)) }}</span></div>
  <div class="pls-nav-p-menu-box-bd">
<div class="pls-nav-p-rank-wrap">
  <nav class="pls-nav-p-rank-panels">
  <?php 
$pge = Db::name('product_groups')->where('hidden',0)->limit(3)->select();
  foreach ($pge as $t) {
 ?>   
<a href="/cart?fid={{ \App\Services\Theme\BladeRenderer::text((($t['gid'] ?? null) ?? null)) }}&gid={{ \App\Services\Theme\BladeRenderer::text((($t['id'] ?? null) ?? null)) }}" class="pls-nav-p-rank-panel">
  <i class="pls-nav-p-rank-panel-order"></i>
  <h3 class="pls-nav-p-rank-panel-title">{{ \App\Services\Theme\BladeRenderer::text((($t['name'] ?? null) ?? null)) }}</h3>
  <div class="pls-nav-p-rank-panel-desc">{{ \App\Services\Theme\BladeRenderer::text((($t['tagline'] ?? null) ?? null)) }}</div></a>
 <?php } ?>   
  </nav>
  <nav class="pls-nav-p-rank-links">
  <?php 
$pge = Db::name('product_first_groups')->where('hidden',0)->limit(7)->select();
  foreach ($pge as $v) {
 ?> 
   <a href="cart?fid={{ \App\Services\Theme\BladeRenderer::text((($v['id'] ?? null) ?? null)) }}" class="pls-nav-p-rank-link">
  <span class="pls-nav-p-rank-link-order"></span>{{ \App\Services\Theme\BladeRenderer::text((($v['name'] ?? null) ?? null)) }}</a>
   <?php } ?>  
</nav>
</div>
<a  class="pls-nav-p-event">
  <div class="pls-nav-p-event-inner" style="background-image: url(&quot;@themeAsset('assets/static/images/p-bg.dfd9328c.png')&quot;);">
<h3 class="pls-nav-p-event-title">{{ \App\Services\Theme\BladeRenderer::text((($Lang['product_php'] ?? null) ?? null)) }}</h3>
<div class="pls-nav-p-event-desc">{{ \App\Services\Theme\BladeRenderer::text((($Setting['company_name'] ?? null) ?? null)) }}{{ \App\Services\Theme\BladeRenderer::text((($Lang['product_phptxt'] ?? null) ?? null)) }}。</div></div>
</a>
  </div>
</div>
  </div>
  <div class="pls-nav-p-menu-col">
<div class="pls-nav-p-menu-box type-cols">
  <div class="pls-nav-p-menu-box-hd">
<span href="">{{ \App\Services\Theme\BladeRenderer::text((($Lang['Quick'] ?? null) ?? null)) }}</span></div>
  <div class="pls-nav-p-menu-box-bd">
<div class="pls-nav-p-menu-card">
  <a href="{{ \App\Services\Theme\BladeRenderer::text(\think\View::safeUrl((($Setting['web_privacy_url'] ?? null) ?? null), false)) }}" class="pls-nav-p-menu-card-hd" >{{ \App\Services\Theme\BladeRenderer::text((($Lang['privacy_policy'] ?? null) ?? null)) }}</a></div>
<div class="pls-nav-p-menu-card">
  <a href="{{ \App\Services\Theme\BladeRenderer::text(\think\View::safeUrl((($Setting['web_tos_url'] ?? null) ?? null), false)) }}" class="pls-nav-p-menu-card-hd" target="_blank">{{ \App\Services\Theme\BladeRenderer::text((($Lang['terms_service'] ?? null) ?? null)) }}<span class="pls-nav-tag new">
  <span class="pls-nav-tag-text">NEW</span></span>
<i class="plat-nav-icon-links"></i>
  </a>
</div>
<div class="pls-nav-p-menu-card">
  <a href="affiliates" class="pls-nav-p-menu-card-hd" >{{ \App\Services\Theme\BladeRenderer::text((($Lang['apply_promoter'] ?? null) ?? null)) }}</a></div>
 <?php 
 $pg = Db::name('news_type')->where('status',0)->select();
  foreach ($pg as $n) {
 ?> 
<div class="pls-nav-p-menu-card">
  <a href="news?cate={{ \App\Services\Theme\BladeRenderer::text((($n['id'] ?? null) ?? null)) }}" class="pls-nav-p-menu-card-hd" >{{ \App\Services\Theme\BladeRenderer::text((($n['title'] ?? null) ?? null)) }}</a></div>
 <?php } ?> 
<div class="pls-nav-p-menu-card">
  <a href="submitticket" class="pls-nav-p-menu-card-hd" >{{ \App\Services\Theme\BladeRenderer::text((($Lang['ost_invoice'] ?? null) ?? null)) }}</a></div>
<div class="pls-nav-p-menu-card">
  <a href="submitticket" class="pls-nav-p-menu-card-hd" >{{ \App\Services\Theme\BladeRenderer::text((($Lang['product_jbzx'] ?? null) ?? null)) }}</a></div>
<div class="pls-nav-p-menu-card">
  <a href="invoicelist" class="pls-nav-p-menu-card-hd" >{{ \App\Services\Theme\BladeRenderer::text((($Lang['invoice_application'] ?? null) ?? null)) }}</a></div>
<div class="pls-nav-p-menu-card">
  <a href="security" class="pls-nav-p-menu-card-hd" >{{ \App\Services\Theme\BladeRenderer::text((($Lang['security_center'] ?? null) ?? null)) }}</a></div>
<div class="pls-nav-p-menu-card">
  <a href="verified" class="pls-nav-p-menu-card-hd" > {{ \App\Services\Theme\BladeRenderer::text((($Lang['title_verified'] ?? null) ?? null)) }}   <span class="pls-nav-tag new">
  <span class="pls-nav-tag-text">NEW</span></span>
<i class="plat-nav-icon-links"></i></a>   
</div>   
<div class="pls-nav-p-menu-card">
  <a href="downloads" class="pls-nav-p-menu-card-hd" >{{ \App\Services\Theme\BladeRenderer::text((($Lang['title_downloads'] ?? null) ?? null)) }}  </a></div>
  </div>
</div>
  </div>
</div>
  </main>
</div>  
</div>
</div>
  </div>   
<div class="d-flex-user">
<div class="dropdown d-inline-block n-right" data-toggle="tooltip" data-original-title="{{ \App\Services\Theme\BladeRenderer::text((($Lang['nothing_management'] ?? null) ?? null)) }}" >
<a href="service">
<svg width="48" height="48" viewBox="0 0 48 48" fill="currentColor"><path fill-rule="evenodd" clip-rule="evenodd" d="M11 4a2 2 0 00-1.696.94l-5 8A2 2 0 004 14v28a2 2 0 002 2h36a2 2 0 002-2V14a2 2 0 00-.304-1.06l-5-8A2 2 0 0037 4H11zm27.392 8H9.608l2.5-4h23.784l2.5 4zM8 16h32v10H8V16zm0 14v10h32V30H8zm23-11h6v4h-6v-4zm0 14h6v4h-6v-4z" fill="currentColor"></path></svg>
</a>
</div>
<div class="dropdown d-inline-block n-right" data-toggle="tooltip" data-original-title="{{ \App\Services\Theme\BladeRenderer::text((($Lang['on_site_news'] ?? null) ?? null)) }}({{ \App\Services\Theme\BladeRenderer::text((($Setting['unread_num'] ?? null) ?? null)) }})">
<a href="message">
<svg width="48" height="48" viewBox="0 0 48 48" fill="currentColor"><path fill-rule="evenodd" clip-rule="evenodd" d="M24 3c11.598 0 21 9.402 21 21s-9.402 21-21 21H5.1A2.1 2.1 0 013 42.9V24C3 12.402 12.402 3 24 3zm0 4C14.611 7 7 14.611 7 24v17h17c9.389 0 17-7.611 17-17S33.389 7 24 7zm1 21a1 1 0 011 1v2a1 1 0 01-1 1H15a1 1 0 01-1-1v-2a1 1 0 011-1h10zm8-8a1 1 0 011 1v2a1 1 0 01-1 1H15a1 1 0 01-1-1v-2a1 1 0 011-1h18z" fill="currentColor"/></svg>
<span class="is-blue-dark">{{ \App\Services\Theme\BladeRenderer::text((($Setting['unread_num'] ?? null) ?? null)) }}</span>
</a>
</div>
@if($Userinfo)
<div class="dropdown d-inline-block func-info-row-support web_none">
<a  class="sideafter">
{{ \App\Services\Theme\BladeRenderer::text((($Lang['user_support'] ?? null) ?? null)) }}</a>
 <div class="func-info-support">
 <ul class="menus-lis">
 <span class="fn-sdk-nav-dividing-line"></span>
  <li class="panel__item">
<a href="#"   onclick="narn('log')" ><i class="fa Example of headphones fa-headphones"></i>{{ \App\Services\Theme\BladeRenderer::text((($Lang['user_sqzxr'] ?? null) ?? null)) }}</a></li>
  <li class="panel__item">
<a   href="submitticket" ><i class="ky kyedit"></i>{{ \App\Services\Theme\BladeRenderer::text((($Lang['user_shzxr'] ?? null) ?? null)) }}</a></li>
  <li class="panel__item">
<a   href="supporttickets" ><i class="fa fa-history"></i>{{ \App\Services\Theme\BladeRenderer::text((($Lang['number_order'] ?? null) ?? null)) }}（{{ \App\Services\Theme\BladeRenderer::text((($ClientArea['index']['ticket_count'] ?? null) ?? null)) }}）</a></li>
 <span class="fn-sdk-nav-dividing-line"></span>   
  <li class="panel__item">
<a  href="tel:{{ \App\Services\Theme\BladeRenderer::text((($Setting['company_phone'] ?? null) ?? null)) }}" ><i class="ky kyCTIAnalogphone"></i>{{ \App\Services\Theme\BladeRenderer::text((($Setting['company_phone'] ?? null) ?? null)) }}</a></li>
</ul>
 </div>
</div>

<div class="dropdown d-inline-block func-info-row-cost web_none">
<a class="sideafter">
{{ \App\Services\Theme\BladeRenderer::text((($Lang['cost'] ?? null) ?? null)) }}</a>
 <div class="func-info-cost">
  <div class="justify_left">
  <span class="fz-reset">{{ \App\Services\Theme\BladeRenderer::text((($Lang['current_balance'] ?? null) ?? null)) }}</span></div>
<div class="justify-grid_right">
  <a class="text-warning" href="addfunds" >{{ \App\Services\Theme\BladeRenderer::text((($Lang['immediately'] ?? null) ?? null)) }}{{ \App\Services\Theme\BladeRenderer::text((($Lang['recharge'] ?? null) ?? null)) }}</a></div>
  <div class="amount-number">
<span class="amount-number-main">{{ \App\Services\Theme\BladeRenderer::text((($Userinfo['user']['credit'] ?? null) ?? null)) }}</span>
<span >{{ \App\Services\Theme\BladeRenderer::text((($Lang['element'] ?? null) ?? null)) }}</span></div>
   <span class="fn-sdk-nav-dividing-line"></span>
<ul class="menus-lis">
  <li class="panel__item">
<a  href="billing" ><i class="ky kyshopCart"></i>{{ \App\Services\Theme\BladeRenderer::text((($Lang['ost_order'] ?? null) ?? null)) }}</a></li>
  <li class="panel__item">
<a   href="transaction" ><i class="ky kyTransfer"></i>{{ \App\Services\Theme\BladeRenderer::text((($Lang['ost_detail'] ?? null) ?? null)) }}</a></li>
  <li class="panel__item">
<a  href="billing" ><i class="ky kydingdan"></i>{{ \App\Services\Theme\BladeRenderer::text((($Lang['ost_bill'] ?? null) ?? null)) }}</a></li>
  <li class="panel__item">
<a   href="invoicelist" ><i class="ky kyfapiao"></i>{{ \App\Services\Theme\BladeRenderer::text((($Lang['ost_invoice'] ?? null) ?? null)) }}</a></li>
<span class="fn-sdk-nav-dividing-line"></span>
   <li class="panel__item">
<a   href="transaction" ><i class="ky kylingshoujia"></i>{{ \App\Services\Theme\BladeRenderer::text((($Lang['ost_user'] ?? null) ?? null)) }}</a></li>
</ul>
</div>
</div>
@else<?php ?>@endif

<div class="dropdown d-inline-block func-info-row-zh" >
<a class="sideafter">
<svg width="48" height="48" viewBox="0 0 48 48" fill="currentColor"><path fill-rule="evenodd" clip-rule="evenodd" d="M42.83 23.143l5.079 5.302a.335.335 0 010 .46.305.305 0 01-.22.095H44.4C42.158 38.185 33.875 45 24 45S5.842 38.184 3.599 29h4.148C9.882 35.949 16.351 41 24 41c7.648 0 14.117-5.051 16.253-12H37.31a.318.318 0 01-.311-.325c0-.086.033-.169.091-.23l5.079-5.302a.453.453 0 01.66 0zM26.03 15L33 33h-3.97l-2.232-4.968h-5.716L19.032 33H15l7.02-18h4.01zM.311 19H10.69c.082 0 .162.034.22.095a.336.336 0 01.044.4l-.044.06-5.079 5.302a.452.452 0 01-.587.063l-.073-.063-5.079-5.302a.332.332 0 01.149-.546L.31 19H10.69.31zm23.719-.04L22.115 24h3.746l-1.831-5.04zM24 3c9.875 0 18.158 6.816 20.401 16h-4.148C38.118 12.052 31.649 7 24 7 16.352 7 9.883 12.051 7.747 19H3.6C5.842 9.815 14.125 3 24 3z" fill="currentColor"/></svg>
</a>
 <div class="func-info-box-zh">
<?php 
$parse = parse_url(request()->url());
$path=$parse['path'];
$query=$parse['query'] ?? '';
$query = preg_replace('/&language=[a-zA-Z0-9_-]+/','',$query);
 ?>

@if($path=="/addons")
@foreach(($Language ?? []) as $key=>$list)
<a href="?{{ \App\Services\Theme\BladeRenderer::text(($query ?? null)) }}&language={{ \App\Services\Theme\BladeRenderer::text(($key ?? null)) }}" class="dropdown-item notify-item language" data-lang="zh-cn">
<img src="{{ \App\Services\Theme\BladeRenderer::text(\think\View::safeUrl((($Setting['web_url'] ?? null) ?? null), true)) }}/upload/common/country/{{ \App\Services\Theme\BladeRenderer::text((($list['display_flag'] ?? null) ?? null)) }}.png" alt="user-image"
 class="mr-1" height="12"> <span class="align-middle">{{ \App\Services\Theme\BladeRenderer::text((($list['display_name'] ?? null) ?? null)) }}</span>
</a>
@endforeach
@else
@foreach(($Language ?? []) as $key=>$list)
<a href="?language={{ \App\Services\Theme\BladeRenderer::text(($key ?? null)) }}" class="dropdown-item notify-item language" data-lang="zh-cn">
<img src="{{ \App\Services\Theme\BladeRenderer::text(\think\View::safeUrl((($Setting['web_url'] ?? null) ?? null), true)) }}/upload/common/country/{{ \App\Services\Theme\BladeRenderer::text((($list['display_flag'] ?? null) ?? null)) }}.png" alt="user-image"
 class="mr-1" height="12"> <span class="align-middle">{{ \App\Services\Theme\BladeRenderer::text((($list['display_name'] ?? null) ?? null)) }}</span>
</a>
@endforeach
@endif
  </div>
  </div>

<div class="dropdown d-inline-block func-info-row">
<span class="text-dark-50">
<font class="d-inline-font" style="vertical-align: inherit;">{{ \App\Services\Theme\BladeRenderer::text((($Lang['hello'] ?? null) ?? null)) }}，</font><span class="waves-span">@if($Userinfo){{ \App\Services\Theme\BladeRenderer::text((($Userinfo['user']['username'] ?? null) ?? null)) }}@else<style>.waves-span:after {content: ""!important;font-family: "ky";font-size: 0.6rem;}</style><a href="login">请先登录！</a>@endif</span><img src="{{ \App\Services\Theme\BladeRenderer::text(\think\View::safeUrl(($qqimage ?? null), true)) }}" width="15px";></span>
@if($Userinfo)
 <div class="func-info-box">
<a class="dropdown-item" href="details">
<i class="bx bxs-user-detail font-size-16 align-middle mr-1"></i>
<span key="t-profile">{{ \App\Services\Theme\BladeRenderer::text((($Lang['personal_information'] ?? null) ?? null)) }}</span>
</a>
<a class="dropdown-item" href="security">
<i class="bx bx-cog font-size-16 align-middle mr-1"></i>
<span key="t-profile">{{ \App\Services\Theme\BladeRenderer::text((($Lang['security_center'] ?? null) ?? null)) }}</span>
</a>
<a class="dropdown-item" href="message">
<i class="bx bxl-messenger font-size-16 align-middle mr-1"></i>
<span key="t-profile">{{ \App\Services\Theme\BladeRenderer::text((($Lang['message_center'] ?? null) ?? null)) }}</span>
</a>
<a class="dropdown-item" href="verified"> 
<i class="bx bxs-id-card font-size-16 align-middle mr-1"></i>
<span key="t-profile">{{ \App\Services\Theme\BladeRenderer::text((($Lang['real_name_authentications'] ?? null) ?? null)) }}</span>
</a>
<a class="dropdown-item text-danger" href="logout"><i
class="bx bx-power-off font-size-16 align-middle mr-1 text-danger"></i> <span
key="t-logout">{{ \App\Services\Theme\BladeRenderer::text((($Lang['log_out'] ?? null) ?? null)) }}</span></a>
   </div> 
   @else<?php ?>@endif
</div>
</div>
</div>

@include('clientarea.includes.subtop', ['themeAutoInclude' => false, '__includeAttrs' => []])
</header><?php if ($themeAutoInclude ?? false) include \App\Services\Theme\BladeRenderer::compiledLayout('clientarea.footer'); ?>
