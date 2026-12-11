@extends($themeLayout ?? 'theme::layouts.fragment')
@section('content')
@if(!empty($ErrorMsg) && empty($CartConfig['product']))
<x-qruser.alert variant="danger">{{ $ErrorMsg }}</x-qruser.alert>
@else
<link href="@themeAsset('assets/css/configureproduct.css', '../')" rel="stylesheet">
@include('cartTheme::partials.colors')
@if(isset($Get['i']))
<form id="addCartForm" method="post" class="needs-validation configoption_form qr-cart-configure" novalidate
action="?action=configureproduct&pid={{ $CartConfig['product']['id'] ?? '' }}&pos[]={{ $themeQuery['i'] ?? '' }}">
<input type="hidden" name="i" value="{{ $themeQuery['i'] ?? '' }}" />
@else
<form id="addCartForm" method="post" class="needs-validation configoption_form qr-cart-configure" novalidate
action="?action=configureproduct&pid={{ $CartConfig['product']['id'] ?? '' }}@if(($Get['site'] ?? null))&site={{ $Get['site'] ?? '' }}@endif">
@endif
<div class="row">
<div class="col-xl-8">
@include('cartTheme::partials.configure.heading')
<x-qruser.card class="qr-cart-options">
<div class="card-body">
@include('cartTheme::partials.configure.product-fields')
@include('cartTheme::partials.configure.options')
@include('cartTheme::partials.configure.custom-fields')
@include('cartTheme::partials.configure.billing-and-login')
</div>
</x-qruser.card>
</div>
@include('cartTheme::partials.configure.summary')
</div>
</form>
@include('cartTheme::partials.configure.assets')
@include('cartTheme::partials.page-script', [
    'cartScript' => 'configure',
    'cartConfig' => [
        'passwordRules' => $CartConfig['product']['password']['rule'] ?? null,
        'showPassword' => $CartConfig['product']['password']['show'] ?? null,
        'links' => $CartConfig['links'] ?? null,
        'orderForm' => (string) ($order_frm_tpl ?? ''),
        'templateType' => (string) ($tpl_type ?? ''),
    ],
])
<script src="@themeAsset('assets/legacy-default/js/configureproduct.js')"></script>
@include('cartTheme::partials.page-script', ['cartScript' => 'ranges'])
@endif
@endsection
