<?php

namespace Tests\Feature;

use App\Services\Cron\CandidateSnapshot;
use App\Services\Cron\HostInventory;
use App\Services\Cron\HostRestrictions;
use App\Services\Database\RefactorUpgradeSchema;
use App\Services\Logic\HostUpstreamBinding;
use App\Support\ThinkDbBridge;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use Tests\Support\CronCandidateEffects as Effects;
use Tests\Support\CronCandidateMeter as Meter;
use Tests\Support\CronCandidateTestCase;

#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class CronCandidateScaleTest extends CronCandidateTestCase
{
    private const OUT = 'output/f4-cron-candidates-20261206';

    public static function sizes(): iterable
    {
        foreach ([false, true] as $upgraded) {
            foreach ([1000, 10000, 50000] as $size) {
                yield ($upgraded ? 'upgraded' : 'native')." $size" => [$upgraded, $size];
            }
        }
    }

    #[DataProvider('sizes')]
    public function test_field_reduction_and_disk_snapshots_separately(bool $upgraded, int $size): void
    {
        if ($upgraded) {
            app(RefactorUpgradeSchema::class)->lookups();
        }
        $this->populateFixture($size, 'inventory');
        $output = ['database' => DB::connection()->getDatabaseName(), 'mysql' => $this->pdo->getAttribute(\PDO::ATTR_SERVER_VERSION),
            'php' => PHP_VERSION, 'memory_limit' => ini_get('memory_limit'), 'upgraded' => $upgraded, 'size' => $size, 'samples' => []];
        $retry = fn () => ThinkDbBridge::name('zjmf_pushhost')->field('id,host_id,num,url,post_data')->where('status', 0)->where('num', '<', 5);
        $pending = function () {
            $q = ThinkDbBridge::name('host')->alias('a')->field('a.id,a.productid,a.dcimid')->leftJoin('products b', 'a.productid=b.id')
                ->where('a.domainstatus', 'Pending')->where('a.regdate', '<', self::CLOCK - 300);

            return HostUpstreamBinding::where($q, 'a', 'b', 'api_type', 'resource');
        };
        foreach (['retry' => $retry, 'pending' => $pending] as $label => $query) {
            $output['samples'][$label.'_old'] = $this->measure(fn () => $query()->select()->toArray());
            $output['samples'][$label.'_snapshot'] = $this->measure(fn () => CandidateSnapshot::capture($query()));
            $this->assertSame($output['samples'][$label.'_old']['hash'], $output['samples'][$label.'_snapshot']['hash']);
            $this->assertSame($size, $output['samples'][$label.'_snapshot']['rows']);
            $this->assertLessThanOrEqual(16 * 1048576, $output['samples'][$label.'_snapshot']['peak_increment']);
            $this->assertSame($output['samples'][$label.'_old']['selects'], $output['samples'][$label.'_snapshot']['selects']);
            $output['samples'][$label.'_snapshot']['explain'] = $this->explain($query());
        }
        DB::table('host')->update(['domainstatus' => 'Active']);
        $cert = fn () => ThinkDbBridge::name('host')->whereIn('domainstatus', 'Active')->where('regdate', '<=', self::CLOCK - 86400 + 86399);
        // A frozen wide 50k fetchAll already OOMed at 512M in the closure audit.
        // Do not repeat a known OOM: wide SQL+unbuffered snapshot checks projection-only parity.
        if ($size <= 10000) {
            $output['samples']['cert_wide_buffered'] = $this->measure(fn () => $cert()->select()->toArray(), ['id', 'uid']);
        }
        $output['samples']['cert_wide_snapshot'] = $this->measure(fn () => CandidateSnapshot::capture($cert()), ['id', 'uid']);
        $output['samples']['cert_projection_buffered'] = $this->measure(fn () => $cert()->field('id,uid')->select()->toArray());
        $output['samples']['cert_projection_snapshot'] = $this->measure(fn () => CandidateSnapshot::capture($cert(), ['id', 'uid']));
        $this->assertSame($output['samples']['cert_wide_snapshot']['hash'], $output['samples']['cert_projection_buffered']['hash']);
        $this->assertSame($output['samples']['cert_wide_snapshot']['hash'], $output['samples']['cert_projection_snapshot']['hash']);
        if ($size <= 10000) {
            $this->assertSame($output['samples']['cert_wide_buffered']['hash'], $output['samples']['cert_projection_snapshot']['hash']);
        }
        $this->assertLessThanOrEqual(16 * 1048576, $output['samples']['cert_projection_snapshot']['peak_increment']);
        $output['samples']['cert_projection_snapshot']['explain_wide'] = $this->explain($cert());
        $output['samples']['cert_projection_snapshot']['explain_narrow'] = $this->explain($cert()->field('id,uid'));
        $this->resetEffects();
        $output['samples']['uncertified_method'] = $this->measure(function () {
            (new HostRestrictions($this->context()))->unCertifi(['certifi_is_stop' => 1, 'certifi_stop_day' => 1, 'certifi_open' => 1]);

            return [];
        });
        $this->assertSame($size, Effects::$counts['certification_checks']);
        $this->assertLessThanOrEqual(16 * 1048576, $output['samples']['uncertified_method']['peak_increment']);
        // Zero-dcimid branch must not replace the old host array with an equally large job array.
        DB::table('zjmf_pushhost')->update(['status' => 1]);
        DB::table('host')->update(['domainstatus' => 'Pending', 'dcimid' => 0]);
        $this->resetEffects();
        Effects::$authorized = true;
        Effects::$countOnlyAsync = true;
        $output['samples']['pending_create_method'] = $this->measure(function () {
            (new HostInventory($this->context()))->hostInfo();

            return [];
        });
        $this->assertSame($size, Effects::$asyncRows);
        $this->assertLessThanOrEqual(256, Effects::$maxAsyncBatch);
        $this->assertLessThanOrEqual(16 * 1048576, $output['samples']['pending_create_method']['peak_increment']);
        $path = base_path(self::OUT.'/candidates-'.($upgraded ? 'upgraded' : 'native')."-$size.json");
        file_put_contents($path, json_encode($output, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES)."\n");
    }

    public function test_full_inventory_claim_ack_and_current_binding_work_at_selected_scale(): void
    {
        $size = (int) (getenv('F4_INVENTORY_SIZE') ?: 1000);
        $this->assertContains($size, [1000, 10000, 50000]);
        $this->populateFixture($size, 'inventory');
        $this->resetEffects();
        Effects::$latencyUs = (int) (getenv('F4_SUPPLIER_LATENCY_US') ?: 0);
        $sample = $this->measure(function () {
            (new HostInventory($this->context()))->hostInfo();

            return [];
        });
        $sample += ['database' => DB::connection()->getDatabaseName(), 'size' => $size, 'latency_us' => Effects::$latencyUs,
            'supplier_wait_ms' => Effects::$supplierMs, 'effects' => Effects::$counts, 'memory_limit' => ini_get('memory_limit')];
        $this->assertSame($size, Effects::$counts['retry_http_calls']);
        $this->assertSame($size, Effects::$counts['resource_calls']);
        $this->assertSame($size, DB::table('zjmf_pushhost')->where('status', 1)->where('num', 1)->count());
        foreach (['retry_claim', 'retry_current_binding', 'retry_acknowledgement', 'pending_current_binding', 'pending_current_product'] as $label) {
            $this->assertSame($size, $sample['queries'][$label]['count']);
        }
        $this->assertLessThanOrEqual(16 * 1048576, $sample['peak_increment']);
        file_put_contents(base_path(self::OUT."/inventory-full-$size-latency-".Effects::$latencyUs.'.json'), json_encode($sample, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES)."\n");
    }

    private function measure(callable $load, array $fields = []): array
    {
        gc_collect_cycles();
        Meter::reset();
        $before = $this->sessionCounters();
        $baseline = memory_get_usage(false);
        $reserved = memory_get_usage(true);
        memory_reset_peak_usage();
        $start = hrtime(true);
        Meter::$active = true;
        $count = 0;
        $hash = hash_init('sha256');
        $streamsBefore = array_keys(get_resources('stream'));
        $spoolBytes = 0;
        try {
            $rows = $load();
            foreach (array_diff_key(get_resources('stream'), array_flip($streamsBefore)) as $stream) {
                if (str_starts_with(stream_get_meta_data($stream)['uri'] ?? '', '/tmp/php')) {
                    $spoolBytes += fstat($stream)['size'];
                }
            }
            foreach ($rows as $row) {
                if ($fields !== []) {
                    $row = array_intersect_key($row, array_flip($fields));
                }
                hash_update($hash, serialize($row));
                $count++;
            }
            $peak = memory_get_peak_usage(false) - $baseline;
            $reservedPeak = memory_get_peak_usage(true) - $reserved;
            unset($rows);
        } finally {
            Meter::$active = false;
        }
        $wall = (hrtime(true) - $start) / 1e6;
        $after = $this->sessionCounters();
        $selects = [];
        foreach (Meter::$queries as $q) {
            if (str_starts_with($q['sample_sql'], 'select')) {
                $selects[] = [$q['sample_sql'], $q['sample_bindings']];
            }
        }

        return ['rows' => $count, 'hash' => hash_final($hash), 'wall_ms' => $wall, 'peak_increment' => $peak, 'reserved_increment' => $reservedPeak,
            'snapshot_file_bytes' => $spoolBytes, 'queries' => Meter::$queries, 'fetched' => Meter::$fetched, 'handler_delta' => $this->delta($before, $after), 'selects' => $selects];
    }

    private function explain($query): array
    {
        $b = $query->getBuilder();

        return array_map(fn ($r) => (array) $r, DB::select('EXPLAIN '.$b->toSql(), $b->getBindings()));
    }
}
