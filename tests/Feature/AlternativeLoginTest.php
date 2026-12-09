<?php

namespace Tests\Feature;

use App\Services\Security\AlternativeLoginFlow;
use App\Services\Security\AlternativeLoginPolicy;
use App\Services\Security\ClientLoginCompletion;
use App\Services\Security\LoginChallenges;
use App\Services\Security\LoginCodeDelivery;
use App\Support\PasswordHashes;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Schema;
use Symfony\Component\Process\InputStream;
use Symfony\Component\Process\Process;
use Tests\Support\ProductEditDatabase;
use Tests\TestCase;

class AlternativeLoginTest extends TestCase
{
    use ProductEditDatabase;

    private string $code = '';

    private int $deliveries = 0;

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertSame('1', getenv('ZJMF_TEST_MYSQL'));
        $this->assertIsolatedTestDatabase();
        DB::connection()->setTablePrefix('shd_');
        $this->createProductEditTables(['configuration', 'clients', 'user', 'role', 'role_user', 'email_templates', 'plugin', 'option']);
        (require database_path('migrations/2026_12_10_000001_add_alternative_logins.php'))->up();
        Http::preventStrayRequests();
        Queue::fake();
        foreach (['captcha_trigger_mode' => 'off', 'second_verify_home' => '0', 'second_verify_admin' => '0',
            'web_url' => 'http://localhost', 'cancellation_time' => '1'] as $key => $value) {
            updateConfiguration($key, $value);
        }
        DB::table('clients')->insert(['id' => 2, 'username' => 'Client', 'email' => 'client@example.invalid',
            'password' => PasswordHashes::make('Synthetic-client-2026'), 'status' => 1]);
        $this->getJson('/auth/methods')->assertOk();
        $delivery = \Mockery::mock(LoginCodeDelivery::class);
        $delivery->shouldReceive('send')->andReturnUsing(function ($scope, $account, $channel, $code) {
            $this->code = $code;
            $this->deliveries++;

            return true;
        });
        $this->app->instance(LoginCodeDelivery::class, $delivery);
    }

    public function test_default_switches_are_off_and_unknown_inputs_cannot_select_admin_scope(): void
    {
        $this->getJson('/auth/methods?login_scope=admin')->assertJsonPath('data.email_code', false)->assertJsonPath('data.passkey', false);
        $this->postJson('/auth/email-send', ['email' => 'client@example.invalid'])->assertJsonPath('status', 400);
        $this->assertSame(0, $this->deliveries);
        $this->assertSame(array_fill_keys(array_keys(AlternativeLoginPolicy::FIELDS), 0), app(AlternativeLoginPolicy::class)->values());
    }

    public function test_valid_code_is_consumed_once(): void
    {
        updateConfiguration('client_email_code_login', '1');
        $token = $this->send();
        $this->mock(ClientLoginCompletion::class)->shouldReceive('complete')->once()->withArgs(fn ($a) => $a['id'] === 2)
            ->andReturn(['status' => 200, 'jwt' => 'test-completion']);
        $this->postJson('/auth/email-verify', ['challenge' => $token, 'code' => $this->code])->assertJsonPath('jwt', 'test-completion');
        $this->postJson('/auth/email-verify', ['challenge' => $token, 'code' => $this->code])->assertJsonPath('status', 400);
    }

    public function test_unknown_disabled_and_duplicate_email_accounts_do_not_receive_codes(): void
    {
        updateConfiguration('client_email_code_login', '1');
        $unknown = $this->postJson('/auth/email-send', ['email' => 'missing@example.invalid'])->json();
        DB::table('clients')->where('id', 2)->update(['status' => 0]);
        $disabled = $this->postJson('/auth/email-send', ['email' => 'client@example.invalid'])->json();
        $this->assertSame($unknown['status'], $disabled['status']);
        $this->assertSame($unknown['msg'], $disabled['msg']);
        Cache::flush();
        DB::table('clients')->where('id', 2)->update(['status' => 1]);
        DB::table('clients')->insert(['id' => 3, 'email' => 'client@example.invalid', 'status' => 1]);
        $this->send();
        $this->assertSame(0, $this->deliveries);
    }

    public function test_five_wrong_codes_destroy_the_challenge(): void
    {
        updateConfiguration('client_email_code_login', '1');
        updateConfiguration('client_login_pair_limit', '10');
        $token = $this->send();
        $correct = $this->code;
        $wrong = $correct === '000000' ? '111111' : '000000';
        for ($i = 0; $i < 5; $i++) {
            $this->postJson('/auth/email-verify', ['challenge' => $token, 'code' => $wrong])->assertJsonPath('status', 400);
        }
        $this->postJson('/auth/email-verify', ['challenge' => $token, 'code' => $correct])->assertJsonPath('status', 400);
        $this->assertFalse(Cache::has(app(LoginChallenges::class)->key('client:email', $token)));
    }

    public function test_resend_invalidates_old_code_and_requires_a_sixty_second_interval(): void
    {
        updateConfiguration('client_email_code_login', '1');
        $old = $this->send();
        $oldCode = $this->code;
        $this->postJson('/auth/email-send', ['email' => 'client@example.invalid'])->assertJsonPath('status', 400);
        $this->travel(61)->seconds();
        $new = $this->send();
        $this->assertNotSame($old, $new);
        $this->postJson('/auth/email-verify', ['challenge' => $old, 'code' => $oldCode])->assertJsonPath('status', 400);
    }

    public function test_codes_are_bound_to_browser_scope_and_account_fingerprint(): void
    {
        updateConfiguration('client_email_code_login', '1');
        updateConfiguration('admin_email_code_login', '1');
        $token = $this->send();
        $this->postJson('/admin/auth/email-verify', ['challenge' => $token, 'code' => $this->code])->assertJsonPath('status', 400);
        $this->app['session.store']->forget('alternative_login_browser');
        $this->postJson('/auth/email-verify', ['challenge' => $token, 'code' => $this->code])->assertJsonPath('status', 400);
    }

    public function test_password_or_email_changes_invalidate_issued_codes(): void
    {
        updateConfiguration('client_email_code_login', '1');
        $token = $this->send();
        DB::table('clients')->where('id', 2)->update(['email' => 'changed@example.invalid']);
        $this->postJson('/auth/email-verify', ['challenge' => $token, 'code' => $this->code])->assertJsonPath('status', 400);
    }

    public function test_email_login_still_requires_a_separate_second_verification(): void
    {
        updateConfiguration('client_email_code_login', '1');
        updateConfiguration('second_verify_home', '1');
        updateConfiguration('second_verify_action_home', 'login');
        updateConfiguration('second_verify_action_home_type', 'email');
        DB::table('clients')->where('id', 2)->update(['second_verify' => 1]);
        $token = $this->send();
        $loginCode = $this->code;
        $pending = $this->postJson('/auth/email-verify', ['challenge' => $token, 'code' => $loginCode])
            ->assertJsonPath('data.second_required', true)->json('data.pending');
        $this->assertFalse(session()->has('user'));
        $this->assertFalse(session()->has('ADMIN_ID'));
        $this->postJson('/auth/second-verify', ['pending' => $pending, 'challenge' => $token, 'code' => $loginCode])->assertJsonPath('status', 400);
        $second = $this->postJson('/auth/second-send', ['pending' => $pending, 'channel' => 'email'])->assertJsonPath('status', 200)->json('data.challenge');
        $this->mock(ClientLoginCompletion::class)->shouldReceive('complete')->once()->andReturn(['status' => 200]);
        $this->postJson('/auth/second-verify', ['pending' => $pending, 'challenge' => $second, 'code' => $this->code])->assertJsonPath('status', 200);
        $this->postJson('/auth/second-verify', ['pending' => $pending, 'challenge' => $second, 'code' => $this->code])->assertJsonPath('status', 400);
    }

    public function test_code_expires_and_disabling_method_rejects_inflight_authentication(): void
    {
        updateConfiguration('client_email_code_login', '1');
        $token = $this->send();
        updateConfiguration('client_email_code_login', '0');
        $this->postJson('/auth/email-verify', ['challenge' => $token, 'code' => $this->code])->assertJsonPath('status', 400);
        updateConfiguration('client_email_code_login', '1');
        $this->travel(301)->seconds();
        $this->postJson('/auth/email-verify', ['challenge' => $token, 'code' => $this->code])->assertJsonPath('status', 400);
    }

    public function test_passkey_options_require_user_verification_and_do_not_accept_request_host(): void
    {
        updateConfiguration('client_passkey_login', '1');
        $this->withHeader('Host', 'untrusted.example')->postJson('/auth/passkey-options')
            ->assertJsonPath('data.publicKey.rpId', 'localhost')->assertJsonPath('data.publicKey.userVerification', 'required');
        updateConfiguration('web_url', 'http://unsafe.example');
        $this->postJson('/auth/passkey-options')->assertJsonPath('status', 400);
    }

    public function test_malformed_and_cross_scope_passkey_challenges_are_rejected(): void
    {
        updateConfiguration('client_passkey_login', '1');
        updateConfiguration('admin_passkey_login', '1');
        $token = $this->postJson('/auth/passkey-options')->json('data.challenge');
        $this->postJson('/admin/auth/passkey-verify', ['challenge' => $token, 'credential' => ['id' => 'invalid']])->assertJsonPath('status', 400);
        $this->postJson('/auth/passkey-verify', ['challenge' => $token, 'credential' => ['id' => 'invalid']])->assertJsonPath('status', 400);
    }

    public function test_pending_passkey_authentication_is_invalidated_when_credential_is_deleted(): void
    {
        updateConfiguration('client_passkey_login', '1');
        updateConfiguration('second_verify_home', '1');
        updateConfiguration('second_verify_action_home', 'login');
        updateConfiguration('second_verify_action_home_type', 'email');
        DB::table('clients')->where('id', 2)->update(['second_verify' => 1]);
        DB::table('login_passkeys')->insert(['id' => 999, 'account_type' => 'client', 'account_id' => 2, 'name' => 'Revoked',
            'credential_hash' => str_repeat('b', 64), 'credential' => '{}', 'created_at' => time()]);
        $pending = app(AlternativeLoginFlow::class)->authenticated('client', (array) DB::table('clients')->where('id', 2)->first(), 'passkey', 999);
        DB::table('login_passkeys')->where('id', 999)->delete();
        $this->postJson('/auth/second-send', ['pending' => $pending['data']['pending'], 'channel' => 'email'])->assertJsonPath('status', 400);
    }

    public function test_anonymous_management_and_synthetic_identity_are_rejected(): void
    {
        $this->postJson('/security/passkeys/options', ['uid' => 2, 'password' => 'Synthetic-client-2026'])->assertJsonPath('status', 405);
        $this->postJson('/admin/me/passkeys/options', ['admin_id' => 1, 'password' => 'x'])->assertJsonPath('status', 405);
    }

    public function test_unupgraded_default_off_site_keeps_the_existing_profile_page_usable(): void
    {
        DB::table('user')->insert(['id' => 1, 'user_login' => 'admin', 'user_type' => 1,
            'user_status' => 1, 'last_login_time' => time()]);
        Schema::drop('login_passkeys');
        $this->withSession(['ADMIN_ID' => 1])->getJson('/admin/me/passkeys')
            ->assertJsonPath('status', 200)->assertJsonPath('data.enabled', false)->assertJsonPath('data.credentials', []);
    }

    public function test_upgrade_is_idempotent_and_preserves_existing_credentials_and_template_edits(): void
    {
        DB::table('login_passkeys')->insert(['account_type' => 'client', 'account_id' => 2, 'name' => 'Existing',
            'credential_hash' => str_repeat('a', 64), 'credential' => '{}', 'created_at' => time()]);
        DB::table('email_templates')->where('name', LoginCodeDelivery::TEMPLATE)->update(['subject' => 'Custom']);
        $migration = require database_path('migrations/2026_12_10_000001_add_alternative_logins.php');
        $migration->up();
        $migration->down();
        $this->assertDatabaseCount('login_passkeys', 1);
        $this->assertSame('Custom', DB::table('email_templates')->where('name', LoginCodeDelivery::TEMPLATE)->value('subject'));
    }

    public function test_concurrent_consumers_complete_once_and_share_the_five_failure_budget(): void
    {
        $directory = sys_get_temp_dir().'/zjmf-login-test-'.bin2hex(random_bytes(8));
        File::ensureDirectoryExists($directory);
        config(['cache.default' => 'file', 'cache.stores.file.path' => $directory, 'cache.stores.file.lock_path' => $directory]);
        Cache::purge('file');
        DB::statement('CREATE TABLE shd_login_challenge_writes (value INT NOT NULL)');
        $service = app(LoginChallenges::class);
        $workers = [];
        $worker = function ($token, $code, $hold = false) use ($directory, $service, &$workers) {
            $input = new InputStream;
            $input->write(json_encode(['connection' => array_replace(DB::connection()->getConfig(), ['prefix' => DB::connection()->getTablePrefix()]), 'cache' => $directory,
                'browser' => $service->browser(), 'token' => $token, 'code' => $code, 'hold' => $hold])."\n");
            if (! $hold) {
                $input->close();
            }
            $process = new Process([getenv('APP_PHP'), '-d', 'disable_functions=',
                '-d', 'opcache.enable_cli=0', '-d', 'opcache.jit=0', base_path('tests/Fixtures/login_challenge_consumer.php')]);
            $process->setInput($input)->setTimeout(15)->start();
            $workers[] = $process;

            return [$process, $input];
        };
        try {
            $token = $service->issue('client:email', ['code_hash' => hash('sha256', '123456'), 'expires' => time() + 300]);
            [$first, $release] = $worker($token, '123456', true);
            $this->assertTrue($first->waitUntil(fn ($type, $output) => str_contains($output, 'entered')), $first->getErrorOutput());
            [$second] = $worker($token, '123456');
            $this->assertTrue($second->waitUntil(fn ($type, $output) => str_contains($output, 'ready')));
            $release->write("continue\n");
            $release->close();
            foreach ([$first, $second] as $process) {
                $this->assertSame(0, $process->wait(), $process->getErrorOutput());
            }
            $this->assertStringContainsString('matched', $first->getOutput());
            $this->assertStringContainsString('invalid', $second->getOutput());
            $this->assertDatabaseCount('login_challenge_writes', 1);
            $token = $service->issue('client:email', ['code_hash' => hash('sha256', '123456'), 'expires' => time() + 300]);
            $failures = [];
            for ($i = 0; $i < 5; $i++) {
                $failures[] = $worker($token, '000000')[0];
            }
            foreach ($failures as $process) {
                $this->assertSame(0, $process->wait(), $process->getErrorOutput());
                $this->assertStringContainsString('invalid', $process->getOutput());
            }
            $this->assertFalse(Cache::has($service->key('client:email', $token)));
            $this->assertDatabaseCount('login_challenge_writes', 1);
        } finally {
            foreach ($workers as $process) {
                $process->stop(0.2);
            }
            Cache::purge('file');
            File::deleteDirectory($directory);
        }
    }

    private function send(): string
    {
        return $this->postJson('/auth/email-send', ['email' => 'client@example.invalid'])->assertJsonPath('status', 200)->json('data.challenge');
    }
}
