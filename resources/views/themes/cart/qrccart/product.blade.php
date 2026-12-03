@extends($themeLayout ?? 'theme::layouts.fragment')
@section('content')
@include('cartTheme::topbar-categories')
@if(!empty($ErrorMsg))
<div class="alert alert-danger" role="alert">{{ $ErrorMsg }}</div>
@endif
@include('cartTheme::partials.catalog.products')
@include('cartTheme::partials.page-script', ['cartScript' => 'catalog'])
@endsection
