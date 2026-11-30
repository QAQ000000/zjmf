<?php

namespace Tests\Feature;

use App\Services\Client\OAuthFlow;
use App\Services\Client\OAuthProviders;
use App\Support\ClientJwt;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Mockery;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use Tests\Support\ProductEditDatabase;
use Tests\TestCase;

#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class ClientSpaOAuthTest extends TestCase
{
    use ProductEditDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withCredentials();
        $this->createProductEditTables(['configuration', 'clients', 'contacts', 'clients_oauth', 'hook_plugin', 'plugin']);
        DB::table('configuration')->insert(['setting' => 'cookie_clientarea_nmae', 'value' => 'client_spa_oauth_fixture']);
        DB::table('clients')->insert([
            ['id' => 7, 'status' => 1, 'username' => 'Owner', 'email' => 'owner@example.invalid', 'email_remind' => 0, 'is_login_sms_reminder' => 0],
            ['id' => 8, 'status' => 1, 'username' => 'Other', 'email' => 'other@example.invalid', 'email_remind' => 0, 'is_login_sms_reminder' => 0],
        ]);
        DB::table('contacts')->insert(['id' => 41, 'uid' => 7, 'status' => 1, 'permissions' => 'profile']);
        $driver = new class
        {
            public function url(array $params): string
            {
                $state = Str::random(32);
                $_SESSION['oauth_fixture_state'] = $state;

                return 'https://oauth.example.invalid/authorize?state='.$state.'&redirect_uri='.urlencode($params['callback']);
            }

            public function callback(array $params): array|string
            {
                if (($params['client_secret'] ?? '') !== 'private-fixture-secret' || ($params['app_private_key'] ?? '') !== 'private-fixture-key') {
                    return 'unsafe provider configuration';
                }
                if (($_SESSION['oauth_fixture_state'] ?? null) !== ($params['state'] ?? null) || ($params['code'] ?? null) !== 'fixture-code') {
                    return 'invalid';
                }
                unset($_SESSION['oauth_fixture_state']);

                return ['openid' => 'fixture-openid', 'data' => ['username' => 'Fixture profile']];
            }
        };
        $providers = Mockery::mock(OAuthProviders::class);
        $providers->shouldReceive('resolve')->with('fixture')->andReturn([$driver, ['client_secret' => 'private-fixture-secret', 'app_private_key' => 'private-fixture-key']]);
        $this->app->instance(OAuthProviders::class, $providers);
    }

    protected function tearDown(): void
    {
        if (session_status() === PHP_SESSION_ACTIVE) {
            session_write_close();
        }
        unset($_SESSION['client_spa_oauth'], $_SESSION['oauth_fixture_state']);
        parent::tearDown();
    }

    public function test_login_callback_exchanges_one_browser_bound_grant_without_a_jwt_in_the_url(): void
    {
        DB::table('clients_oauth')->insert(['uid' => 7, 'type' => 'fixture', 'openid' => 'fixture-openid', 'oauth' => '{}']);
        [$state, $verifier] = $this->begin(false);
        $callback = $this->withUnencryptedCookie(OAuthFlow::COOKIE, $verifier)
            ->get('/oauth/callback/fixture?state='.$state.'&code=fixture-code')->assertRedirect();
        $url = $callback->headers->get('Location');
        $this->assertStringNotContainsString('jwt', $url);
        $this->assertStringStartsWith('http://localhost/client/auth/callback?grant=', $url);
        parse_str(parse_url($url, PHP_URL_QUERY), $query);
        $exchange = $this->postJson('/v1/client/oauth/exchange', ['grant' => $query['grant']])->assertOk()->assertJsonPath('status', 200);
        $claims = ClientJwt::decode($exchange->json('jwt'));
        $this->assertSame(7, $claims->userinfo->id);
        $this->assertSame('session', $claims->userinfo->credential_type);
        $this->postJson('/v1/client/oauth/exchange', ['grant' => $query['grant']])->assertForbidden();
        $this->get('/oauth/callback/fixture?state='.$state.'&code=fixture-code')->assertForbidden();
    }

    public function test_binding_uses_the_verified_bearer_even_when_the_old_login_cookie_names_another_account(): void
    {
        $_COOKIE['client_spa_oauth_fixture'] = createJwt(['id' => 8, 'username' => 'Stale other account']);
        try {
            $this->withToken(createJwt(['id' => 7, 'username' => 'Owner']));
            [$state, $verifier] = $this->begin(true);
            $this->withUnencryptedCookie(OAuthFlow::COOKIE, $verifier)
                ->get('/oauth/callback/fixture?state='.$state.'&code=fixture-code')->assertRedirect();
            $this->assertDatabaseHas('clients_oauth', ['type' => 'fixture', 'uid' => 7, 'openid' => 'fixture-openid']);
            $this->assertDatabaseMissing('clients_oauth', ['uid' => 8]);
        } finally {
            unset($_COOKIE['client_spa_oauth_fixture']);
        }
    }

    public function test_wrong_browser_and_revoked_credentials_cannot_complete_a_binding(): void
    {
        $token = createJwt(['id' => 7, 'username' => 'Owner']);
        $this->withToken($token);
        [$state, $verifier] = $this->begin(true);
        $this->withUnencryptedCookie(OAuthFlow::COOKIE, str_repeat('x', 64))
            ->get('/oauth/callback/fixture?state='.$state.'&code=fixture-code')->assertForbidden();
        Cache::forget('client_user_login_token_'.$token);
        $this->withUnencryptedCookie(OAuthFlow::COOKIE, $verifier)
            ->get('/oauth/callback/fixture?state='.$state.'&code=fixture-code')->assertForbidden();
        $this->assertSame(0, DB::table('clients_oauth')->count());
    }

    public function test_contacts_and_api_credentials_cannot_bind_or_remove_owner_login_providers(): void
    {
        foreach ([['contactid' => 41], ['credential_type' => 'api']] as $claims) {
            $this->withToken(createJwt($claims + ['id' => 7, 'username' => 'Restricted']));
            $this->postJson('/v1/client/oauth-bindings/fixture/authorize')->assertForbidden();
            $this->postJson('/v1/client/oauth-bindings/fixture/unbind')->assertForbidden();
        }
        $this->assertSame(0, DB::table('clients_oauth')->count());
    }

    public function test_unlinked_oauth_identity_requires_an_authenticated_explicit_link(): void
    {
        [$state, $verifier] = $this->begin(false);
        $response = $this->withUnencryptedCookie(OAuthFlow::COOKIE, $verifier)
            ->get('/oauth/callback/fixture?state='.$state.'&code=fixture-code')->assertRedirect();
        parse_str(parse_url($response->headers->get('Location'), PHP_URL_QUERY), $query);
        $exchange = $this->postJson('/v1/client/oauth/exchange', ['grant' => $query['grant']])
            ->assertOk()->assertJsonPath('data.requires_binding', true)->assertJsonMissingPath('jwt');
        $ticket = $exchange->json('data.link_ticket');
        $this->postJson('/v1/client/oauth/link', ['ticket' => $ticket, 'uid' => 7])->assertOk()->assertJsonPath('status', 405);
        $this->withToken(createJwt(['id' => 7, 'username' => 'Owner']))->postJson('/v1/client/oauth/link', ['ticket' => $ticket])
            ->assertOk()->assertJsonPath('status', 200);
        $this->assertDatabaseHas('clients_oauth', ['uid' => 7, 'type' => 'fixture', 'openid' => 'fixture-openid']);
    }

    public function test_callback_cannot_override_provider_configuration_and_rejects_array_codes(): void
    {
        [$state, $verifier] = $this->begin(false);
        $this->withUnencryptedCookie(OAuthFlow::COOKIE, $verifier)
            ->get('/oauth/callback/fixture?state='.$state.'&code[]=fixture-code')->assertStatus(400);
        $this->get('/oauth/callback/fixture?state='.$state.'&code=fixture-code&client_secret=attacker&app_private_key=attacker')
            ->assertRedirect();
        $this->assertArrayNotHasKey('client_spa_oauth', $_SESSION);
    }

    private function begin(bool $binding): array
    {
        $url = $binding ? '/v1/client/oauth-bindings/fixture/authorize' : '/v1/client/oauth/fixture/authorize';
        $response = $this->postJson($url)->assertOk()->assertJsonPath('status', 200);
        parse_str(parse_url($response->json('data.url'), PHP_URL_QUERY), $query);
        $cookies = $response->headers->getCookies();
        $cookie = collect($cookies)->first(fn ($cookie) => $cookie->getName() === OAuthFlow::COOKIE);
        $this->assertNotNull($cookie);
        $this->assertTrue($cookie->isHttpOnly());
        $this->assertSame('lax', $cookie->getSameSite());

        return [$query['state'], $cookie->getValue()];
    }
}
