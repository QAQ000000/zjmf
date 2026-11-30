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

@if(($CustomDepot['tfs'] ?? null) != '1')
<script src="@themeAsset('assets/js/public.js', '../')" type="text/javascript"></script>
@else
<script src="@themeAsset('assets/js/publictfs.js', '../')" type="text/javascript"></script>
<script src="@themeAsset('assets/js/crypto-js.min.js', '../')" type="text/javascript"></script>
@endif
<style>
.custom-control {
    display: flex;
    min-height: calc(1.5em + .94rem + 2px);
    align-items: center;
    justify-content: space-evenly;
    flex-direction: column;
}
.txrhir{
    color:#555!important;
}
.logo.text-center img{
    height:50px;
}
.input-group-prepend {
    width: 100px;
}
@if($Night)
@else
@if(($CustomDepot['LoginBackground'] ?? null))
body{
    background: url({{ \App\Services\Theme\BladeRenderer::text((($CustomDepot['LoginBackground'] ?? null) ?? null)) }})no-repeat left top / 100% 1400px;
    background-size: cover;
    opacity:1;
    background-attachment: fixed;
}
@else
@endif
@endif
.form-control,.btn-primary,.input-group-append{
    height: 46px;
}
.btn-primary{
    line-height: 28px;
}
.qrebg {
    background: #fff;
    padding: 30px 30px;
    box-shadow: 0 5px 15px 0 rgb(138 153 150 / 15%);
}
@media screen and (max-width:768px){
.form-control{
    height:46px!important;
}
.form-control,.btn-primary,.input-group-append{
    height: 46px!important;
    line-height:23px!important;
}
}
</style>
<script>
    var mk = '{!! \think\View::scriptString((($Setting['msfntk'] ?? null) ?? null)) !!}';
</script>
<div class="container-fluid p-0">
<div class="row no-gutters">
        <div class="col-xl-12">
            <div class="auth-full-page-content">
                <div class="login_right mx-auto">
                    <div class="d-flex flex-column h-100">
                        <div class="item">
                            <p class="text-left">{{ \App\Services\Theme\BladeRenderer::text((($Setting['company_name'] ?? null) ?? null)) }}账号注册</p>
                        </div>
                        <div class="qrebg">
                            <ul class="affs-nav nav nav-tabs nav-tabs-custom nav-justified" role="tablist">
@if(($Register['allow_register_phone'] ?? null))
                                <li class="nav-item">
                                    <a class="nav-link fs-14 bg-transparent @if(($Get['action'] ?? null)=="phone" || !($Get['action'] ?? null))active<?php ?>@endif" data-toggle="tab" href="#phone" role="tab" aria-selected="false"> {{ \App\Services\Theme\BladeRenderer::text((($Lang['mobile_registration'] ?? null) ?? null)) }}</a>
                                </li>
@endif
@if(($Register['allow_register_email'] ?? null))
                                <li class="nav-item">
                                    <a class="nav-link fs-14 bg-transparent @if((($Register['allow_register_email'] ?? null) && !($Register['allow_register_phone'] ?? null)) || ($Get['action'] ?? null)=="email")active<?php ?>@endif" data-toggle="tab" href="#email" role="tab" aria-selected="true">{{ \App\Services\Theme\BladeRenderer::text((($Lang['email_registration'] ?? null) ?? null)) }}</a>
                                </li>
@endif
                            </ul>
                            <div class="mt-4">
                                <div class="tab-content">
