<?php

namespace Tests\Feature;

use App\Services\PluginManager;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Support\ProductEditDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use Tests\TestCase;

#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
class ClientLogoutTest extends TestCase
{
    use ProductEditDatabase;

    private const COOKIE = 'logout_fixture';
    private const LEGACY_COOKIE = 'OrfLcI2IqQItv0vS';
    private const CSRF = 'logout-fixture-csrf';

    protected function setUp(): void
    {
        parent::setUp();
        Schema::create('configuration', function (Blueprint $table): void {
            $table->string('setting')->primary();
            $table->text('value');
        });
        DB::table('configuration')->insert([
            ['setting' => 'cookie_clientarea_nmae', 'value' => self::COOKIE],
            ['setting' => 'domain', 'value' => 'http://localhost'],
        ]);
        $this->withSession(['_token' => self::CSRF, 'user' => ['id' => 7], 'ADMIN_ID' => 9]);
        $this->app->instance('env', 'local');
    }

    protected function tearDown(): void
    {
        unset($_COOKIE[self::COOKIE]);
        parent::tearDown();
    }

    public static function cookieDomains(): iterable
    {
        yield 'host-only' => [null];
        yield 'configured domain and host-only' => ['.example.test'];
    }

    #[DataProvider('cookieDomains')]
    public function test_logout_requires_csrf_and_revokes_cookie_and_header_credentials(?string $domain): void
    {
        config(['database.domain_cookie' => $domain, 'session.domain' => '.session.example.test']);
        $cookieJwt = createJwt(['id' => 7, 'username' => 'Cookie client']);
        $headerJwt = createJwt(['id' => 7, 'username' => 'Header client']);
        $otherJwt = createJwt(['id' => 8, 'username' => 'Another client']);
        $_COOKIE[self::COOKIE] = $cookieJwt;

        $this->mock(PluginManager::class)
            ->shouldReceive('hook')->with('client_logout', ['uid' => 7])->once()->andReturn([]);

        $headers = ['Authorization' => 'JWT '.$headerJwt];
        $this->post('/logout', [], $headers)->assertStatus(419);
        $this->post('/logout', ['_token' => self::CSRF], $headers + ['Origin' => 'https://other.example.test'])
            ->assertStatus(419);
        $this->assertSame(7, Cache::get('client_user_login_token_'.$cookieJwt));
        $this->assertSame(7, Cache::get('client_user_login_token_'.$headerJwt));

        $logout = $this->post('/logout', ['_token' => self::CSRF], $headers)
            ->assertRedirect('/login')->assertSessionMissing('user')->assertSessionHas('ADMIN_ID', 9);
        $this->assertStringContainsString('no-store', $logout->headers->get('Cache-Control'));
        $this->assertStringContainsString('private', $logout->headers->get('Cache-Control'));
        $expired = [];
        foreach ($logout->headers->getCookies() as $cookie) {
            if (in_array($cookie->getName(), [self::COOKIE, self::LEGACY_COOKIE], true)) {
                $this->assertTrue($cookie->isCleared());
                $this->assertSame('/', $cookie->getPath());
                $expired[$cookie->getName()][] = $cookie->getDomain();
            }
        }
        foreach ([self::COOKIE, self::LEGACY_COOKIE] as $name) {
            $this->assertEqualsCanonicalizing($domain ? [null, $domain] : [null], $expired[$name]);
        }

        // Replay the original credentials even though the browser was told to delete its cookies.
        $this->assertNull(Cache::get('client_user_login_token_'.$cookieJwt));
        $this->assertNull(Cache::get('client_user_login_token_'.$headerJwt));
        $this->assertSame(8, Cache::get('client_user_login_token_'.$otherJwt));
        $this->get('/clientarea', $headers)->assertRedirect('/login');
    }

    public function test_legacy_logout_url_requires_confirmation_before_revoking_the_token(): void
    {
        $jwt = createJwt(['id' => 7, 'username' => 'Legacy client']);
        $_COOKIE[self::COOKIE] = $jwt;

        $this->get('/userlogout')
            ->assertOk()
            ->assertSee('<form action="/logout" method="post">', false)
            ->assertSee('name="_token"', false);
        $this->assertSame(7, Cache::get('client_user_login_token_'.$jwt));

        $this->mock(PluginManager::class)
            ->shouldReceive('hook')->with('client_logout', ['uid' => 7])->once()->andReturn([]);
        $this->post('/logout', ['_token' => self::CSRF])->assertRedirect('/login');
        $this->assertNull(Cache::get('client_user_login_token_'.$jwt));
    }

    public static function apiLogoutCredentials(): iterable
    {
        yield 'cookie only' => [true, null];
        yield 'cookie takes precedence' => [true, 'prefixed'];
        yield 'header with prefix' => [false, 'prefixed'];
        yield 'bare JWT header' => [false, 'bare'];
    }

    #[DataProvider('apiLogoutCredentials')]
    public function test_api_logout_revokes_the_credential_used_to_authenticate(bool $useCookie, ?string $headerMode): void
    {
        $this->createProductEditTables(['activity_log', 'clients']);
        $this->withSession(['ADMIN_ID' => 0]);
        DB::table('clients')->insert(['id' => 7, 'status' => 1, 'username' => 'logout-client']);
        $cookieJwt = createJwt(['id' => 7, 'username' => 'Cookie client']);
        $headerJwt = createJwt(['id' => 7, 'username' => 'Header client']);
        if ($useCookie) {
            $_COOKIE[self::COOKIE] = $cookieJwt;
        }
        $headers = match ($headerMode) {
            'prefixed' => ['Authorization' => 'JWT '.$headerJwt],
            'bare' => ['Authorization' => $headerJwt],
            default => [],
        };

        $this->mock(PluginManager::class)
            ->shouldReceive('hook')->with('user_action_log', [])->once()->andReturn([])
            ->shouldReceive('hook')->with('log_activity', \Mockery::type('array'))->once()->andReturn([])
            ->shouldReceive('hook')->with('client_logout', ['uid' => 7])->once()->andReturn([]);
        $this->postJson('/logOut', ['_token' => self::CSRF], $headers)->assertOk()->assertJsonPath('status', 200);
        $this->assertNull(Cache::get('client_user_login_token_'.($useCookie ? $cookieJwt : $headerJwt)));
        $this->assertSame(7, Cache::get('client_user_login_token_'.($useCookie ? $headerJwt : $cookieJwt)));
        $this->assertDatabaseCount('activity_log', 1);
        $this->postJson('/logOut', ['_token' => self::CSRF], $headers)->assertOk()->assertJsonPath('status', 405);
    }
}
