<?php

namespace App\Http;

use App\Services\Logic\ClientHostDetails;
use Illuminate\Http\Request;

final class HostOperationRequest
{
    public static function owns(Request $request, int|array $ids): bool
    {
        $uid = (int) $request->attributes->get('uid');
        if ($uid <= 0 || (array) $ids === []) {
            return false;
        }
        foreach ((array) $ids as $id) {
            if (!ClientHostDetails::stillOwned($id, $uid)) {
                return false;
            }
        }

        return true;
    }

    public static function routeId(Request $request): int
    {
        return self::id($request->route('id'));
    }

    public static function id(mixed $value): int
    {
        return ClientHostDetails::positiveId($value);
    }

    public static function mode(mixed $value, int $minimum, int $maximum): ?int
    {
        if (!is_int($value) && !is_string($value)) {
            return null;
        }
        $integer = filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => $minimum, 'max_range' => $maximum]]);

        return $integer === false ? null : $integer;
    }

    public static function trafficDates(mixed $start, mixed $end, int $registeredAt): ?array
    {
        if (($start !== null && !is_string($start)) || ($end !== null && !is_string($end))) {
            return null;
        }

        $start = date('Y-m-d', strtotime($start ?? '') ?: strtotime('-30 days'));
        $end = date('Y-m-d', strtotime($end ?? '') ?: time());
        $start = max($start, date('Y-m-d', $registeredAt));

        return $start > $end ? null : [$start, $end];
    }

    public static function trafficTimes(mixed $start, mixed $end): ?array
    {
        if (($start !== null && !is_string($start) && !is_int($start))
            || ($end !== null && !is_string($end) && !is_int($end))) {
            return null;
        }

        $start = $start ?: strtotime('-7 days').'000';
        $end = $end ?: time().'000';
        $first = self::mode($start, 0, PHP_INT_MAX);
        $last = self::mode($end, 0, PHP_INT_MAX);

        return $first === null || $last === null || $first > $last ? null : [$start, $end];
    }

    public static function reinstallFlags(array $data): ?array
    {
        $port = self::mode($data['port'] ?? 0, 0, 65535);
        $confirm = self::mode($data['confirm'] ?? 0, 0, 1);
        $formatDataDisk = self::mode($data['format_data_disk'] ?? 0, 0, 1);

        return $port === null || $confirm === null || $formatDataDisk === null ? null : [$port, $confirm, $formatDataDisk];
    }

    public static function dedicatedPassword(array $data): ?array
    {
        $password = $data['password'] ?? null;
        $otherUser = self::mode($data['other_user'] ?? 0, 0, 1);
        $user = $data['user'] ?? '';
        $action = $data['action'] ?? '';
        if (!is_string($password) || $password === '' || $otherUser === null || !is_string($user)
            || !in_array($action, ['', 'chooseUser'], true)) {
            return null;
        }

        return ['crack_password' => $password, 'other_user' => $otherUser, 'user' => $user, 'action' => $action];
    }

    public static function dedicatedReinstall(array $data): ?array
    {
        $os = self::id($data['os'] ?? null);
        $port = self::mode($data['port'] ?? null, 0, 65535);
        $flags = self::reinstallFlags($data);
        $action = self::mode($data['action'] ?? 0, 0, 1);
        $partType = self::mode($data['part_type'] ?? 0, 0, 1);
        $disk = $data['disk'] ?? 0;
        $disk = $disk === '' ? 0 : self::mode($disk, 0, PHP_INT_MAX);
        $checkDiskSize = self::mode($data['check_disk_size'] ?? 0, 0, 1);
        $mcon = $data['mcon'] ?? '';
        $password = $data['password'] ?? null;
        if (!$os || $port === null || $flags === null || $action === null || $partType === null || $disk === null
            || $checkDiskSize === null || ($mcon !== '' && self::mode($mcon, 0, PHP_INT_MAX) === null)
            || !is_string($password) || $password === '') {
            return null;
        }

        return [
            'rootpass' => $password, 'action' => $action, 'mos' => $os, 'mcon' => $mcon, 'port' => $port,
            'disk' => $disk, 'check_disk_size' => $checkDiskSize, 'part_type' => $partType,
            'confirm' => $flags[1], 'format_data_disk' => $flags[2],
        ];
    }
}