@if(($Register['allow_register_email'] ?? null))
                                    <div id="email" class="tab-pane @if((($Register['allow_register_email'] ?? null) && !($Register['allow_register_phone'] ?? null)) || ($Get['action'] ?? null)=="email")active<?php ?>@endif" role="tabpanel">
                                        <form class="needs-validation" novalidate method="post" action="/register?action=email" @if(($CustomDepot['tfs'] ?? null) != '1')@else<?php ?>onsubmit="encryptPass('phonePwd');encryptPass('phonePwdCheck');" @endif>
                                            <div class="form-group">
                                                <input type="text" class="form-control" id="emailInp" name="email"
                                                       placeholder="{{ \App\Services\Theme\BladeRenderer::text((($Lang['please_input_email'] ?? null) ?? null)) }}" value="{{ \App\Services\Theme\BladeRenderer::text((($Post['email'] ?? null) ?? null)) }}" required>
                                                <div class="invalid-feedback">{{ \App\Services\Theme\BladeRenderer::text((($Lang['please_input_email'] ?? null) ?? null)) }}</div>
                                            </div>
@if(($Verify['allow_register_email_captcha'] ?? null)==1)
@php($themeIncludeAttrs = \App\Services\Theme\BladeRenderer::includeAttributes(array (
  'type' => 'allow_register_email_captcha',
  'positon' => 'top',
), get_defined_vars()))@php(ob_start())@include('clientarea.includes.verify', ['themeAutoInclude' => false, '__includeAttrs' => $themeIncludeAttrs] + $themeIncludeAttrs)<?= \App\Services\Theme\BladeRenderer::replaceIncludeAttributes(ob_get_clean(), $themeIncludeAttrs) ?>
@endif
@if(($Register['allow_email_register_code'] ?? null)==1)
                                            <div class="form-group">
                                                <div class="input-group">
                                                    <input type="text" class="form-control" id="code" name="code"
                                                           placeholder="{{ \App\Services\Theme\BladeRenderer::text((($Lang['please_enter_code'] ?? null) ?? null)) }}" value="{{ \App\Services\Theme\BladeRenderer::text((($Post['code'] ?? null) ?? null)) }}" required>
                                                    <div class="input-group-append">
                                                        <button class="btn btn-primary" type="button" onclick="getCode(this,'register_email_send','allow_register_email_captcha')">{{ \App\Services\Theme\BladeRenderer::text((($Lang['get_code'] ?? null) ?? null)) }}</button>
                                                    </div>
                                                </div>
                                            </div>
@endif
                                            <div class="form-group">
                                                <input type="password" class="form-control" name="password"
                                                       id="emailPwd" placeholder="{{ \App\Services\Theme\BladeRenderer::text((($Lang['please_enter_password'] ?? null) ?? null)) }}" required>
                                            </div>
                                            <div class="form-group">
                                                <input type="password" class="form-control" name="checkPassword"
                                                       id="emailPwdCheck" placeholder="{{ \App\Services\Theme\BladeRenderer::text((($Lang['please_password_again'] ?? null) ?? null)) }}" required>
                                            </div>
@foreach((($Register['login_register_custom_require'] ?? null) ?? []) as $custom)
                                            <div class="form-group">
                                                <input type="@if(($custom['name'] ?? null)=='password')password<?php ?>@else<?php ?>text<?php ?>@endif" class="form-control" name="{{ \App\Services\Theme\BladeRenderer::text((($custom['name'] ?? null) ?? null)) }}" id="{{ \App\Services\Theme\BladeRenderer::text((($custom['name'] ?? null) ?? null)) }}" value="{{ \App\Services\Theme\BladeRenderer::text((($Post[($custom['name'] ?? null)] ?? null) ?? null)) }}" placeholder="{{ \App\Services\Theme\BladeRenderer::text((($Register['login_register_custom_require_list'][($custom['name'] ?? null)] ?? null) ?? null)) }}">
                                            </div>
@endforeach
@foreach((($Register['fields'] ?? null) ?? []) as $k => $list)
                                            <div class="form-group">
                                                <label for="{{ \App\Services\Theme\BladeRenderer::text((($list['id'] ?? null) ?? null)) }}">{{ \App\Services\Theme\BladeRenderer::text((($list['fieldname'] ?? null) ?? null)) }}</label>
