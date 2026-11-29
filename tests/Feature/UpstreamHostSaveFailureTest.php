<?php

namespace Tests\Feature;

use App\Http\Controllers\Admin\ClientsServicesController;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\Process\Process;
use Tests\TestCase;

class UpstreamHostSaveFailureTest extends TestCase
{
    private ?Process $upstream = null;
    private ?string $requestLog = null;

    protected function tearDown(): void
    {
        $this->upstream?->stop();
        if ($this->requestLog !== null) {
            unlink($this->requestLog);
        }
        parent::tearDown();
    }

    public static function upstreamFailures(): array
    {
        return [
            'API authentication rejected' => ['auth', '鉴权失败：模拟上游拒绝'],
            'upstream host not found' => ['host', '产品ID错误'],
        ];
    }

    #[DataProvider('upstreamFailures')]
    public function test_real_product_save_preserves_upstream_failure_messages(string $scenario, string $message): void
    {
        // Fail before any schema writes if this test was started without isolation.
        $this->assertSame('sqlite', config('database.default'));
        $this->assertSame(':memory:', config('database.connections.sqlite.database'));
        $this->assertSame('array', config('cache.default'));
        $this->assertSame('array', config('session.driver'));
        $this->assertSame('sync', config('queue.default'));

        $hostname = $this->startUpstream($scenario);
        $this->createTables();
        DB::table('user')->insert(['id' => 1]);
        DB::table('products')->insert([
            'id' => 11, 'type' => 'dcimcloud', 'api_type' => 'zjmf_api',
            'zjmf_api_id' => 73, 'upstream_pid' => 21,
        ]);
        DB::table('host')->insert([
            'id' => 41, 'uid' => 7, 'productid' => 11, 'dcimid' => 800,
            'stream_info' => json_encode(['token' => 'previous-token', 'preserved' => true]),
        ]);
        DB::table('zjmf_finance_api')->insert([
            'id' => 73, 'hostname' => $hostname, 'is_resource' => 0,
            'username' => 'save-test@example.invalid',
            'password' => aesPasswordEncode('upstream-save-test-password'),
        ]);
        $originalHost = (array) DB::table('host')->find(41);
        $payload = [
            'hostid' => 41, 'oldproductid' => 11, 'productid' => 11,
            'regdate' => 1700000000, 'firstpaymentamount' => 10, 'serverid' => 0,
            'amount' => 10, 'oldnextduedate' => 1702592000, 'nextduedate' => 1702592000,
            'termination_date' => 0, 'billingcycle' => 'monthly', 'payment' => 'alipay',
            'domainstatus' => 'Active', 'promoid' => 0, 'dedicatedip' => '192.0.2.1',
            'overideautosuspend' => 0, 'auto_terminate_end_cycle' => 0,
            'configoption' => [], 'customfield' => [], 'username' => 'test-user',
            'password' => '', 'domain' => 'host.example.invalid', 'dcimid' => 900,
        ];
        // The regression requires a true validation result, which cannot be used as an array.
        $validate = new \app\admin\validate\HostValidate();
        $this->assertTrue($validate->check($payload), (string) $validate->getError());

        $controller = (new \ReflectionClass(ClientsServicesController::class))->newInstanceWithoutConstructor();
        $this->app->instance(ClientsServicesController::class, $controller);
        $this->withoutExceptionHandling();

        $this->withSession(['ADMIN_ID' => 1])->postJson('/admin/clients_services/info', $payload)
            ->assertOk()
            ->assertJson(['status' => 400, 'msg' => '保存失败,原因:'.$message]);

        $this->assertSame($originalHost, (array) DB::table('host')->find(41));
        $requests = array_map(
            fn (string $line) => json_decode($line, true, 512, JSON_THROW_ON_ERROR),
            file($this->requestLog, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES)
        );
        $this->assertSame(
            $scenario === 'auth' ? ['/zjmf_api_login'] : ['/zjmf_api_login', '/host/setdownstream'],
            array_column($requests, 'path')
        );
        $this->assertSame('POST', $requests[0]['method']);
        $this->assertSame([
            'username' => 'save-test@example.invalid',
            'password' => 'upstream-save-test-password',
        ], $requests[0]['body']);

        if ($scenario === 'host') {
            $request = $requests[1];
            $this->assertSame('POST', $request['method']);
            $this->assertSame('Bearer upstream-save-test-token', $request['authorization']);
            $this->assertSame('900', $request['body']['id']);
            $this->assertSame('21', $request['body']['pid']);
            $this->assertSame('41', $request['body']['downstream_id']);
            $this->assertSame(32, strlen($request['body']['downstream_token']));
        }
    }

