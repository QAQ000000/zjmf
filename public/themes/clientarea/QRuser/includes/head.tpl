        <link rel="stylesheet" type="text/css" href="/themes/clientarea/QRuser/assets/css/bootstrap.min.css" />
        <link rel="stylesheet" type="text/css" href="/themes/clientarea/QRuser/assets/css/icons.min.css" />
        <link rel="stylesheet" type="text/css" href="/themes/clientarea/QRuser/assets/css/app.min.css" />
        <link rel="stylesheet" type="text/css" href="/themes/clientarea/QRuser/assets/js/bootstrap-select/css/bootstrap-select.min.css" />
{if $CustomDepot.ClientareaGG}
        <link rel="stylesheet" type="text/css" href="/themes/clientarea/QRuser/assets/static/jconfirm/jquery-confirm.min.css" />
{else/}{/if}
{if($load_css=load_css('custom.css'))}
        <link rel="stylesheet" type="text/css" href="{$load_css}" />
{/if}
        <link rel="stylesheet" type="text/css" href="/themes/clientarea/QRuser/assets_custom/css/global.css" />
        <link rel="stylesheet" type="text/css" href="/themes/clientarea/QRuser/assets_custom/css/responsive.css" />
        <link rel="stylesheet" type="text/css" href="/themes/clientarea/QRuser/assets_custom/css/change.qr.css" />
        <link rel="stylesheet" type="text/css" href="/themes/clientarea/QRuser/assets_custom/css/element.qr.css" />
        <link rel="stylesheet" type="text/css" href="/themes/clientarea/QRuser/assets_custom/fonts/iconfont.css" />
        <link rel="stylesheet" type="text/css" href="/themes/clientarea/QRuser/assets/libs/toastr/build/toastr.min.css" />
{if $Night}
{else/}
{if $CustomDepot.round != '1'}{else/}
        <link rel="stylesheet" type="text/css" href="/themes/clientarea/QRuser/assets_custom/css/round.qr.css" />
{/if}
{/if}
{if $Night}
{else/}
{if $CustomDepot.Nitai != '1'}{else/}
        <link rel="stylesheet" type="text/css" href="/themes/clientarea/QRuser/assets_custom/css/Nitai.qr.css" />
{/if}
{/if}
{if $Night}
        <link rel="stylesheet" type="text/css" href="/themes/clientarea/QRuser/assets_custom/css/Dark-Theme.css" />
{else/}
{/if}
        <style type="text/css">
        {if $CustomDepot.MenuOpen != '1'}
        {else/}
        .vertical-collpsed .vertical-menu {
            position: fixed;
        }
        {/if}
{if $CustomDepot.Xuhua != '1'}
{else/}
        #page-topbar{
            background:none!important;
            box-shadow:none!important;
            -webkit-box-shadow:none!important;
            backdrop-filter: blur(5px)!important;
            background: rgba(248,248,251,0.5)!important;
        }
        #page-topbar:hover, #page-topbar:active{
{if $CustomDepot.LazCh != '1'}
{else/}
            transition: background-color {if $CustomDepot.LazChSe}{$CustomDepot.LazChSe}s{else/}0.5s{/if} ease-out;
            -ms-transition: background-color {if $CustomDepot.LazChSe}{$CustomDepot.LazChSe}s{else/}0.5s{/if} ease-out;
            -o-transition: background-color {if $CustomDepot.LazChSe}{$CustomDepot.LazChSe}s{else/}0.5s{/if} ease-out;
            -moz-transition: background-color {if $CustomDepot.LazChSe}{$CustomDepot.LazChSe}s{else/}0.5s{/if} ease-out;
            -webkit-transition: background-color {if $CustomDepot.LazChSe}{$CustomDepot.LazChSe}s{else/}0.5s{/if} ease-out;
{/if}
            background-color: {if $Night}#2e3044{else/}#fff{/if}!important;
            box-shadow: 8px 8px 20px 0 rgba(55,99,170,.1)!important;
        }
{/if}

{if $TplName != 'login' && $TplName != 'register' && $TplName != 'pwreset' && $TplName != 'bind' && $TplName != 'loginaccesstoken' }
{else/}
{if $CustomDepot.LoginCardXuhua != '1'}
{else/}
{if $CustomDepot.OnPhone != '1'}
{else/}
        @media screen and (max-width:768px) {
{/if}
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

{if $CustomDepot.OnPhone != '1'}
{else/}
        }
{/if}
{/if}
{/if}
{if $TplName != 'product' && $TplName != 'configureproduct' && $TplName != 'viewcart' }
        .text-white{
            color: #555!important;
        }
{else/}
        .txrhir{
            color: #555!important;
        }
{/if}
{if $CustomDepot.Topbarbackground != '1'}
{else/}
{if $CustomDepot.Topbarbackcolor}
        #page-topbar {
            background-color: {$CustomDepot.Topbarbackcolor};
        }
{else/}
        #page-topbar {
            background-color: #0064ff;
        }
{/if}
        .header-item, .d-lg-inline-block a,.header-item, .noti-icon i, .txrhir {
            color:#fff!important;
        }
{/if}
{if $TplName != 'login' && $TplName != 'register' && $TplName != 'pwreset' && $TplName != 'bind' && $TplName != 'loginaccesstoken' }
{else/}
{if ( $CustomDepot.LoginNo != '1' ) or ( $TplName != 'login' && $TplName != 'register' && $TplName != 'pwreset' && $TplName != 'bind' && $TplName != 'loginaccesstoken' )}
        @media (max-width: 500px) {
            .loginDiv {
                height: 700px;
            }
        }
{else/}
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
{if $TplName != 'login'}
{else/}
            bottom: 0;
{/if}
            margin: auto;
        }
{/if}
{/if}
        </style>
       
        
        <script type="text/javascript" src="/themes/clientarea/QRuser/assets/libs/jquery/jquery.min.js"></script>
        
{if $CustomDepot.ClientareaGG}
        <script type="text/javascript" src="/themes/clientarea/QRuser/assets/static/jconfirm/jquery-confirm.min.js"></script>
{else/}{/if}
        <script type="text/javascript" src="/themes/clientarea/QRuser/assets/libs/bootstrap/js/bootstrap.bundle.min.js"></script>
        <script type="text/javascript" src="/themes/clientarea/QRuser/assets/libs/metismenu/metisMenu.min.js"></script>
        <script type="text/javascript" src="/themes/clientarea/QRuser/assets/libs/simplebar/simplebar.min.js"></script>
        <script type="text/javascript" src="/themes/clientarea/QRuser/assets/libs/node-waves/waves.min.js"></script>
        <script type="text/javascript" src="/themes/clientarea/QRuser/assets/libs/error-all/solve-error.js"></script>
        <script type="text/javascript" src="/themes/clientarea/QRuser/assets_custom/js/throttle.js"></script>
        <script type="text/javascript" src="/themes/clientarea/QRuser/assets/libs/toastr/build/toastr.min.js"></script>
        <script type="text/javascript" src="/themes/clientarea/QRuser/assets/js/bootstrap-select/js/bootstrap-select.min.js"></script>