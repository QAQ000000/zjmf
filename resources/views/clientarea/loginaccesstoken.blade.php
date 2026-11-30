<?php echo \App\Services\Theme\BladeRenderer::GENERATED_PREFIX; ?>
<?php if ($themeAutoInclude ?? false) include \App\Services\Theme\BladeRenderer::compiledLayout('clientarea.header'); ?>
@if($ErrorMsg)
@php($themeIncludeAttrs = \App\Services\Theme\BladeRenderer::includeAttributes(array (
  'value' => '$ErrorMsg',
), get_defined_vars()))@php(ob_start())@include('clientarea.error.alert', ['themeAutoInclude' => false, '__includeAttrs' => $themeIncludeAttrs] + $themeIncludeAttrs)<?= \App\Services\Theme\BladeRenderer::replaceIncludeAttributes(ob_get_clean(), $themeIncludeAttrs) ?>
@endif

@if($SuccessMsg)
@php($themeIncludeAttrs = \App\Services\Theme\BladeRenderer::includeAttributes(array (
  'value' => '$SuccessMsg',
), get_defined_vars()))@php(ob_start())@include('clientarea.error.notifications', ['themeAutoInclude' => false, '__includeAttrs' => $themeIncludeAttrs] + $themeIncludeAttrs)<?= \App\Services\Theme\BladeRenderer::replaceIncludeAttributes(ob_get_clean(), $themeIncludeAttrs) ?>
@endif


<script src="@themeAsset('assets/js/public.js')" type="text/javascript"></script>

<style>
.list-inline-item .icon {
width: 2rem;
height: 2rem;
}
.social-list-item {
border: none;
}
.input-group-prepend {
width: 100px;
}
.allow_login_code_captcha{display:none;}
.auth-full-bg .bg-overlay {
background: url(@themeAsset('assets_custom/img/new-background.jpg'))no-repeat left top / 100% 1400px;
background-size: cover;
opacity:1;
}
.form-control,.input-group-append{
height: 46px;
}
</style>
<script type="text/javascript">
var mk = '{!! \think\View::scriptString((($Setting['msfntk'] ?? null) ?? null)) !!}';
</script>
<div class="container-fluid p-0">
@if(($Setting['login_header'] ?? null))
<div class="text-center">{{ \App\Services\Theme\BladeRenderer::text((($Setting['login_header'] ?? null) ?? null)) }}</div>
@endif
<div class="row no-gutters">

<div class="col-xl-7 bglogo">
<div class="auth-full-bg pt-lg-5 p-4">
<div class="w-100">

@if(($Setting['custom_login_background_img'] ?? null))
<div class="bg-overlay" style="background: url({{ \App\Services\Theme\BladeRenderer::text((($Setting['custom_login_background_img'] ?? null) ?? null)) }}) center no-repeat !important; background-size:cover !important;"></div>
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
{{ \App\Services\Theme\BladeRenderer::text((($Setting['custom_login_background_char'] ?? null) ?? null)) }}</h1>
<p class="text-white-50 text-left">
{{ \App\Services\Theme\BladeRenderer::text((($Setting['custom_login_background_description'] ?? null) ?? null)) }}</p>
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
<a href="{{ \App\Services\Theme\BladeRenderer::text(\think\View::safeUrl((($Setting['web_jump_url'] ?? null) ?? null), false)) }}"><img  src="{{ \App\Services\Theme\BladeRenderer::text(\think\View::safeUrl((($Setting['web_logo'] ?? null) ?? null), true)) }}" alt="" class="cursor"></a>
</div>
<ul class="affs-nav nav nav-tabs nav-tabs-custom nav-justified" role="tablist">
@if(($Login['allow_login_email'] ?? null))
<li class="nav-item">
<a class="nav-link fs-14 bg-transparent @if(($Get['action'] ?? null)=="email" || !($Get['action'] ?? null))active<?php ?>@endif " data-toggle="tab" href="#email" role="tab" aria-selected="true">{{ \App\Services\Theme\BladeRenderer::text((($Lang['email_login'] ?? null) ?? null)) }}</a>
</li>
@endif
@if(($Login['allow_login_email'] ?? null)==0 && ($Login['allow_id'] ?? null)==1)
<li class="nav-item">
<a class="nav-link fs-14 bg-transparent active" data-toggle="tab" href="#email" role="tab" aria-selected="false">{{ \App\Services\Theme\BladeRenderer::text((($Lang['id_login'] ?? null) ?? null)) }}</a>
</li>
@endif
@if(($Login['allow_login_phone'] ?? null)==1)
<li class="nav-item">
<a class="nav-link fs-14 bg-transparent @if((($Login['allow_login_phone'] ?? null)==1 && ($Login['allow_login_email'] ?? null) == 0  && ($Login['allow_id'] ?? null) == 0) || ($Get['action'] ?? null)=="phone" || ($Get['action'] ?? null)=="phone_code")active<?php ?>@endif" data-toggle="tab" href="#phone" role="tab" aria-selected="false">{{ \App\Services\Theme\BladeRenderer::text((($Lang['mobile_login'] ?? null) ?? null)) }}</a>
</li>
@endif

