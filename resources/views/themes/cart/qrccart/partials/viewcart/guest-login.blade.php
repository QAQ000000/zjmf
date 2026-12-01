<div class="new-user">
<div class="row mt-4">
@if(($Login['allow_login_phone'] ?? null)==1 && ($Login['allow_login_email'] ?? null)==1)
<div class="col-sm-12 mb-3">
<div class="btn-group btn-group-toggle mt-2 mt-xl-0 cart-login" data-toggle="buttons" id="login">
<label class="btn btn-primary btn-sm active"><input type="radio" class="input_active" checked=""
value="phone">{{ $Lang['mobile_login'] ?? '' }}</label>
<label class="btn btn-primary btn-sm"><input type="radio" value="email">{{ $Lang['email_login'] ?? '' }}</label>

</div>
</div>
@endif
@if(($Login['allow_login_phone'] ?? null)==1)
<div class="col-sm-6 mb-3 loginphone">
<div style="float:left;padding:0px;" class="col-sm-3" id="register_phone_code">
<select class="form-control selectpicker" name="phone_code" id="phoneCodeSel" data-style="btn-default">
@foreach(($SmsCountry ?? []) as $list)
<option value="{{ $list['phone_code'] ?? '' }}" {{ (($list['phone_code'] ?? null)=="+86") ? (' selected') : '' }}>
{{ $list['link'] ?? '' }}</option>
@endforeach
</select>
</div>
<input class="form-control col-sm-9" name="phone" id="register_phone" placeholder="{{ $Lang['phone_number'] ?? '' }}" />
</div>
<div class="loginphone" data-captcha-cart data-captcha-purpose="allow_login_phone_captcha">
    <div data-captcha-layout hidden class="mb-3">
        @include('themes.clientarea.QRuser.includes.captcha-fields', ['type' => 'allow_login_phone_captcha'])
    </div>
</div>
<!--<div class="col-sm-6 mb-3 loginphone">
<div class="input-group">
<div class="custom-file">
<input class="form-control" id="phone_code" name="code" placeholder="手机验证码" />
</div>
<div class="input-group-append">
<button id="register_phone_get_code" class="btn btn-primary" type="button" >获取手机验证码</button>
</div>
</div>
</div>-->
@endif
@if(($Login['allow_login_email'] ?? null)==1 || ($Login['allow_id'] ?? null))
<div class="col-sm-6 mb-3 loginemail" @if(($Login['allow_login_phone'] ?? null)==1 && ($Login['allow_login_email'] ?? null)==1)
style="display:none;" @endif>
<div class="input-group">
<div class="custom-file">
<input class="form-control" name="email"
placeholder="@if(($Login['allow_login_email'] ?? null) && ($Login['allow_id'] ?? null)){{ $Lang['input_email_id'] ?? '' }}@elseif(($Login['allow_login_email'] ?? null) && !($Login['allow_id'] ?? null)){{ $Lang['input_email'] ?? '' }}@elseif(!($Login['allow_login_email'] ?? null) && ($Login['allow_id'] ?? null)){{ $Lang['input_id'] ?? '' }}@endif" />
</div>
</div>
</div>
<div class="loginemail" data-captcha-cart data-captcha-purpose="allow_login_email_captcha" @if(($Login['allow_login_phone'] ?? null)==1 && ($Login['allow_login_email'] ?? null)==1)
style="display:none;" @endif>
    <div data-captcha-layout hidden class="mb-3">
        @include('themes.clientarea.QRuser.includes.captcha-fields', ['type' => 'allow_login_email_captcha'])
    </div>
</div>
@endif


@if(($Login['allow_login_email'] ?? null) || ($Login['allow_login_phone'] ?? null) || ($Login['allow_id'] ?? null))
<div class="col-sm-6 mb-3">
<input class="form-control" name="password" type="password" placeholder="{{ $Lang['password'] ?? '' }}" />
</div>
@else
{{ $Lang['login_not_open'] ?? '' }}@endif
</div>

</div>
