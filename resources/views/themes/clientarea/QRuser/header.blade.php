@use('App\Services\Theme\ThemeOutput', 'Theme')
@use('App\Services\Content\ArticleDocuments')
@php($articleMetadata = match ($TplName ?? '') {
    'newsview' => ArticleDocuments::metadata($ViewAnnouncement ?? [], 1),
    'knowledgebaseview' => ArticleDocuments::metadata($KnowledgeBaseArticle ?? [], 2),
    default => [],
})
@php($collapsedMenu = ($CustomDepot['Outmenu'] ?? null) != '1' && ($CustomDepot['imenu'] ?? null) == '1')
<!DOCTYPE html>
<html lang="zh-CN">
    <head>@include('theme::includes.csrf')
        <meta http-equiv="Content-Type" content="text/html; charset=utf-8" />
        <title>{{ ($articleMetadata['title'] ?? '') ?: ($Title ?? '') }} | {{ $Setting['company_name'] ?? '' }}</title>
        <link rel="shortcut icon" type="image/x-icon" href="@if(($CustomDepot['favicon'] ?? null)){{ Theme::url(($CustomDepot['favicon'] ?? null), false) }}@else
@themeAsset('favicon.ico')@endif" />
        <meta name="viewport" content="width=device-width, initial-scale=1.0" />
        <meta name="keywords" content="{{ ($articleMetadata['keywords'] ?? '') ?: ($Setting['web_seo_keywords'] ?? '') }}" />
        <meta name="description" content="{{ ($articleMetadata['description'] ?? '') ?: ($Setting['web_seo_desc'] ?? '') }}" />
        @if(!empty($articleMetadata['canonical']))
        <link rel="canonical" href="{{ $articleMetadata['canonical'] }}">
        <link rel="alternate" type="text/markdown" href="{{ $articleMetadata['documentUrl'] }}">
        @endif
        <meta name="author" content="{{ $Setting['company_name'] ?? '' }}" />
@include('theme::includes.head')
        <script>
        var setting_web_url = ''
        var language=null;
        </script>
@if(($CustomDepot['web_css'] ?? null))
    <style>
    {{ $CustomDepot['web_css'] ?? '' }}    </style>
@else
@endif
@if(($CustomDepot['Loading'] ?? null) != '1')
@else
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
    <body data-sidebar="light" data-topbar="light" data-theme="{{ $themeMode }}"
        @if($usesManualThemeMode || $collapsedMenu)
            @class(['qr-theme' => $usesManualThemeMode, 'vertical-collpsed' => $collapsedMenu])
        @endif
        @if(($CustomDepot['Topbarbackground'] ?? null) == '1') data-qr-custom-topbar @endif
        @if(($CustomDepot['Xuhua'] ?? null) == '1') data-qr-blur-topbar @endif
        @if(!$isDark && !in_array($TplName, ['login', 'register', 'pwreset'], true) && !empty($CustomDepot['Background']))
            style="background: url({{ $CustomDepot['Background'] }})no-repeat left top / 100% 1400px;background-size: cover;opacity:1;background-attachment: fixed;"
        @endif>
@if(( ($CustomDepot['LoginNo'] ?? null) != '1' ) or ( $TplName != 'login' && $TplName != 'register' && $TplName != 'pwreset' && $TplName != 'bind' && $TplName != 'loginaccesstoken' ))
        <header id="page-topbar">
            <div class="navbar-header">
                <div class="d-flex">
                    <div class="navbar-brand-box" style="height: 70px;">
                        <a href="{{ Theme::url(($Setting['web_jump_url'] ?? null), false) }}" class="logo logo-dark">
@if(($Setting['logo_url_home_mini'] ?? null) !='')
                        <span class="logo-sm">
                        <img src="{{ Theme::url(($Setting['logo_url_home_mini'] ?? null), true) }}" alt="Logo" height="32">
                        </span>
@endif
                            <span class="logo-lg">
                                <img src="{{ Theme::url(($Setting['web_logo'] ?? null), true) }}" alt="Logo" height="17">
                            </span>
                        </a>
                        <a href="{{ Theme::url(($Setting['web_jump_url'] ?? null), false) }}" class="logo logo-light">
@if(($Setting['logo_url_home_mini'] ?? null) !='')
                        <span class="logo-sm" style="overflow: hidden;">
                        <img src="{{ Theme::url(($Setting['logo_url_home_mini'] ?? null), true) }}" alt="Logo" height="32">
                        </span>
@endif
                            <span class="logo-lg">
                                <img src="{{ Theme::url(($Setting['web_logo'] ?? null), true) }}" alt="Logo">
                            </span>
                        </a>
                    </div>
                    <button type="button" class="btn btn-sm px-3 font-size-16 header-item menuinn" id="vertical-menu-btn">
                        <i class="fas fa-indent" id="fa-indent"></i>
                    </button>
                    <a href="clientarea" data-toggle="tooltip" data-original-title="{{ $Lang['name_all'] ?? '' }}">
                        <button type="button" class="btn btn-sm ml-3 px-3 font-size-16 header-item">
                            <i class="far fa-desktop"></i> @if($TplName != 'product' && $TplName != 'configureproduct' && $TplName != 'viewcart'){{ $Lang['name_all'] ?? '' }}@else
                            {{ $Lang['home'] ?? '' }}                            @endif
                        </button>
                    </a>
                </div>
                <div class="d-flex">
