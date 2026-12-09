<?php

namespace Tests\Feature;

use App\Http\Controllers\Admin\ConfigGeneralController;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\ProductEditDatabase;
use Tests\TestCase;
use think\Request;

final class MailSettingsSecretLoggingTest extends TestCase
{
    use ProductEditDatabase;

    private const OLD_PASSWORD = 'smtp-old-synthetic-secret';
    private const NEW_PASSWORD = 'smtp-new-synthetic-secret';
    private string $oldCiphertext;
    private mixed $remoteAddress;

    protected function setUp(): void
    {
        parent::setUp();
        if (getenv('ZJMF_TEST_MYSQL') !== '1') {
            $this->markTestSkipped('Use scripts/test-mysql57.sh against isolated MySQL 5.7.');
        }
        $this->assertIsolatedTestDatabase();
        DB::connection()->setTablePrefix('shd_');
        $this->createProductEditTables(['configuration', 'user', 'activity_log', 'admin_log']);
        DB::table('user')->insert(['id' => 1, 'user_login' => 'synthetic-mail-admin', 'user_status' => 1]);
        $this->oldCiphertext = aesPasswordEncode(self::OLD_PASSWORD);
        foreach ($this->payload(self::OLD_PASSWORD) as $setting => $value) {
            $setting = $setting === 'shd_allow_email_send' ? $setting : 'email_'.$setting;
            DB::table('configuration')->insert([
                'setting' => $setting,
                'value' => $setting === 'email_password' ? $this->oldCiphertext : $value,
            ]);
        }
        DB::table('configuration')->insert(['setting' => 'cookie_clientarea_nmae', 'value' => 'synthetic-mail-test']);
        // Exercise real routes, validation, persistence, cache and audit writes without
        // unrelated controller initialization and edition hooks.
        $controller = (new \ReflectionClass(ConfigGeneralController::class))->newInstanceWithoutConstructor();
        (new \ReflectionProperty(\think\Controller::class, 'request'))->setValue($controller, new Request());
        $controller->lang = ['ConfigGen_admin_emailIndexPost' => 'Synthetic mail settings: %s'];
        $this->app->instance(ConfigGeneralController::class, $controller);
        $this->remoteAddress = $_SERVER['REMOTE_ADDR'] ?? null;
        $_SERVER['REMOTE_ADDR'] = '127.0.0.1';
        $this->withoutExceptionHandling();
    }

    protected function tearDown(): void
    {
        if ($this->remoteAddress === null) {
            unset($_SERVER['REMOTE_ADDR']);
        } else {
            $_SERVER['REMOTE_ADDR'] = $this->remoteAddress;
        }
        parent::tearDown();
    }

    public static function formats(): array
    {
        return ['JSON' => ['json'], 'form' => ['form']];
    }

    #[DataProvider('formats')]
    public function test_replacement_is_saved_and_only_change_marker_is_logged(string $format): void
    {
        $this->save($format, $this->payload(self::NEW_PASSWORD))->assertOk()->assertJsonPath('status', 200);
        $stored = $this->storedPassword();
        $this->assertSame(self::NEW_PASSWORD, aesPasswordDecode($stored));
        $this->assertSame($stored, Cache::get('email_password'));
        $this->assertTransportPassword(self::NEW_PASSWORD);
        $log = DB::table('activity_log')->sole();
        $this->assertSame('synthetic-mail-admin', $log->user);
        $this->assertStringContainsString('SMTP 密码已修改', $log->description);
        foreach ([self::OLD_PASSWORD, self::NEW_PASSWORD, $this->oldCiphertext, $stored] as $secret) {
            $this->assertStringNotContainsString($secret, $log->description);
        }
    }

    #[DataProvider('formats')]
    public function test_unchanged_password_is_not_reported_as_changed(string $format): void
    {
        $this->save($format, $this->payload(self::OLD_PASSWORD))->assertOk()->assertJsonPath('status', 200);
        $this->assertSame($this->oldCiphertext, $this->storedPassword());
        $this->assertSame($this->oldCiphertext, Cache::get('email_password'));
        $log = DB::table('activity_log')->sole()->description;
        $this->assertStringNotContainsString('SMTP 密码', $log);
        $this->assertStringNotContainsString(self::OLD_PASSWORD, $log);
    }

