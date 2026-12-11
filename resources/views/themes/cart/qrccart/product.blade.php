@extends($themeLayout ?? 'theme::layouts.fragment')
@section('content')
<div class="qr-cart-catalog">
@include('cartTheme::topbar-categories')
@include('cartTheme::partials.colors')
@if(!empty($ErrorMsg))
<x-qruser.alert variant="danger">{{ $ErrorMsg }}</x-qruser.alert>
@endif
@include('cartTheme::partials.catalog.products')
</div>
@include('cartTheme::partials.page-script', ['cartScript' => 'catalog'])
@endsection
