<?php

namespace App\Services\Upgrades;

use App\Services\Logic\FinanceUpgradeProgress;
use App\Services\Logic\Host;
use App\Services\Logic\HostUpstreamBinding;
use App\Services\Logic\RunMap;
use Closure;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Throwable;

final class AdminConfigurationTask
{
    private const REVIEW = ['status' => 400, 'msg' => '实例、配置或执行结果已变化，请人工核对原任务'];

    public function create(int $id, array $previous, array $before, array $target): array
    {
        return $this->locked($id, fn () => $this->prepare($id, $previous, $before, $target));
    }

    public function retry(array $record): array
    {
        return $this->locked((int) $record['host_id'], fn () => $this->run($record));
    }

    private function locked(int $id, Closure $operation): array
    {
        $lock = Cache::lock('zjmf:admin-configuration:'.$id, 300);
        if (! $lock->get()) {
            return ['status' => 409, 'msg' => '后台配置变更正在处理'];
        }
        try {
            return $operation();
        } finally {
            $lock->release();
        }
    }

    private function prepare(int $id, array $previous, array $before, array $target): array
    {
        $host = HostUpstreamBinding::forHost($id);
        if (! $host) {
            return self::REVIEW;
        }
        $state = [
            'admin_configuration' => bin2hex(random_bytes(12)), 'binding' => self::binding($host),
            'previous' => $previous, 'before' => self::selections($before), 'target' => $target,
        ];
        if ($host['api_type'] === 'zjmf_api') {
            $pending = DB::table('run_maping')->where('host_id', $id)->where('active_type', 6)->where('status', 0)
                ->where('active_type_param', 'like', '{"admin_configuration":%')->get();
            foreach ($pending as $task) {
                $original = json_decode($task->active_type_param, true);
                if (($original['binding'] ?? null) === $state['binding'] && ($original['before'] ?? null) === $state['before']
                    && is_array($original['target'] ?? null) && self::selections($original['target']) === self::selections($target)) {
                    return ['status' => 400, 'msg' => '已有相同的配置变更，请从任务队列核对并重试原单'];
                }
            }
            $state['finance_upgrade'] = FinanceUpgradeProgress::snapshot($host, null, self::options($target));
        }
        $source = in_array($host['api_type'], ['zjmf_api', 'resource'], true) ? 400 : 300;
        $saved = (new RunMap)->saveMap(['host_id' => $id, 'active_type_param' => $state,
            'description' => '后台配置变更待执行 Host ID:'.$id], 0, $source, 6);
        $record = $saved ? DB::table('run_maping')->where('host_id', $id)->where('active_type', 6)
            ->where('active_type_param', json_encode($state, JSON_THROW_ON_ERROR))->first() : null;

        return $record ? $this->run((array) $record) : ['status' => 400, 'msg' => '无法保存配置变更任务'];
    }

    private function run(array $record): array
    {
        $id = (int) $record['host_id'];
        $task = DB::table('run_maping')->where('id', $record['id'])->where('host_id', $id)->where('active_type', 6)->where('status', 0);
        $encoded = $task->value('active_type_param');
        $state = json_decode($encoded ?? '', true);
        $host = HostUpstreamBinding::forHost($id);
        if (! $host || empty($state['admin_configuration']) || ! is_array($state['target'] ?? null) || ! is_array($state['previous'] ?? null)
            || ! empty($state['sending']) || ! self::matches($id, $state)) {
            return self::REVIEW;
        }
        $persist = static function (array $change) use (&$state, &$encoded, $task): void {
            $state = array_replace($state, $change);
            $new = json_encode($state, JSON_THROW_ON_ERROR);
            if ($new !== $encoded && (clone $task)->where('active_type_param', $encoded)->update(['active_type_param' => $new]) !== 1) {
                throw new RuntimeException('配置任务状态已变更');
            }
            $encoded = $new;
        };
        try {
            $result = $this->execute($host, $state, $persist, $task);
        } catch (Throwable $e) {
            report($e);
            $result = ['status' => 400, 'msg' => '模块执行结果未知，请人工核对'];
        }
        if ($result['status'] !== 200) {
            $task->update(['description' => mb_substr('后台配置变更失败 Host ID:'.$id.'，'.$result['msg'], 0, 320), 'last_execute_time' => time()]);

            return ['status' => 400, 'msg' => $result['msg']];
        }

        return ['status' => 200, 'msg' => lang('SUCCESS MESSAGE')];
    }

