@use('App\Services\Theme\ThemeOutput', 'Theme')
@extends($themeLayout ?? 'theme::layouts.fragment')
@section('content')

@if($ErrorMsg)
@include('theme::error.alert', ['value' => ($ErrorMsg ?? '')])
@endif
@if($SuccessMsg)
@include('theme::error.notifications', ['value' => ($SuccessMsg ?? '')])
@endif
<link rel="stylesheet" href="@themeAsset('assets_custom/login/css/user.css', '../')">
@if(($CustomDepot['tfs'] ?? null) != '1')
<script src="{{ \App\Services\Theme\BladeRenderer::versionedAssetUrl($themeAssetRoot, 'assets/js/public.js', '../') }}" type="text/javascript"></script>
@else
<script src="{{ \App\Services\Theme\BladeRenderer::versionedAssetUrl($themeAssetRoot, 'assets/js/publictfs.js', '../') }}" type="text/javascript"></script>
<script src="@themeAsset('assets/js/crypto-js.min.js', '../')" type="text/javascript"></script>
@endif
<script type="text/javascript">
var mk = '{!! Theme::jsFragment(($Setting['msfntk'] ?? null)) !!}';
</script>
@php
    $emailCodeLogin = app(\App\Services\Security\AlternativeLoginPolicy::class)->enabled('client', 'email_code');
    $passkeyLogin = app(\App\Services\Security\AlternativeLoginPolicy::class)->enabled('client', 'passkey');
    $emailPasswordLogin = !empty($Login['allow_login_email']) || !empty($Login['allow_id']);
    $allowId = ($Login['allow_id'] ?? null) == 1;
    $emailPlaceholder = ($Lang['please_enter_your'] ?? '')
        .(!empty($Login['allow_login_email']) ? ($Lang['mailbox'] ?? '').($allowId ? ($Lang['ors'] ?? '') : '') : '')
        .($allowId ? 'ID' : '');
