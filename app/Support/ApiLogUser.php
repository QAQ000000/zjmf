<?php

namespace App\Support;

final class ApiLogUser
{
    public static function label(mixed $uid, mixed $username): string
    {
        if ($username !== null && (string) $username !== '') {
            return (string) $username;
        }

        return sprintf('未关联客户（UID:%d）', (int) $uid);
    }
}
