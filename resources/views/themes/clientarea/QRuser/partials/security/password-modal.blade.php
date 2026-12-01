<!-- start: 修改密码模态框 -->
<div class="modal fade" id="modifyPasswordModal" tabindex="-1" role="dialog" aria-labelledby="exampleModalCenterTitle"
     aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered" role="document">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="exampleModalCenterTitle">{{ (($Userinfo['user']['is_password'] ?? null)) ? (($Lang['change_password'] ?? null)) : (($Lang['set_password'] ?? null)) }}</h5>
                <button type="button" class="close" data-dismiss="modal" aria-label="Close">
                    <span aria-hidden="true">&times;</span>
                </button>
            </div>
            <div class="modal-body">
                <form id="modifyPwdForm" class="needs-validation" novalidate>
                    @if(($Userinfo['user']['is_password'] ?? null))
                    <div class="form-group row">
                        <label class="col-sm-3 col-form-label">{{ $Lang['original_password'] ?? '' }}</label>
                        <div class="col-sm-8">
                            <div class="input-group auth-pass-inputgroup">
                                <input type="password" name="old_password" class="form-control old_password" id="oldPwd"
                                       onblur="oldPwdBlur()" placeholder="{{ $Lang['security_please_enter_password'] ?? '' }}" required />
                                <div class="input-group-append">
                                    <button type="button" class="btn btn-secondary  old_password_btn">
                                        <i class="fas fa-eye"></i>
                                    </button>
                                </div>
                            </div>
                            <input type="hidden" name="flag" vaule="1" />
                        </div>
                    </div>
                    @else
                    <input type="hidden" name="flag" vaule="2" />
                    @endif
                    <div class="form-group row">
                        <label class="col-sm-3 col-form-label">{{ (($Userinfo['user']['is_password'] ?? null)) ? (($Lang['new_password'] ?? null)) : (($Lang['password'] ?? null)) }}</label>
                        <div class="col-sm-8">
                            <div class="input-group">
                                <input type="password" name="password" class="form-control password" id="pwd" onblur="pwdBlur()"
                                       placeholder="{{ (($Userinfo['user']['is_password'] ?? null)) ? (($Lang['security_please_new_password'] ?? null)) : (($Lang['security_please_password'] ?? null)) }}"
                                       required />
                                <div class="input-group-append">
                                    <button type="button" class="btn btn-secondary  password_btn">
                                        <i class="fas fa-eye"></i>
                                    </button>
                                </div>
                            </div>
                        </div>
                    </div>
                    <div class="form-group row">
                        <label class="col-sm-3 col-form-label">{{ (($Userinfo['user']['is_password'] ?? null)) ? (($Lang['repeat_new_password'] ?? null)) : (($Lang['repeat_then_password'] ?? null)) }}</label>
                        <div class="col-sm-8">
                            <div class="input-group">
                                <input type="password" name="re_password" class="form-control re_password" id="rePwd"
                                       onblur="rePwdBlur()"
                                       placeholder="{{ (($Userinfo['user']['is_password'] ?? null)) ? (($Lang['repeat_new_password'] ?? null)) : (($Lang['repeat_password'] ?? null)) }}"
                                       required />
                                <div class="input-group-append">
                                    <button type="button" class="btn btn-secondary  re_password_btn">
                                        <i class="fas fa-eye"></i>
                                    </button>
                                </div>
                            </div>
                        </div>
                    </div>
                    @if(($Verify['allow_resetpwd_captcha'] ?? null)==1&&($Userinfo['user']['is_password'] ?? null))
                    @include('theme::includes.verify', ['type' => 'allow_resetpwd_captcha'])
                    @elseif(($Verify['allow_setpwd_captcha'] ?? null)==1&&!($Userinfo['user']['is_password'] ?? null))
                    @include('theme::includes.verify', ['type' => 'allow_setpwd_captcha'])
                    @endif
                </form>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-primary mr-2" id="modifyPwdSubmit"
                        onclick="modifyPwdCheckForm()">{{ $Lang['determine'] ?? '' }}</button>
                <button type="button" class="btn btn-outline-light" data-dismiss="modal">{{ $Lang['cancel'] ?? '' }}</button>
            </div>
        </div>
    </div>
</div>
@include('theme::partials.page-script', ['qrScript' => 'qruser-security-actions', 'qrScriptConfig' => [
    'phoneChange' => (is_scalar($BindPhoneChange ?? null) ? (string) ($BindPhoneChange) : ''),
    'hasPassword' => (is_scalar($Userinfo['user']['is_password'] ?? null) ? (string) ($Userinfo['user']['is_password']) : ''),
    'emailChange' => (is_scalar($BindEmailChange ?? null) ? (string) ($BindEmailChange) : ''),
]])
<!-- end: 修改密码模态框 -->
