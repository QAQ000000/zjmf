<?php

namespace App\Services\Captcha;

use App\Services\Captcha\Contracts\CaptchaDriver;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Symfony\Component\HttpFoundation\Response;

class CaptchaManager
{
    public const ADMIN = 'allow_login_admin_captcha';

    public const LOGIN_PURPOSES = [
        'allow_login_phone_captcha', 'allow_login_email_captcha', 'allow_login_id_captcha', 'allow_login_code_captcha',
    ];

    public const PURPOSES = [
        ...self::LOGIN_PURPOSES, self::ADMIN,
        'allow_register_phone_captcha', 'allow_register_email_captcha',
        'allow_phone_forgetpwd_captcha', 'allow_email_forgetpwd_captcha',
        'allow_setpwd_captcha', 'allow_resetpwd_captcha',
        'allow_phone_bind_captcha', 'allow_email_bind_captcha',
        'allow_cancel_sms_captcha', 'allow_cancel_email_captcha',
    ];

    public const MODES = ['off', 'always', 'threshold'];

    public function __construct(private CaptchaDriverRegistry $registry)
    {
    }

    public function triggerMode(): string
    {
        $mode = configuration('captcha_trigger_mode');
        if (in_array($mode, self::MODES, true)) {
            return $mode;
        }

        if (configuration('login_error_switch')) {
            return 'threshold';
        }

        return configuration('is_captcha') ? 'always' : 'off';
    }

    public function threshold(): int
    {
        $count = configuration('captcha_threshold') ?? configuration('login_error_max_num') ?? 3;
        return max(1, min(30, (int) $count));
    }

    public function isRequired(string $purpose, ?Request $request = null, ?string $account = null): bool
    {
        $mode = $this->triggerMode();
        if ($mode === 'off' || !$this->purposeEnabled($purpose)) {
            return false;
        }

        return $mode === 'always' || $this->hasReachedThreshold($purpose, $request ?? request(), $account);
    }

    public function purposeEnabled(string $purpose): bool
    {
        return in_array($purpose, self::PURPOSES, true) && (bool) configuration($purpose);
    }

    public function flags(array $purposes): array
    {
        $flags = ['is_captcha' => (int) ($this->triggerMode() !== 'off')];
        foreach ($purposes as $purpose) {
            $flags[$purpose] = (int) $this->isRequired($purpose);
        }

        // The legacy login form uses one input and image for email and numeric IDs.
        if (isset($flags['allow_login_email_captcha'], $flags['allow_login_id_captcha'])) {
            $flags['allow_login_email_captcha'] |= $flags['allow_login_id_captcha'];
        }

        return $flags;
    }

    public function recordFailure(string $purpose, ?Request $request = null, ?string $account = null): void
    {
        foreach ($this->failureKeys($purpose, $request ?? request(), $account) as $key) {
            Cache::lock($key . ':lock', 5)->block(5, static function () use ($key): void {
                $count = (int) Cache::get($key, 0);
                Cache::put($key, min(30, $count + 1), 900);
            });
        }
    }

    public function clearFailures(string $purpose, ?Request $request = null, ?string $account = null): void
    {
        foreach ($this->failureKeys($purpose, $request ?? request(), $account) as $key) {
            Cache::lock($key . ':lock', 5)->block(5, static fn () => Cache::forget($key));
        }
    }

    private function hasReachedThreshold(string $purpose, Request $request, ?string $account): bool
    {
        $threshold = $this->threshold();
        foreach ($this->failureKeys($purpose, $request, $account) as $key) {
            if ((int) Cache::get($key, 0) >= $threshold) {
                return true;
            }
        }

        return false;
    }

    private function failureKeys(string $purpose, Request $request, ?string $account): array
    {
        $account ??= $this->account($purpose, $request);
        $prefix = 'captcha:failures:' . $purpose . ':';
        $keys = [$prefix . 'ip:' . hash('sha256', (string) $request->ip())];
        if ($account !== null && trim($account) !== '') {
            $keys[] = $prefix . 'account:' . hash('sha256', strtolower(trim($account)));
        }

        return $keys;
    }

    private function account(string $purpose, Request $request): ?string
    {
        $field = match ($purpose) {
            self::ADMIN => 'username',
            'allow_login_phone_captcha', 'allow_login_code_captcha', 'allow_register_phone_captcha',
            'allow_phone_forgetpwd_captcha', 'allow_phone_bind_captcha' => 'phone',
            'allow_setpwd_captcha', 'allow_resetpwd_captcha' => null,
            default => 'email',
        };
        $account = $request->input('account');
        if (!$request->isMethod('GET') || !is_string($account)) {
            $account = $field === null ? null : $request->input($field);
        }

        $uid = $request->attributes->get('uid');
        return is_string($account) && $account !== '' ? $account : ($uid ? 'client:' . $uid : null);
    }

    public function driver(string $purpose = ''): CaptchaDriver
    {
        $key = (string) configuration('captcha_active_driver');
        if ($purpose === self::ADMIN && configuration('captcha_admin_fallback_image')) {
            $key = 'image';
        }

        return $this->registry->get($key) ?? $this->registry->get('image');
    }

    public function verifyIfRequired(string $purpose): bool
    {
        return !$this->isRequired($purpose) || $this->verify($purpose);
    }

