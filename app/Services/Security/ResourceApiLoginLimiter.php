<?php

namespace App\Services\Security;

final class ResourceApiLoginLimiter extends LoginAttemptLimiter
{
    protected const POLICY = 'resource_api_login';
    protected const CACHE_PREFIX = 'resource-api-login:';
}
