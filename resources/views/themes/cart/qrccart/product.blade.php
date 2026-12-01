@extends($themeLayout ?? 'theme::layouts.fragment')
@section('content')
@include('cartTheme::topbar-categories')
@include('cartTheme::partials.catalog.products')
@include('cartTheme::partials.page-script', ['cartScript' => 'catalog'])
@endsection
