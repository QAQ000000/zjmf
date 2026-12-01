@use('Illuminate\Support\Js', 'Js')
@use('App\Services\Theme\ThemeOutput', 'Theme')
@extends($themeLayout ?? 'theme::layouts.fragment')
@section('content')
@include('theme::partials.verified.instructions')
@include('theme::partials.verified.styles')

<!-- 图片上传 -->
<script src="@themeAsset('assets/libs/dropzone/min/dropzone.min.js')"></script>
<!--二维码-->
<script type="text/javascript" src="@themeAsset('assets/libs/qrcode/jquery.qrcode.min.js')"></script>
<!-- 增加支付 -->
@include('theme::partials.page-script', ['qrScript' => 'qruser-verified-billing'])
<script src="@themeAsset('assets/js/billing.js')"></script>
@include('theme::includes.paymodal')

<!-- 开始认证页面 新增 20210419 已提交资料-->
@if(($Verified['certifi_message']['status'] ?? null) == '4' && ($Verified['plugin'] ?? null) != 'artificial')
@include('theme::partials.verified.pending-payment')
@elseif(($themeQuery['action'] ?? null) == 'personal' && ($themeQuery['step'] ?? null) == 'info')
@include('theme::partials.verified.personal-form')
@elseif(($themeQuery['action'] ?? null) == 'enterprises' && ($themeQuery['step'] ?? null) == 'info')
@include('theme::partials.verified.company-form')
@else

@include('theme::partials.verified.status')
@endif
@include('theme::partials.verified.scan-modal')
<script type="text/javascript" src="@themeAsset('assets/js/verified.js')"></script>

@endsection
