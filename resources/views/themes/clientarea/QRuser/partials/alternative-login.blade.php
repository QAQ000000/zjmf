<form id="emailCodeForm" @if($emailPasswordLogin) hidden @endif>
    <div class="loginFormDiv">
        <div class="inputField">
            <input type="email" name="email" id="emailCodeAccount" class="iam-input-text" placeholder="{{ $Lang['please_enter_your'] ?? '请输入' }}{{ $Lang['mailbox'] ?? '邮箱' }}" aria-label="登录邮箱" autocomplete="email" required>
        </div>
    </div>
    @include('theme::includes.verify', ['type' => 'allow_login_email_captcha', 'positon' => 'top', 'id' => 'email-code-login'])
    <div class="loginFormDiv">
        <div class="inputField pwdInputField email-code-row">
            <input type="text" name="code" class="iam-input-text captcha" placeholder="{{ $Lang['please_enter_code'] ?? '请输入验证码' }}" aria-label="邮箱登录验证码" autocomplete="one-time-code" inputmode="numeric" maxlength="6" required>
            <div class="input-group-append" style="height:46px;">
                <button class="btn btn-primary" type="button" data-email-send aria-label="发送登录验证码">{{ $Lang['get_code'] ?? '获取验证码' }}</button>
            </div>
        </div>
    </div>
    <div class="buttonAreaDiv">
        <div class="zdbtn loginBtn">
            <button class="ng-binding align-items-center" type="submit">{{ $Lang['sign_in'] ?? '登录' }}</button>
        </div>
    </div>
</form>
