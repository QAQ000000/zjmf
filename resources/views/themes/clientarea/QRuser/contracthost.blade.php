@use('Illuminate\Support\Js', 'Js')
@use('App\Services\Theme\ThemeOutput', 'Theme')
@extends($themeLayout ?? 'theme::layouts.fragment')
@section('content')
<script type="text/javascript" src="@themeAsset('assets/js/jSignature.js')"></script>
<script src="@themeAsset('assets/libs/moment/moment.js')"></script>
@include('theme::partials.contract.contracthost-styles')

@include('theme::partials.contract.contracthost-table')
@include('theme::partials.contract.contracthost-attachments')
@include('theme::partials.contract.contracthost-signing')
@include('theme::partials.contract.contracthost-signature')
@include('theme::partials.page-script', ['qrScript' => 'qruser-contract-host', 'qrScriptConfig' => [
    'keywords' => (is_scalar($themeQuery['keywords'] ?? null) ? (string) ($themeQuery['keywords']) : ''),
    'page' => (is_scalar($themeQuery['page'] ?? null) ? (string) ($themeQuery['page']) : ''),
    'limit' => (is_scalar($themeQuery['limit'] ?? null) ? (string) ($themeQuery['limit']) : ''),
]])
@endsection
