@use('App\Services\Theme\BladeRenderer')
@use('Illuminate\Support\Js')

@php
    $cartScriptUrl = BladeRenderer::assetUrl($themeAssetRoot, 'assets/js/qrccart-'.$cartScript.'.js');
    $cartScriptFile = public_path(ltrim($cartScriptUrl, '/'));
    $cartScriptVersion = is_file($cartScriptFile) ? substr(hash_file('sha256', $cartScriptFile), 0, 12) : '';
@endphp
@if(isset($cartConfig))
    <script type="application/json" data-qrccart-config="{{ $cartScript }}">{!! Js::encode($cartConfig) !!}</script>
@endif
<script src="{{ $cartScriptUrl }}?v={{ $cartScriptVersion }}"></script>
