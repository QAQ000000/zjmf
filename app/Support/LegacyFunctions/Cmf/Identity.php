<?php

use App\Support\AdminAccess;
use App\Support\ThinkDbBridge;

if (!function_exists('think_cookie')) {
    function think_cookie(string $name = '', mixed $value = '', mixed $option = null): mixed
    {
        if ($name === '') {
            return $_COOKIE;
        }
        if ($value === '') {
            return $_COOKIE[$name] ?? request()->cookie($name);
        }
        if ($value === null) {
            unset($_COOKIE[$name]);
            request()->cookies->remove($name);
            if (!headers_sent()) {
                setcookie($name, '', time() - 3600, '/');
            }
            return null;
        }
        $expire = is_int($option) ? time() + $option : (is_array($option) && isset($option['expire']) ? time() + (int) $option['expire'] : 0);
        $_COOKIE[$name] = $value;
        if (!headers_sent()) {
            setcookie($name, (string) $value, $expire, '/');
        }
        return null;
    }
}

if (!function_exists('cmf_get_current_admin_id')) {
    function cmf_get_current_admin_id(): int
    {
        return (int) session('ADMIN_ID', 0);
    }
}

if (!function_exists('cmf_is_user_login')) {
    function cmf_is_user_login(): bool
    {
        return !empty(session('user'));
    }
}

if (!function_exists('cmf_get_current_user')) {
    function cmf_get_current_user(): array|int
    {
        $user = session('user');
        return !empty($user) ? (array) $user : 0;
    }
}

if (!function_exists('cmf_update_current_user')) {
    function cmf_update_current_user(array $user): void
    {
        session(['user' => $user]);
    }
}

if (!function_exists('cmf_get_current_user_id')) {
    function cmf_get_current_user_id(): int
    {
        $user = session('user');
        return is_array($user) ? (int) ($user['id'] ?? 0) : 0;
    }
}

if (!function_exists('cmf_random_string')) {
    function cmf_random_string(int $len = 6): string
    {
        $chars = 'abcdefghijklmnopqrstuvwxyzABCDEFGHIJKLMNOPQRSTUVWXYZ0123456789';
        $str = '';
        for ($i = 0; $i < $len; $i++) {
            $str .= $chars[random_int(0, strlen($chars) - 1)];
        }
        return $str;
    }
}

if (!function_exists('cmf_auth_check')) {
    function cmf_auth_check(int $userId, string|array|null $name = null, string $relation = 'or'): bool
    {
        return AdminAccess::allows($userId, $name, $relation);
    }
}

if (!function_exists('captcha_check')) {
    function captcha_check(?string $value, string $id = ''): bool
    {
        return app(\App\Services\Captcha\CaptchaManager::class)->verifyLegacyImage($value, $id);
    }
}

if (!function_exists('get_client_ip')) {
    function get_client_ip(int $type = 0, bool $adv = false): string
    {
        $ip = app()->bound('request') ? (string) request()->ip() : '127.0.0.1';
        return $type === 1 ? (string) ip2long($ip) : $ip;
    }
}

if (!function_exists('cmf_generate_user_token')) {
    function cmf_generate_user_token(int $userId, string $deviceType): string
    {
        $findUserToken = ThinkDbBridge::name('user_token')
            ->where('user_id', $userId)
            ->where('device_type', $deviceType)
            ->find();
        $currentTime = time();
        $expireTime = $currentTime + 24 * 3600 * 180;
        $token = md5(uniqid('', true)) . md5(uniqid('', true));
        if (empty($findUserToken)) {
            ThinkDbBridge::name('user_token')->insert([
                'token' => $token,
                'user_id' => $userId,
                'expire_time' => $expireTime,
                'create_time' => $currentTime,
                'device_type' => $deviceType,
            ]);
        } else {
            if (($findUserToken['expire_time'] ?? 0) > $currentTime && !empty($findUserToken['token'])) {
                $token = $findUserToken['token'];
            } else {
                ThinkDbBridge::name('user_token')
                    ->where('user_id', $userId)
                    ->where('device_type', $deviceType)
                    ->update([
                        'token' => $token,
                        'expire_time' => $expireTime,
                        'create_time' => $currentTime,
                    ]);
            }
        }
        return $token;
    }
}

if (!function_exists('cmf_captcha_check')) {
    function cmf_captcha_check(?string $value, string $id = ''): bool
    {
        return captcha_check($value, $id);
    }
}

if (!function_exists('cmf_check_mobile')) {
    function cmf_check_mobile(string $mobile): bool
    {
        return (bool) preg_match('/^1[3-9]\d{9}$/', $mobile);
    }
}

if (!function_exists('cmf_random_str')) {
    function cmf_random_str(int $len = 6): string
    {
        return cmf_random_string($len);
    }
}

if (!function_exists('cmf_get_order_sn')) {
    function cmf_get_order_sn(): string
    {
        return date('YmdHis') . str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
    }
}

if (!function_exists('cmf_encrypt')) {
    function cmf_encrypt(#[SensitiveParameter] string $data, #[SensitiveParameter] string $key = ''): string
    {
        // Server modules call this compatibility helper directly when provisioning a host.
        if ($key === '') {
            return \App\Support\Credentials\CredentialCipher::encrypt($data, 'host');
        }
        $k = $key;
        $iv = substr(hash('sha256', $k), 0, 16);
        return base64_encode((string) openssl_encrypt($data, 'AES-256-CBC', $k, 0, $iv));
    }
}

if (!function_exists('cmf_decrypt')) {
    function cmf_decrypt(#[SensitiveParameter] string $data, #[SensitiveParameter] string $key = ''): string
    {
        if ($key === '' && \App\Support\Credentials\CredentialCipher::isEncrypted($data)) {
            return \App\Support\Credentials\CredentialCipher::decrypt($data, 'host');
        }
        $k = $key !== '' ? $key : (string) config('zjmf.aes.key', 'idcsmart.finance');
        $iv = substr(hash('sha256', $k), 0, 16);
        return (string) openssl_decrypt((string) base64_decode($data), 'AES-256-CBC', $k, 0, $iv);
    }
}
