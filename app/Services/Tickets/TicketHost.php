<?php

namespace App\Services\Tickets;

use Illuminate\Support\Facades\DB;

final class TicketHost
{
    public static function display(int $hostId, int $uid): array
    {
        $host = $hostId > 0 && $uid > 0 ? DB::table('host as h')
            ->leftJoin('products as p', 'h.productid', '=', 'p.id')
            ->where('h.id', $hostId)->where('h.uid', $uid)->first(['p.name', 'h.domain']) : null;

        return $host ? [$hostId, $host->name.'-'.$host->domain] : [0, ''];
    }

    /** Only host_id drives delivery. Keep the optional service reference separate. */
    public static function references(array $input, int $uid): ?array
    {
        $ids = [];
        foreach (['hostid', 'host_id', 'service'] as $field) {
            $value = $input[$field] ?? 0;
            if ($value === '') {
                $value = 0;
            }
            if ((! is_int($value) && ! is_string($value)) || ! ctype_digit((string) $value)
                || filter_var($value, FILTER_VALIDATE_INT) === false) {
                return null;
            }
            $ids[$field] = (int) $value;
        }
        if (isset($input['hostid'], $input['host_id']) && $ids['hostid'] !== $ids['host_id']) {
            return null;
        }
        $references = ['host_id' => $ids['hostid'] ?: $ids['host_id'], 'service' => $ids['service']];
        $selected = array_unique(array_filter($references));
        if ($selected && ($uid <= 0 || DB::table('host')->where('uid', $uid)->whereIn('id', $selected)->count() !== count($selected))) {
            return null;
        }

        return $references;
    }
}
