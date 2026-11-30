<?php echo \App\Services\Theme\BladeRenderer::GENERATED_PREFIX; ?>
<?php if ($themeAutoInclude ?? false) include \App\Services\Theme\BladeRenderer::compiledLayout('clientarea.header'); ?>
        <link rel="stylesheet" type="text/css" href="@themeAsset('assets/css/bootstrap.min.css')" />
        <link rel="stylesheet" type="text/css" href="@themeAsset('assets/css/icons.min.css')" />
        <link rel="stylesheet" type="text/css" href="@themeAsset('assets/css/app.min.css')" />
        <link rel="stylesheet" type="text/css" href="@themeAsset('assets/js/bootstrap-select/css/bootstrap-select.min.css')" />
@if(($CustomDepot['ClientareaGG'] ?? null))
        <link rel="stylesheet" type="text/css" href="@themeAsset('assets/static/jconfirm/jquery-confirm.min.css')" />
@else<?php ?>@endif
@if(($load_css=load_css('custom.css')))
        <link rel="stylesheet" type="text/css" href="{{ \App\Services\Theme\BladeRenderer::text(\think\View::safeUrl(($load_css ?? null), false)) }}" />
@endif
        <link rel="stylesheet" type="text/css" href="@themeAsset('assets_custom/css/global.css')" />
        <link rel="stylesheet" type="text/css" href="@themeAsset('assets_custom/css/responsive.css')" />
        <link rel="stylesheet" type="text/css" href="@themeAsset('assets_custom/css/change.qr.css')" />
        <link rel="stylesheet" type="text/css" href="@themeAsset('assets_custom/css/element.qr.css')" />
        <link rel="stylesheet" type="text/css" href="@themeAsset('assets_custom/fonts/iconfont.css')" />
        <link rel="stylesheet" type="text/css" href="@themeAsset('assets/libs/toastr/build/toastr.min.css')" />
@if($Night)
@else
@if(($CustomDepot['round'] ?? null) != '1')@else
        <link rel="stylesheet" type="text/css" href="@themeAsset('assets_custom/css/round.qr.css')" />
@endif
@endif
@if($Night)
@else
@if(($CustomDepot['Nitai'] ?? null) != '1')@else
        <link rel="stylesheet" type="text/css" href="@themeAsset('assets_custom/css/Nitai.qr.css')" />
@endif
@endif
@if($Night)
        <link rel="stylesheet" type="text/css" href="@themeAsset('assets_custom/css/Dark-Theme.css')" />
@else
@endif
        <style type="text/css">
        @if(($CustomDepot['MenuOpen'] ?? null) != '1')
        @else
        .vertical-collpsed .vertical-menu {
            position: fixed;
        }
        @endif
@if(($CustomDepot['Xuhua'] ?? null) != '1')
@else
        #page-topbar{
            background:none!important;
            box-shadow:none!important;
            -webkit-box-shadow:none!important;
            backdrop-filter: blur(5px)!important;
            background: rgba(248,248,251,0.5)!important;
        }
        #page-topbar:hover, #page-topbar:active{
@if(($CustomDepot['LazCh'] ?? null) != '1')
@else
            transition: background-color @if(($CustomDepot['LazChSe'] ?? null)){{ \App\Services\Theme\BladeRenderer::text((($CustomDepot['LazChSe'] ?? null) ?? null)) }}s<?php ?>@else<?php ?>0.5s<?php ?>@endif ease-out;
            -ms-transition: background-color @if(($CustomDepot['LazChSe'] ?? null)){{ \App\Services\Theme\BladeRenderer::text((($CustomDepot['LazChSe'] ?? null) ?? null)) }}s<?php ?>@else<?php ?>0.5s<?php ?>@endif ease-out;
            -o-transition: background-color @if(($CustomDepot['LazChSe'] ?? null)){{ \App\Services\Theme\BladeRenderer::text((($CustomDepot['LazChSe'] ?? null) ?? null)) }}s<?php ?>@else<?php ?>0.5s<?php ?>@endif ease-out;
            -moz-transition: background-color @if(($CustomDepot['LazChSe'] ?? null)){{ \App\Services\Theme\BladeRenderer::text((($CustomDepot['LazChSe'] ?? null) ?? null)) }}s<?php ?>@else<?php ?>0.5s<?php ?>@endif ease-out;
            -webkit-transition: background-color @if(($CustomDepot['LazChSe'] ?? null)){{ \App\Services\Theme\BladeRenderer::text((($CustomDepot['LazChSe'] ?? null) ?? null)) }}s<?php ?>@else<?php ?>0.5s<?php ?>@endif ease-out;
