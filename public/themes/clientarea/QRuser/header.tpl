{if $CustomDepot.OpenNight != '1'}
{else/}
{if $CustomDepot.StartNight}
{assign name="StartNight" value="$CustomDepot.StartNight" /}
{else/}
{assign name="StartNight" value="20" /}
{/if}
{if $CustomDepot.EndNight}
{assign name="EndNight" value="$CustomDepot.EndNight" /}
{else/}
{assign name="EndNight" value="8" /}
{/if}
{php}
date_default_timezone_set("Asia/Shanghai");
if(date('G')<=$EndNight || date('G')>=$StartNight){
}$h = intval(date("H")); 
if($h >= $StartNight || $h <= $EndNight){
  $Night = ' data-theme="dark"';
} else {
  $Night = '';
}
{/php}
{if $CustomDepot.QJNight != '1'}
{else/}
{assign name="Night" value=' data-theme="dark"' /}
{/if}
{/if}
<!DOCTYPE html>
<html lang="zh-CN">
    <head>
        <meta http-equiv="Content-Type" content="text/html; charset=utf-8" />
        <title>{$Title} | {$Setting.company_name}</title>
        <link rel="shortcut icon" type="image/x-icon" href="{if $CustomDepot.favicon}{$CustomDepot.favicon}{else/}/themes/clientarea/QRuser/favicon.ico{/if}" />
        <meta name="viewport" content="width=device-width, initial-scale=1.0" />
        <meta name="keywords" content="{$Setting.web_seo_keywords}" />
        <meta name="description" content="{$Setting.web_seo_desc}" />
        <meta name="author" content="{$Setting.company_name}" />
{include file="includes/head"}
        <script>
        var setting_web_url = ''
        var language=null;
        </script>
{php}$hooks=hook('client_area_head_output');{/php}
{if $hooks}
{foreach $hooks as $item}
        {$item}
{/foreach}
{/if}
{if $CustomDepot.web_css}
    <style>
    {$CustomDepot.web_css}
    </style>
{else/}
{/if}
{if $CustomDepot.Loading != '1'}{else/}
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
{/if}
    </head>
    <body data-sidebar="light" data-topbar="light" {if $CustomDepot.Outmenu != '1'} {if $CustomDepot.imenu != '1'}{else/}class="vertical-collpsed"{/if}{else/}{/if} {if $Night}{else/}{if $TplName != 'login' && $TplName != 'register' && $TplName != 'pwreset' } {if $CustomDepot.Background} style="background: url({$CustomDepot.Background})no-repeat left top / 100% 1400px;background-size: cover;opacity:1;background-attachment: fixed;" {else/}{/if}{else/}{/if}{/if}{$Night}>
{if ( $CustomDepot.LoginNo != '1' ) or ( $TplName != 'login' && $TplName != 'register' && $TplName != 'pwreset' && $TplName != 'bind' && $TplName != 'loginaccesstoken' )}
        <header id="page-topbar">
            <div class="navbar-header">
                <div class="d-flex">
                    <div class="navbar-brand-box" style="height: 70px;">
                        <a href="{$Setting.web_jump_url}" class="logo logo-dark">
{if $Setting.logo_url_home_mini !=''}
                        <span class="logo-sm">
                        <img src="{$Setting.logo_url_home_mini}" alt="Logo" height="32">
                        </span>
{/if}
                            <span class="logo-lg">
                                <img src="{$Setting.web_logo}" alt="Logo" height="17">
                            </span>
                        </a>
                        <a href="{$Setting.web_jump_url}" class="logo logo-light">
{if $Setting.logo_url_home_mini !=''}
                        <span class="logo-sm" style="overflow: hidden;">
                        <img src="{$Setting.logo_url_home_mini}" alt="Logo" height="32">
                        </span>
{/if}
                            <span class="logo-lg">
                                <img src="{$Setting.web_logo}" alt="Logo">
                            </span>
                        </a>
                    </div>
                    <button type="button" class="btn btn-sm px-3 font-size-16 header-item menuinn" id="vertical-menu-btn">
                        <i class="fas fa-indent" id="fa-indent"></i>
                    </button>
                    <a href="clientarea" data-toggle="tooltip" data-original-title="{$Lang.name_all}">
                        <button type="button" class="btn btn-sm ml-3 px-3 font-size-16 header-item">
                            <i class="far fa-desktop"></i> {if $TplName != 'product' && $TplName != 'configureproduct' && $TplName != 'viewcart' }{$Lang.name_all}{else/}
                            {$Lang.home}
                            {/if}
                        </button>
                    </a>
                </div>
                <div class="d-flex">
                    <div class="dropdown d-none d-lg-inline-block ml-1" data-toggle="tooltip" data-original-title="{$Lang.syea}">
                        <a href="/">
                            <button type="button" class="btn header-item noti-icon">
                                <i class="bx bx-chalkboard"></i>
                            </button>
                            {if $TplName != 'product' && $TplName != 'configureproduct' && $TplName != 'viewcart' }{$Lang.syea}{else/}首页{/if}
                        </a>
                    </div>
                    <div class="dropdown d-none d-lg-inline-block ml-1" data-toggle="tooltip" data-original-title="{$Lang.name_help}">
                        <a href="knowledgebase">
                            <button type="button" class="btn header-item noti-icon">
                                <i class="bx bx-help-circle"></i>
                            </button>
                            {if $TplName != 'product' && $TplName != 'configureproduct' && $TplName != 'viewcart' }{$Lang.name_help}{else/}帮助{/if}
                        </a>
                    </div>
                    <div class="dropdown d-none d-lg-inline-block ml-1" data-toggle="tooltip" data-original-title="{$Lang.name_submitts}">
                        <a href="supporttickets">
                            <button type="button" class="btn header-item noti-icon">
                                <i class="bx bx-detail"></i>
                            </button>
                            {if $TplName != 'product' && $TplName != 'configureproduct' && $TplName != 'viewcart' }{$Lang.name_submitts}{else/}工单{/if}
                        </a>
                    </div>
                    <div class="dropdown d-none d-lg-inline-block ml-1" data-toggle="tooltip" data-original-title="{$Lang.name_meesages}">
                        <a href="message">
                            <button type="button" class="btn header-item noti-icon">
                                <i class="bx bx-bell {if $Setting.unread_num}bx-tada{/if}" style="margin-top: 6px;"></i>
{if $Setting.unread_num != '0'}
                                <span class="badge badge-danger badge-pill">{$Setting.unread_num}</span>
{/if}
                            </button>
                            {if $TplName != 'product' && $TplName != 'configureproduct' && $TplName != 'viewcart' }{$Lang.name_meesages}{else/}消息{/if}
                        </a>
                    </div>
                    <div class="dropdown d-none d-lg-inline-block ml-1" data-toggle="tooltip" data-original-title="{$Lang.name_bill}">
                        <a href="transaction">
                            <button type="button" class="btn header-item noti-icon">
                                <i class="bx bx-dollar-circle"></i>
                            </button>
                            {if $TplName != 'product' && $TplName != 'configureproduct' && $TplName != 'viewcart' }{$Lang.name_bill}{else/}账单{/if}
                        </a>
                    </div>
                    <div class="dropdown d-none d-lg-inline-block ml-1" data-toggle="tooltip" data-original-title="{$Lang.name_cart}">
                        <a href="cart?action=viewcart">
                            <button type="button" class="btn header-item noti-icon">
                                <i class="bx bx-cart-alt" style="margin-top: 6px;"></i>
                            </button>
                            {if $TplName != 'product' && $TplName != 'configureproduct' && $TplName != 'viewcart' }{$Lang.name_cart}{else/}购物车{/if}
                        </a>
                    </div>
{if $Setting.allow_user_language}
                    <div class="dropdown d-inline-block">
                        <button type="button" class="btn header-item" data-toggle="dropdown" aria-haspopup="true" aria-expanded="false">
                            <a>
                                <img id="header-lang-img" src="/upload/common/country/{$LanguageCheck.display_flag}.png" alt="Header Language" height="16">
                                {$LanguageCheck.display_name}</a>
                            <i class="mdi mdi-chevron-down d-none d-xl-inline-block"></i>
                        </button>
                        <div class="dropdown-menu dropdown-menu-right">
{php}
$parse = parse_url(request()->url());
$path=$parse['path'];
$query=$parse['query'];
$query = preg_replace('/&language=[a-zA-Z0-9_-]+/','',$query);
{/php}
{if $path=="/addons"}
{foreach $Language as $key=>$list}
                            <a href="?{if $query}{$query}&{/if}language={$key}" class="dropdown-item notify-item language" data-lang="zh-cn">
                                <img src="/upload/common/country/{$list.display_flag}.png" alt="user-image"
                                     class="mr-1" height="12">
                                <span class="align-middle">{$list.display_name}</span>
                            </a>
{/foreach}
{else/}
{foreach $Language as $key=>$list}
                            <a href="?{if $query}{$query}&{/if}language={$key}" class="dropdown-item notify-item language" data-lang="zh-cn">
                                <img src="/upload/common/country/{$list.display_flag}.png" alt="user-image"
                                     class="mr-1" height="12">
                                <span class="align-middle">{$list.display_name}</span>
                            </a>
{/foreach}
{/if}
                        </div>
                    </div>
{/if}
{if $Userinfo}
                    <div class="dropdown d-inline-block">
                        <button type="button" class="btn header-item d-inline-flex align-items-center" id="page-header-user-dropdown" data-toggle="dropdown" aria-haspopup="true" aria-expanded="false">
                            <img class="rounded-circle header-profile-user" src="{if $CustomDepot.Ava != '1'}{if $Userinfo.user.qq}//q2.qlogo.cn/headimg_dl?dst_uin={$Userinfo.user.qq}&spec=100{else/}{if $CustomDepot.Avatar}{$CustomDepot.Avatar}{else/}/themes/clientarea/QRuser/assets/images/avatar.svg{/if}{/if}{else/}{$CustomDepot.Avatar}{/if}">
                            <span class="d-none d-xl-inline-block ml-1" key="t-henry">{$Userinfo.user.username}</span>
                            <i class="mdi mdi-chevron-down d-none d-xl-inline-block"></i>
                        </button>
                        <div class="dropdown-menu dropdown-menu-right">
                            <a class="dropdown-item" href="details">
                                <i class="bx bxs-user-detail font-size-16 align-middle mr-1"></i>
                                <span key="t-profile">{$Lang.personal_information}</span>
                            </a>
                            <a class="dropdown-item" href="security">
                                <i class="bx bx-cog font-size-16 align-middle mr-1"></i>
                                <span key="t-profile">{$Lang.security_center}</span>
                            </a>
                            <a class="dropdown-item" href="message">
                                <i class="bx bxl-messenger font-size-16 align-middle mr-1"></i>
                                <span key="t-profile">{$Lang.message_center}</span>
                            </a>
{if $Setting.certifi_open==1}
                            <a class="dropdown-item" href="verified">
                                <i class="bx bxs-id-card font-size-16 align-middle mr-1"></i>
                                <span key="t-profile">{$Lang.real_name_authentications}</span>
                            </a>
{/if}
                            <a class="dropdown-item text-danger" href="logout">
                                <i
                                   class="bx bx-power-off font-size-16 align-middle mr-1 text-danger"></i>
                                <span
                                      key="t-logout">{$Lang.log_out}</span>
                            </a>
                        </div>
                    </div>
{else}
                    <div class="pointer d-flex align-items-center">
                        <a href="/login" class="txrhir">{$Lang.please_login}</a>
                    </div>
{/if}
                </div>
            </div>
        </header>
{include file="includes/menu"}
{else/}{/if}
        <div class="main-content">
            <div class="page-content">
{if $TplName != 'clientarea' && $TplName != 'login' && $TplName != 'register' && $TplName != 'pwreset' && $TplName != 'bind' && $TplName != 'loginaccesstoken' }
{include file="includes/pageheader"}
{/if}
                <div class="container-fluid">