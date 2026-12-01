@use('App\Services\Theme\ThemeOutput', 'Theme')

<div class="container-fluid p-0">
@if(($Setting['login_header'] ?? null))
<div class="text-center">{!! Theme::html($Setting['login_header'] ?? '') !!}</div>
@endif
<div class="row no-gutters">

<div class="col-xl-7 bglogo">
<div class="auth-full-bg pt-lg-5 p-4">
<div class="w-100">

@if(($Setting['custom_login_background_img'] ?? null))
<div class="bg-overlay" style="background: url({{ $Setting['custom_login_background_img'] ?? '' }}) center no-repeat !important; background-size:cover !important;"></div>
@else
<div class="bg-overlay"></div>
@endif
<div class="d-flex h-100 flex-column justify-content-center">
<div class="row justify-content-center">
<div class="col-lg-7">
<div class="text-center">
<div dir="ltr">
<div class="owl-carousel owl-theme auth-review-carousel"
 id="auth-review-carousel">
<div class="item">
<div class="py-3">
<h1 class="text-white text-left">
{{ $Setting['custom_login_background_char'] ?? '' }}</h1>
<p class="text-white-50 text-left">
{{ $Setting['custom_login_background_description'] ?? '' }}</p>
</div>

</div>
</div>
</div>
</div>
</div>
</div>
</div>
</div>
</div>
</div>
<!-- end col -->

<div class="col-xl-5">
<div class="auth-full-page-content p-md-5 p-4">
<div class="login_right mx-auto">
<div class="d-flex flex-column h-100">
<div class="my-auto">
<div  class="logo text-center" >
<a href="{{ Theme::url(($Setting['web_jump_url'] ?? null), false) }}"><img  src="{{ Theme::url(($Setting['web_logo'] ?? null), true) }}" alt="" class="cursor"></a>
</div>
<ul class="affs-nav nav nav-tabs nav-tabs-custom nav-justified" role="tablist">
@if(($Login['allow_login_email'] ?? null))
<li class="nav-item">
<a class="nav-link fs-14 bg-transparent {{ (($Get['action'] ?? null)=="email" || !($Get['action'] ?? null)) ? ('active') : '' }} " data-toggle="tab" href="#email" role="tab" aria-selected="true">{{ $Lang['email_login'] ?? '' }}</a>
</li>
@endif
@if(($Login['allow_login_email'] ?? null)==0 && ($Login['allow_id'] ?? null)==1)
<li class="nav-item">
<a class="nav-link fs-14 bg-transparent active" data-toggle="tab" href="#email" role="tab" aria-selected="false">{{ $Lang['id_login'] ?? '' }}</a>
</li>
@endif
@if(($Login['allow_login_phone'] ?? null)==1)
<li class="nav-item">
<a class="nav-link fs-14 bg-transparent {{ ((($Login['allow_login_phone'] ?? null)==1 && ($Login['allow_login_email'] ?? null) == 0  && ($Login['allow_id'] ?? null) == 0) || ($Get['action'] ?? null)=="phone" || ($Get['action'] ?? null)=="phone_code") ? ('active') : '' }}" data-toggle="tab" href="#phone" role="tab" aria-selected="false">{{ $Lang['mobile_login'] ?? '' }}</a>
</li>
@endif

</ul>

<div class="mt-4">
<div class="tab-content">
@if(($Login['allow_login_email'] ?? null) || ($Login['allow_id'] ?? null))
<div id="email" class="tab-pane  {{ (($Get['action'] ?? null)=="email" || !($Get['action'] ?? null)) ? ('active') : '' }}" role="tabpanel">
<form method="post" action="/loginAccessToken?action=email">
<input type="hidden" class="form-control" name="redirect_url" value="{{ $redirect_url ?? '' }}">
<div class="form-group">
<label for="username">{{ (($Login['allow_login_email'] ?? null)) ? (($Lang['mailbox'] ?? null)) : ('ID') }}</label>
<input type="text" class="form-control" id="emailInp" name="email" value="{{ $Post['email'] ?? '' }}" placeholder="{{ $Lang['please_enter_your'] ?? '' }}{{ (($Login['allow_login_email'] ?? null)) ? (($Lang['mailbox'] ?? null)) . ((($Login['allow_id'] ?? null)==1) ? (($Lang['ors'] ?? null)) : '') : '' }}{{ (($Login['allow_id'] ?? null)==1) ? ('ID') : '' }}">
</div>
<div class="form-group">
<div class="d-flex justify-content-between">
<label for="userpassword">{{ $Lang['password'] ?? '' }}</label>
</div>
<input type="password" class="form-control" id="emailPwdInp" name="password" placeholder="{{ $Lang['please_enter_password'] ?? '' }}">
</div>
@if(($Login['allow_login_email_captcha'] ?? null)==1 && ($Login['is_captcha'] ?? null)==1)
@include('theme::includes.verify', ['type' => 'allow_login_email_captcha', 'positon' => 'top'])
@endif