    public function test_other_settings_can_be_saved_without_replacing_an_existing_password(): void
    {
        foreach ([null, '', '   '] as $input) {
            $payload = $this->payload($input);
            $payload['host'] = 'changed.example.invalid';
            $this->save('json', $payload)->assertOk()->assertJsonPath('status', 200);
            $this->assertSame($this->oldCiphertext, $this->storedPassword());
            $this->assertSame($this->oldCiphertext, Cache::get('email_password'));
            $this->assertSame('changed.example.invalid', configuration('email_host'));
            $this->assertTransportPassword(self::OLD_PASSWORD);
            $log = DB::table('activity_log')->orderByDesc('id')->first()->description;
            $this->assertStringNotContainsString('SMTP 密码', $log);
            $this->assertStringNotContainsString(self::OLD_PASSWORD, $log);
        }
        $this->assertSame(3, DB::table('activity_log')->count());
    }

    public function test_first_configuration_still_requires_a_password_without_writing_settings_or_logs(): void
    {
        updateConfiguration('email_password', '');
        $before = DB::table('configuration')->pluck('value', 'setting')->all();
        foreach ([null, ''] as $input) {
            $this->save('json', $this->payload($input))->assertOk()->assertJsonPath('status', 400);
            $this->assertSame($before, DB::table('configuration')->pluck('value', 'setting')->all());
            $this->assertSame(0, DB::table('activity_log')->count());
        }
        $this->save('json', $this->payload(self::NEW_PASSWORD))->assertOk()->assertJsonPath('status', 200);
        $this->assertTransportPassword(self::NEW_PASSWORD);
    }

    public function test_invalid_replacement_does_not_write_settings_or_logs(): void
    {
        $before = DB::table('configuration')->pluck('value', 'setting')->all();
        $this->save('json', $this->payload(str_repeat('s', 51)))->assertOk()->assertJsonPath('status', 400);
        $this->assertSame($before, DB::table('configuration')->pluck('value', 'setting')->all());
        $this->assertSame(0, DB::table('activity_log')->count());
    }

    public function test_structured_password_inputs_are_rejected_before_settings_or_audit_writes(): void
    {
        $before = DB::table('configuration')->pluck('value', 'setting')->all();
        foreach ([[], ['unexpected' => 'value'], true] as $input) {
            $this->save('json', array_replace($this->payload(null), ['password' => $input]))
                ->assertOk()->assertJsonPath('status', 400);
            $this->assertSame($before, DB::table('configuration')->pluck('value', 'setting')->all());
            $this->assertSame(0, DB::table('activity_log')->count());
        }
    }

    public function test_numeric_password_keeps_the_existing_scalar_input_contract(): void
    {
        $this->save('json', array_replace($this->payload(null), ['password' => 123456]))
            ->assertOk()->assertJsonPath('status', 200);
        $this->assertTransportPassword('123456');
        $this->assertSame('123456', aesPasswordDecode($this->storedPassword()));
        $log = DB::table('activity_log')->sole()->description;
        $this->assertStringContainsString('SMTP 密码已修改', $log);
        $this->assertStringNotContainsString('123456', $log);
    }

    private function payload(?string $password): array
    {
        $payload = [
            'shd_allow_email_send' => '1', 'type' => 'smtp', 'charset' => 'utf-8', 'port' => '465',
            'host' => 'smtp.example.invalid', 'username' => 'smtp@example.invalid', 'smtpsecure' => 'ssl',
            'fromname' => 'Synthetic sender', 'systememail' => 'sender@example.invalid', 'subject' => '', 'body' => '',
        ];
        if ($password !== null) {
            $payload['password'] = $password;
        }
        return $payload;
    }

    private function save(string $format, array $payload): \Illuminate\Testing\TestResponse
    {
        $this->withSession(['ADMIN_ID' => 1]);
        return $format === 'json'
            ? $this->postJson('/admin/config_general/email_index_post', $payload)
            : $this->post('/admin/config_general/email_index_post', $payload);
    }

    private function storedPassword(): string
    {
        return DB::table('configuration')->where('setting', 'email_password')->value('value');
    }

    private function assertTransportPassword(string $expected): void
    {
        $email = new \App\Services\Logic\Email();
        (new \ReflectionMethod($email, 'mailConfig'))->invoke($email);
        $this->assertSame($expected, $email->mail->Password);
        $this->assertSame(configuration('email_host'), $email->mail->Host);
        $this->assertSame('smtp@example.invalid', $email->mail->Username);
    }
}
