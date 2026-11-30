<?php

namespace Tests\Feature;

use App\Support\ClientJwt;
use Firebase\JWT\JWT;
use Firebase\JWT\Key;
use LogicException;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class ClientJwtConfigurationTest extends TestCase
{
    private const LEGACY_PUBLIC_KEY = 'op8FhjzGHRUaPsOXLdu24CmD90EJ3l';

    public static function invalidDeploymentKeys(): iterable
    {
        yield 'missing' => [null];
        yield 'empty' => [''];
        yield 'whitespace' => ['  '];
        yield 'invalid ENV type' => [true];
        yield 'all zeroes' => ['0'];
        yield 'public key' => [self::LEGACY_PUBLIC_KEY];
        yield 'padded public key' => [str_pad(self::LEGACY_PUBLIC_KEY, 32, '0')];
        yield 'old documentation placeholder' => ['replace-with-a-deployment-specific-secret'];
    }

    #[DataProvider('invalidDeploymentKeys')]
    public function test_deployment_requires_an_explicit_non_public_key_for_signing(mixed $key): void
    {
        $this->app->instance('env', 'production');
        config(['zjmf.jwt_key' => $key, 'jwtkey' => str_repeat('legacy-fixture-', 3)]);

        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('ZJMF_JWT_KEY');
        ClientJwt::encode(['userinfo' => ['id' => 42]]);
    }

    public function test_staging_also_requires_an_explicit_key_for_verification(): void
    {
        $token = ClientJwt::encode(['userinfo' => ['id' => 42]]);

        $this->app->instance('env', 'staging');
        config(['zjmf.jwt_key' => null]);

        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('ZJMF_JWT_KEY');
        ClientJwt::decode($token);
    }

    public function test_configured_deployment_key_keeps_existing_hs256_token_contract(): void
    {
        $this->app->instance('env', 'production');
        $key = 'custom-deployment-key';
        config(['zjmf.jwt_key' => $key, 'jwtkey' => self::LEGACY_PUBLIC_KEY]);

        $payload = ['userinfo' => ['id' => 42]];
        $previousFormat = JWT::encode($payload, str_pad($key, 32, '0'), 'HS256');

        $this->assertSame($previousFormat, ClientJwt::encode($payload));
        $this->assertSame(42, ClientJwt::decode($previousFormat)->userinfo->id);
    }

    public function test_explicitly_local_applications_can_use_the_legacy_fallback(): void
    {
        $this->app->instance('env', 'local');
        $key = 'test-only-legacy-key';
        config(['zjmf.jwt_key' => null, 'jwtkey' => $key]);

        $token = ClientJwt::encode(['userinfo' => ['id' => 42]]);

        $this->assertSame(42, JWT::decode($token, new Key(str_pad($key, 32, '0'), 'HS256'))->userinfo->id);
    }
}
