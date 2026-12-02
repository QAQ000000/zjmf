@use('App\Services\Theme\ThemeOutput', 'Theme')
@extends($themeLayout ?? 'theme::layouts.fragment')
@section('content')

@if($ErrorMsg)
@include('theme::error.alert', ['value' => ($ErrorMsg ?? '')])
@endif

@if($SuccessMsg)
@include('theme::error.notifications', ['value' => ($SuccessMsg ?? ''), 'url' => '/clientarea'])
@endif

<script src="{{ \App\Services\Theme\BladeRenderer::versionedAssetUrl($themeAssetRoot, 'assets/js/public.js') }}"></script>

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
var mk = '{!! Theme::jsFragment(($Setting['msfntk'] ?? null)) !!}';

</script>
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
<div class="owl-carousel owl-theme auth-review-carousel" id="auth-review-carousel">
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
@if(($CallbackInfo ?? 0) == 0 || ($CallbackInfo ?? 0) == 2)
<li class="nav-item">
<a class="nav-link fs-14 bg-transparent active" data-toggle="tab" href="#email" role="tab" aria-selected="true">{{ $Lang['mailbox_binding'] ?? '' }}</a>
</li>
@endif
@if(($CallbackInfo ?? 0) == 0 || ($CallbackInfo ?? 0) == 1)
<li class="nav-item">
<a class="nav-link fs-14 bg-transparent {{ (($CallbackInfo ?? 0) ==1) ? ('active') : '' }}" data-toggle="tab" href="#phone" role="tab" aria-selected="false">{{ $Lang['mobile_phone_binding'] ?? '' }}</a>
</li>
@endif
</ul>

<div class="mt-4">
<div class="tab-content">
@if(($CallbackInfo ?? 0) == 0 || ($CallbackInfo ?? 0) == 2)
<div id="email" class="tab-pane active" role="tabpanel">
<form method="post"  action="/bind?action=email">
<div class="form-group">
<label for="username">{{ $Lang['mailbox'] ?? '' }}</label>
<input type="text" class="form-control" id="emailInp" name="email" placeholder="{{ $Lang['please_input_email'] ?? '' }}" required>
</div>
@include('theme::includes.verify', ['type' => 'allow_register_email_captcha', 'positon' => 'top'])
<div class="form-group">
<label for="code">{{ $Lang['verification_code'] ?? '' }}</label>
<div class="input-group">
<input type="text" class="form-control" id="code" name="code" placeholder="{{ $Lang['please_enter_code'] ?? '' }}" required>
<div class="input-group-append">
<button class="btn btn-primary" type="button" onclick="getCode(this,'oauth/bind_email_send','allow_register_email_captcha')">{{ $Lang['get_code'] ?? '' }}</button>
</div>
</div>
</div>
<div class="mt-3">
<button type="submit"
  class="btn btn-primary py-2 fs-14 btn-block waves-effect waves-light">{{ $Lang['submit'] ?? '' }}</button>
</div>
</form>
</div>
@endif
@if(($CallbackInfo ?? 0) == 0 || ($CallbackInfo ?? 0) == 1)
<div id="phone" class="tab-pane {{ (($CallbackInfo ?? 0) ==1) ? ('active') : '' }}" role="tabpanel">
<form method="post"  action="/bind?action=phone">
<div class="form-group">
<label for="username">{{ $Lang['phone_number'] ?? '' }}</label>
<div class="input-group">
@if(($Bind['allow_login_register_sms_global'] ?? null)==1)
<div class="input-group-prepend">
<select class="form-control select2 select2-hidden-accessible" data-select2-id="1" tabindex="-1" aria-hidden="true" name="phone_code" id="phoneCodeSel">
@foreach(($SmsCountry ?? []) as $list)
<option value="{{ $list['phone_code'] ?? '' }}" {{ (($list['phone_code'] ?? null)=="+86") ? ('selected ') : '' }}>
{{ $list['link'] ?? '' }}</option>
@endforeach
</select>
</div>
@endif
<input type="text" class="form-control" id="phoneInp" name="phone" placeholder="{{ $Lang['please_enter_your_mobile_phone_number'] ?? '' }}"
required>
</div>
</div>
@include('theme::includes.verify', ['type' => 'allow_register_phone_captcha', 'positon' => 'top'])
<div class="form-group">
<label for="code">{{ $Lang['verification_code'] ?? '' }}</label>
<div class="input-group">
<input type="text" class="form-control" id="code" name="code" placeholder="{{ $Lang['please_enter_code'] ?? '' }}" required>
<div class="input-group-append">
<button class="btn btn-primary" type="button" onclick="getCode(this,'oauth/bind_phone_send','allow_register_phone_captcha')">{{ $Lang['get_code'] ?? '' }}</button>
</div>
</div>
</div>

<div class="mt-3">
<button type="submit"
  class="btn btn-primary py-2 fs-14 btn-block waves-effect waves-light">{{ $Lang['submit'] ?? '' }}</button>
</div>
</form>
</div>
@endif
</div>
<div class="mt-5 text-center">
  <p>{{ $Lang['there_already_account'] ?? '' }} <a href="login" class="font-weight-medium text-primary"> {{ $Lang['sign_in'] ?? '' }}</a> </p>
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
<div class="text-center">{!! Theme::html($Setting['login_footer'] ?? '') !!}</div>
@endif
  <!-- end row -->
</div>
<!-- end container-fluid -->


@endsection
