<?php echo \App\Services\Theme\BladeRenderer::GENERATED_PREFIX; ?>
<?php if ($themeAutoInclude ?? false) include \App\Services\Theme\BladeRenderer::compiledLayout('clientarea.header'); ?>
@include('clientarea.includes.modal', ['themeAutoInclude' => false, '__includeAttrs' => []])
<script src="@themeAsset('assets/js/public.js')"></script>
<style>
.novalid {
min-width: 80px;
height: 26px;
line-height: 20px;
background-color: rgba(253, 254, 254, 0.32);
box-shadow: 0px 6px 14px 2px rgba(6, 31, 179, 0.26);
border-radius: 4px;
color: #fff;
}
.old_password_btn{
width:100% ;
height:40px ;
}
.password_btn{
width:100% ;
height:40px ;
}
.re_password_btn{
width:100% ;
height:40px ;
}
.btn-outline-light{
height:40px;
}
.btn{
line-height:20px;
}
.btn-primary{
height:40px;
line-height:20px;
}
.form-control{
height:40px;
}
.pointer{
height:40px;
}
</style>
<div class="card mb-4 security-header">
    <div class="card-body">
        <div class="row align-items-center pl-md-4" style="color:#555;">
            <div class="col-sm-2 col-md-1 phonehide">
                <div class="security-avatar">
                    <div class="security-logo p-4 rounded-circle bg-info">
                        @if(preg_match("/^[0-9]*[A-Za-z]+$/is", substr(($Userinfo['user']['username'] ?? null),0,1)))
                        {{ \App\Services\Theme\BladeRenderer::text(strtoupper((string)substr((string)(($Userinfo['user']['username'] ?? null) ?? null), 0,1))) }}                        @elseif(preg_match("/^[\x7f-\xff]*$/", substr(($Userinfo['user']['username'] ?? null),0,3)))
                        {{ \App\Services\Theme\BladeRenderer::text(substr((string)(($Userinfo['user']['username'] ?? null) ?? null), 0,3)) }}                        @else
                        {{ \App\Services\Theme\BladeRenderer::text(strtoupper((string)substr((string)(($Userinfo['user']['username'] ?? null) ?? null), 0,1))) }}                        @endif
                    </div>
                </div>
            </div>
            <div class="col-sm-3 ml-3" style="margin-left: 0rem!important;">
                <div class="security-info">
                    <div class="security-username">
                        {{ \App\Services\Theme\BladeRenderer::text((($Userinfo['user']['username'] ?? null) ?? null)) }}                        @if(($Setting['certifi_open'] ?? null)==1)
                        @if(($Userinfo['user']['certifi']['status'] ?? null) == '1')
                        <span class="badge badge-success">{{ \App\Services\Theme\BladeRenderer::text((($Lang['real_name_authentication'] ?? null) ?? null)) }}</span>
                        @else
                        <span class="badge badge-dark">{{ \App\Services\Theme\BladeRenderer::text((($Lang['no_real_name_authentication'] ?? null) ?? null)) }}</span>
                        @endif
                        @endif
                    </div>
                    <div class="security-strength">
                        <div class="security-label">
                            {{ \App\Services\Theme\BladeRenderer::text((($Lang['account_security_strength'] ?? null) ?? null)) }}:
                            <span class="security-text">
                                {{ \App\Services\Theme\BladeRenderer::text((($percentage[0] ?? null) ?? null)) }}                            </span>
                        </div>
                        <div class="security-text">
                            <div class="progress">
                                <div class="progress-bar bg-danger" role="progressbar" style="width: {{ \App\Services\Theme\BladeRenderer::text((($percentage[1] ?? null) ?? null)) }}%"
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
                            <label class="mb-0">{{ \App\Services\Theme\BladeRenderer::text((($Lang['mailbox'] ?? null) ?? null)) }}：</label>
                            @if(($Userinfo['user']['email'] ?? null))
                            {{ \App\Services\Theme\BladeRenderer::text((($Userinfo['user']['email'] ?? null) ?? null)) }}                            @else
                            {{ \App\Services\Theme\BladeRenderer::text((($Lang['unbound'] ?? null) ?? null)) }}                            @endif
                        </li>

                        <li class="list-inline-item">
                            <label class="mb-0">{{ \App\Services\Theme\BladeRenderer::text((($Lang['opening_time'] ?? null) ?? null)) }}：</label>
                            {{ \App\Services\Theme\BladeRenderer::text(date("Y-m-d H:i:s", is_numeric((($Userinfo['user']['create_time'] ?? null) ?? null)) ? (int)(($Userinfo['user']['create_time'] ?? null) ?? null) : (int)strtotime((string)(($Userinfo['user']['create_time'] ?? null) ?? null)))) }}                        </li>
                        <ul class="list-inline mb-0">
                            <li class="list-inline-item">
                                <label class="mb-0">{{ \App\Services\Theme\BladeRenderer::text((($Lang['mobile_phone'] ?? null) ?? null)) }}：</label>
                                @if(($Userinfo['user']['phonenumber'] ?? null))
                                {{ \App\Services\Theme\BladeRenderer::text((($Userinfo['user']['phonenumber'] ?? null) ?? null)) }}                                @else
                                {{ \App\Services\Theme\BladeRenderer::text((($Lang['unbound'] ?? null) ?? null)) }}                                @endif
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
                                    {{ \App\Services\Theme\BladeRenderer::text((($Lang['login_password'] ?? null) ?? null)) }}                                    @if(($Userinfo['user']['is_password'] ?? null))
                                    <small style="white-space: nowrap;">
                                        <i class="fas fa-check-circle"></i>
                                        {{ \App\Services\Theme\BladeRenderer::text((($Lang['set'] ?? null) ?? null)) }}                                    </small>
                                    @endif
                                </h4>
                                <div class="security-item-desc">
                                    {{ \App\Services\Theme\BladeRenderer::text((($Lang['regularly_details'] ?? null) ?? null)) }}                                </div>
                            </div>
                            @if(($Userinfo['user']['is_password'] ?? null))
                            <a class="btn btn-outline-primary w-md waves-effect waves-light" data-toggle="modal"
                               data-target="#modifyPasswordModal" onclick="showPassword()">{{ \App\Services\Theme\BladeRenderer::text((($Lang['modify'] ?? null) ?? null)) }}</a>
                            @else
                            <a data-target="#modifyPasswordModal" onclick="showPassword()" data-toggle="modal"
                               class="btn btn-outline-primary w-md waves-effect waves-light">{{ \App\Services\Theme\BladeRenderer::text((($Lang['set_password'] ?? null) ?? null)) }}</a>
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
                                    {{ \App\Services\Theme\BladeRenderer::text((($Lang['mobile_phone_binding'] ?? null) ?? null)) }}                                    @if(($Userinfo['user']['phonenumber'] ?? null))
                                    <small style="white-space: nowrap;">
                                        <span
                                              class="phonehide">{{ \App\Services\Theme\BladeRenderer::text(substr((string)(($Userinfo['user']['phonenumber'] ?? null) ?? null), 0,3)) }}****{{ \App\Services\Theme\BladeRenderer::text(substr((string)(($Userinfo['user']['phonenumber'] ?? null) ?? null), 7,11)) }}</span>
                                        <i class="fas fa-check-circle"></i>
                                        {{ \App\Services\Theme\BladeRenderer::text((($Lang['set'] ?? null) ?? null)) }}                                    </small>
                                    @endif
                                </h4>
                                <div class="security-item-desc">
                                    {{ \App\Services\Theme\BladeRenderer::text((($Lang['regularly_details'] ?? null) ?? null)) }}                                </div>
                            </div>
                            @if(($Userinfo['user']['phonenumber'] ?? null)&&$BindPhoneChange==0)
                            <a class="btn btn-outline-primary w-md waves-effect waves-light" data-toggle="modal"
                               data-target="#bindPhoneChangeModal1" id="bindPhoneChangeBtn1">{{ \App\Services\Theme\BladeRenderer::text((($Lang['modify'] ?? null) ?? null)) }}</a>
                            @elseif(($Userinfo['user']['phonenumber'] ?? null)&&$BindPhoneChange==1)

                            <a class="btn btn-outline-primary w-md waves-effect waves-light" data-toggle="modal"
                               data-target="#bindPhoneChangeModal2" id="bindPhoneChangeBtn2">{{ \App\Services\Theme\BladeRenderer::text((($Lang['modify'] ?? null) ?? null)) }}</a>
                            @else

                            <a class="btn btn-outline-primary w-md waves-effect waves-light" data-toggle="modal"
                               data-target="#bindPhoneModal">{{ \App\Services\Theme\BladeRenderer::text((($Lang['bind_now'] ?? null) ?? null)) }}</a>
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
                                    {{ \App\Services\Theme\BladeRenderer::text((($Lang['mailbox_binding'] ?? null) ?? null)) }}                                    @if(($Userinfo['user']['email'] ?? null))
                                    <small style="white-space: nowrap;">
                                        <span class="phonehide">{{ \App\Services\Theme\BladeRenderer::text((($Userinfo['user']['email'] ?? null) ?? null)) }}</span>
                                        <i class="fas fa-check-circle"></i>
                                        {{ \App\Services\Theme\BladeRenderer::text((($Lang['set'] ?? null) ?? null)) }}                                    </small>
                                    @endif
                                </h4>
                                <div class="security-item-desc">
                                    {{ \App\Services\Theme\BladeRenderer::text((($Lang['reset_password_notice'] ?? null) ?? null)) }}                                </div>
                            </div>
                            @if(($Userinfo['user']['email'] ?? null)&&$BindEmailChange==0)

                            <a class="btn btn-outline-primary w-md waves-effect waves-light" data-toggle="modal"
                               data-target="#changeEmailHandleModal1">{{ \App\Services\Theme\BladeRenderer::text((($Lang['modify'] ?? null) ?? null)) }}</a>
                            @elseif(($Userinfo['user']['email'] ?? null)&&$BindEmailChange==1)

                            <a class="btn btn-outline-primary w-md waves-effect waves-light" data-toggle="modal"
                               data-target="#changeEmailHandleModal2">{{ \App\Services\Theme\BladeRenderer::text((($Lang['modify'] ?? null) ?? null)) }}</a>
                            @else

                            <a class="btn btn-outline-primary w-md waves-effect waves-light" data-toggle="modal"
                               data-target="#bindEmailHandleModal">{{ \App\Services\Theme\BladeRenderer::text((($Lang['mailbox_binding'] ?? null) ?? null)) }}</a>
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
                                    {{ \App\Services\Theme\BladeRenderer::text((($Lang['real_name_authentications'] ?? null) ?? null)) }}                                    @if(($Userinfo['user']['certifi']['status'] ?? null)==1)
                                    <small style="white-space: nowrap;">
                                        <i class="fas fa-check-circle"></i>
                                        {{ \App\Services\Theme\BladeRenderer::text((($Lang['set'] ?? null) ?? null)) }}                                    </small>
                                    @endif
                                </h4>
                                <div class="security-item-desc">
                                    {{ \App\Services\Theme\BladeRenderer::text((($Lang['personal_security'] ?? null) ?? null)) }}                                </div>
                            </div>
                            @if(($Userinfo['user']['certifi']['status'] ?? null) == 1)
                            @if(($Userinfo['user']['certifi']['type'] ?? null) == 'certifi_person')
                            <a href="verified?action=enterprises&step=info"
                               class="btn btn-outline-primary w-md waves-effect waves-light">去企业认证</a>
                            @else
                            <a href="verified" class="btn btn-outline-primary w-md waves-effect waves-light">{{ \App\Services\Theme\BladeRenderer::text((($Lang['certified'] ?? null) ?? null)) }}</a>
                            @endif
                            @else
                            <a href="verified" class="btn btn-primary w-md waves-effect waves-light">{{ \App\Services\Theme\BladeRenderer::text((($Lang['not_certified'] ?? null) ?? null)) }}</a>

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
                                    {{ \App\Services\Theme\BladeRenderer::text((($Lang['secondary_verification'] ?? null) ?? null)) }}                                    @if(($Userinfo['user']['second_verify'] ?? null))
                                    <small style="white-space: nowrap;">
                                        <i class="fas fa-check-circle"></i>
                                        {{ \App\Services\Theme\BladeRenderer::text((($Lang['set'] ?? null) ?? null)) }}                                    </small>
                                    @endif
                                </h4>
                                <div class="security-item-desc">
                                    {{ \App\Services\Theme\BladeRenderer::text((($Lang['secondary_verification_details'] ?? null) ?? null)) }}                                </div>
                            </div>
                            @if(($Userinfo['user']['second_verify'] ?? null))

                            <a class="btn btn-primary w-md waves-effect waves-light"
                               onclick="closeSecondHandleClick()">{{ \App\Services\Theme\BladeRenderer::text((($Lang['close'] ?? null) ?? null)) }}</a>
                            @else

                            <a class="btn btn-primary w-md waves-effect waves-light" data-toggle="modal"
                               data-target="#toggleSecondVerifyModalOpen">{{ \App\Services\Theme\BladeRenderer::text((($Lang['opens_two'] ?? null) ?? null)) }}</a>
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
{{ \App\Services\Theme\BladeRenderer::text((($Lang['administration_details'] ?? null) ?? null)) }}</div>
</div>

