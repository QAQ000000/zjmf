@extends($themeLayout ?? 'clientarea.layouts.fragment')
@section('content')

@if($ErrorMsg)
@include('clientarea.error.alert', ['value' => ($ErrorMsg ?? '')])
@endif()
@if($SuccessMsg)
@include('clientarea.error.notifications', ['value' => ($SuccessMsg ?? '')])
@endif()

@if(($CustomDepot['tfs'] ?? null) != '1')
<script src="@themeAsset('assets/js/public.js', '../')" type="text/javascript"></script>
@else()
<script src="@themeAsset('assets/js/publictfs.js', '../')" type="text/javascript"></script>
<script src="@themeAsset('assets/js/crypto-js.min.js', '../')" type="text/javascript"></script>
@endif()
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
@else()
@if(($CustomDepot['LoginBackground'] ?? null))
body{
    background: url({{ (($CustomDepot['LoginBackground'] ?? null) ?? null) }})no-repeat left top / 100% 1400px;
    background-size: cover;
    opacity:1;
    background-attachment: fixed;
}
@else()
@endif()
@endif()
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
    var mk = '{!! \App\Services\Theme\ThemeOutput::jsFragment((($Setting['msfntk'] ?? null) ?? null)) !!}';
</script>
<div class="container-fluid p-0">
<div class="row no-gutters">
        <div class="col-xl-12">
            <div class="auth-full-page-content">
                <div class="login_right mx-auto">
                    <div class="d-flex flex-column h-100">
                        <div class="item">
                            <p class="text-left">{{ (($Setting['company_name'] ?? null) ?? null) }}账号注册</p>
                        </div>
                        <div class="qrebg">
                            <ul class="affs-nav nav nav-tabs nav-tabs-custom nav-justified" role="tablist">
@if(($Register['allow_register_phone'] ?? null))
                                <li class="nav-item">
                                    <a class="nav-link fs-14 bg-transparent @if(($Get['action'] ?? null)=="phone" || !($Get['action'] ?? null))active{{ '' }}@endif()" data-toggle="tab" href="#phone" role="tab" aria-selected="false"> {{ (($Lang['mobile_registration'] ?? null) ?? null) }}</a>
                                </li>
@endif()
@if(($Register['allow_register_email'] ?? null))
                                <li class="nav-item">
                                    <a class="nav-link fs-14 bg-transparent @if((($Register['allow_register_email'] ?? null) && !($Register['allow_register_phone'] ?? null)) || ($Get['action'] ?? null)=="email")active{{ '' }}@endif()" data-toggle="tab" href="#email" role="tab" aria-selected="true">{{ (($Lang['email_registration'] ?? null) ?? null) }}</a>
                                </li>
@endif()
                            </ul>
                            <div class="mt-4">
                                <div class="tab-content">
@if(($Register['allow_register_email'] ?? null))
                                    <div id="email" class="tab-pane @if((($Register['allow_register_email'] ?? null) && !($Register['allow_register_phone'] ?? null)) || ($Get['action'] ?? null)=="email")active{{ '' }}@endif()" role="tabpanel">
                                        <form class="needs-validation" novalidate method="post" action="/register?action=email" @if(($CustomDepot['tfs'] ?? null) != '1')@else()onsubmit="encryptPass('phonePwd');encryptPass('phonePwdCheck');" @endif()>
                                            <div class="form-group">
                                                <input type="text" class="form-control" id="emailInp" name="email"
                                                       placeholder="{{ (($Lang['please_input_email'] ?? null) ?? null) }}" value="{{ (($Post['email'] ?? null) ?? null) }}" required>
                                                <div class="invalid-feedback">{{ (($Lang['please_input_email'] ?? null) ?? null) }}</div>
                                            </div>
@if(($Verify['allow_register_email_captcha'] ?? null)==1)
@include('clientarea.includes.verify', ['type' => 'allow_register_email_captcha', 'positon' => 'top'])
@endif()
@if(($Register['allow_email_register_code'] ?? null)==1)
                                            <div class="form-group">
                                                <div class="input-group">
                                                    <input type="text" class="form-control" id="code" name="code"
                                                           placeholder="{{ (($Lang['please_enter_code'] ?? null) ?? null) }}" value="{{ (($Post['code'] ?? null) ?? null) }}" required>
                                                    <div class="input-group-append">
                                                        <button class="btn btn-primary" type="button" onclick="getCode(this,'register_email_send','allow_register_email_captcha')">{{ (($Lang['get_code'] ?? null) ?? null) }}</button>
                                                    </div>
                                                </div>
                                            </div>
