<?php

namespace Tests\Feature;

use App\Http\Controllers\Home\ViewClientsController;
use App\Services\Security\OAuthRedirectPolicy;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use Tests\Support\ProductEditDatabase;
use Tests\TestCase;

#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class OAuthRedirectPolicyTest extends TestCase
{
    use ProductEditDatabase;

    private const COOKIE = 'oauth_redirect_fixture';
    private const EMAIL = 'callback-client@example.invalid';
    private const PASSWORD = 'Synthetic-callback-2026!';
    private const EXTERNAL = 'https://client.example.invalid/callback?existing=1#result';

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertSame('mysql', DB::connection()->getDriverName());
        $this->assertSame('array', config('cache.default'));
        $this->createProductEditTables(['configuration', 'clients', 'user', 'customfields', 'certifi_person', 'certifi_company']);
        config(['app.url' => 'https://configured.example.invalid', 'database.authcode' => 'callback-fixture',
            'zjmf.jwt_key' => 'synthetic-oauth-callback-signing']);
        foreach (['cookie_clientarea_nmae' => self::COOKIE, 'allow_login_email' => '1', 'allow_login_phone' => '0',
            'captcha_trigger_mode' => 'off', 'second_verify_home' => '0', 'second_verify_action_home' => '',
            'web_url' => 'https://billing.example.invalid/clientarea', 'oauth_redirect_allowlist' => ''] as $key => $value) {
            updateConfiguration($key, $value);
        }
        DB::table('clients')->insert(['id' => 7, 'username' => 'Callback fixture', 'email' => self::EMAIL,
            'phonenumber' => '13800000000', 'password' => cmf_password(self::PASSWORD), 'status' => 1]);
        require_once __DIR__.'/../Fixtures/login_verification_effects.php';
        // Keep the actual route and action; isolate only the unrelated full-page bootstrap/rendering.
        $this->app->bind(ViewClientsController::class, fn () => new class extends ViewClientsController {
            public function __construct() {}
            public function view($template, $data = [], $config = []) { return compact('template', 'data'); }
        });
        $this->withoutExceptionHandling();
        $this->withoutDeprecationHandling();
    }

    protected function tearDown(): void
    {
        unset($_COOKIE[self::COOKIE]);
        parent::tearDown();
    }

    public static function blockedTargets(): array
    {
        return [
            'unlisted origin' => ['https://unlisted.example.invalid/callback'],
            'different scheme' => ['http://billing.example.invalid/callback'],
            'different port' => ['https://billing.example.invalid:8443/callback'],
            'subdomain' => ['https://nested.billing.example.invalid/callback'],
            'host suffix' => ['https://billing.example.invalid.other.invalid/callback'],
            'network path' => ['//billing.example.invalid/callback'],
            'relative path' => ['/callback'],
            'non-http scheme' => ['ftp://billing.example.invalid/callback'],
            'credentials' => ['https://user:pass@billing.example.invalid/callback'],
            'backslash' => ['https://billing.example.invalid\\callback'],
            'control character' => ["https://billing.example.invalid/callback\n"],
            'empty' => [''],
            'array' => [['https://billing.example.invalid/callback']],
            'number' => [123],
        ];
    }

    #[DataProvider('blockedTargets')]
    public function test_only_absolute_trusted_http_callback_urls_are_accepted(mixed $target): void
    {
        $this->assertNull(app(OAuthRedirectPolicy::class)->allowed($target));
    }

    public function test_default_same_origin_is_derived_from_the_configured_site_not_the_request_host(): void
    {
        $policy = app(OAuthRedirectPolicy::class);
        $callback = 'https://billing.example.invalid/other/path?query=1#section';
        $this->assertSame($callback, (string) $policy->allowed($callback));
        $this->assertNotNull($policy->allowed('HTTPS://BILLING.EXAMPLE.INVALID:443/callback'));
        $this->assertNull($policy->allowed('https://configured.example.invalid/callback'));
        $this->withServerVariables(['HTTP_HOST' => 'unlisted.example.invalid']);
        $this->postJson('/api/oauth/accountGetAccessToken', ['redirect_url' => 'https://unlisted.example.invalid/callback'])
            ->assertOk()->assertJsonPath('status', 400);
        $this->assertSame([], $this->credentialCache());
    }

    public function test_absent_site_url_uses_only_the_configured_application_origin(): void
    {
        updateConfiguration('web_url', '');
        $policy = app(OAuthRedirectPolicy::class);
        $this->assertNotNull($policy->allowed('https://configured.example.invalid/callback'));
        $this->assertNull($policy->allowed('https://billing.example.invalid/callback'));
        config(['app.url' => '']);
        $this->assertNull($policy->allowed('https://configured.example.invalid/callback'));
    }

    public function test_external_callbacks_require_an_exact_normalized_allowlist_entry(): void
    {
        updateConfiguration('oauth_redirect_allowlist', self::EXTERNAL);
        $policy = app(OAuthRedirectPolicy::class);
        $this->assertSame(self::EXTERNAL, (string) $policy->allowed(self::EXTERNAL));
        $this->assertNotNull($policy->allowed('HTTPS://CLIENT.EXAMPLE.INVALID:443/callback?existing=1#result'));
        foreach (['http://client.example.invalid/callback?existing=1#result',
            'https://client.example.invalid:8443/callback?existing=1#result',
            'https://client.example.invalid/other?existing=1#result',
            'https://client.example.invalid/callback?existing=2#result',
            'https://nested.client.example.invalid/callback?existing=1#result'] as $target) {
            $this->assertNull($policy->allowed($target), $target);
        }
        $this->assertNotNull($policy->allowed('https://billing.example.invalid/default-callback'));
    }

    public function test_allowlist_normalization_deduplicates_entries_and_rejects_invalid_configuration(): void
    {
        $policy = app(OAuthRedirectPolicy::class);
        $this->assertSame("https://client.example.invalid/callback\nhttp://other.example.invalid/callback",
            $policy->normalizeAllowlist("  HTTPS://CLIENT.EXAMPLE.INVALID:443/callback  \r\n\nhttps://client.example.invalid/callback\nhttp://other.example.invalid:80/callback"));
        $this->assertSame('', $policy->normalizeAllowlist(''));
        foreach (['https://*.example.invalid/callback', '//client.example.invalid/callback',
            'https://client.example.invalid/callback' . "\n" . 'invalid', ['https://client.example.invalid/callback']] as $value) {
            try {
                $policy->normalizeAllowlist($value);
                $this->fail('Invalid callback configuration must be rejected.');
            } catch (\InvalidArgumentException) {
                $this->addToAssertionCount(1);
            }
        }
    }

    public function test_token_is_added_to_the_query_before_the_fragment_and_replaces_old_token_values(): void
    {
        $policy = app(OAuthRedirectPolicy::class);
        $uri = $policy->allowed('https://billing.example.invalid/callback?keep=a%20b&access_token=old#result');
        $this->assertNotNull($uri);
        $callback = $policy->withAccessToken($uri, str_repeat('a', 32));
        $this->assertSame('result', parse_url($callback, PHP_URL_FRAGMENT));
        parse_str(parse_url($callback, PHP_URL_QUERY), $query);
        $this->assertSame(['keep' => 'a b', 'access_token' => str_repeat('a', 32)], $query);
        $this->assertStringNotContainsString('access_token=old', $callback);
    }

    public static function grantEntrypoints(): array
    {
        return ['interactive API' => ['accountGetAccessToken'], 'automatic API' => ['automaticGetAccessToken'],
            'web form' => ['loginAccessToken']];
    }

    #[DataProvider('grantEntrypoints')]
    public function test_untrusted_callback_is_rejected_before_login_or_token_issuance(string $entrypoint): void
    {
        $jwt = $this->sessionCredential();
        $challenge = $this->getJson('/api/oauth/logined')->assertOk()->json('data.authorize_json_web_token');
        $before = $this->credentialCache();
        $stored = DB::table('clients')->where('id', 7)->first();
        $payload = ['email' => self::EMAIL, 'password' => self::PASSWORD,
            'redirect_url' => 'https://unlisted.example.invalid/callback', 'authorize_json_web_token' => $challenge];
        if ($entrypoint === 'loginAccessToken') {
            $this->post('/loginAccessToken', $payload)->assertStatus(400);
        } else {
            $this->postJson('/api/oauth/'.$entrypoint, $payload)->assertOk()->assertJsonPath('status', 400)
                ->assertJsonPath('data', [])->assertJsonMissingPath('data.redirect_url');
        }
        $after = DB::table('clients')->where('id', 7)->first();
        $this->assertSame($stored->password, $after->password);
        $this->assertSame($stored->lastlogin, $after->lastlogin);
        $this->assertSame($before, $this->credentialCache());
        $this->assertSame($jwt, $_COOKIE[self::COOKIE]);
        $this->assertNull(session('user'));
    }

    public function test_web_get_rejects_an_untrusted_callback_without_rendering_a_login_form(): void
    {
        $this->get('/loginAccessToken?'.http_build_query(['redirect_url' => 'https://unlisted.example.invalid/callback']))
            ->assertStatus(400)->assertDontSee('loginaccesstoken');
        $this->assertSame([], $this->credentialCache());
    }

    #[DataProvider('grantEntrypoints')]
    public function test_listed_callbacks_keep_real_authorization_and_query_fragment_contracts(string $entrypoint): void
    {
        updateConfiguration('oauth_redirect_allowlist', self::EXTERNAL);
        $payload = ['redirect_url' => self::EXTERNAL, 'email' => self::EMAIL, 'password' => self::PASSWORD];
        if ($entrypoint === 'automaticGetAccessToken') {
            $jwt = $this->sessionCredential();
            $payload['authorize_json_web_token'] = $this->getJson('/api/oauth/logined')->assertOk()->json('data.authorize_json_web_token');
        }
        if ($entrypoint === 'loginAccessToken') {
            $response = $this->post('/loginAccessToken', $payload)->assertRedirect();
            $callback = $response->headers->get('Location');
        } else {
            $callback = $this->postJson('/api/oauth/'.$entrypoint, $payload)->assertOk()
                ->assertJsonPath('status', 200)->json('data.redirect_url');
        }
        $this->assertSame('https', parse_url($callback, PHP_URL_SCHEME));
        $this->assertSame('client.example.invalid', parse_url($callback, PHP_URL_HOST));
        $this->assertSame('/callback', parse_url($callback, PHP_URL_PATH));
        $this->assertSame('result', parse_url($callback, PHP_URL_FRAGMENT));
        parse_str(parse_url($callback, PHP_URL_QUERY), $query);
        $this->assertSame('1', $query['existing']);
        $this->assertMatchesRegularExpression('/^[a-f0-9]{32}$/', $query['access_token']);
        $grant = Cache::get('oauth_access_token_'.$query['access_token']);
        $this->assertSame(7, $grant['uid']);
        $this->assertTrue($grant['session_based']);
        if ($entrypoint === 'automaticGetAccessToken') {
            $this->assertSame(md5($jwt), $query['access_token']);
        } else {
            $this->assertGreaterThan(0, DB::table('clients')->where('id', 7)->value('lastlogin'));
        }
    }

    private function sessionCredential(): string
    {
        $jwt = createJwt(['id' => 7, 'username' => 'Callback fixture'],
            clientPassword: DB::table('clients')->where('id', 7)->value('password'));
        $_COOKIE[self::COOKIE] = $jwt;
        return $jwt;
    }

    private function credentialCache(): array
    {
        return array_filter(Cache::getStore()->all(), static fn (string $key): bool =>
            str_starts_with($key, 'client_user_login_token_') || str_starts_with($key, 'oauth_'), ARRAY_FILTER_USE_KEY);
    }
}