@if(($list['fieldtype'] ?? null) == 'dropdown')
                                                <!-- 下拉 -->
                                                <select name="fields[{{ \App\Services\Theme\BladeRenderer::text((($list['id'] ?? null) ?? null)) }}]" class="form-control ">
@foreach((($list['dropdown_option'] ?? null) ?? []) as $key => $val)
                                                    <option value="{{ \App\Services\Theme\BladeRenderer::text(($key ?? null)) }}" @if((isset($_fields[$key]))) selected @endif>{{ \App\Services\Theme\BladeRenderer::text(($val ?? null)) }} </option>
@endforeach
                                                            </select>
@elseif(($list['fieldtype'] ?? null)=='password')
                                                        <input name="fields[{{ \App\Services\Theme\BladeRenderer::text((($list['id'] ?? null) ?? null)) }}]" type="password" @if((isset($_fields[($list['id'] ?? null)]))) value="{{ \App\Services\Theme\BladeRenderer::text((($_fields[($list['id'] ?? null)] ?? null) ?? null)) }}" @endif<?php ?>class="form-control" placeholder="{{ \App\Services\Theme\BladeRenderer::text((($Lang['custom_password_box'] ?? null) ?? null)) }}" />
@elseif(($list['fieldtype'] ?? null) == 'text' || ($list['fieldtype'] ?? null) == 'link')
                                                        <input name="fields[{{ \App\Services\Theme\BladeRenderer::text((($list['id'] ?? null) ?? null)) }}]" type="text" class="form-control" @if((isset($_fields[($list['id'] ?? null)]))) value="{{ \App\Services\Theme\BladeRenderer::text((($_fields[($list['id'] ?? null)] ?? null) ?? null)) }}" @endif placeholder="{{ \App\Services\Theme\BladeRenderer::text((($list['fieldname'] ?? null) ?? null)) }}" />
@elseif(($list['fieldtype'] ?? null) == 'tickbox')
                                                        <input type="checkbox" name="fields[{{ \App\Services\Theme\BladeRenderer::text((($list['id'] ?? null) ?? null)) }}]" @if((isset($_fields[($list['id'] ?? null)]))) checked @endif>{{ \App\Services\Theme\BladeRenderer::text((($list['fieldname'] ?? null) ?? null)) }}@elseif(($list['fieldtype'] ?? null)=='textarea')
                                                        <textarea name="fields[{{ \App\Services\Theme\BladeRenderer::text((($list['id'] ?? null) ?? null)) }}]" cols="30" rows="10" class="form-control">@if((isset($_fields[($list['id'] ?? null)]))) {{ \App\Services\Theme\BladeRenderer::text((($_fields[($list['id'] ?? null)] ?? null) ?? null)) }} @endif</textarea>
@endif
                                            </div>
@endforeach
@if($setsaler == '2')
                                            <div class="form-group">
                                                <label for="checkPassword">{{ \App\Services\Theme\BladeRenderer::text((($Lang['sales_representative'] ?? null) ?? null)) }}</label>
                                                <select name="sale_id" class="form-control">
                                                    <option value="0">{{ \App\Services\Theme\BladeRenderer::text((($Lang['nothing'] ?? null) ?? null)) }}</option>
@foreach(($saler ?? []) as $list)
                                                    <option @if(($list['id'] ?? null)==($Post['id'] ?? null))selected<?php ?>@endif value="{{ \App\Services\Theme\BladeRenderer::text((($list['id'] ?? null) ?? null)) }}">{{ \App\Services\Theme\BladeRenderer::text((($list['user_nickname'] ?? null) ?? null)) }}</option>
@endforeach
                                                </select>
                                            </div>
@endif
                                            <div class="mt-3">
                                                <button class="btn btn-primary py-2 fs-14 btn-block waves-effect waves-light  d-flex justify-content-center align-items-center"
                                                        type="submit" onclick="if(!beforeSubmit(this)){ return false;}">{{ \App\Services\Theme\BladeRenderer::text((($Lang['register'] ?? null) ?? null)) }}</button>
                                            </div>
                                        </form>
                                    </div>
