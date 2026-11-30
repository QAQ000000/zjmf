<!DOCTYPE html>
<html lang="zh-CN">
    <head>@if(request()->hasSession())<meta name="csrf-token" content="{{ request()->session()->token() }}"><script src="/browser-csrf.js"></script>@endif

        <meta http-equiv="Content-Type" content="text/html; charset=utf-8" />
        <title>{{ $Title ?? '' }} | {{ $Setting['company_name'] ?? '' }}</title>
        <link rel="shortcut icon" type="image/x-icon" href="@if(($CustomDepot['favicon'] ?? null)){{ \think\View::safeUrl($CustomDepot['favicon'] ?? '', false) }}@else
@themeAsset('favicon.ico')@endif" />
        <meta name="viewport" content="width=device-width, initial-scale=1.0" />
        <meta name="keywords" content="{{ $Setting['web_seo_keywords'] ?? '' }}" />
        <meta name="description" content="{{ $Setting['web_seo_desc'] ?? '' }}" />
        <meta name="author" content="{{ $Setting['company_name'] ?? '' }}" />
        @include('clientarea.includes.assets', ['Night' => $Night])
        <script>
        var setting_web_url = ''
        var language=null;
        </script>
@php($hooks = hook('client_area_head_output'))
@if($hooks)
@foreach($hooks as $item)
        {!! \think\View::escapeText($item) !!}@endforeach
@endif
@if(($CustomDepot['web_css'] ?? null))
    <style>
    {{ $CustomDepot['web_css'] ?? '' }}    </style>
@endif
@if(($CustomDepot['Loading'] ?? null) == '1')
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
    <body data-sidebar="light" data-topbar="light" @if(($CustomDepot['Outmenu'] ?? null) != '1') @if(($CustomDepot['imenu'] ?? null) == '1')class="vertical-collpsed"@endif
@endif @if(!$Night && $TplName != 'login' && $TplName != 'register' && $TplName != 'pwreset') @if(!empty($CustomDepot['Background'])) style="background: url({{ $CustomDepot['Background'] }})no-repeat left top / 100% 1400px;background-size: cover;opacity:1;background-attachment: fixed;" @endif
@endif{{ $Night }}>
@if(( ($CustomDepot['LoginNo'] ?? null) != '1' ) or ( $TplName != 'login' && $TplName != 'register' && $TplName != 'pwreset' && $TplName != 'bind' && $TplName != 'loginaccesstoken' ))
        <header id="page-topbar">
            <div class="navbar-header">
                <div class="d-flex">
                    <div class="navbar-brand-box" style="height: 70px;">
                        <a href="{{ \think\View::safeUrl($Setting['web_jump_url'] ?? '', false) }}" class="logo logo-dark">
@if(($Setting['logo_url_home_mini'] ?? null) !='')
                        <span class="logo-sm">
                        <img src="{{ \think\View::safeUrl($Setting['logo_url_home_mini'] ?? '', true) }}" alt="Logo" height="32">
                        </span>
@endif
                            <span class="logo-lg">
                                <img src="{{ \think\View::safeUrl($Setting['web_logo'] ?? '', true) }}" alt="Logo" height="17">
                            </span>
                        </a>
                        <a href="{{ \think\View::safeUrl($Setting['web_jump_url'] ?? '', false) }}" class="logo logo-light">
@if(($Setting['logo_url_home_mini'] ?? null) !='')
                        <span class="logo-sm" style="overflow: hidden;">
                        <img src="{{ \think\View::safeUrl($Setting['logo_url_home_mini'] ?? '', true) }}" alt="Logo" height="32">
                        </span>