@endif
            background-color: @if($Night)#2e3044<?php ?>@else#fff<?php ?>@endif!important;
            box-shadow: 8px 8px 20px 0 rgba(55,99,170,.1)!important;
        }
@endif

@if($TplName != 'login' && $TplName != 'register' && $TplName != 'pwreset' && $TplName != 'bind' && $TplName != 'loginaccesstoken')
@else
@if(($CustomDepot['LoginCardXuhua'] ?? null) != '1')
@else
@if(($CustomDepot['OnPhone'] ?? null) != '1')
@else
        @media screen and (max-width:768px) {
@endif
            .loginDiv{
                background:none!important;
                box-shadow:none!important;
                -webkit-box-shadow:none!important;
                backdrop-filter: blur(5px)!important;
                border: none!important;
            }
            .loginDiv:hover, .loginDiv:active{
                background-color: #fff!important;
                box-shadow: 8px 8px 20px 0 rgba(55,99,170,.1)!important;
            }
            #hwLoginDivId{
                background:none!important;
                box-shadow:none!important;
                -webkit-box-shadow   :none!important;
                backdrop-filter: blur(5px)!important;
            }
            .iam-input-text:focus {
                box-shadow: 0 0 0 0rem rgb(0 123 255 / 0%)!important;
            }
            .iam-input-text{
                background:none!important;
                box-shadow:none!important;
                -webkit-box-shadow:none!important;
                backdrop-filter: blur(5px)!important;
            }
            #hwLoginDivId:hover, #hwLoginDivId:active{
                background-color: #fff!important;
            }

@if(($CustomDepot['OnPhone'] ?? null) != '1')
@else
        }
@endif
@endif
@endif
@if($TplName != 'product' && $TplName != 'configureproduct' && $TplName != 'viewcart')
        .text-white{
            color: #555!important;
        }
@else
        .txrhir{
            color: #555!important;
        }
@endif
@if(($CustomDepot['Topbarbackground'] ?? null) != '1')
@else
@if(($CustomDepot['Topbarbackcolor'] ?? null))
        #page-topbar {
            background-color: {{ \App\Services\Theme\BladeRenderer::text((($CustomDepot['Topbarbackcolor'] ?? null) ?? null)) }};
        }
@else
        #page-topbar {
            background-color: #0064ff;
        }
@endif
        .header-item, .d-lg-inline-block a,.header-item, .noti-icon i, .txrhir {
            color:#fff!important;
        }
@endif
@if($TplName != 'login' && $TplName != 'register' && $TplName != 'pwreset' && $TplName != 'bind' && $TplName != 'loginaccesstoken')
@else
@if(( ($CustomDepot['LoginNo'] ?? null) != '1' ) or ( $TplName != 'login' && $TplName != 'register' && $TplName != 'pwreset' && $TplName != 'bind' && $TplName != 'loginaccesstoken' ))
        @media (max-width: 500px) {
            .loginDiv {
                height: 700px;
            }
        }
@else
        .main-content {
            margin-left: 0px!important;
        }
        .page-content {
            padding: 0;
            display: flex;
            justify-content: center;
            align-items: Center;
            position: absolute;
            top:0;
            left:0;
            right: 0;
@if($TplName != 'login')
@else
            bottom: 0;
@endif
            margin: auto;
        }
@endif
@endif
        </style>
       
        
        <script type="text/javascript" src="@themeAsset('assets/libs/jquery/jquery.min.js')"></script>
        
@if(($CustomDepot['ClientareaGG'] ?? null))
        <script type="text/javascript" src="@themeAsset('assets/static/jconfirm/jquery-confirm.min.js')"></script>
@else<?php ?>@endif
        <script type="text/javascript" src="@themeAsset('assets/libs/bootstrap/js/bootstrap.bundle.min.js')"></script>
        <script type="text/javascript" src="@themeAsset('assets/libs/metismenu/metisMenu.min.js')"></script>
        <script type="text/javascript" src="@themeAsset('assets/libs/simplebar/simplebar.min.js')"></script>
        <script type="text/javascript" src="@themeAsset('assets/libs/node-waves/waves.min.js')"></script>
        <script type="text/javascript" src="@themeAsset('assets/libs/error-all/solve-error.js')"></script>
        <script type="text/javascript" src="@themeAsset('assets_custom/js/throttle.js')"></script>
        <script type="text/javascript" src="@themeAsset('assets/libs/toastr/build/toastr.min.js')"></script>
        <script type="text/javascript" src="@themeAsset('assets/js/bootstrap-select/js/bootstrap-select.min.js')"></script><?php if ($themeAutoInclude ?? false) include \App\Services\Theme\BladeRenderer::compiledLayout('clientarea.footer'); ?>
