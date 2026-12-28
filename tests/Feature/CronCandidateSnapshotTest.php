<?php

namespace Tests\Feature;

use App\Services\Cron\CandidateSnapshot;
use App\Services\Cron\HostInventory;
use App\Services\Cron\HostRestrictions;
use App\Support\ThinkDbBridge;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use PDO;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use Tests\Fixtures\HostInventoryBeforeCandidateSnapshot;
use Tests\Fixtures\HostRestrictionsBeforeCandidateSnapshot;
use Tests\Support\CronCandidateEffects as Effects;
use Tests\Support\CronCandidateTestCase;

#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class CronCandidateSnapshotTest extends CronCandidateTestCase
{
    public function test_unused_bandwidth_schedule_remains_a_no_op(): void
    {
        $cron = new \app\admin\command\Cron();
        DB::enableQueryLog();
        $this->assertNull($cron->updateUpstreamBw());
        $this->assertSame([], DB::getQueryLog());
    }

    public static function layouts(): iterable
    {
        foreach (['InnoDB', 'MyISAM'] as $engine) {
            yield $engine => [$engine, false];
            yield "$engine covering" => [$engine, true];
        }
    }

    #[DataProvider('layouts')]
    public function test_narrow_projection_and_snapshot_keep_native_order_and_initial_values(string $engine, bool $covering): void
    {
        DB::statement("ALTER TABLE shd_host ENGINE=$engine");
        if ($covering) {
            DB::statement('ALTER TABLE shd_host ADD KEY f4_cover (domainstatus,regdate,uid)');
        }
        foreach ([700, 3, 600, 10, 500, 20] as $id) {
            $row = $this->hostData($id, 'Active');
            $row['regdate'] -= $id * 123;
            $this->hostRowData($row);
        }
        // Add non-candidates to exercise range and table access paths.
        foreach (range(1000, 1200) as $id) {
            $this->hostRow($id, 'Suspended');
        }
        $query = fn () => ThinkDbBridge::name('host')->whereIn('domainstatus', 'Active')->where('regdate', '<=', self::CLOCK - 86400 + 86399);
        $expected = array_map(static fn ($r) => array_intersect_key($r, ['id' => 1, 'uid' => 1]), $query()->select()->toArray());
        $snapshot = CandidateSnapshot::capture($query(), ['id', 'uid']);
        DB::table('host')->where('id', 600)->update(['uid' => 999, 'domainstatus' => 'Suspended']);
        $this->hostRow(800, 'Active');
        $this->assertSame($expected, iterator_to_array($snapshot));
        $this->assertSame($expected, iterator_to_array($snapshot));
        $this->assertTrue((bool) $this->pdo->getAttribute(PDO::MYSQL_ATTR_USE_BUFFERED_QUERY));
    }

    private function hostRowData(array $row): void
    {
        DB::table('host')->insert($row);
    }

    public function test_claim_binding_phase_membership_and_after_call_guards_match_frozen_method(): void
    {
        $this->populateFixture(4, 'inventory');
        $hosts = DB::table('host')->get()->map(fn ($r) => (array) $r)->all();
        $pushes = DB::table('zjmf_pushhost')->get()->map(fn ($r) => (array) $r)->all();
        $newPush = $this->pushData(5);
        $run = function (bool $old) use ($newPush): array {
            $this->resetEffects();
            Effects::$functional = true;
            Effects::$onHttp = function ($url, $data) use ($newPush): array {
                if ((int) $data['id'] === 1) {
                    // Another worker claimed #2, while #3 no longer targets this endpoint.
                    DB::table('zjmf_pushhost')->where('id', 2)->update(['num' => 1]);
                    DB::table('host')->where('id', 3)->update(['stream_info' => json_encode(['downstream_url' => 'https://changed.invalid', 'downstream_token' => 'new', 'downstream_id' => 3])]);
                    $this->hostRow(5, 'Pending');
                    DB::table('zjmf_pushhost')->insert($newPush);
                    // An external concurrent ack must not be overwritten by our stale ack.
                    DB::table('zjmf_pushhost')->where('id', 1)->update(['num' => 4]);
                }

                return ['status' => 200];
            };
            Effects::$onResource = function ($pid, $path, $data): array {
                if ((int) $data['host_id'] === 1) {
                    $this->hostRow(6, 'Pending');
                    DB::table('host')->where('id', 1)->update(['dcimid' => 999]);
                    DB::table('host')->where('id', 2)->update(['domainstatus' => 'Suspended']);
                }

                return ['status' => 200, 'data' => ['host_data' => ['domainstatus' => 'Active']]];
            };
            ($old ? new HostInventoryBeforeCandidateSnapshot($this->context()) : new HostInventory($this->context()))->hostInfo();

            return [Effects::$trace, DB::table('host')->orderBy('id')->get()->toArray(), DB::table('zjmf_pushhost')->orderBy('id')->get()->toArray()];
        };
        $before = $run(true);
        DB::table('host')->delete();
        DB::table('zjmf_pushhost')->delete();
        DB::table('host')->insert($hosts);
        DB::table('zjmf_pushhost')->insert($pushes);
        $actual = $run(false);
        $this->assertEquals($before, $actual);
        $calls = fn ($kind) => array_column(array_filter($actual[0], fn ($r) => $r[0] === $kind), 1);
        $this->assertSame([1, 4], $calls('retry_http_calls'));
        $this->assertSame([1, 2, 3, 4, 5], $calls('resource_calls'));
        $this->assertDatabaseHas('zjmf_pushhost', ['id' => 1, 'num' => 4, 'status' => 0]);
        $this->assertDatabaseHas('zjmf_pushhost', ['id' => 5, 'num' => 0, 'status' => 0]);
        $this->assertDatabaseHas('host', ['id' => 1, 'domainstatus' => 'Pending', 'dcimid' => 999]);
        $this->assertDatabaseHas('host', ['id' => 2, 'domainstatus' => 'Suspended']);
        $this->assertDatabaseHas('host', ['id' => 6, 'domainstatus' => 'Pending']);
    }

    public function test_uncertified_effects_and_after_email_recipient_reread_match_frozen_method(): void
    {
        $this->populateFixture(3, 'uncertified');
        $rows = DB::table('host')->get()->map(fn ($r) => (array) $r)->all();
        $run = function (bool $old): array {
            $this->resetEffects();
            Effects::$functional = true;
            $GLOBALS['cron_closure_certified'] = false;
            Effects::$onSuspend = function ($id): void {
                if ($id === 1) {
                    $this->hostRow(4, 'Active');
                    DB::table('host')->where('id', 3)->update(['uid' => 777, 'domainstatus' => 'Suspended']);
                }
            };
            Effects::$onEmail = function ($id): void {
                if ($id === 1) {
                    DB::table('host')->where('id', 1)->update(['uid' => 555]);
                }
            };
            ($old ? new HostRestrictionsBeforeCandidateSnapshot($this->context()) : new HostRestrictions($this->context()))->unCertifi(['certifi_is_stop' => 1, 'certifi_stop_day' => 1, 'certifi_open' => 1]);

            return [Effects::$trace, DB::table('host')->orderBy('id')->get()->toArray(), Effects::$counts];
        };
        $before = $run(true);
        DB::table('host')->delete();
        DB::table('host')->insert($rows);
        $actual = $run(false);
        $this->assertEquals($before, $actual);
        $calls = fn ($kind) => array_column(array_filter($actual[0], fn ($r) => $r[0] === $kind), 1);
        $this->assertSame([1, 2, 3], $calls('suspend_calls'));
        $this->assertSame([2, 3, 4], $calls('certification_checks')); // Snapshot uid remains unchanged.
        $this->assertSame([555, 3, 777], $calls('sms_eligibility')); // Notifications use current uid.
        $this->assertDatabaseHas('host', ['id' => 4, 'domainstatus' => 'Active']);
    }

    public function test_zero_id_jobs_are_bounded_and_submitted_after_probes_from_frozen_rows(): void
    {
        $this->populateFixture(520, 'uncertified');
        DB::table('host')->update(['domainstatus' => 'Pending', 'dcimid' => 0]);
        DB::table('host')->where('id', 1)->update(['dcimid' => 1]);
        $this->resetEffects();
        Effects::$functional = true;
        Effects::$onResource = function (): array {
            $this->hostRow(999, 'Pending');
            DB::table('host')->where('id', 520)->update(['dcimid' => 520]);

            return ['status' => 200, 'data' => ['host_data' => ['domainstatus' => 'Pending']]];
        };
        Effects::$onAsync = function (): void {
            $this->assertSame(1, Effects::$counts['resource_calls']);
            // New Pending during dispatch does not enter a later batch either.
            if (! DB::table('host')->where('id', 1001)->exists()) {
                $this->hostRow(1001, 'Pending');
            }
        };
        (new HostInventory($this->context()))->hostInfo();
        $ids = [];
        foreach (Effects::$async as $batch) {
            foreach ($batch as $job) {
                $ids[] = $job['data']['hid'];
                $this->assertTrue($job['data']['pending_resource_retry']);
            }
        }
        $this->assertSame(range(2, 520), $ids);
        $this->assertSame([256, 256, 7], array_map('count', Effects::$async));
        $this->assertFalse(property_exists(app('cron.candidate.request'), 'queue_domain'));
    }

    public function test_snapshot_crosses_batch_boundary_without_rechecking_candidates(): void
    {
        $this->populateFixture(520, 'uncertified');
        $this->resetEffects();
        Effects::$onCertify = function ($uid): void {
            if (Effects::$counts['certification_checks'] === 1) {
                DB::table('host')->where('id', '>', 256)->update(['domainstatus' => 'Suspended', 'uid' => 999]);
                $this->hostRow(1001, 'Active');
            }
            $this->assertNotSame(999, $uid);
        };
        (new HostRestrictions($this->context()))->unCertifi(['certifi_is_stop' => 1, 'certifi_stop_day' => 1, 'certifi_open' => 1]);
        $this->assertSame(520, Effects::$counts['certification_checks']);
    }

    public static function retrySizes(): array
    {
        return [[1000], [10000], [50000]];
    }

    #[DataProvider('retrySizes')]
    public function test_zero_id_retry_batches_keep_bounded_memory(int $size): void
    {
        $this->populateFixture($size, 'uncertified');
        DB::table('host')->update(['domainstatus' => 'Pending', 'dcimid' => 0]);
        $this->resetEffects();
        Effects::$countOnlyAsync = true;
        gc_collect_cycles();
        $baseline = memory_get_usage(false);
        memory_reset_peak_usage();

        (new HostInventory($this->context()))->hostInfo();

        $this->assertSame($size, Effects::$asyncRows);
        $this->assertLessThanOrEqual(CandidateSnapshot::BATCH_SIZE, Effects::$maxAsyncBatch);
        $this->assertLessThanOrEqual(16 * 1048576, memory_get_peak_usage(false) - $baseline);
    }

    public function test_claim_status_changes_and_late_queue_insertions_across_batches(): void
    {
        $this->populateFixture(520, 'inventory');
        DB::table('host')->update(['domainstatus' => 'Active']);
        $this->resetEffects();
        Effects::$functional = true;
        Effects::$onHttp = function ($url, $data): array {
            if ((int) $data['id'] === 1) {
                DB::table('zjmf_pushhost')->where('id', 300)->update(['status' => 1]);
                DB::table('zjmf_pushhost')->where('id', 400)->update(['num' => 2]);
                $this->hostRow(1001, 'Active');
                $this->pushRow(1001);
            }

            return ['status' => 200];
        };
        (new HostInventory($this->context()))->hostInfo();
        $calls = array_column(array_filter(Effects::$trace, fn ($r) => $r[0] === 'retry_http_calls'), 1);
        $this->assertSame(array_values(array_diff(range(1, 520), [300, 400])), $calls);
        $this->assertDatabaseHas('zjmf_pushhost', ['id' => 1001, 'num' => 0, 'status' => 0]);
        $this->assertDatabaseHas('zjmf_pushhost', ['id' => 300, 'num' => 0, 'status' => 1]);
        $this->assertDatabaseHas('zjmf_pushhost', ['id' => 400, 'num' => 2, 'status' => 0]);
    }

    public function test_partial_writes_round_trip_and_failed_snapshot_has_no_effects(): void
    {
        $this->populateFixture(3, 'uncertified');
        $this->resetEffects();
        $GLOBALS['f4_snapshot_write_mode'] = 'partial';
        $query = fn () => ThinkDbBridge::name('host')->field('id,uid');
        try {
            $expected = $query()->select()->toArray();
            $snapshot = CandidateSnapshot::capture($query());
            $this->assertSame($expected, iterator_to_array($snapshot));
            unset($snapshot);
            $GLOBALS['f4_snapshot_write_mode'] = 'fail';
            try {
                (new HostRestrictions($this->context()))->unCertifi(['certifi_is_stop' => 1, 'certifi_stop_day' => 1, 'certifi_open' => 1]);
                $this->fail('A partial snapshot must not run any task effects');
            } catch (\RuntimeException $error) {
                $this->assertSame('Cannot write Cron candidate snapshot.', $error->getMessage());
            }
            $this->assertSame([], Effects::$counts);
            $this->assertSame(3, DB::table('host')->count());
            $this->assertTrue((bool) $this->pdo->getAttribute(PDO::MYSQL_ATTR_USE_BUFFERED_QUERY));
        } finally {
            $GLOBALS['f4_snapshot_write_mode'] = 'normal';
        }
    }

    public function test_retry_rechecks_tokens_ids_and_pending_product_compatibility(): void
    {
        $this->populateFixture(4, 'inventory');
        $this->resetEffects();
        Effects::$functional = true;
        Effects::$onHttp = function ($url, $data): array {
            if ((int) $data['id'] === 1) {
                foreach ([2 => ['downstream_token' => 'rotated-token'], 3 => ['downstream_id' => 999]] as $id => $change) {
                    $binding = json_decode(DB::table('host')->where('id', $id)->value('stream_info'), true);
                    DB::table('host')->where('id', $id)->update(['stream_info' => json_encode(array_replace($binding, $change))]);
                }
            }

            return ['status' => 200];
        };
        Effects::$onResource = function (): array {
            DB::table('products')->where('id', 1)->update(['resource_pid' => 999]);

            return ['status' => 200, 'data' => ['host_data' => ['domainstatus' => 'Pending']]];
        };
        (new HostInventory($this->context()))->hostInfo();
        $calls = fn ($kind) => array_column(array_filter(Effects::$trace, fn ($r) => $r[0] === $kind), 1);
        $this->assertSame([1, 4], $calls('retry_http_calls'));
        $this->assertSame([1], $calls('resource_calls'));
        $this->assertDatabaseHas('zjmf_pushhost', ['id' => 2, 'num' => 1, 'status' => 0]);
        $this->assertDatabaseHas('zjmf_pushhost', ['id' => 3, 'num' => 1, 'status' => 0]);
    }

    public function test_snapshot_preserves_binary_null_decimal_values_and_file_permissions(): void
    {
        DB::statement('CREATE TABLE shd_f4_binary (id INT PRIMARY KEY, payload BLOB, amount DECIMAL(12,4), other_value VARCHAR(20) NULL)');
        DB::table('f4_binary')->insert(['id' => 1, 'payload' => "a\0\xff\n;\"", 'amount' => '-0.0100', 'other_value' => null]);
        $query = fn () => ThinkDbBridge::name('f4_binary');
        $expected = $query()->select()->toArray();
        $before = array_keys(get_resources('stream'));
        $snapshot = CandidateSnapshot::capture($query());
        $this->assertSame($expected, iterator_to_array($snapshot));
        $files = array_filter(array_diff_key(get_resources('stream'), array_flip($before)), fn ($r) => str_starts_with(stream_get_meta_data($r)['uri'] ?? '', '/tmp/php'));
        $this->assertCount(1, $files);
        foreach ($files as $file) {
            $this->assertSame(0600, fstat($file)['mode'] & 0777);
        }
    }

    public function test_cursor_restored_and_snapshot_removed_after_query_and_effect_exceptions(): void
    {
        $resources = static fn () => count(array_filter(get_resources('stream'), static fn ($r) => str_starts_with(stream_get_meta_data($r)['uri'] ?? '', '/tmp/php')));
        $before = $resources();
        try {
            CandidateSnapshot::capture(ThinkDbBridge::name('nonexistent_f4_table'));
            $this->fail();
        } catch (QueryException $error) {
            $this->assertStringContainsString('nonexistent_f4_table', $error->getMessage());
        }
        $this->assertTrue((bool) $this->pdo->getAttribute(PDO::MYSQL_ATTR_USE_BUFFERED_QUERY));
        $this->assertSame($before, $resources());
        $this->populateFixture(3, 'uncertified');
        $this->resetEffects();
        Effects::$onCertify = static function (): void {
            throw new \RuntimeException('synthetic effect failed');
        };
        try {
            (new HostRestrictions($this->context()))->unCertifi(['certifi_is_stop' => 1, 'certifi_stop_day' => 1, 'certifi_open' => 1]);
            $this->fail();
        } catch (\RuntimeException $error) {
            $this->assertSame('synthetic effect failed', $error->getMessage());
        }
        gc_collect_cycles();
        $this->assertSame($before, $resources());
        Effects::$onCertify = null;
        (new HostRestrictions($this->context()))->unCertifi(['certifi_is_stop' => 1, 'certifi_stop_day' => 1, 'certifi_open' => 1]);
        $this->assertSame(4, Effects::$counts['certification_checks']);
    }
}
