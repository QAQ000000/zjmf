<?php

namespace App\Services\Logic;

use App\Support\ContactPermissions;
use App\Support\ThinkDbBridge;
use Closure;
use DateTimeImmutable;
use Illuminate\Support\Facades\DB;
use Throwable;

final class HostReinstallState
{
    public static function permitted(array $host, bool $admin): bool
    {
        if ($admin) {
            return true;
        }
        $request = request();
        $uid = (int) $request->attributes->get('uid');

        return $uid > 0 && $host['domainstatus'] === 'Active' && (int) $host['uid'] === $uid
            && ContactPermissions::allows($request, 'manageproducts');
    }

    public static function run(array $expected, bool $admin, array $denied, Closure $operation): array
    {
        // Hold the host row through the bounded supplier request and its local writeback.
        return ThinkDbBridge::transaction(function () use ($expected, $admin, $denied, $operation): array {
            $row = ThinkDbBridge::name('host')->where('id', $expected['id'])->lock()->find();
            if ($row === null || !self::permitted($row, $admin)) {
                return $denied;
            }
            $host = HostUpstreamBinding::apply($row);
            if ((int) $host['uid'] !== (int) $expected['uid'] || (int) $host['productid'] !== (int) $expected['productid']
                || HostUpstreamBinding::identity($host) !== HostUpstreamBinding::identity($expected)) {
                return $denied;
            }

            return $operation($host);
        });
    }

    public static function allowance(array $host, array $settings): array
    {
        $limit = (int) ($settings['reinstall_times'] ?? 0);
        if ($limit <= 0) {
            return ['status' => 200, 'msg' => '可以重装', 'max_times' => 0];
        }
        $used = self::used($host);
        $buy = (int) ($settings['buy_times'] ?? 0);
        $maximum = $limit + ($buy === 1 ? get_buy_reinstall_times($host['uid'], $host['id']) : 0);
        if ($used < $maximum) {
            return ['status' => 200, 'msg' => '可以重装', 'num' => $used, 'max_times' => $maximum];
        }
        if ($buy > 0) {
            return ['status' => 400, 'msg' => '可以购买重装次数', 'price' => $settings['reinstall_price']];
        }

        return ['status' => 400, 'msg' => '本周重装次数已达最大限额，请下周重试或联系技术支持'];
    }

    public static function countedFields(array $host, array $settings, bool $admin): array
    {
        if ($admin || (int) ($settings['reinstall_times'] ?? 0) <= 0) {
            return [];
        }

        return ['reinstall_info' => json_encode(['num' => self::used($host) + 1, 'date' => date('Y-m-d')])];
    }

    public static function refundedFields(array $host): array
    {
        $used = self::used($host);
        if ($used === 0) {
            return [];
        }
        $info = json_decode($host['reinstall_info'], true);
        $info['num'] = $used - 1;

        return ['reinstall_info' => json_encode($info)];
    }

    public static function save(array $host, array $fields, ?array $selection = null): void
    {
        if ($selection !== null) {
            $query = ThinkDbBridge::name('host_config_options')->where('relid', $host['id'])->where('configid', $selection['config_id']);
            $old = $query->find();
            if ($old !== null) {
                ThinkDbBridge::name('host_config_options')->where('id', $old['id'])->update(['optionid' => $selection['id']]);
            } else {
                ThinkDbBridge::name('host_config_options')->insert([
                    'relid' => $host['id'], 'configid' => $selection['config_id'], 'optionid' => $selection['id'], 'qty' => 0,
                ]);
            }
        }
        if ($fields !== []) {
            ThinkDbBridge::name('host')->where('id', $host['id'])->update($fields);
        }
    }

    public static function notify(Closure $callback): void
    {
        DB::afterCommit(static function () use ($callback): void {
            try {
                $callback();
            } catch (Throwable $error) {
                report($error);
            }
        });
    }

    private static function used(array $host): int
    {
        $info = json_decode((string) ($host['reinstall_info'] ?? ''), true);
        $date = is_string($info['date'] ?? null) ? strtotime($info['date']) : false;

        return $date !== false && $date >= (new DateTimeImmutable('this week monday'))->setTime(0, 0)->getTimestamp()
            ? max(0, (int) ($info['num'] ?? 0)) : 0;
    }
}
