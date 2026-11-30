<?php

namespace Tests\Feature;

use App\Http\Controllers\OpenApi\LoginController;
use App\Http\Middleware\ClientCheck;
use App\Http\Middleware\RequireContactPermission;
use App\Jobs\SendMailJob;
use App\Services\Logic\Email;
use App\Support\ClientJwt;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Route;
use Mockery;
use Tests\Support\ProductEditDatabase;
use Tests\TestCase;

final class ClientSpaApiTest extends TestCase
{
    use ProductEditDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->createProductEditTables([
            'configuration', 'clients', 'contacts', 'currencies', 'system_message', 'hook_plugin', 'plugin',
            'menu_active', 'menus', 'nav', 'host', 'ticket', 'invoices', 'customfields', 'user',
            'activity_log', 'nav_group', 'nav_group_user', 'products', 'client_groups', 'accounts', 'certifi_person', 'certifi_company',
        ]);
        config(['zjmf.jwt_key' => 'client-spa-test-signing-key-only', 'database.authcode' => 'client-spa-auth-fixture']);
        DB::table('configuration')->insert([
            ['setting' => 'company_name', 'value' => 'SPA Fixture'],
            ['setting' => 'cookie_clientarea_nmae', 'value' => 'client_spa_fixture'],
            ['setting' => 'allow_login_email', 'value' => '1'],
            ['setting' => 'allow_register_email', 'value' => '1'],
            ['setting' => 'allow_login_register', 'value' => '0'],
            ['setting' => 'is_captcha', 'value' => '0'],
            ['setting' => 'private_gateway_secret', 'value' => 'must-not-be-exposed'],
        ]);
        DB::table('currencies')->insert(['id' => 1, 'code' => 'CNY', 'prefix' => '¥', 'suffix' => '元', 'default' => 1]);
        DB::table('clients')->insert([
            ['id' => 7, 'username' => 'Current customer', 'email' => 'client@example.invalid', 'currency' => 1, 'status' => 1,
                'password' => cmf_password('Fixture-pass-123'), 'credit' => 20, 'api_password' => 'secret-owner-api',
                'email_remind' => 0, 'is_login_sms_reminder' => 0],
            ['id' => 8, 'username' => 'Other customer', 'email' => 'other@example.invalid', 'currency' => 1, 'status' => 1,
                'password' => '', 'credit' => 99, 'api_password' => 'other-owner-api',
                'email_remind' => 0, 'is_login_sms_reminder' => 0],
        ]);
        DB::table('contacts')->insert(['id' => 41, 'uid' => 7, 'username' => 'Product-contact', 'email' => 'contact@example.invalid',
            'password' => cmf_password('Fixture-pass-123'), 'status' => 1, 'permissions' => 'products']);
        DB::table('system_message')->insert(array_map(static fn ($row) => $row + ['content' => '', 'read_time' => 0], [
            ['id' => 71, 'uid' => 7, 'title' => 'Mine', 'content' => '<script>must remain data</script>', 'type' => 1],
            ['id' => 72, 'uid' => 7, 'title' => 'Read', 'type' => 2, 'read_time' => 1],
            ['id' => 73, 'uid' => 8, 'title' => 'Other account', 'type' => 1],
        ]));
        DB::table('invoices')->insert(array_map(static fn ($row) => $row + ['total' => 0, 'is_delete' => 0], [
            ['id' => 81, 'uid' => 7, 'invoice_num' => 'mine', 'total' => 12.5, 'status' => 'Unpaid', 'type' => 'product'],
            ['id' => 82, 'uid' => 8, 'invoice_num' => 'private', 'total' => 99, 'status' => 'Unpaid', 'type' => 'product'],
            ['id' => 83, 'uid' => 7, 'invoice_num' => 'deleted', 'is_delete' => 1, 'status' => 'Unpaid', 'type' => 'product'],
        ]));
        DB::table('host')->insert(['id' => 91, 'uid' => 7, 'domainstatus' => 'Active']);
    }

    public function test_public_bootstrap_is_explicitly_projected_and_cookie_does_not_authenticate_the_api(): void
    {
        $_COOKIE['client_spa_fixture'] = $this->token();
        try {
            $response = $this->getJson('/v1/client/bootstrap?uid=7&contactid=0')->assertOk()
                ->assertJsonPath('status', 200)->assertJsonPath('data.site.name', 'SPA Fixture')
                ->assertJsonPath('data.auth.authenticated', false)->assertJsonPath('data.user', null)
                ->assertJsonPath('data.auth.permissions', [])->assertJsonPath('data.unread.total', 0);
            $this->assertStringNotContainsString('must-not-be-exposed', $response->getContent());
            $this->assertStringContainsString('no-store', (string) $response->headers->get('Cache-Control'));
        } finally {
            unset($_COOKIE['client_spa_fixture']);
        }
    }

    public function test_bootstrap_uses_bearer_identity_does_not_leak_keys_and_aggregates_unread_once(): void
    {
        DB::enableQueryLog();
        $response = $this->withToken($this->token())->getJson('/v1/client/bootstrap?uid=8')->assertOk()
            ->assertJsonPath('data.user.id', 7)->assertJsonPath('data.user.credit', '20')
            ->assertJsonPath('data.unread.total', 1)->assertJsonPath('data.currency.code', 'CNY');
        $this->assertStringNotContainsString('secret-owner-api', $response->getContent());
        $this->assertStringNotContainsString('password', $response->getContent());
        $this->assertCount(1, array_filter(DB::getQueryLog(), static fn ($query) => preg_match('/^select\b.*\bfrom ["`]?system_message\b/i', $query['query']) === 1));
    }

    public function test_contact_summary_and_dashboard_respect_server_permissions_and_recheck_contact_state(): void
    {
        $this->withToken($this->token(41))->getJson('/v1/client/bootstrap?contactid=0')->assertOk()
            ->assertJsonPath('data.auth.permissions', ['products'])->assertJsonPath('data.user.credit', null)
            ->assertJsonPath('data.user.email', '');
        $this->getJson('/v1/client/dashboard')->assertOk()->assertJsonPath('data.balance', null)
            ->assertJsonPath('data.tickets', null)->assertJsonPath('data.unpaid', null)
            ->assertJsonPath('data.hosts.0.total', 1);
        DB::table('contacts')->where('id', 41)->update(['status' => 0]);
        $this->getJson('/v1/client/bootstrap')->assertForbidden()->assertJsonPath('status', 403);
    }

    public function test_invoice_and_message_lists_cannot_use_other_customer_ids(): void
    {
        $this->withToken($this->token())->getJson('/v1/client/invoices?uid=8')->assertOk()
            ->assertJsonPath('data.total', 1)->assertJsonPath('data.list.0.id', 81);
        $this->getJson('/v1/client/messages?uid=8')->assertOk()->assertJsonPath('data.total', 2)
            ->assertJsonMissing(['title' => 'Other account']);
        $this->putJson('/v1/client/messages/73/read')->assertNotFound();
        $this->deleteJson('/v1/client/messages/73')->assertNotFound();
        $this->assertDatabaseHas('system_message', ['id' => 73, 'read_time' => 0, 'delete_time' => 0]);
        $this->putJson('/v1/client/messages/71/read')->assertOk()->assertJsonPath('status', 200);
        $this->getJson('/v1/client/bootstrap')->assertOk()->assertJsonPath('data.unread.total', 0);
    }

    public function test_contact_without_invoice_permission_is_denied_before_business_writes(): void
    {
        DB::enableQueryLog();
        $this->withToken($this->token(41))->getJson('/v1/client/invoices?uid=8')->assertOk()->assertJsonPath('status', 403);
        $writes = array_filter(DB::getQueryLog(), static fn ($query) => preg_match('/^(?:insert|update|delete)\b/i', $query['query']));
        $this->assertSame([], $writes);
    }

    public function test_logout_revokes_only_the_current_bearer_token(): void
    {
        $token = $this->token();
        $other = createJwt(['id' => 8, 'username' => 'Other customer']);
        $this->withToken($token)->postJson('/v1/client/logout')->assertOk()->assertJsonPath('status', 200);
        $this->assertFalse(Cache::has('client_user_login_token_'.$token));
        $this->assertTrue(Cache::has('client_user_login_token_'.$other));
        $this->getJson('/v1/client/dashboard')->assertOk()->assertJsonPath('status', 405);
    }

    public function test_cross_origin_requests_are_rejected_without_permissive_cors_headers(): void
    {
        $token = $this->token();
        $response = $this->withToken($token)->withHeader('Origin', 'https://outside.example.invalid')
            ->postJson('/v1/client/logout')->assertForbidden();
        $this->assertFalse($response->headers->has('Access-Control-Allow-Credentials'));
        $this->assertFalse($response->headers->has('Access-Control-Allow-Origin'));
        $this->assertTrue(Cache::has('client_user_login_token_'.$token));
    }

    public function test_auth_configuration_without_captcha_has_stable_json_and_shapes_are_validated(): void
    {
        $this->getJson('/v1/client/login')->assertOk()->assertJsonPath('data.login_email.captcha', 0)->assertJsonPath('data.Oauth', []);
        $this->getJson('/v1/client/register')->assertOk()->assertJsonPath('data.register_email.captcha', 0);
        $this->getJson('/v1/client/pwreset')->assertOk()->assertJsonPath('data.pwreset_email.captcha', 0);
        foreach ([['email' => 'invalid'], ['email' => ['email' => []]], ['email' => [], 'phone' => []]] as $body) {
            $this->postJson('/v1/client/login', $body)->assertOk()->assertJsonPath('status', 400);
        }
        $this->assertSame(0, app(LoginController::class)->getSalerId(0));
    }

    public function test_contact_email_login_issues_scoped_bearer_and_never_promotes_to_owner(): void
    {
        $response = $this->postJson('/v1/client/login', ['email' => ['email' => 'contact@example.invalid', 'password' => 'Fixture-pass-123']])
            ->assertOk()->assertJsonPath('status', 200);
        $claims = ClientJwt::decode($response->json('jwt'));
        $this->assertSame(41, $claims->userinfo->contactid);
        $this->assertSame(7, $claims->userinfo->id);
        $this->withToken($response->json('jwt'))->getJson('/v1/client/bootstrap')->assertOk()
            ->assertJsonPath('data.auth.permissions', ['products']);
    }

    public function test_main_account_login_uses_the_existing_workflow_and_password_change_credential(): void
    {
        $response = $this->postJson('/v1/client/login', ['email' => ['email' => 'client@example.invalid', 'password' => 'Fixture-pass-123']])
            ->assertOk()->assertJsonPath('status', 200);
        $claims = ClientJwt::decode($response->json('jwt'));
        $this->assertSame('session', $claims->userinfo->credential_type);
        $this->withToken($response->json('jwt'))->getJson('/v1/client/bootstrap')->assertOk()->assertJsonPath('data.user.id', 7);
    }

    public function test_client_routes_keep_existing_api_prefixes_and_explicit_contact_middlewares(): void
    {
        $routes = Route::getRoutes();
        foreach (['v1/hosts', 'openapi/hosts', 'v1/client/hosts'] as $uri) {
            $route = collect($routes->getRoutes())->first(fn ($route) => $route->uri() === $uri && in_array('GET', $route->methods()));
            $this->assertNotNull($route);
            $this->assertContains($uri === 'v1/client/hosts' ? ClientCheck::class : 'zjmf.check', $route->middleware());
            $this->assertContains(RequireContactPermission::class.':products', $route->middleware());
        }
        $this->withToken($this->token(41))->getJson('/v1/client/security/api-key')->assertOk()->assertJsonPath('status', 403);
    }

    public function test_client_code_sender_never_trusts_submitted_uid_or_unsupported_actions(): void
    {
        $mail = Mockery::mock(Email::class);
        $mail->shouldNotReceive('sendEmailCode');
        $this->app->instance(Email::class, $mail);
        $this->postJson('/v1/client/code', ['action' => 'bind_email', 'type' => 'email', 'account' => 'new@example.invalid', 'uid' => 7])
            ->assertOk()->assertJsonPath('status', 405);
        $this->postJson('/v1/client/code', ['action' => 'unsupported', 'type' => 'email', 'account' => 'client@example.invalid', 'uid' => 7])
            ->assertOk()->assertJsonPath('status', 400);
        $this->postJson('/v1/client/code', ['action' => 'register_phone', 'type' => 'email', 'account' => 'client@example.invalid', 'uid' => 7])
            ->assertOk()->assertJsonPath('status', 400);
    }

    public function test_second_verification_delivery_consumption_and_login_replay_are_consistent(): void
    {
        DB::table('configuration')->insert([
            ['setting' => 'second_verify_home', 'value' => '1'],
            ['setting' => 'second_verify_action_home', 'value' => 'login'],
            ['setting' => 'second_verify_action_home_type', 'value' => 'email'],
        ]);
        DB::table('clients')->where('id', 7)->update(['second_verify' => 1]);
        $delivered = null;
        $mail = Mockery::mock(Email::class);
        $mail->shouldReceive('sendEmailCode')->once()->withArgs(function ($account, $code) use (&$delivered) {
            $delivered = $code;

            return $account === 'client@example.invalid';
        })->andReturn(['status' => 'success']);
        $this->app->instance(Email::class, $mail);
        $login = ['email' => ['email' => 'client@example.invalid', 'password' => 'Fixture-pass-123']];
        $this->postJson('/v1/client/login', $login)->assertOk()->assertJsonPath('status', 400)
            ->assertJsonPath('msg.second_verify.0.name', 'email');
        $this->postJson('/v1/client/code', ['action' => 'second_email', 'type' => 'email', 'account' => 'client@example.invalid'])
            ->assertOk()->assertJsonPath('status', 200);
        $this->assertIsString($delivered);
        $this->postJson('/v1/client/second_verify', ['account' => 'client@example.invalid', 'code' => $delivered])
            ->assertOk()->assertJsonPath('status', 200);
        $this->postJson('/v1/client/second_verify', ['account' => 'client@example.invalid', 'code' => $delivered])
            ->assertOk()->assertJsonPath('status', 400);
        $this->postJson('/v1/client/login', $login)->assertOk()->assertJsonPath('status', 200);
        $this->assertFalse(Cache::has('verification_successclient@example.invalid'));
        $this->postJson('/v1/client/login', $login)->assertOk()->assertJsonPath('status', 400);
    }

    public function test_credit_limit_with_zero_limit_and_security_flags_have_stable_json(): void
    {
        $this->withToken($this->token())->getJson('/v1/client/credit-limit')->assertOk()
            ->assertJsonPath('data.user.credit_limit_used_percent', 0)->assertJsonPath('data.user.credit_limit_balance', '0.00');
        $this->getJson('/v1/client/security')->assertOk()->assertJsonPath('data.has_password', true)
            ->assertJsonPath('data.can_change_password', true)->assertJsonMissingPath('data.password');
    }

    public function test_contacts_can_revoke_all_permissions_without_clearing_omitted_fields(): void
    {
        $this->withToken($this->token())->postJson('/v1/client/contacts', ['cid' => 41, 'email' => 'contact@example.invalid', 'permissions' => []])
            ->assertOk()->assertJsonPath('status', 200);
        $this->assertDatabaseHas('contacts', ['id' => 41, 'username' => 'Product-contact', 'permissions' => '', 'status' => 1]);
        $this->getJson('/v1/client/contacts')->assertOk()->assertJsonPath('data.contact_data.permissions_arr', []);
    }

    public function test_disabled_contact_tokens_are_rejected_before_hooks_or_writes_on_every_client_entry(): void
    {
        DB::table('contacts')->where('id', 41)->update(['status' => 0]);
        $this->withToken($this->token(41));
        DB::enableQueryLog();
        foreach (['bootstrap', 'dashboard', 'messages', 'log/system', 'commerce/cart'] as $path) {
            $this->getJson('/v1/client/'.$path)->assertForbidden()->assertJsonPath('status', 403);
        }
        $this->postJson('/v1/client/logout')->assertForbidden();
        $this->assertSame([], array_filter(DB::getQueryLog(), static fn ($q) => preg_match('/^(insert|update|delete)\b/i', $q['query'])));
    }

    public function test_action_verification_keeps_legacy_consumption_keys_and_never_accepts_failed_delivery(): void
    {
        DB::table('configuration')->insert(['setting' => 'second_verify_action_home_type', 'value' => 'email']);
        $calls = 0;
        $delivered = null;
        $mail = Mockery::mock(Email::class);
        $mail->shouldReceive('sendEmailCode')->twice()->andReturnUsing(function ($account, $code) use (&$calls, &$delivered) {
            $delivered = $code;

            return ['status' => ++$calls === 1 ? 'error' : 'success'];
        });
        $this->app->instance(Email::class, $mail);
        $this->withToken($this->token())->postJson('/v1/client/security/second-verification/send', ['type' => 'email', 'action' => 'get_api_pwd'])
            ->assertOk()->assertJsonPath('status', 400);
        $this->assertFalse(Cache::has('get_api_pwd_client@example.invalid'));
        $this->postJson('/v1/client/security/second-verification/send', ['type' => 'email', 'action' => 'get_api_pwd', 'account' => 'other@example.invalid', 'uid' => 8])
            ->assertOk()->assertJsonPath('status', 200);
        $this->assertSame($delivered, Cache::get('get_api_pwd_client@example.invalid'));
        $this->assertFalse(Cache::has('get_api_pwd_other@example.invalid'));
        $this->getJson('/v1/client/security/second-verification')->assertOk()->assertJsonPath('data.allow_type.0.name', 'email');
    }

    public function test_registration_returns_a_real_bearer_and_queues_notification_without_calling_smtp(): void
    {
        Queue::fake();
        DB::table('configuration')->insert([
            ['setting' => 'shd_allow_email_send_queue', 'value' => '1'],
            ['setting' => 'marketing_emails_opt_in', 'value' => '0'],
        ]);
        $response = $this->postJson('/v1/client/register', ['email' => ['email' => 'new@example.invalid', 'password' => 'Fixture-pass-123']])
            ->assertOk()->assertJsonPath('status', 200);
        $client = DB::table('clients')->where('email', 'new@example.invalid')->first();
        $this->assertNotNull($client);
        $this->assertSame($client->id, ClientJwt::decode($response->json('jwt'))->userinfo->id);
        Queue::assertPushed(SendMailJob::class);
        $this->postJson('/v1/client/register', ['email' => ['email' => 'contact@example.invalid', 'password' => 'Fixture-pass-123']])
            ->assertOk()->assertJsonPath('status', 400);
    }

    public function test_password_reset_consumes_verification_and_revokes_existing_bearer_logins(): void
    {
        $token = ClientJwt::encode(['userinfo' => ['id' => 7, 'username' => 'Owner', 'credential_type' => 'session'],
            'nbf' => time() - 10, 'exp' => time() + 600, 'ip' => '127.0.0.1']);
        Cache::put('client_user_login_token_'.$token, 7, 600);
        Cache::put('verification_code_pwreset_emailclient@example.invalid', '246810', 300);
        $input = ['email' => ['email' => 'client@example.invalid', 'password' => 'New-fixture-pass-123', 'code' => '246810']];
        $this->postJson('/v1/client/pwreset', $input)->assertOk()->assertJsonPath('status', 200);
        $this->assertTrue(cmf_compare_password('New-fixture-pass-123', DB::table('clients')->where('id', 7)->value('password')));
        $this->assertFalse(Cache::has('verification_code_pwreset_emailclient@example.invalid'));
        $this->withToken($token)->getJson('/v1/client/dashboard')->assertOk()->assertJsonPath('status', 405);
        $this->withoutHeader('Authorization')->postJson('/v1/client/pwreset', $input)->assertOk()->assertJsonPath('status', 400);
    }

    private function token(int $contactId = 0): string
    {
        return createJwt(['id' => 7, 'username' => 'Current customer', 'contactid' => $contactId]);
    }
}
