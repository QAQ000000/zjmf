<?php

namespace Tests\Feature;

use App\Services\Cron\CloudTraffic;
use App\Services\Cron\CronTaskContext;
use Illuminate\Support\Facades\DB;
use Mockery;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use Tests\Support\AdminProductEditFixtures;
use Tests\TestCase;

#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class CloudTrafficRetryCompatibilityTest extends TestCase
{
    use AdminProductEditFixtures;

    private $cloud;

    protected function setUp(): void
    {
        // Intercept construction before the provider registers the legacy alias.
        $this->cloud = Mockery::mock('overload:App\\Services\\Logic\\DcimCloud');
        $this->cloud->shouldReceive('__construct')->withAnyArgs();
        parent::setUp();
        $this->setUpAdminProductEdit();
        $this->createProductEditTables(['host', 'clients', 'run_maping', 'run_croning', 'servers', 'dcim_servers', 'dcim_percent']);
        DB::table('clients')->insert(['id' => 7, 'username' => 'Traffic fixture']);
        DB::table('host')->insert(['id' => 51, 'uid' => 7, 'domainstatus' => 'Active']);
        $this->withoutExceptionHandling();
    }

    public static function recordedStatuses(): iterable
    {
        yield 'legacy snapshot' => [false, 'Suspended', 'Suspended'];
        yield 'legacy current host fallback' => [false, null, 'Active'];
        yield 'complete recorded arguments' => [true, 'Active', 'Suspended'];
    }

    #[DataProvider('recordedStatuses')]
    public function test_cloud_retry_preserves_recorded_arguments_and_recovers_legacy_status(bool $complete, ?string $snapshotStatus, string $expectedStatus): void
    {
        $server = ['id' => 51, 'hostname' => 'fixture.invalid'];
        if ($snapshotStatus !== null) {
            $server['domainstatus'] = $snapshotStatus;
        }
        $arguments = [$server, 51, 71, 1893456000];
        if ($complete) {
            $arguments[] = $expectedStatus;
        }
        $this->seedFailure($arguments);
        $this->cloud->shouldReceive('setUrlByServer')->once()->with($server);
        $this->cloud->shouldReceive('resetFlow')->once()->with(51, 71, 1893456000, $expectedStatus)
            ->andReturn(['status' => 200, 'msg' => '流量重置成功']);

        $this->asProductEditor()->postJson('/admin/run_map/repeat_task', ['rm_id' => 81])
            ->assertOk()->assertJsonPath('status', 200)->assertJsonPath('msg', '流量重置成功');

        $this->assertSame(1, DB::table('run_maping')->where('id', 81)->value('status'));
        $this->assertSame(1, DB::table('run_croning')->where('id', 91)->value('status'));
        $this->assertSame($arguments, json_decode(DB::table('run_maping')->where('id', 81)->value('active_type_param'), true));
        $this->assertSame('Active', DB::table('host')->where('id', 51)->value('domainstatus'));
    }

    public function test_legacy_retry_without_any_host_status_is_rejected_without_supplier_action(): void
    {
        DB::table('host')->delete();
        $this->seedFailure([['hostname' => 'fixture.invalid'], 51, 71, 1893456000]);
        $this->cloud->shouldNotReceive('setUrlByServer');
        $this->cloud->shouldNotReceive('resetFlow');

        $this->asProductEditor()->postJson('/admin/run_map/repeat_task', ['rm_id' => 81])
            ->assertOk()->assertJsonPath('status', 400);

        $this->assertSame(0, DB::table('run_maping')->where('id', 81)->value('status'));
        $this->assertSame(0, DB::table('run_croning')->where('id', 91)->value('status'));
    }

    public function test_failed_supplier_retry_keeps_the_task_failed(): void
    {
        $server = ['hostname' => 'fixture.invalid', 'domainstatus' => 'Suspended'];
        $this->seedFailure([$server, 51, 71, 1893456000]);
        $this->cloud->shouldReceive('setUrlByServer')->once()->with($server);
        $this->cloud->shouldReceive('resetFlow')->once()->with(51, 71, 1893456000, 'Suspended')
            ->andReturn(['status' => 400, 'msg' => 'Supplier refused']);

        $this->asProductEditor()->postJson('/admin/run_map/repeat_task', ['rm_id' => 81])
            ->assertOk()->assertJsonPath('status', 400)->assertJsonPath('msg', 'Supplier refused');

        $this->assertSame(0, DB::table('run_maping')->where('id', 81)->value('status'));
        $this->assertSame(0, DB::table('run_croning')->where('id', 91)->value('status'));
    }

    public function test_natural_month_reset_records_all_arguments_for_retry(): void
    {
        require __DIR__.'/../Fixtures/cloud_traffic_retry_clock.php';
        DB::table('products')->insert(['id' => 11, 'type' => 'dcimcloud', 'api_type' => 'normal']);
        DB::table('servers')->insert(['id' => 61, 'hostname' => 'fixture.invalid']);
        DB::table('host')->where('id', 51)->update([
            'productid' => 11, 'serverid' => 61, 'dcimid' => 71,
            'domainstatus' => 'Suspended', 'nextduedate' => 1893456000,
        ]);
        $this->cloud->shouldReceive('setUrlByServer')->once();
        $this->cloud->shouldReceive('resetFlow')->once()->with(51, 71, 1893456000, 'Suspended')
            ->andReturn(['status' => 400, 'msg' => 'Supplier refused']);
        $audit = [];

        (new CloudTraffic(new CronTaskContext(function (...$arguments) use (&$audit): void {
            $audit[] = $arguments;
        })))->dcimCloudFlowCls();

        $record = DB::table('run_maping')->sole();
        $arguments = json_decode($record->active_type_param, true);
        $this->assertSame([51, 71, 1893456000, 'Suspended'], array_slice($arguments, 1));
        $this->assertSame('Suspended', $arguments[0]['domainstatus']);
        $this->assertSame(0, $record->status);
        $this->assertSame([[8, 8, 0, 51]], $audit);
    }

    private function seedFailure(array $arguments): void
    {
        $time = time();
        DB::table('run_maping')->insert([
            'id' => 81, 'host_id' => 51, 'active_type' => 8, 'status' => 0,
            'active_type_param' => json_encode($arguments), 'last_execute_time' => $time,
            'description' => '魔方云流量 - 自然月重置失败',
        ]);
        DB::table('run_croning')->insert([
            'id' => 91, 'status' => 0, 'cron_type' => 8, 'active_type' => 8,
            'unique_tab' => date('Ymd', $time).'851',
        ]);
    }
}