<a class="btn btn-primary w-md waves-effect waves-light" onclick="showApiPwdHandleClick()">{{ \App\Services\Theme\BladeRenderer::text((($Lang['view_secret_key'] ?? null) ?? null)) }}</a>
</div>
</div> -->
                    <!-- Security-item END -->
                    @endif

                    @if($Bot==1)
                    <div class="security-item">
                        <div class="security-item-icon bg-primary">
                            <i class="far fa-link"></i>
                        </div>
                        <div class="security-item-info">
                            <div class="security-item-text">
                                <h4 class="security-item-title">
                                    {{ \App\Services\Theme\BladeRenderer::text((($Lang['interflow_license'] ?? null) ?? null)) }}                                </h4>
                                <div class="security-item-desc">
                                    {{ \App\Services\Theme\BladeRenderer::text((($Lang['interflow_license_details'] ?? null) ?? null)) }}                                </div>
                            </div>

                            <a class="btn btn-primary w-md waves-effect waves-light"
                               onclick="showInterflowlicenseHandleClick()">{{ \App\Services\Theme\BladeRenderer::text((($Lang['license'] ?? null) ?? null)) }}</a>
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
                                {{ \App\Services\Theme\BladeRenderer::text((($Lang['sms_reminder'] ?? null) ?? null)) }}                            </h4>
                            <div class="security-item-desc">
                                {{ \App\Services\Theme\BladeRenderer::text((($Lang['sms_settings'] ?? null) ?? null)) }}                            </div>
                        </div>
                        @if(!($Userinfo['user']['phonenumber'] ?? null))
                        <button data-v-2d646d70="" disabled="disabled" type="button"
                                class="btn btn-outline-primary w-md waves-effect waves-light">{{ \App\Services\Theme\BladeRenderer::text((($Lang['need_bind_mobile_phone'] ?? null) ?? null)) }}</button>
                        @elseif(($Userinfo['user']['is_login_sms_reminder'] ?? null)==1)

                        <a class="btn btn-outline-primary w-md waves-effect waves-light" data-toggle="modal"
                           data-target="#loginSmsReminderModal">{{ \App\Services\Theme\BladeRenderer::text((($Lang['cancel'] ?? null) ?? null)) }}</a>
                        @else

                        <a class="btn btn-outline-primary w-md waves-effect waves-light" data-toggle="modal"
                           data-target="#loginSmsReminderModalOpen">{{ \App\Services\Theme\BladeRenderer::text((($Lang['opens_two'] ?? null) ?? null)) }}</a>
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
                                {{ \App\Services\Theme\BladeRenderer::text((($Lang['email_reminder'] ?? null) ?? null)) }}                            </h4>
                            <div class="security-item-desc">
                                {{ \App\Services\Theme\BladeRenderer::text((($Lang['mailbox_settings'] ?? null) ?? null)) }}                            </div>
                        </div>
                        @if(!($Userinfo['user']['email'] ?? null))
                        <button data-v-2d646d70="" disabled="disabled" type="button"
                                class="btn btn-outline-primary w-md waves-effect waves-light">{{ \App\Services\Theme\BladeRenderer::text((($Lang['need_bind_mailbox'] ?? null) ?? null)) }}</button>
                        @elseif(($Userinfo['user']['email_remind'] ?? null)==1)

                        <a class="btn btn-outline-primary w-md waves-effect waves-light" data-toggle="modal"
                           data-target="#loginEmailReminderModal">{{ \App\Services\Theme\BladeRenderer::text((($Lang['cancel'] ?? null) ?? null)) }}</a>
                        @else

                        <a class="btn btn-outline-primary w-md waves-effect waves-light" data-toggle="modal"
                           data-target="#loginEmailReminderModalOpen">{{ \App\Services\Theme\BladeRenderer::text((($Lang['set_up_now'] ?? null) ?? null)) }}</a>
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
                <h4 class="card-title mb-4">{{ \App\Services\Theme\BladeRenderer::text((($Lang['third_party_login'] ?? null) ?? null)) }}</h4>
                @foreach((($Security['oauthBind'] ?? null) ?? []) as $oauth)
                <div class="security-item">
                    <div class="security-item-icon">
                        {{ \App\Services\Theme\BladeRenderer::text((($oauth['img'] ?? null) ?? null)) }}                    </div>
                    <div class="security-item-info">
                        <div class="security-item-text">
                            <h4 class="security-item-title">
                                {{ \App\Services\Theme\BladeRenderer::text((($oauth['name'] ?? null) ?? null)) }}
                            </h4>
                            <div class="security-item-desc">
                                @if(($oauth['oauth'] ?? null)=="bind")
                                {{ \App\Services\Theme\BladeRenderer::text((($Lang['nickname'] ?? null) ?? null)) }}：{{ \App\Services\Theme\BladeRenderer::text((($oauth['username'] ?? null) ?? null)) }}                                @elseif(($oauth['oauth'] ?? null) == 'unbind')
                                {{ \App\Services\Theme\BladeRenderer::text((($Lang['unbound'] ?? null) ?? null)) }}                                @endif
                            </div>
                        </div>
                        @if(($oauth['oauth'] ?? null) == 'unbind')
                        <a href="{{ \App\Services\Theme\BladeRenderer::text(\think\View::safeUrl((($oauth['url'] ?? null) ?? null), false)) }}" class="btn btn-primary w-md waves-effect waves-light">{{ \App\Services\Theme\BladeRenderer::text((($Lang['binding'] ?? null) ?? null)) }}</a>
                        @elseif(($oauth['oauth'] ?? null) == 'bind')
                        <a href="javascript: getModal('oauthBind/untie/{!! \think\View::scriptString((($oauth['dirName'] ?? null) ?? null)) !!}', '{!! \think\View::scriptString((($Lang['prompt'] ?? null) ?? null)) !!}', '{!! \think\View::scriptString((($Lang['make_sure_unbind'] ?? null) ?? null)) !!}{!! \think\View::scriptString((($oauth['name'] ?? null) ?? null)) !!}?', {status: 1});"
                           class="btn btn-outline-primary w-md waves-effect waves-light">{{ \App\Services\Theme\BladeRenderer::text((($Lang['solution'] ?? null) ?? null)) }}</a>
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


