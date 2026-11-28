<?php

namespace App\Jobs;

use App\Models\Host as HostModel;
use App\Services\Logic\Host as HostLogic;
use App\Services\Logic\RunMap;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class AutoCreateJob implements ShouldQueue
{
    use Queueable;

    public function __construct(
        public array $payload = []
    ) {}

    public function handle(): void
    {
        $data = $this->payload;
        $hostLogic = app(HostLogic::class);
        $hostLogic->is_admin = !empty($data['is_admin']);
        $result = $hostLogic->createFinal($data['hid'] ?? 0, $data['ip'] ?? '');
        if (($result['retryable'] ?? false) === true) {
            throw new \RuntimeException($result['msg']);
        }

        $runMap = new RunMap();
        $hostModel = new HostModel();
        $hostId = $data['hid'] ?? 0;
        $isZjmf = method_exists($hostModel, 'isZjmfApi') ? $hostModel->isZjmfApi($hostId) : false;

        $entry = [
            'host_id' => $hostId,
            'active_type_param' => [$hostId, $data['ip'] ?? ''],
        ];

        if (($result['status'] ?? 0) == 200) {
            $entry['description'] = "订单 - 开通 Host ID:{$hostId}的产品成功";
            $runMap->saveMap($entry, 1, $isZjmf ? 400 : 300, 1);
        } else {
            $msg = $result['msg'] ?? '';
            $entry['description'] = "订单 - 开通 Host ID:{$hostId}的产品失败。原因:{$msg}";
            $runMap->saveMap($entry, 0, $isZjmf ? 400 : 300, 1);
        }
    }
}
