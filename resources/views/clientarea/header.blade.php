<?php echo \App\Services\Theme\BladeRenderer::GENERATED_PREFIX; ?>
@if(($CustomDepot['OpenNight'] ?? null) != '1')
@else
@if(($CustomDepot['StartNight'] ?? null))
<?php $StartNight = ($CustomDepot['StartNight'] ?? null); ?>
@else
<?php $StartNight = '20'; ?>
@endif
@if(($CustomDepot['EndNight'] ?? null))
<?php $EndNight = ($CustomDepot['EndNight'] ?? null); ?>
@else
<?php $EndNight = '8'; ?>
@endif
<?php 
date_default_timezone_set("Asia/Shanghai");
if(date('G')<=$EndNight || date('G')>=$StartNight){
}$h = intval(date("H")); 
if($h >= $StartNight || $h <= $EndNight){
  $Night = ' data-theme="dark"';
} else {
  $Night = '';
}
 ?>
@if(($CustomDepot['QJNight'] ?? null) != '1')
@else
<?php $Night = ' data-theme="dark"'; ?>
@endif
@endif
<!DOCTYPE html>
<html lang="zh-CN">
    <head>
        <meta http-equiv="Content-Type" content="text/html; charset=utf-8" />
        <title>{{ \App\Services\Theme\BladeRenderer::text(($Title ?? null)) }} | {{ \App\Services\Theme\BladeRenderer::text((($Setting['company_name'] ?? null) ?? null)) }}</title>
        <link rel="shortcut icon" type="image/x-icon" href="@if(($CustomDepot['favicon'] ?? null)){{ \App\Services\Theme\BladeRenderer::text(\think\View::safeUrl((($CustomDepot['favicon'] ?? null) ?? null), false)) }}@else<?php ?>@themeAsset('favicon.ico')@endif" />
        <meta name="viewport" content="width=device-width, initial-scale=1.0" />
        <meta name="keywords" content="{{ \App\Services\Theme\BladeRenderer::text((($Setting['web_seo_keywords'] ?? null) ?? null)) }}" />
        <meta name="description" content="{{ \App\Services\Theme\BladeRenderer::text((($Setting['web_seo_desc'] ?? null) ?? null)) }}" />
        <meta name="author" content="{{ \App\Services\Theme\BladeRenderer::text((($Setting['company_name'] ?? null) ?? null)) }}" />
@include('clientarea.includes.head', ['themeAutoInclude' => false, '__includeAttrs' => []])
        <script>
        var setting_web_url = ''
        var language=null;
        </script>
<?php $hooks=hook('client_area_head_output'); ?>
@if($hooks)
@foreach(($hooks ?? []) as $item)
        {{ \App\Services\Theme\BladeRenderer::text(($item ?? null)) }}@endforeach
@endif
@if(($CustomDepot['web_css'] ?? null))
    <style>
    {{ \App\Services\Theme\BladeRenderer::text((($CustomDepot['web_css'] ?? null) ?? null)) }}    </style>
@else
@endif
@if(($CustomDepot['Loading'] ?? null) != '1')@else
<div id="preloader">
    <div id="status">
        <div class="spinner-chase">
            <div class="chase-dot"></div>
            <div class="chase-dot"></div>
            <div class="chase-dot"></div>
            <div class="chase-dot"></div>
            <div class="chase-dot"></div>
            <div class="chase-dot"></div>
        </div>
    </div>
</div>
@endif
    </head>
    <body data-sidebar="light" data-topbar="light" @if(($CustomDepot['Outmenu'] ?? null) != '1') @if(($CustomDepot['imenu'] ?? null) != '1')@else<?php ?>class="vertical-collpsed"@endif<?php ?>@else<?php ?>@endif @if($Night)@else<?php ?>@if($TplName != 'login' && $TplName != 'register' && $TplName != 'pwreset') @if(($CustomDepot['Background'] ?? null)) style="background: url({{ \App\Services\Theme\BladeRenderer::text((($CustomDepot['Background'] ?? null) ?? null)) }})no-repeat left top / 100% 1400px;background-size: cover;opacity:1;background-attachment: fixed;" @else<?php ?>@endif<?php ?>@else<?php ?>@endif<?php ?>@endif{{ \App\Services\Theme\BladeRenderer::text(($Night ?? null)) }}>
