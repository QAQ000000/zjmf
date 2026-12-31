<?php

namespace App\Jobs;

use App\Services\Logic\Email;
use App\Services\Notifications\Email\InvoiceMailContext;
use App\Services\Notifications\NotificationQueueCredentials;
use App\Support\QueueRequestContext;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use RuntimeException;

class SendMailJob implements ShouldQueue
{
    use Queueable;

    public function __construct(
        #[\SensitiveParameter] public array $payload = []
    ) {
        $this->payload = NotificationQueueCredentials::mail(QueueRequestContext::capture($payload), true);
    }

    public function handle(): void
    {
        $this->deliver();
    }

    public function deliver(bool $tracked = false): bool
    {
        $d = NotificationQueueCredentials::mail($this->payload, false);
        return QueueRequestContext::run($d, static function () use ($d, $tracked): bool {
            $email = app(Email::class);
            $isAdmin = $email->is_admin;
            $reportDeliveryStatus = $email->reportDeliveryStatus;
            $email->reportDeliveryStatus = $tracked;
            $email->is_admin = $d['is_admin'] ?? $isAdmin;
            try {
                $relid = $d['relid'] ?? '';
                if (($d['type'] ?? '') === 'invoice' && ($d['invoice_id'] ?? 0) > 0) {
                    $relid = new InvoiceMailContext((int) $relid, (int) $d['invoice_id']);
                }
                $result = $email->sendEmailBaseFinal(
                    $relid,
                    $d['name'] ?? '',
                    $d['type'] ?? '',
                    true,
                    $d['admin'] ?? '',
                    $d['cc'] ?? '',
                    $d['bcc'] ?? '',
                    $d['message'] ?? '',
                    $d['attachments'] ?? '',
                    $d['adminid'] ?? '',
                    $d['ip'] ?? ''
                );
                if (!empty($d['retry_on_delivery_failure']) && is_array($result) && ($result['status'] ?? null) !== 'success') {
                    throw new RuntimeException('The mail provider rejected the login notification.');
                }
                if ($tracked && !is_array($result)) {
                    throw new RuntimeException('The mail provider result could not be confirmed.');
                }
                return is_array($result) && in_array($result['status'] ?? null, ['success', 'skipped'], true);
            } finally {
                $email->is_admin = $isAdmin;
                $email->reportDeliveryStatus = $reportDeliveryStatus;
            }
        });
    }
}
