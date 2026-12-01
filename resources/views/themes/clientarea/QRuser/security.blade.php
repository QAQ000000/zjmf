@use('App\Services\Theme\ThemeOutput', 'Theme')
@extends($themeLayout ?? 'theme::layouts.fragment')
@section('content')
@include('theme::includes.modal')
<script src="@themeAsset('assets/js/public.js')"></script>
@include('theme::partials.security.styles')
@include('theme::partials.security.settings')
@include('theme::partials.security.password-modal')
@include('theme::partials.security.phone-modals')
@include('theme::partials.security.sms-reminder-modals')
@include('theme::partials.security.email-modals')
@include('theme::partials.security.email-reminder-modals')
@include('theme::partials.security.second-verification-modal')
@include('theme::partials.security.api-credential-modal')
@include('theme::partials.security.community-modal')
<script src="@themeAsset('assets/js/security.js')"></script>
@endsection