@endif
@if(($Register['allow_register_phone'] ?? null))
                                    <div id="phone" class="tab-pane @if(($Get['action'] ?? null)=="phone" || !($Get['action'] ?? null))active<?php ?>@endif" role="tabpanel">
                                        <form class="needs-validation" novalidate method="post" action="/register?action=phone" @if(($CustomDepot['tfs'] ?? null) != '1')@else<?php ?>onsubmit="encryptPass('emailPwd');encryptPass('emailPwdCheck');" @endif>
                                            <div class="form-group">
                                                <div class="input-group">
@if(($Register['allow_login_register_sms_global'] ?? null)==1)
                                                    <div class="input-group-prepend">
                                                        <select class="form-control select2 select2-hidden-accessible" data-select2-id="1" tabindex="-1" aria-hidden="true" name="phone_code" value="{{ \App\Services\Theme\BladeRenderer::text((($Post['phone_code'] ?? null) ?? null)) }}" id="phoneCodeSel">
@foreach(($SmsCountry ?? []) as $list)
                                                            <option value="{{ \App\Services\Theme\BladeRenderer::text((($list['phone_code'] ?? null) ?? null)) }}" @if(($list['phone_code'] ?? null)=="+86")selected @endif>
                                                                    {{ \App\Services\Theme\BladeRenderer::text((($list['link'] ?? null) ?? null)) }}                                                                    </option>
@endforeach
                                                                    </select>
                                                                    </div>
                                                                    @endif
                                                                    <input type="text" class="form-control" id="phoneInp" name="phone" placeholder="{{ \App\Services\Theme\BladeRenderer::text((($Lang['please_enter_your_mobile_phone_number'] ?? null) ?? null)) }}" value="{{ \App\Services\Theme\BladeRenderer::text((($Post['phone'] ?? null) ?? null)) }}" required>
                                                    </div>
                                                </div>
@if(($Verify['allow_register_phone_captcha'] ?? null)==1)
@php($themeIncludeAttrs = \App\Services\Theme\BladeRenderer::includeAttributes(array (
  'type' => 'allow_register_phone_captcha',
  'positon' => 'top',
), get_defined_vars()))@php(ob_start())@include('clientarea.includes.verify', ['themeAutoInclude' => false, '__includeAttrs' => $themeIncludeAttrs] + $themeIncludeAttrs)<?= \App\Services\Theme\BladeRenderer::replaceIncludeAttributes(ob_get_clean(), $themeIncludeAttrs) ?>
@endif
                                                <div class="form-group">
                                                    <div class="input-group">
                                                        <input type="text" class="form-control" id="code" name="code"
                                                               placeholder="{{ \App\Services\Theme\BladeRenderer::text((($Lang['please_enter_code'] ?? null) ?? null)) }}" value="{{ \App\Services\Theme\BladeRenderer::text((($Post['code'] ?? null) ?? null)) }}" required>
                                                        <div class="input-group-append">
                                                            <button class="btn btn-primary" type="button" onclick="getCode(this,'register_phone_send','allow_register_phone_captcha')">{{ \App\Services\Theme\BladeRenderer::text((($Lang['get_code'] ?? null) ?? null)) }}</button>
                                                        </div>
                                                    </div>
                                                </div>
                                                <div class="form-group">
                                                    <input type="password" class="form-control" name="password"
                                                           id="emailPwd" placeholder="{{ \App\Services\Theme\BladeRenderer::text((($Lang['please_enter_password'] ?? null) ?? null)) }}" required>
                                                </div>
                                                <div class="form-group">
                                                    <input type="password" class="form-control" name="checkPassword"
                                                           id="emailPwdCheck" placeholder="{{ \App\Services\Theme\BladeRenderer::text((($Lang['please_password_again'] ?? null) ?? null)) }}" required>
                                                </div>