</ul>

<div class="mt-4">
<div class="tab-content">
@if(($Login['allow_login_email'] ?? null) || ($Login['allow_id'] ?? null))
<div id="email" class="tab-pane  @if(($Get['action'] ?? null)=="email" || !($Get['action'] ?? null))active<?php ?>@endif" role="tabpanel">
<form method="post" action="/loginAccessToken?action=email">
<input type="hidden" class="form-control" name="redirect_url" value="{{ \App\Services\Theme\BladeRenderer::text(($redirect_url ?? null)) }}">
<div class="form-group">
<label for="username">@if(($Login['allow_login_email'] ?? null)){{ \App\Services\Theme\BladeRenderer::text((($Lang['mailbox'] ?? null) ?? null)) }}@else<?php ?>ID<?php ?>@endif</label>
<input type="text" class="form-control" id="emailInp" name="email" value="{{ \App\Services\Theme\BladeRenderer::text((($Post['email'] ?? null) ?? null)) }}" placeholder="{{ \App\Services\Theme\BladeRenderer::text((($Lang['please_enter_your'] ?? null) ?? null)) }}@if(($Login['allow_login_email'] ?? null)){{ \App\Services\Theme\BladeRenderer::text((($Lang['mailbox'] ?? null) ?? null)) }}@if(($Login['allow_id'] ?? null)==1){{ \App\Services\Theme\BladeRenderer::text((($Lang['ors'] ?? null) ?? null)) }}@endif<?php ?>@endif<?php ?>@if(($Login['allow_id'] ?? null)==1)ID<?php ?>@endif">
</div>
<div class="form-group">
<div class="d-flex justify-content-between">
<label for="userpassword">{{ \App\Services\Theme\BladeRenderer::text((($Lang['password'] ?? null) ?? null)) }}</label>
</div>
<input type="password" class="form-control" id="emailPwdInp" name="password" placeholder="{{ \App\Services\Theme\BladeRenderer::text((($Lang['please_enter_password'] ?? null) ?? null)) }}">
</div>
@if(($Login['allow_login_email_captcha'] ?? null)==1 && ($Login['is_captcha'] ?? null)==1)
@php($themeIncludeAttrs = \App\Services\Theme\BladeRenderer::includeAttributes(array (
  'type' => 'allow_login_email_captcha',
  'positon' => 'top',
), get_defined_vars()))@php(ob_start())@include('clientarea.includes.verify', ['themeAutoInclude' => false, '__includeAttrs' => $themeIncludeAttrs] + $themeIncludeAttrs)<?= \App\Services\Theme\BladeRenderer::replaceIncludeAttributes(ob_get_clean(), $themeIncludeAttrs) ?>
@endif

