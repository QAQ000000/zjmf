<?php

namespace Tests\Feature;

use App\Services\Security\AuthenticationPolicy;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\ProductEditDatabase;
use Tests\TestCase;

final class AuthenticationPolicySettingsTest extends TestCase
{
    use ProductEditDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertSame('mysql', DB::connection()->getDriverName());
        $this->assertIsolatedTestDatabase();
        DB::connection()->setTablePrefix('shd_');
        $this->createProductEditTables(['configuration', 'user', 'user_token', 'role', 'role_user',
            'auth_rule', 'auth_access', 'activity_log', 'admin_log', 'option']);
        DB::table('user')->insert(['id' => 1, 'user_login' => 'settings-admin', 'user_type' => 1,
            'user_status' => 1, 'last_login_time' => time()]);
        foreach (['cancellation_time' => '1', 'cookie_clientarea_nmae' => 'policy-fixture',
            'required_pwstrength' => 'alpha_num', 'invalid_logins_banlength' => '999'] as $setting => $value) {
            DB::table('configuration')->insert(compact('setting', 'value'));
        }
        $this->withoutExceptionHandling();
        $this->withoutDeprecationHandling();
    }

    public function test_existing_settings_route_returns_safe_defaults_without_the_unused_lock_setting(): void
    {
        $response = $this->withSession(['ADMIN_ID' => 1])->getJson('/admin/config_general/safe')
            ->assertOk()->assertJsonPath('status', 200)->assertJsonPath('data.config_value.required_pwstrength', 'alpha_num');
        $values = $response->json('data.config_value');
        $this->assertArrayNotHasKey('invalid_logins_banlength', $values);
        $this->assertSame('', $values['oauth_redirect_allowlist']);
        foreach (AuthenticationPolicy::FIELDS as $key => [$default]) {
            $this->assertSame($default, $values[$key]);
        }
    }

    public function test_alternative_login_switches_are_independent_and_validate_before_saving(): void
    {
        $payload = ['client_email_code_login' => 1, 'client_passkey_login' => 0,
            'admin_email_code_login' => 0, 'admin_passkey_login' => 1];
        $this->withSession(['ADMIN_ID' => 1])->postJson('/admin/config_general/safe', $payload)->assertJsonPath('status', 200);
        $this->assertSame($payload, app(\App\Services\Security\AlternativeLoginPolicy::class)->values());
        $this->postJson('/admin/config_general/safe', ['client_email_code_login' => 0, 'admin_passkey_login' => 2])
            ->assertJsonPath('status', 400);
        $this->assertSame($payload, app(\App\Services\Security\AlternativeLoginPolicy::class)->values());
    }

    public function test_saved_policy_is_immediately_read_by_the_runtime_and_leaves_an_audit_record(): void
    {
        $policy = app(AuthenticationPolicy::class);
        $this->assertSame(5, $policy->value('password_reset_max_attempts'));
        $payload = ['required_pwstrength' => 'alpha_num_special',
            'admin_login_pair_limit' => 3, 'admin_login_ip_limit' => 20, 'admin_login_window' => 60,
            'client_login_pair_limit' => 4, 'client_login_ip_limit' => 25, 'client_login_window' => 120,
            'client_login_cooldown' => 180,
            'admin_login_cooldown' => 120, 'password_reset_code_ttl' => 300, 'password_reset_max_attempts' => 4];
        $this->withSession(['ADMIN_ID' => 1])->postJson('/admin/config_general/safe', $payload)
            ->assertOk()->assertJsonPath('status', 200);
        $this->assertSame(4, $policy->value('password_reset_max_attempts'));
        $values = $this->getJson('/admin/config_general/safe')->assertJsonPath('status', 200)->json('data.config_value');
        foreach ($payload as $key => $value) {
            $this->assertSame($value, $values[$key]);
        }
        $log = DB::table('activity_log')->sole()->description;
        $this->assertStringContainsString('修改安全设置', $log);
        $this->assertStringContainsString('password_reset_max_attempts', $log);
        $this->assertStringContainsString('client_login_pair_limit', $log);
    }

    public static function invalidPolicies(): array
    {
        $cases = [];
        foreach (AuthenticationPolicy::FIELDS as $key => [, $minimum, $maximum]) {
            foreach (['below' => $minimum - 1, 'above' => $maximum + 1, 'fraction' => 1.5,
                'array' => [], 'empty' => null] as $label => $value) {
                $cases[$key.' '.$label] = [$key, $value];
            }
        }
        return $cases;
    }

    #[DataProvider('invalidPolicies')]
    public function test_invalid_policy_never_partially_saves(string $key, mixed $value): void
    {
        $before = DB::table('configuration')->pluck('value', 'setting')->all();
        $this->withSession(['ADMIN_ID' => 1])->postJson('/admin/config_general/safe', [
            'required_pwstrength' => 'none', $key => $value,
        ])->assertOk()->assertJsonPath('status', 400);
        $this->assertSame($before, DB::table('configuration')->pluck('value', 'setting')->all());
        $this->assertSame(0, DB::table('activity_log')->count());
    }

    public function test_retired_form_requires_refresh_and_arbitrary_settings_are_not_written(): void
    {
        $this->withSession(['ADMIN_ID' => 1])->postJson('/admin/config_general/safe', [
            'invalid_logins_banlength' => 0, 'required_pwstrength' => 'none',
        ])->assertJsonPath('status', 400);
        $this->postJson('/admin/config_general/safe', ['admin_login_pair_limit' => 4,
            'second_verify_admin' => 0, 'allow_resource_api' => 1])->assertJsonPath('status', 200);
        $this->assertFalse(DB::table('configuration')->whereIn('setting', ['second_verify_admin', 'allow_resource_api'])->exists());
        $this->assertSame('alpha_num', configuration('required_pwstrength'));
    }

    public function test_guest_and_a_zero_permission_role_cannot_change_authentication_policy(): void
    {
        $this->postJson('/admin/config_general/safe', ['password_reset_max_attempts' => 1])
            ->assertOk()->assertJsonPath('status', 405);
        DB::table('user')->insert(['id' => 2, 'user_login' => 'restricted', 'user_type' => 1,
            'user_status' => 1, 'last_login_time' => time()]);
        DB::table('role')->insert(['id' => 2, 'status' => 1, 'auth_role' => '']);
        DB::table('role_user')->insert(['user_id' => 2, 'role_id' => 2]);
        DB::table('auth_rule')->insert(['name' => 'app\\admin\\controller\\ConfigGeneralController::postSafe',
            'type' => 'admin_url', 'app' => 'admin', 'status' => 1, 'title' => '安全设置']);
        $this->withSession(['ADMIN_ID' => 2])->postJson('/admin/config_general/safe', ['password_reset_max_attempts' => 1])
            ->assertOk()->assertJsonPath('status', 401);
        $this->assertSame(5, app(AuthenticationPolicy::class)->value('password_reset_max_attempts'));
    }

    public function test_invalid_legacy_database_values_fall_back_to_bounded_defaults(): void
    {
        updateConfiguration('required_pwstrength', '1');
        $this->withSession(['ADMIN_ID' => 1])->getJson('/admin/config_general/safe')
            ->assertJsonPath('data.config_value.required_pwstrength', 'none');
        foreach (AuthenticationPolicy::FIELDS as $key => [$default]) {
            updateConfiguration($key, '0');
            $this->assertSame($default, app(AuthenticationPolicy::class)->value($key));
            updateConfiguration($key, 'not-a-number');
            $this->assertSame($default, app(AuthenticationPolicy::class)->value($key));
        }
    }

    public function test_callback_allowlist_is_normalized_saved_and_can_be_cleared(): void
    {
        $this->withSession(['ADMIN_ID' => 1])->postJson('/admin/config_general/safe', [
            'oauth_redirect_allowlist' => " HTTPS://PARTNER.EXAMPLE.INVALID:443/callback?keep=1#return \r\nhttps://partner.example.invalid/callback?keep=1#return",
            'resource_api_login_pair_limit' => 2,
        ])->assertOk()->assertJsonPath('status', 200);
        $this->getJson('/admin/config_general/safe')
            ->assertJsonPath('data.config_value.oauth_redirect_allowlist', 'https://partner.example.invalid/callback?keep=1#return')
            ->assertJsonPath('data.config_value.resource_api_login_pair_limit', 2);
        $this->postJson('/admin/config_general/safe', ['oauth_redirect_allowlist' => ''])
            ->assertJsonPath('status', 200);
        $this->assertSame('', configuration('oauth_redirect_allowlist'));
    }

    public static function invalidCallbackLists(): array
    {
        return [['javascript:alert(1)'], ['//partner.example.invalid/callback'], ['https://*.example.invalid/callback'],
            [['https://partner.example.invalid/callback']], [null], [str_repeat('a', 8193)],
            [implode("\n", array_map(fn ($i) => "https://partner.example.invalid/callback/$i", range(1, 51)))]];
    }

    #[DataProvider('invalidCallbackLists')]
    public function test_invalid_callback_list_never_partially_changes_the_policy(mixed $value): void
    {
        $before = DB::table('configuration')->pluck('value', 'setting')->all();
        $this->withSession(['ADMIN_ID' => 1])->postJson('/admin/config_general/safe', [
            'oauth_redirect_allowlist' => $value, 'resource_api_login_pair_limit' => 2,
        ])->assertOk()->assertJsonPath('status', 400);
        $this->assertSame($before, DB::table('configuration')->pluck('value', 'setting')->all());
        $this->assertSame(0, DB::table('activity_log')->count());
    }
}
