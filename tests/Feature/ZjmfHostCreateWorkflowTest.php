<?php

namespace Tests\Feature;

use App\Http\Controllers\Admin\RunMapController;
use App\Http\LegacyRequest;
use App\Services\Http\LegacyHttpClient;
use App\Services\Logic\ClientNotifications;
use App\Services\Logic\Email;
use App\Services\Logic\Host;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\FinancePurchaseCases;
use Tests\Support\ProductEditDatabase;
use Tests\TestCase;

class ZjmfHostCreateWorkflowTest extends TestCase
{
    use FinancePurchaseCases;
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
        (require database_path('migrations/2026_12_30_000001_create_finance_host_purchases.php'))->up();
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
    }

    public function test_already_active_reply_recovers_the_host_without_another_payment(): void
    {
        $this->mockUpstream([
            '/user_info' => ['status' => 200],
            '/cart/clear' => ['status' => '400', 'msg' => '该订单已开通,请勿重新开通', 'hostid' => '69', 'domainstatus' => 'Active'],
        ]);

        $this->assertSame(200, (new Host())->createFinal(42)['status']);
        $this->assertSame(['/user_info', '/cart/clear', ], $this->events);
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

                return ['status' => '1001', 'msg' => '支付完成', 'data' => ['hostid' => [69], 'invoiceid' => '73', 'paid' => '1']];
            },
        ]);

        $this->assertSame(['status' => 200, 'msg' => '支付完成'], (new Host())->createFinal(42));
        $this->assertSame(['/user_info', '/cart/clear', '/apply_credit', ], $this->events);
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

                return ['status' => 1001, 'msg' => '授信支付完成', 'data' => ['hostid' => [69], 'invoiceid' => 73, 'PayStatus' => 'Paid']];
            },
        ]);

        $this->assertSame(['status' => 200, 'msg' => '授信支付完成'], (new Host())->createFinal(42));
        $this->assertSame([
            '/user_info', '/cart/clear', '/cart/add_to_shop', '/cart/settle', '/apply_credit',
            '/apply_credit_limit', ], $this->events);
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
            '/user_info', '/cart/clear', '/cart/add_to_shop', '/cart/settle', ], $this->events);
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
            '/user_info', '/cart/clear', '/cart/add_to_shop', '/cart/settle', ], $this->events);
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
        $this->assertSame(['/user_info', '/cart/clear', ], $this->events);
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
        $this->assertSame([...array_keys($steps), ], $this->events);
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

    public function test_checkout_failure_requires_manual_retry_and_reuses_supplier_instance(): void
    {
        $this->createProductEditTables(['run_maping', 'orders', 'server_groups']);
        DB::table('orders')->insert(['id' => 81, 'uid' => 7, 'status' => 'Pending']);
        DB::table('host')->where('id', 42)->update(['orderid' => 81, 'regdate' => time(), 'nextduedate' => 1900000000]);
        $payload = app(\App\Services\Logic\CheckoutHostCreation::class)->prepare(42, 81, '');
        $this->mock(ClientNotifications::class)->shouldReceive('smsRecipient')->once()->andReturn(false);
        $this->mockUpstream([
            '/user_info#first' => ['status' => 200],
            '/cart/clear#first' => ['status' => 200, 'hostid' => 69, 'invoiceid' => 73],
            '/apply_credit' => ['status' => 400, 'msg' => '余额不足'],
            '/get_invoices_detail' => self::invoice('Paid'),
            '/host/header' => ['status' => 200, 'data' => ['host_data' => ['id' => 69, 'productid' => 31, 'domainstatus' => 'Active']]],
        ]);
        $worker = new \app\queue\job\AutoCreate();
        $this->assertFalse($worker->handle($payload));
        $this->assertDatabaseHas('host', ['id' => 42, 'dcimid' => 69, 'domainstatus' => 'Pending']);
        $this->assertFalse($worker->handle($payload));
        $this->assertCount(3, $this->events);
        $task = DB::table('run_maping')->sole();
        $request = LegacyRequest::create('https://customer.example.invalid/admin/run_map/repeat_task', 'POST', ['rm_id' => $task->id]);
        $this->app->instance('request', $request);
        $controller = (new \ReflectionClass(RunMapController::class))->newInstanceWithoutConstructor();
        $reply = $controller->repeatTask(new \think\Request($request))->getData(true);
        $this->assertSame(200, $reply['status'], $reply['msg']);
        $this->assertTrue($worker->handle($payload));
        $this->assertSame(['/user_info', '/cart/clear', '/apply_credit', '/get_invoices_detail', '/host/header'], $this->events);
        $this->assertDatabaseHas('host', ['id' => 42, 'dcimid' => 69, 'domainstatus' => 'Active', 'nextduedate' => 1900000000]);
        $this->assertSame(1, (int) DB::table('run_maping')->sole()->status);
    }

    private function retryTask(): array
    {
        $this->createProductEditTables(['run_maping', 'server_groups']);
        DB::table('run_maping')->insert([
            'id' => 81, 'host_id' => 42, 'user_id' => 7, 'active_type' => 1, 'from_type' => 400,
            'active_type_param' => '[42,""]', 'status' => 0, 'description' => '上游连接超时',
        ]);
        DB::table('host')->where('id', 42)->update(['regdate' => time(), 'nextduedate' => 1900000000]);
        $request = LegacyRequest::create('https://customer.example.invalid/admin/run_map/repeat_task', 'POST', ['rm_id' => 81]);
        $this->app->instance('request', $request);
        $controller = (new \ReflectionClass(RunMapController::class))->newInstanceWithoutConstructor();

        return $controller->repeatTask(new \think\Request($request))->getData(true);
    }

    private function paidRetrySteps(mixed $header): array
    {
        return [
            '/user_info' => ['status' => 200],
            '/cart/clear' => ['status' => 400, 'code' => 'Paid', 'paid' => 1, 'domainstatus' => 'Pending',
                'hostid' => 69, 'orderid' => 70, 'invoiceid' => 73],
            '/host/header' => $header,
        ];
    }

    public function test_admin_retry_checks_delivery_immediately_after_payment_and_welcomes_once(): void
    {
        DB::table('products')->where('id', 3)->update(['welcome_email' => 41]);
        $this->mock(ClientNotifications::class)->shouldReceive('smsRecipient')->once()->andReturn(false);
        $this->mock(Email::class)->shouldReceive('sendEmail')->once()->with(41, 42, \Mockery::any());
        $this->mockUpstream([
            '/user_info' => ['status' => 200],
            '/cart/clear' => ['status' => 200, 'hostid' => 69, 'invoiceid' => 73],
            '/apply_credit' => ['status' => 1001, 'data' => ['hostid' => [69]]],
            '/get_invoices_detail' => self::invoice('Paid'),
            '/host/header' => ['status' => 200, 'data' => ['host_data' => [
                'id' => 69, 'productid' => 31, 'domainstatus' => 'Active', 'dedicatedip' => '192.0.2.9',
                'port' => 2222, 'nextduedate' => 1800000000,
            ]]],
        ]);

        $result = $this->retryTask();
        $this->assertSame(200, $result['status']);
        $this->assertSame('主机已激活', $result['msg']);
        $this->assertSame(['/user_info', '/cart/clear', '/apply_credit', '/get_invoices_detail', '/host/header'], $this->events);
        $this->assertDatabaseHas('host', ['id' => 42, 'dcimid' => 69, 'domainstatus' => 'Active', 'dedicatedip' => '192.0.2.9',
            'port' => 2222, 'nextduedate' => 1900000000]);
        $this->assertDatabaseHas('run_maping', ['id' => 81, 'status' => 1]);
        $this->assertDatabaseCount('run_maping', 1);
    }

    #[DataProvider('unconfirmedRetries')]
    public function test_admin_retry_waits_for_delivery_without_repeating_payment(array $header, string $message): void
    {
        $this->mockUpstream($this->paidRetrySteps($header));
        $this->mock(ClientNotifications::class)->shouldNotReceive('smsRecipient');
        $result = $this->retryTask();
        $this->assertSame(200, $result['status']);
        $this->assertSame($message, $result['msg']);
        $this->assertTrue($result['data']['pending']);
        $this->assertDatabaseHas('run_maping', ['id' => 81, 'status' => 1]);
        $this->assertSame(['/user_info', '/cart/clear', '/host/header'], $this->events);
        $this->assertDatabaseHas('host', ['id' => 42, 'dcimid' => 69, 'domainstatus' => 'Pending']);
        $this->assertStringContainsString($message, DB::table('run_maping')->sole()->description);
    }

    public static function unconfirmedRetries(): array
    {
        return [
            'still pending' => [['status' => 200, 'data' => ['host_data' => ['domainstatus' => 'Pending']]], '上游已受理，等待开通'],
            'timeout' => [['status' => 400, 'msg' => 'timeout'], '上游已受理，等待自动核查'],
            'wrong instance' => [['status' => 200, 'data' => ['host_data' => ['domainstatus' => 'Active', 'id' => 70]]], '上游已受理，等待自动核查'],
        ];
    }

    public function test_admin_retry_leaves_a_concurrent_activation_intact(): void
    {
        $this->mockUpstream($this->paidRetrySteps(function () {
            DB::table('host')->where('id', 42)->update(['domainstatus' => 'Active', 'port' => 2222]);

            return ['status' => 200, 'data' => ['host_data' => ['domainstatus' => 'Active', 'port' => 3333]]];
        }));
        $this->mock(ClientNotifications::class)->shouldNotReceive('smsRecipient');
        $this->assertSame('主机已激活', $this->retryTask()['msg']);
        $this->assertDatabaseHas('host', ['id' => 42, 'domainstatus' => 'Active', 'port' => 2222]);
    }

    public static function queuedDeliveries(): array
    {
        return [
            'active' => [['status' => 200, 'data' => ['host_data' => ['domainstatus' => 'Active']]], 'Active', '产品成功'],
            'timeout' => [['status' => 400], 'Pending', '等待自动核查'],
        ];
    }

    #[DataProvider('queuedDeliveries')]
    public function test_queued_admin_retry_checks_delivery_in_worker_only(array $header, string $state, string $description): void
    {
        DB::table('configuration')->insert(['setting' => 'shd_allow_auto_create_queue', 'value' => '1']);
        $payload = null;
        \Illuminate\Support\Facades\Queue::shouldReceive('push')->once()->andReturnUsing(function ($job, $args) use (&$payload) {
            $this->assertSame(\app\queue\job\AutoCreate::class, $args['job']);
            $payload = $args['data'];
        });
        $this->mockUpstream($this->paidRetrySteps($header));
        $this->mock(ClientNotifications::class)->shouldReceive('smsRecipient')->times($state === 'Active' ? 1 : 0)->andReturn(false);
        $this->assertSame('已提交开通重试，等待队列处理', $this->retryTask()['msg']);
        $this->assertSame([], $this->events);
        $this->assertStringContainsString('等待队列处理', DB::table('run_maping')->sole()->description);
        $this->assertTrue((new \app\queue\job\AutoCreate)->handle($payload));
        $this->assertDatabaseHas('host', ['id' => 42, 'dcimid' => 69, 'domainstatus' => $state]);
        $this->assertStringContainsString($description, DB::table('run_maping')->sole()->description);
    }

    public function test_admin_retry_stops_when_the_host_was_reassigned(): void
    {
        DB::table('host')->where('id', 42)->update(['uid' => 8]);
        $this->mock(LegacyHttpClient::class)->shouldNotReceive('request');
        $this->assertSame(400, $this->retryTask()['status']);
        $this->assertDatabaseHas('run_maping', ['id' => 81, 'status' => 0]);
    }

    public function test_admin_retry_skips_an_already_active_host(): void
    {
        DB::table('host')->where('id', 42)->update(['domainstatus' => 'Active', 'dcimid' => 69]);
        $this->mock(LegacyHttpClient::class)->shouldNotReceive('request');
        $this->assertSame('主机已激活', $this->retryTask()['msg']);
        $this->assertDatabaseHas('run_maping', ['id' => 81, 'status' => 1]);
    }

    public function test_admin_retry_does_not_probe_a_rejected_purchase(): void
    {
        $this->mockUpstream(['/user_info' => ['status' => 400, 'msg' => '请求失败']]);
        $this->assertSame(400, $this->retryTask()['status']);
        $this->assertSame(['/user_info'], $this->events);
        $this->assertDatabaseHas('run_maping', ['id' => 81, 'status' => 0]);
    }

    public function test_admin_retry_cannot_activate_a_new_binding_during_probe(): void
    {
        $this->mockUpstream($this->paidRetrySteps(function () {
            DB::table('host')->where('id', 42)->update(['binding_zjmf_api_id' => 6]);

            return ['status' => 200, 'data' => ['host_data' => ['domainstatus' => 'Active']]];
        }));
        $this->assertSame(400, $this->retryTask()['status']);
        $this->assertDatabaseHas('host', ['id' => 42, 'binding_zjmf_api_id' => 6, 'domainstatus' => 'Pending']);
        $this->assertDatabaseHas('run_maping', ['id' => 81, 'status' => 0]);
    }

    private function mockUpstream(array $steps): void
    {
        $this->mock(LegacyHttpClient::class)->shouldReceive('request')->times(count($steps))->andReturnUsing(
            function (string $url, array $data, int $timeout, string $method, array $headers) use (&$steps): mixed {
                $path = explode('#', array_key_first($steps))[0];
                $this->assertSame('https://supplier.example.invalid/'.$path, $url);
                $this->assertContains('Authorization: Bearer fixture-provider-token', $headers);
                $read = in_array($path, ['/user_info', '/get_invoices_detail', 'invoices/73', '/host/header'], true);
                $this->assertSame($read ? 'GET' : 'POST', $method);
                if ($path === '/host/header') {
                    $this->assertSame(['host_id' => 69], $data);
                    $this->assertSame(str_contains(array_key_first($steps), '#cron') ? 30 : 5, $timeout);
                }
                if ($path === '/get_invoices_detail') {
                    $this->assertSame(['id' => 73], $data);
                }
                if (in_array($path, ['/apply_credit', '/apply_credit_limit'], true)) {
                    $this->assertSame(73, $data['invoiceid']);
                }
                if (!$read && ($data['use_credit'] ?? 1) !== 0) {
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
