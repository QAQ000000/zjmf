<?php

namespace App\Support;

use App\Services\Theme\ThemeSelection;
use Illuminate\Validation\ValidationException;

final class PasswordTransport
{
    public const VERSION = 'aes-cbc-2026';
    public const PLAIN = 'plain';

    private const CURRENT = ['BibrIyAiQ8kd1EsK', 'cd4b8b5f1c4305f1'];
    private const LEGACY = ['idcsmart.finance', '9311019310287172'];

    public static function forLogin(#[\SensitiveParameter] string $input, string $stored, mixed $version = null): ?string
    {
        if ($version === self::PLAIN) {
            return PasswordHashes::verify($input, $stored) ? $input : null;
        }
        if ($version !== null && $version !== self::VERSION) {
            return null;
        }
        if ($version === null && !self::usesEncryption() && PasswordHashes::verify($input, $stored)) {
            return $input;
        }
        $pairs = $version === self::VERSION ? [self::CURRENT] : [self::configured(), self::CURRENT, self::LEGACY];
        foreach (array_unique($pairs, SORT_REGULAR) as $pair) {
            $plain = self::decrypt($input, $pair);
            // CBC padding alone cannot identify the right key. Only the account hash can.
            if ($plain !== false && PasswordHashes::verify($plain, $stored)) {
                return $plain;
            }
        }
        return null;
    }

    public static function forRegistration(#[\SensitiveParameter] string $input, mixed $version = null): string
    {
        if ($version === self::VERSION) {
            $plain = self::decrypt($input, self::CURRENT);
        } elseif ($version === self::PLAIN || ($version === null && !self::usesEncryption('register')
            && self::templateTheme('register') !== 'QRuser')) {
            $plain = $input;
        } else {
            throw ValidationException::withMessages(['password' => '请刷新页面后重新注册']);
        }
        if ($plain === false || mb_strlen($plain) < 6 || mb_strlen($plain) > 32 || strlen($plain) > 72
            || str_contains($plain, "\0")) {
            throw ValidationException::withMessages(['password' => '密码须为6至32位且不超过72字节']);
        }
        return $plain;
    }

    /** Legacy callers without an account hash can only select one explicit/configured pair. */
    public static function decode(#[\SensitiveParameter] string $input, mixed $version = null): string|false
    {
        if ($version === self::PLAIN) {
            return $input;
        }
        if ($version !== null && $version !== self::VERSION) {
            return false;
        }
        if ($version === null && !self::usesEncryption()) {
            return $input;
        }
        return self::decrypt($input, $version === self::VERSION ? self::CURRENT : self::configured());
    }

    private static function configured(): array
    {
        return [(string) config('zjmf.aes.key'), (string) config('zjmf.aes.iv')];
    }

    private static function decrypt(#[\SensitiveParameter] string $input, array $pair): string|false
    {
        $encrypted = base64_decode($input, true);
        if ($encrypted === false || $encrypted === '' || strlen($encrypted) % 16 !== 0 || strlen($pair[1]) !== 16) {
            return false;
        }
        return openssl_decrypt($encrypted, 'AES-128-CBC', $pair[0], OPENSSL_RAW_DATA, $pair[1]);
    }

    private static function usesEncryption(string $template = 'login'): bool
    {
        $allow = array_merge(['default'], explode(',', (string) configuration('allow_new_login_template')));
        $theme = ThemeSelection::resolve('clientarea', configuration('clientarea_default_themes'));
        return in_array($theme, $allow, true)
            || in_array(ThemeSelection::clientareaTemplateTheme($theme, $template), $allow, true);
    }

    private static function templateTheme(string $template): ?string
    {
        $theme = ThemeSelection::resolve('clientarea', configuration('clientarea_default_themes'));
        return ThemeSelection::clientareaTemplateTheme($theme, $template);
    }
}