    public function verify(string $purpose): bool
    {
        $driver = $this->driver($purpose);
        $request = request();
        $config = $this->config($driver);
        $verified = $driver->verify($request, $this->imagePurpose($driver, $purpose, $request->input('captcha_instance')), $config);
        if (!$verified && $driver->key() === 'image' && $purpose === 'allow_login_id_captcha') {
            $verified = $driver->verify($request, $this->imagePurpose($driver, 'allow_login_email_captcha', $request->input('captcha_instance')), $config);
        }
        if ($verified && $this->triggerMode() === 'threshold') {
            $this->clearFailures($purpose);
        }

        return $verified;
    }

    public function verifyLegacyImage(?string $code, string $purpose): bool
    {
        if ($code === null || $code === '') {
            return false;
        }
        $driver = $this->registry->get('image');
        return $driver->verifyCode($code, $purpose, $purpose === '' ? [] : $this->config($driver));
    }

    private function imagePurpose(CaptchaDriver $driver, string $purpose, mixed $instance): string
    {
        if ($driver->key() === 'image' && is_string($instance) && preg_match('/\A[a-f0-9]{32}\z/', $instance)) {
            return $purpose . ':' . $instance;
        }

        return $purpose;
    }

    public function challengeResponse(Request $request, bool $admin = false): Response|array
    {
        $purpose = $admin ? self::ADMIN : $request->query('name', 'allow_login_email_captcha');
        if (!is_string($purpose) || (!$admin && $purpose === self::ADMIN) || !in_array($purpose, self::PURPOSES, true)) {
            return jsons(['status' => 400, 'msg' => '未开启验证码']);
        }

        $driver = $this->driver($purpose);
        $asJson = $request->query('format') === 'json' || ($driver->key() !== 'image' && $request->expectsJson());
        $required = $this->isRequired($purpose, $request);
        $legacyImage = !$asJson && !$admin && $driver->key() === 'image'
            && $this->triggerMode() === 'threshold'
            && ($this->purposeEnabled($purpose)
                || ($purpose === 'allow_login_email_captcha' && $this->purposeEnabled('allow_login_id_captcha')));
        if (!$asJson && $purpose === 'allow_login_email_captcha') {
            $required = $required || $this->isRequired('allow_login_id_captcha', $request);
        }
        if (!$required && !$asJson && !$legacyImage) {
            return jsons(['status' => 400, 'msg' => '未开启验证码']);
        }

        $challenge = $required || $legacyImage
            ? $driver->challenge($this->imagePurpose($driver, $purpose, $request->query('captcha_instance')), $request, $this->config($driver))
            : [];
        $image = $challenge['response'] ?? null;
        unset($challenge['response']);
        if ($image instanceof Response) {
            if (!$asJson) {
                return $image;
            }
            $challenge['image'] = 'data:image/png;base64,' . base64_encode($image->getContent());
        }

        return response()->json(['status' => 200, 'data' => [
            'required' => $required, 'trigger_mode' => $this->triggerMode(), 'driver' => $driver->key(),
            'meta' => $driver->meta(), 'challenge' => $challenge,
        ]])->header('Cache-Control', 'no-store, private');
    }

    /**
     * Track the result of attempts that can fail authentication. The original
     * response type is retained for callers that render a page from the result.
     */
    public function track(string $purpose, callable $attempt, ?string $account = null, bool $clearOnSuccess = true): mixed
    {
        $result = $attempt();
        if ($this->triggerMode() !== 'threshold' || !$this->purposeEnabled($purpose)) {
            return $result;
        }
        $data = $result instanceof JsonResponse ? $result->getData(true) : $result;
        if (!is_array($data) || !isset($data['status']) || !empty($data['require_captcha'])) {
            return $result;
        }

        if ($data['status'] == 200 && $clearOnSuccess) {
            $this->clearFailures($purpose, account: $account);
        } elseif ($data['status'] == 400 && !isset($data['msg']['second_verify'])) {
            $this->recordFailure($purpose, account: $account);
            if ($this->isRequired($purpose, account: $account)) {
                $data['require_captcha'] = true;
                return $result instanceof JsonResponse ? $result->setData($data) : $data;
            }
        }

        return $result;
    }

    /**
     * OpenAPI clients continue to use the image idtoken. Its existing actions
     * consume the token at the point required by each workflow.
     */
    public function openApiError(string $purpose, array $data, mixed $account = null): ?array
    {
        if (!$this->isRequired($purpose, account: is_scalar($account) ? (string) $account : null)) {
            return null;
        }

        $code = $data['captcha'] ?? null;
        $token = $data['idtoken'] ?? null;
        $expected = is_string($token) && $token !== '' ? Cache::get('code_' . $token) : null;
        $message = match (true) {
            !is_string($code) || $code === '' => 'Graphic verification code cannot be empty',
            !is_string($expected) || $expected === '' => 'Graphic verification code is invalid',
            !hash_equals($expected, strtoupper($code)) => 'Graphic verification code is wrong',
            default => null,
        };

        return $message === null ? null : ['status' => 400, 'msg' => $message, 'require_captcha' => true];
    }

    public function config(CaptchaDriver $driver): array
    {
        return app(CaptchaSettings::class)->driverConfig($driver);
    }
}