@endif()
                                            <div class="form-group">
                                                <input type="password" class="form-control" name="password"
                                                       id="emailPwd" placeholder="{{ (($Lang['please_enter_password'] ?? null) ?? null) }}" required>
                                            </div>
                                            <div class="form-group">
                                                <input type="password" class="form-control" name="checkPassword"
                                                       id="emailPwdCheck" placeholder="{{ (($Lang['please_password_again'] ?? null) ?? null) }}" required>
                                            </div>
@foreach((($Register['login_register_custom_require'] ?? null) ?? []) as $custom)
                                            <div class="form-group">
                                                <input type="@if(($custom['name'] ?? null)=='password')password{{ '' }}@else()text{{ '' }}@endif()" class="form-control" name="{{ (($custom['name'] ?? null) ?? null) }}" id="{{ (($custom['name'] ?? null) ?? null) }}" value="{{ (($Post[($custom['name'] ?? null)] ?? null) ?? null) }}" placeholder="{{ (($Register['login_register_custom_require_list'][($custom['name'] ?? null)] ?? null) ?? null) }}">
                                            </div>
@endforeach()
@foreach((($Register['fields'] ?? null) ?? []) as $k => $list)
                                            <div class="form-group">
                                                <label for="{{ (($list['id'] ?? null) ?? null) }}">{{ (($list['fieldname'] ?? null) ?? null) }}</label>
@if(($list['fieldtype'] ?? null) == 'dropdown')
                                                <!-- 下拉 -->
                                                <select name="fields[{{ (($list['id'] ?? null) ?? null) }}]" class="form-control ">
@foreach((($list['dropdown_option'] ?? null) ?? []) as $key => $val)
                                                    <option value="{{ ($key ?? null) }}" @if((isset($_fields[$key]))) selected @endif()>{{ ($val ?? null) }} </option>
@endforeach()
                                                            </select>
@elseif(($list['fieldtype'] ?? null)=='password')
                                                        <input name="fields[{{ (($list['id'] ?? null) ?? null) }}]" type="password" @if((isset($_fields[($list['id'] ?? null)]))) value="{{ (($_fields[($list['id'] ?? null)] ?? null) ?? null) }}" @endif()class="form-control" placeholder="{{ (($Lang['custom_password_box'] ?? null) ?? null) }}" />
@elseif(($list['fieldtype'] ?? null) == 'text' || ($list['fieldtype'] ?? null) == 'link')
                                                        <input name="fields[{{ (($list['id'] ?? null) ?? null) }}]" type="text" class="form-control" @if((isset($_fields[($list['id'] ?? null)]))) value="{{ (($_fields[($list['id'] ?? null)] ?? null) ?? null) }}" @endif() placeholder="{{ (($list['fieldname'] ?? null) ?? null) }}" />
@elseif(($list['fieldtype'] ?? null) == 'tickbox')
                                                        <input type="checkbox" name="fields[{{ (($list['id'] ?? null) ?? null) }}]" @if((isset($_fields[($list['id'] ?? null)]))) checked @endif()>{{ (($list['fieldname'] ?? null) ?? null) }}@elseif(($list['fieldtype'] ?? null)=='textarea')
                                                        <textarea name="fields[{{ (($list['id'] ?? null) ?? null) }}]" cols="30" rows="10" class="form-control">@if((isset($_fields[($list['id'] ?? null)]))) {{ (($_fields[($list['id'] ?? null)] ?? null) ?? null) }} @endif()</textarea>
@endif()
                                            </div>
@endforeach()
@if($setsaler == '2')
                                            <div class="form-group">
                                                <label for="checkPassword">{{ (($Lang['sales_representative'] ?? null) ?? null) }}</label>
                                                <select name="sale_id" class="form-control">
                                                    <option value="0">{{ (($Lang['nothing'] ?? null) ?? null) }}</option>
@foreach(($saler ?? []) as $list)
                                                    <option @if(($list['id'] ?? null)==($Post['id'] ?? null))selected{{ '' }}@endif() value="{{ (($list['id'] ?? null) ?? null) }}">{{ (($list['user_nickname'] ?? null) ?? null) }}</option>
@endforeach()
                                                </select>
                                            </div>
@endif()
                                            <div class="mt-3">
                                                <button class="btn btn-primary py-2 fs-14 btn-block waves-effect waves-light  d-flex justify-content-center align-items-center"
                                                        type="submit" onclick="if(!beforeSubmit(this)){ return false;}">{{ (($Lang['register'] ?? null) ?? null) }}</button>
                                            </div>
                                        </form>
                                    </div>
