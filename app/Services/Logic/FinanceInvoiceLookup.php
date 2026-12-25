<?php

namespace App\Services\Logic;

final class FinanceInvoiceLookup
{
    /** Read the original bill only. Never replace a business rejection or conflicting identity with a second answer. */
    public static function read(array $host, int $invoiceId, string $type, int $remoteId = 0, int $timeout = 30): array
    {
        if ($invoiceId <= 0) {
            return [];
        }
        $result = HostDriverDispatcher::remote($host, '/get_invoices_detail', ['id' => $invoiceId], $timeout, 'GET');
        $finance = ($host['api_type'] ?? '') === 'zjmf_api';
        $fallback = $finance && self::unavailable($result);
        if ($fallback) {
            // zjmfCurl adds the separator. This route groups invoice items by rel_id.
            $result = HostDriverDispatcher::remote($host, 'invoices/'.$invoiceId, [], min(10, $timeout), 'GET');
        }
        if (!HostDriverDispatcher::succeeded($result) || isset($result['http_code']) || !empty($result['uncertain'])) {
            return [];
        }
        $data = $result['data'] ?? [];
        $detail = $data[$fallback ? 'invoices' : 'detail'] ?? null;
        if (ClientHostDetails::positiveId($detail['id'] ?? null) !== $invoiceId || !is_string($detail['status'] ?? null)) {
            return [];
        }
        if ($fallback) {
            $items = self::groupedItems($data['host'] ?? null);
            $result['data'] = ['detail' => $detail, 'invoice_items' => $items];
        } else {
            $items = $data['invoice_items'] ?? null;
        }
        // Resource pools use their own protocol. Upgrade ownership is verified by /upgrade/order_status.
        if (!$finance || ($type === 'upgrade' && !$fallback && $items === null)) {
            return $result;
        }

        return self::matches($items, $type, $remoteId) ? $result : [];
    }

    private static function unavailable(array $result): bool
    {
        $http = $result['http_code'] ?? 0;
        if ($http && is_string($result['content'] ?? null) && is_array(json_decode($result['content'], true))) {
            return false;
        }

        return in_array($http, [400, 404, 405, 500, 502, 503, 504], true)
            || str_starts_with($result['msg'], 'CURL ERROR:') || $result['msg'] === '模块返回无效';
    }

    private static function groupedItems(mixed $groups): array
    {
        if (!is_array($groups)) {
            return [];
        }
        $items = [];
        foreach ($groups as $relId => $lines) {
            if (!is_array($lines) || !array_is_list($lines) || !$lines) {
                return [];
            }
            foreach ($lines as $line) {
                if (!is_array($line) || ClientHostDetails::positiveId($line['rel_id'] ?? null) !== $relId) {
                    return [];
                }
                $items[] = $line;
            }
        }

        return $items;
    }

    private static function matches(mixed $items, string $type, int $remoteId): bool
    {
        if (!is_array($items)) {
            return false;
        }
        $count = 0;
        foreach ($items as $item) {
            $id = ClientHostDetails::positiveId($item['rel_id'] ?? null);
            if (!$id || ($type !== 'upgrade' && $id !== $remoteId)) {
                return false;
            }
            if (($item['type'] ?? null) === $type) {
                $count++;
            } elseif (!in_array($item['type'] ?? null, ['discount', 'promo'], true)) {
                return false;
            }
        }

        return $type === 'upgrade' ? $count > 0 : $count === 1;
    }
}