@endif
                            <span class="logo-lg">
                                <img src="{{ \think\View::safeUrl($Setting['web_logo'] ?? '', true) }}" alt="Logo">
                            </span>
                        </a>
                    </div>
                    <button type="button" class="btn btn-sm px-3 font-size-16 header-item menuinn" id="vertical-menu-btn">
                        <i class="fas fa-indent" id="fa-indent"></i>
                    </button>
                    <a href="clientarea" data-toggle="tooltip" data-original-title="{{ $Lang['name_all'] ?? '' }}">
                        <button type="button" class="btn btn-sm ml-3 px-3 font-size-16 header-item">
                            <i class="far fa-desktop"></i> @if($TplName != 'product' && $TplName != 'configureproduct' && $TplName != 'viewcart'){{ $Lang['name_all'] ?? '' }}@else
                            {{ $Lang['home'] ?? '' }}
                            @endif
                        </button>
                    </a>
                </div>
                <div class="d-flex">
                    <div class="dropdown d-none d-lg-inline-block ml-1" data-toggle="tooltip" data-original-title="{{ $Lang['syea'] ?? '' }}">
                        <a href="/">
                            <button type="button" class="btn header-item noti-icon">
                                <i class="bx bx-chalkboard"></i>
                            </button>
                            @if($TplName != 'product' && $TplName != 'configureproduct' && $TplName != 'viewcart'){{ $Lang['syea'] ?? '' }}@else首页@endif
                        </a>
                    </div>
                    <div class="dropdown d-none d-lg-inline-block ml-1" data-toggle="tooltip" data-original-title="{{ $Lang['name_help'] ?? '' }}">
                        <a href="knowledgebase">
                            <button type="button" class="btn header-item noti-icon">
                                <i class="bx bx-help-circle"></i>
                            </button>
                            @if($TplName != 'product' && $TplName != 'configureproduct' && $TplName != 'viewcart'){{ $Lang['name_help'] ?? '' }}@else帮助@endif
                        </a>
                    </div>
                    <div class="dropdown d-none d-lg-inline-block ml-1" data-toggle="tooltip" data-original-title="{{ $Lang['name_submitts'] ?? '' }}">
                        <a href="supporttickets">
                            <button type="button" class="btn header-item noti-icon">
                                <i class="bx bx-detail"></i>
                            </button>
                            @if($TplName != 'product' && $TplName != 'configureproduct' && $TplName != 'viewcart'){{ $Lang['name_submitts'] ?? '' }}@else工单@endif
                        </a>
                    </div>
                    <div class="dropdown d-none d-lg-inline-block ml-1" data-toggle="tooltip" data-original-title="{{ $Lang['name_meesages'] ?? '' }}">
                        <a href="message">
                            <button type="button" class="btn header-item noti-icon">
                                <i class="bx bx-bell {{ !empty($Setting['unread_num']) ? 'bx-tada' : '' }}" style="margin-top: 6px;"></i>
@if(($Setting['unread_num'] ?? null) != '0')
                                <span class="badge badge-danger badge-pill">{{ $Setting['unread_num'] ?? '' }}</span>
@endif
                            </button>
                            @if($TplName != 'product' && $TplName != 'configureproduct' && $TplName != 'viewcart'){{ $Lang['name_meesages'] ?? '' }}@else消息@endif
                        </a>
                    </div>
                    <div class="dropdown d-none d-lg-inline-block ml-1" data-toggle="tooltip" data-original-title="{{ $Lang['name_bill'] ?? '' }}">
                        <a href="transaction">
                            <button type="button" class="btn header-item noti-icon">
                                <i class="bx bx-dollar-circle"></i>
                            </button>
                            @if($TplName != 'product' && $TplName != 'configureproduct' && $TplName != 'viewcart'){{ $Lang['name_bill'] ?? '' }}@else账单@endif
                        </a>
                    </div>
                    <div class="dropdown d-none d-lg-inline-block ml-1" data-toggle="tooltip" data-original-title="{{ $Lang['name_cart'] ?? '' }}">
                        <a href="cart?action=viewcart">
                            <button type="button" class="btn header-item noti-icon">
                                <i class="bx bx-cart-alt" style="margin-top: 6px;"></i>
                            </button>
                            @if($TplName != 'product' && $TplName != 'configureproduct' && $TplName != 'viewcart'){{ $Lang['name_cart'] ?? '' }}@else购物车@endif
                        </a>
                    </div>
