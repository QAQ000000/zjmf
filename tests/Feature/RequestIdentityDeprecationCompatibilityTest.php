<?php

namespace Tests\Feature;

use App\Http\LegacyRequest;
use App\Services\PluginManager;
use ErrorException;
use Firebase\JWT\JWT;
use Illuminate\Contracts\Http\Kernel;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Http\Events\RequestHandled;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Mockery;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class RequestIdentityDeprecationCompatibilityTest extends TestCase
{
    private int $reporting;

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertSame('sqlite', config('database.default'));
        $this->assertSame(':memory:', DB::connection()->getDatabaseName());
        $this->reporting = error_reporting(E_ALL);
        $previous = set_error_handler(static function ($severity, $message, $file, $line) use (&$previous) {
            if ($severity === E_DEPRECATED) {
                throw new ErrorException($message, 0, $severity, $file, $line);
            }
            return is_callable($previous) ? $previous($severity, $message, $file, $line) : false;
        });
        Schema::create('configuration', function (Blueprint $table) {
            $table->string('setting');
            $table->string('value');
        });
        DB::table('configuration')->insert(['setting' => 'cookie_clientarea_nmae', 'value' => 'identity_test_cookie']);
        Schema::create('clients', function (Blueprint $table) {
            $table->integer('id');
            $table->integer('status');
        });
        DB::table('clients')->insert(['id' => 7, 'status' => 1]);
        $plugins = Mockery::mock(PluginManager::class);
        $plugins->shouldReceive('hook')->with('user_action_log', null)->andReturn([]);
        $this->app->instance(PluginManager::class, $plugins);
        config(['zjmf.jwt_key' => str_repeat('identity-test-', 3)]);
        Route::match(['GET', 'POST'], '/__identity/compat/check/request', fn (Request $request) => response()->json($this->identity($request)))
            ->middleware(['web', 'zjmf.check']);
        Route::get('/__identity/compat/guest/request', fn (Request $request) => response()->json($this->identity($request)))
            ->middleware(['web', 'user.check']);
        $this->withoutExceptionHandling();
    }

    protected function tearDown(): void
    {
        restore_error_handler();
        error_reporting($this->reporting);
        parent::tearDown();
    }

    public static function authenticatedRequests(): array
    {
        return [['GET'], ['POST'], ['JSON']];
    }

    #[DataProvider('authenticatedRequests')]
    public function test_authenticated_requests_and_subaccounts_keep_one_trusted_identity_without_deprecations(string $method): void
    {
        $input = ['uid' => 999, 'contactid' => 888, 'uname' => 'forged', 'is_api' => 1, 'admin_id' => 99];
        $this->withHeader('Authorization', 'JWT '.$this->token());
        $response = match ($method) {
            'GET' => $this->getJson('/__identity/compat/check/request?'.http_build_query($input)),
            'POST' => $this->post('/__identity/compat/check/request', $input),
            'JSON' => $this->postJson('/__identity/compat/check/request', $input),
        };
        $expected = [7, 71, 'Synthetic client', 0, null];
        $response->assertOk()->assertJsonPath('native', $expected)->assertJsonPath('legacy', $expected)
            ->assertJsonPath('offsets', $expected)->assertJsonPath('input_uid', 999)
            ->assertJsonPath('native_request', true);
        $this->assertFalse(property_exists(request(), 'uid'));

        // Later writes through the existing ThinkPHP shim remain visible to native callers.
        $legacy = new \think\Request();
        $legacy->uid = 8;
        $this->assertSame(8, request()->uid);
        $this->assertSame(8, request()['uid']);
    }

    public function test_guest_and_unauthenticated_requests_cannot_use_input_as_identity(): void
    {
        $this->getJson('/__identity/compat/check/request?uid=999&is_api=1')->assertOk()->assertJsonPath('status', 405);
        $this->getJson('/__identity/compat/guest/request?uid=999&contactid=888&uname=forged&is_api=1&admin_id=99')
            ->assertOk()->assertJsonPath('native', [0, null, '', null, null])
            ->assertJsonPath('legacy', [0, null, '', null, null]);
        $this->assertSame(0, request()->uid);
        $this->assertFalse(isset(request()->admin_id));
        $this->assertFalse(isset(request()['admin_id']));
    }

    public function test_conversion_keeps_input_files_cookies_session_and_resolvers_but_rejects_route_identity(): void
    {
        $original = Request::create('/__identity/copy?q=kept', 'POST', [], ['fixture' => 'cookie'], [
            'file' => UploadedFile::fake()->createWithContent('fixture.txt', 'Synthetic upload'),
        ], ['CONTENT_TYPE' => 'application/json', 'HTTP_X_FIXTURE' => 'header'], '{"note":"json","uid":999}');
        $route = new \Illuminate\Routing\Route('POST', '__identity/{uid}', fn () => null);
        $route->bind(Request::create('/__identity/999', 'POST'));
        $original->setRouteResolver(fn () => $route);
        $user = (object) ['id' => 'resolver'];
        $original->setUserResolver(fn () => $user);
        $original->setLaravelSession(app('session')->driver());
        $original->session()->put('fixture', 'session');

        $request = LegacyRequest::createFrom($original);
        $this->assertSame($user, $request->user());
        $this->app->instance('request', $request);

        $this->assertNull($request->uid);
        $this->assertNull($request['uid']);
        $this->assertFalse(isset($request->uid));
        $this->assertFalse(isset($request['uid']));
        $this->assertSame(999, $request->input('uid'));
        $this->assertSame('999', $request->route('uid'));
        $this->assertSame('json', $request->note);
        $this->assertSame('kept', $request->query('q'));
        $this->assertSame('cookie', $request->cookie('fixture'));
        $this->assertSame('header', $request->header('X-Fixture'));
        $this->assertSame('Synthetic upload', $request->file('file')->getContent());
        $this->assertSame($original->session(), $request->session());
        $this->assertSame('session', $request->session()->get('fixture'));
        $this->assertSame($route, $request->route());
        $request->attributes->set('uid', 7);
        $request['uid'] = 1000;
        $this->assertSame(7, $request->uid);
        $this->assertTrue(isset($request->uid));
        $this->assertTrue(isset($request['uid']));
    }

    public function test_kernel_events_and_termination_use_the_same_request_as_the_controller(): void
    {
        IdentityRequestTerminationProbe::$request = null;
        $handled = null;
        $seen = null;
        Event::listen(RequestHandled::class, function (RequestHandled $event) use (&$handled) {
            $handled = $event->request;
        });
        Route::get('/__identity/compat/lifecycle/{item}', function (Request $request) use (&$seen) {
            $seen = $request;
            $request->session()->put('lifecycle', 'kept');
            $user = (object) ['id' => 7];
            $request->setUserResolver(fn () => $user);
            return response()->json($this->identity($request));
        })->middleware(['web', 'zjmf.check', IdentityRequestTerminationProbe::class]);
        $original = Request::create('/__identity/compat/lifecycle/route-item?uid=999', 'GET', [], [], [], [
            'HTTP_AUTHORIZATION' => 'JWT '.$this->token(), 'HTTP_ACCEPT' => 'application/json',
        ]);
        $kernel = app(Kernel::class);
        $response = $kernel->handle($original);

        $this->assertSame(200, $response->getStatusCode());
        $this->assertInstanceOf(LegacyRequest::class, $seen);
        $this->assertNotSame($original, $seen);
        $this->assertSame($seen, $handled);
        $this->assertSame($seen, request());
        $this->assertSame($seen->route(), $original->route());
        $this->assertSame('route-item', $original->route('item'));
        $this->assertSame(7, $original->attributes->get('uid'));
        $this->assertSame($seen->user(), $original->user());
        $this->assertSame($seen->session(), $original->session());
        $this->assertSame('kept', $original->session()->get('lifecycle'));
        $kernel->terminate($original, $response);
        $this->assertSame($seen, IdentityRequestTerminationProbe::$request);
        $this->assertSame('route-item', IdentityRequestTerminationProbe::$request->route('item'));
        $this->assertSame('kept', IdentityRequestTerminationProbe::$request->session()->get('lifecycle'));
        $this->assertSame(7, IdentityRequestTerminationProbe::$request->uid);
    }

    public function test_termination_uses_the_matching_compatible_request_after_multiple_handles(): void
    {
        $requests = [];
        Route::get('/__identity/compat/sequential/{item}', function (Request $request) use (&$requests) {
            $requests[] = $request;
            return response('ok');
        })->middleware(IdentityRequestTerminationProbe::class);
        $kernel = app(Kernel::class);
        $first = Request::create('/__identity/compat/sequential/first');
        $second = Request::create('/__identity/compat/sequential/second');
        $firstResponse = $kernel->handle($first);
        $secondResponse = $kernel->handle($second);

        $kernel->terminate($first, $firstResponse);
        $this->assertInstanceOf(LegacyRequest::class, IdentityRequestTerminationProbe::$request);
        $this->assertSame($requests[0], IdentityRequestTerminationProbe::$request);
        $this->assertSame($first->path(), IdentityRequestTerminationProbe::$request->path());
        $kernel->terminate($second, $secondResponse);
        $this->assertSame($requests[1], IdentityRequestTerminationProbe::$request);
        $this->assertSame($second->path(), IdentityRequestTerminationProbe::$request->path());
    }

    private function token(): string
    {
        $token = JWT::encode([
            'userinfo' => ['id' => 7, 'contactid' => 71, 'username' => 'Synthetic client', 'is_api' => 0],
            'nbf' => time() - 10, 'exp' => time() + 600, 'ip' => '127.0.0.1',
        ], config('zjmf.jwt_key'), 'HS256');
        Cache::put('client_user_login_token_'.$token, 7);
        return $token;
    }

    private function identity(Request $request): array
    {
        $keys = ['uid', 'contactid', 'uname', 'is_api', 'admin_id'];
        $legacy = new \think\Request();
        return [
            'native' => array_map(fn ($key) => $request->{$key}, $keys),
            'legacy' => array_map(fn ($key) => $legacy->{$key}, $keys),
            'offsets' => array_map(fn ($key) => $request[$key], $keys),
            'input_uid' => (int) $request->input('uid'),
            'native_request' => $request instanceof LegacyRequest,
        ];
    }
}

class IdentityRequestTerminationProbe
{
    public static ?Request $request = null;

    public function handle(Request $request, \Closure $next)
    {
        return $next($request);
    }

    public function terminate(Request $request, $response): void
    {
        self::$request = $request;
    }
}
