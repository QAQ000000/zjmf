<?php

namespace Tests\Feature;

use App\Support\ClientJwt;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Route;
use Illuminate\Http\Request;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use Tests\TestCase;

#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
class BrowserRequestForgeryTest extends TestCase
{
    private const TOKEN = 'isolated-session-token';

    protected function setUp(): void
    {
        parent::setUp();

        Schema::create('configuration', function (Blueprint $table): void {
            $table->string('setting')->primary();
            $table->text('value');
        });
        DB::table('configuration')->insert(['setting' => 'cookie_clientarea_nmae', 'value' => 'client_fixture_token']);
        Schema::create('user', function (Blueprint $table): void {
            $table->id();
            $table->unsignedTinyInteger('user_status');
        });
        DB::table('user')->insert(['id' => 1, 'user_status' => 1]);
        $this->withSession(['ADMIN_ID' => 1, '_token' => self::TOKEN]);

        // Exercise the production middleware through the HTTP kernel.
        $this->app->instance('env', 'local');
    }

    #[DataProvider('sessionWritePaths')]
    public function test_browser_writes_require_the_session_token_and_reject_foreign_origins(string $path): void
    {
        $this->postJson($path)->assertStatus(419);
        $this->postJson($path, [], ['Sec-Fetch-Site' => 'same-origin'])->assertStatus(419);
        foreach ([
            ['Origin' => 'https://external.example.test'],
            ['Origin' => 'null'],
            ['Referer' => 'https://external.example.test/form'],
            ['Sec-Fetch-Site' => 'cross-site'],
            ['Sec-Fetch-Site' => 'same-site'],
        ] as $headers) {
            $this->postJson($path, [], $headers + ['X-CSRF-TOKEN' => self::TOKEN])->assertStatus(419);
        }

        $this->postJson($path, [], [
            'Origin' => url('/'),
            'Sec-Fetch-Site' => 'same-origin',
            'X-CSRF-TOKEN' => self::TOKEN,
        ])->assertOk();
    }

    public static function sessionWritePaths(): iterable
    {
        yield 'admin under the API prefix still uses an admin session' => ['/api/upgrade/checkupdatecopy'];
        yield 'client write requiring authenticated user' => ['/logOut'];
    }

    public static function requestEnvironments(): array
    {
        return ['testing' => ['testing'], 'normal HTTP' => ['local']];
    }

    #[DataProvider('requestEnvironments')]
    public function test_project_origin_guard_has_the_same_policy_in_all_environments(string $environment): void
    {
        $this->app->instance('env', $environment);
        foreach ([
            ['Origin' => 'https://other.example.test'],
            ['Origin' => 'null'],
            ['Referer' => 'https://other.example.test/form'],
            ['Sec-Fetch-Site' => 'cross-site'],
            ['Sec-Fetch-Site' => 'same-site'],
        ] as $headers) {
            $this->postJson('/api/upgrade/checkupdatecopy', [], $headers + ['X-CSRF-TOKEN' => self::TOKEN])->assertStatus(419);
        }
        $this->postJson('/api/upgrade/checkupdatecopy', [], [
            'Origin' => url('/'), 'Referer' => url('/').'/admin/',
            'Sec-Fetch-Site' => 'same-origin', 'X-CSRF-TOKEN' => self::TOKEN,
        ])->assertOk()->assertJsonPath('status', 501);
        $this->getJson('/admin/login_page', ['Origin' => 'https://other.example.test'])->assertOk();
    }

    public function test_supplier_header_exemption_stays_stateless_and_the_auth_middleware_still_verifies_the_token(): void
    {
        Schema::create('clients', static function (Blueprint $table): void {
            $table->id();
            $table->unsignedTinyInteger('status');
        });
        DB::table('clients')->insert(['id' => 7, 'status' => 1]);
        Route::post('/__csrf/peer', static fn (Request $request) => response()->json(['uid' => $request->attributes->get('uid')]))
            ->middleware(['web', 'zjmf.check']);
        Route::post('/__csrf/browser', static fn () => response()->json(['status' => 200]))->middleware('web');
        $token = ClientJwt::encode([
            'userinfo' => ['id' => 7, 'username' => 'Supplier fixture'],
            'nbf' => time() - 1, 'exp' => time() + 300, 'ip' => '127.0.0.1',
        ]);
        Cache::put('client_user_login_token_'.$token, 7);

        foreach (['Bearer', 'JWT'] as $scheme) {
            $this->postJson('/__csrf/peer', [], ['Authorization' => $scheme.' '.$token])->assertOk()->assertJsonPath('uid', 7);
        }
        $this->postJson('/__csrf/peer', [], ['Authorization' => 'Bearer invalid'])->assertOk()->assertJsonPath('status', 405);
        $this->postJson('/__csrf/peer', [], ['Authorization' => $token])->assertStatus(419);
        $this->postJson('/__csrf/peer', [], ['Authorization' => 'Bearer '.$token, 'Cookie' => 'browser=1'])->assertStatus(419);
        $this->postJson('/__csrf/peer', [], ['Authorization' => 'Bearer '.$token, 'Origin' => 'https://other.example.test'])->assertStatus(419);
        $this->postJson('/__csrf/browser', [], ['Authorization' => 'Bearer '.$token])->assertStatus(419);
        $this->withCredentials()->withCookie('browser', '1')->postJson('/__csrf/peer', [], ['Authorization' => 'Bearer '.$token])->assertStatus(419);
    }

