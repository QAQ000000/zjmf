<?php

namespace Tests\Feature;

use App\Http\Controllers\Home\DcimController;
use App\Services\Logic\Dcim;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class DcimVncHostPasswordTokenTest extends TestCase
{
    private const HOST_PASSWORD = 'Synthetic-host-\'"\\&+-password';
    private const VNC_PASSWORD = 'Synthetic-VNC-session-password';

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertSame('sqlite', config('database.default'));
        $this->assertSame(':memory:', config('database.connections.sqlite.database'));
        $this->assertSame('array', config('cache.default'));
        $this->assertSame('array', config('session.driver'));
        config(['database.admin_application' => 'admin']);

        Schema::create('host', function (Blueprint $table): void {
            $table->integer('id')->primary();
            $table->integer('productid');
            $table->integer('serverid');
            $table->integer('dcimid');
            $table->integer('uid');
            $table->integer('regdate');
            $table->string('domainstatus');
            $table->text('password');
        });
        Schema::create('products', function (Blueprint $table): void {
            $table->integer('id')->primary();
            $table->string('type');
            $table->string('config_option1');
            $table->string('api_type');
            $table->integer('zjmf_api_id');
        });
        DB::table('products')->insert([
            'id' => 3, 'type' => 'dcim', 'config_option1' => 'rent',
            'api_type' => '', 'zjmf_api_id' => 0,
        ]);
        DB::table('host')->insert([
            'id' => 71, 'productid' => 3, 'serverid' => 5, 'dcimid' => 97,
            'uid' => 7, 'regdate' => 1, 'domainstatus' => 'Active',
            'password' => cmf_encrypt(self::HOST_PASSWORD),
        ]);
        Schema::create('dcim_servers', fn (Blueprint $table) => $table->integer('serverid'));
    }

    public static function callers(): array
    {
        return ['client console' => [false], 'admin console' => [true]];
    }

    #[DataProvider('callers')]
    public function test_direct_console_response_contains_only_a_ticket(bool $admin): void
    {
        request()->attributes->set($admin ? 'admin_id' : 'uid', $admin ? 1 : 7);
        $service = $this->service($admin);

        $result = $service->novnc(71);

        $this->assertSame(200, $result['status']);
        $this->assertSame(['url'], array_keys($result['data']));
        $this->assertSame($admin ? '/admin/dcim/novnc' : '/dcim/novnc', parse_url($result['data']['url'], PHP_URL_PATH));
        $this->assertMatchesRegularExpression('/^tmp_token=[a-f0-9]{64}$/D', parse_url($result['data']['url'], PHP_URL_QUERY));
        $this->assertSame([['server' => 5], ['action' => 'ipmiVnc', 'data' => ['id' => 97, 'hostid' => 71]]], $service->calls);
    }

    #[DataProvider('callers')]
    public function test_rejected_console_request_does_not_return_a_password_token(bool $admin): void
    {
        $service = $this->service($admin);
        $service->response = ['status' => 'error', 'msg' => 'Synthetic upstream rejection'];

        $result = $service->novnc(71);

        $this->assertSame(400, $result['status']);
        $this->assertArrayNotHasKey('host_token', $result);
        $this->assertArrayNotHasKey('host_token', $result['data'] ?? []);
        $this->assertStringNotContainsString(self::HOST_PASSWORD, json_encode($result));
    }

    #[DataProvider('callers')]
    public function test_driver_passes_structured_vnc_data_to_the_dispatcher_without_a_host_password(bool $admin): void
    {
        $service = $this->service($admin);

        $result = $service->novnc(71, false, true);

        $this->assertSame(200, $result['status']);
        $this->assertSame(['vnc_url' => 'wss://synthetic.example.invalid/websockify_house?token=synthetic%2Btoken%26%3D',
            'vnc_pass' => self::VNC_PASSWORD], $result['data']);
    }

    public function test_ticket_expires_and_follows_the_original_host_binding(): void
    {
        request()->attributes->set('uid', 7);
        $service = $this->service(false);
        $ticket = $service->novnc(71)['data']['url'];
        parse_str(parse_url($ticket, PHP_URL_QUERY), $query);
        request()->query->replace($query);
        DB::table('host')->where('id', 71)->update(['uid' => 8]);
        $this->assertSame(403, \App\Services\Logic\VncTicket::page(false)->getStatusCode());
        DB::table('host')->where('id', 71)->update(['uid' => 7, 'dcimid' => 99]);
        $this->assertSame(403, \App\Services\Logic\VncTicket::page(false)->getStatusCode());
        DB::table('host')->where('id', 71)->update(['dcimid' => 97]);
        $this->travel(121)->seconds();
        $this->assertSame(403, \App\Services\Logic\VncTicket::page(false)->getStatusCode());
    }

    public function test_client_request_cannot_obtain_another_owners_console_or_host_token_by_posting_their_uid(): void
    {
        $request = Request::create('/dcim/novnc', 'POST', ['id' => 71, 'uid' => 7]);
        $request->attributes->set('uid', 8);
        $this->app->instance('request', $request);
        $controller = (new \ReflectionClass(DcimController::class))->newInstanceWithoutConstructor();

        $result = $controller->novnc(new \think\Request($request))->getData(true);

        $this->assertSame(400, $result['status']);
        $this->assertArrayNotHasKey('host_token', $result['data'] ?? []);
        $this->assertArrayNotHasKey('url', $result['data'] ?? []);
        $this->assertStringNotContainsString(self::HOST_PASSWORD, json_encode($result));
    }

    public function test_manual_resource_rejects_incomplete_connection_data_and_preserves_special_characters(): void
    {
        $reply = ['status' => 'success', 'data' => ['host' => 'fixture.invalid', 'ssl' => true,
            'house' => '42', 'token' => 'a+b&c', 'pass' => 'vnc+&=#']];
        $data = \App\Services\Logic\DcimConsole::manualConnection($reply)['data'];
        $this->assertSame('wss://fixture.invalid/websockify_42?token=a%2Bb%26c', $data['vnc_url']);
        $this->assertSame('vnc+&=#', $data['vnc_pass']);
        unset($reply['data']['host']);
        $this->assertSame(400, \App\Services\Logic\DcimConsole::manualConnection($reply)['status']);
    }

    public function test_more_is_only_honored_for_authenticated_api_callers(): void
    {
        request()->attributes->set('uid', 7);
        request()->query->replace(['more' => 1, 'is_api' => 1]);
        $service = $this->service(false);
        $this->assertSame(['url'], array_keys($service->novnc(71)['data']));
        request()->attributes->set('is_api', 1);
        $result = $service->novnc(71);
        $this->assertSame(['vnc_url', 'vnc_pass'], array_keys($result['data']));
        $this->assertSame(self::VNC_PASSWORD, $result['data']['vnc_pass']);
    }

    private function service(bool $admin): Dcim
    {
        $service = new class extends Dcim {
            public array $calls = [];
            public array $response = [];

            public function setUrl($serverid)
            {
                $this->calls[] = ['server' => $serverid];
                $this->url = 'https://synthetic.example.invalid';
                $this->error = false;
            }

            public function post($action, $data = [], $timeout = 30)
            {
                if ($action !== 'ipmiVnc') {
                    throw new \LogicException('Unexpected synthetic console action');
                }
                $this->calls[] = ['action' => $action, 'data' => $data];
                return $this->response;
            }
        };
        $service->response = [
            'status' => 'success', 'msg' => 'Synthetic console ready', 'house_id' => 'house',
            'token' => 'synthetic+token&=', 'pass' => self::VNC_PASSWORD,
        ];
        $service->is_admin = $admin;
        return $service;
    }
}
