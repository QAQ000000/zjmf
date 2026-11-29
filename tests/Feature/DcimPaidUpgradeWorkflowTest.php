<?php

namespace Tests\Feature;

use App\Services\Logic\DcimCloud;
use App\Services\Logic\RunMap;
use App\Services\Logic\Upgrade;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Tests\Support\ProductEditDatabase;
use Tests\TestCase;

class DcimPaidUpgradeWorkflowTest extends TestCase
{
    use ProductEditDatabase;

    private array $requests = [];
    private int $cpu = 1;
    private int $ipv6 = 1;

    protected function setUp(): void
    {
        parent::setUp();
        $this->createProductEditTables([
            'activity_log', 'clients', 'configuration', 'customfields', 'customfieldsvalues',
            'dcim_servers', 'host', 'host_config_options', 'orders', 'products',
            'product_config_options', 'product_config_options_sub', 'run_maping', 'servers', 'upgrades',
            'user_product_bates', 'user_products',
        ]);
        DB::table('clients')->insert(['id' => 7, 'username' => 'Fixture']);
        DB::table('products')->insert([
            'id' => 11, 'api_type' => 'normal', 'type' => 'dcimcloud', 'server_group' => 6,
            'config_options_upgrade' => 1, 'pay_type' => '{"pay_type":"recurring"}',
        ]);
        DB::table('servers')->insert(['id' => 6, 'server_type' => 'dcimcloud', 'hostname' => 'cloud.example.invalid']);
        DB::table('host')->insert(['id' => 51, 'uid' => 7, 'productid' => 11, 'serverid' => 6, 'dcimid' => 71, 'domainstatus' => 'Active', 'dedicatedip' => '']);
        DB::table('orders')->insert(['id' => 61, 'uid' => 7]);
        DB::table('upgrades')->insert([
            'id' => 81, 'uid' => 7, 'relid' => 51, 'order_id' => 61, 'type' => 'configoptions',
            'original_value' => '91=>94', 'new_value' => '95', 'recurring_change' => 3.25, 'status' => 'Pending',
        ]);
        DB::table('product_config_options')->insert([
            ['id' => 91, 'option_type' => 1, 'option_name' => 'cpu|CPU', 'upgrade' => 1],
            ['id' => 92, 'option_type' => 1, 'option_name' => 'ipv6_num|IPv6', 'upgrade' => 1],
        ]);
        DB::table('product_config_options_sub')->insert([
            ['id' => 94, 'config_id' => 91, 'option_name' => '1|1 core'],
            ['id' => 95, 'config_id' => 91, 'option_name' => '4|4 cores'],
            ['id' => 96, 'config_id' => 92, 'option_name' => '2|Two IPv6 addresses'],
        ]);
        DB::table('host_config_options')->insert([
            ['relid' => 51, 'configid' => 91, 'optionid' => 94],
            ['relid' => 51, 'configid' => 92, 'optionid' => 96],
        ]);
    }

    public function test_paid_cloud_upgrade_resumes_a_rejected_ipv6_step_and_keeps_the_core_acknowledgment(): void
    {
        $ipv6Attempts = 0;
        $this->remote(function (string $path) use (&$ipv6Attempts): ?array {
            if ($path !== '/clouds/71/ipv6') {
                return null;
            }
            if (++$ipv6Attempts === 1) {
                return ['status' => 'error', 'http_code' => 400, 'msg' => 'Fixture IPv6 rejection'];
            }
            $this->ipv6 = 2;

            return ['status' => 'success'];
        });

        $upgrade = new Upgrade();
        $this->assertFalse($upgrade->doUpgrade(81));
        $this->assertDatabaseHas('upgrades', ['id' => 81, 'status' => 'Pending', 'paid' => 'Y']);
        $this->assertSame(200, $upgrade->completePaidUpgrade(81, 51, true)['status']);
        $this->assertSame(200, $upgrade->completePaidUpgrade(81, 51, true)['status']);

        $this->assertSame(['/clouds/71', '/clouds/71/ipv6', '/clouds/71/ipv6'], $this->writes());
        $this->assertDatabaseHas('host', ['id' => 51, 'amount' => 3.25, 'dedicatedip' => '192.0.2.40']);
        $this->assertDatabaseHas('upgrades', ['id' => 81, 'status' => 'Completed']);
        $this->assertDatabaseCount('run_maping', 1);
    }

    public function test_paid_cloud_upgrade_retries_malformed_detail_with_reads_only(): void
    {
        $brokenDetail = true;
        $this->remote(function (string $path, string $method) use (&$brokenDetail): ?array {
            if ($brokenDetail && $this->ipv6 === 2 && $path === '/clouds/71' && $method === 'GET') {
                return $this->details(['ipv6' => 'invalid']);
            }

            return null;
        });

        $upgrade = new Upgrade();
        $this->assertFalse($upgrade->doUpgrade(81));
        $this->assertDatabaseHas('upgrades', ['id' => 81, 'status' => 'Pending', 'paid' => 'Y']);
        $this->assertDatabaseHas('host', ['id' => 51, 'dedicatedip' => '']);
        $this->assertSame(['/clouds/71', '/clouds/71/ipv6'], $this->writes());

        $brokenDetail = false;
        $this->assertSame(200, $upgrade->completePaidUpgrade(81, 51)['status']);
        $this->assertSame(['/clouds/71', '/clouds/71/ipv6'], $this->writes());
        $this->assertDatabaseHas('upgrades', ['id' => 81, 'status' => 'Completed']);
    }

