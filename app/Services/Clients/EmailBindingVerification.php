<?php

namespace App\Services\Clients;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

final class EmailBindingVerification
{
    public static function consume(string $key, #[\SensitiveParameter] mixed $code): bool
    {
        if (! is_int($code) && ! is_string($code)) {
            return false;
        }

        return Cache::lock('email-code:'.hash('sha256', $key), 10)->get(static function () use ($key, $code): bool {
            $expected = Cache::get($key);
            if ((! is_int($expected) && ! is_string($expected)) || (string) $expected === '') {
                return false;
            }
            $attempts = 'email-attempts:'.hash('sha256', $key.':'.$expected);
            if (! hash_equals((string) $expected, (string) $code)) {
                $failures = Cache::get($attempts, 0) + 1;
                if ($failures >= 5) {
                    Cache::forget($key);
                } else {
                    Cache::put($attempts, $failures, 600);
                }

                return false;
            }
            Cache::forget($attempts);

            return Cache::forget($key);
        }) === true;
    }

    /** An empty original address permits a first binding only. */
    public static function replace(int $uid, string $original, string $email): bool
    {
        if ($uid <= 0 || ! filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return false;
        }

        return Cache::lock('email-bind:'.hash('sha256', strtolower($email)), 10)->get(static function () use ($uid, $original, $email): bool {
            if (DB::table('clients')->where('email', $email)->exists()) {
                return false;
            }

            return DB::table('clients')->where('id', $uid)->where('email', $original)->update(['email' => $email]) === 1;
        }) === true;
    }
}
