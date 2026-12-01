@use('App\Services\Theme\ThemeOutput', 'Theme')
@extends($themeLayout ?? 'theme::layouts.fragment')
@section('content')
@if($ErrorMsg)
@include('theme::error.alert', ['value' => ($ErrorMsg ?? '')])
@endif

@if($SuccessMsg)
@include('theme::error.notifications', ['value' => ($SuccessMsg ?? '')])
@endif


<script src="{{ \App\Services\Theme\BladeRenderer::versionedAssetUrl($themeAssetRoot, 'assets/js/public.js') }}" type="text/javascript"></script>

@include('theme::partials.security.access-login-styles')

<script type="text/javascript">
var mk = '{!! Theme::jsFragment(($Setting['msfntk'] ?? null)) !!}';
</script>
@include('theme::partials.security.access-login-forms')
@if(($Login['second_verify_action_home_login'] ?? null) == 1)
    @include('theme::partials.security.access-login-verify')
@endif
@include('theme::partials.page-script', ['qrScript' => 'qruser-access-login', 'qrScriptConfig' => [
    'phoneCode' => ($Get['action'] ?? null) === 'phone_code',
]])

@endsection
