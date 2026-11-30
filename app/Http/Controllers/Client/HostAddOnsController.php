<?php

namespace App\Http\Controllers\Client;

use App\Http\Controllers\Home\HostController as HomeHost;
use App\Http\Controllers\OpenApi\HostController as OpenApiHost;
use App\Services\Logic\ClientDcimOperations;
use App\Services\Logic\ClientHostDetails;
use App\Services\Logic\DcimAddOnOrders;
use App\Services\Logic\HostUpstreamBinding;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** Existing add-on orders remain authoritative for pricing, stock, delivery and transactions. */
final class HostAddOnsController
{
    public function show(Request $request, int $id): JsonResponse
    {
        $host = $this->host($request, $id);
        $request->query->replace(['host_id' => $id]);
        $request->request->replace([]);
        if ($request->isJson()) {
            $request->json()->replace([]);
        }
        $response = app(HomeHost::class)->getFlowpacket(new \think\Request($request));
        $payload = $response->getData(true);
        if (($payload['status'] ?? 400) !== 200) {
            return response()->json($payload, $response->getStatusCode());
        }
        $dcim = is_array($payload['data']['dcim'] ?? null) ? $payload['data']['dcim'] : [];
        $packets = [];
        foreach (is_array($dcim['flowpacket'] ?? null) ? $dcim['flowpacket'] : [] as $packet) {
            if (! is_array($packet) || ! is_numeric($packet['id'] ?? null) || ! is_string($packet['name'] ?? null)
                || ! is_numeric($packet['price'] ?? null) || ! is_numeric($packet['capacity'] ?? null)) {
                continue;
            }
            $packets[] = [
                'id' => (int) $packet['id'], 'name' => $packet['name'], 'capacity' => $packet['capacity'],
                'price' => $packet['price'], 'available' => (int) ($packet['leave'] ?? 0) === 1 && (float) $packet['price'] > 0 && (float) $packet['capacity'] > 0,
            ];
        }
        $usage = [];
        foreach (is_array($dcim['flow_packet_use_list'] ?? null) ? $dcim['flow_packet_use_list'] : [] as $row) {
            if (! is_array($row)) {
                continue;
            }
            $row = array_intersect_key($row, array_flip(['name', 'capacity', 'price', 'pay_time', 'used', 'leave']));
            $usage[] = array_filter($row, static fn ($value) => is_string($value) || is_int($value) || is_float($value));
        }
        $reinstall = $this->reinstall($host);
        if (! ClientHostDetails::stillOwned($id, $this->uid($request))) {
            $this->missing();
        }

        return $this->ok([
            'host_id' => $id, 'currency' => getUserCurrency($this->uid($request)), 'packets' => $packets,
            'usage' => ['limit' => (float) $host['bwlimit'], 'used' => (float) $host['bwusage'], 'packets' => $usage],
            'reinstall' => $reinstall,
        ]);
    }

    public function nat(Request $request, int $id): JsonResponse
    {
        $host = $this->host($request, $id);
        if ($host['type'] !== 'dcimcloud' || $host['domainstatus'] !== 'Active') {
            return $this->ok(['nat_acl' => '', 'nat_web' => '']);
        }
        $request->query->replace(['nat' => 1]);
        $request->request->replace([]);
        if ($request->isJson()) {
            $request->json()->replace([]);
        }
        $response = app(OpenApiHost::class)->module();
        $payload = $response->getData(true);
        if (($payload['status'] ?? 400) !== 200) {
            return response()->json($payload, $response->getStatusCode());
        }
        if (! ClientHostDetails::stillOwned($id, $this->uid($request))) {
            $this->missing();
        }
        $nat = $payload['data']['dcimcloud'] ?? [];

        return $this->ok([
            'nat_acl' => is_string($nat['nat_acl'] ?? null) ? $nat['nat_acl'] : '',
            'nat_web' => is_string($nat['nat_web'] ?? null) ? $nat['nat_web'] : '',
        ]);
    }

    public function flow(Request $request, int $id): JsonResponse
    {
        $this->host($request, $id);
        $validator = validator($request->all(), ['packet_id' => 'required|integer|min:1']);
        if ($validator->fails()) {
            return response()->json(['status' => 400, 'msg' => $validator->errors()->first()], 400);
        }
        $result = app(DcimAddOnOrders::class)->buyFlowPacket($this->uid($request), $id, (int) $validator->validated()['packet_id']);
        unset($result['reason']);

        return response()->json($result);
    }

    public function reinstallOrder(Request $request, int $id): JsonResponse
    {
        $this->host($request, $id);
        $result = app(DcimAddOnOrders::class)->buyReinstallTimes($this->uid($request), $id);
        unset($result['reason']);

        return response()->json($result);
    }

    private function reinstall(array $host): array
    {
        $result = ['available' => false, 'price' => null, 'allowed' => false, 'used' => null, 'maximum' => null, 'message' => '当前服务未开放重装次数购买'];
        if ($host['domainstatus'] !== 'Active' || ! in_array($host['type'], ['dcim', 'dcimcloud'], true)
            || ! in_array($host['api_type'], ['normal', 'zjmf_api'], true)) {
            return $result;
        }
        $check = app(ClientDcimOperations::class)->checkReinstall($host);
        $result['allowed'] = (int) ($check['status'] ?? 400) === 200;
        $result['available'] = (int) ($check['status'] ?? 400) === 400 && is_numeric($check['price'] ?? null) && is_finite((float) $check['price']) && (float) $check['price'] > 0;
        $result['price'] = $result['available'] ? $check['price'] : null;
        $result['used'] = isset($check['num']) ? (int) $check['num'] : null;
        $result['maximum'] = isset($check['max_times']) ? (int) $check['max_times'] : null;
        $result['message'] = is_string($check['msg'] ?? null) ? $check['msg'] : $result['message'];
        if ($host['api_type'] === 'normal') {
            $settings = DB::table('dcim_servers')->where('serverid', $host['serverid'])->first(['reinstall_times', 'buy_times']);
            if ($settings !== null) {
                $information = json_decode((string) ($host['reinstall_info'] ?? ''), true);
                $recorded = is_string($information['date'] ?? null) ? strtotime($information['date']) : false;
                $result['used'] = $recorded !== false && $recorded >= strtotime('this week monday 00:00:00')
                    ? max(0, (int) ($information['num'] ?? 0)) : 0;
                $limit = max(0, (int) $settings->reinstall_times);
                $result['maximum'] = $limit > 0 ? $limit + ((int) $settings->buy_times === 1
                    ? get_buy_reinstall_times((int) $host['uid'], (int) $host['id']) : 0) : 0;
            }
        }

        return $result;
    }

    private function host(Request $request, int $id): array
    {
        if (! DB::table('host')->where('uid', $this->uid($request))->where('id', $id)->exists()) {
            $this->missing();
        }
        $host = HostUpstreamBinding::forHost($id);
        if (! $host || (int) $host['uid'] !== $this->uid($request)) {
            $this->missing();
        }

        return $host;
    }

    private function uid(Request $request): int
    {
        return (int) $request->attributes->get('uid');
    }

    private function missing(): never
    {
        throw new HttpResponseException(response()->json(['status' => 404, 'msg' => '服务不存在'], 404));
    }

    private function ok(array $data): JsonResponse
    {
        return response()->json(['status' => 200, 'data' => $data]);
    }
}