    private function execute(array $host, array $state, Closure $persist, Builder $task): array
    {
        $id = (int) $host['id'];
        $module = app(Host::class);
        $module->is_admin = true;
        $params = $state['previous'];
        $finance = $host['api_type'] === 'zjmf_api';
        $apply = static function () use ($id, $state, $task, $module, $params, $finance): array {
            DB::table('host')->where('id', $id)->lockForUpdate()->first();
            if (! self::matches($id, $state)) {
                return self::REVIEW;
            }
            DB::table('host_config_options')->where('relid', $id)->delete();
            DB::table('host_config_options')->insert($state['target']);
            $result = $finance ? ['status' => 200] : $module->changePackage($id, $params, true);
            if ($result['status'] === 200 && $task->update(['status' => 1, 'last_execute_time' => time(),
                'description' => '后台配置变更成功 Host ID:'.$id]) !== 1) {
                throw new RuntimeException('配置任务已变更');
            }

            return $result;
        };
        if ($finance) {
            // Persist the supplier order outside the local configuration transaction.
            $params['finance_progress'] = new FinanceUpgradeProgress($state['finance_upgrade'], static fn (array $progress) => $persist(['finance_upgrade' => $progress]));
            $params['finance_config'] = self::options($state['target']);

            return $module->changePackage($id, $params, true, false, 0, static fn () => DB::transaction($apply)['status'] === 200);
        }
        $persist(['sending' => true]);
        DB::beginTransaction();
        try {
            $result = $apply();
            if ($result['status'] === 200) {
                DB::commit();

                return $result;
            }
            DB::rollBack();
        } catch (Throwable $e) {
            DB::rollBack();
            throw $e;
        }
        if ($host['api_type'] !== 'resource' && empty($result['uncertain']) && $result['status'] !== 409) {
            $persist(['sending' => false]);
        }

        return $result;
    }

    private static function binding(array $host): array
    {
        return HostUpstreamBinding::identity($host) + ['productid' => (int) $host['productid'], 'uid' => (int) $host['uid']];
    }

    private static function matches(int $id, array $state): bool
    {
        $host = HostUpstreamBinding::forHost($id);
        if (! $host || ($state['binding'] ?? null) !== self::binding($host)) {
            return false;
        }
        $rows = UpgradeQueryResults::rows(DB::table('host_config_options')->where('relid', $id));
        if (($state['before'] ?? null) !== self::selections($rows)) {
            return false;
        }
        foreach ($state['target'] as $row) {
            if ((int) ($row['relid'] ?? 0) !== $id || ! DB::table('product_config_options_sub as s')
                ->join('product_config_options as o', 'o.id', '=', 's.config_id')
                ->join('product_config_links as l', 'l.gid', '=', 'o.gid')->where('l.pid', $host['productid'])
                ->where('s.id', $row['optionid'])->where('s.config_id', $row['configid'])->exists()) {
                return false;
            }
        }

        return true;
    }

    private static function selections(array $rows): array
    {
        $values = array_map(static fn ($row) => [(int) $row['configid'], (int) $row['optionid'], (int) $row['qty']], $rows);
        sort($values);

        return $values;
    }

    private static function options(array $rows): array
    {
        $payload = [];
        foreach ($rows as $row) {
            $option = DB::table('product_config_options as o')->join('product_config_options_sub as s', 'o.id', '=', 's.config_id')
                ->where('o.id', $row['configid'])->where('s.id', $row['optionid'])->where('o.upgrade', 1)
                ->where('o.upstream_id', '>', 0)->where('s.upstream_id', '>', 0)
                ->first(['o.upstream_id as config', 'o.option_type', 's.upstream_id as value']);
            if ($option) {
                $payload[$option->config] = judgeQuantity($option->option_type) ? $row['qty'] : $option->value;
            }
        }

        return $payload;
    }
}
