<?php

namespace certification\mccert\logic;

use App\Services\Clients\Home\MccertVerification;

final class MccertLogic
{
    public function startSession(int $uid, int $type, array $certification): array
    {
        return app(MccertVerification::class)->startSession($uid, $type, $certification);
    }

    public function openSession(int $uid, int $type, array $certification): array
    {
        return app(MccertVerification::class)->openSession($uid, $type, $certification);
    }

    public function getAuthStatus(string $sessionId): array
    {
        return app(MccertVerification::class)->getAuthStatus($sessionId);
    }
}