@foreach((($Register['login_register_custom_require'] ?? null) ?? []) as $custom)
                                                <div class="form-group">
                                                    <input type="@if(($custom['name'] ?? null)=='password')password<?php ?>@else<?php ?>text<?php ?>@endif" class="form-control" name="{{ \App\Services\Theme\BladeRenderer::text((($custom['name'] ?? null) ?? null)) }}" id="{{ \App\Services\Theme\BladeRenderer::text((($custom['name'] ?? null) ?? null)) }}" value="{{ \App\Services\Theme\BladeRenderer::text((($Post[($custom['name'] ?? null)] ?? null) ?? null)) }}" placeholder="{{ \App\Services\Theme\BladeRenderer::text((($Register['login_register_custom_require_list'][($custom['name'] ?? null)] ?? null) ?? null)) }}">
                                                </div>
@endforeach
@foreach((($Register['fields'] ?? null) ?? []) as $k => $list)
                                                <div class="form-group">
                                                    <label for="{{ \App\Services\Theme\BladeRenderer::text((($list['id'] ?? null) ?? null)) }}">{{ \App\Services\Theme\BladeRenderer::text((($list['fieldname'] ?? null) ?? null)) }}</label>
@if(($list['fieldtype'] ?? null) == 'dropdown')
                                                    <select name="fields[{{ \App\Services\Theme\BladeRenderer::text((($list['id'] ?? null) ?? null)) }}]" class="form-control ">
@foreach((($list['dropdown_option'] ?? null) ?? []) as $key => $val)
                                                        <option value="{{ \App\Services\Theme\BladeRenderer::text(($key ?? null)) }}" @if((isset($_fields[$key]))) selected @endif>{{ \App\Services\Theme\BladeRenderer::text(($val ?? null)) }} </option>
@endforeach
                                                                </select>
@elseif(($list['fieldtype'] ?? null)=='password')
                                                            <input name="fields[{{ \App\Services\Theme\BladeRenderer::text((($list['id'] ?? null) ?? null)) }}]" type="password" @if((isset($_fields[($list['id'] ?? null)]))) value="{{ \App\Services\Theme\BladeRenderer::text((($_fields[($list['id'] ?? null)] ?? null) ?? null)) }}" @endif<?php ?>class="form-control" placeholder="{{ \App\Services\Theme\BladeRenderer::text((($Lang['custom_password_box'] ?? null) ?? null)) }}" />
@elseif(($list['fieldtype'] ?? null) == 'text' || ($list['fieldtype'] ?? null) == 'link')
                                                            <input name="fields[{{ \App\Services\Theme\BladeRenderer::text((($list['id'] ?? null) ?? null)) }}]" type="text" class="form-control" @if((isset($_fields[($list['id'] ?? null)]))) value="{{ \App\Services\Theme\BladeRenderer::text((($_fields[($list['id'] ?? null)] ?? null) ?? null)) }}" @endif placeholder="{{ \App\Services\Theme\BladeRenderer::text((($list['fieldname'] ?? null) ?? null)) }}" />
@elseif(($list['fieldtype'] ?? null) == 'tickbox')
                                                            <input type="checkbox" name="fields[{{ \App\Services\Theme\BladeRenderer::text((($list['id'] ?? null) ?? null)) }}]" @if((isset($_fields[($list['id'] ?? null)]))) checked @endif>{{ \App\Services\Theme\BladeRenderer::text((($list['fieldname'] ?? null) ?? null)) }}@elseif(($list['fieldtype'] ?? null)=='textarea')
                                                            <textarea name="fields[{{ \App\Services\Theme\BladeRenderer::text((($list['id'] ?? null) ?? null)) }}]" cols="30" rows="10" class="form-control">@if((isset($_fields[($list['id'] ?? null)]))) {{ \App\Services\Theme\BladeRenderer::text((($_fields[($list['id'] ?? null)] ?? null) ?? null)) }} @endif</textarea>
