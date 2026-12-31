<?php

namespace App\Services\Notifications\Email;

/** Keep host and invoice IDs separate while supporting the legacy scalar relid. */
final readonly class InvoiceMailContext
{
    public function __construct(
        public int $hostId,
        public int $invoiceId,
        public ?int $clientId = null,
    ) {}

    public static function forRecipient(string $type, mixed $relid, ?int $uid): mixed
    {
        return match ($type) {
            'credit_limit' => new self(0, (int) $relid, $uid),
            'product', 'invoice' => $relid instanceof self
                ? new self($relid->hostId, $relid->invoiceId, $uid)
                : new self((int) $relid, 0, $uid),
            default => $relid,
        };
    }
}