<!-- start: 修改密码模态框 -->
<div class="modal fade" id="modifyPasswordModal" tabindex="-1" role="dialog" aria-labelledby="exampleModalCenterTitle"
     aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered" role="document">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="exampleModalCenterTitle">@if(($Userinfo['user']['is_password'] ?? null)){{ \App\Services\Theme\BladeRenderer::text((($Lang['change_password'] ?? null) ?? null)) }}@else{{ \App\Services\Theme\BladeRenderer::text((($Lang['set_password'] ?? null) ?? null)) }}@endif</h5>
                <button type="button" class="close" data-dismiss="modal" aria-label="Close">
                    <span aria-hidden="true">&times;</span>
                </button>
            </div>
            <div class="modal-body">
                <form id="modifyPwdForm" class="needs-validation" novalidate>
                    @if(($Userinfo['user']['is_password'] ?? null))
                    <div class="form-group row">
                        <label class="col-sm-3 col-form-label">{{ \App\Services\Theme\BladeRenderer::text((($Lang['original_password'] ?? null) ?? null)) }}</label>
                        <div class="col-sm-8">
                            <div class="input-group auth-pass-inputgroup">
                                <input type="password" name="old_password" class="form-control old_password" id="oldPwd"
                                       onblur="oldPwdBlur()" placeholder="{{ \App\Services\Theme\BladeRenderer::text((($Lang['security_please_enter_password'] ?? null) ?? null)) }}" required />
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
                        <label class="col-sm-3 col-form-label">@if(($Userinfo['user']['is_password'] ?? null)){{ \App\Services\Theme\BladeRenderer::text((($Lang['new_password'] ?? null) ?? null)) }}@else{{ \App\Services\Theme\BladeRenderer::text((($Lang['password'] ?? null) ?? null)) }}@endif</label>
                        <div class="col-sm-8">
                            <div class="input-group">
                                <input type="password" name="password" class="form-control password" id="pwd" onblur="pwdBlur()"
                                       placeholder="@if(($Userinfo['user']['is_password'] ?? null)){{ \App\Services\Theme\BladeRenderer::text((($Lang['security_please_new_password'] ?? null) ?? null)) }}@else{{ \App\Services\Theme\BladeRenderer::text((($Lang['security_please_password'] ?? null) ?? null)) }}@endif"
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
                        <label class="col-sm-3 col-form-label">@if(($Userinfo['user']['is_password'] ?? null)){{ \App\Services\Theme\BladeRenderer::text((($Lang['repeat_new_password'] ?? null) ?? null)) }}@else{{ \App\Services\Theme\BladeRenderer::text((($Lang['repeat_then_password'] ?? null) ?? null)) }}@endif</label>
                        <div class="col-sm-8">
                            <div class="input-group">
                                <input type="password" name="re_password" class="form-control re_password" id="rePwd"
                                       onblur="rePwdBlur()"
                                       placeholder="@if(($Userinfo['user']['is_password'] ?? null)){{ \App\Services\Theme\BladeRenderer::text((($Lang['repeat_new_password'] ?? null) ?? null)) }}@else{{ \App\Services\Theme\BladeRenderer::text((($Lang['repeat_password'] ?? null) ?? null)) }}@endif"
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
                    @php($themeIncludeAttrs = \App\Services\Theme\BladeRenderer::includeAttributes(array (
  'type' => 'allow_resetpwd_captcha',
), get_defined_vars()))@php(ob_start())@include('clientarea.includes.verify', ['themeAutoInclude' => false, '__includeAttrs' => $themeIncludeAttrs] + $themeIncludeAttrs)<?= \App\Services\Theme\BladeRenderer::replaceIncludeAttributes(ob_get_clean(), $themeIncludeAttrs) ?>
                    @elseif(($Verify['allow_setpwd_captcha'] ?? null)==1&&!($Userinfo['user']['is_password'] ?? null))
                    @php($themeIncludeAttrs = \App\Services\Theme\BladeRenderer::includeAttributes(array (
  'type' => 'allow_setpwd_captcha',
), get_defined_vars()))@php(ob_start())@include('clientarea.includes.verify', ['themeAutoInclude' => false, '__includeAttrs' => $themeIncludeAttrs] + $themeIncludeAttrs)<?= \App\Services\Theme\BladeRenderer::replaceIncludeAttributes(ob_get_clean(), $themeIncludeAttrs) ?>
                    @endif
                </form>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-primary mr-2" id="modifyPwdSubmit"
                        onclick="modifyPwdCheckForm()">{{ \App\Services\Theme\BladeRenderer::text((($Lang['determine'] ?? null) ?? null)) }}</button>
                <button type="button" class="btn btn-outline-light" data-dismiss="modal">{{ \App\Services\Theme\BladeRenderer::text((($Lang['cancel'] ?? null) ?? null)) }}</button>
            </div>
        </div>
    </div>
