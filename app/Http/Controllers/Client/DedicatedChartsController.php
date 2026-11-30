<?php

namespace App\Http\Controllers\Client;

use App\Http\HostOperationRequest;
use App\Services\Logic\ClientHostDetails;
use App\Services\Logic\Dcim;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Dedicated servers expose switch ports and traffic separately from module charts. */
final class DedicatedChartsController
{
    public function __construct(private Dcim $dcim) {}

    public function ports(Request $request, int $id): JsonResponse
    {
        $this->host($request, $id);

        return response()->json(['status' => 200, 'data' => ['ports' => $this->switches($request, $id)]]);
    }

    public function chart(Request $request, int $id): JsonResponse
    {
        $host = $this->host($request, $id);
        $validator = validator($request->query(), [
            'switch_id' => 'required|integer|min:1', 'port_name' => 'required|string|max:255',
            'start_time' => 'required|integer|min:0', 'end_time' => 'required|integer|min:0',
        ]);
        if ($validator->fails()) {
            $this->fail(400, $validator->errors()->first());
        }
        $parameters = $validator->validated();
        $times = HostOperationRequest::trafficTimes($parameters['start_time'], $parameters['end_time']);
        if ($times === null) {
            $this->fail(400, '开始时间不能晚于结束时间');
        }
        $parameters['start_time'] = max((int) $times[0], (int) $host['regdate'] * 1000);
        $parameters['end_time'] = $times[1];
        if ($parameters['start_time'] > $parameters['end_time']) {
            $this->fail(400, '开始时间不能晚于结束时间');
        }
        $allowed = array_filter($this->switches($request, $id), static fn ($port) => (string) $port['switch_id'] === (string) $parameters['switch_id'] && $port['name'] === $parameters['port_name']);
        if ($allowed === []) {
            $this->fail(400, '请选择当前服务的有效交换机端口');
        }
        $this->dcim->is_admin = false;

        return response()->json($this->dcim->traffic($id, $parameters, (int) $request->attributes->get('uid')));
    }

    private function host(Request $request, int $id): array
    {
        $host = ClientHostDetails::operationHost($request, $id);
        if (! $host || $host['type'] !== 'dcim' || $host['domainstatus'] !== 'Active') {
            $this->fail(404, '服务不存在或未启用');
        }
        $check = check_dcim_auth($id, (int) $request->attributes->get('uid'), 'traffic');
        if (($check['status'] ?? 400) !== 200) {
            $this->fail((int) $check['status'], $check['msg'] ?? '没有权限');
        }

        return $host;
    }

    private function switches(Request $request, int $id): array
    {
        $this->dcim->is_admin = false;
        $result = $this->dcim->detail($id, (int) $request->attributes->get('uid'));
        if (($result['status'] ?? 400) !== 200) {
            $this->fail(400, is_string($result['msg'] ?? null) ? $result['msg'] : '获取端口失败');
        }
        $ports = [];
        foreach (is_array($result['data']['switch'] ?? null) ? $result['data']['switch'] : [] as $port) {
            if (is_array($port) && (is_int($port['switch_id'] ?? null) || is_string($port['switch_id'] ?? null))
                && is_string($port['name'] ?? null)) {
                $ports[] = ['switch_id' => $port['switch_id'], 'name' => $port['name']];
            }
        }

        return $ports;
    }

    private function fail(int $status, string $message): never
    {
        throw new HttpResponseException(response()->json(['status' => $status, 'msg' => $message], $status));
    }
}
