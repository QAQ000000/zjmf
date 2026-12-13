<?php

namespace Tests\Feature;

use App\Services\Logic\Dcim;
use App\Services\Logic\DcimCloud;
use Firebase\JWT\JWT;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\ProductEditDatabase;
use Tests\TestCase;

class DcimClientReadRoutesTest extends TestCase
{
    use ProductEditDatabase;

    private const JWT_KEY = 'synthetic-dcim-read-route-test-signing-key';
    private const VNC_PASS = 'synthetic+VNC&password';
    private const HOST_PASS = 'synthetic-local-host-password';

    protected function setUp(): void
    {
        parent::setUp();
        $this->createProductEditTables([
            'activity_log', 'clients', 'configuration', 'contacts', 'customfields', 'customfieldsvalues',
            'dcim_servers', 'host', 'host_config_options', 'product_config_options', 'product_config_options_sub',
            'products', 'servers', 'user',
        ]);
        Schema::create('options', fn ($table) => $table->id());
        config(['zjmf.jwt_key' => self::JWT_KEY]);
        DB::table('configuration')->insert([
            ['setting' => 'cookie_clientarea_nmae', 'value' => 'dcim-read-route-cookie'],
            ['setting' => 'second_verify_action_home', 'value' => ''],
        ]);
        DB::table('clients')->insert([['id' => 7, 'status' => 1], ['id' => 8, 'status' => 1]]);
        DB::table('contacts')->insert([
            ['id' => 31, 'uid' => 7, 'status' => 1, 'permissions' => 'tickets'],
            ['id' => 32, 'uid' => 7, 'status' => 1, 'permissions' => 'products'],
            ['id' => 33, 'uid' => 7, 'status' => 1, 'permissions' => 'manageproducts'],
        ]);
        DB::table('products')->insert([
            ['id' => 11, 'type' => 'dcim', 'api_type' => 'normal', 'server_group' => 1, 'config_option1' => 'rent'],
            ['id' => 12, 'type' => 'dcimcloud', 'api_type' => 'normal', 'server_group' => 2, 'config_option1' => ''],
        ]);
        DB::table('host')->insert([
            ['id' => 51, 'uid' => 7, 'productid' => 11, 'serverid' => 1, 'dcimid' => 91],
            ['id' => 52, 'uid' => 7, 'productid' => 12, 'serverid' => 2, 'dcimid' => 92],
        ]);
        DB::table('host')->update([
            'domainstatus' => 'Active', 'regdate' => strtotime('2025-04-02'), 'password' => cmf_encrypt(self::HOST_PASS),
        ]);
        DB::table('servers')->insert([
            ['id' => 1, 'server_type' => 'dcim', 'hostname' => '127.0.0.1', 'port' => 1, 'secure' => 1],
            ['id' => 2, 'server_type' => 'dcimcloud', 'hostname' => '127.0.0.1', 'port' => 1, 'secure' => 1],
        ]);
        DB::table('dcim_servers')->insert(['serverid' => 1, 'auth' => '{"novnc":"on","traffic":"on"}', 'is_certifi' => '{}']);
        $this->withoutExceptionHandling();
    }

