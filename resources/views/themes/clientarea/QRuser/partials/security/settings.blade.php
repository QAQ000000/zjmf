@use('App\Services\Theme\ThemeOutput', 'Theme')

<div class="card mb-4 security-header">
    <div class="card-body">
        <div class="row align-items-center pl-md-4" style="color:#555;">
            <div class="col-sm-2 col-md-1 phonehide">
                <div class="security-avatar">
                    <div class="security-logo p-4 rounded-circle bg-info">
                        @if(preg_match("/^[0-9]*[A-Za-z]+$/is", substr(($Userinfo['user']['username'] ?? null),0,1)))
                        {{ strtoupper((string)substr((string)($Userinfo['user']['username'] ?? null), 0,1)) }}                        @elseif(preg_match("/^[\x7f-\xff]*$/", substr(($Userinfo['user']['username'] ?? null),0,3)))
                        {{ substr((string)($Userinfo['user']['username'] ?? null), 0,3) }}                        @else
                        {{ strtoupper((string)substr((string)($Userinfo['user']['username'] ?? null), 0,1)) }}                        @endif
                    </div>
                </div>
            </div>
            <div class="col-sm-3 ml-3" style="margin-left: 0rem!important;">
                <div class="security-info">
                    <div class="security-username">
                        {{ $Userinfo['user']['username'] ?? '' }}                        @if(($Setting['certifi_open'] ?? null)==1)
                        @if(($Userinfo['user']['certifi']['status'] ?? null) == '1')
                        <span class="badge badge-success">{{ $Lang['real_name_authentication'] ?? '' }}</span>
                        @else
                        <span class="badge badge-dark">{{ $Lang['no_real_name_authentication'] ?? '' }}</span>
                        @endif
                        @endif
                    </div>
                    <div class="security-strength">
                        <div class="security-label">
                            {{ $Lang['account_security_strength'] ?? '' }}:
                            <span class="security-text">
                                {{ $percentage[0] ?? '' }}                            </span>
                        </div>
                        <div class="security-text">
                            <div class="progress">
                                <div class="progress-bar bg-danger" role="progressbar" style="width: {{ $percentage[1] ?? '' }}%"
                                     aria-valuenow="25" aria-valuemin="0" aria-valuemax="100"></div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
            <div class="col-sm-5">
                <div class="security-meta">
                    <ul class="list-inline mb-2">
                        <li class="list-inline-item">
                            <label class="mb-0">{{ $Lang['mailbox'] ?? '' }}：</label>
                            @if(($Userinfo['user']['email'] ?? null))
                            {{ $Userinfo['user']['email'] ?? '' }}                            @else
                            {{ $Lang['unbound'] ?? '' }}                            @endif
                        </li>

                        <li class="list-inline-item">
                            <label class="mb-0">{{ $Lang['opening_time'] ?? '' }}：</label>
                            {{ date("Y-m-d H:i:s", is_numeric(($Userinfo['user']['create_time'] ?? null)) ? (int)($Userinfo['user']['create_time'] ?? null) : (int)strtotime((string)($Userinfo['user']['create_time'] ?? null))) }}                        </li>
                        <ul class="list-inline mb-0">
                            <li class="list-inline-item">
                                <label class="mb-0">{{ $Lang['mobile_phone'] ?? '' }}：</label>
                                @if(($Userinfo['user']['phonenumber'] ?? null))
                                {{ $Userinfo['user']['phonenumber'] ?? '' }}                                @else
                                {{ $Lang['unbound'] ?? '' }}                                @endif
                            </li>
                        </ul>
                    </ul>
                </div>
            </div>
        </div>
    </div>
</div>