@if(( ($CustomDepot['LoginNo'] ?? null) != '1' ) or ( $TplName != 'login' && $TplName != 'register' && $TplName != 'pwreset' && $TplName != 'bind' && $TplName != 'loginaccesstoken' ))
        <header id="page-topbar">
            <div class="navbar-header">
                <div class="d-flex">
                    <div class="navbar-brand-box" style="height: 70px;">
                        <a href="{{ \App\Services\Theme\BladeRenderer::text(\think\View::safeUrl((($Setting['web_jump_url'] ?? null) ?? null), false)) }}" class="logo logo-dark">
@if(($Setting['logo_url_home_mini'] ?? null) !='')
                        <span class="logo-sm">
                        <img src="{{ \App\Services\Theme\BladeRenderer::text(\think\View::safeUrl((($Setting['logo_url_home_mini'] ?? null) ?? null), true)) }}" alt="Logo" height="32">
                        </span>
@endif
                            <span class="logo-lg">
                                <img src="{{ \App\Services\Theme\BladeRenderer::text(\think\View::safeUrl((($Setting['web_logo'] ?? null) ?? null), true)) }}" alt="Logo" height="17">
                            </span>
                        </a>
                        <a href="{{ \App\Services\Theme\BladeRenderer::text(\think\View::safeUrl((($Setting['web_jump_url'] ?? null) ?? null), false)) }}" class="logo logo-light">
@if(($Setting['logo_url_home_mini'] ?? null) !='')
                        <span class="logo-sm" style="overflow: hidden;">
                        <img src="{{ \App\Services\Theme\BladeRenderer::text(\think\View::safeUrl((($Setting['logo_url_home_mini'] ?? null) ?? null), true)) }}" alt="Logo" height="32">
                        </span>
@endif
                            <span class="logo-lg">
                                <img src="{{ \App\Services\Theme\BladeRenderer::text(\think\View::safeUrl((($Setting['web_logo'] ?? null) ?? null), true)) }}" alt="Logo">
                            </span>
                        </a>
                    </div>
                    <button type="button" class="btn btn-sm px-3 font-size-16 header-item menuinn" id="vertical-menu-btn">
                        <i class="fas fa-indent" id="fa-indent"></i>
                    </button>
                    <a href="clientarea" data-toggle="tooltip" data-original-title="{{ \App\Services\Theme\BladeRenderer::text((($Lang['name_all'] ?? null) ?? null)) }}">
                        <button type="button" class="btn btn-sm ml-3 px-3 font-size-16 header-item">
                            <i class="far fa-desktop"></i> @if($TplName != 'product' && $TplName != 'configureproduct' && $TplName != 'viewcart'){{ \App\Services\Theme\BladeRenderer::text((($Lang['name_all'] ?? null) ?? null)) }}@else
                            {{ \App\Services\Theme\BladeRenderer::text((($Lang['home'] ?? null) ?? null)) }}                            @endif
                        </button>
                    </a>
                </div>
                <div class="d-flex">
                    <div class="dropdown d-none d-lg-inline-block ml-1" data-toggle="tooltip" data-original-title="{{ \App\Services\Theme\BladeRenderer::text((($Lang['syea'] ?? null) ?? null)) }}">
                        <a href="/">
                            <button type="button" class="btn header-item noti-icon">
                                <i class="bx bx-chalkboard"></i>
                            </button>
                            @if($TplName != 'product' && $TplName != 'configureproduct' && $TplName != 'viewcart'){{ \App\Services\Theme\BladeRenderer::text((($Lang['syea'] ?? null) ?? null)) }}@else首页@endif
                        </a>
                    </div>
                    <div class="dropdown d-none d-lg-inline-block ml-1" data-toggle="tooltip" data-original-title="{{ \App\Services\Theme\BladeRenderer::text((($Lang['name_help'] ?? null) ?? null)) }}">
                        <a href="knowledgebase">
                            <button type="button" class="btn header-item noti-icon">
                                <i class="bx bx-help-circle"></i>
                            </button>
                            @if($TplName != 'product' && $TplName != 'configureproduct' && $TplName != 'viewcart'){{ \App\Services\Theme\BladeRenderer::text((($Lang['name_help'] ?? null) ?? null)) }}@else帮助@endif
                        </a>
                    </div>
                    <div class="dropdown d-none d-lg-inline-block ml-1" data-toggle="tooltip" data-original-title="{{ \App\Services\Theme\BladeRenderer::text((($Lang['name_submitts'] ?? null) ?? null)) }}">
                        <a href="supporttickets">
                            <button type="button" class="btn header-item noti-icon">
                                <i class="bx bx-detail"></i>
                            </button>
                            @if($TplName != 'product' && $TplName != 'configureproduct' && $TplName != 'viewcart'){{ \App\Services\Theme\BladeRenderer::text((($Lang['name_submitts'] ?? null) ?? null)) }}@else工单@endif
                        </a>
                    </div>
                    <div class="dropdown d-none d-lg-inline-block ml-1" data-toggle="tooltip" data-original-title="{{ \App\Services\Theme\BladeRenderer::text((($Lang['name_meesages'] ?? null) ?? null)) }}">
                        <a href="message">
                            <button type="button" class="btn header-item noti-icon">
                                <i class="bx bx-bell @if(($Setting['unread_num'] ?? null))bx-tada<?php ?>@endif" style="margin-top: 6px;"></i>
