<?php

namespace Tests\Feature;

use App\Http\Middleware\Check;
use App\Support\ClientJwt;
use Firebase\JWT\JWT;
use Firebase\JWT\Key;
use Firebase\JWT\SignatureInvalidException;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Symfony\Component\Process\Process;
use Tests\TestCase;

final class ClientJwtSigningKeyTest extends TestCase
{
    private const RETIRED = 'op8FhjzGHRUaPsOXLdu24CmD90EJ3l';
    private const SITE_KEY = 'base64:ampqampqampqampqampqampqampqampqampqampqamo=';

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertSame('1', getenv('ZJMF_TEST_MYSQL'));
        $this->assertIsolatedTestDatabase();
        Schema::create('configuration', static function (Blueprint $table): void {
            $table->string('setting')->primary();
            $table->text('value');
        });
        config(['app.key' => self::SITE_KEY, 'zjmf.jwt_key' => self::RETIRED,
            'jwtkey' => 'synthetic-legacy-fallback']);
        $this->withoutExceptionHandling();
        $this->withoutDeprecationHandling();
    }

    public static function retiredConfigurations(): array
    {
        return ['old template' => [self::RETIRED], 'padded old template' => [str_pad(self::RETIRED, 32, '0')],
            'empty' => [''], 'unset' => [null], 'already defaults to APP_KEY' => [self::SITE_KEY]];
    }

    #[DataProvider('retiredConfigurations')]
    public function test_retired_or_empty_configuration_signs_with_existing_site_key(?string $configured): void
    {
        config(['zjmf.jwt_key' => $configured]);
        $token = ClientJwt::encode($this->payload());
        $this->assertSame(7, JWT::decode($token, new Key(self::SITE_KEY, 'HS256'))->userinfo->id);
        $this->assertSame(7, ClientJwt::decode($token)->userinfo->id);
        $this->assertSame(hash_hmac('sha256', "oauth-password\0synthetic-hash", self::SITE_KEY),
            ClientJwt::oauthPasswordFingerprint('synthetic-hash'));
        $this->assertSame(self::SITE_KEY, config('app.key'));
        $this->expectException(SignatureInvalidException::class);
        JWT::decode($token, new Key(str_pad(self::RETIRED, 32, '0'), 'HS256'));
    }

    public static function customKeys(): array
    {
        return ['short historical key' => ['custom-short-key'],
            'long custom key' => [str_repeat('custom-site-', 4)],
            'base64-looking custom text' => ['base64:'.base64_encode(str_repeat('c', 32))]];
    }

    #[DataProvider('customKeys')]
    public function test_custom_keys_keep_existing_signature_bytes(string $key): void
    {
        $effective = str_pad($key, 32, '0');
        $existing = JWT::encode($this->payload(), $effective, 'HS256');
        config(['zjmf.jwt_key' => $key, 'app.key' => 'different-synthetic-app-key']);
        $this->assertSame(7, ClientJwt::decode($existing)->userinfo->id);
        $this->assertSame(7, JWT::decode(ClientJwt::encode($this->payload()), new Key($effective, 'HS256'))->userinfo->id);
        $this->assertSame(hash_hmac('sha256', "oauth-password\0synthetic-hash", $effective),
            ClientJwt::oauthPasswordFingerprint('synthetic-hash'));
    }

    public function test_retired_signature_is_rejected_even_when_session_is_registered(): void
    {
        $old = JWT::encode($this->payload(), str_pad(self::RETIRED, 32, '0'), 'HS256');
        Cache::put('client_user_login_token_'.$old, 7, 300);
        $request = Request::create('/openapi/user', 'GET');
        $result = app(Check::class)->checkClientToken($request, $old);
        $this->assertSame(1002, $result['status']);
        $this->assertSame('Token无效', $result['msg']);
        $this->assertSame(7, Cache::get('client_user_login_token_'.$old));
        $this->expectException(SignatureInvalidException::class);
        ClientJwt::decode($old);
    }

    public function test_raw_app_key_keeps_its_original_signature_bytes(): void
    {
        $rawKey = str_repeat('r', 32);
        config(['app.key' => $rawKey]);
        $token = ClientJwt::encode($this->payload());
        $this->assertSame(7, JWT::decode($token, new Key($rawKey, 'HS256'))->userinfo->id);
        $this->assertSame(hash_hmac('sha256', "oauth-password\0synthetic-hash", $rawKey),
            ClientJwt::oauthPasswordFingerprint('synthetic-hash'));
    }

    public function test_new_signature_requires_registration_and_still_rechecks_the_registered_user(): void
    {
        $token = ClientJwt::encode($this->payload());
        $request = Request::create('/openapi/user', 'GET');
        $this->assertSame(405, app(Check::class)->checkClientToken($request, $token)['status']);
        Cache::put('client_user_login_token_'.$token, 8, 300);
        $this->assertSame(405, app(Check::class)->checkClientToken($request, $token)['status']);
        Cache::put('client_user_login_token_'.$token, 7, 300);
        $this->assertSame(1001, app(Check::class)->checkClientToken($request, $token)['status']);
        $this->assertSame($token, $request->attributes->get('authenticated_client_token'));
    }

    public static function unavailableSiteKeys(): array
    {
        return ['both absent' => [null, null], 'both empty' => ['', ''],
            'retired without site key' => [self::RETIRED, null],
            'invalid encoded APP_KEY' => ['', 'base64:***invalid***'],
            'empty encoded APP_KEY' => ['', 'base64:']];
    }

    #[DataProvider('unavailableSiteKeys')]
    public function test_unavailable_site_key_cannot_sign_decode_or_fingerprint(?string $configured, ?string $appKey): void
    {
        $token = JWT::encode($this->payload(), str_pad('synthetic-legacy-fallback', 32, '0'), 'HS256');
        config(['zjmf.jwt_key' => $configured, 'app.key' => $appKey]);
        foreach ([fn () => ClientJwt::encode($this->payload()), fn () => ClientJwt::decode($token),
            fn () => ClientJwt::oauthPasswordFingerprint('synthetic-hash')] as $operation) {
            try {
                $operation();
                $this->fail('JWT operations must require a usable site key.');
            } catch (RuntimeException $error) {
                $this->assertStringNotContainsString('synthetic-legacy-fallback', $error->getMessage());
                $this->assertStringNotContainsString(self::RETIRED, $error->getMessage());
                $this->assertNotSame('', $error->getMessage());
            }
        }
    }

    public function test_real_cached_configuration_is_corrected_without_refreshing_its_public_value(): void
    {
        $cache = tempnam(sys_get_temp_dir(), 'zjmf-jwt-config-');
        file_put_contents($cache, '<?php return '.var_export([
            'app' => ['env' => 'testing', 'key' => self::SITE_KEY, 'timezone' => 'Asia/Shanghai'],
            'zjmf' => ['jwt_key' => self::RETIRED],
            'jwtkey' => 'synthetic-legacy-fallback',
        ], true).';');
        try {
            $probe = new Process([PHP_BINARY, base_path('tests/Fixtures/jwt_config_cache_probe.php')], base_path(), [
                'APP_CONFIG_CACHE' => $cache, 'APP_ENV' => 'testing', 'ZJMF_JWT_KEY' => 'different-environment-key',
            ]);
            $probe->setTimeout(10);
            $this->assertSame(0, $probe->run(), $probe->getErrorOutput());
            $this->assertSame(['cached' => true, 'cached_value_unchanged' => true, 'site_signature' => true,
                'retired_signature_rejected' => true, 'site_key_unchanged' => true],
                json_decode(trim($probe->getOutput()), true, flags: JSON_THROW_ON_ERROR));
        } finally {
            unlink($cache);
        }
    }

    public function test_missing_keys_do_not_prevent_console_bootstrap_without_an_environment_file(): void
    {
        $directory = sys_get_temp_dir().'/zjmf-jwt-bootstrap-'.bin2hex(random_bytes(8));
        mkdir($directory, 0700);
        try {
            $probe = new Process([PHP_BINARY, base_path('tests/Fixtures/jwt_config_cache_probe.php'),
                'bootstrap-no-key', $directory], base_path(), [
                    'APP_ENV' => 'testing', 'APP_KEY' => '', 'ZJMF_JWT_KEY' => '',
                    'APP_CONFIG_CACHE' => $directory.'/config.php', 'CACHE_STORE' => 'array',
                    'DB_CONNECTION' => 'mysql', 'DB_DATABASE' => DB::connection()->getDatabaseName(),
                    'DB_HOST' => '127.0.0.1', 'DB_PORT' => '15357',
                    'DB_USERNAME' => getenv('ZJMF_TEST_MYSQL_USER') ?: 'zjmf_tests',
                    'DB_PASSWORD' => getenv('ZJMF_TEST_MYSQL_PASSWORD') ?: 'zjmf-isolated-tests',
                ]);
            $probe->setTimeout(10);
            $this->assertSame(0, $probe->run(), $probe->getErrorOutput());
            $this->assertSame(['booted' => true, 'environment_file_absent' => true, 'signing_refused' => true],
                json_decode(trim($probe->getOutput()), true, flags: JSON_THROW_ON_ERROR));
        } finally {
            rmdir($directory);
        }
    }

    private function payload(): array
    {
        return ['userinfo' => ['id' => 7, 'username' => 'Synthetic JWT test'],
            'iat' => time(), 'nbf' => time() - 1, 'exp' => time() + 300];
    }
}
