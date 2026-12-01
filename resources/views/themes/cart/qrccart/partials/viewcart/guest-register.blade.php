<div class="old-user">
<div class="row mt-4">
@if(($Register['allow_register_phone'] ?? null)==1 && ($Register['allow_register_email'] ?? null)==1)
<div class="col-sm-12 mb-3">
<div class="btn-group btn-group-toggle mt-2 mt-xl-0 cart-register" data-toggle="buttons" id="register">
<label class="btn btn-primary btn-sm active"><input type="radio" class="input_active" checked=""
value="phone">{{ $Lang['mobile_registration'] ?? '' }}</label>
<label class="btn btn-primary btn-sm"><input type="radio" value="email">{{ $Lang['email_registration'] ?? '' }}</label>

</div>
</div>
@endif
@if(($Register['allow_register_phone'] ?? null)==1)
<div class="col-sm-6 mb-3 registerphone">
<div style="float:left;padding:0px;" class="col-sm-3" id="register_phone_code">
<select class="form-control selectpicker" data-style="btn-default" name="phone_code" id="phoneCodeSel">
@foreach(($SmsCountry ?? []) as $list)
<option value="{{ $list['phone_code'] ?? '' }}" {{ (($list['phone_code'] ?? null)=="+86") ? (' selected') : '' }}>
{{ $list['link'] ?? '' }}</option>
@endforeach
</select>
</div>
<input class="form-control col-sm-9" name="phone" id="register_phone" placeholder="{{ $Lang['phone_number'] ?? '' }}" />
</div>
@if(($Register['is_captcha'] ?? null)==1 && ($Register['allow_register_phone_captcha'] ?? null)==1)
<div class="col-sm-6 mb-3 registerphone">
<div class="input-group">
<div class="custom-file">
<input class="form-control" name="captcha" placeholder="{{ $Lang['graphic_verification_code'] ?? '' }}" />
</div>
<div class="input-group-append ml-2">
<img onclick="reloadcode(this,'allow_register_phone_captcha')"
src="/verify?name=allow_register_phone_captcha" alt="" height="36px">

</div>
</div>
</div>
@endif
<div class="col-sm-6 mb-3 registerphone">
<div class="input-group">
<div class="custom-file">
<input class="form-control" id="phone_code" name="code" placeholder="{{ $Lang['phone_verification_code'] ?? '' }}" />
</div>
<div class="input-group-append">
<button id="register_phone_get_code" class="btn btn-primary" type="button"
onclick="getCode('phone',this)">{{ $Lang['get_mobile_phone_verification_code'] ?? '' }}</button>
</div>
</div>
</div>
@endif
@if(($Register['allow_register_email'] ?? null)==1)
<div class="col-sm-6 mb-3 registeremail" @if(($Register['allow_register_phone'] ?? null)==1 &&
($Register['allow_register_email'] ?? null)==1) style="display:none;" @endif>
<div class="input-group">
<div class="custom-file">
<input class="form-control" name="email" id="register_email" placeholder="{{ $Lang['email_address'] ?? '' }}" />
</div>
</div>
</div>
@if(($Register['is_captcha'] ?? null)==1 && ($Register['allow_register_email_captcha'] ?? null)==1)
<div class="col-sm-6 mb-3 registeremail" @if(($Register['allow_register_phone'] ?? null)==1 &&
($Register['allow_register_email'] ?? null)==1) style="display:none;" @endif>
<div class="input-group">
<div class="custom-file">
<input class="form-control" name="captcha" placeholder="{{ $Lang['graphic_verification_code'] ?? '' }}" />
</div>
<div class="input-group-append ml-2">
<img onclick="reloadcode(this,'allow_register_email_captcha')"
src="/verify?name=allow_register_email_captcha" alt="" height="36px">

</div>
</div>
</div>
@endif
@if(($Register['allow_email_register_code'] ?? null)==1)
<div class="col-sm-6 mb-3 registeremail" @if(($Register['allow_register_phone'] ?? null)==1 &&
($Register['allow_register_email'] ?? null)==1) style="display:none;" @endif>
<div class="input-group">
<div class="custom-file">
<input class="form-control" id="email_code" name="code" placeholder="邮箱验证码" />
</div>
<div class="input-group-append">
<button id="register_email_get_code" class="btn btn-primary" type="button"
onclick="getCode('email',this)">{{ $Lang['get_email_verification_code'] ?? '' }}</button>
</div>
</div>
</div>
@endif
@endif
<div class="col-sm-6 mb-3">
<input name="password" type="password" class="form-control" placeholder="{{ $Lang['password'] ?? '' }}" />
</div>
<div class="col-sm-6 mb-3">
<input name="repassword" type="password" class="form-control" placeholder="{{ $Lang['confirm_password'] ?? '' }}" />
</div>
@foreach(($Register['login_register_custom_require'] ?? []) as $list)
<div class="col-sm-6 mb-3">
<input name="{{ $list['name'] ?? '' }}" class="form-control"
placeholder="{{ (($Register['login_register_custom_require_list'][($list['name'] ?? null)] ?? null) ?? null) }}" />
</div>
@endforeach

@foreach(($Register['fields'] ?? []) as $k => $list)
<div class="col-sm-6 mb-3">
@if(($list['fieldtype'] ?? null) == 'dropdown')
<!-- 下拉 -->
<select name="fields[{{ $list['id'] ?? '' }}]" class="form-control selectpicker" data-style="btn-default">
@foreach(($list['dropdown_option'] ?? []) as $key => $val)
<option value="{{ $key ?? '' }}">{{ $val ?? '' }}</option>
@endforeach
</select>
@elseif(($list['fieldtype'] ?? null) == 'password')
<!-- 密码 -->
<input name="fields[{{ $list['id'] ?? '' }}]" type="password" class="form-control" placeholder="{{ $list['fieldname'] ?? '' }}" />
@elseif(($list['fieldtype'] ?? null) == 'text')
<!-- 文本框 -->
<input name="fields[{{ $list['id'] ?? '' }}]" type="text" class="form-control" placeholder="{{ $list['fieldname'] ?? '' }}" />
@elseif(($list['fieldtype'] ?? null) == 'link')
<!-- 链接输入框 -->
<input name="fields[{{ $list['id'] ?? '' }}]" type="text" class="form-control" placeholder="{{ $list['fieldname'] ?? '' }}" />
@elseif(($list['fieldtype'] ?? null) == 'tickbox')
<!-- 选项框 -->
<input type="checkbox" name="fields[{{ $list['id'] ?? '' }}]">{{ $list['fieldname'] ?? '' }}@elseif(($list['fieldtype'] ?? null) == 'textarea')
<!-- 文本域 -->
<textarea name="fields[{{ $list['id'] ?? '' }}]" cols="30" rows="10" class="form-control"></textarea>
@endif
</div>
@endforeach


<!--销售-->
@if($setsaler == '2')
<div class="col-sm-12 mb-3" style="color:#979699;">{{ $Lang['sales_representative'] ?? '' }}</div>
<div class="col-sm-6">
<select name="sale_id" class="form-control selectpicker" data-style="btn-default">
<option value="0">{{ $Lang['nothing'] ?? '' }}</option>
@foreach(($saler ?? []) as $saler)
<option value="{{ $saler['id'] ?? '' }}" {{ (($sale && $sale == ($saler['id'] ?? null))) ? (' selected ') : '' }}>{{ $saler['user_nickname'] ?? '' }}</option>
@endforeach
</select>
</div>
@endif
</div>
</div>
