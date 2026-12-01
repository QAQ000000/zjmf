@use('App\Services\Theme\ThemeOutput', 'Theme')
@extends($themeLayout ?? 'theme::layouts.fragment')
@section('content')
@if(($themeQuery['action'] ?? null) == 'add' || ($themeQuery['action'] ?? null) == 'edit')
@include('theme::partials.invoice.company-form')
@else
@include('theme::partials.invoice.company-table')
@endif
@endsection
