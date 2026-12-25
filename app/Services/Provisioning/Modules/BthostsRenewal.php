<?php

namespace App\Services\Provisioning\Modules;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;

final class BthostsRenewal
{
    public function renew(array $params): array
    {
        $hostId = (int) ($params['customfields']['host_id'] ?? 0);
        if ($hostId <= 0) {
            return ['status' => 'error', 'msg' => '宝塔主机ID错误'];
        }

        // The bundled Renew callback drops the HTTP status and reports rejection as success.
        $payload = ['id' => $hostId];
        // Suspended hosts must go through the separate, reason-checked unsuspend step.
        $actions = $params['domainstatus'] === 'Active' ? ['host_recovery', 'host_start'] : [];
        foreach ($actions as $action) {
            // An explicit rejection of recovery or start does not prevent setting the date.
            if ($this->post($params, $action, $payload) === null) {
                return ['status' => 409, 'msg' => '模块结果待确认', 'uncertain' => true];
            }
        }
        $result = $this->post($params, 'host_endtime', $payload + [
            'endtime' => date('Y-m-d', $params['nextduedate']),
        ]);
        if ($result === null) {
            return ['status' => 409, 'msg' => '模块结果待确认', 'uncertain' => true];
        }
        if ((string) $result['code'] === '1') {
            return ['status' => 'success', 'msg' => '续费成功'];
        }
        $message = $result['msg'] ?? null;

        return ['status' => 'error', 'msg' => is_string($message) && trim($message) !== ''
            ? '续费失败：'.$message : '续费失败'];
    }

    private function post(array $params, string $action, array $payload): ?array
    {
        $time = time();
        $random = mt_rand();
        $payload += [
            'time' => $time,
            'random' => $random,
            'signature' => bthosts_CreateSign($time, $random, $params['accesshash']),
        ];
        $url = bthosts_GetUrl($params, '/api/vhost/'.$action);

        try {
            $response = Http::asForm()->withoutRedirecting()->connectTimeout(5)->timeout(20)->post($url, $payload);
        } catch (ConnectionException) {
            return null;
        }

        if (!$response->successful()) {
            return null;
        }
        $result = $response->json();

        return is_array($result) && in_array($result['code'] ?? null, [0, '0', 1, '1'], true) ? $result : null;
    }
}
