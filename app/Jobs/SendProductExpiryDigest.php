<?php

namespace App\Jobs;

use App\Services\Notifications\Email\ProductExpiryDigest;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

final class SendProductExpiryDigest implements ShouldQueue
{
    use Queueable;

    public function __construct(public int $uid, public array $members) {}

    public function handle(ProductExpiryDigest $digest): void
    {
        $digest->deliver($this->uid, $this->members);
    }
}
