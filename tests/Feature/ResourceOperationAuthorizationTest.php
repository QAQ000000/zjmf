<?php

namespace Tests\Feature;

use App\Http\Controllers\Admin\ZjmfFinanceApiController;
use App\Http\Controllers\Api\UpgradeSystemController;
use App\Services\Logic\Dcim;
use App\Services\Logic\DcimCloud;
use App\Services\Logic\UpperReaches;
use Firebase\JWT\JWT;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Mockery;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class ResourceOperationAuthorizationTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->assertIsolatedTestDatabase();
        $this->assertSame('array', config('cache.default'));
        $this->assertSame('array', config('session.driver'));
        $this->createTables();
        config(['zjmf.jwt_key' => str_repeat('resource-operation-test', 2)]);
        $this->withoutExceptionHandling();
    }

    public static function routeModes(): array
    {
        return ['registered' => [false], 'cached' => [true]];
    }

    #[DataProvider('routeModes')]
    public function test_product_import_is_only_available_through_the_admin_route(bool $cached): void
    {
        $router = $this->app['router'];
        if ($cached) {
            $routes = $router->getRoutes();
            foreach ($routes as $route) {
                $route->prepareForSerialization();
            }
            $router->setCompiledRoutes($routes->compile());
        }

        $this->withExceptionHandling();
        $this->postJson('/cart/createproducts')->assertStatus(405);
        $this->asCustomer(7)->postJson('/cart/createproducts')->assertStatus(405);

        $path = '/'.trim(config('zjmf.admin_prefix', 'admin'), '/').'/zjmf_finance_api/inputproduct';
        $route = $router->getRoutes()->match(Request::create($path, 'POST'));
        $this->assertSame(ZjmfFinanceApiController::class.'@inputProduct', $route->getActionName());
        $this->assertContains('admin.check', $route->gatherMiddleware());
        $this->postJson($path)->assertOk()->assertJsonPath('status', 405);
        $this->assertDatabaseCount('products', 2);
    }

    public static function manualOperations(): array
    {
        return [
            'reinstall' => ['reinstall', 'dcimClientReinstall'],
            'password' => ['crack_pass', 'dcimClientCrackPass'],
            'cancel' => ['cancel_task', 'dcimClientCancelReinstall'],
            'status' => ['resintall_status', 'dcimClientReinstallStatus'],
            'images' => ['get_os', 'dcimClientGetOs'],
        ];
    }

    #[DataProvider('manualOperations')]
    public function test_dcim_manual_actions_use_the_trusted_host_owner(string $route, string $method): void
    {
        $service = Mockery::mock(UpperReaches::class);
        $service->is_admin = true;
        $service->shouldReceive($method)->once()->withArgs(
            fn (array $resource) => $resource['id'] === 71
                && $resource['hid'] === 11 && !$service->is_admin
        )->andReturn(['status' => 200]);
        $this->app->instance(UpperReaches::class, $service);

        $url = '/upper/dcim_client/'.$route;
        $this->asCustomer(8)->postJson($url, ['id' => 71])
            ->assertOk()->assertJsonPath('status', 400)->assertJsonPath('msg', '没有此资源配置');
        $this->asCustomer(7)->postJson($url, ['id' => 71, 'password' => 'fixture-only', 'os' => 3, 'port' => 22])
            ->assertOk()->assertJsonPath('status', 200);
    }

    public static function rescueOperations(): array
    {
        return [
            'BMS' => [11, Dcim::class, 'rescue'],
            'DCIMCloud' => [12, DcimCloud::class, 'exit_rescue'],
        ];
    }

    #[DataProvider('rescueOperations')]
    public function test_rescue_dispatch_requires_the_host_owner(int $hostId, string $serviceClass, string $action): void
    {
        $service = Mockery::mock($serviceClass);
        $service->shouldReceive('execCustomButton')->once()->withArgs(
            fn ($host, string $requestedAction) => ($host['id'] ?? $host) === $hostId && $requestedAction === $action
        )->andReturn(['status' => 200]);
        $this->app->instance($serviceClass, $service);

        $this->asCustomer(8)->postJson('/provision/button', ['id' => $hostId, 'func' => $action])
            ->assertOk()->assertJsonPath('status', 406);
        $this->asCustomer(7)->postJson('/provision/button', ['id' => $hostId, 'func' => $action])
            ->assertOk()->assertJsonPath('status', 200);
    }

    public static function upgradeRoutes(): array
    {
        return [
            'version' => ['GET', 'version', 'sysVersion'],
            'download' => ['GET', 'autoupdate', 'getAutoUpdate'],
            'progress' => ['GET', 'checkautoupdate', 'getCheckAutoUpdate'],
            'unzip' => ['POST', 'checkupdateunzip', 'getCheckUpdateUnzip'],
            'copy' => ['POST', 'checkupdatecopy', 'getCheckUpdateCopy'],
            'database' => ['GET', 'sqlupdate', 'getSqlUpdate'],
        ];
    }

    #[DataProvider('upgradeRoutes')]
    public function test_legacy_upgrade_routes_dispatch_only_with_an_admin_session(string $verb, string $path, string $action): void
    {
        $controller = Mockery::mock(UpgradeSystemController::class);
        $controller->shouldReceive($action)->twice()->andReturnUsing(
            fn () => response()->json(['status' => 200, 'admin' => request()->attributes->get('admin_id')])
        );
        $this->app->instance(UpgradeSystemController::class, $controller);
        $this->json($verb, '/api/upgrade/'.$path)->assertOk()->assertJsonPath('status', 405);
        $this->withSession(['ADMIN_ID' => 1])->json($verb, '/api/upgrade/'.$path)
            ->assertOk()->assertJsonPath('admin', 1);
        $this->withSession(['ADMIN_ID' => 1])->json($verb, '/admin/upgrade/'.$path)
            ->assertOk()->assertJsonPath('admin', 1);
    }

    private function asCustomer(int $id): self
    {
        $token = JWT::encode([
            'userinfo' => ['id' => $id, 'username' => 'synthetic-customer', 'is_api' => 0],
            'nbf' => time() - 1,
            'exp' => time() + 60,
        ], config('zjmf.jwt_key'), 'HS256');
        Cache::put('client_user_login_token_'.$token, $id);

        return $this->withHeader('Authorization', 'JWT '.$token);
    }

    private function createTables(): void
    {
        Schema::create('options', fn (Blueprint $table) => $table->increments('id'));
        Schema::create('configuration', function (Blueprint $table) {
            $table->string('setting')->primary();
            $table->string('value');
        });
        DB::table('configuration')->insert(['setting' => 'cookie_clientarea_nmae', 'value' => 'synthetic_resource_operation']);
        Schema::create('clients', function (Blueprint $table) {
            $table->integer('id')->primary();
            $table->integer('status')->default(1);
        });
        Schema::create('user', function (Blueprint $table) {
            $table->unsignedTinyInteger('user_status')->default(1);
            $table->integer('id')->primary();
            foreach (['is_sale', 'sale_is_use', 'only_mine', 'all_sale'] as $column) {
                $table->integer($column)->default(0);
            }
        });
        DB::table('user')->insert(['id' => 1]);
        Schema::create('host', function (Blueprint $table) {
            $table->integer('id')->primary();
            $table->integer('uid');
            $table->integer('productid');
            $table->integer('serverid')->default(1);
            $table->integer('dcimid')->default(99);
        });
        Schema::create('products', function (Blueprint $table) {
            $table->integer('id')->primary();
            $table->string('type');
            $table->string('api_type')->default('normal');
            $table->integer('zjmf_api_id')->default(0);
            $table->string('config_option1')->default('');
        });
        Schema::create('upper_reaches_res', function (Blueprint $table) {
            $table->integer('id')->primary();
            $table->integer('hid');
            $table->string('control_mode');
        });
        DB::table('clients')->insert([['id' => 7], ['id' => 8]]);
        DB::table('products')->insert([
            ['id' => 1, 'type' => 'dcim', 'config_option1' => 'bms'],
            ['id' => 2, 'type' => 'dcimcloud', 'config_option1' => ''],
        ]);
        DB::table('host')->insert([['id' => 11, 'uid' => 7, 'productid' => 1], ['id' => 12, 'uid' => 7, 'productid' => 2]]);
        DB::table('upper_reaches_res')->insert(['id' => 71, 'hid' => 11, 'control_mode' => 'dcim_client']);
    }
}