<div class="mt-3">
@if(($Login['second_verify_action_home_login'] ?? null)==1)
<!--二次登录验证-->
<button class="btn btn-primary py-2 fs-14 btn-block waves-effect waves-light  d-flex justify-content-center align-items-center"
type="button"  onclick="loginBefore('email');">{{ \App\Services\Theme\BladeRenderer::text((($Lang['sign_in'] ?? null) ?? null)) }}</button>
@else
<button class="btn btn-primary py-2 fs-14 btn-block waves-effect waves-light  d-flex justify-content-center align-items-center"
type="submit">{{ \App\Services\Theme\BladeRenderer::text((($Lang['sign_in'] ?? null) ?? null)) }}</button>
@endif
</div>
</form>
</div>
@endif
@if(($Login['allow_login_phone'] ?? null))
<div id="phone" class="tab-pane @if((($Login['allow_login_phone'] ?? null)==1 && ($Login['allow_login_email'] ?? null) == 0  && ($Login['allow_id'] ?? null) == 0) || ($Get['action'] ?? null)=="phone" || ($Get['action'] ?? null)=="phone_code")active<?php ?>@endif" role="tabpanel">
<form method="post" action="/loginAccessToken?action=phone" >
<input type="hidden" class="form-control" name="redirect_url" value="{{ \App\Services\Theme\BladeRenderer::text(($redirect_url ?? null)) }}">
<div class="form-group">
<label for="username">{{ \App\Services\Theme\BladeRenderer::text((($Lang['phone_number'] ?? null) ?? null)) }}</label>
<div class="input-group">
@if(($Login['allow_login_register_sms_global'] ?? null)==1)
<div class="input-group-prepend">
<select class="form-control select2 select2-hidden-accessible"
data-select2-id="1" tabindex="-1" aria-hidden="true"
name="phone_code"  value="{{ \App\Services\Theme\BladeRenderer::text((($Post['phone_code'] ?? null) ?? null)) }}"  id="phoneCodeSel">
@foreach(($SmsCountry ?? []) as $list)
<option value="{{ \App\Services\Theme\BladeRenderer::text((($list['phone_code'] ?? null) ?? null)) }}" @if(($list['phone_code'] ?? null)=="+86")selected @endif>
{{ \App\Services\Theme\BladeRenderer::text((($list['link'] ?? null) ?? null)) }}</option>
@endforeach
</select>
</div>
@endif
<input type="text" class="form-control" id="phoneInp" name="phone"  value="{{ \App\Services\Theme\BladeRenderer::text((($Post['phone'] ?? null) ?? null)) }}"  placeholder="{{ \App\Services\Theme\BladeRenderer::text((($Lang['please_enter_your_mobile_phone_number'] ?? null) ?? null)) }}">
</div>
</div>
<div class="form-group allow_login_phone_captcha">
<div class="d-flex justify-content-between">
<label for="userpassword">{{ \App\Services\Theme\BladeRenderer::text((($Lang['password'] ?? null) ?? null)) }}</label>
</div>
<input type="password" class="form-control" id="phonePwdInp" name="password" placeholder="{{ \App\Services\Theme\BladeRenderer::text((($Lang['please_enter_password'] ?? null) ?? null)) }}">
</div>
@if(($Login['allow_login_phone_captcha'] ?? null)==1 && ($Login['is_captcha'] ?? null)==1)
@php($themeIncludeAttrs = \App\Services\Theme\BladeRenderer::includeAttributes(array (
  'type' => 'allow_login_phone_captcha',
  'positon' => 'top',
), get_defined_vars()))@php(ob_start())@include('clientarea.includes.verify', ['themeAutoInclude' => false, '__includeAttrs' => $themeIncludeAttrs] + $themeIncludeAttrs)<?= \App\Services\Theme\BladeRenderer::replaceIncludeAttributes(ob_get_clean(), $themeIncludeAttrs) ?>
@endif
@if(($Login['allow_login_code_captcha'] ?? null)==1 && ($Login['is_captcha'] ?? null)==1)
@php($themeIncludeAttrs = \App\Services\Theme\BladeRenderer::includeAttributes(array (
  'type' => 'allow_login_code_captcha',
  'positon' => 'top',
), get_defined_vars()))@php(ob_start())@include('clientarea.includes.verify', ['themeAutoInclude' => false, '__includeAttrs' => $themeIncludeAttrs] + $themeIncludeAttrs)<?= \App\Services\Theme\BladeRenderer::replaceIncludeAttributes(ob_get_clean(), $themeIncludeAttrs) ?>
@endif

