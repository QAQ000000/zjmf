<?php

namespace App\Services\Upstream;

use App\Services\Logic\HostHeaderUpstream;
use DateTimeImmutable;
use DateTimeZone;
use RuntimeException;

class ExpiryUpstream
{
    public const DRIVERS = ['zjmf_api', 'resource', 'whmcs'];

    public function batch(int $supplierId, array $ids): array
    {
        $response = zjmfCurl($supplierId, 'cart/hostinfo', ['hostid' => $ids, 'all' => 0], 30, 'GET');
        $rows = $response['data']['hosts'] ?? null;
        if (!in_array($response['status'] ?? null, [200, '200'], true) || !is_array($rows)) {
            return [];
        }

        $dates = [];
        foreach ($rows as $row) {
            if (is_array($row) && isset($row['id']) && is_numeric($row['id'])) {
                $dates[(int) $row['id']] = self::timestamp($row['nextduedate'] ?? null);
            }
        }

        return $dates;
    }

    public function date(array $host): int
    {
        if ($host['api_type'] === 'whmcs') {
            $response = whmcsCurlPost($host['id'], '');
            if (!in_array($response['status'] ?? null, [200, '200'], true)) {
                throw new RuntimeException('WHMCS expiry request failed');
            }
            $value = $response['data']['nextduedate'] ?? null;
        } else {
            $response = $host['api_type'] === 'resource'
                ? HostHeaderUpstream::resource($host)
                : HostHeaderUpstream::zjmf($host);
            if ($response === []) {
                throw new RuntimeException('Upstream host expiry request failed');
            }
            $value = $response['host_data']['nextduedate'] ?? null;
        }

        return self::timestamp($value);
    }

    public static function timestamp(mixed $value): int
    {
        if (is_int($value) || (is_string($value) && ctype_digit($value))) {
            $timestamp = filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 253402300799]]);

            return $timestamp === false ? 0 : $timestamp;
        }
        if (!is_string($value) || str_contains($value, chr(0))) {
            return 0;
        }
        $value = trim($value);
        $timezone = new DateTimeZone(config('app.timezone'));
        foreach (['Y-m-d', 'Y-m-d H:i:s', DATE_ATOM] as $format) {
            $date = DateTimeImmutable::createFromFormat('!'.$format, $value, $timezone);
            if ($date !== false && DateTimeImmutable::getLastErrors() === false && $date->format($format) === $value) {
                return max(0, $date->getTimestamp());
            }
        }

        return 0;
    }
}