@endif()
@if(($Register['allow_register_phone'] ?? null))
                                    <div id="phone" class="tab-pane @if(($Get['action'] ?? null)=="phone" || !($Get['action'] ?? null))active{{ '' }}@endif()" role="tabpanel">
                                        <form class="needs-validation" novalidate method="post" action="/register?action=phone" @if(($CustomDepot['tfs'] ?? null) != '1')@else()onsubmit="encryptPass('emailPwd');encryptPass('emailPwdCheck');" @endif()>
                                            <div class="form-group">
                                                <div class="input-group">
@if(($Register['allow_login_register_sms_global'] ?? null)==1)
                                                    <div class="input-group-prepend">
                                                        <select class="form-control select2 select2-hidden-accessible" data-select2-id="1" tabindex="-1" aria-hidden="true" name="phone_code" value="{{ (($Post['phone_code'] ?? null) ?? null) }}" id="phoneCodeSel">
@foreach(($SmsCountry ?? []) as $list)
                                                            <option value="{{ (($list['phone_code'] ?? null) ?? null) }}" @if(($list['phone_code'] ?? null)=="+86")selected @endif()>
                                                                    {{ (($list['link'] ?? null) ?? null) }}                                                                    </option>
@endforeach()
                                                                    </select>
                                                                    </div>
                                                                    @endif()
                                                                    <input type="text" class="form-control" id="phoneInp" name="phone" placeholder="{{ (($Lang['please_enter_your_mobile_phone_number'] ?? null) ?? null) }}" value="{{ (($Post['phone'] ?? null) ?? null) }}" required>
                                                    </div>
                                                </div>
@if(($Verify['allow_register_phone_captcha'] ?? null)==1)
@include('clientarea.includes.verify', ['type' => 'allow_register_phone_captcha', 'positon' => 'top'])
@endif()
                                                <div class="form-group">
                                                    <div class="input-group">
                                                        <input type="text" class="form-control" id="code" name="code"
                                                               placeholder="{{ (($Lang['please_enter_code'] ?? null) ?? null) }}" value="{{ (($Post['code'] ?? null) ?? null) }}" required>
                                                        <div class="input-group-append">
                                                            <button class="btn btn-primary" type="button" onclick="getCode(this,'register_phone_send','allow_register_phone_captcha')">{{ (($Lang['get_code'] ?? null) ?? null) }}</button>
                                                        </div>
                                                    </div>
                                                </div>
                                                <div class="form-group">
                                                    <input type="password" class="form-control" name="password"
                                                           id="emailPwd" placeholder="{{ (($Lang['please_enter_password'] ?? null) ?? null) }}" required>
                                                </div>
                                                <div class="form-group">
                                                    <input type="password" class="form-control" name="checkPassword"
                                                           id="emailPwdCheck" placeholder="{{ (($Lang['please_password_again'] ?? null) ?? null) }}" required>
                                                </div>
@foreach((($Register['login_register_custom_require'] ?? null) ?? []) as $custom)
                                                <div class="form-group">
                                                    <input type="@if(($custom['name'] ?? null)=='password')password{{ '' }}@else()text{{ '' }}@endif()" class="form-control" name="{{ (($custom['name'] ?? null) ?? null) }}" id="{{ (($custom['name'] ?? null) ?? null) }}" value="{{ (($Post[($custom['name'] ?? null)] ?? null) ?? null) }}" placeholder="{{ (($Register['login_register_custom_require_list'][($custom['name'] ?? null)] ?? null) ?? null) }}">
                                                </div>
@endforeach()
@foreach((($Register['fields'] ?? null) ?? []) as $k => $list)
                                                <div class="form-group">
                                                    <label for="{{ (($list['id'] ?? null) ?? null) }}">{{ (($list['fieldname'] ?? null) ?? null) }}</label>
@if(($list['fieldtype'] ?? null) == 'dropdown')
                                                    <select name="fields[{{ (($list['id'] ?? null) ?? null) }}]" class="form-control ">
@foreach((($list['dropdown_option'] ?? null) ?? []) as $key => $val)
                                                        <option value="{{ ($key ?? null) }}" @if((isset($_fields[$key]))) selected @endif()>{{ ($val ?? null) }} </option>
@endforeach()
                                                                </select>
