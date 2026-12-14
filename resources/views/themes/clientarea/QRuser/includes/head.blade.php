@use('App\Services\Theme\ThemeOutput', 'Theme')
@use('App\Services\Theme\BladeRenderer')
        <link rel="stylesheet" type="text/css" href="@themeAsset('assets/css/bootstrap.min.css')" />
        <link rel="stylesheet" type="text/css" href="@themeAsset('assets/css/icons.min.css')" />
        <link rel="stylesheet" type="text/css" href="@themeAsset('assets/css/app.min.css')" />
        <link rel="stylesheet" type="text/css" href="@themeAsset('assets/js/bootstrap-select/css/bootstrap-select.min.css')" />
@if(($CustomDepot['ClientareaGG'] ?? null))
        <link rel="stylesheet" type="text/css" href="@themeAsset('assets/static/jconfirm/jquery-confirm.min.css')" />
@else
@endif
@if(($load_css=load_css('custom.css', $clientareaTheme ?? null)))
        <link rel="stylesheet" type="text/css" href="{{ Theme::url(($load_css ?? null), false) }}" />
@endif
        <link rel="stylesheet" type="text/css" href="@themeAsset('assets_custom/css/global.css')" />
        <link rel="stylesheet" type="text/css" href="@themeAsset('assets_custom/css/responsive.css')" />
        <link rel="stylesheet" type="text/css" href="@themeAsset('assets_custom/css/change.qr.css')" />
        <link rel="stylesheet" type="text/css" href="@themeAsset('assets_custom/css/element.qr.css')" />
        <link rel="stylesheet" type="text/css" href="@themeAsset('assets_custom/fonts/iconfont.css')" />
        <link rel="stylesheet" type="text/css" href="@themeAsset('assets/libs/toastr/build/toastr.min.css')" />
@if($Night)
        <link rel="stylesheet" type="text/css" href="{{ BladeRenderer::versionedAssetUrl($themeAssetRoot, 'assets_custom/css/Dark-Theme.css') }}" />
@endif
@if(($usesManualThemeMode || !$Night) && ($CustomDepot['round'] ?? null) == '1')
        <link rel="stylesheet" type="text/css" href="@themeAsset('assets_custom/css/round.qr.css')" />
@endif
@if(($usesManualThemeMode || !$Night) && ($CustomDepot['Nitai'] ?? null) == '1')
        <link rel="stylesheet" type="text/css" href="{{ BladeRenderer::versionedAssetUrl($themeAssetRoot, 'assets_custom/css/Nitai.qr.css') }}" />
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
            background: var(--qr-topbar-glass, rgba(248,248,251,0.5))!important;
        }
        #page-topbar:hover, #page-topbar:active{
@if(($CustomDepot['LazCh'] ?? null) != '1')
@else
            transition: background-color {{ (($CustomDepot['LazChSe'] ?? null)) ? (($CustomDepot['LazChSe'] ?? null)) . ('s') : ('0.5s') }} ease-out;
            -ms-transition: background-color {{ (($CustomDepot['LazChSe'] ?? null)) ? (($CustomDepot['LazChSe'] ?? null)) . ('s') : ('0.5s') }} ease-out;
            -o-transition: background-color {{ (($CustomDepot['LazChSe'] ?? null)) ? (($CustomDepot['LazChSe'] ?? null)) . ('s') : ('0.5s') }} ease-out;
            -moz-transition: background-color {{ (($CustomDepot['LazChSe'] ?? null)) ? (($CustomDepot['LazChSe'] ?? null)) . ('s') : ('0.5s') }} ease-out;
            -webkit-transition: background-color {{ (($CustomDepot['LazChSe'] ?? null)) ? (($CustomDepot['LazChSe'] ?? null)) . ('s') : ('0.5s') }} ease-out;
@endif
            background-color: var(--qr-color-surface, {{ $isDark ? '#2e3044' : '#fff' }})!important;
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
                background-color: var(--qr-color-surface, #fff)!important;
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
                background-color: var(--qr-color-surface, #fff)!important;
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
            background-color: {{ $CustomDepot['Topbarbackcolor'] ?? '' }};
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
@if($usesManualThemeMode)
    @foreach(['theme-tokens', 'theme-components', 'theme-layout'] as $styles)
        <link rel="stylesheet" href="{{ BladeRenderer::versionedAssetUrl($themeAssetRoot, 'assets_custom/css/'.$styles.'.css') }}">
    @endforeach
        <script defer src="{{ BladeRenderer::versionedAssetUrl($themeAssetRoot, 'assets/js/theme-mode.js') }}"></script>
@endif
        <script type="text/javascript" src="@themeAsset('assets/libs/jquery/jquery.min.js')"></script>
        
@if(($CustomDepot['ClientareaGG'] ?? null))
        <script type="text/javascript" src="@themeAsset('assets/static/jconfirm/jquery-confirm.min.js')"></script>
@else
@endif
        <script type="text/javascript" src="@themeAsset('assets/libs/bootstrap/js/bootstrap.bundle.min.js')"></script>
        <script type="text/javascript" src="@themeAsset('assets/libs/metismenu/metisMenu.min.js')"></script>
        <script type="text/javascript" src="@themeAsset('assets/libs/simplebar/simplebar.min.js')"></script>
        <script type="text/javascript" src="@themeAsset('assets/libs/node-waves/waves.min.js')"></script>
        <script type="text/javascript" src="@themeAsset('assets/libs/toastr/build/toastr.min.js')"></script>
        <script type="text/javascript" src="@themeAsset('assets/js/bootstrap-select/js/bootstrap-select.min.js')"></script>
