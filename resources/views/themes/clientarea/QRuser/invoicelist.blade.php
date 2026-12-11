@use('Illuminate\Support\Js', 'Js')
@use('App\Services\Theme\ThemeOutput', 'Theme')
@extends($themeLayout ?? 'theme::layouts.fragment')
@section('content')
<!-- 发票查看 -->
<!-- select -->
<link rel="stylesheet"
href="@themeAsset('assets/libs/bootstrap-select/css/bootstrap-select.min.css')">
@unless($usesQruserShell ?? false)
<script src="@themeAsset('assets/libs/bootstrap-select/js/bootstrap-select.min.js')"></script>
@endunless
@include('theme::includes.paymodal')

@if(($themeQuery['action'] ?? null) == 'check')
@include('theme::partials.invoice.application-details')
@elseif(($themeQuery['action'] ?? null) == 'invoiceapply')

<!-- 开具发票 -->
@if(($themeQuery['type'] ?? null) == 'issue')
@include('theme::partials.invoice.issue-form')
<!-- 发票申请列表 -->
@else
@include('theme::partials.invoice.application-table')
@endif

<!-- 发票列表 -->
@else
@include('theme::partials.invoice.invoice-table')
@endif
@endsection
