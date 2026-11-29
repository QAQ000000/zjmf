<?php

namespace Tests\Feature;

use App\Http\LegacyRequest;
use App\Services\Http\LegacyHttpClient;
use App\Services\Logic\Host;
use App\Services\PluginManager;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\ProductEditDatabase;
use Tests\TestCase;

class ZjmfHostCreateWorkflowTest extends TestCase
{
    use ProductEditDatabase;

    private array $events = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->createProductEditTables([
            'activity_log', 'admin_log', 'clients', 'configuration', 'customfields', 'customfieldsvalues', 'host',
            'host_config_options', 'product_config_options', 'product_config_options_sub', 'products', 'servers',
            'user', 'zjmf_finance_api', 'zjmf_pushhost',
        ]);
        Schema::create('options', fn (Blueprint $table) => $table->id());
        DB::table('configuration')->insert(['setting' => 'cookie_clientarea_nmae', 'value' => 'upstream-create-fixture']);
        DB::table('clients')->insert(['id' => 7, 'status' => 1, 'email' => 'customer@example.invalid']);
        DB::table('products')->insert([
            'id' => 3, 'type' => 'other', 'api_type' => 'zjmf_api', 'zjmf_api_id' => 5, 'upstream_pid' => 31,
        ]);
        DB::table('host')->insert([
            'id' => 42, 'uid' => 7, 'productid' => 3, 'domainstatus' => 'Pending', 'dcimid' => 0,
            'billingcycle' => 'monthly', 'domain' => 'fixture-host.example.invalid',
            'stream_info' => '{"token":"fixture-token","retained":true}',
        ]);
        DB::table('zjmf_finance_api')->insert([
            'id' => 5, 'hostname' => 'https://supplier.example.invalid', 'username' => 'fixture',
            'password' => aesPasswordEncode('fixture'),
        ]);
        (require database_path('migrations/2026_11_28_000005_add_upstream_binding_to_host.php'))->up();
        Cache::put('zjmf_finance_jwt_5', 'fixture-provider-token');
        $request = LegacyRequest::createFrom(Request::create('https://customer.example.invalid/'));
        $request->attributes->set('uid', 7);
        $this->app->instance('request', $request);
        $this->mock(PluginManager::class)->shouldReceive('hook')->andReturnUsing(function ($name, $payload): array {
            if (in_array($name, ['before_module_create', 'after_module_create', 'after_module_create_failed'], true)) {
                $this->events[] = $name;
                $this->assertSame(42, $payload['params']['hostid']);
            }

            return [];
        });
    }

    public function test_already_active_reply_recovers_the_host_and_runs_the_success_hook(): void
    {
        $this->mockUpstream([
            '/user_info' => ['status' => 200],
            '/cart/clear' => ['status' => '400', 'msg' => '该订单已开通,请勿重新开通', 'hostid' => '69', 'domainstatus' => 'Active'],
        ]);

        $this->assertSame(200, (new Host())->createFinal(42)['status']);
        $this->assertSame(['before_module_create', '/user_info', '/cart/clear', 'after_module_create'], $this->events);
        $this->assertDatabaseHas('host', ['id' => 42, 'dcimid' => 69, 'domainstatus' => 'Active', 'binding_zjmf_api_id' => 5]);
        $this->assertDatabaseEmpty('activity_log');
    }

    public function test_existing_unpaid_cart_records_its_host_before_using_credit(): void
    {
        $this->mockUpstream([
            '/user_info' => ['status' => 200],
            '/cart/clear' => ['status' => 200, 'hostid' => '69', 'invoiceid' => '73'],
            '/apply_credit' => function (array $data): array {
                $this->assertSame(73, (int) $data['invoiceid']);
                $this->assertSame(1, $data['enough']);
                $this->assertDatabaseHas('host', ['id' => 42, 'dcimid' => 69, 'domainstatus' => 'Pending']);

                return ['status' => '1001', 'msg' => '支付完成', 'data' => ['hostid' => [69]]];
            },
        ]);

        $this->assertSame(['status' => 200, 'msg' => '支付完成'], (new Host())->createFinal(42));
        $this->assertSame(['before_module_create', '/user_info', '/cart/clear', '/apply_credit', 'after_module_create'], $this->events);
        $this->assertDatabaseHas('host', ['id' => 42, 'dcimid' => 69, 'domainstatus' => 'Pending']);
    }

    public function test_new_cart_uses_the_saved_token_and_preserves_the_credit_limit_fallback(): void
    {
        DB::table('zjmf_finance_api')->where('id', 5)->update(['is_resource' => 1]);
        config(['zjmf.resource_pool_url' => DB::table('zjmf_finance_api')->where('id', 5)->value('hostname')]);
        DB::table('host')->where('id', 42)->update(['stream_info' => '{"retained":true}']);
        DB::table('product_config_options')->insert(['id' => 1, 'option_type' => 4, 'upstream_id' => 10]);
        DB::table('product_config_options_sub')->insert(['id' => 2, 'config_id' => 1, 'upstream_id' => 20]);
        DB::table('host_config_options')->insert(['relid' => 42, 'configid' => 1, 'optionid' => 2, 'qty' => 3]);
        DB::table('customfields')->insert(['id' => 1, 'type' => 'product', 'relid' => 3, 'fieldname' => 'fixture', 'upstream_id' => 30]);
        DB::table('customfieldsvalues')->insert(['fieldid' => 1, 'relid' => 42, 'value' => 'mapped']);
        $this->mockUpstream([
            '/user_info' => ['status' => 200, 'user' => ['currency' => 7]],
            '/cart/clear' => function (array $data): array {
                $stream = json_decode(DB::table('host')->where('id', 42)->value('stream_info'), true, flags: JSON_THROW_ON_ERROR);
                $this->assertTrue($stream['retained']);
                $this->assertSame(32, strlen($stream['token']));
                $this->assertSame($stream['token'], $data['downstream_token']);

                return ['status' => 200];
            },
            '/cart/add_to_shop' => function (array $data): array {
                $this->assertSame(31, $data['pid']);
                $this->assertSame(7, $data['currencyid']);
                $this->assertSame([10 => 3], $data['configoption']);
                $this->assertSame([30 => 'mapped'], $data['customfield']);

                return ['status' => 200];
            },
            '/cart/settle' => function (array $data): array {
                $this->assertSame(1, $data['agent_client']);
                $this->assertSame([10 => 3], $data['cart_data']['configoptions']);
                $this->assertArrayNotHasKey('configoption', $data['cart_data']);

                return ['status' => 200, 'data' => ['invoiceid' => 73, 'hostid' => [69]]];
            },
            '/apply_credit' => function (array $data): array {
                $this->assertSame(73, $data['invoiceid']);
                $this->assertSame(0, $data['enough']);
                $this->assertDatabaseHas('host', ['id' => 42, 'dcimid' => 69, 'domainstatus' => 'Pending']);

                return ['status' => 200, 'msg' => '余额不足'];
            },
            '/apply_credit_limit' => function (array $data): array {
                $this->assertSame(73, $data['invoiceid']);
                $this->assertSame(1, $data['use_credit_limit']);

                return ['status' => 1001, 'msg' => '授信支付完成', 'data' => ['hostid' => [69]]];
            },
        ]);

        $this->assertSame(['status' => 200, 'msg' => '授信支付完成'], (new Host())->createFinal(42));
        $this->assertSame([
            'before_module_create', '/user_info', '/cart/clear', '/cart/add_to_shop', '/cart/settle', '/apply_credit',
            '/apply_credit_limit', 'after_module_create',
        ], $this->events);
        $this->assertDatabaseHas('host', ['id' => 42, 'dcimid' => 69, 'domainstatus' => 'Pending']);
    }

    public function test_paid_settlement_records_the_host_without_making_another_payment(): void
    {
        $this->mockUpstream([
            '/user_info' => ['status' => 200, 'user' => ['currency' => 7]],
            '/cart/clear' => ['status' => 200],
            '/cart/add_to_shop' => ['status' => 200],
            '/cart/settle' => function (array $data): array {
                $this->assertSame([], $data['cart_data']['configoptions']);

                return ['status' => '1001', 'msg' => '结算完成', 'data' => ['hostid' => ['69']]];
            },
        ]);

        $this->assertSame(['status' => 200, 'msg' => '结算完成'], (new Host())->createFinal(42));
        $this->assertSame([
            'before_module_create', '/user_info', '/cart/clear', '/cart/add_to_shop', '/cart/settle', 'after_module_create',
        ], $this->events);
        $this->assertDatabaseHas('host', ['id' => 42, 'dcimid' => 69, 'domainstatus' => 'Pending']);
    }

    public function test_settlement_recovers_an_already_active_host_without_making_a_payment(): void
    {
        $this->mockUpstream([
            '/user_info' => ['status' => 200, 'user' => ['currency' => 7]],
            '/cart/clear' => ['status' => 200],
            '/cart/add_to_shop' => ['status' => 200],
            '/cart/settle' => ['status' => '400', 'hostid' => '69', 'domainstatus' => 'Active'],
        ]);

        $this->assertSame(200, (new Host())->createFinal(42)['status']);
        $this->assertSame([
            'before_module_create', '/user_info', '/cart/clear', '/cart/add_to_shop', '/cart/settle', 'after_module_create',
        ], $this->events);
        $this->assertDatabaseHas('host', ['id' => 42, 'dcimid' => 69, 'domainstatus' => 'Active', 'binding_zjmf_api_id' => 5]);
        $this->assertDatabaseEmpty('activity_log');
    }

    public function test_recovery_does_not_replace_an_instance_rebound_during_the_request(): void
    {
        $this->mockUpstream([
            '/user_info' => ['status' => 200],
            '/cart/clear' => function (): array {
                DB::table('host')->where('id', 42)->update(['dcimid' => 70, 'domainstatus' => 'Suspended']);

                return ['status' => 400, 'hostid' => 69, 'domainstatus' => 'Active'];
            },
        ]);

        $this->assertSame(['status' => 406, 'msg' => '实例绑定或状态已变更'], (new Host())->createFinal(42));
        $this->assertSame(['before_module_create', '/user_info', '/cart/clear', 'after_module_create_failed'], $this->events);
        $this->assertDatabaseHas('host', ['id' => 42, 'dcimid' => 70, 'domainstatus' => 'Suspended']);
    }

    #[DataProvider('invalidReplies')]
    public function test_invalid_upstream_reply_stops_before_the_next_cart_step(string $stage, mixed $reply): void
    {
        $steps = [];
        foreach ([
            '/user_info' => ['status' => 200, 'user' => ['currency' => 7]],
            '/cart/clear' => ['status' => 200],
            '/cart/add_to_shop' => ['status' => 200],
            '/cart/settle' => ['status' => 200, 'data' => ['invoiceid' => 73]],
        ] as $path => $success) {
            $steps[$path] = $path === $stage ? $reply : $success;
            if ($path === $stage) {
                break;
            }
        }
        $this->mockUpstream($steps);

        $result = (new Host())->createFinal(42);

        $this->assertSame(406, $result['status']);
        $this->assertStringStartsWith('上游：', $result['msg']);
        $this->assertSame(['before_module_create', ...array_keys($steps), 'after_module_create_failed'], $this->events);
        $this->assertDatabaseHas('host', ['id' => 42, 'dcimid' => 0, 'domainstatus' => 'Pending']);
        $this->assertDatabaseEmpty('zjmf_pushhost');
    }

    public static function invalidReplies(): array
    {
        return [
            'clear returned null' => ['/cart/clear', null],
            'clear rejected the request' => ['/cart/clear', ['status' => 406, 'msg' => '上游业务拒绝']],
            'clear returned a host without an invoice' => ['/cart/clear', ['status' => 200, 'hostid' => 69]],
            'add returned a scalar' => ['/cart/add_to_shop', 'invalid'],
            'paid settle omitted its host' => ['/cart/settle', ['status' => 1001, 'data' => null]],
            'unpaid settle omitted its invoice' => ['/cart/settle', ['status' => 200, 'data' => ['hostid' => [69]]]],
        ];
    }

    private function mockUpstream(array $steps): void
    {
        $this->mock(LegacyHttpClient::class)->shouldReceive('request')->times(count($steps))->andReturnUsing(
            function (string $url, array $data, int $timeout, string $method, array $headers) use (&$steps): mixed {
                $path = array_key_first($steps);
                $this->assertSame('https://supplier.example.invalid/'.$path, $url);
                $this->assertContains('Authorization: Bearer fixture-provider-token', $headers);
                $this->assertSame($path === '/user_info' ? 'GET' : 'POST', $method);
                if ($path !== '/user_info') {
                    $this->assertSame(42, $data['downstream_id']);
                    $this->assertSame('https://customer.example.invalid', $data['downstream_url']);
                }
                $this->events[] = $path;
                $reply = array_shift($steps);

                return $reply instanceof \Closure ? $reply($data) : $reply;
            }
        );
    }
}
