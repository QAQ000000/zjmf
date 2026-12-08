<?php

namespace App\Support;

use Illuminate\Auth\AuthenticationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

final class PasswordHashes
{
    public static function make(#[\SensitiveParameter] string $password): string
    {
        if (!self::canHash($password)) {
            throw ValidationException::withMessages(['password' => '密码不能超过72字节或包含空字节']);
        }
        return Hash::driver('bcrypt')->make($password);
    }

    public static function verify(#[\SensitiveParameter] string $password, string $stored, bool $api = false): bool
    {
        if (preg_match('/\A###[a-f0-9]{32}\z/', $stored) === 1) {
            $authCode = (string) (config('database.authcode') ?: configuration('web_authcode'));

            return hash_equals($stored, '###'.md5(md5($authCode.$password)));
        }
        if ($api && preg_match('/\A[a-f0-9]{32}\z/i', $stored) === 1) {
            return hash_equals(strtolower($stored), md5($password));
        }

        return (password_get_info($stored)['algoName'] !== 'bcrypt' || self::canHash($password))
            && password_verify($password, $stored);
    }

    /** Call only after all login checks, including second verification and IP restrictions, succeed. */
    public static function upgrade(string $table, int $id, #[\SensitiveParameter] string $password, string $stored,
        string $column = 'password', bool $api = false): string
    {
        if (!Hash::driver('bcrypt')->needsRehash($stored)) {
            return $stored;
        }
        if (!self::verify($password, $stored, $api)) {
            throw new AuthenticationException();
        }
        // Bcrypt truncates after 72 bytes. Preserve legacy verification until a safe password is set.
        if (!self::canHash($password)) {
            return $stored;
        }
        $hash = self::make($password);
        $target = DB::table($table)->where('id', $id);
        $unchanged = clone $target;
        if (DB::connection()->getDriverName() === 'mysql') {
            $unchanged->whereRaw('BINARY '.DB::connection()->getQueryGrammar()->wrap($column).' = ?', [$stored]);
        } else {
            $unchanged->where($column, $stored);
        }
        if ($unchanged->update([$column => $hash]) === 1) {
            return $hash;
        }
        // A concurrent password reset must never be overwritten by a login using the old password.
        $current = $target->value($column);
        if (!is_string($current) || !self::verify($password, $current, $api)) {
            throw new AuthenticationException();
        }

        return $current;
    }

    private static function canHash(#[\SensitiveParameter] string $password): bool
    {
        return strlen($password) <= 72 && !str_contains($password, "\0");
    }
}
