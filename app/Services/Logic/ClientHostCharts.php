<?php

namespace App\Services\Logic;

final class ClientHostCharts
{
    public static function read(array $host, array $input, int $uid): array
    {
        $registeredAt = (int) $host['regdate'].'000';
        $start = $input['start'] ?? null;
        $end = $input['end'] ?? null;
        $start = is_numeric($start) && !empty($start) ? $start : (time() - 604800).'000';
        $params = [
            'type' => $input['type'],
            'select' => is_string($input['select'] ?? null) ? $input['select'] : null,
            'start' => $start < $registeredAt ? $registeredAt : $start,
            'end' => is_numeric($end) && !empty($end) ? $end : time().'000',
        ];
        $id = (int) $host['id'];
        if (!ClientHostDetails::stillOwned($id, $uid)) {
            return ['status' => 400, 'msg' => '不能执行该操作'];
        }

        $result = match ($host['api_type']) {
            'zjmf_api', 'resource' => HostDriverDispatcher::remote($host, '/provision/chart/'.$host['dcimid'], $params, 30, 'GET'),
            default => $host['type'] === 'dcimcloud'
                ? app(DcimCloud::class)->getChartData($id, $params, $uid)
                : app(Provision::class)->getChartData($id, $params),
        };

        return HostDriverDispatcher::result($result);
    }

    public static function data(mixed $data): array
    {
        if (!is_array($data)) {
            return ['list' => []];
        }
        if (empty($data['list'])) {
            $data['list'] = isset($data['label']) && is_array($data['label'])
                ? array_fill(0, count($data['label']), []) : [];
        }

        return $data;
    }
}