@elseif(($list['fieldtype'] ?? null)=='password')
                                                            <input name="fields[{{ (($list['id'] ?? null) ?? null) }}]" type="password" @if((isset($_fields[($list['id'] ?? null)]))) value="{{ (($_fields[($list['id'] ?? null)] ?? null) ?? null) }}" @endif()class="form-control" placeholder="{{ (($Lang['custom_password_box'] ?? null) ?? null) }}" />
@elseif(($list['fieldtype'] ?? null) == 'text' || ($list['fieldtype'] ?? null) == 'link')
                                                            <input name="fields[{{ (($list['id'] ?? null) ?? null) }}]" type="text" class="form-control" @if((isset($_fields[($list['id'] ?? null)]))) value="{{ (($_fields[($list['id'] ?? null)] ?? null) ?? null) }}" @endif() placeholder="{{ (($list['fieldname'] ?? null) ?? null) }}" />
@elseif(($list['fieldtype'] ?? null) == 'tickbox')
                                                            <input type="checkbox" name="fields[{{ (($list['id'] ?? null) ?? null) }}]" @if((isset($_fields[($list['id'] ?? null)]))) checked @endif()>{{ (($list['fieldname'] ?? null) ?? null) }}@elseif(($list['fieldtype'] ?? null)=='textarea')
                                                            <textarea name="fields[{{ (($list['id'] ?? null) ?? null) }}]" cols="30" rows="10" class="form-control">@if((isset($_fields[($list['id'] ?? null)]))) {{ (($_fields[($list['id'] ?? null)] ?? null) ?? null) }} @endif()</textarea>
@endif()
                                                </div>
@endforeach()
@if($setsaler == '2')
                                                <div class="form-group">
                                                    <label for="checkPassword">{{ (($Lang['sales_representative'] ?? null) ?? null) }}</label>
                                                    <select name="sale_id" class="form-control">
                                                        <option value="0">{{ (($Lang['nothing'] ?? null) ?? null) }}</option>
@foreach(($saler ?? []) as $list)
                                                        <option value="{{ (($list['id'] ?? null) ?? null) }}" @if((($Post['sale_id'] ?? null)==($list['id'] ?? null)))selected{{ '' }}@endif()>{{ (($list['user_nickname'] ?? null) ?? null) }} </option>
@endforeach()
                                                                </select>
                                                                </div>
@endif()
                                                                <div class="mt-3">
                                                            <button class="btn btn-primary py-2 fs-14 btn-block waves-effect waves-light  d-flex justify-content-center align-items-center" type="submit" onclick="if(!beforeSubmit(this)) {return false;}">{{ (($Lang['register'] ?? null) ?? null) }}</button>
                                                </div>
                                        </form>
                                    </div>
@endif()
                                </div>
                                <div class="mt-5 text-center">
<div class="custom-control custom-checkbox">
  <input type="checkbox" class="custom-control-input" name="agreePrivacy" id="agreePrivacy">
  <label class="custom-control-label" for="agreePrivacy">
                                              {{ (($Lang['have_read_agree'] ?? null) ?? null) }}                                            <a href="{{ \App\Services\Theme\ThemeOutput::url((($Setting['web_tos_url'] ?? null) ?? null), false) }}" class="font-weight-medium text-primary"
                                               target="_blank">{{ (($Lang['terms_service'] ?? null) ?? null) }}</a>
                                            {{ (($Lang['ands'] ?? null) ?? null) }}                                            <a href="{{ \App\Services\Theme\ThemeOutput::url((($Setting['web_privacy_url'] ?? null) ?? null), false) }}" class="font-weight-medium text-primary"
                                               target="_blank">{{ (($Lang['privacy_policy'] ?? null) ?? null) }}</a>
                                               </label>
</div>
                                </div>
                                <div class="mt-5 text-center">
                                    <p>{{ (($Lang['there_already_account'] ?? null) ?? null) }} <a href="login" class="font-weight-medium text-primary"> {{ (($Lang['sign_in'] ?? null) ?? null) }}</a>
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
    <div class="text-center">{{ (($Setting['login_footer'] ?? null) ?? null) }}</div>
@endif()
</div>
<script src="@themeAsset('assets/js/public.js', '../')"></script>
<script>
    function beforeSubmit(_this)
    {
    var is_checked = $('#agreePrivacy:checked')
    if(is_checked.length == 0)
    {
    toastr.error('{!! \App\Services\Theme\ThemeOutput::jsFragment((($Lang['check_privacy'] ?? null) ?? null)) !!}');
    return false;
    }
    $(_this).parents('form').submit();
    }
</script>
@endsection
