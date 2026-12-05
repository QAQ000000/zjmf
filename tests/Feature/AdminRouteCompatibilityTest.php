<?php

namespace Tests\Feature;

use App\Http\Controllers\Admin\ClientsServicesController;
use App\Http\Controllers\Admin\ConfigServersController;
use App\Http\Controllers\Admin\DownloadsController;
use App\Http\Controllers\Admin\UploadController;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Mockery;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use Tests\TestCase;
use think\Request as ThinkRequest;

class AdminRouteCompatibilityTest extends TestCase
{
    public static function frontendRequests(): array
    {
        return require __DIR__.'/../Fixtures/admin_frontend_requests.php';
    }

    #[DataProvider('frontendRequests')]
    public function test_frontend_requests_reach_the_expected_admin_action(string $verb, string $path, string $controller, string $action): void
    {
        $this->seedAdmin();
        // Exercise middleware and Laravel's controller dispatcher without running billing writes.
        $instance = Mockery::mock($controller);
        $instance->shouldReceive($action)->once()->andReturn(response()->json([
            'status' => 200,
            'action' => $action,
        ]));
        $this->app->instance($controller, $instance);

        $this->withSession(['ADMIN_ID' => 1])
            ->json($verb, '/admin/'.str_replace('{id}', '17', $path), ['hostid' => 41])
            ->assertOk()
            ->assertJson(['status' => 200, 'action' => $action]);
    }

    public function test_product_save_receives_the_legacy_request_and_posted_fields(): void
    {
        $this->seedAdmin();
        $instance = Mockery::mock(ClientsServicesController::class);
        $instance->shouldReceive('postInfo')->once()->with(Mockery::on(
            fn ($request) => $request instanceof ThinkRequest
                && $request->isPost()
                && $request->param('hostid/d') === 41
                && $request->param('notes') === 'migration regression'
        ))->andReturn(response()->json(['status' => 200]));
        $this->app->instance(ClientsServicesController::class, $instance);

        $this->withSession(['ADMIN_ID' => 1])->postJson('/admin/clients_services/info', [
            'hostid' => 41,
            'notes' => 'migration regression',
        ])->assertOk()->assertJson(['status' => 200]);
    }

    public function test_restored_admin_writes_still_require_login(): void
    {
        foreach ([
            ['POST', '/admin/clients_services/info'],
            ['DELETE', '/admin/clients_services/host'],
            ['POST', '/admin/config_general/general'],
            ['PUT', '/admin/client_group/17'],
        ] as [$verb, $path]) {
            $this->json($verb, $path)->assertOk()->assertJson([
                'status' => 405,
                'msg' => '您还没有登录',
            ]);
        }
    }

    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function test_admin_login_can_read_language_metadata_before_authentication(): void
    {
        Schema::create('configuration', function (Blueprint $table) {
            $table->string('setting');
            $table->string('value');
        });
        DB::table('configuration')->insert([
            ['setting' => 'domain', 'value' => 'https://admin.example.test'],
            ['setting' => 'language_system', 'value' => 'CN'],
        ]);

        $catalogue = $this->getJson('/admin/community/configLang')->assertOk()->assertJsonPath('status', 200);
        $this->assertEqualsCanonicalizing(['CN', 'US', 'HK'], array_column($catalogue->json('data'), 'display_flag'));
        $this->getJson('/admin/community/clientConfigLang')->assertOk()
            ->assertJsonPath('status', 200)->assertJsonPath('data.languageSystem', 'CN');
        $this->getJson('/admin/common')->assertOk()->assertJsonPath('status', 405);
        $this->getJson('/admin/pl_index/gateways')->assertOk()->assertJsonPath('status', 405);
        $this->getJson('/admin/plugins')->assertNotFound();
    }

    public function test_product_save_returns_the_real_missing_host_business_error(): void
    {
        Schema::create('host', fn (Blueprint $table) => $table->increments('id'));
        $this->seedAdmin();
        Schema::create('configuration', function (Blueprint $table) {
            $table->string('setting');
            $table->string('value');
        });
        // Keep the real action, while omitting constructor hooks unrelated to route dispatch.
        $controller = (new \ReflectionClass(ClientsServicesController::class))->newInstanceWithoutConstructor();
        $this->app->instance(ClientsServicesController::class, $controller);

        $this->withSession(['ADMIN_ID' => 1])->postJson('/admin/clients_services/info', [
            'hostid' => 41,
        ])->assertOk()->assertJson(['status' => 406, 'msg' => '产品未找到']);

        $this->assertSame(0, DB::table('host')->count());
    }

    private function seedAdmin(): void
    {
        Schema::create('user', function (Blueprint $table): void {
            $table->increments('id');
            $table->unsignedTinyInteger('user_status')->default(1);
            $table->integer('is_sale')->default(0);
            $table->integer('sale_is_use')->default(0);
            $table->integer('only_mine')->default(0);
            $table->integer('all_sale')->default(0);
        });
        DB::table('user')->insert(['id' => 1]);
    }

    public function test_frontend_contracts_also_match_with_compiled_routes(): void
    {
        $router = $this->app['router'];
        $routes = $router->getRoutes()->toCompiledRouteCollection($router, $this->app);

        foreach (self::frontendRequests() as [$verb, $path, $controller, $action]) {
            $route = $routes->match(Request::create('/admin/'.str_replace('{id}', '17', $path), $verb));
            $this->assertSame($controller.'@'.$action, $route->getActionName(), $verb.' '.$path);
            $this->assertContains('admin.check', $route->gatherMiddleware());
        }
    }

    public static function routeModes(): array
    {
        return ['registered' => [false], 'cached' => [true]];
    }

    #[DataProvider('routeModes')]
    public function test_deduplicated_admin_routes_keep_their_actions_and_middleware(bool $cached): void
    {
        $router = $this->app['router'];
        $routes = $router->getRoutes();
        if ($cached) {
            $routes = $routes->toCompiledRouteCollection($router, $this->app);
        }

        foreach ([
            [['GET', 'HEAD'], 'servers_list', ConfigServersController::class.'@serverList'],
            [['DELETE'], 'downloads/userfile', DownloadsController::class.'@deleteUserFile'],
            [['POST'], 'upload_file', UploadController::class.'@uploadFile'],
        ] as [$methods, $uri, $action]) {
            foreach ($methods as $method) {
                $route = $routes->match(Request::create('/admin/'.$uri, $method));
                $this->assertSame('admin/'.$uri, $route->uri());
                $this->assertSame($methods, $route->methods());
                $this->assertSame($action, $route->getActionName());
                $this->assertSame(['web', 'cross.domain', 'admin.check'], $route->gatherMiddleware());
                $this->assertSame([], $route->excludedMiddleware());
            }
        }
    }
}