<div class="form-group allow_login_code_captcha">
<label for="code">{{ \App\Services\Theme\BladeRenderer::text((($Lang['verification_code'] ?? null) ?? null)) }}</label>
<div class="input-group">
<input type="text" class="form-control" id="phoneCodeInp" name="code"  value="{{ \App\Services\Theme\BladeRenderer::text((($Post['code'] ?? null) ?? null)) }}" placeholder="{{ \App\Services\Theme\BladeRenderer::text((($Lang['please_enter_code'] ?? null) ?? null)) }}">
<div class="input-group-append"  style="height:46px;">
<button class="btn btn-primary" type="button" style="line-height:33px;"  onclick="getCode(this,'login_send','allow_login_code_captcha')">{{ \App\Services\Theme\BladeRenderer::text((($Lang['get_code'] ?? null) ?? null)) }}</button>
</div>
</div>
</div>



<div class="d-flex justify-content-between align-items-center">
<div onclick="phoneCheckToken(this,'allow_login_phone_captcha')" class="text-primary mr-0 pointer" @if(($Get['action'] ?? null)=="phone_code") style="display:none;" @endif>
{{ \App\Services\Theme\BladeRenderer::text((($Lang['verification_code_login'] ?? null) ?? null)) }}</div>
<div onclick="phoneCheckToken(this,'allow_login_code_captcha')" class="text-primary mr-0 pointer" @if(($Get['action'] ?? null)!="phone_code") style="display:none;" @endif>
{{ \App\Services\Theme\BladeRenderer::text((($Lang['password_login'] ?? null) ?? null)) }}</div>
</div>
<div class="mt-3">
@if(($Login['second_verify_action_home_login'] ?? null)==1)
<!--二次登录验证-->
<button class="btn btn-primary py-2 fs-14 btn-block waves-effect waves-light  justify-content-center align-items-center allow_login_phone_captcha" type="button"  onclick="loginBefore('phone');">{{ \App\Services\Theme\BladeRenderer::text((($Lang['sign_in'] ?? null) ?? null)) }}</button>
<button class="btn btn-primary py-2 fs-14 btn-block waves-effect waves-light  justify-content-center align-items-center allow_login_code_captcha" type="submit">{{ \App\Services\Theme\BladeRenderer::text((($Lang['sign_in'] ?? null) ?? null)) }}</button>
@else
<button class="btn btn-primary py-2 fs-14 btn-block waves-effect waves-light  justify-content-center align-items-center"
type="submit">{{ \App\Services\Theme\BladeRenderer::text((($Lang['sign_in'] ?? null) ?? null)) }}</button>
@endif
</div>
</form>
</div>
@endif
</div>
</div>

@if($Oauth)
<div class="mt-4 text-center">
<h5 class="font-size-14 mb-3">{{ \App\Services\Theme\BladeRenderer::text((($Lang['use_other_login'] ?? null) ?? null)) }}</h5>

<ul class="list-inline">
@foreach(($Oauth ?? []) as $list)
<li class="list-inline-item">
<a href="{{ \App\Services\Theme\BladeRenderer::text(\think\View::safeUrl((($list['url'] ?? null) ?? null), false)) }}" class="social-list-item text-white" target="blank">
{{ \App\Services\Theme\BladeRenderer::text((($list['img'] ?? null) ?? null)) }}</a>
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
<div class="text-center">{{ \App\Services\Theme\BladeRenderer::text((($Setting['login_footer'] ?? null) ?? null)) }}</div>
@endif
<!-- end row -->
</div>
<!-- end container-fluid -->