@endphp
<style>
@media (max-width: 500px){
.page-content {
    padding-left: 0px;
    padding-right: 0px;
    padding-bottom: 0px;
}
}
.txrhir{
    color:#555!important;
}
.pep-ad-img-wrapper {
    box-sizing: border-box;
    display: block;
    position: relative;
    text-decoration: none;
    overflow: hidden;
    margin: 0px auto;
}
.pep-smart-recommend-img-card img {
    width: 100%;
    height: auto;
}
.right-bar{
    display: none !important;
}
@media (min-width: 769px) {
    .page-content:has(.qr-login-layout) {
        display: flex;
        flex-direction: column;
        justify-content: center;
        min-height: 100vh;
        min-height: 100dvh;
    }
}
@if(($Login['allow_login_phone'] ?? null)==0)
.ng-hide{
    display: block!important;
}
#email{
    display: block!important;
}
.checkboxDiv,.checkArea{
    display: none;
}
@else
@endif
#hwLoginDivId [hidden] { display: none !important; }
.email-code-row { display: flex; align-items: center; gap: 15px; }
.email-code-row .captcha { float: none; flex: 1; min-width: 0; width: auto; }
.email-code-row .input-group-append { flex: none; }
.email-code-row button { white-space: nowrap; width: auto; }
[data-passkey-login] i { color: #fff !important; }
.QRLoginSwitchDiv .intervalDiv{
    display: none;
}
@if($Night)
@else
@if(($CustomDepot['LoginBackground'] ?? null))
body{
    background: url({{ $CustomDepot['LoginBackground'] ?? '' }})no-repeat left top / 100% 1400px;
    background-size: cover;
    opacity:1;
    background-attachment: fixed;
}
@else
@endif
@if(($CustomDepot['PhoneBackground'] ?? null))
@media screen and (max-width:768px) {
    body{
        background: url({{ $CustomDepot['PhoneBackground'] ?? '' }})no-repeat left top / 100% 1400px;
        background-size: cover;
        opacity:1;
        background-attachment: fixed;
    }
}
@else
@endif
@endif
</style>
<div id="content">
    <div class="widthLimit ng-scope qr-login-layout">
        <div id="loginAdv" class="ng-scope">
            <div>
                <div class="pep-ad-img" data-mod-name="pep-ad-img">
                    <div>
                        <div class="pep-ad-img-wrapper">
                            <a class="pep-smart-recommend-img-card" href="">
                                <img class="portal-smart-recommends-card-title" src="@themeAsset($usesManualThemeMode && $isDark ? 'assets/images/loginleft-dark.png' : 'assets/images/loginleft.png', '../')" alt="">
                            </a>
                        </div>
                    </div>
                </div>
            </div>
        </div>
        <div class="loginDiv ng-scope">
@include('theme::partials.security.login-custom-content', ['content' => $Setting['login_header'] ?? ''])
            <div class="QRLoginSwitchDiv ng-scope">
@if(($Login['allow_login_phone'] ?? null)==1)
                <div class="accountLogin">
                    <div class="ng-binding selectedType">{{ $Lang['mobile_login'] ?? '' }}</div>
                </div>
@endif
                <div class="intervalDiv"></div>
@if($emailPasswordLogin || $emailCodeLogin)
                <div id="IAMLinkDiv" class="QRLogin">
                    <div class="ng-binding {{ (($Login['allow_login_phone'] ?? null)==0) ? ('selectedType') : '' }}"> {{ (($Login['allow_id'] ?? null)==1) ? (($Lang['id_login'] ?? null)) : '' }} {{ (($Login['allow_login_email'] ?? null) && ($Login['allow_id'] ?? null)==1) ? (' / ') : '' }} {{ (($Login['allow_login_email'] ?? null) || $emailCodeLogin) ? (($Lang['email_login'] ?? null)) : '' }}</div>
                </div>
@endif
            </div>
            <div id="hwLoginDivId" class="" data-testid="alternative-login">
@if($emailPasswordLogin || $emailCodeLogin)
                <div id="email" class="ng-hide {{ ((($Login['allow_login_phone'] ?? null)==0 && (($Login['allow_login_email'] ?? null) == 1  || ($Login['allow_id'] ?? null) == 1)) || ($Get['action'] ?? null)=="email") ? ('active') : '' }}" role="tabpanel"">
                    @if($emailPasswordLogin)
                    <form id="emailPasswordForm" method="post" action="/login?action=email" @if(($CustomDepot['tfs'] ?? null) != '1')@else
onsubmit="return encryptPass('emailPwdInp');" @endif>
                        @if(($CustomDepot['tfs'] ?? null) != '1')<input type="hidden" name="password_transport" value="plain">@endif
                        <div class="loginFormDiv">
                            <div class="inputField" style="position:relative">
                                <x-qruser.field class="iam-input-text ng-pristine ng-untouched ng-valid ng-valid-maxlength"
                                    id="emailInp" name="email" :value="$Post['email'] ?? ''"
                                    :placeholder="$emailPlaceholder" />
                            </div>
                            <div class="inputField pwdInputField">
                                <x-qruser.field type="password" class="iam-input-text ng-pristine ng-untouched ng-valid ng-valid-maxlength"
                                    id="emailPwdInp" name="password" :placeholder="$Lang['please_enter_password'] ?? ''" />
                            </div>
                        </div>
@include('theme::includes.verify', ['type' => 'allow_login_email_captcha', 'positon' => 'top'])
                        <div class="buttonAreaDiv">
                            <div id="buttonArea">
                                <div class="{{ (($CustomDepot['LoginBtn'] ?? null) != '1') ? ('zdbtn loginBtn') : ('zdbtn loginBtn loginBtnDisabled ng-hide') }}">
@if(($Login['second_verify_action_home_login'] ?? null)==1)
                                    <x-qruser.button :variant="false" class="ng-binding align-items-center" onclick="loginBefore('email');">{{ $Lang['sign_in'] ?? '' }}</x-qruser.button>
@else
                                    <x-qruser.button :variant="false" class="ng-binding align-items-center" type="submit">{{ $Lang['sign_in'] ?? '' }}</x-qruser.button>
@endif
                                </div>
                                <div class="{{ (($CustomDepot['LoginBtn'] ?? null) != '1') ? ('zdbt loginBtn loginBtnDisabled ng-hide') : ('zdbt loginBtn loginBtnDisabled') }}">
                                    <span class="ng-binding">{{ $Lang['sign_in'] ?? '' }}</span>
                                </div>
                            </div>
                        </div>
                    </form>
                    @endif
                    @if($emailCodeLogin)
                        @include('theme::partials.alternative-login')
                    @endif
                </div>
@endif
@if(($Login['allow_login_phone'] ?? null))
                <div id="phone">
                    <form method="post" action="/login?action=phone" @if(($CustomDepot['tfs'] ?? null) != '1')@else
onsubmit="return encryptPass('phonePwdInp');" @endif>
                        @if(($CustomDepot['tfs'] ?? null) != '1')<input type="hidden" name="password_transport" value="plain">@endif
                        <div class="loginFormDiv">
@if(($Login['allow_login_register_sms_global'] ?? null)==1)
                            <div class="guobie">
                                <select class="form-control iam-input-text select2 select2-hidden-accessible"
                                        data-select2-id="1" tabindex="-1" aria-hidden="true"
                                        name="phone_code" value="{{ $Post['phone_code'] ?? '' }}" id="phoneCodeSel">
@foreach(($SmsCountry ?? []) as $list)
                                    <option value="{{ $list['phone_code'] ?? '' }}" {{ (($list['phone_code'] ?? null)=="+86") ? ('selected ') : '' }}>
                                            {{ $list['link'] ?? '' }}                                            </option>
@endforeach
                                            </select>
                                            </div>
@endif
                                            <div class="inputField {{ (($Login['allow_login_register_sms_global'] ?? null)==1) ? ('gbjj') : '' }}">
                                        <x-qruser.field class="iam-input-text ng-pristine ng-untouched ng-valid ng-valid-maxlength"
                                            id="phoneInp" name="phone" :value="$Post['phone'] ?? ''"
                                            :placeholder="$Lang['please_enter_your_mobile_phone_number'] ?? ''" maxlength="255" autocomplete="off" />
                            </div>
                            <div class="inputField pwdInputField allow_login_phone_captcha">
                                <x-qruser.field type="password" class="iam-input-text ng-pristine ng-untouched ng-valid ng-valid-maxlength"
                                    id="phonePwdInp" name="password" :placeholder="$Lang['please_enter_password'] ?? ''" maxlength="128" autocomplete="new-password" />
                            </div>
                        </div>
@include('theme::includes.verify', ['type' => 'allow_login_phone_captcha', 'positon' => 'top'])
@include('theme::includes.verify', ['type' => 'allow_login_code_captcha', 'positon' => 'top'])
                        <div class="inputField pwdInputField zdjj allow_login_code_captcha">
                            <x-qruser.field class="iam-input-text ng-pristine ng-untouched ng-valid ng-valid-maxlength captcha"
                                id="phoneCodeInp" name="code" :value="$Post['code'] ?? ''" :placeholder="$Lang['please_enter_code'] ?? ''" />
                            <div class="input-group-append" style="height:46px;">
                                <x-qruser.button onclick="getCode(this,'login_send','allow_login_code_captcha')">{{ $Lang['get_code'] ?? '' }}</x-qruser.button>
                            </div>
                        </div>
                        <div class="buttonAreaDiv">
                            <div id="button">
                                <div class="{{ (($CustomDepot['LoginBtn'] ?? null) != '1') ? ('zdbtn loginBtn') : ('zdbtn loginBtn loginBtnDisabled ng-hide') }}">
@if(($Login['second_verify_action_home_login'] ?? null)==1)
                                    <x-qruser.button :variant="false" class="ng-binding align-items-center allow_login_phone_captcha" onclick="loginBefore('phone');">{{ $Lang['sign_in'] ?? '' }}</x-qruser.button>
                                    <x-qruser.button :variant="false" class="ng-binding align-items-center allow_login_code_captcha" type="submit">{{ $Lang['sign_in'] ?? '' }}</x-qruser.button>
@else
                                    <x-qruser.button :variant="false" class="ng-binding" type="submit">{{ $Lang['sign_in'] ?? '' }}</x-qruser.button>
@endif
                                </div>
                                <div class="{{ (($CustomDepot['LoginBtn'] ?? null) != '1') ? ('zdbt loginBtn loginBtnDisabled ng-hide') : ('zdbt loginBtn loginBtnDisabled') }}">
                                    <span class="ng-binding">{{ $Lang['sign_in'] ?? '' }}</span>
                                </div>
                            </div>
                        </div>
                    </form>
                </div>
@endif
                <div id="bottomBtns">
                    <div class="forgetPwdLink commonLinkDiv">
                        <span class="hwid-link hwid-link-primary">
                            <a href="register" class="hwid-text-container hwid-link-login">{{ $Lang['register_now'] ?? '' }}</a>
                        </span>
                    </div>
                    <div class="forgetPwdLink commonLinkDiv">
                        <a href="pwreset">
                            <span class="loginswap loginBottomColor ng-binding">{{ $Lang['forget_the_password'] ?? '' }}</span>
                        </a>
                    </div>
                    @if($emailCodeLogin && $emailPasswordLogin)
                    <div class="forgetPwdLink commonLinkDiv" id="emailCodeSwitch" hidden>
                        <span class="loginswap loginBottomColor ng-binding" role="button" tabindex="0" data-email-mode data-code-label="{{ $Lang['verification_code_login'] ?? '验证码登录' }}" data-password-label="{{ $Lang['password_login'] ?? '密码登录' }}">{{ $Lang['verification_code_login'] ?? '验证码登录' }} 》</span>
                    </div>
                    @endif
                    <div id="iamCheckArea" class="checkboxDiv checkArea ">
                        <span onclick="phoneCheck(this,'allow_login_phone_captcha')" class="ng-binding" @if(($Get['action'] ?? null)=="phone_code") style="display:none;" @endif>
                              {{ $Lang['verification_code_login'] ?? '' }} 》
                              </span>
                              <span onclick="phoneCheck(this,'allow_login_code_captcha')" class="ng-binding" @if(($Get['action'] ?? null)!="phone_code") style="display:none;" @endif>
                              {{ $Lang['password_login'] ?? '' }} 》
                              </span>
                        </div>
                    </div>
@if(!empty($Oauth) || $passkeyLogin)
                              <div class="otherLoginWays">
                            <div class="otherLoginTip">
                                <span class="ng-binding">{{ $Lang['use_other_login'] ?? '' }}</span>
                            </div>
                            <div class="mt-4 text-center">
                                <ul class="list-inline">
@if($passkeyLogin)
                                    <li class="list-inline-item" data-passkey-item hidden>
                                        <button type="button" class="social-list-item bg-primary text-white" data-passkey-login title="Passkey 登录" aria-label="Passkey 登录">
                                            <i class="bx bx-key font-size-18 text-white" aria-hidden="true"></i>
                                        </button>
                                    </li>
@endif
@foreach(($Oauth ?? []) as $list)
                                    <li class="list-inline-item">
                                        <a href="{{ Theme::url(($list['url'] ?? null), false) }}" class="social-list-item text-white" target="blank">
                                            {!! Theme::oauthIcon($list['img'] ?? '') !!}                                        </a>
                                    </li>
@endforeach
                                </ul>
                            </div>
                    </div>
@endif
                    @if($emailCodeLogin || $passkeyLogin)
                        <p role="alert" class="text-danger text-center mb-0" data-alternative-error hidden></p>
                        <script src="/alternative-auth.js?v={{ filemtime(public_path('alternative-auth.js')) }}" defer></script>
                        <script src="{{ \App\Services\Theme\BladeRenderer::versionedAssetUrl($themeAssetRoot, 'assets/js/login-alternative.js') }}" defer></script>
                    @endif
                </div>
            </div>
@include('theme::partials.security.login-custom-content', ['content' => $Setting['login_footer'] ?? ''])
        </div>
    </div>
@if($emailCodeLogin || $passkeyLogin)
@include('theme::partials.alternative-login-second')
@endif
@if(($Login['second_verify_action_home_login'] ?? null)==1)
    <div class="modal" id="secondVerifyModal" tabindex="-1" role="dialog" aria-labelledby="secondVerifyModal" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered" role="document">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title">{{ $Lang['secondary_verification'] ?? '' }}</h5>
                    <button type="button" class="close" data-dismiss="modal" aria-label="Close">
                        <span aria-hidden="true">&times;</span>
                    </button>
                </div>
                <div class="modal-body">
                    <form>
                        <input type="hidden" value="{{ $Token ?? '' }}" />
                        <input type="hidden" value="closed" name="action" />
                        <div class="form-group row mb-4">
                            <label class="col-sm-2 col-form-label text-right">{{ $Lang['verification_method'] ?? '' }}</label>
                            <div class="col-sm-6">
                                <select class="form-control" class="second_type" name="type" id="secondVerifyType">
                                </select>
                            </div>
                        </div>
                        <div class="form-group row mb-0">
                            <label class="col-sm-2 col-form-label text-right">{{ $Lang['verification_code'] ?? '' }}</label>
                            <div class="col-sm-7">
                                <div class="input-group">
                                    <input type="text" name="code" id="secondVerifyCode" class="iam-input-text ng-pristine ng-untouched ng-valid ng-valid-maxlength captcha" placeholder="{{ $Lang['please_enter_code'] ?? '' }}" />
                                    <div class="input-group-append" style="height:46px;" id="getCodeBox">
                                        <button class="btn btn-primary" type="button" onclick="getCode(this,'login/second_verify_send')" type="button">{{ $Lang['get_code'] ?? '' }}</button>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </form>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-outline-light" data-dismiss="modal">{{ $Lang['cancel'] ?? '' }}</button>
                    <button type="button" class="btn btn-primary mr-2" id="secondVerifySubmit" style="width: 10%;">{{ $Lang['determine'] ?? '' }}</button>
                </div>
            </div>
        </div>
    </div>
@endif
@if(($CustomDepot['LoginBtn'] ?? null) != '1')
@else
    <script src="@themeAsset('assets_custom/login/js/common.js', '../')" type="text/javascript"></script>
@endif
    <script src="{{ \App\Services\Theme\BladeRenderer::versionedAssetUrl($themeAssetRoot, 'assets_custom/login/js/key.js', '../') }}" type="text/javascript"></script>
    <script type="text/javascript">
@if(($Get['action'] ?? null)=="phone_code") 
        phoneCheck("","allow_login_phone_captcha")
@else{{ ' ' }}
        phoneCheck("","allow_login_code_captcha")
@endif
    </script>
@endsection
