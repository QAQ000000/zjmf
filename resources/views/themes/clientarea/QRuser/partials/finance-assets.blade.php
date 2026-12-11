@use('App\Services\Theme\BladeRenderer')

<link rel="stylesheet" href="{{ BladeRenderer::versionedAssetUrl($themeAssetRoot, 'assets_custom/css/theme-finance.css') }}">
@if($financeSort ?? false)
<script defer src="{{ BladeRenderer::versionedAssetUrl($themeAssetRoot, 'assets/js/qruser-finance-sort.js') }}"></script>
@endif