    public function test_admin_service_save_rejects_a_cross_supplier_product_change_before_upstream_rebinding(): void
    {
        $this->assertSame('sqlite', config('database.default'));
        $this->assertSame(':memory:', config('database.connections.sqlite.database'));
        $this->createTables();
        DB::table('user')->insert(['id' => 1]);
        DB::table('products')->insert([
            ['id' => 11, 'type' => 'dcimcloud', 'api_type' => 'zjmf_api', 'zjmf_api_id' => 73, 'upstream_pid' => 21],
            ['id' => 12, 'type' => 'dcimcloud', 'api_type' => 'zjmf_api', 'zjmf_api_id' => 74, 'upstream_pid' => 21],
        ]);
        DB::table('host')->insert(['id' => 41, 'uid' => 7, 'productid' => 11, 'dcimid' => 800, 'stream_info' => '{}']);
        $original = (array) DB::table('host')->find(41);
        $controller = (new \ReflectionClass(ClientsServicesController::class))->newInstanceWithoutConstructor();
        $this->app->instance(ClientsServicesController::class, $controller);

        $this->withSession(['ADMIN_ID' => 1])->postJson('/admin/clients_services/info', [
            'hostid' => 41, 'productid' => 12, 'dcimid' => 900,
        ])->assertOk()->assertJsonPath('status', 400)
            ->assertJsonPath('msg', \App\Services\Logic\Upgrade::INCOMPATIBLE_PRODUCT_BINDING);

        $this->assertSame($original, (array) DB::table('host')->find(41));
    }

    private function createTables(): void
    {
        Schema::create('host', function (Blueprint $table) {
            $table->integer('id')->primary();
            $table->integer('uid');
            $table->integer('productid');
            $table->integer('dcimid');
            $table->text('stream_info');
        });
        Schema::create('products', function (Blueprint $table) {
            $table->integer('id')->primary();
            $table->string('type');
            $table->string('api_type');
            $table->integer('zjmf_api_id');
            $table->integer('upstream_pid');
        });
        Schema::create('zjmf_finance_api', function (Blueprint $table) {
            $table->integer('id')->primary();
            $table->string('hostname');
            $table->integer('is_resource');
            $table->string('username');
            $table->string('password');
        });
        Schema::create('user', function (Blueprint $table) {
            $table->unsignedTinyInteger('user_status')->default(1);
            $table->integer('id')->primary();
            $table->integer('is_sale')->default(0);
            $table->integer('sale_is_use')->default(0);
            $table->integer('only_mine')->default(0);
            $table->integer('all_sale')->default(0);
        });
        Schema::create('configuration', function (Blueprint $table) {
            $table->string('setting');
            $table->string('value');
        });
    }

    private function startUpstream(string $scenario): string
    {
        $socket = stream_socket_server('tcp://127.0.0.1:0');
        $this->assertIsResource($socket);
        $address = stream_socket_get_name($socket, false);
        fclose($socket);

        $this->requestLog = tempnam(sys_get_temp_dir(), 'zjmf-host-save-');
        $this->upstream = new Process([
            PHP_BINARY, '-S', $address, __DIR__.'/../Fixtures/upstream_host_save_failure.php',
        ], base_path(), [
            'ZJMF_SAVE_TEST_SCENARIO' => $scenario,
            'ZJMF_SAVE_TEST_LOG' => $this->requestLog,
        ]);
        $this->upstream->start();
        $deadline = microtime(true) + 5;
        do {
            $ready = @file_get_contents('http://'.$address.'/__ready', false, stream_context_create([
                'http' => ['timeout' => 0.1],
            ]));
            if ($ready === 'zjmf-host-save-fixture') {
                return 'http://'.$address;
            }
            usleep(10000);
        } while ($this->upstream->isRunning() && microtime(true) < $deadline);

        $this->fail('Local upstream fixture did not start: '.$this->upstream->getErrorOutput());
    }
}