@if(($Setting['unread_num'] ?? null) != '0')
                                <span class="badge badge-danger badge-pill">{{ \App\Services\Theme\BladeRenderer::text((($Setting['unread_num'] ?? null) ?? null)) }}</span>
@endif
                            </button>
                            @if($TplName != 'product' && $TplName != 'configureproduct' && $TplName != 'viewcart'){{ \App\Services\Theme\BladeRenderer::text((($Lang['name_meesages'] ?? null) ?? null)) }}@else消息@endif
                        </a>
                    </div>
                    <div class="dropdown d-none d-lg-inline-block ml-1" data-toggle="tooltip" data-original-title="{{ \App\Services\Theme\BladeRenderer::text((($Lang['name_bill'] ?? null) ?? null)) }}">
                        <a href="transaction">
                            <button type="button" class="btn header-item noti-icon">
                                <i class="bx bx-dollar-circle"></i>
                            </button>
                            @if($TplName != 'product' && $TplName != 'configureproduct' && $TplName != 'viewcart'){{ \App\Services\Theme\BladeRenderer::text((($Lang['name_bill'] ?? null) ?? null)) }}@else账单@endif
                        </a>
                    </div>
                    <div class="dropdown d-none d-lg-inline-block ml-1" data-toggle="tooltip" data-original-title="{{ \App\Services\Theme\BladeRenderer::text((($Lang['name_cart'] ?? null) ?? null)) }}">
                        <a href="cart?action=viewcart">
                            <button type="button" class="btn header-item noti-icon">
                                <i class="bx bx-cart-alt" style="margin-top: 6px;"></i>
                            </button>
                            @if($TplName != 'product' && $TplName != 'configureproduct' && $TplName != 'viewcart'){{ \App\Services\Theme\BladeRenderer::text((($Lang['name_cart'] ?? null) ?? null)) }}@else购物车@endif
                        </a>
                    </div>
@if(($Setting['allow_user_language'] ?? null))
                    <div class="dropdown d-inline-block">
                        <button type="button" class="btn header-item" data-toggle="dropdown" aria-haspopup="true" aria-expanded="false">
                            <a>
                                <img id="header-lang-img" src="/upload/common/country/{{ \App\Services\Theme\BladeRenderer::text((($LanguageCheck['display_flag'] ?? null) ?? null)) }}.png" alt="Header Language" height="16">
                                {{ \App\Services\Theme\BladeRenderer::text((($LanguageCheck['display_name'] ?? null) ?? null)) }}</a>
                            <i class="mdi mdi-chevron-down d-none d-xl-inline-block"></i>
                        </button>
                        <div class="dropdown-menu dropdown-menu-right">
<?php 
$parse = parse_url(request()->url());
$path=$parse['path'];
$query=$parse['query'] ?? '';
$query = preg_replace('/&language=[a-zA-Z0-9_-]+/','',$query);
 ?>
@if($path=="/addons")
@foreach(($Language ?? []) as $key=>$list)
                            <a href="?@if($query){{ \App\Services\Theme\BladeRenderer::text(\think\View::safeUrl(($query ?? null), false)) }}&@endif<?php ?>language={{ \App\Services\Theme\BladeRenderer::text(($key ?? null)) }}" class="dropdown-item notify-item language" data-lang="zh-cn">
                                <img src="/upload/common/country/{{ \App\Services\Theme\BladeRenderer::text((($list['display_flag'] ?? null) ?? null)) }}.png" alt="user-image"
                                     class="mr-1" height="12">
                                <span class="align-middle">{{ \App\Services\Theme\BladeRenderer::text((($list['display_name'] ?? null) ?? null)) }}</span>
                            </a>
