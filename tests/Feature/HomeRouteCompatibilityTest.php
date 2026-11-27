<?php

namespace Tests\Feature;

use App\Http\Controllers\Home\HostController;
use Firebase\JWT\JWT;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Mockery;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;
use think\Request as ThinkRequest;

class HomeRouteCompatibilityTest extends TestCase
{
    public static function frontendRequests(): array
    {
        return require __DIR__.'/../Fixtures/home_frontend_requests.php';
    }

    #[DataProvider('frontendRequests')]
    public function test_legacy_home_requests_dispatch_with_the_original_auth_boundary(
        string $verb, string $path, string $controller, string $action, string $middleware
    ): void {
        $route = $this->app['router']->getRoutes()->match(Request::create('/'.$path, $verb));
        $this->assertSame($controller.'@'.$action, $route->getActionName());
        $this->assertContains($middleware, $route->getAction('middleware'));

        $this->prepareClient();
        $expectedUid = $middleware === 'zjmf.check' ? 7 : 0;

        $instance = Mockery::mock($controller);
        $instance->shouldReceive($action)->once()->andReturnUsing(fn () => response()->json([
            'status' => 200,
            'action' => $action,
            'uid' => request()->attributes->get('uid'),
        ]));
        $this->app->instance($controller, $instance);

        if ($expectedUid) {
            $this->withHeader('Authorization', 'JWT '.$this->clientToken());
        }

        $this->json($verb, '/'.$path, ['host_id' => 41, 'uid' => 999])
            ->assertOk()
            ->assertJson(['status' => 200, 'action' => $action, 'uid' => $expectedUid]);
    }

    public function test_restored_customer_writes_still_reject_anonymous_requests(): void
    {
        $this->prepareClient();

        foreach ([
            ['POST', '/withdraw'],
            ['GET', '/user_logdcims'],
            ['POST', '/host/remark'],
            ['DELETE', '/host/cate'],
            ['POST', '/host/renew'],
            ['POST', '/voucher/issuevoucher'],
            ['DELETE', '/voucher/voucherinfo'],
            ['POST', '/voucher/voucherpost'],
        ] as [$verb, $uri]) {
            $this->json($verb, $uri, ['uid' => 7])->assertOk()->assertJson([
                'status' => 405,
                'msg' => '请登陆后再试',
            ]);
        }
    }

    public function test_host_remark_receives_the_legacy_request_and_verified_identity(): void
    {
        $this->prepareClient();
        $instance = Mockery::mock(HostController::class);
        $instance->shouldReceive('postRemark')->once()->with(Mockery::on(
            fn ($request) => $request instanceof ThinkRequest
                && $request->isPost()
                && $request->uid === 7
                && $request->param('host_id/d') === 41
                && $request->param('remark') === 'migration regression'
        ))->andReturn(response()->json(['status' => 200]));
        $this->app->instance(HostController::class, $instance);

        $this->withHeader('Authorization', 'JWT '.$this->clientToken())
            ->postJson('/host/remark', [
                'host_id' => 41,
                'remark' => 'migration regression',
                'uid' => 999,
            ])->assertOk()->assertJson(['status' => 200]);
    }

    public function test_home_contracts_keep_their_targets_and_middleware_when_cached(): void
    {
        $router = $this->app['router'];
        $routes = $router->getRoutes()->toCompiledRouteCollection($router, $this->app);

        foreach (self::frontendRequests() as [$verb, $path, $controller, $action, $middleware]) {
            $route = $routes->match(Request::create('/'.$path, $verb));
            $this->assertSame($controller.'@'.$action, $route->getActionName(), $verb.' '.$path);
            $this->assertContains($middleware, $route->getAction('middleware'));
        }
    }

    public function test_get_withdraw_does_not_dispatch_a_financial_write(): void
    {
        $router = $this->app['router'];
        foreach ([$router->getRoutes(), $router->getRoutes()->toCompiledRouteCollection($router, $this->app)] as $routes) {
            $route = $routes->match(Request::create('/withdraw', 'GET'));
            $this->assertNotSame(\App\Http\Controllers\Home\UserAffiliateController::class.'@withdraw', $route->getActionName());
        }
    }

    private function prepareClient(): void
    {
        Schema::create('configuration', function (Blueprint $table) {
            $table->string('setting');
            $table->string('value');
        });
        DB::table('configuration')->insert([
            'setting' => 'cookie_clientarea_nmae', 'value' => 'home_route_test_cookie',
        ]);
        Schema::create('clients', function (Blueprint $table) {
            $table->integer('id');
            $table->integer('status');
        });
        DB::table('clients')->insert(['id' => 7, 'status' => 1]);
        Schema::create('options', fn (Blueprint $table) => $table->string('option_name'));
    }

    private function clientToken(): string
    {
        config(['zjmf.jwt_key' => str_repeat('home', 8)]);
        $token = JWT::encode([
            'userinfo' => ['id' => 7, 'username' => 'home-route-test'],
            'nbf' => time() - 10,
            'exp' => time() + 600,
            'ip' => '127.0.0.1',
        ], config('zjmf.jwt_key'), 'HS256');
        Cache::put('client_user_login_token_'.$token, 7);

        return $token;
    }
}
