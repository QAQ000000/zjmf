<?php

namespace App\Services\Clients\Admin;

use App\Services\Logic\AdminClientService;
use Closure;

/** Existing controller state; callbacks preserve permission checks and extension overrides. */
final class ClientManagementContext
{
    /** @param array<string, Closure> $callbacks */
    public function __construct(
        public readonly AdminClientService $clients,
        public readonly mixed $lang,
        public readonly mixed $str,
        public readonly mixed $getImage,
        public readonly mixed $getAvatar,
        public readonly mixed $saveImage,
        public readonly mixed $cardType,
        public readonly array $callbacks,
    ) {}
}