</div>
<script>
    var _url = '';
var phoneType = '{!! \think\View::scriptString(($BindPhoneChange ?? null)) !!}'
var is_password = '{!! \think\View::scriptString((($Userinfo['user']['is_password'] ?? null) ?? null)) !!}';
var emailType = '{!! \think\View::scriptString(($BindEmailChange ?? null)) !!}'
var WebUrl = '/';
//修改密码input事件
function oldPwdBlur() {
var oldPwd = document.getElementById('oldPwd')
if (oldPwd && oldPwd.value == '') {
oldPwd.classList.remove("is-valid"); //清除合法状态
oldPwd.classList.add("is-invalid"); //添加非法状态
return
} else if (oldPwd) {
oldPwd.classList.remove("is-invalid");
oldPwd.classList.add("is-valid");
}
}

function validateCode() {
var valCode = document.getElementById('loginSmsReminderCode')
if (valCode.value == '') {
valCode.classList.remove("is-valid"); //清除合法状态
valCode.classList.add("is-invalid"); //添加非法状态
return
} else if (valCode) {
valCode.classList.remove("is-invalid");
valCode.classList.add("is-valid");
}
}

function emailReminderCode() {
var emailReminderCode = document.getElementById('loginEmailReminderCode')
if (emailReminderCode.value == '') {
emailReminderCode.classList.remove("is-valid"); //清除合法状态
emailReminderCode.classList.add("is-invalid"); //添加非法状态
return
} else if (emailReminderCode) {
emailReminderCode.classList.remove("is-invalid");
emailReminderCode.classList.add("is-valid");
}
}

function pwdBlur() {
var pwd = document.getElementById('pwd')
if (pwd.value == '') {
pwd.classList.remove("is-valid"); //清除合法状态
pwd.classList.add("is-invalid"); //添加非法状态
return
} else {
pwd.classList.remove("is-invalid");
pwd.classList.add("is-valid");
}
}

function rePwdBlur() {
var rePwd = document.getElementById('rePwd')
if (rePwd.value == '') {
rePwd.classList.remove("is-valid"); //清除合法状态
rePwd.classList.add("is-invalid"); //添加非法状态
return
} else {
rePwd.classList.remove("is-invalid");
rePwd.classList.add("is-valid");
}
}
//修改手机绑定模态框 input事件
function bindPhoneChangeCode1Blur() {
var code1 = document.getElementById('bindPhoneChangeCode1')
if (code1.value == '') {
code1.classList.remove("is-valid"); //清除合法状态
code1.classList.add("is-invalid"); //添加非法状态
return
} else {
code1.classList.remove("is-invalid");
code1.classList.add("is-valid");
}
}
//修改手机绑定模态框 input事件
function changeEmailHandleCodeBlur() {
var code1 = document.getElementById('changeEmailHandleCode1')
if (code1.value == '') {
code1.classList.remove("is-valid"); //清除合法状态
code1.classList.add("is-invalid"); //添加非法状态
return
} else {
code1.classList.remove("is-invalid");
code1.classList.add("is-valid");
}
}
</script>
<!-- end: 修改密码模态框 -->

<!-- start: 手机绑定模态框 -->
<div class="modal fade" id="bindPhoneModal" tabindex="-1" role="dialog" aria-labelledby="exampleModalCenterTitle"
     aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered" role="document">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="exampleModalCenterTitle">{{ \App\Services\Theme\BladeRenderer::text((($Lang['mobile_phone_binding'] ?? null) ?? null)) }}</h5>
                <button type="button" class="close" data-dismiss="modal" aria-label="Close">
                    <span aria-hidden="true">&times;</span>
                </button>
            </div>
            <div class="modal-body">
                <form>
                    <input type="hidden" value="{{ \App\Services\Theme\BladeRenderer::text(($Token ?? null)) }}" />
                    <input type="hidden" name="phone_code" value="+86" />
                    <div class="form-group row">
                        <label class="col-sm-3 col-form-label">{{ \App\Services\Theme\BladeRenderer::text((($Lang['phone_number'] ?? null) ?? null)) }}</label>
                        <div class="col-sm-8">
                            <input type="text" name="phone" class="form-control" id="phoneNum" placeholder="{{ \App\Services\Theme\BladeRenderer::text((($Lang['input_mobile'] ?? null) ?? null)) }}" />
                        </div>
                    </div>
                    @if(($Verify['allow_phone_bind_captcha'] ?? null)==1)
                    @php($themeIncludeAttrs = \App\Services\Theme\BladeRenderer::includeAttributes(array (
  'type' => 'allow_phone_bind_captcha',
  'id' => 'captchaPhone1',
), get_defined_vars()))@php(ob_start())@include('clientarea.includes.verify', ['themeAutoInclude' => false, '__includeAttrs' => $themeIncludeAttrs] + $themeIncludeAttrs)<?= \App\Services\Theme\BladeRenderer::replaceIncludeAttributes(ob_get_clean(), $themeIncludeAttrs) ?>
                    @endif
                    <div class="form-group row">
                        <label class="col-sm-3 col-form-label">{{ \App\Services\Theme\BladeRenderer::text((($Lang['verification_code'] ?? null) ?? null)) }}</label>
                        <div class="col-sm-8">
                            <div class="input-group">
                                <input type="text" name="code" class="form-control " id="code"
                                       placeholder="{{ \App\Services\Theme\BladeRenderer::text((($Lang['please_enter_code'] ?? null) ?? null)) }}" />
                                <div class="input-group-append">
                                    <button onclick="getCheckCode('bind_phone','phone','bind-phone-button','post', undefined, 'bindPhoneModal','captcha_allow_phone_bind_captchacaptchaPhone1')" class="btn btn-primary bind-phone-button" type="button">{{ \App\Services\Theme\BladeRenderer::text((($Lang['get_code'] ?? null) ?? null)) }}</button>
                                </div>
                            </div>
                        </div>
                    </div>

                </form>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-primary mr-2" id="bindPhoneSubmit"
                        onclick="bindPhoneCheckForm()">{{ \App\Services\Theme\BladeRenderer::text((($Lang['determine'] ?? null) ?? null)) }}</button>
                <button type="button" class="btn btn-outline-light" data-dismiss="modal">{{ \App\Services\Theme\BladeRenderer::text((($Lang['cancel'] ?? null) ?? null)) }}</button>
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
                <h5 class="modal-title" id="exampleModalCenterTitle">{{ \App\Services\Theme\BladeRenderer::text((($Lang['verify_original_phone'] ?? null) ?? null)) }}</h5>
                <button type="button" class="close" data-dismiss="modal" aria-label="Close">
                    <span aria-hidden="true">&times;</span>
                </button>
            </div>
            <div class="modal-body">
                <form>
                    <input type="hidden" value="{{ \App\Services\Theme\BladeRenderer::text(($Token ?? null)) }}" />
                    <input type="hidden" name="type" value="@if($BindPhoneChange==0)1<?php ?>@else<?php ?>2<?php ?>@endif" />
                    <input type="hidden" name="phone_code" value="+86" />
                    <div class="form-group row mb-4">
                        <label class="col-sm-3 col-form-label">{{ \App\Services\Theme\BladeRenderer::text((($Lang['phone_number'] ?? null) ?? null)) }}</label>
                        <div class="col-sm-8">
                            @if(($Userinfo['user']['phonenumber'] ?? null))
                            <input type="text" name="tel" readonly id="oldTel"
                                   value="{{ \App\Services\Theme\BladeRenderer::text(substr((string)(($Userinfo['user']['phonenumber'] ?? null) ?? null), 0,3)) }}****{{ \App\Services\Theme\BladeRenderer::text(substr((string)(($Userinfo['user']['phonenumber'] ?? null) ?? null), 7,11)) }}"
                                   class="form-control" placeholder="{{ \App\Services\Theme\BladeRenderer::text((($Lang['input_mobile'] ?? null) ?? null)) }}" />
                            @endif
                        </div>
                    </div>
                    @if(($Verify['allow_phone_bind_captcha'] ?? null)==1)
                    @php($themeIncludeAttrs = \App\Services\Theme\BladeRenderer::includeAttributes(array (
  'type' => 'allow_phone_bind_captcha',
  'id' => 'captchaPhone2',
), get_defined_vars()))@php(ob_start())@include('clientarea.includes.verify', ['themeAutoInclude' => false, '__includeAttrs' => $themeIncludeAttrs] + $themeIncludeAttrs)<?= \App\Services\Theme\BladeRenderer::replaceIncludeAttributes(ob_get_clean(), $themeIncludeAttrs) ?>
                    @endif
                    <div class="form-group row mb-0">
                        <label class="col-sm-3 col-form-label">{{ \App\Services\Theme\BladeRenderer::text((($Lang['verification_code'] ?? null) ?? null)) }}</label>
                        <div class="col-sm-8">
                            <div class="input-group">
                                <input type="text" name="code" id="bindPhoneChangeCode1" class="form-control "
                                       onblur="bindPhoneChangeCode1Blur()" placeholder="{{ \App\Services\Theme\BladeRenderer::text((($Lang['please_enter_code'] ?? null) ?? null)) }}" />
                                <div class="input-group-append">
                                    <button
                                            onclick="getCheckCode('bind_phone_code','tel','bind-phone-button1','get',1, 'bindPhoneChangeModal1','captcha_allow_phone_bind_captchacaptchaPhone2')"
                                            class="btn btn-primary bind-phone-button1" type="button">{{ \App\Services\Theme\BladeRenderer::text((($Lang['get_code'] ?? null) ?? null)) }}</button>
                                </div>
                            </div>
                        </div>
                    </div>
                </form>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-primary mr-2" id="bindPhoneChangeSubmit1"
                        onclick="phoneChangeBtn()">{{ \App\Services\Theme\BladeRenderer::text((($Lang['determine'] ?? null) ?? null)) }}</button>
                <button type="button" class="btn btn-outline-light" data-dismiss="modal">{{ \App\Services\Theme\BladeRenderer::text((($Lang['cancel'] ?? null) ?? null)) }}</button>
            </div>
        </div>
    </div>
