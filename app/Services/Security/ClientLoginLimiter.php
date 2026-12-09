<?php

namespace App\Services\Security;

final class ClientLoginLimiter extends LoginAttemptLimiter
{
    protected const POLICY = 'client_login';
    protected const CACHE_PREFIX = 'client-login:';
}