    public function test_generic_home_and_openapi_vnc_return_pass_while_dedicated_vnc_keeps_its_shape(): void
    {
        $dcim = $this->partialMock(Dcim::class);
        $reply = ['status' => 'success', 'msg' => '', 'house_id' => '5', 'token' => 'synthetic-token', 'pass' => self::VNC_PASS];
        $dcim->shouldReceive('post')->with('ipmiVnc', ['id' => 91, 'hostid' => 51])->twice()->andReturn($reply);
        $dcim->shouldReceive('post')->with('ipmiVncRestart', ['id' => 91, 'hostid' => 51])->once()->andReturn($reply);

        $this->asClient(33);
        $generic = [
            $this->postJson('/provision/default', ['id' => 51, 'func' => 'vnc']),
            $this->putJson('/openapi/hosts/51/module/vnc'),
        ];
        foreach ($generic as $result) {
            $result->assertOk()->assertJsonPath('status', 200)->assertJsonPath('data.pass', self::VNC_PASS);
            $url = $result->json('data.url');
            $this->assertSame('/dcim/novnc', parse_url($url, PHP_URL_PATH));
            parse_str(parse_url($url, PHP_URL_QUERY), $query);
            $this->assertSame(self::VNC_PASS, $query['password']);
            $this->assertSame(self::HOST_PASS, aesPasswordDecode($query['host_token']));
            $this->assertSame('wss://127.0.0.1:1/websockify_5?token=synthetic-token', base64_decode($query['url']));
        }
        $dedicated = $this->postJson('/dcim/novnc', ['id' => 51, 'restart' => 1])->assertOk()
            ->assertJsonPath('status', 200)->assertJsonPath('data.password', self::VNC_PASS)->assertJsonMissingPath('data.pass');
        $this->assertSame(self::HOST_PASS, aesPasswordDecode($dedicated->json('data.host_token')));
        $this->assertSame('wss://127.0.0.1:1/websockify_5?token=synthetic-token', base64_decode(urldecode($dedicated->json('data.url'))));
    }

    public function test_generic_and_dedicated_vnc_reject_a_read_only_contact_without_dispatch(): void
    {
        $this->withExceptionHandling();
        $this->partialMock(Dcim::class)->shouldNotReceive('post');
        $this->asClient(32);
        $this->postJson('/provision/default', ['id' => 51, 'func' => 'vnc'])->assertOk()->assertJsonPath('status', 403);
        $this->putJson('/openapi/hosts/51/module/vnc')->assertOk()->assertJsonPath('status', 403);
        $this->postJson('/dcim/novnc', ['id' => 51])->assertOk()->assertJsonPath('status', 403);
    }

    public function test_console_rechecks_owner_after_resolving_the_physical_endpoint(): void
    {
        $this->partialMock(Dcim::class)->shouldNotReceive('post');
        $transferred = false;
        DB::listen(function (QueryExecuted $query) use (&$transferred): void {
            $table = $query->connection->getQueryGrammar()->wrapTable('servers');
            if (!$transferred && str_starts_with($query->sql, 'select') && str_contains($query->sql, 'from '.$table)) {
                $transferred = true;
                DB::table('host')->where('id', 51)->update(['uid' => 8]);
            }
        });

        $this->asClient(33)->postJson('/dcim/novnc', ['id' => 51])->assertOk()->assertJsonPath('status', 400);
        $this->assertTrue($transferred);
    }

    public function test_generic_physical_console_honors_the_same_server_permission_as_the_dedicated_route(): void
    {
        DB::table('dcim_servers')->where('serverid', 1)->update(['auth' => '{"novnc":"off"}']);
        $this->partialMock(Dcim::class)->shouldNotReceive('post');
        $this->asClient(33);
        $this->postJson('/provision/default', ['id' => 51, 'func' => 'vnc'])->assertOk()->assertJsonPath('status', 406);
        $this->putJson('/openapi/hosts/51/module/vnc')->assertOk()->assertJsonPath('status', 406);
        $this->postJson('/dcim/novnc', ['id' => 51])->assertOk()->assertJsonPath('status', 403);
    }