@if(($Setting['allow_user_language'] ?? null))
                    <div class="dropdown d-inline-block">
                        <button type="button" class="btn header-item" data-toggle="dropdown" aria-haspopup="true" aria-expanded="false">
                            <a>
                                <img id="header-lang-img" src="/upload/common/country/{{ $LanguageCheck['display_flag'] ?? '' }}.png" alt="Header Language" height="16">
                                {{ $LanguageCheck['display_name'] ?? '' }}</a>
                            <i class="mdi mdi-chevron-down d-none d-xl-inline-block"></i>
                        </button>
                        <div class="dropdown-menu dropdown-menu-right">
@foreach(($Language ?? []) as $key => $list)
                            <a href="?language={{ $key ?? '' }}" class="dropdown-item notify-item language" data-lang="zh-cn">
                                <img src="/upload/common/country/{{ $list['display_flag'] ?? '' }}.png" alt="user-image"
                                     class="mr-1" height="12">
                                <span class="align-middle">{{ $list['display_name'] ?? '' }}</span>
                            </a>
@endforeach
                        </div>
                    </div>
@endif
@if($Userinfo)
                    <div class="dropdown d-inline-block">
                        <button type="button" class="btn header-item d-inline-flex align-items-center" id="page-header-user-dropdown" data-toggle="dropdown" aria-haspopup="true" aria-expanded="false">
@php($defaultAvatar = ($CustomDepot['Ava'] ?? null) != '1')
                            <img class="rounded-circle header-profile-user" src="@if($defaultAvatar && !empty($Userinfo['user']['qq']))//q2.qlogo.cn/headimg_dl?dst_uin={{ $Userinfo['user']['qq'] }}{!! '&spec=100' !!}@elseif(!$defaultAvatar || !empty($CustomDepot['Avatar'])){{ \think\View::safeUrl($CustomDepot['Avatar'] ?? '', true) }}@else
@themeAsset('assets/images/avatar.svg')@endif">
                            <span class="d-none d-xl-inline-block ml-1" key="t-henry">{{ $Userinfo['user']['username'] ?? '' }}</span>
                            <i class="mdi mdi-chevron-down d-none d-xl-inline-block"></i>
                        </button>
                        <div class="dropdown-menu dropdown-menu-right">
                            <a class="dropdown-item" href="details">
                                <i class="bx bxs-user-detail font-size-16 align-middle mr-1"></i>
                                <span key="t-profile">{{ $Lang['personal_information'] ?? '' }}</span>
                            </a>
                            <a class="dropdown-item" href="security">
                                <i class="bx bx-cog font-size-16 align-middle mr-1"></i>
                                <span key="t-profile">{{ $Lang['security_center'] ?? '' }}</span>
                            </a>
                            <a class="dropdown-item" href="message">
                                <i class="bx bxl-messenger font-size-16 align-middle mr-1"></i>
                                <span key="t-profile">{{ $Lang['message_center'] ?? '' }}</span>
                            </a>
@if(($Setting['certifi_open'] ?? null)==1)
                            <a class="dropdown-item" href="verified">
                                <i class="bx bxs-id-card font-size-16 align-middle mr-1"></i>
                                <span key="t-profile">{{ $Lang['real_name_authentications'] ?? '' }}</span>
                            </a>
@endif
                            <a class="dropdown-item text-danger" href="logout">
                                <i
                                   class="bx bx-power-off font-size-16 align-middle mr-1 text-danger"></i>
                                <span
                                      key="t-logout">{{ $Lang['log_out'] ?? '' }}</span>
                            </a>
                        </div>
                    </div>
@else
                    <div class="pointer d-flex align-items-center">
                        <a href="/login" class="txrhir">{{ $Lang['please_login'] ?? '' }}</a>
                    </div>
@endif
                </div>
            </div>
        </header>
@include('clientarea.includes.menu', ['Night' => $Night])
@endif
        <div class="main-content">
            <div class="page-content">
@if($TplName != 'clientarea' && $TplName != 'login' && $TplName != 'register' && $TplName != 'pwreset' && $TplName != 'bind' && $TplName != 'loginaccesstoken')
@include('clientarea.includes.pageheader', ['Night' => $Night])
@endif
                <div class="container-fluid">