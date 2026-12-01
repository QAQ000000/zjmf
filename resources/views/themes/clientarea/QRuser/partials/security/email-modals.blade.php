<!-- start: 邮箱绑定 -->
<div class="modal fade" id="bindEmailHandleModal" tabindex="-1" role="dialog" aria-labelledby="exampleModalCenterTitle"
     aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered" role="document">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">{{ $Lang['mailbox_binding'] ?? '' }}</h5>
                <button type="button" class="close" data-dismiss="modal" aria-label="Close">
                    <span aria-hidden="true">&times;</span>
                </button>
            </div>
            <div class="modal-body">
                <form>
                    <input type="hidden" value="{{ $Token ?? '' }}" />
                    <div class="form-group row mb-4">
                        <label class="col-sm-3 col-form-label">{{ $Lang['mailbox'] ?? '' }}</label>
                        <div class="col-sm-8">
                            <input type="text" name="email" class="form-control" placeholder="{{ $Lang['please_input_email'] ?? '' }}"
                                   id="bindEmailHandleEmail" />
                        </div>
                    </div>
                    @if(($Verify['allow_email_bind_captcha'] ?? null)==1)
                    @include('theme::includes.verify', ['type' => 'allow_email_bind_captcha', 'id' => 'captchaEmail1'])
                    @endif
                    <div class="form-group row mb-0">
                        <label class="col-sm-3 col-form-label">{{ $Lang['verification_code'] ?? '' }}</label>
                        <div class="col-sm-8">
                            <div class="input-group">
                                <input type="text" name="code" class="form-control" placeholder="{{ $Lang['please_enter_code'] ?? '' }}"
                                       id="bindEmailHandleCode" />
                                <div class="input-group-append">
                                    <button class="btn btn-primary bind-email-button"
                                            onclick="getCheckCode('bind_email','email','bind-email-button','post', undefined, 'bindEmailHandleModal','captcha_allow_email_bind_captchacaptchaEmail1')"
                                            type="button" id="button-addon2">{{ $Lang['get_code'] ?? '' }}</button>
                                </div>
                            </div>
                        </div>
                    </div>

                </form>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-primary mr-2" id="bindEmailHandleSubmit"
                        onclick="bindEmailHandleCheckForm()">{{ $Lang['determine'] ?? '' }}</button>
                <button type="button" class="btn btn-outline-light" data-dismiss="modal">{{ $Lang['cancel'] ?? '' }}</button>
            </div>
        </div>
    </div>
</div>
<!-- start: 邮箱修改 -->
<div class="modal fade" id="changeEmailHandleModal1" tabindex="-1" role="dialog"
     aria-labelledby="exampleModalCenterTitle" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered" role="document">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">{{ $Lang['verify_original_email'] ?? '' }}</h5>
                <button type="button" class="close" data-dismiss="modal" aria-label="Close">
                    <span aria-hidden="true">&times;</span>
                </button>
            </div>
            <div class="modal-body">
                <form>
                    <input type="hidden" value="{{ $Token ?? '' }}" />
                    <input type="hidden" name="type" value="{{ ($BindEmailChange==0) ? ('1') : ('2') }}" />
                    <div class="form-group row mb-4">
                        <label class="col-sm-3 col-form-label">{{ $Lang['mailbox'] ?? '' }}</label>
                        <div class="col-sm-8">
                            <input type="text" name="email" id="changeEmailHandleEmail1" readonly value="{{ $Userinfo['user']['email'] ?? '' }}"
                                   class="form-control" placeholder="{{ $Lang['please_input_email'] ?? '' }}" />
                        </div>
                    </div>
                    @if(($Verify['allow_email_bind_captcha'] ?? null)==1)
                    @include('theme::includes.verify', ['type' => 'allow_email_bind_captcha', 'id' => 'captchaEmail2'])
                    @endif
                    <div class="form-group row mb-0">
                        <label class="col-sm-3 col-form-label">{{ $Lang['verification_code'] ?? '' }}</label>
                        <div class="col-sm-8">
                            <div class="input-group">
                                <input type="text" name="code" id="changeEmailHandleCode1" onblur="changeEmailHandleCodeBlur()"
                                       class="form-control" placeholder="{{ $Lang['please_enter_code'] ?? '' }}" />
                                <div class="input-group-append">
                                    <button class="btn btn-primary bind-email-button1"
                                            onclick="getCheckCode('change_email','email','bind-email-button1','post',1, 'changeEmailHandleModal1','captcha_allow_email_bind_captchacaptchaEmail2')"
                                            type="button" id="button-addon2">{{ $Lang['get_code'] ?? '' }}</button>
                                </div>
                            </div>
                        </div>
                    </div>
                </form>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-primary mr-2" id="changeEmailHandleSubmit1"
                        onclick="changeEmailBtn()">{{ $Lang['determine'] ?? '' }}</button>
                <button type="button" class="btn btn-outline-light" data-dismiss="modal">{{ $Lang['cancel'] ?? '' }}</button>
            </div>
        </div>
    </div>
</div>
<div class="modal fade" id="changeEmailHandleModal2" tabindex="-1" role="dialog"
     aria-labelledby="exampleModalCenterTitle" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered" role="document">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">{{ $Lang['bind_new_mailbox'] ?? '' }}</h5>
                <button type="button" class="close" data-dismiss="modal" aria-label="Close">
                    <span aria-hidden="true">&times;</span>
                </button>
            </div>
            <div class="modal-body">
                <form>
                    <input type="hidden" value="{{ $Token ?? '' }}" />
                    <input type="hidden" name="type" value="{{ ($BindEmailChange==0) ? ('1') : ('2') }}" id="captcha3" />
                    <div class="form-group row mb-4">
                        <label class="col-sm-3 col-form-label">{{ $Lang['mailbox'] ?? '' }}</label>
                        <div class="col-sm-8">
                            <input type="text" name="email" id="changeEmailHandleEmail2" class="form-control"
                                   placeholder="{{ $Lang['please_input_email'] ?? '' }}" />
                        </div>
                    </div>
                    @if(($Verify['allow_email_bind_captcha'] ?? null)==1)
                    @include('theme::includes.verify', ['type' => 'allow_email_bind_captcha', 'id' => 'captchaEmail3'])
                    @endif
                    <div class="form-group row mb-0">
                        <label class="col-sm-3 col-form-label">{{ $Lang['verification_code'] ?? '' }}</label>
                        <div class="col-sm-8">
                            <div class="input-group">
                                <input type="text" name="code" id="changeEmailHandleCode2" class="form-control"
                                       placeholder="{{ $Lang['please_enter_code'] ?? '' }}" />
                                <div class="input-group-append">
                                    <button class="btn btn-primary bind-email-button2"
                                            onclick="getCheckCode('change_email','email','bind-email-button2','post',2, 'changeEmailHandleModal2','captcha_allow_email_bind_captchacaptchaEmail3')"
                                            type="button" id="button-addon2">{{ $Lang['get_code'] ?? '' }}</button>
                                </div>
                            </div>
                        </div>
                    </div>
                </form>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-primary mr-2" id="changeEmailHandleSubmit2"
                        onclick="changeEmailBtn2()">{{ $Lang['determine'] ?? '' }}</button>
                <button type="button" class="btn btn-outline-light" data-dismiss="modal">{{ $Lang['cancel'] ?? '' }}</button>
            </div>
        </div>
    </div>
</div>
