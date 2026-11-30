<?php

namespace App\Http\Controllers\Client;

use App\Http\Controllers\OpenApi\HostController;
use App\Services\Client\HostBilling;
use App\Services\Logic\ClientDcimOperations;
use App\Services\Logic\ClientHostDetails;
use App\Services\Logic\Dcim;
use App\Services\Logic\HostDriverDispatcher;
use App\Services\Logic\HostReinstallState;
use App\Services\Logic\HostUpstreamBinding;
use App\Support\ClientRequestRecord;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

final class ClientHostLifecycleController
{
    public function options(Request $request, int $id): JsonResponse
    {
        $host = ClientHostDetails::operationHost($request, $id);
        if ($host === null || $host['domainstatus'] !== 'Active') {
            return $this->missing();
        }
        $request->query->remove('id');
        $request->query->set('id', $id);
        $response = app(HostController::class)->getReinstall();
        $result = $response->getData(true);
        if (($result['status'] ?? null) === 200) {
            $result['data']['dedicated'] = $host['type'] === 'dcim' && ($host['config_option1'] ?? '') !== 'bms';
        }

        return $this->current($host) ? response()->json($result) : $this->missing();
    }

    public function billing(Request $request, int $id, HostBilling $billing): JsonResponse
    {
        if (ClientHostDetails::operationHost($request, $id) === null) {
            return $this->missing();
        }

        return response()->json(['status' => 200, 'data' => $billing->listing((int) $request->attributes->get('uid'), $id,
            max(1, min(1000000, $request->integer('page', 1))), max(1, min(100, $request->integer('limit', 20))))]);
    }

    public function status(Request $request, int $id, ClientDcimOperations $operations): JsonResponse
    {
        $host = ClientDcimOperations::activeHost($request, $id);
        if ($host === null) {
            return $this->missing();
        }
        $result = $operations->reinstallStatus($host);
        if (! $this->current($host)) {
            return $this->missing();
        }
        if (HostDriverDispatcher::succeeded($result)) {
            $data = is_array($result['data'] ?? null) ? $result['data'] : [];
            $dedicated = $host['type'] === 'dcim' && ($host['config_option1'] ?? '') === 'rent'
                && in_array($host['api_type'], ['normal', 'zjmf_api'], true);
            $result['data'] = ['task' => $data, 'pending' => ClientDcimOperations::isTaskPending($result),
                'can_cancel' => $dedicated && array_key_exists('task_type', $data),
                'can_resume' => $dedicated && (! empty($data['disk_check']) || ! empty($data['disk_info']))];
        }

        return response()->json($result);
    }

    public function cancel(Request $request, int $id): JsonResponse
    {
        return $this->mutate($request, $id, false);
    }

    public function resume(Request $request, int $id): JsonResponse
    {
        $partition = $request->input('disk_part');
        // The dedicated provider accepts a partition scalar or JSON tree; retain its shape.
        if ($partition === null || $partition === '' || ! $this->validPartition($partition)) {
            return response()->json(['status' => 400, 'msg' => '分区参数必须为非空标量或有效 JSON 结构']);
        }

        return $this->mutate($request, $id, true, $partition);
    }

    private function mutate(Request $request, int $id, bool $resume, mixed $partition = null): JsonResponse
    {
        $host = ClientDcimOperations::activeHost($request, $id);
        if ($host === null || $host['type'] !== 'dcim' || ($host['config_option1'] ?? '') !== 'rent'
            || ! in_array($host['api_type'], ['normal', 'zjmf_api'], true)) {
            return $this->missing();
        }
        $settings = (array) DB::table('dcim_servers')->where('serverid', $host['serverid'])->first();
        $auth = json_decode((string) ($settings['auth'] ?? ''), true);
        if ($host['api_type'] === 'normal' && ($auth['reinstall'] ?? null) !== 'on') {
            return response()->json(['status' => 403, 'msg' => '此服务未开放重装管理']);
        }
        if ($challenge = $this->verification($host, $settings)) {
            return response()->json($challenge);
        }
        $denied = ['status' => 404, 'msg' => '服务已不可用'];
        $result = HostReinstallState::run($host, false, $denied, static function (array $current) use ($id, $resume, $partition): array {
            $module = app(Dcim::class);
            $module->is_admin = false;
            if (! $resume) {
                return $module->cancelReinstall($id);
            }
            if ($current['api_type'] === 'zjmf_api') {
                return HostDriverDispatcher::remote($current, '/dcim/unsuspend_reinstall',
                    ['id' => $current['dcimid'], 'disk_part' => $partition, 'is_api' => 1]);
            }

            return $module->unsuspendReload($id, $partition);
        });

        return response()->json($result, ($result['status'] ?? null) === 404 ? 404 : 200);
    }

    private function verification(array $host, array $settings): ?array
    {
        $client = ClientRequestRecord::read((int) $host['uid']);
        $actions = explode(',', (string) configuration('second_verify_action_home'));
        $phoneVerified = ! empty($client['phonenumber'])
            && Cache::get('verification_success'.($client['phone_code'] ?? '').$client['phonenumber']);
        $emailVerified = ! empty($client['email']) && Cache::get('verification_success'.$client['email']);
        if (! empty($client['second_verify']) && configuration('second_verify_home') && in_array('reinstall', $actions, true)
            && ! $phoneVerified && ! $emailVerified) {
            return ['status' => 400, 'data' => ['second_verify' => true], 'msg' => '此操作需要二次安全验证'];
        }
        $certification = json_decode((string) ($settings['is_certifi'] ?? ''), true);
        if (($certification['reinstall'] ?? 0) == 1 && ! checkCertify($host['uid'])) {
            return ['status' => 400, 'msg' => lang('DCIM_CHECK_CERTIFY_ERROR')];
        }

        return null;
    }

    private function current(array $expected): bool
    {
        $current = HostUpstreamBinding::forHost((int) $expected['id']);

        return $current && $current['domainstatus'] === 'Active' && (int) $current['uid'] === (int) $expected['uid']
            && (int) $current['productid'] === (int) $expected['productid']
            && HostUpstreamBinding::identity($current) === HostUpstreamBinding::identity($expected);
    }

    private function validPartition(mixed $value): bool
    {
        if (! is_string($value) && ! is_int($value) && ! is_array($value)) {
            return false;
        }
        try {
            return strlen(json_encode($value, JSON_THROW_ON_ERROR, 8)) <= 16384 && $value !== [];
        } catch (\JsonException) {
            return false;
        }
    }

    private function missing(): JsonResponse
    {
        return response()->json(['status' => 404, 'msg' => '服务不存在或未启用'], 404);
    }
}