@if(($Login['second_verify_action_home_login'] ?? null)==1)
<!--登录二次验证 模态框-->
<div class="modal fade" id="secondVerifyModal" tabindex="-1" role="dialog" aria-labelledby="secondVerifyModal"
 aria-hidden="true">
<div class="modal-dialog modal-dialog-centered" role="document">
<div class="modal-content">
<div class="modal-header">
<h5 class="modal-title">{{ \App\Services\Theme\BladeRenderer::text((($Lang['secondary_verification'] ?? null) ?? null)) }}</h5>
<button type="button" class="close" data-dismiss="modal" aria-label="Close">
<span aria-hidden="true">&times;</span>
</button>
</div>
<div class="modal-body">
<form>
<input type="hidden" value="{{ \App\Services\Theme\BladeRenderer::text(($Token ?? null)) }}" />
<input type="hidden" value="closed" name="action" />
<div class="form-group row mb-4">
<label class="col-sm-3 col-form-label text-right">{{ \App\Services\Theme\BladeRenderer::text((($Lang['verification_method'] ?? null) ?? null)) }}</label>
<div class="col-sm-8">
<select class="form-control" class="second_type" name="type" id="secondVerifyType">

</select>
</div>
</div>
<!--忘记密码-->

<div class="form-group row mb-0">
<label class="col-sm-3 col-form-label text-right">{{ \App\Services\Theme\BladeRenderer::text((($Lang['verification_code'] ?? null) ?? null)) }}</label>
<div class="col-sm-8">
<div class="input-group">
<input type="text" name="code" id="secondVerifyCode" class="form-control" placeholder="{{ \App\Services\Theme\BladeRenderer::text((($Lang['please_enter_code'] ?? null) ?? null)) }}" />
<div class="input-group-append" style="height:46px;" id="getCodeBox">
<button class="btn btn-secondary"  type="button"  onclick="getCode(this,'login/second_verify_send')"  style="line-height:33px;" type="button">{{ \App\Services\Theme\BladeRenderer::text((($Lang['get_code'] ?? null) ?? null)) }}</button>
</div>
</div>
</div>
</div>
</form>
</div>
<div class="modal-footer">
<button type="button" class="btn btn-outline-light" data-dismiss="modal">{{ \App\Services\Theme\BladeRenderer::text((($Lang['cancel'] ?? null) ?? null)) }}</button>
<button type="button" class="btn btn-primary mr-2" id="secondVerifySubmit">{{ \App\Services\Theme\BladeRenderer::text((($Lang['determine'] ?? null) ?? null)) }}</button>
</div>
</div>
</div>
</div>
@endif

<script type="text/javascript">

function phoneCheckToken(button,phone){
if(button) $(button).hide().siblings().show();
if(phone=="allow_login_phone_captcha"){
$("#phone form").attr("action","/loginAccessToken?action=phone_code");
$(".allow_login_phone_captcha").hide();
$(".allow_login_phone_captcha input").attr("disabled","disabled");
$(".allow_login_code_captcha").show();
$(".allow_login_code_captcha input").removeAttr("disabled");
}else if(phone=="allow_login_code_captcha"){
$("#phone form").attr("action","/loginAccessToken?action=phone");
$(".allow_login_code_captcha").hide();
$(".allow_login_code_captcha input").attr("disabled","disabled");
$(".allow_login_phone_captcha").show();
$(".allow_login_phone_captcha input").removeAttr("disabled");
}
}

@if(($Get['action'] ?? null)=="phone_code")
phoneCheckToken("","allow_login_phone_captcha")
@else
phoneCheckToken("","allow_login_code_captcha")
@endif
</script>
<?php if ($themeAutoInclude ?? false) include \App\Services\Theme\BladeRenderer::compiledLayout('clientarea.footer'); ?>
