<?php

namespace Tests\Feature;

use App\Services\Security\RegistrationEmailAllowlist;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\ProductEditDatabase;
use Tests\TestCase;

final class RegistrationEmailAllowlistSettingsTest extends TestCase
{
    use ProductEditDatabase;

    private const READ = '/admin/config_general/register_login_page';
    private const SAVE = '/admin/config_general/register_login';
    private const ENABLED = RegistrationEmailAllowlist::ENABLED;
    private const DOMAINS = RegistrationEmailAllowlist::DOMAINS;

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertSame('mysql', DB::connection()->getDriverName());
        $this->assertIsolatedTestDatabase();
        DB::connection()->setTablePrefix('shd_');
        $this->createProductEditTables(['configuration', 'user', 'user_token', 'role', 'role_user',
            'auth_rule', 'auth_access', 'activity_log', 'admin_log', 'option']);
        $this->createAdmin(1);
        foreach (['cancellation_time' => '1', 'cookie_clientarea_nmae' => 'registration-fixture',
            'allow_register_email' => '1', 'allow_register_wechat' => '1', 'allow_login_wechat' => '1',
            'clients_profoptional' => 'username',
            'login_register_custom_require' => '[{"name":"username","require":1}]'] as $setting => $value) {
            DB::table('configuration')->insert(compact('setting', 'value'));
        }
        $this->withoutExceptionHandling();
        $this->withoutDeprecationHandling();
    }

    public function test_existing_admin_routes_save_and_read_the_normalized_policy(): void
    {
        $defaults = $this->withSession(['ADMIN_ID' => 1])->getJson(self::READ)
            ->assertOk()->assertJsonPath('status', 200)->assertJsonPath('data.'.self::ENABLED, 0);
        $this->assertContains('qq.com', explode("\n", $defaults->json('data.'.self::DOMAINS)));
        $this->assertContains('gmail.com', explode("\n", $defaults->json('data.'.self::DOMAINS)));
        $this->assertNull(DB::table('configuration')->where('setting', self::DOMAINS)->value('value'));

        $this->post(self::SAVE, $this->legacyForm() + [self::ENABLED => '1',
            self::DOMAINS => "@QQ.COM, example.test\r\nqq.com\n"], ['Accept' => 'application/json'])
            ->assertOk()->assertJsonPath('status', 200);
        $this->getJson(self::READ)->assertJsonPath('data.'.self::ENABLED, 1)
            ->assertJsonPath('data.'.self::DOMAINS, "qq.com\nexample.test")
            ->assertJsonPath('data.clients_profoptional_checked', [])
            ->assertJsonPath('data.login_register_custom_require', [])
            ->assertJsonPath('data.allow_register_wechat', 1)
            ->assertJsonPath('data.allow_login_wechat', 1);
        $this->assertStringContainsString('注册邮箱白名单开关', (string) DB::table('activity_log')->value('description'));

        $this->post(self::SAVE, $this->legacyForm(), ['Accept' => 'application/json'])
            ->assertOk()->assertJsonPath('status', 200);
        $this->getJson(self::READ)->assertJsonPath('data.'.self::ENABLED, 1)
            ->assertJsonPath('data.'.self::DOMAINS, "qq.com\nexample.test");
    }

    public function test_both_settings_forms_persist_unchecked_registration_fields_as_optional(): void
    {
        foreach ([self::SAVE, '/admin/config_general/newGeneral'] as $route) {
            $this->withSession(['ADMIN_ID' => 1])->postJson($route, [
                'login_register_custom_require' => [['name' => 'qq'], ['name' => 'username', 'require' => '1']],
            ])->assertOk()->assertJsonPath('status', 200);
            $this->getJson(self::READ)->assertOk()->assertJsonPath('data.login_register_custom_require', [
                ['name' => 'qq', 'require' => '0'], ['name' => 'username', 'require' => '1'],
            ]);
            $this->postJson($route, ['login_register_custom_require' => []])->assertJsonPath('status', 200);
            $this->getJson(self::READ)->assertJsonPath('data.login_register_custom_require', []);
        }
    }

    public function test_disabled_policy_can_be_edited_and_explicitly_cleared(): void
    {
        $this->withSession(['ADMIN_ID' => 1])->postJson(self::SAVE, [self::DOMAINS => 'qq.com'])
            ->assertOk()->assertJsonPath('status', 200);
        $this->postJson(self::SAVE, [self::ENABLED => 1])->assertOk()->assertJsonPath('status', 200);
        $this->postJson(self::SAVE, [self::ENABLED => 0])->assertOk()->assertJsonPath('status', 200);
        $this->getJson(self::READ)->assertJsonPath('data.'.self::ENABLED, 0)
            ->assertJsonPath('data.'.self::DOMAINS, 'qq.com')
            ->assertJsonPath('data.clients_profoptional_checked', ['username']);
        $this->postJson(self::SAVE, [self::DOMAINS => 'example.test'])->assertJsonPath('status', 200);
        $this->getJson(self::READ)->assertJsonPath('data.'.self::DOMAINS, 'example.test');
        $this->postJson(self::SAVE, [self::DOMAINS => ''])->assertJsonPath('status', 200);
        $this->postJson(self::SAVE, [self::ENABLED => 1])->assertJsonPath('status', 400);
        $this->getJson(self::READ)->assertJsonPath('data.'.self::ENABLED, 0)->assertJsonPath('data.'.self::DOMAINS, '');
    }

    public static function invalidPolicies(): array
    {
        return [
            'invalid switch' => [[self::ENABLED => 2]],
            'enabled empty' => [[self::ENABLED => 1, self::DOMAINS => '']],
            'full email' => [[self::DOMAINS => 'user@example.test']],
            'URL' => [[self::DOMAINS => 'https://example.test']],
            'IP' => [[self::DOMAINS => '192.0.2.1']],
            'wildcard' => [[self::DOMAINS => '*.example.test']],
            'array' => [[self::DOMAINS => ['qq.com']]],
            'too many' => [[self::DOMAINS => implode(',', array_map(static fn ($i) => "mail{$i}.example.test", range(1, 101)))]],
            'too long' => [[self::DOMAINS => str_repeat("qq.com\n", 1171)]],
        ];
    }

    #[DataProvider('invalidPolicies')]
    public function test_invalid_allowlist_rejects_the_entire_save(array $policy): void
    {
        $before = DB::table('configuration')->orderBy('setting')->pluck('value', 'setting')->all();
        $this->withSession(['ADMIN_ID' => 1])->postJson(self::SAVE, $policy + ['allow_register_email' => 0])
            ->assertOk()->assertJsonPath('status', 400);
        $this->assertSame($before, DB::table('configuration')->orderBy('setting')->pluck('value', 'setting')->all());
        $this->assertSame(0, DB::table('activity_log')->count());
    }

    public function test_existing_admin_permissions_protect_read_and_save(): void
    {
        $this->getJson(self::READ)->assertOk()->assertJsonPath('status', 405);
        $this->postJson(self::SAVE, [self::ENABLED => 1])->assertOk()->assertJsonPath('status', 405);
        $this->createAdmin(2);
        DB::table('role')->insert(['id' => 2, 'status' => 1, 'auth_role' => '']);
        DB::table('role_user')->insert(['user_id' => 2, 'role_id' => 2]);
        foreach (['registerLoginPage', 'registerLogin'] as $action) {
            DB::table('auth_rule')->insert(['name' => 'app\\admin\\controller\\ConfigGeneralController::'.$action,
                'type' => 'admin_url', 'app' => 'admin', 'status' => 1, 'title' => '注册登录']);
        }
        $this->withSession(['ADMIN_ID' => 2])->getJson(self::READ)->assertOk()->assertJsonPath('status', 401);
        $this->postJson(self::SAVE, [self::ENABLED => 1])->assertOk()->assertJsonPath('status', 401);
        $this->assertFalse(DB::table('configuration')->where('setting', self::ENABLED)->exists());
    }

    private function createAdmin(int $id): void
    {
        DB::table('user')->insert(['id' => $id, 'user_login' => 'admin-'.$id, 'user_type' => 1,
            'user_status' => 1, 'last_login_time' => time(), 'last_act_time' => time()]);
    }

    private function legacyForm(): array
    {
        return ['allow_phone' => '1', 'allow_email' => '1', 'allow_wechat' => '0', 'allow_id' => '1',
            'allow_register_phone' => '0', 'allow_register_email' => '1', 'allow_login_phone' => '0',
            'allow_login_email' => '1', 'allow_email_register_code' => '0',
            'wechat_login_appid' => '', 'wechat_login_secret' => ''];
    }
}
