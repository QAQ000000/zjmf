<?php

namespace App\Services\Logic;

final class DcimCloudConfiguration
{
    public static function memory(array $option, mixed $configured): int
    {
        $type = (int) ($option['option_type'] ?? 0);
        $parts = explode(',', self::optionValue($option), 2);
        $memory = (int) $configured;
        if (in_array($type, [1, 8], true) && isset($parts[1])) {
            $memory = (int) $parts[0];
        } elseif (in_array($type, [9, 17], true)) {
            $memory = (int) ($option['qty'] ?? 0);
        }
        if (in_array($type, [1, 8, 9, 17], true) && in_array(strtolower($parts[1] ?? ''), ['g', 'gb'], true)) {
            $memory *= 1024;
        }

        return $memory;
    }

    /** @return array{type: int, parts: list<string>, has_label: bool, store: ?int} */
    public static function diskOption(array $option): array
    {
        $type = (int) ($option['option_type'] ?? 0);
        $raw = $option['sub_option'] ?? null;
        $parts = explode(',', self::optionValue($option));
        $store = match ($type) {
            1, 13 => isset($parts[1]) ? (int) $parts[1] : null,
            14 => (int) $parts[0],
            default => null,
        };

        return ['type' => $type, 'parts' => $parts, 'has_label' => is_string($raw) && str_contains($raw, '|'), 'store' => $store];
    }

    public static function diskIo(mixed $value): array
    {
        $parts = array_pad(explode(',', is_scalar($value) ? (string) $value : '', 4), 4, 0);

        return array_combine(['read_bytes_sec', 'write_bytes_sec', 'read_iops_sec', 'write_iops_sec'],
            array_map(static fn ($part): int => max(0, (int) $part), $parts));
    }

    public static function reinstallSystemDiskSize(array $selection): int|array|null
    {
        $disk = self::diskOption($selection);
        if ($disk['type'] === 14) {
            return (int) ($selection['qty'] ?? 0);
        }
        if (!in_array($disk['type'], [1, 13], true)) {
            return null;
        }
        $sizes = [];
        foreach ($disk['parts'] as $part) {
            foreach (['win', 'lin'] as $os) {
                if (str_contains($part, $os.':')) {
                    $sizes[$os] = (int) str_replace($os.':', '', $part);
                }
            }
        }

        return isset($sizes['win'], $sizes['lin']) ? [$sizes['win'], $sizes['lin']] : (int) $disk['parts'][0];
    }

    public static function addresses(array $detail): string
    {
        $addresses = [];
        $mainIp = $detail['mainip'] ?? '';
        foreach ($detail['ip'] ?? [] as $record) {
            $address = is_array($record) ? ($record['ipaddress'] ?? null) : null;
            if (!is_string($address) || $address === $mainIp) {
                continue;
            }
            $remark = $record['remark'] ?? '';
            if (($detail['client_show_ip_remark'] ?? 0) == 1 && is_string($remark) && $remark !== '') {
                $address .= '('.str_replace(',', '，', $remark).')';
            }
            $addresses[] = $address;
        }
        foreach ($detail['ipv6'] ?? [] as $record) {
            $address = is_array($record) ? ($record['ipv6'] ?? null) : null;
            if (is_string($address) && $address !== $mainIp) {
                $addresses[] = $address;
            }
        }

        return implode(',', $addresses);
    }

    private static function optionValue(array $option): string
    {
        $value = $option['sub_option'] ?? '';

        return is_scalar($value) ? explode('|', (string) $value, 2)[0] : '';
    }
}