@if($usesManualThemeMode)
                    @include('theme::components.theme-toggle')
@endif
                    <div class="dropdown d-none d-lg-inline-block ml-1" data-toggle="tooltip" data-original-title="{{ $Lang['syea'] ?? '' }}">
                        <a href="/">
                            <button type="button" class="btn header-item noti-icon">
                                <i class="bx bx-chalkboard"></i>
                            </button>
                            {{ ($TplName != 'product' && $TplName != 'configureproduct' && $TplName != 'viewcart') ? (($Lang['syea'] ?? null)) : ('首页') }}                        </a>
                    </div>
                    <div class="dropdown d-none d-lg-inline-block ml-1" data-toggle="tooltip" data-original-title="{{ $Lang['name_help'] ?? '' }}">
                        <a href="knowledgebase">
                            <button type="button" class="btn header-item noti-icon">
                                <i class="bx bx-help-circle"></i>
                            </button>
                            {{ ($TplName != 'product' && $TplName != 'configureproduct' && $TplName != 'viewcart') ? (($Lang['name_help'] ?? null)) : ('帮助') }}                        </a>
                    </div>
                    <div class="dropdown d-none d-lg-inline-block ml-1" data-toggle="tooltip" data-original-title="{{ $Lang['name_submitts'] ?? '' }}">
                        <a href="supporttickets">
                            <button type="button" class="btn header-item noti-icon">
                                <i class="bx bx-detail"></i>
                            </button>
                            {{ ($TplName != 'product' && $TplName != 'configureproduct' && $TplName != 'viewcart') ? (($Lang['name_submitts'] ?? null)) : ('工单') }}                        </a>
                    </div>
                    <div class="dropdown d-none d-lg-inline-block ml-1" data-toggle="tooltip" data-original-title="{{ $Lang['name_meesages'] ?? '' }}">
                        <a href="message">
                            <button type="button" class="btn header-item noti-icon">
                                <i class="bx bx-bell {{ (($Setting['unread_num'] ?? null)) ? ('bx-tada') : '' }}" style="margin-top: 6px;"></i>
@if(($Setting['unread_num'] ?? null) != '0')
                                <span class="badge badge-danger badge-pill">{{ $Setting['unread_num'] ?? '' }}</span>
@endif
                            </button>
                            {{ ($TplName != 'product' && $TplName != 'configureproduct' && $TplName != 'viewcart') ? (($Lang['name_meesages'] ?? null)) : ('消息') }}                        </a>
                    </div>
                    <div class="dropdown d-none d-lg-inline-block ml-1" data-toggle="tooltip" data-original-title="{{ $Lang['name_bill'] ?? '' }}">
                        <a href="transaction">
                            <button type="button" class="btn header-item noti-icon">
                                <i class="bx bx-dollar-circle"></i>
                            </button>
                            {{ ($TplName != 'product' && $TplName != 'configureproduct' && $TplName != 'viewcart') ? (($Lang['name_bill'] ?? null)) : ('账单') }}                        </a>
                    </div>
                    <div class="dropdown d-none d-lg-inline-block ml-1" data-toggle="tooltip" data-original-title="{{ $Lang['name_cart'] ?? '' }}">
                        <a href="cart?action=viewcart">
                            <button type="button" class="btn header-item noti-icon">
                                <i class="bx bx-cart-alt" style="margin-top: 6px;"></i>
                            </button>
                            {{ ($TplName != 'product' && $TplName != 'configureproduct' && $TplName != 'viewcart') ? (($Lang['name_cart'] ?? null)) : ('购物车') }}                        </a>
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

@foreach(($Language ?? []) as $key=>$list)
                            <a href="?@if($query){{ Theme::url(($query ?? null), false) }}&@endif{{ 'language=' }}{{ $key ?? '' }}" class="dropdown-item notify-item language" data-lang="zh-cn">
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
                            <img class="rounded-circle header-profile-user" src="{{ \App\Services\Theme\ThemePresentation::avatar($CustomDepot ?? [], $Userinfo['user'] ?? [], $themeAssetRoot) }}">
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
                            <form action="/logout" method="post" class="m-0">
                                @csrf
                                <button type="submit" class="dropdown-item text-danger" style="height:40px;line-height:40px;padding:0 20px;font-family:inherit;">
                                    <i class="bx bx-power-off font-size-16 align-middle mr-1 text-danger"></i>
                                    <span key="t-logout">{{ $Lang['log_out'] ?? '' }}</span>
                                </button>
                            </form>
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
@include('theme::includes.menu')
@elseif($usesManualThemeMode)
    @include('theme::components.theme-toggle', ['standalone' => true])
@endif
        <div class="main-content">
            <div class="page-content">
@if($TplName != 'clientarea' && $TplName != 'login' && $TplName != 'register' && $TplName != 'pwreset' && $TplName != 'bind' && $TplName != 'loginaccesstoken')
@include('theme::includes.pageheader')
@endif
                <div class="container-fluid">
