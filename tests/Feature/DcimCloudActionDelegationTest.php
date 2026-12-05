<?php

namespace Tests\Feature;

use App\Services\Logic\DcimCloud;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Tests\Support\ProductEditDatabase;
use Tests\TestCase;

final class DcimCloudActionDelegationTest extends TestCase
{
    use ProductEditDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->createProductEditTables(['host', 'products']);
        DB::table('products')->insert(['id' => 11, 'type' => 'dcimcloud', 'api_type' => 'normal']);
        DB::table('host')->insert(['id' => 51, 'uid' => 7, 'productid' => 11, 'serverid' => 61, 'dcimid' => 71]);
        $this->app->instance('request', Request::create('/cloud-snapshots', 'POST'));
    }

    public function test_snapshot_query_keeps_original_connection_and_transport_overrides_and_filters_supplier_storage_fields(): void
    {
        $cloud = new class extends DcimCloud {
            public array $calls = [];
            public function __construct() {}
            public function setUrl($serverid)
            {
                $this->calls[] = ['server', $serverid];
                $this->url = 'https://synthetic-cloud.invalid';
                $this->serverid = $serverid;
                $this->error = false;
            }
            public function curl($action = '', $data = [], $timeout = 30, $request = 'POST', $relogin = true)
            {
                $this->calls[] = [$action, $data, $timeout, $request, $relogin, $this->url, $this->serverid];
                return ['status' => 'success', 'data' => ['data' => [[
                    'id' => 81, 'name' => 'Original snapshot', 'disk_remarks' => 'private',
                    'diskid' => 91, 'real_file' => '/private/snapshot', 'size' => 100,
                ]]]];
            }
        };

        $this->assertSame(['status' => 200, 'msg' => '获取成功', 'data' => [[
            'id' => 81, 'name' => 'Original snapshot',
        ]]], $cloud->listSnapBackup(51));
        $this->assertSame([
            ['server', 61],
            ['/clouds/71/snapshots', ['page' => 1, 'per_page' => 9999], 30, 'GET', true, 'https://synthetic-cloud.invalid', 61],
        ], $cloud->calls);
        $this->assertSame(0, DB::transactionLevel());
    }

    public function test_custom_action_keeps_public_override_and_reads_admin_state_after_the_action(): void
    {
        $cloud = new class extends DcimCloud {
            public array $calls = [];
            public function __construct() {}
            public function exitRescue($id)
            {
                $this->calls[] = $id;
                $this->is_admin = true;
                $this->log_prefix_error = 'Original facade prefix: ';
                return ['status' => 400, 'msg' => 'Original override failure'];
            }
        };

        $this->assertSame(['status' => 400, 'msg' => 'Original facade prefix: Original override failure'],
            $cloud->execCustomButton(51, 'exit_rescue'));
        $this->assertSame([51], $cloud->calls);
        $this->assertTrue($cloud->is_admin);
    }

    public function test_flow_packet_failure_uses_the_facades_current_http_status_to_preserve_uncertain_delivery(): void
    {
        $cloud = new class extends DcimCloud {
            public function __construct() {}
            public function curl($action = '', $data = [], $timeout = 30, $request = 'POST', $relogin = true)
            {
                (new \ReflectionProperty(DcimCloud::class, 'lastHttpCode'))->setValue($this, 503);
                return ['status' => 'error', 'msg' => 'Temporary supplier failure'];
            }
        };
        $accepted = false;

        $this->assertSame(['status' => 'error', 'msg' => 'Temporary supplier failure', 'uncertain' => true],
            $cloud->buyFlowPacket(['dcimid' => 71, 'capacity' => 3], function () use (&$accepted): void {
                $accepted = true;
            }));
        $this->assertFalse($accepted);
        $this->assertSame(0, DB::transactionLevel());
    }
}