</div>
<div class="modal fade" id="bindPhoneChangeModal2" tabindex="-1" role="dialog" aria-labelledby="exampleModalCenterTitle"
     aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered" role="document">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="exampleModalCenterTitle">{{ \App\Services\Theme\BladeRenderer::text((($Lang['bind_mobile_phone'] ?? null) ?? null)) }}</h5>
                <button type="button" class="close" data-dismiss="modal" aria-label="Close">
                    <span aria-hidden="true">&times;</span>
                </button>
            </div>
            <div class="modal-body">
                <form>
                    <input type="hidden" value="{{ \App\Services\Theme\BladeRenderer::text(($Token ?? null)) }}" />
                    <input type="hidden" name="type" value="@if($BindPhoneChange==0)1<?php ?>@else<?php ?>2<?php ?>@endif" />
                    <input type="hidden" name="phone_code" value="+86" />
                    <div class="form-group row mb-4">
                        <label class="col-sm-3 col-form-label">{{ \App\Services\Theme\BladeRenderer::text((($Lang['phone_number'] ?? null) ?? null)) }}</label>
                        <div class="col-sm-8">
                            <input type="text" name="tel" id="newTel" class="form-control" placeholder="{{ \App\Services\Theme\BladeRenderer::text((($Lang['input_mobile'] ?? null) ?? null)) }}" />
                        </div>
                    </div>
                    @if(($Verify['allow_phone_bind_captcha'] ?? null)==1)
                    @php($themeIncludeAttrs = \App\Services\Theme\BladeRenderer::includeAttributes(array (
  'type' => 'allow_phone_bind_captcha',
  'id' => 'captchaPhone3',
), get_defined_vars()))@php(ob_start())@include('clientarea.includes.verify', ['themeAutoInclude' => false, '__includeAttrs' => $themeIncludeAttrs] + $themeIncludeAttrs)<?= \App\Services\Theme\BladeRenderer::replaceIncludeAttributes(ob_get_clean(), $themeIncludeAttrs) ?>
                    @endif
                    <div class="form-group row mb-0">
                        <label class="col-sm-3 col-form-label">{{ \App\Services\Theme\BladeRenderer::text((($Lang['verification_code'] ?? null) ?? null)) }}</label>
                        <div class="col-sm-8">
                            <div class="input-group">
                                <input type="text" name="code" id="bindPhoneChangeCode2" class="form-control "
                                       placeholder="{{ \App\Services\Theme\BladeRenderer::text((($Lang['please_enter_code'] ?? null) ?? null)) }}" />
                                <div class="input-group-append">
                                    <button id="bindPhoneChangeCodeBtn2"
                                            onclick="getCheckCode('bind_phone_code','tel','bind-phone-button2','get',2, 'bindPhoneChangeModal2','captcha_allow_phone_bind_captchacaptchaPhone3')"
                                            class="btn btn-primary bind-phone-button2" type="button">{{ \App\Services\Theme\BladeRenderer::text((($Lang['get_code'] ?? null) ?? null)) }}</button>
                                </div>
                            </div>
                        </div>
                    </div>
                </form>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-primary mr-2" id="bindPhoneChangeSubmit2"
                        onclick="phoneChangeBtn2()">{{ \App\Services\Theme\BladeRenderer::text((($Lang['determine'] ?? null) ?? null)) }}</button>
                <button type="button" class="btn btn-outline-light" data-dismiss="modal">{{ \App\Services\Theme\BladeRenderer::text((($Lang['cancel'] ?? null) ?? null)) }}</button>
            </div>
        </div>
    </div>