@endif
                                                </div>
@endforeach
@if($setsaler == '2')
                                                <div class="form-group">
                                                    <label for="checkPassword">{{ \App\Services\Theme\BladeRenderer::text((($Lang['sales_representative'] ?? null) ?? null)) }}</label>
                                                    <select name="sale_id" class="form-control">
                                                        <option value="0">{{ \App\Services\Theme\BladeRenderer::text((($Lang['nothing'] ?? null) ?? null)) }}</option>
@foreach(($saler ?? []) as $list)
                                                        <option value="{{ \App\Services\Theme\BladeRenderer::text((($list['id'] ?? null) ?? null)) }}" @if((($Post['sale_id'] ?? null)==($list['id'] ?? null)))selected<?php ?>@endif>{{ \App\Services\Theme\BladeRenderer::text((($list['user_nickname'] ?? null) ?? null)) }} </option>
@endforeach
                                                                </select>
                                                                </div>
@endif
                                                                <div class="mt-3">
                                                            <button class="btn btn-primary py-2 fs-14 btn-block waves-effect waves-light  d-flex justify-content-center align-items-center" type="submit" onclick="if(!beforeSubmit(this)) {return false;}">{{ \App\Services\Theme\BladeRenderer::text((($Lang['register'] ?? null) ?? null)) }}</button>
                                                </div>
                                        </form>
                                    </div>
@endif
                                </div>
                                <div class="mt-5 text-center">
<div class="custom-control custom-checkbox">
  <input type="checkbox" class="custom-control-input" name="agreePrivacy" id="agreePrivacy">
  <label class="custom-control-label" for="agreePrivacy">
                                              {{ \App\Services\Theme\BladeRenderer::text((($Lang['have_read_agree'] ?? null) ?? null)) }}                                            <a href="{{ \App\Services\Theme\BladeRenderer::text(\think\View::safeUrl((($Setting['web_tos_url'] ?? null) ?? null), false)) }}" class="font-weight-medium text-primary"
                                               target="_blank">{{ \App\Services\Theme\BladeRenderer::text((($Lang['terms_service'] ?? null) ?? null)) }}</a>
                                            {{ \App\Services\Theme\BladeRenderer::text((($Lang['ands'] ?? null) ?? null)) }}                                            <a href="{{ \App\Services\Theme\BladeRenderer::text(\think\View::safeUrl((($Setting['web_privacy_url'] ?? null) ?? null), false)) }}" class="font-weight-medium text-primary"
                                               target="_blank">{{ \App\Services\Theme\BladeRenderer::text((($Lang['privacy_policy'] ?? null) ?? null)) }}</a>
                                               </label>
</div>
                                </div>
                                <div class="mt-5 text-center">
                                    <p>{{ \App\Services\Theme\BladeRenderer::text((($Lang['there_already_account'] ?? null) ?? null)) }} <a href="login" class="font-weight-medium text-primary"> {{ \App\Services\Theme\BladeRenderer::text((($Lang['sign_in'] ?? null) ?? null)) }}</a>
                                    </p>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
@if(($Setting['login_footer'] ?? null))
    <div class="text-center">{{ \App\Services\Theme\BladeRenderer::text((($Setting['login_footer'] ?? null) ?? null)) }}</div>
@endif
</div>
<script src="@themeAsset('assets/js/public.js', '../')"></script>
<script>
    function beforeSubmit(_this)
    {
    var is_checked = $('#agreePrivacy:checked')
    if(is_checked.length == 0)
    {
    toastr.error('{!! \think\View::scriptString((($Lang['check_privacy'] ?? null) ?? null)) !!}');
    return false;
    }
    $(_this).parents('form').submit();
    }
</script><?php if ($themeAutoInclude ?? false) include \App\Services\Theme\BladeRenderer::compiledLayout('clientarea.footer'); ?>
