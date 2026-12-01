@use('Illuminate\Support\Js', 'Js')
@use('App\Services\Theme\ThemeOutput', 'Theme')
@extends($themeLayout ?? 'theme::layouts.fragment')
@section('content')
<!-- 创建编辑 -->

@if(($themeQuery['action'] ?? null) == 'add' || ($themeQuery['action'] ?? null) == 'edit')
@include('theme::partials.invoice.address-form')
@else
@include('theme::partials.invoice.address-table')
@endif
@endsection
