<?php

namespace Tests\Feature;

use App\Http\Controllers\Admin\SystemController;
use App\Http\Controllers\Home\ViewBaseController;
use App\Http\Controllers\OpenApi\UserController;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use Tests\Support\ProductEditDatabase;
use Tests\TestCase;
use think\Request;

#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class OptionalHelperDefaultsTest extends TestCase
{
    use ProductEditDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->createProductEditTables(['configuration', 'user', 'clients', 'certifi_person', 'sms_country']);
        if (DB::connection()->getDriverName() === 'sqlite') {
            DB::connection()->getPdo()->sqliteCreateFunction('concat', static fn (...$parts) => implode('', $parts));
        }
        DB::table('configuration')->insert([
            ['setting' => 'cookie_clientarea_nmae', 'value' => 'optional-helper-client'],
            ['setting' => 'language', 'value' => 'chinese'],
            ['setting' => 'zjmf_authorize', 'value' => 'invalid-authorization'],
        ]);
        DB::table('user')->insert(['id' => 1, 'user_status' => 1]);
        DB::table('clients')->insert(['id' => 7, 'status' => 1]);
        $this->withoutExceptionHandling();
    }

    public static function registrationModes(): array
    {
        return [[1, 0, 0], [0, 1, 0], [0, 0, 0], [1, 1, 1]];
    }

    #[DataProvider('registrationModes')]
    public function test_openapi_registration_uses_enabled_phone_mode(int $email, int $phone, int $global): void
    {
        $this->createProductEditTables(['customfields']);
        foreach (['allow_register_email' => $email, 'allow_register_phone' => $phone,
            'allow_login_register' => 1, 'shd_allow_sms_send_global' => $global] as $key => $value) {
            updateConfiguration($key, (string) $value);
        }
        DB::table('sms_country')->insert(['phone_code' => 81, 'name_zh' => '日本']);
        $data = $this->getJson('/openapi/register')->assertOk()->assertJsonPath('status', 200)->json('data');
        $this->assertSame((bool) $email, isset($data['register_email']));
        $this->assertSame((bool) $phone, isset($data['register_phone']));
        $this->assertSame($phone ? ($global ? '+81' : '+86') : null, $data['sms_country'][0]['phone_code'] ?? null);
    }

    public static function validationMessages(): array
    {
        return [
            ['Missing required name', 200, 200],
            ['Invalid email', 400, 400],
            ['', 422, 400],
        ];
    }

    #[DataProvider('validationMessages')]
    public function test_jsonrule_normalizes_validation_strings_and_preserves_response_metadata(string $message, int $http, int $status): void
    {
        Route::get('/admin/optional-helper-test', static fn () => jsonrule($message, $http, ['X-Fixture' => 'preserved']));

        $this->getJson('/admin/optional-helper-test')->assertStatus($http)->assertHeader('X-Fixture', 'preserved')
            ->assertJsonPath('status', $status)->assertJsonPath('msg', $message)
            ->assertJsonStructure(['identify', 'action', 'is_sale', 'per_page_limit']);
    }

    public function test_jsonrule_preserves_existing_array_payloads(): void
    {
        Route::get('/admin/optional-helper-test', static fn () => jsonrule(['status' => 403, 'msg' => 'Forbidden', 'data' => []]));

        $this->getJson('/admin/optional-helper-test')->assertOk()->assertJsonPath('status', 403)
            ->assertJsonPath('msg', 'Forbidden')->assertJsonPath('data', []);
    }

    public function test_invalid_authorization_returns_safe_empty_values_without_php_warnings(): void
    {
        foreach (['', 'invalid-authorization', _strcode('invalid RSA block', 'ENCODE', 'zjmf_key_strcode')] as $invalid) {
            $this->assertSame(['facetoken' => ''], de_authorize($invalid));
            $this->assertSame('', de_systemip($invalid));
        }
        $this->assertSame(0, $this->controller(UserController::class)->zjmf_authorize());
        $this->assertSame(0, $this->controller(ViewBaseController::class)->zjmf_authorize());
    }

    public function test_strcode_preserves_valid_legacy_payloads_and_rejects_invalid_or_expired_headers(): void
    {
        foreach ([0, 3600] as $expiry) {
            $encoded = _strcode('{"legacy":"compatible"}', 'ENCODE', 'fixture-key', $expiry);
            $this->assertSame('{"legacy":"compatible"}', _strcode($encoded, 'DECODE', 'fixture-key'));
        }
        $this->assertSame('', _strcode(_strcode('expired', 'ENCODE', 'fixture-key', -3600), 'DECODE', 'fixture-key'));
        $this->assertSame('', _strcode('invalid-authorization', 'DECODE', 'fixture-key'));
    }

    public function test_system_info_omits_authorization_fields(): void
    {
        if (DB::connection()->getDriverName() === 'sqlite') {
            DB::connection()->getPdo()->sqliteCreateFunction('VERSION', static fn () => '5.7.43-log', 0);
            $version = '5.7.43';
        } else {
            $version = str_replace('-log', '', DB::selectOne('SELECT VERSION() AS version')->version);
        }
        $this->app->instance(SystemController::class, $this->controller(SystemController::class));
        $server = $_SERVER;
        $_SERVER['SERVER_NAME'] = 'localhost';
        $_SERVER['SERVER_PORT'] = '80';
        try {
            $response = $this->withSession(['ADMIN_ID' => 1])->getJson('/admin/system/info')->assertOk()
                ->assertJsonPath('status', 200)->assertJsonPath('data.mysql_version', $version);
            // The admin page no longer renders authorization state, so the payload must not
            // carry the fields the page used to read.
            foreach (['auth_status', 'auth_suspend_reason', 'auth_app', 'auth_due_time', 'service_due_time', 'system_license'] as $field) {
                $response->assertJsonMissingPath('data.'.$field);
            }
        } finally {
            $_SERVER = $server;
        }
    }

    public function test_openapi_security_info_without_optional_parameters_or_certification(): void
    {
        $this->app->instance(UserController::class, $this->controller(UserController::class));
        $token = createJwt(['id' => 7, 'username' => 'Optional client']);

        $this->getJson('/openapi/security_info', ['Authorization' => 'JWT '.$token])->assertOk()
            ->assertJsonPath('status', 200)->assertJsonPath('data.oauth', [])
            ->assertJsonPath('data.login_sms_alert', 0)->assertJsonPath('data.login_email_alert', 1)
            ->assertJsonPath('data.sms_country', []);
    }

    public function test_security_info_skips_missing_and_retired_oauth_drivers(): void
    {
        $this->createProductEditTables(['plugin', 'clients_oauth']);
        app(\App\Services\System\DriverLifecycleData::class)->ensure();
        \App\Services\System\DriverLifecycle::retire('oauth', 'alipay');
        foreach (['missingfixture', 'alipay', 'weixin'] as $order => $name) {
            DB::table('plugin')->insert([
                'module' => 'oauth', 'name' => $name, 'title' => $name, 'config' => '{}', 'status' => 1, 'order' => $order,
            ]);
        }
        $this->app->instance(UserController::class, new class extends UserController {
            public function __construct()
            {
                $this->request = new Request();
            }

            public function zjmf_authorize(): bool
            {
                return true;
            }
        });
        $token = createJwt(['id' => 7, 'username' => 'Optional client']);
        $this->getJson('/openapi/security_info', ['Authorization' => 'JWT '.$token])->assertOk()
            ->assertJsonPath('status', 200)->assertJsonCount(1, 'data.oauth')
            ->assertJsonPath('data.oauth.0.name', 'weixin')->assertJsonStructure(['data' => ['oauth' => [['img', 'url']]]]);
    }

    private function controller(string $class): object
    {
        $controller = (new \ReflectionClass($class))->newInstanceWithoutConstructor();
        (new \ReflectionProperty(\think\Controller::class, 'request'))->setValue($controller, new Request());

        return $controller;
    }
}