    public function test_trusted_tls_proxy_preserves_csrf_and_public_origin(): void
    {
        putenv('ZJMF_TRUSTED_PROXIES=192.0.2.0/24,*,198.51.100.2/999');
        try {
            config(['trustedproxy' => require config_path('trustedproxy.php')]);
        } finally {
            putenv('ZJMF_TRUSTED_PROXIES');
        }
        $this->assertSame(['192.0.2.0/24'], config('trustedproxy.proxies'));
        $headers = [
            'X-Forwarded-Proto' => 'https',
            'X-Forwarded-Host' => 'billing.example.test',
            'X-Forwarded-Port' => '443',
            'Origin' => 'https://billing.example.test',
            'Referer' => 'https://billing.example.test/admin/',
            'Sec-Fetch-Site' => 'same-origin',
            'X-CSRF-TOKEN' => self::TOKEN,
        ];
        $this->withServerVariables(['REMOTE_ADDR' => '192.0.2.16'])
            ->postJson('http://internal.example.test/api/upgrade/checkupdatecopy', [], $headers)
            ->assertOk()->assertJsonPath('status', 501);
        $this->withServerVariables(['REMOTE_ADDR' => '192.0.2.16'])
            ->postJson('http://internal.example.test/api/upgrade/checkupdatecopy', [], array_replace($headers, [
                'Origin' => 'https://other.example.test',
            ]))->assertStatus(419);
        $this->withServerVariables(['REMOTE_ADDR' => '198.51.100.2'])
            ->postJson('http://internal.example.test/api/upgrade/checkupdatecopy', [], $headers)->assertStatus(419);
    }

    public function test_openapi_demands_explicit_authorization_even_with_a_valid_browser_cookie(): void
    {
        Schema::create('clients', function (Blueprint $table): void {
            $table->id();
            $table->unsignedTinyInteger('status');
        });
        DB::table('clients')->insert(['id' => 7, 'status' => 1]);
        $token = ClientJwt::encode([
            'userinfo' => ['id' => 7, 'username' => 'csrf-client'],
            'nbf' => time() - 1, 'exp' => time() + 300, 'ip' => '127.0.0.1',
        ]);
        Cache::put('client_user_login_token_'.$token, 7);

        $_COOKIE['client_fixture_token'] = $token;
        try {
            foreach (['openapi'] as $prefix) {
                $this->putJson('/'.$prefix.'/password', [], ['Origin' => 'https://external.example.test'])
                    ->assertOk()->assertJsonPath('status', 405);
                $this->putJson('/'.$prefix.'/password', [], ['Authorization' => 'Bearer '.$token])
                    ->assertOk()->assertJsonPath('status', 400);
            }
        } finally {
            unset($_COOKIE['client_fixture_token']);
        }
    }

    public function test_web_get_bootstraps_the_token_without_exposing_it_to_other_origins(): void
    {
        $this->getJson('/admin/login_page', ['Origin' => 'https://external.example.test'])
            ->assertOk()
            ->assertHeaderMissing('Access-Control-Allow-Origin')
            ->assertCookie('XSRF-TOKEN', self::TOKEN);
    }

    public function test_stateless_api_requests_and_exact_signed_callback_routes_keep_their_protocol(): void
    {
        $this->postJson('/api/host/free')->assertOk()->assertJsonPath('status', 400);
        $callbackRoute = $this->app['router']->getRoutes()->match(
            \Illuminate\Http\Request::create('/admin/async_email_message', 'POST')
        );
        $this->assertContains(\App\Http\Middleware\PreventBrowserRequestForgery::class, $callbackRoute->excludedMiddleware());
        // Only the exact signed callback path is exempt; a sibling action still needs the token.
        // The callback itself echoes a legacy marker and exits, so assert the exemption
        // through the middleware's own except list rather than executing it in-process.
        $middleware = $this->app->make(\App\Http\Middleware\PreventBrowserRequestForgery::class);
        $exempt = (new \ReflectionProperty(\App\Http\Middleware\PreventBrowserRequestForgery::class, 'except'))->getValue($middleware);
        $this->assertContains('gateway/hpj_alipay_pay/index/notifyHandle', $exempt);
        foreach (['epay_alipay', 'epay_bank', 'epay_qqpay', 'epay_usdt', 'epay_wxpay'] as $directory) {
            foreach (['notifyHandle', 'returnHandle'] as $action) {
                $this->assertContains('gateway/'.$directory.'/index/'.$action, $exempt);
            }
        }
        $this->assertNotContains('gateway/hpj_alipay_pay/index/unlistedAction', $exempt);
        $this->post('/gateway/hpj_alipay_pay/index/unlistedAction')->assertStatus(419);
    }
}
