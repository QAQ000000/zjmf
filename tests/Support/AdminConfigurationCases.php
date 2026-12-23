<?php

namespace Tests\Support;

use App\Http\Controllers\Admin\RunMapController;
use App\Http\LegacyRequest;
use App\Services\Http\LegacyHttpClient;
use App\Services\Logic\HostDriverDispatcher;
use App\Services\Logic\RunMap;
use App\Services\Logic\Upgrade;
use Illuminate\Support\Facades\DB;
use ReflectionClass;
use think\Request;

trait AdminConfigurationCases
{
    private function configureAdminHost(bool $finance): void
    {
        $this->createProductEditTables(['run_maping', 'product_config_links']);
        DB::table('products')->where('id', 3)->update(['api_type' => $finance ? 'zjmf_api' : 'normal']);
        DB::table('host')->where('id', 42)->update(['dcimid' => 70, 'domainstatus' => 'Active', 'amount' => 18, 'nextduedate' => 1800000000]);
        DB::table('product_config_links')->insert(['pid' => 3, 'gid' => 1]);
        DB::table('product_config_options')->insert(['id' => 11, 'gid' => 1, 'option_name' => 'plan', 'option_type' => 1, 'upgrade' => 1, 'upstream_id' => 61]);
        DB::table('product_config_options_sub')->insert([
            ['id' => 12, 'config_id' => 11, 'option_name' => 'old', 'upstream_id' => 62],
            ['id' => 13, 'config_id' => 11, 'option_name' => 'new', 'upstream_id' => 63],
        ]);
        DB::table('host_config_options')->insert(['relid' => 42, 'configid' => 11, 'optionid' => 12]);
    }

    private function retryAdminTask(int $id): int
    {
        $controller = (new ReflectionClass(RunMapController::class))->newInstanceWithoutConstructor();
        $request = LegacyRequest::create('/admin/run_map/repeat_task', 'POST', ['rm_id' => $id]);
        $this->app->instance('request', $request);

        return $controller->repeatTask(new Request($request))->getData(true)['status'];
    }

    public function test_admin_config_failure_survives_rollback_retry_restores_only_the_requested_options(): void
    {
        $this->configureAdminHost(false);
        $calls = [];
        app(HostDriverDispatcher::class)->register('normal', ['renew', 'changePackage'], function ($action) use (&$calls) {
            $calls[] = $action;
            $this->assertDatabaseHas('host_config_options', ['relid' => 42, 'optionid' => 13]);

            return count($calls) === 1 ? ['status' => 400, 'msg' => 'temporary rejection'] : ['status' => 200];
        });
        $result = (new Upgrade)->upgradeConfigAdmin(42, [11 => 13]);
        $this->assertSame(400, $result['status']);
        $task = DB::table('run_maping')->sole();
        $this->assertStringContainsString('temporary rejection', $task->description);
        $this->assertDatabaseHas('run_maping', ['active_type' => 6, 'status' => 0, 'from_type' => 300]);
        $this->assertDatabaseHas('host_config_options', ['relid' => 42, 'optionid' => 12]);
        DB::table('host')->where('id', 42)->update(['dcimid' => 71]);
        $this->assertSame(400, $this->retryAdminTask($task->id));
        DB::table('host')->where('id', 42)->update(['dcimid' => 70]);
        $this->assertSame(200, $this->retryAdminTask($task->id));
        $this->assertSame(400, $this->retryAdminTask($task->id));
        $this->assertSame(['changePackage', 'changePackage'], $calls);
        $this->assertDatabaseHas('run_maping', ['id' => $task->id, 'active_type' => 6, 'status' => 1]);
        $this->assertDatabaseHas('host_config_options', ['relid' => 42, 'optionid' => 13]);
        $this->assertDatabaseHas('host', ['id' => 42, 'amount' => 18, 'nextduedate' => 1800000000]);
    }

    public function test_admin_configuration_success_is_separate_from_a_paid_upgrade(): void
    {
        $this->configureAdminHost(false);
        $this->assertTrue((new RunMap)->saveMap(['host_id' => 42, 'paid_operation_id' => 74,
            'description' => 'paid', 'active_type_param' => [[], 1, 0]], 0, 300, 6));
        app(HostDriverDispatcher::class)->register('normal', ['changePackage'], static fn () => ['status' => 200]);
        $this->assertSame(200, (new Upgrade)->upgradeConfigAdmin(42, [11 => 13])['status']);
        $this->assertDatabaseCount('run_maping', 2);
        $this->assertDatabaseHas('run_maping', ['description' => 'paid', 'status' => 0]);
        $this->assertDatabaseHas('run_maping', ['active_type' => 6, 'status' => 1]);
    }

    public function test_admin_configuration_can_finish_a_paid_supplier_order_after_local_rollback(): void
    {
        $this->configureAdminHost(true);
        $calls = [];
        $this->mock(LegacyHttpClient::class)->shouldReceive('request')->andReturnUsing(function ($url, $payload) use (&$calls) {
            $path = basename($url);
            $calls[] = $path;
            $this->assertSame(0, DB::transactionLevel());
            $this->assertDatabaseHas('host_config_options', ['relid' => 42, 'optionid' => 12]);
            if ($path === 'upgrade_config_post') {
                $this->assertSame([61 => 63], $payload['configoption']);
            }

            return match ($path) {
                'upgrade_config_post' => ['status' => 200],
                'checkout_config_upgrade' => ['status' => 200, 'data' => ['orderid' => 75, 'invoiceid' => 76]],
                'apply_credit' => ['status' => 400, 'msg' => '余额不足'],
                'order_status' => ['status' => 200, 'data' => ['order_id' => 75, 'invoice_id' => 76, 'host_id' => 70, 'payment_state' => 'paid', 'state' => 'completed']],
            };
        });
        $this->assertSame(400, (new Upgrade)->upgradeConfigAdmin(42, [11 => 13])['status']);
        $task = DB::table('run_maping')->sole();
        $this->assertSame(400, (new Upgrade)->upgradeConfigAdmin(42, [11 => 13])['status']);
        $this->assertDatabaseCount('run_maping', 1);
        $this->assertSame(76, json_decode($task->active_type_param, true)['finance_upgrade']['invoice_id']);
        $this->assertSame(200, $this->retryAdminTask($task->id));
        $this->assertSame(['upgrade_config_post', 'checkout_config_upgrade', 'apply_credit', 'order_status'], $calls);
        $this->assertDatabaseHas('run_maping', ['active_type' => 6, 'status' => 1, 'from_type' => 400]);
        $this->assertDatabaseHas('host_config_options', ['relid' => 42, 'optionid' => 13]);
        $this->assertDatabaseHas('host', ['id' => 42, 'amount' => 18, 'nextduedate' => 1800000000]);
    }
}