    public function test_paid_cloud_upgrade_keeps_an_uncertain_write_for_reconciliation(): void
    {
        $this->remote(static fn (string $path, string $method): ?array => $path === '/clouds/71' && $method === 'PUT'
            ? ['status' => 'error', 'http_code' => 504, 'msg' => 'Fixture upstream timeout'] : null);

        $upgrade = new Upgrade();
        $this->assertFalse($upgrade->doUpgrade(81));
        $this->assertNotSame(200, $upgrade->completePaidUpgrade(81, 51, true)['status']);
        $this->assertSame(['/clouds/71'], $this->writes());
        $this->assertDatabaseHas('upgrades', ['id' => 81, 'status' => 'Pending', 'paid' => 'Y']);
    }

    public function test_paid_cloud_upgrade_does_not_write_details_after_the_server_changes_in_flight(): void
    {
        $this->remote(function (string $path, string $method): ?array {
            if ($this->ipv6 === 2 && $path === '/clouds/71' && $method === 'GET') {
                DB::table('host')->where('id', 51)->update(['serverid' => 9]);
            }

            return null;
        });

        $upgrade = new Upgrade();
        $this->assertFalse($upgrade->doUpgrade(81));
        $this->assertNotSame(200, $upgrade->completePaidUpgrade(81, 51)['status']);
        $this->assertSame(['/clouds/71', '/clouds/71/ipv6'], $this->writes());
        $this->assertDatabaseHas('host', ['id' => 51, 'serverid' => 9, 'dedicatedip' => '']);
        $this->assertDatabaseHas('upgrades', ['id' => 81, 'status' => 'Pending']);
    }

    public function test_paid_cloud_upgrade_holds_if_the_target_option_is_changed_before_retry(): void
    {
        $this->remote(static fn (string $path): ?array => $path === '/clouds/71/ipv6'
            ? ['status' => 'error', 'http_code' => 400, 'msg' => 'Fixture IPv6 rejection'] : null);
        $upgrade = new Upgrade();
        $this->assertFalse($upgrade->doUpgrade(81));
        DB::table('product_config_options_sub')->where('id', 96)->update(['option_name' => '3|Three IPv6 addresses']);

        $this->assertSame(409, $upgrade->completePaidUpgrade(81, 51)['status']);
        $this->assertSame(['/clouds/71', '/clouds/71/ipv6'], $this->writes());
        $this->assertDatabaseHas('upgrades', ['id' => 81, 'status' => 'Pending']);
    }

    public function test_legacy_paid_dcim_record_without_step_history_requires_reconciliation(): void
    {
        DB::table('upgrades')->where('id', 81)->update(['paid' => 'Y']);
        (new RunMap())->saveMap([
            'host_id' => 51, 'paid_operation_id' => 81, 'active_type_param' => [[], 1, 0],
            'description' => 'Fixture historical pending upgrade',
        ], 0, 300, 6);
        $this->partialMock(DcimCloud::class)->shouldNotReceive('curl');

        $result = (new Upgrade())->completePaidUpgrade(81, 51, true);
        $this->assertSame(400, $result['status']);
        $this->assertStringContainsString('历史 DCIM', $result['msg']);
        $this->assertDatabaseHas('upgrades', ['id' => 81, 'status' => 'Pending']);
    }

    private function remote(\Closure $override): void
    {
        $this->partialMock(DcimCloud::class)->shouldReceive('curl')->andReturnUsing(function (
            string $path, array $data = [], int $timeout = 30, string $method = 'POST',
        ) use ($override): array {
            $this->requests[] = [$method, $path];
            if (($response = $override($path, $method)) !== null) {
                return $response;
            }
            if ($path === '/clouds/71' && $method === 'GET') {
                return $this->details();
            }
            if ($path === '/clouds/71' && $method === 'PUT') {
                $this->cpu = (int) $data['cpu'];

                return ['status' => 'success'];
            }
            if ($path === '/clouds/71/ipv6' && $method === 'PUT') {
                $this->ipv6 = (int) $data['num'];

                return ['status' => 'success'];
            }
            if (in_array($path, ['/clouds/71/bw', '/clouds/71/status'], true)) {
                return ['status' => 'success', 'data' => ['status' => 'off']];
            }
            throw new RuntimeException('Unexpected fixture request '.$method.' '.$path);
        });
    }

    private function details(array $overrides = []): array
    {
        return ['status' => 'success', 'data' => $overrides + [
            'status' => 'off', 'cpu' => $this->cpu, 'ipv6_num' => $this->ipv6, 'network_type' => 'normal',
            'mainip' => '192.0.2.40', 'ip' => [], 'ipv6' => [], 'disk' => [],
            'traffic_quota' => 100, 'tmp_traffic' => 0, 'client_show_ip_remark' => 0,
        ]];
    }

    private function writes(): array
    {
        return array_values(array_column(array_filter($this->requests, fn (array $request) => $request[0] !== 'GET'), 1));
    }
}
