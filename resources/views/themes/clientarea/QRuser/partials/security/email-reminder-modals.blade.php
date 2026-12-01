<!-- start: 邮箱提醒 关闭 -->
<div class="modal fade" id="loginEmailReminderModal" tabindex="-1" role="dialog"
     aria-labelledby="exampleModalCenterTitle" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered" role="document">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">{{ $Lang['off_reminder'] ?? '' }}</h5>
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
                            <input type="text" name="email" readonly value="{{ $Userinfo['user']['email'] ?? '' }}" class="form-control"
                                   placeholder="{{ $Lang['please_input_email'] ?? '' }}" />
                        </div>
                    </div>
                    @if(($Verify['allow_cancel_email_captcha'] ?? null)==1)
                    @include('theme::includes.verify', ['type' => 'allow_cancel_email_captcha'])
                    @endif
                    <div class="form-group row mb-0">
                        <label class="col-sm-3 col-form-label">{{ $Lang['verification_code'] ?? '' }}</label>
                        <div class="col-sm-8">
                            <div class="input-group">
                                <input type="text" name="code" id="loginEmailReminderCode" class="form-control"
                                       placeholder="{{ $Lang['please_enter_code'] ?? '' }}" onblur="emailReminderCode()" />
                                <div class="input-group-append">
                                    <button class="btn btn-primary bind-email-button"
                                            onclick="getCheckCode('remind_email_send','email','bind-email-button','get', undefined, 'loginEmailReminderModal','captcha_allow_cancel_email_captcha')"
                                            type="button" id="button-addon2">{{ $Lang['get_code'] ?? '' }}</button>
                                </div>
                            </div>
                        </div>
                    </div>

                </form>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-primary mr-2" id="loginEmailReminderSubmit"
                        onclick="loginEmailReminderCheckForm()">{{ $Lang['determine'] ?? '' }}</button>
                <button type="button" class="btn btn-outline-light" data-dismiss="modal">{{ $Lang['cancel'] ?? '' }}</button>
            </div>
        </div>
    </div>
</div>
<!-- start: 邮箱提醒 开启 -->
<div class="modal fade" id="loginEmailReminderModalOpen" tabindex="-1" role="dialog"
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
                    {{ $Lang['open_mailbox_reminder'] ?? '' }}                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-primary mr-2" id="loginEmailReminderSubmitOpen"
                        onclick="loginEmailReminderSubmitOpen()">{{ $Lang['determine'] ?? '' }}</button>
                <button type="button" class="btn btn-outline-light" data-dismiss="modal">{{ $Lang['cancel'] ?? '' }}</button>
            </div>
        </div>
    </div>
</div>
