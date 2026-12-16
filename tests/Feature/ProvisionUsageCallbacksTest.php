<?php

namespace Tests\Feature;

use App\Services\System\RuntimeProcessStatus;
use app\admin\command\Cron;
use App\Services\Logic\Provision;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Mockery;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use Tests\Support\FakeRuntimeProcessStatus;
use Tests\TestCase;

class ProvisionUsageCallbacksTest extends TestCase
{
    private string $plugins;

    protected function setUp(): void
    {
        parent::setUp();
        $this->app->instance(RuntimeProcessStatus::class, new FakeRuntimeProcessStatus());
        $this->assertSame('sqlite', config('database.default'));
        $this->assertSame(':memory:', DB::connection()->getDatabaseName());
        $this->assertSame('array', config('cache.default'));
        $this->plugins = sys_get_temp_dir().'/zjmf-provision-usage-'.bin2hex(random_bytes(8));
        File::makeDirectory($this->plugins.'/servers', 0755, true);
        config(['zjmf.paths.plugins' => $this->plugins]);
    }

    protected function tearDown(): void
    {
        try {
            File::deleteDirectory($this->plugins);
        } finally {
            parent::tearDown();
        }
    }

    public function test_usage_update_returns_success_after_a_void_module_callback(): void
    {
        $module = $this->module(usage: true);

        $result = (new Provision())->usageUpdate($module, [42, 43]);

        $this->assertSame(['status' => 200], $result);
        $this->assertSame([42, 43], Cache::get('provision_usage_fixture_calls'));
    }

    public function test_usage_update_returns_an_explicit_error_for_a_loaded_module_without_the_callback(): void
    {
        $module = $this->module();
        $provision = new Provision();
        $this->assertTrue($provision->checkAndRequire($module));

        $this->assertSame($this->missingMethod(), $provision->usageUpdate($module, [42]));
    }

    #[DataProvider('usageResponses')]
    public function test_usage_update_preserves_explicit_module_responses(array $response): void
    {
        $module = $this->module(usage: true, usageResponse: $response);

        $this->assertSame($response, (new Provision())->usageUpdate($module, [42]));
        $this->assertSame([42], Cache::get('provision_usage_fixture_calls'));
    }

    public static function usageResponses(): array
    {
        return [
            'success' => [['status' => 200, 'data' => ['updated' => 1]]],
            'failure' => [['status' => 400, 'msg' => 'Synthetic module failure']],
        ];
    }

    public function test_usage_update_returns_an_explicit_error_for_an_unavailable_module(): void
    {
        $this->assertSame($this->missingMethod(), (new Provision())->usageUpdate('missingusagefixture', [42]));
    }

    public function test_traffic_usage_preserves_the_module_response_and_arguments(): void
    {
        $module = $this->module(traffic: true);
        $provision = $this->trafficProvision($module);

        $this->assertSame([
            'status' => 200,
            'data' => ['hostid' => 42, 'start' => 100, 'end' => 200, 'usage' => '12.34'],
        ], $provision->trafficUsage(42, 100, 200));
    }

    public function test_traffic_usage_returns_an_explicit_error_for_a_loaded_module_without_the_callback(): void
    {
        $module = $this->module();
        $provision = $this->trafficProvision($module);
        $this->assertTrue($provision->checkAndRequire($module));

        $this->assertSame($this->missingMethod(), $provision->trafficUsage(42, 100, 200));
    }

    public function test_traffic_usage_returns_an_explicit_error_for_an_unavailable_module(): void
    {
        $this->assertSame($this->missingMethod(), $this->trafficProvision('missingusagefixture')->trafficUsage(42, 100, 200));
    }

    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function test_usage_callbacks_keep_the_existing_unauthorized_module_responses(): void
    {
        // This process-local override leaves the global legacy authorization helper untouched.
        eval('namespace App\\Services\\Logic; function serverModuleIdcsmartauthorize($module) { return ["status" => 400]; }');
        $module = $this->module(usage: true, traffic: true, licensed: true);
        $provision = $this->trafficProvision($module);

        $this->assertSame(['status' => 'error', 'msg' => '插件未授权'], $provision->usageUpdate($module, [42]));
        $this->assertSame(['status' => 400, 'msg' => '插件未授权'], $provision->trafficUsage(42, 100, 200));
        $this->assertNull(Cache::get('provision_usage_fixture_calls'));
    }

