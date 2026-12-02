<?php

namespace App\Services\Upstream;

use Illuminate\Support\Facades\Log;

final class UpstreamProbeFailures
{
    private const LIMIT = 3;

    private array $consecutive = [];

    public function __construct(private readonly string $check) {}

    public function isOpen(int $supplierId): bool
    {
        return ($this->consecutive[$supplierId] ?? 0) >= self::LIMIT;
    }

    public function record(int $supplierId, bool $success): void
    {
        if ($success) {
            unset($this->consecutive[$supplierId]);

            return;
        }

        $failures = $this->consecutive[$supplierId] = ($this->consecutive[$supplierId] ?? 0) + 1;
        if ($failures === self::LIMIT) {
            Log::warning('Upstream checks deferred after consecutive failures', [
                'check' => $this->check, 'supplier_id' => $supplierId, 'failures' => $failures,
            ]);
        }
    }
}
