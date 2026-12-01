<!-- start 短信提醒 关闭 -->
<div class="modal fade" id="loginSmsReminderModal" tabindex="-1" role="dialog" aria-labelledby="exampleModalCenterTitle"
     aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered" role="document">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="exampleModalCenterTitle">{{ $Lang['turn_off_sms_alert'] ?? '' }}</h5>
                <button type="button" class="close" data-dismiss="modal" aria-label="Close">
                    <span aria-hidden="true">&times;</span>
                </button>
            </div>
            <div class="modal-body">
                <form>
                    <input type="hidden" value="{{ $Token ?? '' }}" />
                    <input type="hidden" name="phone_code" value="+86" />
                    <div class="form-group row">
                        <label class="col-sm-3 col-form-label">{{ $Lang['phone_number'] ?? '' }}</label>
                        <div class="col-sm-8">
                            <input type="text" name="name" readonly
                                   value="{{ substr((string)($Userinfo['user']['phonenumber'] ?? null), 0,3) }}****{{ substr((string)($Userinfo['user']['phonenumber'] ?? null), 7,11) }}"
                                   class="form-control" placeholder="{{ $Lang['input_mobile'] ?? '' }}" />
                        </div>
                    </div>
                    @if(($Verify['allow_cancel_sms_captcha'] ?? null)==1)
                    @include('theme::includes.verify', ['type' => 'allow_cancel_sms_captcha', 'id' => 'captchaSms1'])
                    @endif
                    <div class="form-group row">
                        <label class="col-sm-3 col-form-label">{{ $Lang['verification_code'] ?? '' }}</label>
                        <div class="col-sm-8">
                            <div class="input-group">
                                <input type="text" name="code" class="form-control " id="loginSmsReminderCode"
                                       placeholder="{{ $Lang['please_enter_code'] ?? '' }}" onblur="validateCode()" />
                                <div class="input-group-append">
                                    <button
                                            onclick="getCheckCode('remind_send','phone','bind-phone-button','get', undefined, 'loginSmsReminderModal',id='captcha_allow_cancel_sms_captchacaptchaSms1')"
                                            class="btn btn-primary bind-phone-button" type="button">{{ $Lang['get_code'] ?? '' }}</button>
                                </div>

                            </div>
                        </div>
                    </div>

                </form>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-primary mr-2" id="loginSmsReminderSubmit"
                        onclick="loginSmsReminderCheckForm()">{{ $Lang['determine'] ?? '' }}</button>
                <button type="button" class="btn btn-outline-light" data-dismiss="modal">{{ $Lang['cancel'] ?? '' }}</button>
            </div>
        </div>
    </div>
</div>
<!-- start: 短信提醒 开启 -->
<div class="modal fade" id="loginSmsReminderModalOpen" tabindex="-1" role="dialog"
     aria-labelledby="exampleModalCenterTitle" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered" role="document">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">{{ $Lang['prompt'] ?? '' }}</h5>
                <button type="button" class="close" data-dismiss="modal" aria-label="Close">
                    <span aria-hidden="true">&times;</span>
                </button>
            </div>
            <div class="modal-body">
                <div class="d-flex align-items-center">
                    <i class="fas fa-exclamation-circle fs-20 text-warning mr-2"></i>
                    {{ $Lang['on_reminder'] ?? '' }}                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-primary mr-2" id="loginSmsReminderSubmitOpen"
                        onclick="smsSubmitOpenBtn()">{{ $Lang['determine'] ?? '' }}</button>
                <button type="button" class="btn btn-outline-light" data-dismiss="modal">{{ $Lang['cancel'] ?? '' }}</button>
            </div>
        </div>
    </div>
</div>

<!-- end -->