    public function test_cloud_console_preserves_its_embedded_and_supplier_page_flags(): void
    {
        $this->partialMock(DcimCloud::class)->shouldReceive('curl')->with('/clouds/92/vnc')->twice()
            ->andReturn(
                ['status' => 'success', 'data' => ['vnc_url' => 'wss://supplier.example.invalid/vnc', 'vnc_pass' => self::VNC_PASS]],
                ['status' => 'success', 'data' => ['vnc_url_http' => 'http://supplier.example.invalid/vnc', 'vnc_url_https' => 'https://supplier.example.invalid/vnc']],
            );
        $this->asClient(33);
        $result = $this->postJson('/provision/default', ['id' => 52, 'func' => 'vnc'])->assertOk()
            ->assertJsonPath('status', 200)->assertJsonPath('data.zjmfcloud_out_vnc', false)->assertJsonPath('data.pass', self::VNC_PASS);
        parse_str(parse_url($result->json('data.url'), PHP_URL_QUERY), $query);
        $this->assertSame('wss://supplier.example.invalid/vnc', base64_decode($query['url']));
        $this->assertSame(self::VNC_PASS, $query['password']);
        $this->putJson('/openapi/hosts/52/module/vnc')->assertOk()->assertJsonPath('status', 200)
            ->assertJsonPath('data.zjmfcloud_out_vnc', true)->assertJsonPath('data.url', 'http://supplier.example.invalid/vnc');
    }

    public static function cloudCharts(): iterable
    {
        yield 'CPU' => ['cpu', 'kvm_info', [], ['2025-04-04 05:06:07', '42.129'], '%', 'area', ['CPU使用率(%)'], [42.13]];
        yield 'disk' => ['disk', 'disk_io', ['dev_name' => 'vda'], ['2025-04-04 05:06:07', '1024', 3072], 'KB/s', 'line', ['读取速度(KB/s)', '写入速度(KB/s)'], [1, 3]];
        yield 'memory' => ['memory', 'kvm_info', [], ['2025-04-04 05:06:07', 2, 2097152, 524288], 'MB', 'bar', ['总量(MB)', '已用(MB)'], [2, .5]];
        yield 'network' => ['flow', 'net_adapter', ['kvm_ifname' => '900.0'], ['2025-04-04 05:06:07', 1048576, 262144], 'Mbps', 'line', ['进(Mbps)', '出(Mbps)'], [1, .25]];
    }

    #[DataProvider('cloudCharts')]
    public function test_home_and_openapi_chart_routes_keep_labels_units_and_ignore_malformed_samples(
        string $type, string $remoteType, array $fields, array $sample, string $unit, string $style, array $labels, array $values,
    ): void {
        $cloud = $this->partialMock(DcimCloud::class);
        $cloud->shouldReceive('curl')->with('/clouds/92', [], 15, 'GET')->twice()
            ->andReturn(['status' => 'success', 'data' => ['node_id' => 8, 'kvmid' => 900]]);
        $start = strtotime('2025-04-03').'000';
        $end = strtotime('2025-04-05').'000';
        $cloud->shouldReceive('curl')->withArgs(fn ($path, $parameters, $timeout, $method) =>
            $path === '/statistics' && $parameters == $fields + ['type' => $remoteType, 'st' => $start, 'et' => $end, 'node_id' => 8, 'kvm' => 900]
                && $timeout === 30 && $method === 'GET')->twice()->andReturn(['status' => 'success', 'data' => [
                    ['2025-04-04 05:06:08', 'not-a-number', 'not-a-number'], 'invalid row', $sample,
                ]]);
        $this->asClient(32);
        foreach (['/provision/chart/52', '/openapi/hosts/52/module/charts'] as $path) {
            $response = $this->getJson($path.'?'.http_build_query(compact('type', 'start', 'end')))->assertOk()
                ->assertJsonPath('status', 200)->assertJsonPath('data.unit', $unit)->assertJsonPath('data.chart_type', $style)
                ->assertJsonPath('data.label', $labels);
            foreach ($values as $key => $value) {
                $response->assertJsonPath('data.list.'.$key, [['time' => $sample[0], 'value' => $value]]);
            }
        }
    }

    public function test_unknown_cloud_chart_and_contact_denial_do_not_call_the_supplier(): void
    {
        $this->partialMock(DcimCloud::class)->shouldNotReceive('curl');
        foreach (['/provision/chart/52', '/openapi/hosts/52/module/charts'] as $path) {
            $this->asClient(32)->getJson($path.'?type=unsupported')->assertOk()->assertJsonPath('status', 400);
        }
        $this->asClient(31)->getJson('/provision/chart/52?type=cpu')->assertOk()->assertJsonPath('status', 406);
        $this->asClient(31)->getJson('/openapi/hosts/52/module/charts?type=cpu')->assertOk()->assertJsonPath('status', 403);
    }

