<?php

namespace Tests\Feature;

use App\Services\Logic\Email;
use App\Services\Logic\Sms;
use RuntimeException;

trait QueueContractAssertions
{
    private function runWorker(string $queue, int $tries = 3): void
    {
        $this->artisan('queue:work', [
            'connection' => 'database', '--queue' => $queue, '--once' => true,
            '--tries' => $tries, '--sleep' => 0, '--timeout' => 30, '--force' => true,
        ])->assertExitCode(0);
    }

    private function jobPayload(object $queued, string $jobClass, string $queue): array
    {
        $this->assertSame($queue, $queued->queue);
        $wrapper = json_decode($queued->payload, true, flags: JSON_THROW_ON_ERROR);
        $this->assertSame($jobClass, $wrapper['displayName']);
        $command = unserialize($wrapper['data']['command'], ['allowed_classes' => [$jobClass]]);
        $this->assertInstanceOf($jobClass, $command);

        return $command->payload;
    }
}

class QueueContractEmailProbe extends Email
{
    public array $calls = [];
    public array $requestContexts = [];
    public bool $throws = false;
    public mixed $result = true;

    public function __construct() {}

    public function sendEmailBaseFinal($relid, $name, $type = 'product', $sync = false, $admin = false, $cc = '', $bcc = '', $message = '', $attachments = '', $adminid = '', $ip = '')
    {
        $this->calls[] = func_get_args();
        $this->requestContexts[] = [getDomain(), getRootUrl(), $this->is_admin];
        if ($this->throws) {
            throw new RuntimeException('Synthetic notification transport failure');
        }

        return $this->result;
    }
}

class QueueContractMailTransport
{
    public array $calls = [];
    public array $result = ['status' => 'success'];

    public function send(array $message): array
    {
        $this->calls[] = $message;

        return $this->result;
    }
}

class QueueContractSmsProbe extends Sms
{
    public array $deliveries = [];
    public array $requestContexts = [];
    public bool $throws = false;
    public array $result = ['status' => 'success', 'content' => 'Synthetic delivery'];

    public function __construct() {}

    public function getSmsOperator($rangeType) { return 'synthetic'; }

    public function send($param, $templateParam, $rangeType)
    {
        $this->deliveries[] = func_get_args();
        $this->requestContexts[] = [getDomain(), getRootUrl()];
        if ($this->throws) {
            throw new RuntimeException('Synthetic notification transport failure');
        }

        return $this->result;
    }

    public function sms_log($type, $range_type, $phone, $params, $uid = '', $status = 1, $admin = 0, $wx = 0, $msg = '', $content = '') { return 1; }
}