@endforeach
@else
@foreach(($Language ?? []) as $key=>$list)
                            <a href="?@if($query){{ \App\Services\Theme\BladeRenderer::text(\think\View::safeUrl(($query ?? null), false)) }}&@endif<?php ?>language={{ \App\Services\Theme\BladeRenderer::text(($key ?? null)) }}" class="dropdown-item notify-item language" data-lang="zh-cn">
                                <img src="/upload/common/country/{{ \App\Services\Theme\BladeRenderer::text((($list['display_flag'] ?? null) ?? null)) }}.png" alt="user-image"
                                     class="mr-1" height="12">
                                <span class="align-middle">{{ \App\Services\Theme\BladeRenderer::text((($list['display_name'] ?? null) ?? null)) }}</span>
                            </a>
@endforeach
@endif
                        </div>
                    </div>
@endif
@if($Userinfo)
                    <div class="dropdown d-inline-block">
                        <button type="button" class="btn header-item d-inline-flex align-items-center" id="page-header-user-dropdown" data-toggle="dropdown" aria-haspopup="true" aria-expanded="false">
                            <img class="rounded-circle header-profile-user" src="@if(($CustomDepot['Ava'] ?? null) != '1')@if(($Userinfo['user']['qq'] ?? null))//q2.qlogo.cn/headimg_dl?dst_uin={{ \App\Services\Theme\BladeRenderer::text((($Userinfo['user']['qq'] ?? null) ?? null)) }}&spec=100<?php ?>@else<?php ?>@if(($CustomDepot['Avatar'] ?? null)){{ \App\Services\Theme\BladeRenderer::text(\think\View::safeUrl((($CustomDepot['Avatar'] ?? null) ?? null), true)) }}@else<?php ?>@themeAsset('assets/images/avatar.svg')@endif<?php ?>@endif<?php ?>@else{{ \App\Services\Theme\BladeRenderer::text(\think\View::safeUrl((($CustomDepot['Avatar'] ?? null) ?? null), true)) }}@endif">
                            <span class="d-none d-xl-inline-block ml-1" key="t-henry">{{ \App\Services\Theme\BladeRenderer::text((($Userinfo['user']['username'] ?? null) ?? null)) }}</span>
                            <i class="mdi mdi-chevron-down d-none d-xl-inline-block"></i>
                        </button>
                        <div class="dropdown-menu dropdown-menu-right">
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
@if(($Setting['certifi_open'] ?? null)==1)
                            <a class="dropdown-item" href="verified">
                                <i class="bx bxs-id-card font-size-16 align-middle mr-1"></i>
                                <span key="t-profile">{{ \App\Services\Theme\BladeRenderer::text((($Lang['real_name_authentications'] ?? null) ?? null)) }}</span>
                            </a>
@endif
                            <a class="dropdown-item text-danger" href="logout">
                                <i
                                   class="bx bx-power-off font-size-16 align-middle mr-1 text-danger"></i>
                                <span
                                      key="t-logout">{{ \App\Services\Theme\BladeRenderer::text((($Lang['log_out'] ?? null) ?? null)) }}</span>
                            </a>
                        </div>
                    </div>
@else
                    <div class="pointer d-flex align-items-center">
                        <a href="/login" class="txrhir">{{ \App\Services\Theme\BladeRenderer::text((($Lang['please_login'] ?? null) ?? null)) }}</a>
                    </div>
@endif
                </div>
            </div>
        </header>
@include('clientarea.includes.menu', ['themeAutoInclude' => false, '__includeAttrs' => []])
@else<?php ?>@endif
        <div class="main-content">
            <div class="page-content">
@if($TplName != 'clientarea' && $TplName != 'login' && $TplName != 'register' && $TplName != 'pwreset' && $TplName != 'bind' && $TplName != 'loginaccesstoken')
@include('clientarea.includes.pageheader', ['themeAutoInclude' => false, '__includeAttrs' => []])
@endif
                <div class="container-fluid">