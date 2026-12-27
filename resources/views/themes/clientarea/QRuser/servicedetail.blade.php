@extends($themeLayout ?? 'theme::layouts.fragment')
@section('content')
@include('theme::partials.servicedetail.config')
@include('theme::partials.servicedetail.support-notices')
<style>
    .error-tip{
        color: #f46a6a;
        margin: 0;
        padding: 0;
        line-height: 36px;
        margin-left:13rem;
        display: none;
    }
    .ml-8{
        margin-left:8.3rem
    }
    .contract_mc{
        width: 100%;
        height: 100%;
        position: fixed;
        right: 0px;
        top: 0px;
        background: #000;
        z-index: 999999;
        opacity: 0.4;
    }
    .pt-9{
        padding-top:9px;
    }
    .must-reinstall-check:before{
        content: '*';
        color: red;
    }
    .d-flex-cl{
        flex-direction: column;
    }
    .d-flex-cl .reinstallAgreeCheckbox{
        color: #ff0000;
    }
</style>
<script src="@themeAsset('assets/legacy-default/libs/moment/moment.js')"></script>
<script src="@themeAsset('assets/legacy-default/libs/clipboard/clipboard.min.js')"></script>
<!-- select -->
<link rel="stylesheet" href="@themeAsset('assets/legacy-default/libs/bootstrap-select/css/bootstrap-select.min.css')">
@unless($usesQruserShell ?? false)
<script src="@themeAsset('assets/legacy-default/libs/bootstrap-select/js/bootstrap-select.min.js')"></script>
@endunless
<script src="@themeAsset('assets/legacy-default/js/public.js')"></script>
<script src="@themeAsset('assets/legacy-default/libs/echarts/echarts.min.js')"></script>
@if(($Detail['host_data']['type'] ?? null) == "hostingaccount")
    @include('theme::servicedetail.hosting')
@elseif(($Detail['host_data']['type'] ?? null) == "server")
    @include('theme::servicedetail.dedicated')
@elseif(($Detail['host_data']['type'] ?? null) == "cloud")
    @include('theme::servicedetail.cloud')
@elseif(($Detail['host_data']['type'] ?? null) == "dcimcloud")
    @include('theme::servicedetail.zjmfcloud')
@elseif(($Detail['host_data']['type'] ?? null) == "dcim")
    @include('theme::servicedetail.zjmfdcim')
@elseif(($Detail['host_data']['type'] ?? null) == "software")
    @include('theme::servicedetail.software')
@elseif(($Detail['host_data']['type'] ?? null) == "cdn")
    @include('theme::servicedetail.cdn')
@elseif(($Detail['host_data']['type'] ?? null) == "other")
    @include('theme::servicedetail.general')
@elseif(($Detail['host_data']['type'] ?? null) == "ssl")
    @include('theme::servicedetail.ssl')
@endif

@if(!empty($ErrorMsg))
    @include('theme::error.alert', ['value' => ($ErrorMsg ?? '')])
@endif
@include('theme::includes.modal')
@include('theme::servicedetail.upgrade')
@include('theme::servicedetail.upgrade-configoptions')
@include('theme::partials.servicedetail.contract-notice')
@include('theme::partials.servicedetail.remark-modal')
@include('theme::partials.servicedetail.reset-password-modal')
@include('theme::partials.servicedetail.reinstall-modal')
<!-- 升降级商品 -->
<div id="upgradeProductDiv"></div>
<div id="upgradeConfigDiv"></div>
<div id="orderFlowDiv"></div>
<div id="renewDiv"></div>
@include('theme::partials.page-script', ['qrScript' => 'qruser-renew-promo'])

@include('theme::partials.servicedetail.script', ['script' => 'shell'])
<script src="{{ \App\Services\Theme\BladeRenderer::versionedAssetUrl($themeAssetRoot, 'assets/legacy-default/js/servicedetail.js') }}"></script>
@endsection