<div class="mt-3">
@if(($Login['second_verify_action_home_login'] ?? null)==1)
<!--二次登录验证-->
<button class="btn btn-primary py-2 fs-14 btn-block waves-effect waves-light  d-flex justify-content-center align-items-center"
type="button"  onclick="loginBefore('email');">{{ $Lang['sign_in'] ?? '' }}</button>
@else
<button class="btn btn-primary py-2 fs-14 btn-block waves-effect waves-light  d-flex justify-content-center align-items-center"
type="submit">{{ $Lang['sign_in'] ?? '' }}</button>
@endif
</div>
</form>
</div>
@endif
@if(($Login['allow_login_phone'] ?? null))
<div id="phone" class="tab-pane {{ ((($Login['allow_login_phone'] ?? null)==1 && ($Login['allow_login_email'] ?? null) == 0  && ($Login['allow_id'] ?? null) == 0) || ($Get['action'] ?? null)=="phone" || ($Get['action'] ?? null)=="phone_code") ? ('active') : '' }}" role="tabpanel">
<form method="post" action="/loginAccessToken?action=phone" >
<input type="hidden" class="form-control" name="redirect_url" value="{{ $redirect_url ?? '' }}">
<div class="form-group">
<label for="username">{{ $Lang['phone_number'] ?? '' }}</label>
<div class="input-group">
@if(($Login['allow_login_register_sms_global'] ?? null)==1)
<div class="input-group-prepend">
<select class="form-control select2 select2-hidden-accessible"
data-select2-id="1" tabindex="-1" aria-hidden="true"
name="phone_code"  value="{{ $Post['phone_code'] ?? '' }}"  id="phoneCodeSel">
@foreach(($SmsCountry ?? []) as $list)
<option value="{{ $list['phone_code'] ?? '' }}" {{ (($list['phone_code'] ?? null)=="+86") ? ('selected ') : '' }}>
{{ $list['link'] ?? '' }}</option>
@endforeach
</select>
</div>
@endif
<input type="text" class="form-control" id="phoneInp" name="phone"  value="{{ $Post['phone'] ?? '' }}"  placeholder="{{ $Lang['please_enter_your_mobile_phone_number'] ?? '' }}">
</div>
</div>
<div class="form-group allow_login_phone_captcha">
<div class="d-flex justify-content-between">
<label for="userpassword">{{ $Lang['password'] ?? '' }}</label>
</div>
<input type="password" class="form-control" id="phonePwdInp" name="password" placeholder="{{ $Lang['please_enter_password'] ?? '' }}">
</div>
@if(($Login['allow_login_phone_captcha'] ?? null)==1 && ($Login['is_captcha'] ?? null)==1)
@include('theme::includes.verify', ['type' => 'allow_login_phone_captcha', 'positon' => 'top'])
@endif
@if(($Login['allow_login_code_captcha'] ?? null)==1 && ($Login['is_captcha'] ?? null)==1)
@include('theme::includes.verify', ['type' => 'allow_login_code_captcha', 'positon' => 'top'])
@endif

<div class="form-group allow_login_code_captcha">
<label for="code">{{ $Lang['verification_code'] ?? '' }}</label>
<div class="input-group">
<input type="text" class="form-control" id="phoneCodeInp" name="code"  value="{{ $Post['code'] ?? '' }}" placeholder="{{ $Lang['please_enter_code'] ?? '' }}">
<div class="input-group-append"  style="height:46px;">
<button class="btn btn-primary" type="button" style="line-height:33px;"  onclick="getCode(this,'login_send','allow_login_code_captcha')">{{ $Lang['get_code'] ?? '' }}</button>
</div>
</div>
</div>



<div class="d-flex justify-content-between align-items-center">
<div onclick="phoneCheckToken(this,'allow_login_phone_captcha')" class="text-primary mr-0 pointer" @if(($Get['action'] ?? null)=="phone_code") style="display:none;" @endif>
{{ $Lang['verification_code_login'] ?? '' }}</div>
<div onclick="phoneCheckToken(this,'allow_login_code_captcha')" class="text-primary mr-0 pointer" @if(($Get['action'] ?? null)!="phone_code") style="display:none;" @endif>
{{ $Lang['password_login'] ?? '' }}</div>
</div>
<div class="mt-3">
@if(($Login['second_verify_action_home_login'] ?? null)==1)
<!--二次登录验证-->
<button class="btn btn-primary py-2 fs-14 btn-block waves-effect waves-light  justify-content-center align-items-center allow_login_phone_captcha" type="button"  onclick="loginBefore('phone');">{{ $Lang['sign_in'] ?? '' }}</button>
<button class="btn btn-primary py-2 fs-14 btn-block waves-effect waves-light  justify-content-center align-items-center allow_login_code_captcha" type="submit">{{ $Lang['sign_in'] ?? '' }}</button>
@else
<button class="btn btn-primary py-2 fs-14 btn-block waves-effect waves-light  justify-content-center align-items-center"
type="submit">{{ $Lang['sign_in'] ?? '' }}</button>
@endif
</div>
</form>
</div>
@endif
</div>
</div>

@if($Oauth)
<div class="mt-4 text-center">
<h5 class="font-size-14 mb-3">{{ $Lang['use_other_login'] ?? '' }}</h5>

<ul class="list-inline">
@foreach(($Oauth ?? []) as $list)
<li class="list-inline-item">
<a href="{{ Theme::url(($list['url'] ?? null), false) }}" class="social-list-item text-white" target="blank">
{!! Theme::oauthIcon($list['img'] ?? '') !!}</a>
</li>
@endforeach
</ul>
</div>
@endif

</div>

</div>


</div>
</div>
</div>
<!-- end col -->
</div>

@if(($Setting['login_footer'] ?? null))
<div class="text-center">{!! Theme::html($Setting['login_footer'] ?? '') !!}</div>
@endif
<!-- end row -->
</div>
<!-- end container-fluid -->
