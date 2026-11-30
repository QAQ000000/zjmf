<?php

namespace App\Services\Client;

use App\Services\Logic\Email;
use App\Services\Logic\Sms;
use App\Support\ClientRequestRecord;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;

final class VerificationCodeSender
{
    private const ACTIONS = [
        'login_phone_code' => 'allow_login_code_captcha', 'register_phone' => 'allow_register_phone_captcha',
        'register_email' => 'allow_register_email_captcha', 'pwreset_phone' => 'allow_phone_forgetpwd_captcha',
        'pwreset_email' => 'allow_email_forgetpwd_captcha', 'second_phone' => null, 'second_email' => null,
        'bind_phone' => 'allow_phone_bind_captcha', 'bind_email' => 'allow_email_bind_captcha',
        'login_notice_phone' => 'allow_cancel_sms_captcha', 'login_notice_email' => 'allow_cancel_email_captcha',
    ];

    public function send(Request $request): array
    {
        $data = $request->only(['action', 'type', 'account', 'phone_code', 'captcha', 'idtoken']);
        $validation = validator($data, ['action' => 'required|string', 'type' => 'required|in:email,phone',
            'account' => 'required|string|max:190', 'phone_code' => 'sometimes|string|regex:/^\+?[0-9]{1,5}$/',
            'captcha' => 'sometimes|string|max:32', 'idtoken' => 'sometimes|string|max:64']);
        if ($validation->fails()) {
            return $this->failure($validation->errors()->first());
        }
        $action = $data['action'];
        $type = $data['type'];
        if (! array_key_exists($action, self::ACTIONS) || ! str_contains($action, $type)) {
            return $this->failure('不支持的验证码操作');
        }
        $uid = (int) $request->attributes->get('uid', 0);
        $account = $data['account'];
        $phoneCode = ltrim($data['phone_code'] ?? '86', '+');
        $isRegistration = str_starts_with($action, 'register_');
        $isBinding = str_starts_with($action, 'bind_');
        $isNotice = str_starts_with($action, 'login_notice_');
        if (($isBinding || $isNotice) && $uid <= 0) {
            return ['status' => 405, 'msg' => '请登录后再试'];
        }
        if ($isRegistration && ! configuration('allow_register_'.$type)) {
            return $this->failure('此注册方式未开启');
        }
        if (($action === 'login_phone_code' || str_starts_with($action, 'pwreset_')) && ! configuration('allow_login_'.$type)) {
            return $this->failure('此登录方式未开启');
        }
        if (str_starts_with($action, 'second_') && (! configuration('second_verify_home')
            || ! in_array($type, explode(',', (string) configuration('second_verify_action_home_type')), true))) {
            return $this->failure('此二次验证方式未开启');
        }
        if ($type === 'email' && ! filter_var($account, FILTER_VALIDATE_EMAIL)) {
            return $this->failure('邮箱格式错误');
        }
        if ($type === 'phone' && preg_match('/^[0-9]{4,15}$/D', $account) !== 1) {
            return $this->failure('手机号格式错误');
        }
        $query = DB::table('clients')->where($type === 'email' ? 'email' : 'phonenumber', $account);
        if ($type === 'phone') {
            $query->where('phone_code', $phoneCode);
        }
        $client = $query->first(['id', 'status']);
        if ($isRegistration && ($client !== null || ($type === 'email' && DB::table('contacts')->where('email', $account)->exists()))) {
            return $this->failure('此账户已存在');
        }
        if (! $isRegistration && ! $isBinding && ($client === null || (int) $client->status !== 1)) {
            return $this->failure('账户不存在或已停用');
        }
        if ($isNotice) {
            $owner = ClientRequestRecord::read($uid);
            if ($account !== (string) ($owner[$type === 'email' ? 'email' : 'phonenumber'] ?? '')) {
                return $this->failure('验证码接收账户不匹配');
            }
        }
        $captchaFlag = self::ACTIONS[$action];
        if ($captchaFlag !== null && configuration('is_captcha') && configuration($captchaFlag)) {
            $expected = Cache::get('code_'.($data['idtoken'] ?? ''));
            if (! is_scalar($expected) || empty($data['captcha']) || ! hash_equals((string) $expected, strtoupper($data['captcha']))) {
                return $this->failure('图形验证码错误');
            }
        }
        $rateKey = 'client_spa_verification_ip_'.hash('sha256', (string) $request->ip());
        if (Cache::has('verification_code_time_'.$account) || RateLimiter::tooManyAttempts($rateKey, 10)) {
            return $this->failure('发送频繁，请稍后重试');
        }
        RateLimiter::hit($rateKey, 300);
        $code = (string) random_int(100000, 999999);
        if (! $this->deliver($type, $account, $phoneCode, (int) ($client->id ?? $uid), $code, $request)) {
            return $this->failure('验证码发送失败');
        }
        Cache::put('verification_code_'.$action.($type === 'phone' ? $phoneCode : '').$account, $code, 300);
        Cache::put('verification_code_time_'.$account, $code, 60);

        return ['status' => 200, 'msg' => '验证码已发送'];
    }

