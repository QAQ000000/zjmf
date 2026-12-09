<?php

namespace App\Services\Security;

final class AdminLoginLimiter extends LoginAttemptLimiter
{
    protected const POLICY = 'admin_login';
    protected const CACHE_PREFIX = 'admin-login:';
}