    public function test_cloud_chart_rechecks_owner_after_loading_the_instance(): void
    {
        $this->partialMock(DcimCloud::class)->shouldNotReceive('curl');
        $transferred = false;
        DB::listen(function (QueryExecuted $query) use (&$transferred): void {
            $table = $query->connection->getQueryGrammar()->wrapTable('host');
            if (!$transferred && str_starts_with($query->sql, 'select') && str_contains($query->sql, 'from '.$table)
                && in_array(52, $query->bindings, true)) {
                $transferred = true;
                DB::table('host')->where('id', 52)->update(['uid' => 8]);
            }
        });
        $this->asClient(32)->getJson('/openapi/hosts/52/module/charts?type=cpu')->assertOk()->assertJsonPath('status', 400);
        $this->assertTrue($transferred);
    }

    public function test_physical_traffic_rejects_end_before_start_including_registration_clamp(): void
    {
        $this->partialMock(Dcim::class)->shouldNotReceive('post');
        $this->asClient(32);
        foreach (['/dcim/traffic_usage', '/host/trafficusage'] as $path) {
            foreach ([['2025-04-04', '2025-04-03'], ['2025-03-02', '2025-04-01']] as [$start, $end]) {
                $this->getJson($path.'?'.http_build_query(['id' => 51, 'start' => $start, 'end' => $end]))
                    ->assertOk()->assertJsonPath('status', 400)->assertJsonPath('msg', '开始时间不能大于结束时间');
            }
        }
    }

    public function test_physical_traffic_graph_rejects_inverted_milliseconds_including_registration_clamp(): void
    {
        $this->partialMock(Dcim::class)->shouldNotReceive('post');
        $this->asClient(32);
        foreach ([['2025-04-04', '2025-04-03'], ['2025-03-02', '2025-04-01']] as [$start, $end]) {
            $this->postJson('/dcim/traffic', [
                'id' => 51, 'start_time' => strtotime($start).'000', 'end_time' => strtotime($end).'000',
            ])->assertOk()->assertJsonPath('status', 400)->assertJsonPath('msg', '开始时间不能晚于结束时间');
        }
    }

    public function test_physical_traffic_graph_preserves_the_json_body(): void
    {
        $start = strtotime('2025-04-03').'000';
        $end = strtotime('2025-04-05').'000';
        $this->partialMock(Dcim::class)->shouldReceive('post')->once()->with('traffic', [
            'id' => 91, 'hostid' => 51, 'reverse' => 1, 'start_time' => $start, 'end_time' => $end,
            'port_name' => 'eth0', 'switch_id' => 12, 'type' => '',
        ])->andReturn([
            'status' => 'success', 'y_unit' => 'Mbps',
            'in' => ['2025-04-04 05:06:07' => 3.456], 'out' => ['2025-04-04 05:06:07' => 2],
        ]);

        $this->asClient(32)->postJson('/dcim/traffic', [
            'id' => 51, 'start_time' => $start, 'end_time' => $end, 'port_name' => 'eth0', 'switch_id' => 12,
        ])->assertOk()->assertContent('{"status":200,"data":{"unit":"Mbps","traffic":[{"time":"2025-04-04 05:06:07","value":3.46,"type":"in"},{"time":"2025-04-04 05:06:07","value":2,"type":"out"}]}}');
    }

    private function asClient(int $contact): self
    {
        $token = JWT::encode([
            'userinfo' => ['id' => 7, 'username' => 'fixture-client', 'contactid' => $contact, 'is_api' => 1],
            'exp' => time() + 60,
        ], self::JWT_KEY, 'HS256');
        Cache::put('client_user_login_token_'.$token, 7, 600);

        return $this->withHeader('Authorization', 'Bearer '.$token);
    }
}