    public function sendForAction(Request $request): array
    {
        $data = $request->only(['action', 'type']);
        $validator = validator($data, ['action' => 'required|string', 'type' => 'required|in:email,phone']);
        if ($validator->fails()) {
            return $this->failure($validator->errors()->first());
        }
        $action = $data['action'];
        $type = $data['type'];
        if (! in_array($action, array_column(config('second_verify_action_home', []), 'name'), true)
            || ! in_array($type, explode(',', (string) configuration('second_verify_action_home_type')), true)) {
            return $this->failure('不支持的安全验证操作');
        }
        $uid = (int) $request->attributes->get('uid', 0);
        $client = ClientRequestRecord::read($uid);
        $account = (string) ($client[$type === 'email' ? 'email' : 'phonenumber'] ?? '');
        if ($uid <= 0 || $account === '') {
            return $this->failure('未绑定此验证方式');
        }
        if ((int) $request->attributes->get('contactid', 0) > 0 && in_array($action, ['get_api_pwd', 'modify_api_pwd', 'modify_password', 'closed'], true)) {
            return ['status' => 403, 'msg' => '子账号无权操作主账号凭据'];
        }
        $key = $action.'_'.$account;
        if (Cache::has($key.'_time')) {
            return $this->failure('发送频繁，请稍后重试');
        }
        $code = (string) random_int(100000, 999999);
        if (! $this->deliver($type, $account, ltrim((string) ($client['phone_code'] ?? '86'), '+'), $uid, $code, $request)) {
            return $this->failure('验证码发送失败');
        }
        Cache::put($key, $code, 300);
        Cache::put($key.'_time', $code, 60);

        return ['status' => 200, 'msg' => '验证码已发送'];
    }

    private function deliver(string $type, string $account, string $phoneCode, int $uid, string $code, Request $request): bool
    {
        try {
            if ($type === 'email') {
                $result = app(Email::class)->sendEmailCode($account, $code);
                $sent = $result === true || (is_array($result) && ($result['status'] ?? null) === 'success');
            } else {
                $domestic = $phoneCode === '86';
                if (! configuration($domestic ? 'shd_allow_sms_send' : 'shd_allow_sms_send_global')) {
                    return false;
                }
                $phone = $domestic ? $account : $phoneCode.$account;
                $limit = sendmsglimit($phone);
                if (($limit['status'] ?? 400) === 400) {
                    return false;
                }
                $result = app(Sms::class)->sendSms(8, $phone, ['code' => $code], false, $uid);
                $sent = is_array($result) && ($result['status'] ?? 0) === 200;
                if ($sent) {
                    DB::table('sendmsglimit')->insert(['ip' => (string) $request->ip(), 'phone' => $phone, 'time' => time()]);
                }
            }

            return $sent;
        } catch (\Throwable $error) {
            report($error);

            return false;
        }
    }

    private function failure(string $message): array
    {
        return ['status' => 400, 'msg' => $message];
    }
}
