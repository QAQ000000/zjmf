@if(app(\App\Services\Security\AlternativeLoginPolicy::class)->enabled('client', 'email_code') || app(\App\Services\Security\AlternativeLoginPolicy::class)->enabled('client', 'passkey'))
<form onsubmit="return false" class="mt-3" data-testid="alternative-login">
    <div data-alternative-auth="login" hidden></div>
    @if(app(\App\Services\Security\AlternativeLoginPolicy::class)->enabled('client', 'email_code'))
        @include('theme::includes.verify', ['type' => 'allow_login_email_captcha', 'positon' => 'top', 'id' => 'email-code-login'])
    @endif
</form>
<script src="/alternative-auth.js?v={{ filemtime(public_path('alternative-auth.js')) }}" defer></script>
@endif