    public function test_isolated_artisan_cron_runs_the_real_half_hour_usage_update_step(): void
    {
        $module = $this->module(usage: true);
        $missingCallback = $this->module();
        $this->createCronTables();
        DB::table('products')->insert(['id' => 1, 'api_type' => 'normal']);
        DB::table('servers')->insert([
            ['id' => 1, 'type' => $module, 'server_type' => 'normal'],
            ['id' => 2, 'type' => $missingCallback, 'server_type' => 'normal'],
        ]);
        foreach ([42, 43, 44] as $id) {
            DB::table('host')->insert([
                'id' => $id, 'uid' => 1, 'productid' => 1, 'serverid' => $id === 44 ? 2 : 1,
                'domainstatus' => 'Active', 'nextduedate' => 0,
            ]);
        }
        Log::spy();
        $cron = Mockery::mock(Cron::class)->makePartial();
        foreach ([
            'dailyCronJob', 'databaseBackup', 'hourlyCronJob', 'fiveMinuteCronJob', 'onlyOnce',
            'updateHostFlow', 'updateDcimCloudHostFlow', 'updateUpstreamBw', 'host', 'moduleCron',
            'contractHostSuspended', 'syncUpstreamProductInfo',
        ] as $method) {
            $cron->shouldReceive($method)->once();
        }
        $this->app->instance(Cron::class, $cron);

        $this->artisan('zjmf:cron')->assertSuccessful();

        $this->assertSame([42, 43], Cache::get('provision_usage_fixture_calls'));
        $this->assertGreaterThan(0, (int) DB::table('configuration')->where('setting', 'last_halfhourcron_invocation_time')->value('value'));
        Log::shouldNotHaveReceived('error');
    }

    private function module(bool $usage = false, bool $traffic = false, bool $licensed = false, ?array $usageResponse = null): string
    {
        $module = 'usagefixture'.bin2hex(random_bytes(6));
        $directory = $this->plugins.'/servers/'.$module;
        File::makeDirectory($directory);
        $source = "<?php\n";
        if ($usage) {
            $source .= 'function '.$module.'_UsageUpdate($ids) { \\Illuminate\\Support\\Facades\\Cache::put("provision_usage_fixture_calls", $ids);';
            if ($usageResponse !== null) {
                $source .= ' return '.var_export($usageResponse, true).';';
            }
            $source .= " }\n";
        }
        if ($traffic) {
            $source .= 'function '.$module.'_TrafficUsage($params, $start, $end) { return ["status" => 200, "data" => ["hostid" => $params["hostid"], "start" => $start, "end" => $end, "usage" => "12.34"]]; }'."\n";
        }
        if ($licensed) {
            $source .= 'function '.$module.'_idcsmartauthorize() {}'."\n";
        }
        File::put($directory.'/'.$module.'.php', $source);

        return $module;
    }

    private function trafficProvision(string $module): Provision
    {
        return new class($module) extends Provision
        {
            public function __construct(private readonly string $module)
            {
                parent::__construct();
            }

            public function getParams($hostid = 0)
            {
                return ['module_type' => $this->module, 'hostid' => $hostid];
            }
        };
    }

    private function missingMethod(): array
    {
        return ['status' => 400, 'msg' => '模块未定义该方法'];
    }

    private function createCronTables(): void
    {
        Schema::create('configuration', function (Blueprint $table): void {
            $table->string('setting')->primary();
            $table->text('value');
            $table->integer('create_time')->default(0);
            $table->integer('update_time')->default(0);
        });
        Schema::create('host', function (Blueprint $table): void {
            $table->id();
            $table->integer('uid');
            $table->integer('productid');
            $table->integer('serverid');
            $table->string('domainstatus');
            $table->integer('nextduedate');
        });
        Schema::create('products', function (Blueprint $table): void {
            $table->id();
            $table->string('api_type');
        });
        Schema::create('servers', function (Blueprint $table): void {
            $table->id();
            $table->string('type');
            $table->string('server_type');
        });
        (require database_path('migrations/2026_11_28_000009_create_paid_invoice_dispatches_table.php'))->up();
    }
}