</div>
<!-- start 短信提醒 关闭 -->
<div class="modal fade" id="loginSmsReminderModal" tabindex="-1" role="dialog" aria-labelledby="exampleModalCenterTitle"
     aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered" role="document">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="exampleModalCenterTitle">{{ \App\Services\Theme\BladeRenderer::text((($Lang['turn_off_sms_alert'] ?? null) ?? null)) }}</h5>
                <button type="button" class="close" data-dismiss="modal" aria-label="Close">
                    <span aria-hidden="true">&times;</span>
                </button>
            </div>
            <div class="modal-body">
                <form>
                    <input type="hidden" value="{{ \App\Services\Theme\BladeRenderer::text(($Token ?? null)) }}" />
                    <input type="hidden" name="phone_code" value="+86" />
                    <div class="form-group row">
                        <label class="col-sm-3 col-form-label">{{ \App\Services\Theme\BladeRenderer::text((($Lang['phone_number'] ?? null) ?? null)) }}</label>
                        <div class="col-sm-8">
                            <input type="text" name="name" readonly
                                   value="{{ \App\Services\Theme\BladeRenderer::text(substr((string)(($Userinfo['user']['phonenumber'] ?? null) ?? null), 0,3)) }}****{{ \App\Services\Theme\BladeRenderer::text(substr((string)(($Userinfo['user']['phonenumber'] ?? null) ?? null), 7,11)) }}"
                                   class="form-control" placeholder="{{ \App\Services\Theme\BladeRenderer::text((($Lang['input_mobile'] ?? null) ?? null)) }}" />
                        </div>
                    </div>
                    @if(($Verify['allow_cancel_sms_captcha'] ?? null)==1)
                    @php($themeIncludeAttrs = \App\Services\Theme\BladeRenderer::includeAttributes(array (
  'type' => 'allow_cancel_sms_captcha',
  'id' => 'captchaSms1',
), get_defined_vars()))@php(ob_start())@include('clientarea.includes.verify', ['themeAutoInclude' => false, '__includeAttrs' => $themeIncludeAttrs] + $themeIncludeAttrs)<?= \App\Services\Theme\BladeRenderer::replaceIncludeAttributes(ob_get_clean(), $themeIncludeAttrs) ?>
                    @endif
                    <div class="form-group row">
                        <label class="col-sm-3 col-form-label">{{ \App\Services\Theme\BladeRenderer::text((($Lang['verification_code'] ?? null) ?? null)) }}</label>
                        <div class="col-sm-8">
                            <div class="input-group">
                                <input type="text" name="code" class="form-control " id="loginSmsReminderCode"
                                       placeholder="{{ \App\Services\Theme\BladeRenderer::text((($Lang['please_enter_code'] ?? null) ?? null)) }}" onblur="validateCode()" />
                                <div class="input-group-append">
                                    <button
                                            onclick="getCheckCode('remind_send','phone','bind-phone-button','get', undefined, 'loginSmsReminderModal',id='captcha_allow_cancel_sms_captchacaptchaSms1')"
                                            class="btn btn-primary bind-phone-button" type="button">{{ \App\Services\Theme\BladeRenderer::text((($Lang['get_code'] ?? null) ?? null)) }}</button>
                                </div>

                            </div>
                        </div>
                    </div>

                </form>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-primary mr-2" id="loginSmsReminderSubmit"
                        onclick="loginSmsReminderCheckForm()">{{ \App\Services\Theme\BladeRenderer::text((($Lang['determine'] ?? null) ?? null)) }}</button>
                <button type="button" class="btn btn-outline-light" data-dismiss="modal">{{ \App\Services\Theme\BladeRenderer::text((($Lang['cancel'] ?? null) ?? null)) }}</button>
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
                <h5 class="modal-title">{{ \App\Services\Theme\BladeRenderer::text((($Lang['prompt'] ?? null) ?? null)) }}</h5>
                <button type="button" class="close" data-dismiss="modal" aria-label="Close">
                    <span aria-hidden="true">&times;</span>
                </button>
            </div>
            <div class="modal-body">
                <div class="d-flex align-items-center">
                    <i class="fas fa-exclamation-circle fs-20 text-warning mr-2"></i>
                    {{ \App\Services\Theme\BladeRenderer::text((($Lang['on_reminder'] ?? null) ?? null)) }}                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-primary mr-2" id="loginSmsReminderSubmitOpen"
                        onclick="smsSubmitOpenBtn()">{{ \App\Services\Theme\BladeRenderer::text((($Lang['determine'] ?? null) ?? null)) }}</button>
                <button type="button" class="btn btn-outline-light" data-dismiss="modal">{{ \App\Services\Theme\BladeRenderer::text((($Lang['cancel'] ?? null) ?? null)) }}</button>
            </div>
        </div>
    </div>
</div>

<!-- end -->


<!-- start: 邮箱绑定 -->
<div class="modal fade" id="bindEmailHandleModal" tabindex="-1" role="dialog" aria-labelledby="exampleModalCenterTitle"
     aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered" role="document">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">{{ \App\Services\Theme\BladeRenderer::text((($Lang['mailbox_binding'] ?? null) ?? null)) }}</h5>
                <button type="button" class="close" data-dismiss="modal" aria-label="Close">
                    <span aria-hidden="true">&times;</span>
                </button>
            </div>
            <div class="modal-body">
                <form>
                    <input type="hidden" value="{{ \App\Services\Theme\BladeRenderer::text(($Token ?? null)) }}" />
                    <div class="form-group row mb-4">
                        <label class="col-sm-3 col-form-label">{{ \App\Services\Theme\BladeRenderer::text((($Lang['mailbox'] ?? null) ?? null)) }}</label>
                        <div class="col-sm-8">
                            <input type="text" name="email" class="form-control" placeholder="{{ \App\Services\Theme\BladeRenderer::text((($Lang['please_input_email'] ?? null) ?? null)) }}"
                                   id="bindEmailHandleEmail" />
                        </div>
                    </div>
                    @if(($Verify['allow_email_bind_captcha'] ?? null)==1)
                    @php($themeIncludeAttrs = \App\Services\Theme\BladeRenderer::includeAttributes(array (
  'type' => 'allow_email_bind_captcha',
  'id' => 'captchaEmail1',
), get_defined_vars()))@php(ob_start())@include('clientarea.includes.verify', ['themeAutoInclude' => false, '__includeAttrs' => $themeIncludeAttrs] + $themeIncludeAttrs)<?= \App\Services\Theme\BladeRenderer::replaceIncludeAttributes(ob_get_clean(), $themeIncludeAttrs) ?>
                    @endif
                    <div class="form-group row mb-0">
                        <label class="col-sm-3 col-form-label">{{ \App\Services\Theme\BladeRenderer::text((($Lang['verification_code'] ?? null) ?? null)) }}</label>
                        <div class="col-sm-8">
                            <div class="input-group">
                                <input type="text" name="code" class="form-control" placeholder="{{ \App\Services\Theme\BladeRenderer::text((($Lang['please_enter_code'] ?? null) ?? null)) }}"
                                       id="bindEmailHandleCode" />
                                <div class="input-group-append">
                                    <button class="btn btn-primary bind-email-button"
                                            onclick="getCheckCode('bind_email','email','bind-email-button','post', undefined, 'bindEmailHandleModal','captcha_allow_email_bind_captchacaptchaEmail1')"
                                            type="button" id="button-addon2">{{ \App\Services\Theme\BladeRenderer::text((($Lang['get_code'] ?? null) ?? null)) }}</button>
                                </div>
                            </div>
                        </div>
                    </div>

                </form>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-primary mr-2" id="bindEmailHandleSubmit"
                        onclick="bindEmailHandleCheckForm()">{{ \App\Services\Theme\BladeRenderer::text((($Lang['determine'] ?? null) ?? null)) }}</button>
                <button type="button" class="btn btn-outline-light" data-dismiss="modal">{{ \App\Services\Theme\BladeRenderer::text((($Lang['cancel'] ?? null) ?? null)) }}</button>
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
                <h5 class="modal-title">{{ \App\Services\Theme\BladeRenderer::text((($Lang['verify_original_email'] ?? null) ?? null)) }}</h5>
                <button type="button" class="close" data-dismiss="modal" aria-label="Close">
                    <span aria-hidden="true">&times;</span>
                </button>
            </div>
            <div class="modal-body">
                <form>
                    <input type="hidden" value="{{ \App\Services\Theme\BladeRenderer::text(($Token ?? null)) }}" />
                    <input type="hidden" name="type" value="@if($BindEmailChange==0)1<?php ?>@else<?php ?>2<?php ?>@endif" />
                    <div class="form-group row mb-4">
                        <label class="col-sm-3 col-form-label">{{ \App\Services\Theme\BladeRenderer::text((($Lang['mailbox'] ?? null) ?? null)) }}</label>
                        <div class="col-sm-8">
                            <input type="text" name="email" id="changeEmailHandleEmail1" readonly value="{{ \App\Services\Theme\BladeRenderer::text((($Userinfo['user']['email'] ?? null) ?? null)) }}"
                                   class="form-control" placeholder="{{ \App\Services\Theme\BladeRenderer::text((($Lang['please_input_email'] ?? null) ?? null)) }}" />
                        </div>
                    </div>
                    @if(($Verify['allow_email_bind_captcha'] ?? null)==1)
                    @php($themeIncludeAttrs = \App\Services\Theme\BladeRenderer::includeAttributes(array (
  'type' => 'allow_email_bind_captcha',
  'id' => 'captchaEmail2',
), get_defined_vars()))@php(ob_start())@include('clientarea.includes.verify', ['themeAutoInclude' => false, '__includeAttrs' => $themeIncludeAttrs] + $themeIncludeAttrs)<?= \App\Services\Theme\BladeRenderer::replaceIncludeAttributes(ob_get_clean(), $themeIncludeAttrs) ?>
                    @endif
                    <div class="form-group row mb-0">
                        <label class="col-sm-3 col-form-label">{{ \App\Services\Theme\BladeRenderer::text((($Lang['verification_code'] ?? null) ?? null)) }}</label>
                        <div class="col-sm-8">
                            <div class="input-group">
                                <input type="text" name="code" id="changeEmailHandleCode1" onblur="changeEmailHandleCodeBlur()"
                                       class="form-control" placeholder="{{ \App\Services\Theme\BladeRenderer::text((($Lang['please_enter_code'] ?? null) ?? null)) }}" />
                                <div class="input-group-append">
                                    <button class="btn btn-primary bind-email-button1"
                                            onclick="getCheckCode('change_email','email','bind-email-button1','post',1, 'changeEmailHandleModal1','captcha_allow_email_bind_captchacaptchaEmail2')"
                                            type="button" id="button-addon2">{{ \App\Services\Theme\BladeRenderer::text((($Lang['get_code'] ?? null) ?? null)) }}</button>
                                </div>
                            </div>
                        </div>
                    </div>
                </form>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-primary mr-2" id="changeEmailHandleSubmit1"
                        onclick="changeEmailBtn()">{{ \App\Services\Theme\BladeRenderer::text((($Lang['determine'] ?? null) ?? null)) }}</button>
                <button type="button" class="btn btn-outline-light" data-dismiss="modal">{{ \App\Services\Theme\BladeRenderer::text((($Lang['cancel'] ?? null) ?? null)) }}</button>
            </div>
        </div>
    </div>
