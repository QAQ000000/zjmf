<!-- start: 手机绑定模态框 -->
<div class="modal fade" id="bindPhoneModal" tabindex="-1" role="dialog" aria-labelledby="exampleModalCenterTitle"
     aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered" role="document">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="exampleModalCenterTitle">{{ $Lang['mobile_phone_binding'] ?? '' }}</h5>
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
                            <input type="text" name="phone" class="form-control" id="phoneNum" placeholder="{{ $Lang['input_mobile'] ?? '' }}" />
                        </div>
                    </div>
                    @if(($Verify['allow_phone_bind_captcha'] ?? null)==1)
                    @include('theme::includes.verify', ['type' => 'allow_phone_bind_captcha', 'id' => 'captchaPhone1'])
                    @endif
                    <div class="form-group row">
                        <label class="col-sm-3 col-form-label">{{ $Lang['verification_code'] ?? '' }}</label>
                        <div class="col-sm-8">
                            <div class="input-group">
                                <input type="text" name="code" class="form-control " id="code"
                                       placeholder="{{ $Lang['please_enter_code'] ?? '' }}" />
                                <div class="input-group-append">
                                    <button onclick="getCheckCode('bind_phone','phone','bind-phone-button','post', undefined, 'bindPhoneModal','captcha_allow_phone_bind_captchacaptchaPhone1')" class="btn btn-primary bind-phone-button" type="button">{{ $Lang['get_code'] ?? '' }}</button>
                                </div>
                            </div>
                        </div>
                    </div>

                </form>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-primary mr-2" id="bindPhoneSubmit"
                        onclick="bindPhoneCheckForm()">{{ $Lang['determine'] ?? '' }}</button>
                <button type="button" class="btn btn-outline-light" data-dismiss="modal">{{ $Lang['cancel'] ?? '' }}</button>
            </div>
        </div>
    </div>
</div>
<!-- start: 修改手机绑定 -->
<div class="modal fade" id="bindPhoneChangeModal1" tabindex="-1" role="dialog" aria-labelledby="exampleModalCenterTitle"
     aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered" role="document">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="exampleModalCenterTitle">{{ $Lang['verify_original_phone'] ?? '' }}</h5>
                <button type="button" class="close" data-dismiss="modal" aria-label="Close">
                    <span aria-hidden="true">&times;</span>
                </button>
            </div>
            <div class="modal-body">
                <form>
                    <input type="hidden" value="{{ $Token ?? '' }}" />
                    <input type="hidden" name="type" value="{{ ($BindPhoneChange==0) ? ('1') : ('2') }}" />
                    <input type="hidden" name="phone_code" value="+86" />
                    <div class="form-group row mb-4">
                        <label class="col-sm-3 col-form-label">{{ $Lang['phone_number'] ?? '' }}</label>
                        <div class="col-sm-8">
                            @if(($Userinfo['user']['phonenumber'] ?? null))
                            <input type="text" name="tel" readonly id="oldTel"
                                   value="{{ substr((string)($Userinfo['user']['phonenumber'] ?? null), 0,3) }}****{{ substr((string)($Userinfo['user']['phonenumber'] ?? null), 7,11) }}"
                                   class="form-control" placeholder="{{ $Lang['input_mobile'] ?? '' }}" />
                            @endif
                        </div>
                    </div>
                    @if(($Verify['allow_phone_bind_captcha'] ?? null)==1)
                    @include('theme::includes.verify', ['type' => 'allow_phone_bind_captcha', 'id' => 'captchaPhone2'])
                    @endif
                    <div class="form-group row mb-0">
                        <label class="col-sm-3 col-form-label">{{ $Lang['verification_code'] ?? '' }}</label>
                        <div class="col-sm-8">
                            <div class="input-group">
                                <input type="text" name="code" id="bindPhoneChangeCode1" class="form-control "
                                       onblur="bindPhoneChangeCode1Blur()" placeholder="{{ $Lang['please_enter_code'] ?? '' }}" />
                                <div class="input-group-append">
                                    <button
                                            onclick="getCheckCode('bind_phone_code','tel','bind-phone-button1','get',1, 'bindPhoneChangeModal1','captcha_allow_phone_bind_captchacaptchaPhone2')"
                                            class="btn btn-primary bind-phone-button1" type="button">{{ $Lang['get_code'] ?? '' }}</button>
                                </div>
                            </div>
                        </div>
                    </div>
                </form>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-primary mr-2" id="bindPhoneChangeSubmit1"
                        onclick="phoneChangeBtn()">{{ $Lang['determine'] ?? '' }}</button>
                <button type="button" class="btn btn-outline-light" data-dismiss="modal">{{ $Lang['cancel'] ?? '' }}</button>
            </div>
        </div>
    </div>
</div>
<div class="modal fade" id="bindPhoneChangeModal2" tabindex="-1" role="dialog" aria-labelledby="exampleModalCenterTitle"
     aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered" role="document">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="exampleModalCenterTitle">{{ $Lang['bind_mobile_phone'] ?? '' }}</h5>
                <button type="button" class="close" data-dismiss="modal" aria-label="Close">
                    <span aria-hidden="true">&times;</span>
                </button>
            </div>
            <div class="modal-body">
                <form>
                    <input type="hidden" value="{{ $Token ?? '' }}" />
                    <input type="hidden" name="type" value="{{ ($BindPhoneChange==0) ? ('1') : ('2') }}" />
                    <input type="hidden" name="phone_code" value="+86" />
                    <div class="form-group row mb-4">
                        <label class="col-sm-3 col-form-label">{{ $Lang['phone_number'] ?? '' }}</label>
                        <div class="col-sm-8">
                            <input type="text" name="tel" id="newTel" class="form-control" placeholder="{{ $Lang['input_mobile'] ?? '' }}" />
                        </div>
                    </div>
                    @if(($Verify['allow_phone_bind_captcha'] ?? null)==1)
                    @include('theme::includes.verify', ['type' => 'allow_phone_bind_captcha', 'id' => 'captchaPhone3'])
                    @endif
                    <div class="form-group row mb-0">
                        <label class="col-sm-3 col-form-label">{{ $Lang['verification_code'] ?? '' }}</label>
                        <div class="col-sm-8">
                            <div class="input-group">
                                <input type="text" name="code" id="bindPhoneChangeCode2" class="form-control "
                                       placeholder="{{ $Lang['please_enter_code'] ?? '' }}" />
                                <div class="input-group-append">
                                    <button id="bindPhoneChangeCodeBtn2"
                                            onclick="getCheckCode('bind_phone_code','tel','bind-phone-button2','get',2, 'bindPhoneChangeModal2','captcha_allow_phone_bind_captchacaptchaPhone3')"
                                            class="btn btn-primary bind-phone-button2" type="button">{{ $Lang['get_code'] ?? '' }}</button>
                                </div>
                            </div>
                        </div>
                    </div>
                </form>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-primary mr-2" id="bindPhoneChangeSubmit2"
                        onclick="phoneChangeBtn2()">{{ $Lang['determine'] ?? '' }}</button>
                <button type="button" class="btn btn-outline-light" data-dismiss="modal">{{ $Lang['cancel'] ?? '' }}</button>
            </div>
        </div>
    </div>
</div>
