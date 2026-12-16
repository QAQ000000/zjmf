<?php

namespace Tests\Feature;

use App\Http\Controllers\Home\OauthController;
use App\Jobs\SendMailJob;
use App\Services\Security\RegistrationEmailAllowlist;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use mail\digestfixture\DigestfixturePlugin;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use Tests\Support\ProductEditDatabase;
use Tests\TestCase;

final class HomeOauthFirstBindingTest extends TestCase
{
    use ProductEditDatabase;

    private ?array $originalSession = null;

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertSame('array', config('cache.default'));
        $this->assertSame('array', config('session.driver'));
        $this->createProductEditTables([
            'configuration', 'clients', 'clients_oauth', 'currencies', 'plugin', 'hook', 'hook_plugin',
            'activity_log', 'activity_log_home', 'admin_log', 'nav_group', 'nav_group_user', 'affiliates', 'user',
        ]);
        Schema::create('options', fn (Blueprint $table) => $table->string('option_name'));
        foreach ([
            'language' => 'chinese', 'domain' => 'http://localhost',
            'cookie_clientarea_nmae' => 'oauth-first-binding-test', 'clientarea_default_themes' => 'QRuser',
            'sale_reg_setting' => '0', 'affiliate_enabled' => '0', 'marketing_emails_opt_in' => '0',
            'shd_allow_email_send_queue' => '1', 'shd_allow_sms_send' => '0', 'shd_allow_sms_send_global' => '0',
        ] as $key => $value) {
            updateConfiguration($key, $value);
        }
        DB::table('currencies')->insert(['id' => 1, 'code' => 'CNY', 'prefix' => '¥', 'suffix' => '元', 'default' => 1, 'rate' => 1]);
        DB::table('plugin')->insert([
            'module' => 'oauth', 'name' => 'FirstBindingFixture', 'title' => 'Fixture OAuth',
            'status' => 1, 'config' => '{"callback_mode":"bind_email"}',
        ]);