<div class="row">
    <div class="col-sm-8">
        <div class="card mb-3">
            <div class="card-body">
                <div class="security-items">

                    <div class="security-item">
                        <div class="security-item-icon bg-primary">
                            <i class="fas fa-fingerprint"></i>
                        </div>
                        <div class="security-item-info">
                            <div class="security-item-text">
                                <h4 class="security-item-title">
                                    {{ $Lang['login_password'] ?? '' }}                                    @if(($Userinfo['user']['is_password'] ?? null))
                                    <small style="white-space: nowrap;">
                                        <i class="fas fa-check-circle"></i>
                                        {{ $Lang['set'] ?? '' }}                                    </small>
                                    @endif
                                </h4>
                                <div class="security-item-desc">
                                    {{ $Lang['regularly_details'] ?? '' }}                                </div>
                            </div>
                            @if(($Userinfo['user']['is_password'] ?? null))
                            <a class="btn btn-outline-primary w-md waves-effect waves-light" data-toggle="modal"
                               data-target="#modifyPasswordModal" onclick="showPassword()">{{ $Lang['modify'] ?? '' }}</a>
                            @else
                            <a data-target="#modifyPasswordModal" onclick="showPassword()" data-toggle="modal"
                               class="btn btn-outline-primary w-md waves-effect waves-light">{{ $Lang['set_password'] ?? '' }}</a>
                            @endif
                        </div>
                    </div>
                    <!-- Security-item END -->
                    @if(($Userinfo['shd_allow_sms_send'] ?? null))
                    <div class="security-item">
                        <div class="security-item-icon bg-info">
                            <i class="fas fa-mobile"></i>
                        </div>
                        <div class="security-item-info">
                            <div class="security-item-text">
                                <h4 class="security-item-title">
                                    {{ $Lang['mobile_phone_binding'] ?? '' }}                                    @if(($Userinfo['user']['phonenumber'] ?? null))
                                    <small style="white-space: nowrap;">
                                        <span
                                              class="phonehide">{{ substr((string)($Userinfo['user']['phonenumber'] ?? null), 0,3) }}****{{ substr((string)($Userinfo['user']['phonenumber'] ?? null), 7,11) }}</span>
                                        <i class="fas fa-check-circle"></i>
                                        {{ $Lang['set'] ?? '' }}                                    </small>
                                    @endif
                                </h4>
                                <div class="security-item-desc">
                                    {{ $Lang['regularly_details'] ?? '' }}                                </div>
                            </div>
                            @if(($Userinfo['user']['phonenumber'] ?? null)&&$BindPhoneChange==0)
                            <a class="btn btn-outline-primary w-md waves-effect waves-light" data-toggle="modal"
                               data-target="#bindPhoneChangeModal1" id="bindPhoneChangeBtn1">{{ $Lang['modify'] ?? '' }}</a>
                            @elseif(($Userinfo['user']['phonenumber'] ?? null)&&$BindPhoneChange==1)

                            <a class="btn btn-outline-primary w-md waves-effect waves-light" data-toggle="modal"
                               data-target="#bindPhoneChangeModal2" id="bindPhoneChangeBtn2">{{ $Lang['modify'] ?? '' }}</a>
                            @else

                            <a class="btn btn-outline-primary w-md waves-effect waves-light" data-toggle="modal"
                               data-target="#bindPhoneModal">{{ $Lang['bind_now'] ?? '' }}</a>
                            @endif
                        </div>
                    </div>
                    @endif
                    <!-- Security-item END -->

                    @if(($Userinfo['shd_allow_email_send'] ?? null))
                    <div class="security-item">
                        <div class="security-item-icon bg-primary">
                            <i class="fas fa-envelope"></i>
                        </div>
                        <div class="security-item-info">
                            <div class="security-item-text">
                                <h4 class="security-item-title">
                                    {{ $Lang['mailbox_binding'] ?? '' }}                                    @if(($Userinfo['user']['email'] ?? null))
                                    <small style="white-space: nowrap;">
                                        <span class="phonehide">{{ $Userinfo['user']['email'] ?? '' }}</span>
                                        <i class="fas fa-check-circle"></i>
                                        {{ $Lang['set'] ?? '' }}                                    </small>
                                    @endif
                                </h4>
                                <div class="security-item-desc">
                                    {{ $Lang['reset_password_notice'] ?? '' }}                                </div>
                            </div>
                            @if(($Userinfo['user']['email'] ?? null)&&$BindEmailChange==0)

                            <a class="btn btn-outline-primary w-md waves-effect waves-light" data-toggle="modal"
                               data-target="#changeEmailHandleModal1">{{ $Lang['modify'] ?? '' }}</a>
                            @elseif(($Userinfo['user']['email'] ?? null)&&$BindEmailChange==1)

                            <a class="btn btn-outline-primary w-md waves-effect waves-light" data-toggle="modal"
                               data-target="#changeEmailHandleModal2">{{ $Lang['modify'] ?? '' }}</a>
                            @else

                            <a class="btn btn-outline-primary w-md waves-effect waves-light" data-toggle="modal"
                               data-target="#bindEmailHandleModal">{{ $Lang['mailbox_binding'] ?? '' }}</a>
                            @endif
                        </div>
                    </div>
                    @endif
                    <!-- Security-item END -->

                    @if(($Setting['certifi_open'] ?? null)==1)
                    <div class="security-item">
                        <div class="security-item-icon bg-info">
                            <i class="fas fa-portrait"></i>
                        </div>
                        <div class="security-item-info">
                            <div class="security-item-text">
                                <h4 class="security-item-title">
                                    {{ $Lang['real_name_authentications'] ?? '' }}                                    @if(($Userinfo['user']['certifi']['status'] ?? null)==1)
                                    <small style="white-space: nowrap;">
                                        <i class="fas fa-check-circle"></i>
                                        {{ $Lang['set'] ?? '' }}                                    </small>
                                    @endif
                                </h4>
                                <div class="security-item-desc">
                                    {{ $Lang['personal_security'] ?? '' }}                                </div>
                            </div>
                            @if(($Userinfo['user']['certifi']['status'] ?? null) == 1)
                            @if(($Userinfo['user']['certifi']['type'] ?? null) == 'certifi_person')
                            <a href="verified?action=enterprises&step=info"
                               class="btn btn-outline-primary w-md waves-effect waves-light">去企业认证</a>
                            @else
                            <a href="verified" class="btn btn-outline-primary w-md waves-effect waves-light">{{ $Lang['certified'] ?? '' }}</a>
                            @endif
                            @else
                            <a href="verified" class="btn btn-primary w-md waves-effect waves-light">{{ $Lang['not_certified'] ?? '' }}</a>

                            @endif
                        </div>
                    </div>
                    <!-- Security-item END -->
                    @endif

                    @if(($Userinfo['allow_second_verify'] ?? null))
                    <div class="security-item">
                        <div class="security-item-icon bg-info">
                            <i class="far fa-check"></i>
                        </div>
                        <div class="security-item-info">
                            <div class="security-item-text">
                                <h4 class="security-item-title">
                                    {{ $Lang['secondary_verification'] ?? '' }}                                    @if(($Userinfo['user']['second_verify'] ?? null))
                                    <small style="white-space: nowrap;">
                                        <i class="fas fa-check-circle"></i>
                                        {{ $Lang['set'] ?? '' }}                                    </small>
                                    @endif
                                </h4>
                                <div class="security-item-desc">
                                    {{ $Lang['secondary_verification_details'] ?? '' }}                                </div>
                            </div>
                            @if(($Userinfo['user']['second_verify'] ?? null))

                            <a class="btn btn-primary w-md waves-effect waves-light"
                               onclick="closeSecondHandleClick()">{{ $Lang['close'] ?? '' }}</a>
                            @else

                            <a class="btn btn-primary w-md waves-effect waves-light" data-toggle="modal"
                               data-target="#toggleSecondVerifyModalOpen">{{ $Lang['opens_two'] ?? '' }}</a>
                            @endif
                        </div>
                    </div>
                    <!-- Security-item END -->
                    @endif

                    @if(($Userinfo['allow_resource_api'] ?? null))
                    <!-- <div class="security-item">
