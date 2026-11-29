<?php

namespace App\Services\Logic;

use App\Support\ThinkDbBridge;
use Closure;
use Throwable;

final class DcimUpgradeProgress
{
    public const ATTEMPT_SECONDS = 285;

    public function __construct(
        private readonly int $hostId,
        private array $state,
        private readonly float $deadline,
        private readonly ?Closure $persist = null,
    ) {}

    public static function tracks(array $host): bool
    {
        return ($host['api_type'] ?? null) === 'normal'
            && in_array($host['type'] ?? null, ['dcim', 'dcimcloud'], true)
            && !HostDriverCapabilities::isLocalOnly($host, 'changePackage');
    }

    public static function forHost(int $id): self
    {
        $host = HostUpstreamBinding::forHost($id);
        if (!$host) {
            throw DcimUpgradeException::rejected('实例不存在');
        }

        return new self($id, self::snapshot($id, $host), microtime(true) + self::ATTEMPT_SECONDS);
    }

    public static function snapshot(int $hostId, array $host): array
    {
        return ['instance' => self::identity($host), 'options' => self::options($hostId)];
    }

    public function guard(): void
    {
        $this->assertCurrent(HostUpstreamBinding::forHost($this->hostId));
        foreach ($this->state['steps'] ?? [] as $step => $progress) {
            if (in_array($progress['state'], ['sending', 'review'], true)) {
                throw DcimUpgradeException::review('请核对远端升降级步骤：'.$step);
            }
        }
    }

    public function remaining(int $limit): int
    {
        $seconds = min($limit, (int) floor($this->deadline - microtime(true)));
        if ($seconds < 1) {
            throw DcimUpgradeException::rejected('模块升降级已达到本次执行时限');
        }

        return $seconds;
    }

    public function run(string $step, array $intent, Closure $request, string $protocol = 'status', ?Closure $receipt = null): mixed
    {
        $this->guard();
        $hash = hash('sha256', json_encode($intent, JSON_THROW_ON_ERROR));
        $previous = $this->state['steps'][$step] ?? null;
        if ($previous !== null && $previous['intent'] !== $hash) {
            throw DcimUpgradeException::review('升降级步骤参数已变化：'.$step);
        }
        if (($previous['state'] ?? null) === 'accepted') {
            return $previous['receipt'] ?? null;
        }

        $timeout = $this->remaining(20);
        $this->record($step, ['state' => 'sending', 'intent' => $hash]);
        try {
            $response = $request($timeout);
            $status = is_array($response) ? ($response[$protocol] ?? null) : null;
            $http = (int) ($response['http_code'] ?? 0);
            if (in_array($status, $protocol === 'code' ? [200, '200'] : [200, '200', 'success'], true)
                && ($http === 0 || ($http >= 200 && $http < 300))
                && !self::unconfirmedTransport($response, $status)) {
                $value = $receipt === null ? null : $receipt($response);
                $this->record($step, ['state' => 'accepted', 'intent' => $hash, 'receipt' => $value]);

                return $value;
            }
        } catch (Throwable $error) {
            report($error);
            $this->record($step, ['state' => 'review', 'intent' => $hash]);
            throw DcimUpgradeException::review('远端升降级结果待核对：'.$step);
        }

        if (self::definitelyRejected($response, $status)) {
            $this->record($step, ['state' => 'rejected', 'intent' => $hash]);
            $message = $response['msg'] ?? null;
            throw DcimUpgradeException::rejected(is_string($message) && $message !== '' ? $message : '远端拒绝升降级步骤：'.$step);
        }
        $this->record($step, ['state' => 'review', 'intent' => $hash]);
        throw DcimUpgradeException::review('远端升降级结果待核对：'.$step);
    }

    public function remembered(string $key, mixed $default = null): mixed
    {
        return $this->state['details'][$key] ?? $default;
    }

    public function remember(string $key, mixed $value): void
    {
        $state = $this->state;
        $state['details'][$key] = $value;
        $this->save($state);
    }

    public function accepted(string $step): bool
    {
        return ($this->state['steps'][$step]['state'] ?? null) === 'accepted';
    }

    public function mutationsComplete(): bool
    {
        return ($this->state['mutations_complete'] ?? false) === true;
    }

    public function markMutationsComplete(): void
    {
        $state = $this->state;
        $state['mutations_complete'] = true;
        $this->save($state);
    }

    public function sync(Closure $write): void
    {
        ThinkDbBridge::transaction(function () use ($write): void {
            $host = ThinkDbBridge::name('host')->where('id', $this->hostId)->lock()->find();
            $this->assertCurrent($host === null ? null : HostUpstreamBinding::apply($host));
            $write();
        });
    }

    private function assertCurrent(?array $host): void
    {
        if (!$host || in_array($host['domainstatus'], ['Cancelled', 'Terminated', 'Deleted', 'Fraud'], true)
            || ($this->state['instance'] ?? null) !== self::identity($host)) {
            throw DcimUpgradeException::review('实例绑定或状态已变化，请核对已执行的升降级步骤');
        }
        if (($this->state['options'] ?? null) !== self::options($this->hostId)) {
            throw DcimUpgradeException::review('实例目标配置已变化，请核对已执行的升降级步骤');
        }
    }

    private static function identity(array $host): array
    {
        $endpoint = ThinkDbBridge::name('servers')->where('id', (int) $host['serverid'])
            ->field('hostname,port,secure,server_type')->find();

        return HostUpstreamBinding::identity($host) + [
            'uid' => (int) $host['uid'], 'productid' => (int) $host['productid'],
            'endpoint' => hash('sha256', json_encode($endpoint, JSON_THROW_ON_ERROR)),
            'domainstatus' => $host['type'] === 'dcimcloud' ? (string) $host['domainstatus'] : '',
        ];
    }

    private static function options(int $hostId): string
    {
        $options = ThinkDbBridge::name('host_config_options')->alias('a')
            ->field('a.configid,a.optionid,a.qty,b.option_name,b.option_type,b.upgrade,c.option_name as sub_option')
            ->leftJoin('product_config_options b', 'a.configid=b.id')
            ->leftJoin('product_config_options_sub c', 'a.optionid=c.id')
            ->where('a.relid', $hostId)->order('a.configid')->order('a.optionid')->order('a.id')->select()->toArray();

        return hash('sha256', json_encode($options, JSON_THROW_ON_ERROR));
    }

    private static function definitelyRejected(mixed $response, mixed $status): bool
    {
        return is_array($response) && !self::unconfirmedTransport($response, $status)
            && (in_array($status, ['error', 'failed', 'fail'], true)
                || (is_numeric($status) && $status >= 400 && $status < 500));
    }

    private static function unconfirmedTransport(array $response, mixed $status): bool
    {
        $http = (int) ($response['http_code'] ?? 0);
        $message = $response['msg'] ?? '';

        return !empty($response['uncertain']) || $http >= 500 || in_array($http, [408, 409], true)
            || in_array((int) $status, [408, 409], true)
            || (is_string($message) && str_contains($message, 'CURL ERROR:'));
    }

    private function record(string $step, array $progress): void
    {
        $state = $this->state;
        $state['steps'][$step] = $progress;
        $this->save($state);
    }

    private function save(array $state): void
    {
        if ($state !== $this->state) {
            if ($this->persist !== null) {
                ($this->persist)($state);
            }
            $this->state = $state;
        }
    }
}
