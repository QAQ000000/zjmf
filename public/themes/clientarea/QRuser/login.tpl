
{if $ErrorMsg}
{include file="error/alert" value="$ErrorMsg"}
{/if}
{if $SuccessMsg}
{include file="error/notifications" value="$SuccessMsg"}
{/if}
<link rel="stylesheet" href="../themes/clientarea/QRuser/assets_custom/login/css/user.css">
{if $CustomDepot.tfs != '1'}
<script src="../themes/clientarea/QRuser/assets/js/public.js?compat=4bc8738d6859" type="text/javascript"></script>
{else/}
<script src="../themes/clientarea/QRuser/assets/js/publictfs.js?compat=4bc8738d6859" type="text/javascript"></script>
<script src="../themes/clientarea/QRuser/assets/js/crypto-js.min.js" type="text/javascript"></script>
{/if}
<script type="text/javascript">
var mk = '{$Setting.msfntk}';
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
{if $Login.allow_login_phone==0}
.ng-hide{
    display: block!important;
}
#email{
    display: block!important;
}
.checkboxDiv,.checkArea{
    display: none;
}
{else/}
{/if}
.QRLoginSwitchDiv .intervalDiv{
    display: none;
}
{if $Night}
{else/}
{if $CustomDepot.LoginBackground}
body{
    background: url({$CustomDepot.LoginBackground})no-repeat left top / 100% 1400px;
    background-size: cover;
    opacity:1;
    background-attachment: fixed;
}
{else/}{/if}
{if $CustomDepot.PhoneBackground}
@media screen and (max-width:768px) {
    body{
        background: url({$CustomDepot.PhoneBackground})no-repeat left top / 100% 1400px;
        background-size: cover;
        opacity:1;
        background-attachment: fixed;
    }
}
{else/}
{/if}
{/if}
</style>
<div id="content">
    <div class="widthLimit ng-scope zdlogin">
        <div id="loginAdv" class="ng-scope">
            <div>
                <div class="pep-ad-img" data-mod-name="pep-ad-img">
                    <div>
                        <div class="pep-ad-img-wrapper">
                            <a class="pep-smart-recommend-img-card" href="">
                                <img class="portal-smart-recommends-card-title" src="../themes/clientarea/QRuser/assets/images/loginleft.png">
                            </a>
                        </div>
                    </div>
                </div>
            </div>
        </div>
        <div class="loginDiv ng-scope">
            <div class="QRLoginSwitchDiv ng-scope">
{if $Login.allow_login_phone==1}
                <div class="accountLogin">
                    <div class="ng-binding selectedType">{$Lang.mobile_login}</div>
                </div>
{/if}
                <div class="intervalDiv"></div>
{if $Login.allow_login_email || $Login.allow_id==1}
                <div id="IAMLinkDiv" class="QRLogin">
                    <div class="ng-binding {if $Login.allow_login_phone==0}selectedType{/if}"> {if $Login.allow_id==1}{$Lang.id_login}{/if} {if $Login.allow_login_email && $Login.allow_id==1} / {/if} {if $Login.allow_login_email}{$Lang.email_login}{/if}</div>
                </div>
{/if}
            </div>
            <div id="hwLoginDivId" class="">
{if $Login.allow_login_email || $Login.allow_id}
                <div id="email" class="ng-hide {if ($Login.allow_login_phone==0 && ($Login.allow_login_email == 1  || $Login.allow_id == 1)) || $Get.action=="email"}active{/if}" role="tabpanel"">
                    <form method="post" action="/login?action=email" {if $CustomDepot.tfs != '1'}{else/}onsubmit="return encryptPass('emailPwdInp');" {/if}>
                        <div class="loginFormDiv">
                            <div class="inputField" style="position:relative">
                                <input type="text" class="iam-input-text ng-pristine ng-untouched ng-valid ng-valid-maxlength" id="emailInp" name="email" value="{$Post.email}" placeholder="{$Lang.please_enter_your}{if $Login.allow_login_email}{$Lang.mailbox}{if $Login.allow_id==1}{$Lang.ors}{/if}{/if}{if $Login.allow_id==1}ID{/if}">
                            </div>
                            <div class="inputField pwdInputField">
                                <input type="password" class="iam-input-text ng-pristine ng-untouched ng-valid ng-valid-maxlength" id="emailPwdInp" name="password" placeholder="{$Lang.please_enter_password}">
                            </div>
                        </div>
{if $Login.allow_login_email_captcha==1 && $Login.is_captcha==1}
{include file="includes/verify" type="allow_login_email_captcha" positon="top"}
{/if}
                        <div class="buttonAreaDiv">
                            <div id="buttonArea">
                                <div class="{if $CustomDepot.LoginBtn != '1'}zdbtn loginBtn{else/}zdbtn loginBtn loginBtnDisabled ng-hide{/if}">
{if $Login.second_verify_action_home_login==1}
                                    <button class="ng-binding align-items-center" type="button" onclick="loginBefore('email');">{$Lang.sign_in}</button>
{else/}
                                    <button class="ng-binding align-items-center" type="submit">{$Lang.sign_in}</button>
{/if}
                                </div>
                                <div class="{if $CustomDepot.LoginBtn != '1'}zdbt loginBtn loginBtnDisabled ng-hide{else/}zdbt loginBtn loginBtnDisabled{/if}">
                                    <span class="ng-binding">{$Lang.sign_in}</span>
                                </div>
                            </div>
                        </div>
                    </form>
                </div>
{/if}
{if $Login.allow_login_phone}
                <div id="phone">
                    <form method="post" action="/login?action=phone" {if $CustomDepot.tfs != '1'}{else/}onsubmit="return encryptPass('phonePwdInp');" {/if}>
                        <div class="loginFormDiv">
{if $Login.allow_login_register_sms_global==1}
                            <div class="guobie">
                                <select class="form-control iam-input-text select2 select2-hidden-accessible"
                                        data-select2-id="1" tabindex="-1" aria-hidden="true"
                                        name="phone_code" value="{$Post.phone_code}" id="phoneCodeSel">
{foreach $SmsCountry as $list}
                                    <option value="{$list.phone_code}" {if $list.phone_code=="+86" }selected {/if}>
                                            {$list.link}
                                            </option>
{/foreach}
                                            </select>
                                            </div>
{/if}
                                            <div class="inputField {if $Login.allow_login_register_sms_global==1}gbjj{/if}">
                                        <input type="text" class="iam-input-text ng-pristine ng-untouched ng-valid ng-valid-maxlength" id="phoneInp" name="phone" value="{$Post.phone}" placeholder="{$Lang.please_enter_your_mobile_phone_number}" maxlength="255" autocomplete="off">
                            </div>
                            <div class="inputField pwdInputField allow_login_phone_captcha">
                                <input type="password" class="iam-input-text ng-pristine ng-untouched ng-valid ng-valid-maxlength" id="phonePwdInp" name="password" placeholder="{$Lang.please_enter_password}" maxlength="128" autocomplete="new-password">
                            </div>
                        </div>
{if $Login.allow_login_phone_captcha==1 && $Login.is_captcha==1}
{include file="includes/verify" type="allow_login_phone_captcha" positon="top"}
{/if}
{if $Login.allow_login_code_captcha==1 && $Login.is_captcha==1}
{include file="includes/verify" type="allow_login_code_captcha" positon="top"}
{/if}
                        <div class="inputField pwdInputField zdjj allow_login_code_captcha">
                            <input type="text" class="iam-input-text ng-pristine ng-untouched ng-valid ng-valid-maxlength captcha" id="phoneCodeInp" name="code" value="{$Post.code}" placeholder="{$Lang.please_enter_code}">
                            <div class="input-group-append" style="height:46px;">
                                <button class="btn btn-primary" type="button" onclick="getCode(this,'login_send','allow_login_code_captcha')">{$Lang.get_code}</button>
                            </div>
                        </div>
                        <div class="buttonAreaDiv">
                            <div id="button">
                                <div class="{if $CustomDepot.LoginBtn != '1'}zdbtn loginBtn{else/}zdbtn loginBtn loginBtnDisabled ng-hide{/if}">
{if $Login.second_verify_action_home_login==1}
                                    <button class="ng-binding align-items-center allow_login_phone_captcha" type="button" onclick="loginBefore('phone');">{$Lang.sign_in}</button>
                                    <button class="ng-binding align-items-center allow_login_code_captcha" type="submit">{$Lang.sign_in}</button>
{else/}
                                    <button class="ng-binding" type="submit">{$Lang.sign_in}</button>
{/if}
                                </div>
                                <div class="{if $CustomDepot.LoginBtn != '1'}zdbt loginBtn loginBtnDisabled ng-hide{else/}zdbt loginBtn loginBtnDisabled{/if}">
                                    <span class="ng-binding">{$Lang.sign_in}</span>
                                </div>
                            </div>
                        </div>
                    </form>
                </div>
{/if}
                <div id="bottomBtns">
                    <div class="forgetPwdLink commonLinkDiv">
                        <span class="hwid-link hwid-link-primary">
                            <a href="register" class="hwid-text-container hwid-link-login">{$Lang.register_now}</a>
                        </span>
                    </div>
                    <div class="forgetPwdLink commonLinkDiv">
                        <a href="pwreset">
                            <span class="loginswap loginBottomColor ng-binding">{$Lang.forget_the_password}</span>
                        </a>
                    </div>
                    <div id="iamCheckArea" class="checkboxDiv checkArea ">
                        <span onclick="phoneCheck(this,'allow_login_phone_captcha')" class="ng-binding" {if $Get.action=="phone_code" } style="display:none;" {/if}>
                              {$Lang.verification_code_login} 》
                              </span>
                              <span onclick="phoneCheck(this,'allow_login_code_captcha')" class="ng-binding" {if $Get.action!="phone_code" } style="display:none;" {/if}>
                              {$Lang.password_login} 》
                              </span>
                        </div>
                    </div>
{if $Oauth}
                              <div class="otherLoginWays">
                            <div class="otherLoginTip">
                                <span class="ng-binding">{$Lang.use_other_login}</span>
                            </div>
                            <div class="mt-4 text-center">
                                <ul class="list-inline">
{foreach $Oauth as $list}
                                    <li class="list-inline-item">
                                        <a href="{$list.url}" class="social-list-item text-white" target="blank">
                                            {$list.img}
                                        </a>
                                    </li>
{/foreach}
                                </ul>
                            </div>
                    </div>
{/if}
                </div>
            </div>
        </div>
    </div>
{if $Login.second_verify_action_home_login==1}
    <div class="modal" id="secondVerifyModal" tabindex="-1" role="dialog" aria-labelledby="secondVerifyModal" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered" role="document">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title">{$Lang.secondary_verification}</h5>
                    <button type="button" class="close" data-dismiss="modal" aria-label="Close">
                        <span aria-hidden="true">&times;</span>
                    </button>
                </div>
                <div class="modal-body">
                    <form>
                        <input type="hidden" value="{$Token}" />
                        <input type="hidden" value="closed" name="action" />
                        <div class="form-group row mb-4">
                            <label class="col-sm-2 col-form-label text-right">{$Lang.verification_method}</label>
                            <div class="col-sm-6">
                                <select class="form-control" class="second_type" name="type" id="secondVerifyType">
                                </select>
                            </div>
                        </div>
                        <div class="form-group row mb-0">
                            <label class="col-sm-2 col-form-label text-right">{$Lang.verification_code}</label>
                            <div class="col-sm-7">
                                <div class="input-group">
                                    <input type="text" name="code" id="secondVerifyCode" class="iam-input-text ng-pristine ng-untouched ng-valid ng-valid-maxlength captcha" placeholder="{$Lang.please_enter_code}" />
                                    <div class="input-group-append" style="height:46px;" id="getCodeBox">
                                        <button class="btn btn-primary" type="button" onclick="getCode(this,'login/second_verify_send')" type="button">{$Lang.get_code}</button>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </form>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-outline-light" data-dismiss="modal">{$Lang.cancel}</button>
                    <button type="button" class="btn btn-primary mr-2" id="secondVerifySubmit" style="width: 10%;">{$Lang.determine}</button>
                </div>
            </div>
        </div>
    </div>
{/if}
{if $CustomDepot.LoginBtn != '1'}{else/}
    <script src="../themes/clientarea/QRuser/assets_custom/login/js/common.js" type="text/javascript"></script>
{/if}
    <script src="../themes/clientarea/QRuser/assets_custom/login/js/key.js" type="text/javascript"></script>
    <script type="text/javascript">
{if $Get.action=="phone_code"} 
        phoneCheck("","allow_login_phone_captcha")
{else/} 
        phoneCheck("","allow_login_code_captcha")
{/if}
    </script>