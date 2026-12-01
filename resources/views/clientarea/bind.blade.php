@extends($themeLayout ?? 'clientarea.layouts.fragment')
@section('content')

@if($ErrorMsg)
@include('clientarea.error.alert', ['value' => ($ErrorMsg ?? '')])
@endif()

@if($SuccessMsg)
@include('clientarea.error.notifications', ['value' => ($SuccessMsg ?? ''), 'url' => '/clientarea'])
@endif()

<script src="@themeAsset('assets/js/public.js')"></script>

<style>
.input-group-prepend {
width: 100px;
}
.auth-full-bg .bg-overlay {
background: url(@themeAsset('assets_custom/img/new-background.jpg'));
background-size: cover;
background-repeat: no-repeat;
background-position: center;
opacity:1;
}
</style>
<script>
var mk = '{!! \App\Services\Theme\ThemeOutput::jsFragment((($Setting['msfntk'] ?? null) ?? null)) !!}';

</script>
<div class="container-fluid p-0">
  @if(($Setting['login_header'] ?? null))
  <div class="text-center">{{ (($Setting['login_header'] ?? null) ?? null) }}</div>
  @endif()
  <div class="row no-gutters">
<div class="col-xl-7 bglogo">
  <div class="auth-full-bg pt-lg-5 p-4">
<div class="w-100">
@if(($Setting['custom_login_background_img'] ?? null))
<div class="bg-overlay" style="background: url({{ (($Setting['custom_login_background_img'] ?? null) ?? null) }}) center no-repeat !important; background-size:cover !important;"></div>
@else()
<div class="bg-overlay"></div>
@endif()
<div class="d-flex h-100 flex-column justify-content-center">
<div class="row justify-content-center">
  <div class="col-lg-7">
<div class="text-center">
  <div dir="ltr">
<div class="owl-carousel owl-theme auth-review-carousel" id="auth-review-carousel">
  <div class="item">
<div class="py-3">
  <h1 class="text-white text-left">
{{ (($Setting['custom_login_background_char'] ?? null) ?? null) }}</h1>
  <p class="text-white-50 text-left">
{{ (($Setting['custom_login_background_description'] ?? null) ?? null) }}</p>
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
<a href="{{ \App\Services\Theme\ThemeOutput::url((($Setting['web_jump_url'] ?? null) ?? null), false) }}"><img  src="{{ \App\Services\Theme\ThemeOutput::url((($Setting['web_logo'] ?? null) ?? null), true) }}" alt="" class="cursor"></a>
</div>
<ul class="affs-nav nav nav-tabs nav-tabs-custom nav-justified" role="tablist">
@if($CallbackInfo == 0 || $CallbackInfo == 2)
<li class="nav-item">
<a class="nav-link fs-14 bg-transparent active" data-toggle="tab" href="#email" role="tab" aria-selected="true">{{ (($Lang['mailbox_binding'] ?? null) ?? null) }}</a>
</li>
@endif()
@if($CallbackInfo == 0 || $CallbackInfo == 1)
<li class="nav-item">
<a class="nav-link fs-14 bg-transparent @if($CallbackInfo ==1)active{{ '' }}@endif()" data-toggle="tab" href="#phone" role="tab" aria-selected="false">{{ (($Lang['mobile_phone_binding'] ?? null) ?? null) }}</a>
</li>
@endif()
</ul>

<div class="mt-4">
<div class="tab-content">
@if($CallbackInfo == 0 || $CallbackInfo == 2)
<div id="email" class="tab-pane active" role="tabpanel">
<form method="post"  action="/bind?action=email">
<div class="form-group">
<label for="username">{{ (($Lang['mailbox'] ?? null) ?? null) }}</label>
<input type="text" class="form-control" id="emailInp" name="email" placeholder="{{ (($Lang['please_input_email'] ?? null) ?? null) }}" required>
</div>
@if(($Verify['allow_register_email_captcha'] ?? null)==1)
@include('clientarea.includes.verify', ['type' => 'allow_register_email_captcha', 'positon' => 'top'])
@endif()
<div class="form-group">
<label for="code">{{ (($Lang['verification_code'] ?? null) ?? null) }}</label>
<div class="input-group">
<input type="text" class="form-control" id="code" name="code" placeholder="{{ (($Lang['please_enter_code'] ?? null) ?? null) }}" required>
<div class="input-group-append">
<button class="btn btn-primary" type="button" onclick="getCode(this,'oauth/bind_email_send','allow_register_email_captcha')">{{ (($Lang['get_code'] ?? null) ?? null) }}</button>
</div>
</div>
</div>
<div class="mt-3">
<button type="submit"
  class="btn btn-primary py-2 fs-14 btn-block waves-effect waves-light">{{ (($Lang['submit'] ?? null) ?? null) }}</button>
</div>
</form>
</div>
@endif()
@if($CallbackInfo == 0 || $CallbackInfo == 1)
<div id="phone" class="tab-pane @if($CallbackInfo ==1)active{{ '' }}@endif()" role="tabpanel">
<form method="post"  action="/bind?action=phone">
<div class="form-group">
<label for="username">{{ (($Lang['phone_number'] ?? null) ?? null) }}</label>
<div class="input-group">
@if(($Bind['allow_login_register_sms_global'] ?? null)==1)
<div class="input-group-prepend">
<select class="form-control select2 select2-hidden-accessible" data-select2-id="1" tabindex="-1" aria-hidden="true" name="phone_code" id="phoneCodeSel">
@foreach(($SmsCountry ?? []) as $list)
<option value="{{ (($list['phone_code'] ?? null) ?? null) }}" @if(($list['phone_code'] ?? null)=="+86")selected @endif()>
{{ (($list['link'] ?? null) ?? null) }}</option>
@endforeach()
</select>
</div>
@endif()
<input type="text" class="form-control" id="phoneInp" name="phone" placeholder="{{ (($Lang['please_enter_your_mobile_phone_number'] ?? null) ?? null) }}"
required>
</div>
</div>
@if(($Verify['allow_register_phone_captcha'] ?? null)==1)
@include('clientarea.includes.verify', ['type' => 'allow_register_phone_captcha', 'positon' => 'top'])
@endif()
<div class="form-group">
<label for="code">{{ (($Lang['verification_code'] ?? null) ?? null) }}</label>
<div class="input-group">
<input type="text" class="form-control" id="code" name="code" placeholder="{{ (($Lang['please_enter_code'] ?? null) ?? null) }}" required>
<div class="input-group-append">
<button class="btn btn-primary" type="button" onclick="getCode(this,'oauth/bind_phone_send','allow_register_phone_captcha')">{{ (($Lang['get_code'] ?? null) ?? null) }}</button>
</div>
</div>
</div>

<div class="mt-3">
<button type="submit"
  class="btn btn-primary py-2 fs-14 btn-block waves-effect waves-light">{{ (($Lang['submit'] ?? null) ?? null) }}</button>
</div>
</form>
</div>
@endif()
</div>
<div class="mt-5 text-center">
  <p>{{ (($Lang['there_already_account'] ?? null) ?? null) }} <a href="login" class="font-weight-medium text-primary"> {{ (($Lang['sign_in'] ?? null) ?? null) }}</a> </p>
</div>
  </div>
</div>
  </div>


</div>
  </div>
</div>
<!-- end col -->
  </div>

@if(($Setting['login_footer'] ?? null))
<div class="text-center">{{ (($Setting['login_footer'] ?? null) ?? null) }}</div>
@endif()
  <!-- end row -->
</div>
<!-- end container-fluid -->


@endsection
