@use('App\Services\Theme\ThemeOutput', 'Theme')
@extends($themeLayout ?? 'theme::layouts.fragment')
@section('content')
@include('theme::includes.modal')
<script src="{{ \App\Services\Theme\BladeRenderer::versionedAssetUrl($themeAssetRoot, 'assets/js/public.js') }}"></script>
@include('theme::partials.security.styles')
@include('theme::partials.security.settings')
@include('theme::partials.security.bot-bindings')
@if((int) request()->attributes->get('contactid', 0) === 0)
<div class="card card-body mb-3" data-alternative-auth="manage" data-testid="passkey-management" hidden></div>
<script src="/alternative-auth.js?v={{ filemtime(public_path('alternative-auth.js')) }}" defer></script>
@endif
@include('theme::partials.security.password-modal')
@include('theme::partials.security.phone-modals')
@include('theme::partials.security.sms-reminder-modals')
@include('theme::partials.security.email-modals')
@include('theme::partials.security.email-reminder-modals')
@include('theme::partials.security.second-verification-modal')
@include('theme::partials.security.api-credential-modal')
<script src="{{ \App\Services\Theme\BladeRenderer::versionedAssetUrl($themeAssetRoot, 'assets/js/security.js') }}"></script>
@endsection