</div>
<div class="modal fade" id="changeEmailHandleModal2" tabindex="-1" role="dialog"
     aria-labelledby="exampleModalCenterTitle" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered" role="document">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">{{ \App\Services\Theme\BladeRenderer::text((($Lang['bind_new_mailbox'] ?? null) ?? null)) }}</h5>
                <button type="button" class="close" data-dismiss="modal" aria-label="Close">
                    <span aria-hidden="true">&times;</span>
                </button>
            </div>
            <div class="modal-body">
                <form>
                    <input type="hidden" value="{{ \App\Services\Theme\BladeRenderer::text(($Token ?? null)) }}" />
                    <input type="hidden" name="type" value="@if($BindEmailChange==0)1<?php ?>@else<?php ?>2<?php ?>@endif" id="captcha3" />
                    <div class="form-group row mb-4">
                        <label class="col-sm-3 col-form-label">{{ \App\Services\Theme\BladeRenderer::text((($Lang['mailbox'] ?? null) ?? null)) }}</label>
                        <div class="col-sm-8">
                            <input type="text" name="email" id="changeEmailHandleEmail2" class="form-control"
                                   placeholder="{{ \App\Services\Theme\BladeRenderer::text((($Lang['please_input_email'] ?? null) ?? null)) }}" />
                        </div>
                    </div>
                    @if(($Verify['allow_email_bind_captcha'] ?? null)==1)
                    @php($themeIncludeAttrs = \App\Services\Theme\BladeRenderer::includeAttributes(array (
  'type' => 'allow_email_bind_captcha',
  'id' => 'captchaEmail3',
), get_defined_vars()))@php(ob_start())@include('clientarea.includes.verify', ['themeAutoInclude' => false, '__includeAttrs' => $themeIncludeAttrs] + $themeIncludeAttrs)<?= \App\Services\Theme\BladeRenderer::replaceIncludeAttributes(ob_get_clean(), $themeIncludeAttrs) ?>
                    @endif
                    <div class="form-group row mb-0">
                        <label class="col-sm-3 col-form-label">{{ \App\Services\Theme\BladeRenderer::text((($Lang['verification_code'] ?? null) ?? null)) }}</label>
                        <div class="col-sm-8">
                            <div class="input-group">
                                <input type="text" name="code" id="changeEmailHandleCode2" class="form-control"
                                       placeholder="{{ \App\Services\Theme\BladeRenderer::text((($Lang['please_enter_code'] ?? null) ?? null)) }}" />
                                <div class="input-group-append">
                                    <button class="btn btn-primary bind-email-button2"
                                            onclick="getCheckCode('change_email','email','bind-email-button2','post',2, 'changeEmailHandleModal2','captcha_allow_email_bind_captchacaptchaEmail3')"
                                            type="button" id="button-addon2">{{ \App\Services\Theme\BladeRenderer::text((($Lang['get_code'] ?? null) ?? null)) }}</button>
                                </div>
                            </div>
                        </div>
                    </div>
                </form>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-primary mr-2" id="changeEmailHandleSubmit2"
                        onclick="changeEmailBtn2()">{{ \App\Services\Theme\BladeRenderer::text((($Lang['determine'] ?? null) ?? null)) }}</button>
                <button type="button" class="btn btn-outline-light" data-dismiss="modal">{{ \App\Services\Theme\BladeRenderer::text((($Lang['cancel'] ?? null) ?? null)) }}</button>
            </div>
        </div>
    </div>
