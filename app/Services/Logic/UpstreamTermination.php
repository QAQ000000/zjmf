<?php

namespace App\Services\Logic;

final class UpstreamTermination
{
    /** Keep only the supplier and instance identity, never module credentials. */
    public static function binding(array $host): ?array
    {
        if (($host['api_type'] ?? null) !== ProductEditSupplier::ZJMF_API) {
            return null;
        }

        return [
            'uid' => (int) $host['uid'], 'product' => (int) $host['productid'], 'order' => (int) ($host['orderid'] ?? 0),
            'supplier' => (int) $host['zjmf_api_id'], 'pid' => (int) $host['upstream_pid'],
            'remote' => (int) ($host['dcimid'] ?? 0), 'due' => (int) ($host['nextduedate'] ?? 0),
        ];
    }

    public static function arguments(int $id, string $source, array $result): array
    {
        return [$id, $source] + array_intersect_key($result, ['termination_binding' => true, 'cancel_request_id' => true]);
    }

    /** Only /host/cancel has the pending/completed contract. Older suppliers return a plain success. */
    public static function result(array $reply, int $remoteId): array
    {
        $data = $reply['data'] ?? [];
        $unknown = ['status' => 406, 'msg' => '上游释放结果未确认，请核对原实例'];
        if (! is_array($data) || ! empty($reply['uncertain']) || isset($reply['http_code'])) {
            return $unknown;
        }
        foreach (['host_id', 'hostid'] as $field) {
            if (array_key_exists($field, $data) && ClientHostDetails::positiveId($data[$field]) !== $remoteId) {
                return $unknown;
            }
        }
        if (in_array($reply['status'], [202, '202'], true)) {
            $requestId = ClientHostDetails::positiveId($data['cancel_request_id'] ?? null);
            if (($reply['pending'] ?? null) !== true || ! empty($reply['completed']) || ! $requestId
                || ! in_array($data['domainstatus'] ?? 'Active', ['Active', 'Suspended'], true)) {
                return $unknown;
            }

            return ['status' => 202, 'pending' => true, 'cancel_request_id' => $requestId,
                'msg' => "上游已受理释放申请 #{$requestId}，等待确认删除"];
        }
        if (! HostDriverDispatcher::succeeded($reply)) {
            return ($reply['msg'] ?? '') === '模块返回无效' ? $unknown : $reply;
        }
        if (array_key_exists('completed', $reply) || array_key_exists('pending', $reply)
            || array_key_exists('domainstatus', $data) || array_key_exists('cancel_request_id', $data)) {
            if (($reply['completed'] ?? null) !== true || ! empty($reply['pending']) || ($data['domainstatus'] ?? null) !== 'Deleted') {
                return $unknown;
            }
        }

        return $reply;
    }
}