<div class="security-item-icon bg-primary">
<i class="far fa-link"></i>
</div>
<div class="security-item-info">
<div class="security-item-text">
<h4 class="security-item-title">
API
</h4>
<div class="security-item-desc">
{{ $Lang['administration_details'] ?? '' }}</div>
</div>

<a class="btn btn-primary w-md waves-effect waves-light" onclick="showApiPwdHandleClick()">{{ $Lang['view_secret_key'] ?? '' }}</a>
</div>
</div> -->
                    <!-- Security-item END -->
                    @endif

                    @if(($Bot ?? null)==1)
                    <div class="security-item">
                        <div class="security-item-icon bg-primary">
                            <i class="far fa-link"></i>
                        </div>
                        <div class="security-item-info">
                            <div class="security-item-text">
                                <h4 class="security-item-title">
                                    {{ $Lang['interflow_license'] ?? '' }}                                </h4>
                                <div class="security-item-desc">
                                    {{ $Lang['interflow_license_details'] ?? '' }}                                </div>
                            </div>

                            <a class="btn btn-primary w-md waves-effect waves-light"
                               onclick="showInterflowlicenseHandleClick()">{{ $Lang['license'] ?? '' }}</a>
                        </div>
                    </div>
                    <!-- Security-item END -->
                    @endif
                </div>
            </div>
        </div>
    </div>
    <div class="col-sm-4">

        @if(($Userinfo['shd_allow_sms_send'] ?? null))
        <div class="card mb-3">
            <div class="card-body">

                <div class="security-item">
                    <div class="security-item-info">
                        <div class="security-item-text">
                            <h4 class="security-item-title">
                                {{ $Lang['sms_reminder'] ?? '' }}                            </h4>
                            <div class="security-item-desc">
                                {{ $Lang['sms_settings'] ?? '' }}                            </div>
                        </div>
                        @if(!($Userinfo['user']['phonenumber'] ?? null))
                        <button data-v-2d646d70="" disabled="disabled" type="button"
                                class="btn btn-outline-primary w-md waves-effect waves-light">{{ $Lang['need_bind_mobile_phone'] ?? '' }}</button>
                        @elseif(($Userinfo['user']['is_login_sms_reminder'] ?? null)==1)

                        <a class="btn btn-outline-primary w-md waves-effect waves-light" data-toggle="modal"
                           data-target="#loginSmsReminderModal">{{ $Lang['cancel'] ?? '' }}</a>
                        @else

                        <a class="btn btn-outline-primary w-md waves-effect waves-light" data-toggle="modal"
                           data-target="#loginSmsReminderModalOpen">{{ $Lang['opens_two'] ?? '' }}</a>
                        @endif
                    </div>
                </div>
                <!-- Security-item END -->

            </div>
        </div>
        @endif

        @if(($Userinfo['shd_allow_email_send'] ?? null))
        <div class="card mb-3">
            <div class="card-body">
                <div class="security-item">
                    <div class="security-item-info">
                        <div class="security-item-text">
                            <h4 class="security-item-title">
                                {{ $Lang['email_reminder'] ?? '' }}                            </h4>
                            <div class="security-item-desc">
                                {{ $Lang['mailbox_settings'] ?? '' }}                            </div>
                        </div>
                        @if(!($Userinfo['user']['email'] ?? null))
                        <button data-v-2d646d70="" disabled="disabled" type="button"
                                class="btn btn-outline-primary w-md waves-effect waves-light">{{ $Lang['need_bind_mailbox'] ?? '' }}</button>
                        @elseif(($Userinfo['user']['email_remind'] ?? null)==1)

                        <a class="btn btn-outline-primary w-md waves-effect waves-light" data-toggle="modal"
                           data-target="#loginEmailReminderModal">{{ $Lang['cancel'] ?? '' }}</a>
                        @else

                        <a class="btn btn-outline-primary w-md waves-effect waves-light" data-toggle="modal"
                           data-target="#loginEmailReminderModalOpen">{{ $Lang['set_up_now'] ?? '' }}</a>
                        @endif
                    </div>
                </div>
                <!-- Security-item END -->

            </div>
        </div>
        @endif

        @if(($Security['oauthBind'] ?? null))
        <div class="card">
            <div class="card-body">
                <h4 class="card-title mb-4">{{ $Lang['third_party_login'] ?? '' }}</h4>
                @foreach(($Security['oauthBind'] ?? []) as $oauth)
                <div class="security-item">
                    <div class="security-item-icon">
                        {!! Theme::oauthIcon($oauth['img'] ?? '') !!}                    </div>
                    <div class="security-item-info">
                        <div class="security-item-text">
                            <h4 class="security-item-title">
                                {{ $oauth['name'] ?? '' }}
                            </h4>
                            <div class="security-item-desc">
                                @if(($oauth['oauth'] ?? null)=="bind")
                                {{ $Lang['nickname'] ?? '' }}：{{ $oauth['username'] ?? '' }}                                @elseif(($oauth['oauth'] ?? null) == 'unbind')
                                {{ $Lang['unbound'] ?? '' }}                                @endif
                            </div>
                        </div>
                        @if(($oauth['oauth'] ?? null) == 'unbind')
                        <a href="{{ Theme::url(($oauth['url'] ?? null), false) }}" class="btn btn-primary w-md waves-effect waves-light">{{ $Lang['binding'] ?? '' }}</a>
                        @elseif(($oauth['oauth'] ?? null) == 'bind')
                        <a href="javascript: getModal('oauthBind/untie/{!! Theme::jsFragment(($oauth['dirName'] ?? null)) !!}', '{!! Theme::jsFragment(($Lang['prompt'] ?? null)) !!}', '{!! Theme::jsFragment(($Lang['make_sure_unbind'] ?? null)) !!}{!! Theme::jsFragment(($oauth['name'] ?? null)) !!}?', {status: 1});"
                           class="btn btn-outline-primary w-md waves-effect waves-light">{{ $Lang['solution'] ?? '' }}</a>
                        @endif
                    </div>
                </div>
                <!-- Security-item END -->

                @endforeach

            </div>
        </div>
        @else
        <div class="security-item-image"></div>
        @endif
    </div>
</div>