        Bus::fake([SendMailJob::class]);
        $this->originalSession = $_SESSION ?? null;
        $_SESSION = ['oauth' => ['headerLoginUrl' => '/bind', 'headerClientsUrl' => '/clientarea']];
        $controller = (new \ReflectionClass(OauthController::class))->newInstanceWithoutConstructor();
        (new \ReflectionProperty(OauthController::class, 'domain'))->setValue($controller, 'http://localhost');
        $this->app->instance(OauthController::class, $controller);
        $this->withoutExceptionHandling();
        if (!class_exists('oauth\\first_binding_fixture\\FirstBindingFixture', false)) {
            class_alias(FirstBindingOauthProvider::class, 'oauth\\first_binding_fixture\\FirstBindingFixture');
        }
        app(\App\Services\System\DriverLifecycleData::class)->ensure();
    }

    protected function tearDown(): void
    {
        if ($this->originalSession === null) {
            unset($_SESSION);
        } else {
            $_SESSION = $this->originalSession;
        }
        parent::tearDown();
    }

    public static function callbackCases(): array
    {
        return ['first authorization' => [false], 'stale binding' => [true]];
    }

    #[DataProvider('callbackCases')]
    public function test_callback_without_a_current_binding_starts_the_bind_flow(bool $hasStaleBinding): void
    {
        if ($hasStaleBinding) {
            DB::table('clients_oauth')->insert(['type' => 'FirstBindingFixture', 'uid' => 42, 'openid' => 'fixture-openid', 'oauth' => '{}']);
        }

        $this->get('/oauth/callback/FirstBindingFixture')->assertRedirect('/bind');

        $this->assertSame([
            'new_data' => ['username' => 'Fixture profile'],
            'dirName' => 'FirstBindingFixture', 'openid' => 'fixture-openid', 'callbackBind' => 2,
        ], $_SESSION['oauth']);
        $this->assertDatabaseCount('clients_oauth', 0);
        $this->assertDatabaseCount('clients', 0);
    }

    public static function newContactCases(): array
    {
        return [
            'email' => ['email', ['email' => 'first-contact@example.test'], 'registeremailfirst-contact@example.test', 'email', 'first-contact@example.test'],
            'phone' => ['phone', ['phone_code' => '86', 'phone' => '13800138001'], 'registertel13800138001', 'phonenumber', '13800138001'],
        ];
    }

    #[DataProvider('newContactCases')]
    public function test_verified_new_contact_can_register_and_link_the_oauth_identity(
        string $method,
        array $payload,
        string $cacheKey,
        string $column,
        string $value,
    ): void {
        if ($method === 'phone') {
            DB::table('plugin')->where('name', 'FirstBindingFixture')->update(['config' => '{"callback_mode":"bind_mobile"}']);
        }
        $this->get('/oauth/callback/FirstBindingFixture')->assertRedirect('/bind');
        tp_cache($cacheKey, '123456', 60);

        $response = $this->postJson('/oauth/bind_login_'.$method, $payload + ['code' => '123456'])
            ->assertOk()->assertJsonPath('status', 200);

        $client = DB::table('clients')->where($column, $value)->sole();
        $this->assertSame('Fixture profile', $client->username);
        $this->assertSame('', $client->password);
        $this->assertSame(0, (int) $client->sale_id);
        $this->assertSame($client->id, (int) Cache::get('client_user_login_token_'.$response->json('jwt')));
        $this->assertDatabaseHas('clients_oauth', ['type' => 'FirstBindingFixture', 'openid' => 'fixture-openid', 'uid' => $client->id]);
        $this->assertArrayNotHasKey('oauth', $_SESSION);
    }

    public function test_retired_provider_cannot_finish_a_binding_started_before_upgrade(): void
    {
        $_SESSION['oauth'] = ['dirName' => 'qq', 'openid' => 'fixture-openid'];
        tp_cache('registeremailretired@example.test', '123456', 60);

        $this->postJson('/oauth/bind_login_email', ['email' => 'retired@example.test', 'code' => '123456'])
            ->assertOk()->assertJsonPath('status', 400)->assertJsonPath('oauthStatus', 'invalid');

        $this->assertDatabaseEmpty('clients');
        $this->assertDatabaseEmpty('clients_oauth');
        $this->assertArrayNotHasKey('oauth', $_SESSION);
    }

    public function test_disabled_existing_client_cannot_complete_binding(): void
    {
        DB::table('clients')->insert(['email' => 'disabled@example.test', 'status' => 0]);
        $this->get('/oauth/callback/FirstBindingFixture')->assertRedirect('/bind');
        tp_cache('registeremaildisabled@example.test', '123456', 60);

        $this->postJson('/oauth/bind_login_email', ['email' => 'disabled@example.test', 'code' => '123456'])
            ->assertOk()->assertJsonPath('status', 400)->assertJsonMissingPath('jwt');

        $this->assertDatabaseCount('clients', 1);
        $this->assertDatabaseCount('clients_oauth', 0);
    }

    public function test_allowlist_blocks_new_oauth_clients_and_preserves_binding_for_existing_clients(): void
    {
        $this->createProductEditTables(['email_templates', 'email_log']);
        require_once __DIR__.'/../Fixtures/ProductExpiryMailDriver.php';
        DigestfixturePlugin::$sent = [];
        updateConfiguration('email_operator', 'Digestfixture');
        updateConfiguration('shd_allow_email_send', '1');
        updateConfiguration('captcha_trigger_mode', 'off');
        updateConfiguration(RegistrationEmailAllowlist::ENABLED, '1');
        updateConfiguration(RegistrationEmailAllowlist::DOMAINS, 'example.com');
        DB::table('plugin')->insert(['module' => 'mail', 'name' => 'Digestfixture', 'status' => 1, 'config' => '{}']);
        DB::table('email_templates')->insert(['name' => '验证码', 'subject' => 'Fixture code', 'message' => '{CODE}', 'disabled' => 0]);

        $existingEmail = 'legacy@other.test';
        $existing = DB::table('clients')->insertGetId(['email' => $existingEmail, 'username' => 'Existing client', 'status' => 1]);
        $this->get('/oauth/callback/FirstBindingFixture')->assertRedirect('/bind');
        $blockedEmail = 'new@other.test';
        $this->postJson('/oauth/bind_email_send', ['email' => $blockedEmail])->assertOk()
            ->assertJsonPath('status', 400)->assertJsonPath('msg', '该邮箱域名不允许注册');
        $this->assertSame([], DigestfixturePlugin::$sent);
        $this->assertFalse(Cache::has('registeremail'.$blockedEmail));

        tp_cache('registeremail'.$blockedEmail, '123456', 600);
        $this->postJson('/oauth/bind_login_email', ['email' => $blockedEmail, 'code' => '123456'])->assertOk()
            ->assertJsonPath('status', 400)->assertJsonPath('msg', '该邮箱域名不允许注册');
        $this->assertDatabaseCount('clients', 1);
        $this->assertDatabaseEmpty('clients_oauth');
        $this->assertSame('fixture-openid', $_SESSION['oauth']['openid']);

        $this->postJson('/oauth/bind_email_send', ['email' => $existingEmail])->assertOk()->assertJsonPath('status', 200);
        $this->assertSame([$existingEmail], array_column(DigestfixturePlugin::$sent, 'email'));
        $this->postJson('/oauth/bind_login_email', ['email' => $existingEmail, 'code' => tp_cache('registeremail'.$existingEmail)])
            ->assertOk()->assertJsonPath('status', 200);
        $this->assertDatabaseCount('clients', 1);
        $this->assertDatabaseHas('clients_oauth', ['uid' => $existing, 'openid' => 'fixture-openid']);
    }

    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function test_provider_login_mode_creates_and_links_the_first_client(): void
    {
        DB::table('plugin')->where('name', 'FirstBindingFixture')->update(['config' => '{"callback_mode":"login"}']);
        DB::table('clients')->insert(['email' => '', 'username' => 'Existing phone-only client', 'status' => 1]);

        $this->get('/oauth/callback/FirstBindingFixture')->assertRedirect('/clientarea');

        $client = DB::table('clients')->where('username', 'Fixture profile')->sole();
        $this->assertSame('', $client->password);
        $this->assertDatabaseHas('clients_oauth', ['type' => 'FirstBindingFixture', 'openid' => 'fixture-openid', 'uid' => $client->id]);
        $this->assertSame($client->id, (int) Cache::get('client_user_login_token_'.session('user.jwt')));
    }
}

class FirstBindingOauthProvider
{
    public function callback(array $config): array
    {
        return ['openid' => 'fixture-openid', 'callbackBind' => $config['callback_mode'], 'data' => ['username' => 'Fixture profile']];
    }
}