</div>
<!-- start: 邮箱提醒 关闭 -->
<div class="modal fade" id="loginEmailReminderModal" tabindex="-1" role="dialog"
     aria-labelledby="exampleModalCenterTitle" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered" role="document">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">{{ \App\Services\Theme\BladeRenderer::text((($Lang['off_reminder'] ?? null) ?? null)) }}</h5>
                <button type="button" class="close" data-dismiss="modal" aria-label="Close">
                    <span aria-hidden="true">&times;</span>
                </button>
            </div>
            <div class="modal-body">
                <form>
                    <input type="hidden" value="{{ \App\Services\Theme\BladeRenderer::text(($Token ?? null)) }}" />
                    <div class="form-group row mb-4">
                        <label class="col-sm-3 col-form-label">{{ \App\Services\Theme\BladeRenderer::text((($Lang['mailbox'] ?? null) ?? null)) }}</label>
                        <div class="col-sm-8">
                            <input type="text" name="email" readonly value="{{ \App\Services\Theme\BladeRenderer::text((($Userinfo['user']['email'] ?? null) ?? null)) }}" class="form-control"
                                   placeholder="{{ \App\Services\Theme\BladeRenderer::text((($Lang['please_input_email'] ?? null) ?? null)) }}" />
                        </div>
                    </div>
                    @if(($Verify['allow_cancel_email_captcha'] ?? null)==1)
                    @php($themeIncludeAttrs = \App\Services\Theme\BladeRenderer::includeAttributes(array (
  'type' => 'allow_cancel_email_captcha',
), get_defined_vars()))@php(ob_start())@include('clientarea.includes.verify', ['themeAutoInclude' => false, '__includeAttrs' => $themeIncludeAttrs] + $themeIncludeAttrs)<?= \App\Services\Theme\BladeRenderer::replaceIncludeAttributes(ob_get_clean(), $themeIncludeAttrs) ?>
                    @endif
                    <div class="form-group row mb-0">
                        <label class="col-sm-3 col-form-label">{{ \App\Services\Theme\BladeRenderer::text((($Lang['verification_code'] ?? null) ?? null)) }}</label>
                        <div class="col-sm-8">
                            <div class="input-group">
                                <input type="text" name="code" id="loginEmailReminderCode" class="form-control"
                                       placeholder="{{ \App\Services\Theme\BladeRenderer::text((($Lang['please_enter_code'] ?? null) ?? null)) }}" onblur="emailReminderCode()" />
                                <div class="input-group-append">
                                    <button class="btn btn-primary bind-email-button"
                                            onclick="getCheckCode('remind_email_send','email','bind-email-button','get', undefined, 'loginEmailReminderModal','captcha_allow_cancel_email_captcha')"
                                            type="button" id="button-addon2">{{ \App\Services\Theme\BladeRenderer::text((($Lang['get_code'] ?? null) ?? null)) }}</button>
                                </div>
                            </div>
                        </div>
                    </div>

                </form>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-primary mr-2" id="loginEmailReminderSubmit"
                        onclick="loginEmailReminderCheckForm()">{{ \App\Services\Theme\BladeRenderer::text((($Lang['determine'] ?? null) ?? null)) }}</button>
                <button type="button" class="btn btn-outline-light" data-dismiss="modal">{{ \App\Services\Theme\BladeRenderer::text((($Lang['cancel'] ?? null) ?? null)) }}</button>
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
                <h5 class="modal-title">{{ \App\Services\Theme\BladeRenderer::text((($Lang['prompt'] ?? null) ?? null)) }}</h5>
                <button type="button" class="close" data-dismiss="modal" aria-label="Close">
                    <span aria-hidden="true">&times;</span>
                </button>
            </div>
            <div class="modal-body">
                <div class="d-flex align-items-center">
                    <i class="fas fa-exclamation-circle fs-20 text-warning mr-2"></i>
                    {{ \App\Services\Theme\BladeRenderer::text((($Lang['open_mailbox_reminder'] ?? null) ?? null)) }}                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-primary mr-2" id="loginEmailReminderSubmitOpen"
                        onclick="loginEmailReminderSubmitOpen()">{{ \App\Services\Theme\BladeRenderer::text((($Lang['determine'] ?? null) ?? null)) }}</button>
                <button type="button" class="btn btn-outline-light" data-dismiss="modal">{{ \App\Services\Theme\BladeRenderer::text((($Lang['cancel'] ?? null) ?? null)) }}</button>
            </div>
        </div>
    </div>
</div>
<!-- start: 二次验证 开启 -->
<div class="modal fade" id="toggleSecondVerifyModalOpen" tabindex="-1" role="dialog"
     aria-labelledby="exampleModalCenterTitle" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered" role="document">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">{{ \App\Services\Theme\BladeRenderer::text((($Lang['prompt'] ?? null) ?? null)) }}</h5>
                <button type="button" class="close" data-dismiss="modal" aria-label="Close">
                    <span aria-hidden="true">&times;</span>
                </button>
            </div>
            <div class="modal-body">
                <div class="d-flex align-items-center">
                    <i class="fas fa-exclamation-circle fs-20 text-warning mr-2"></i>
                    {{ \App\Services\Theme\BladeRenderer::text((($Lang['determine_verification'] ?? null) ?? null)) }}                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-outline-light" data-dismiss="modal">{{ \App\Services\Theme\BladeRenderer::text((($Lang['cancel'] ?? null) ?? null)) }}</button>
                <button type="button" class="btn btn-primary mr-2" id="toggleSecondVerifySubmitOpen"
                        onclick="toggleSecondVerifySubmitOpen()">{{ \App\Services\Theme\BladeRenderer::text((($Lang['determine'] ?? null) ?? null)) }}</button>
            </div>
        </div>
    </div>
</div>

<!-- start: api -->
<div class="modal fade" id="getapiModal" tabindex="-1" role="dialog" aria-labelledby="exampleModalCenterTitle"
     aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered" role="document">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">{{ \App\Services\Theme\BladeRenderer::text((($Lang['modify_key'] ?? null) ?? null)) }}</h5>
                <button type="button" class="close" data-dismiss="modal" aria-label="Close">
                    <span aria-hidden="true">&times;</span>
                </button>
            </div>
            <div class="modal-body">
                <form>
                    <div class="form-group row">
                        <label class="col-sm-2 col-form-label">{{ \App\Services\Theme\BladeRenderer::text((($Lang['api_key'] ?? null) ?? null)) }}</label>
                        <div class="col-sm-9">
                            <div class="input-group">
                                <input id="copy-apiss" type="password" name="api" value="{{ \App\Services\Theme\BladeRenderer::text((($Userinfo['user']['api_password'] ?? null) ?? null)) }}"
                                       data-clipboard-text="{{ \App\Services\Theme\BladeRenderer::text((($Userinfo['user']['api_password'] ?? null) ?? null)) }}" class="form-control api_passwordss"
                                       placeholder="{{ \App\Services\Theme\BladeRenderer::text((($Lang['please_enter_code'] ?? null) ?? null)) }}" />
                                <div class="input-group-append">
                                    <button type="button" class="btn btn-secondary btn-password">
                                        <i class="fas fa-eye"></i>
                                    </button>
                                </div>
                            </div>
                        </div>
                    </div>
                    <div class="form-group row mb-0">
                        <label class="col-sm-2"></label>
                        <div class="col-sm-8">
                            <button type="button" class="btn btn-default btn-sm btn-copies w-xs mr-1"
                                    data-clipboard-target="#copy-apiss" id="btn-copies" onclick="cpBtn()">
                                {{ \App\Services\Theme\BladeRenderer::text((($Lang['copy'] ?? null) ?? null)) }}                            </button>
                            <button type="button" onClick="getApiPwd()" class="btn btn-default btn-sm btn-random w-xs">
                                {{ \App\Services\Theme\BladeRenderer::text((($Lang['reset'] ?? null) ?? null)) }}                            </button>
                        </div>
                    </div>
                </form>
                <script src="@themeAsset('assets/libs/clipboard/clipboard.min.js')"></script>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-primary mr-2" id="getapiModalSubmit"
                        onclick="getapiModalCheckForm()">{{ \App\Services\Theme\BladeRenderer::text((($Lang['determine'] ?? null) ?? null)) }}</button>
                <button type="button" class="btn btn-outline-light" data-dismiss="modal">{{ \App\Services\Theme\BladeRenderer::text((($Lang['cancel'] ?? null) ?? null)) }}</button>
            </div>
        </div>
    </div>
</div>

<!-- start: interflow -->
<div class="modal fade" id="interflowModal" tabindex="-1" role="dialog" aria-labelledby="exampleModalCenterTitle"
     aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered" role="document">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">{{ \App\Services\Theme\BladeRenderer::text((($Lang['seting_license'] ?? null) ?? null)) }}</h5>

                <button type="button" class="close" data-dismiss="modal" aria-label="Close">
                    <span aria-hidden="true">&times;</span>
                </button>
            </div>
            <div class="modal-body">
                <form id="accountbind-form">

                    <div class="form-group row">
                        <label class="col-sm-2 col-form-label" name="i_type">
                        </label>
                        <div class="col-sm-9">
                            <div class="input-group">
                                <input id="copy-apiss" name="qq" class="form-control" />
                            </div>
                        </div>
                    </div>

                </form>
                <script src="@themeAsset('assets/libs/clipboard/clipboard.min.js')"></script>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-primary mr-2" id="getapiModalSubmit"
                        onclick="getapiModalCheckForm()">{{ \App\Services\Theme\BladeRenderer::text((($Lang['determine'] ?? null) ?? null)) }}</button>
                <button type="button" class="btn btn-outline-light" data-dismiss="modal">{{ \App\Services\Theme\BladeRenderer::text((($Lang['cancel'] ?? null) ?? null)) }}</button>
            </div>
        </div>
    </div>
</div>

<script src="@themeAsset('assets/js/security.js')"></script><?php if ($themeAutoInclude ?? false) include \App\Services\Theme\BladeRenderer::compiledLayout('clientarea.footer'); ?>
