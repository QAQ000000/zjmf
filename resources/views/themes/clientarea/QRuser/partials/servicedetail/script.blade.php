@use('App\Services\Theme\BladeRenderer')

@php
    $url = BladeRenderer::assetUrl($themeAssetRoot, 'assets/js/service-detail-'.$script.'.js');
    $file = public_path(ltrim($url, '/'));
    $fingerprint = is_file($file) ? substr(hash_file('sha256', $file), 0, 12) : '';
@endphp

<script src="{{ $url }}?v={{ $fingerprint }}" @isset($detailScriptConfig) data-service-detail="{{ \Illuminate\Support\Js::encode($detailScriptConfig) }}" @endisset @if($showIps ?? false) data-show-ips @endif></script>
