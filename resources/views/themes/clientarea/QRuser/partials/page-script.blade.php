@use('App\Services\Theme\BladeRenderer')
@use('Illuminate\Support\Js')

@php
    $scriptUrl = BladeRenderer::assetUrl($themeAssetRoot, 'assets/js/'.$qrScript.'.js');
    $scriptFile = public_path(ltrim($scriptUrl, '/'));
    $scriptVersion = is_file($scriptFile) ? substr(hash_file('sha256', $scriptFile), 0, 12) : '';
@endphp
@if(isset($qrScriptConfig))
<script type="application/json" data-qruser-config="{{ $qrScript }}">{!! Js::encode($qrScriptConfig) !!}</script>
@endif
<script src="{{ $scriptUrl }}?v={{ $scriptVersion }}"></script>
