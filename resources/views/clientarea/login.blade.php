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
<link rel="stylesheet" href="@themeAsset('assets_custom/login/css/user.css', '../')">
@if(($CustomDepot['tfs'] ?? null) != '1')
<script src="@themeAsset('assets/js/public.js', '../')?compat=4bc8738d6859" type="text/javascript"></script>
@else
<script src="@themeAsset('assets/js/publictfs.js', '../')?compat=4bc8738d6859" type="text/javascript"></script>
<script src="@themeAsset('assets/js/crypto-js.min.js', '../')" type="text/javascript"></script>
@endif
<script type="text/javascript">
var mk = '{!! \think\View::scriptString((($Setting['msfntk'] ?? null) ?? null)) !!}';
</script>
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
.logint{
    position: absolute;
    left:50%;
    top:45%;
    transform: translate(-50%, -50%);
}
@media (max-width:768px) {
.logint {
    position: unset;
    left: 0;
    top: 0;
    transform: none;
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
.QRLoginSwitchDiv .intervalDiv{
    display: none;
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
@else<?php ?>@endif
@if(($CustomDepot['PhoneBackground'] ?? null))
@media screen and (max-width:768px) {
    body{
        background: url({{ \App\Services\Theme\BladeRenderer::text((($CustomDepot['PhoneBackground'] ?? null) ?? null)) }})no-repeat left top / 100% 1400px;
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
    <div class="widthLimit ng-scope zdlogin">
        <div id="loginAdv" class="ng-scope">
            <div>
                <div class="pep-ad-img" data-mod-name="pep-ad-img">
                    <div>
                        <div class="pep-ad-img-wrapper">
                            <a class="pep-smart-recommend-img-card" href="">
                                <img class="portal-smart-recommends-card-title" src="@themeAsset('assets/images/loginleft.png', '../')">
                            </a>
                        </div>
                    </div>
                </div>
            </div>
        </div>
        <div class="loginDiv ng-scope">
            <div class="QRLoginSwitchDiv ng-scope">
@if(($Login['allow_login_phone'] ?? null)==1)
                <div class="accountLogin">
                    <div class="ng-binding selectedType">{{ \App\Services\Theme\BladeRenderer::text((($Lang['mobile_login'] ?? null) ?? null)) }}</div>
                </div>
@endif
                <div class="intervalDiv"></div>
@if(($Login['allow_login_email'] ?? null) || ($Login['allow_id'] ?? null)==1)
                <div id="IAMLinkDiv" class="QRLogin">
                    <div class="ng-binding @if(($Login['allow_login_phone'] ?? null)==0)selectedType<?php ?>@endif"> @if(($Login['allow_id'] ?? null)==1){{ \App\Services\Theme\BladeRenderer::text((($Lang['id_login'] ?? null) ?? null)) }}@endif @if(($Login['allow_login_email'] ?? null) && ($Login['allow_id'] ?? null)==1) / @endif @if(($Login['allow_login_email'] ?? null)){{ \App\Services\Theme\BladeRenderer::text((($Lang['email_login'] ?? null) ?? null)) }}@endif</div>
                </div>
@endif
            </div>
            <div id="hwLoginDivId" class="">
@if(($Login['allow_login_email'] ?? null) || ($Login['allow_id'] ?? null))
                <div id="email" class="ng-hide @if((($Login['allow_login_phone'] ?? null)==0 && (($Login['allow_login_email'] ?? null) == 1  || ($Login['allow_id'] ?? null) == 1)) || ($Get['action'] ?? null)=="email")active<?php ?>@endif" role="tabpanel"">
                    <form method="post" action="/login?action=email" @if(($CustomDepot['tfs'] ?? null) != '1')@else<?php ?>onsubmit="return encryptPass('emailPwdInp');" @endif>
                        <div class="loginFormDiv">
                            <div class="inputField" style="position:relative">
                                <input type="text" class="iam-input-text ng-pristine ng-untouched ng-valid ng-valid-maxlength" id="emailInp" name="email" value="{{ \App\Services\Theme\BladeRenderer::text((($Post['email'] ?? null) ?? null)) }}" placeholder="{{ \App\Services\Theme\BladeRenderer::text((($Lang['please_enter_your'] ?? null) ?? null)) }}@if(($Login['allow_login_email'] ?? null)){{ \App\Services\Theme\BladeRenderer::text((($Lang['mailbox'] ?? null) ?? null)) }}@if(($Login['allow_id'] ?? null)==1){{ \App\Services\Theme\BladeRenderer::text((($Lang['ors'] ?? null) ?? null)) }}@endif<?php ?>@endif<?php ?>@if(($Login['allow_id'] ?? null)==1)ID<?php ?>@endif">
                            </div>
                            <div class="inputField pwdInputField">
                                <input type="password" class="iam-input-text ng-pristine ng-untouched ng-valid ng-valid-maxlength" id="emailPwdInp" name="password" placeholder="{{ \App\Services\Theme\BladeRenderer::text((($Lang['please_enter_password'] ?? null) ?? null)) }}">
                            </div>
                        </div>
@if(($Login['allow_login_email_captcha'] ?? null)==1 && ($Login['is_captcha'] ?? null)==1)
@php($themeIncludeAttrs = \App\Services\Theme\BladeRenderer::includeAttributes(array (
  'type' => 'allow_login_email_captcha',
  'positon' => 'top',
), get_defined_vars()))@php(ob_start())@include('clientarea.includes.verify', ['themeAutoInclude' => false, '__includeAttrs' => $themeIncludeAttrs] + $themeIncludeAttrs)<?= \App\Services\Theme\BladeRenderer::replaceIncludeAttributes(ob_get_clean(), $themeIncludeAttrs) ?>
@endif
                        <div class="buttonAreaDiv">
                            <div id="buttonArea">
                                <div class="@if(($CustomDepot['LoginBtn'] ?? null) != '1')zdbtn loginBtn<?php ?>@else<?php ?>zdbtn loginBtn loginBtnDisabled ng-hide<?php ?>@endif">
@if(($Login['second_verify_action_home_login'] ?? null)==1)
                                    <button class="ng-binding align-items-center" type="button" onclick="loginBefore('email');">{{ \App\Services\Theme\BladeRenderer::text((($Lang['sign_in'] ?? null) ?? null)) }}</button>
@else
                                    <button class="ng-binding align-items-center" type="submit">{{ \App\Services\Theme\BladeRenderer::text((($Lang['sign_in'] ?? null) ?? null)) }}</button>
@endif
                                </div>
                                <div class="@if(($CustomDepot['LoginBtn'] ?? null) != '1')zdbt loginBtn loginBtnDisabled ng-hide<?php ?>@else<?php ?>zdbt loginBtn loginBtnDisabled<?php ?>@endif">
                                    <span class="ng-binding">{{ \App\Services\Theme\BladeRenderer::text((($Lang['sign_in'] ?? null) ?? null)) }}</span>
                                </div>
                            </div>
                        </div>
                    </form>
                </div>
@endif
@if(($Login['allow_login_phone'] ?? null))
                <div id="phone">
                    <form method="post" action="/login?action=phone" @if(($CustomDepot['tfs'] ?? null) != '1')@else<?php ?>onsubmit="return encryptPass('phonePwdInp');" @endif>
                        <div class="loginFormDiv">
@if(($Login['allow_login_register_sms_global'] ?? null)==1)
                            <div class="guobie">
                                <select class="form-control iam-input-text select2 select2-hidden-accessible"
                                        data-select2-id="1" tabindex="-1" aria-hidden="true"
                                        name="phone_code" value="{{ \App\Services\Theme\BladeRenderer::text((($Post['phone_code'] ?? null) ?? null)) }}" id="phoneCodeSel">
@foreach(($SmsCountry ?? []) as $list)
                                    <option value="{{ \App\Services\Theme\BladeRenderer::text((($list['phone_code'] ?? null) ?? null)) }}" @if(($list['phone_code'] ?? null)=="+86")selected @endif>
                                            {{ \App\Services\Theme\BladeRenderer::text((($list['link'] ?? null) ?? null)) }}                                            </option>
@endforeach
                                            </select>
                                            </div>
@endif
                                            <div class="inputField @if(($Login['allow_login_register_sms_global'] ?? null)==1)gbjj<?php ?>@endif">
                                        <input type="text" class="iam-input-text ng-pristine ng-untouched ng-valid ng-valid-maxlength" id="phoneInp" name="phone" value="{{ \App\Services\Theme\BladeRenderer::text((($Post['phone'] ?? null) ?? null)) }}" placeholder="{{ \App\Services\Theme\BladeRenderer::text((($Lang['please_enter_your_mobile_phone_number'] ?? null) ?? null)) }}" maxlength="255" autocomplete="off">
                            </div>
                            <div class="inputField pwdInputField allow_login_phone_captcha">
                                <input type="password" class="iam-input-text ng-pristine ng-untouched ng-valid ng-valid-maxlength" id="phonePwdInp" name="password" placeholder="{{ \App\Services\Theme\BladeRenderer::text((($Lang['please_enter_password'] ?? null) ?? null)) }}" maxlength="128" autocomplete="new-password">
                            </div>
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
                        <div class="inputField pwdInputField zdjj allow_login_code_captcha">
                            <input type="text" class="iam-input-text ng-pristine ng-untouched ng-valid ng-valid-maxlength captcha" id="phoneCodeInp" name="code" value="{{ \App\Services\Theme\BladeRenderer::text((($Post['code'] ?? null) ?? null)) }}" placeholder="{{ \App\Services\Theme\BladeRenderer::text((($Lang['please_enter_code'] ?? null) ?? null)) }}">
                            <div class="input-group-append" style="height:46px;">
                                <button class="btn btn-primary" type="button" onclick="getCode(this,'login_send','allow_login_code_captcha')">{{ \App\Services\Theme\BladeRenderer::text((($Lang['get_code'] ?? null) ?? null)) }}</button>
                            </div>
                        </div>
                        <div class="buttonAreaDiv">
                            <div id="button">
                                <div class="@if(($CustomDepot['LoginBtn'] ?? null) != '1')zdbtn loginBtn<?php ?>@else<?php ?>zdbtn loginBtn loginBtnDisabled ng-hide<?php ?>@endif">
@if(($Login['second_verify_action_home_login'] ?? null)==1)
                                    <button class="ng-binding align-items-center allow_login_phone_captcha" type="button" onclick="loginBefore('phone');">{{ \App\Services\Theme\BladeRenderer::text((($Lang['sign_in'] ?? null) ?? null)) }}</button>
                                    <button class="ng-binding align-items-center allow_login_code_captcha" type="submit">{{ \App\Services\Theme\BladeRenderer::text((($Lang['sign_in'] ?? null) ?? null)) }}</button>
@else
                                    <button class="ng-binding" type="submit">{{ \App\Services\Theme\BladeRenderer::text((($Lang['sign_in'] ?? null) ?? null)) }}</button>
@endif
                                </div>
                                <div class="@if(($CustomDepot['LoginBtn'] ?? null) != '1')zdbt loginBtn loginBtnDisabled ng-hide<?php ?>@else<?php ?>zdbt loginBtn loginBtnDisabled<?php ?>@endif">
                                    <span class="ng-binding">{{ \App\Services\Theme\BladeRenderer::text((($Lang['sign_in'] ?? null) ?? null)) }}</span>
                                </div>
                            </div>
                        </div>
                    </form>
                </div>
@endif
                <div id="bottomBtns">
                    <div class="forgetPwdLink commonLinkDiv">
                        <span class="hwid-link hwid-link-primary">
                            <a href="register" class="hwid-text-container hwid-link-login">{{ \App\Services\Theme\BladeRenderer::text((($Lang['register_now'] ?? null) ?? null)) }}</a>
                        </span>
                    </div>
                    <div class="forgetPwdLink commonLinkDiv">
                        <a href="pwreset">
                            <span class="loginswap loginBottomColor ng-binding">{{ \App\Services\Theme\BladeRenderer::text((($Lang['forget_the_password'] ?? null) ?? null)) }}</span>
                        </a>
                    </div>
                    <div id="iamCheckArea" class="checkboxDiv checkArea ">
                        <span onclick="phoneCheck(this,'allow_login_phone_captcha')" class="ng-binding" @if(($Get['action'] ?? null)=="phone_code") style="display:none;" @endif>
                              {{ \App\Services\Theme\BladeRenderer::text((($Lang['verification_code_login'] ?? null) ?? null)) }} 》
                              </span>
                              <span onclick="phoneCheck(this,'allow_login_code_captcha')" class="ng-binding" @if(($Get['action'] ?? null)!="phone_code") style="display:none;" @endif>
                              {{ \App\Services\Theme\BladeRenderer::text((($Lang['password_login'] ?? null) ?? null)) }} 》
                              </span>
                        </div>
                    </div>
@if($Oauth)
                              <div class="otherLoginWays">
                            <div class="otherLoginTip">
                                <span class="ng-binding">{{ \App\Services\Theme\BladeRenderer::text((($Lang['use_other_login'] ?? null) ?? null)) }}</span>
                            </div>
                            <div class="mt-4 text-center">
                                <ul class="list-inline">
@foreach(($Oauth ?? []) as $list)
                                    <li class="list-inline-item">
                                        <a href="{{ \App\Services\Theme\BladeRenderer::text(\think\View::safeUrl((($list['url'] ?? null) ?? null), false)) }}" class="social-list-item text-white" target="blank">
                                            {{ \App\Services\Theme\BladeRenderer::text((($list['img'] ?? null) ?? null)) }}                                        </a>
                                    </li>
@endforeach
                                </ul>
                            </div>
                    </div>
@endif
                </div>
            </div>
        </div>
    </div>
@if(($Login['second_verify_action_home_login'] ?? null)==1)
    <div class="modal" id="secondVerifyModal" tabindex="-1" role="dialog" aria-labelledby="secondVerifyModal" aria-hidden="true">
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
                            <label class="col-sm-2 col-form-label text-right">{{ \App\Services\Theme\BladeRenderer::text((($Lang['verification_method'] ?? null) ?? null)) }}</label>
                            <div class="col-sm-6">
                                <select class="form-control" class="second_type" name="type" id="secondVerifyType">
                                </select>
                            </div>
                        </div>
                        <div class="form-group row mb-0">
                            <label class="col-sm-2 col-form-label text-right">{{ \App\Services\Theme\BladeRenderer::text((($Lang['verification_code'] ?? null) ?? null)) }}</label>
                            <div class="col-sm-7">
                                <div class="input-group">
                                    <input type="text" name="code" id="secondVerifyCode" class="iam-input-text ng-pristine ng-untouched ng-valid ng-valid-maxlength captcha" placeholder="{{ \App\Services\Theme\BladeRenderer::text((($Lang['please_enter_code'] ?? null) ?? null)) }}" />
                                    <div class="input-group-append" style="height:46px;" id="getCodeBox">
                                        <button class="btn btn-primary" type="button" onclick="getCode(this,'login/second_verify_send')" type="button">{{ \App\Services\Theme\BladeRenderer::text((($Lang['get_code'] ?? null) ?? null)) }}</button>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </form>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-outline-light" data-dismiss="modal">{{ \App\Services\Theme\BladeRenderer::text((($Lang['cancel'] ?? null) ?? null)) }}</button>
                    <button type="button" class="btn btn-primary mr-2" id="secondVerifySubmit" style="width: 10%;">{{ \App\Services\Theme\BladeRenderer::text((($Lang['determine'] ?? null) ?? null)) }}</button>
                </div>
            </div>
        </div>
    </div>
@endif
@if(($CustomDepot['LoginBtn'] ?? null) != '1')@else
    <script src="@themeAsset('assets_custom/login/js/common.js', '../')" type="text/javascript"></script>
@endif
    <script src="@themeAsset('assets_custom/login/js/key.js', '../')" type="text/javascript"></script>
    <script type="text/javascript">
@if(($Get['action'] ?? null)=="phone_code") 
        phoneCheck("","allow_login_phone_captcha")
@else 
        phoneCheck("","allow_login_code_captcha")
@endif
    </script><?php if ($themeAutoInclude ?? false) include \App\Services\Theme\BladeRenderer::compiledLayout('clientarea.footer'); ?>
